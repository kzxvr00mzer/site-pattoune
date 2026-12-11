<?php
/* Page du client : vérifier, compléter et signer le contrat (lien personnel envoyé par Pattoune). */
define('PATTOUNE', 1);
require __DIR__ . '/lib/app.php';
require __DIR__ . '/lib/formulaire.php';
require __DIR__ . '/lib/pdf.php';
require __DIR__ . '/lib/tsa.php';

$jeton = (string)($_GET['t'] ?? '');
$c = contrat_par_jeton($jeton);
if (!$c) erreur_fatale('Ce lien de contrat n\'existe pas. Vérifiez qu\'il a été copié en entier, ou contactez Pattoune chez soi.', 404);
$P = parametres();
$st = statut_contrat($c);

function json_rep(array $d, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Champs que le client a le droit de remplir : vides côté Pattoune et hors sections réservées. */
function cles_client(array $c): array
{
    $out = [];
    foreach (champs_modele() as $k => $f) {
        if (!$f['admin_seul'] && !est_rempli($c['valeurs_admin'][$k] ?? null)) $out[] = $k;
    }
    return $out;
}

$erreurs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($st !== 'en_attente') {
        if ($action === 'code') json_rep(['ok' => false, 'message' => 'Ce contrat ne peut plus être signé.'], 409);
        header('Location: signer.php?t=' . $jeton);
        exit;
    }

    /* Envoi du code à usage unique par e-mail */
    if ($action === 'code') {
        $email = trim((string)($_POST['email'] ?? ''));
        if (est_rempli($c['valeurs_admin']['email'] ?? '')) $email = $c['valeurs_admin']['email'];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_rep(['ok' => false, 'message' => 'Indiquez une adresse e-mail valide dans la partie « Propriétaire ».'], 400);
        $o = $c['code'] ?? [];
        if (($o['envois'] ?? 0) >= 6) json_rep(['ok' => false, 'message' => 'Trop de codes envoyés. Contactez Pattoune chez soi.'], 429);
        if (time() - ($o['envoye_le'] ?? 0) < 45) json_rep(['ok' => false, 'message' => 'Un code vient d\'être envoyé. Patientez une minute avant d\'en redemander un.'], 429);
        $code = (string)random_int(100000, 999999);
        $c['code'] = [
            'empreinte' => hash_hmac('sha256', $code, $c['jeton']),
            'email' => $email,
            'envoye_le' => time(),
            'expire_le' => time() + 1200,
            'essais' => 0,
            'envois' => ($o['envois'] ?? 0) + 1,
            'verifie_le' => null,
        ];
        $ok = envoyer_mail($email, "Votre code de signature : $code",
            "Bonjour,\n\nVoici votre code pour signer le contrat de garde Pattoune chez soi (n° {$c['id']}) :\n\n    $code\n\nIl est valable 20 minutes. Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.\n\nPattoune chez soi\n");
        evenement($c, $ok ? 'Code de vérification envoyé' : 'Échec d\'envoi du code de vérification', 'à ' . $email);
        enregistrer_contrat($c);
        if (!$ok) json_rep(['ok' => false, 'message' => 'L\'e-mail n\'a pas pu partir. Réessayez plus tard ou contactez Pattoune chez soi.'], 500);
        json_rep(['ok' => true, 'message' => "Code envoyé à $email. Pensez à regarder dans les indésirables."]);
    }

    /* Signature */
    if ($action === 'signer') {
        $c['valeurs_client'] = lire_valeurs($_POST, cles_client($c));
        $v = valeurs_finales($c);
        foreach (champs_modele() as $k => $f) {
            if (!empty($f['req']) && !est_rempli($v[$k] ?? null)) $erreurs[] = 'Le champ « ' . $f['l'] . ' » est obligatoire.';
        }
        if (est_rempli($v['email'] ?? '') && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $erreurs[] = 'L\'adresse e-mail n\'est pas valide.';
        $nom = mb_substr(trim((string)($_POST['nom_signataire'] ?? '')), 0, 120);
        if ($nom === '') $erreurs[] = 'Écrivez votre nom et prénom au-dessus de la signature.';
        if (empty($_POST['accord'])) $erreurs[] = 'Cochez la case « Lu et approuvé ».';
        $image = signature_valide((string)($_POST['signature'] ?? ''));
        if (!$image) $erreurs[] = 'Tracez votre signature dans le cadre prévu.';
        $verifie = null;
        if ($P['code_email']) {
            $o = $c['code'] ?? null;
            $saisi = preg_replace('/\D/', '', (string)($_POST['code'] ?? ''));
            if (!$o) $erreurs[] = 'Demandez le code de vérification par e-mail, puis saisissez-le.';
            elseif ($o['email'] !== ($v['email'] ?? '')) $erreurs[] = 'Le code a été envoyé à une autre adresse e-mail : redemandez un code.';
            elseif ($o['expire_le'] < time()) $erreurs[] = 'Le code a expiré : demandez-en un nouveau.';
            elseif ($o['essais'] >= 5) $erreurs[] = 'Trop d\'essais : demandez un nouveau code.';
            elseif (!hash_equals($o['empreinte'], hash_hmac('sha256', $saisi, $c['jeton']))) {
                $c['code']['essais']++;
                $erreurs[] = 'Le code saisi est incorrect.';
                evenement($c, 'Code de vérification incorrect');
            } elseif (!$erreurs) {
                $verifie = time();
                $c['code']['verifie_le'] = $verifie;
                evenement($c, 'Adresse e-mail vérifiée par code', $o['email']);
            }
        }
        if ($erreurs) {
            enregistrer_contrat($c);
        } else {
            $maintenant = time();
            $c['signature'] = [
                'date' => $maintenant,
                'nom' => $nom,
                'image' => $image,
                'ip' => ip_client(),
                'navigateur' => navigateur(),
                'email_verifie' => $verifie,
                'empreinte' => empreinte_contenu($c, $v),
            ];
            evenement($c, 'Contrat signé par le client', 'nom saisi « ' . $nom . ' », case Lu et approuvé cochée, empreinte du contenu ' . $c['signature']['empreinte']);
            try {
                $pdf = generer_pdf($c, $v, $c['signature']);
            } catch (Throwable $e) {
                error_log('Pattoune contrat ' . $c['id'] . ' : ' . $e->getMessage());
                erreur_fatale('La signature n\'a pas pu être enregistrée (erreur technique). Rien n\'a été signé : réessayez dans un instant ou contactez Pattoune chez soi.');
            }
            $d = dossier_contrat($c['id']);
            if (file_put_contents("$d/contrat-signe.pdf", $pdf) !== strlen($pdf)) erreur_fatale('La signature n\'a pas pu être enregistrée. Réessayez dans un instant.');
            @chmod("$d/contrat-signe.pdf", 0400);
            $c['statut'] = 'signe';
            enregistrer_contrat($c);
            $c['signature']['empreinte_pdf'] = hash('sha256', $pdf);
            evenement($c, 'PDF signé généré', 'SHA-256 ' . $c['signature']['empreinte_pdf']);

            $c['signature']['horodatage'] = false;
            if ($P['horodatage']) {
                $tsr = horodater($pdf, $P['horodatage_url']);
                if ($tsr) {
                    file_put_contents("$d/horodatage.tsr", $tsr);
                    $c['signature']['horodatage'] = true;
                    evenement($c, 'Horodatage RFC 3161 obtenu', $P['horodatage_url']);
                } else {
                    evenement($c, 'Horodatage tiers indisponible', $P['horodatage_url']);
                }
            }

            $fichier = 'contrat-garde-' . $c['id'] . '.pdf';
            $corps = "Bonjour,\n\nLe contrat de garde n° {$c['id']} a été signé le " . date_fr($maintenant) . " par $nom.\n"
                . "Vous le trouverez en pièce jointe. Gardez précieusement cet e-mail : il fait partie de la preuve de signature.\n\n"
                . "Empreinte SHA-256 du PDF : {$c['signature']['empreinte_pdf']}\n\nMerci et à bientôt,\nPattoune chez soi\npattoune-chez-soi.fr\n";
            $c['signature']['mail_client'] = envoyer_mail($v['email'], 'Votre contrat de garde signé', $corps, [$fichier => ['application/pdf', $pdf]]);
            $c['signature']['mail_gardienne'] = envoyer_mail($c['gardienne']['email'], 'Contrat signé : ' . nom_client($c) . ' (' . ($v['nom_animal'] ?? '') . ')', $corps, [$fichier => ['application/pdf', $pdf]]);
            evenement($c, 'E-mails de confirmation', 'client : ' . ($c['signature']['mail_client'] ? 'envoyé' : 'échec') . ', gardienne : ' . ($c['signature']['mail_gardienne'] ? 'envoyé' : 'échec'));
            enregistrer_contrat($c);
            header('Location: signer.php?t=' . $jeton . '&ok=1');
            exit;
        }
    }
}

/* ---------- Affichage ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $st === 'en_attente') {
    $dernier = null;
    foreach (array_reverse($c['evenements']) as $e) if ($e['type'] === 'Contrat consulté par le client') { $dernier = $e; break; }
    if (!$dernier || $dernier['ip'] !== ip_client() || strtotime($dernier['date']) < time() - 1800) {
        evenement($c, 'Contrat consulté par le client');
        enregistrer_contrat($c);
    }
}

entete_page('Votre contrat de garde');
$m = modele_chat();
$v = valeurs_finales($c);

if ($st === 'signe') {
    $s = $c['signature'];
    echo '<div class="carte etroite centre"><div class="coche">✓</div><h1>Contrat signé</h1>';
    echo '<p>' . (isset($_GET['ok']) ? 'Merci ! ' : '') . 'Le contrat n° ' . h($c['id']) . ' a été signé par ' . h($s['nom']) . ' le ' . date_fr($s['date']) . '.</p>';
    echo '<p>' . ($s['mail_client'] ? 'Une copie vous a été envoyée par e-mail.' : 'Téléchargez votre exemplaire ci-dessous.') . '</p>';
    echo '<p><a class="btn" href="telecharger.php?t=' . h($jeton) . '">Télécharger le contrat signé (PDF)</a></p></div>';
    pied_page();
    exit;
}
if ($st !== 'en_attente') {
    echo '<div class="carte etroite"><h1>Lien inactif</h1><p>Ce lien de signature n\'est plus valable' . ($st === 'expire' ? ' (délai dépassé)' : '') . '. Contactez Pattoune chez soi pour en recevoir un nouveau.</p></div>';
    pied_page();
    exit;
}

$affiche = $v;
if ($_SERVER['REQUEST_METHOD'] === 'POST') $affiche = valeurs_finales($c);
echo '<div class="carte"><h1>' . h($m['titre']) . '</h1>';
echo '<p class="info">Bonjour ! Vérifiez les informations ci-dessous, complétez les champs encore vides (les champs marqués * sont obligatoires), puis signez en bas de page. <a href="telecharger.php?t=' . h($jeton) . '&projet=1">Voir le contrat en PDF</a></p>';
if ($erreurs) {
    echo '<div class="alerte" role="alert"><strong>Il reste quelques points :</strong><ul>';
    foreach (array_unique($erreurs) as $e) echo '<li>' . h($e) . '</li>';
    echo '</ul></div>';
}
echo '<form method="post" id="form-signature" data-signature-form data-pad-requis><input type="hidden" name="action" value="signer">';
echo contrat_html($c['valeurs_admin'], $affiche, $c['gardienne'], 'client');

echo '<section class="bloc signature" id="signer"><h3>Signature</h3>';
echo '<p>Fait à ' . h($v['fait_a'] ?: 'Pau') . ', le ' . date('d/m/Y') . ', par voie électronique. Chaque partie reçoit un exemplaire du contrat signé au format PDF.</p>';
if ($P['code_email']) {
    echo '<div class="etape"><p><strong>1. Vérification de votre e-mail.</strong> Nous envoyons un code à l\'adresse indiquée plus haut, pour s\'assurer que c\'est bien vous qui signez.</p>';
    echo '<div class="lien-box"><button type="button" class="btn secondaire" data-code-url="signer.php?t=' . h($jeton) . '">Recevoir mon code par e-mail</button>';
    echo '<input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="Code à 6 chiffres" aria-label="Code reçu par e-mail" value="' . h(preg_replace('/\D/', '', (string)($_POST['code'] ?? ''))) . '"></div><p class="discret" data-code-msg role="status"></p></div>';
}
echo '<div class="etape"><p><strong>' . ($P['code_email'] ? '2. ' : '') . 'Signature.</strong></p>';
echo '<div class="champ"><label class="lib" for="nom_sig">Nom et prénom du signataire *</label><input id="nom_sig" name="nom_signataire" autocomplete="name" required value="' . h($_POST['nom_signataire'] ?? trim(($v['prenom'] ?? '') . ' ' . ($v['nom'] ?? ''))) . '"></div>';
echo '<label class="opt accord"><input type="checkbox" name="accord" value="1" required> J\'ai lu et j\'approuve le contrat et ses conditions générales ci-dessus (« Lu et approuvé »).</label>';
echo '<p class="lib">Votre signature * <span class="discret">(au doigt ou à la souris)</span></p>';
echo '<div class="pad"><canvas data-pad aria-label="Zone de signature"></canvas><button type="button" class="lien-mini" data-pad-effacer>Effacer</button></div><input type="hidden" name="signature" data-pad-valeur>';
echo '<button class="btn grand" type="submit">Signer le contrat</button>';
echo '<p class="discret">En cliquant sur « Signer le contrat », vous signez électroniquement ce contrat. La date, l\'heure, votre adresse IP et votre navigateur sont enregistrés comme preuve de la signature.</p></div></section></form></div>';
pied_page();
