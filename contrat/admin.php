<?php
/* Espace Pattoune : créer les contrats, envoyer le lien, suivre les signatures. */
define('PATTOUNE', 1);
require __DIR__ . '/lib/app.php';
require __DIR__ . '/lib/formulaire.php';

demarrer_session();
$P = parametres();
$page = $_GET['p'] ?? 'liste';
$message = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

function aller(string $url, string $flash = ''): void
{
    if ($flash) $_SESSION['flash'] = $flash;
    header('Location: ' . $url);
    exit;
}

/* ---------- Première connexion : choix du mot de passe ---------- */
if ($P['mot_de_passe'] === '') {
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verifier_csrf();
        $a = (string)($_POST['mdp'] ?? '');
        $cle = strtoupper(trim((string)($_POST['cle'] ?? '')));
        if (!hash_equals(CLE_INSTALLATION, hash('sha256', $cle))) { usleep(800000); $err = 'Clé d\'installation incorrecte.'; }
        elseif (mb_strlen($a) < 10) $err = 'Choisissez au moins 10 caractères.';
        elseif ($a !== ($_POST['mdp2'] ?? '')) $err = 'Les deux mots de passe sont différents.';
        else {
            $P['mot_de_passe'] = password_hash($a, PASSWORD_DEFAULT);
            enregistrer_parametres($P);
            session_regenerate_id(true);
            $_SESSION['admin'] = 1;
            $_SESSION['admin_ua'] = hash('sha256', navigateur());
            aller('admin.php?p=parametres', 'Mot de passe enregistré. Complétez maintenant les informations de la gardienne et sa signature.');
        }
    }
    entete_page('Installation', true);
    echo '<div class="carte etroite"><h1>Espace contrats</h1><p>Première visite : choisissez le mot de passe de l\'espace Pattoune.</p>';
    if ($err) echo '<p class="alerte">' . h($err) . '</p>';
    echo '<form method="post"><input type="hidden" name="csrf" value="' . jeton_csrf() . '">'
        . '<label class="lib" for="cle">Clé d\'installation</label><input id="cle" name="cle" autocomplete="off" required>'
        . '<label class="lib" for="mdp">Mot de passe</label><input id="mdp" type="password" name="mdp" autocomplete="new-password" required minlength="10">'
        . '<label class="lib" for="mdp2">Confirmer</label><input id="mdp2" type="password" name="mdp2" autocomplete="new-password" required minlength="10">'
        . '<button class="btn">Enregistrer</button></form></div>';
    pied_page();
    exit;
}

/* ---------- Connexion ---------- */
if ($page === 'sortir') {
    $_SESSION = [];
    session_destroy();
    aller('admin.php');
}
if (!est_admin()) {
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verifier_csrf();
        if ($P['echecs']['jusqua'] > time()) {
            $err = 'Trop d\'essais. Réessayez dans quelques minutes.';
        } elseif (password_verify((string)($_POST['mdp'] ?? ''), $P['mot_de_passe'])) {
            $P['echecs'] = ['n' => 0, 'jusqua' => 0];
            enregistrer_parametres($P);
            session_regenerate_id(true);
            $_SESSION['admin'] = 1;
            $_SESSION['admin_ua'] = hash('sha256', navigateur());
            aller('admin.php');
        } else {
            $P['echecs']['n']++;
            if ($P['echecs']['n'] >= 5) $P['echecs'] = ['n' => 0, 'jusqua' => time() + 900];
            enregistrer_parametres($P);
            usleep(600000);
            $err = 'Mot de passe incorrect.';
        }
    }
    entete_page('Connexion', true);
    echo '<div class="carte etroite"><h1>Espace contrats</h1>';
    if ($err) echo '<p class="alerte">' . h($err) . '</p>';
    echo '<form method="post"><input type="hidden" name="csrf" value="' . jeton_csrf() . '">'
        . '<label class="lib" for="mdp">Mot de passe</label><input id="mdp" type="password" name="mdp" autocomplete="current-password" required autofocus>'
        . '<button class="btn">Se connecter</button></form></div>';
    pied_page();
    exit;
}

/* ---------- Actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifier_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'parametres') {
        $P['gardienne'] = [];
        foreach (['nom', 'prenom', 'cp', 'ville', 'portable', 'email'] as $k) $P['gardienne'][$k] = mb_substr(trim((string)($_POST['g'][$k] ?? '')), 0, 200);
        $exp = trim((string)($_POST['expediteur'] ?? ''));
        if (filter_var($exp, FILTER_VALIDATE_EMAIL)) $P['expediteur'] = $exp;
        $P['code_email'] = !empty($_POST['code_email']);
        $P['horodatage'] = !empty($_POST['horodatage']);
        if (!empty($_POST['signature'])) {
            $sig = signature_valide((string)$_POST['signature']);
            if ($sig) $P['signature_gardienne'] = $sig;
        }
        if (!empty($_POST['effacer_signature'])) $P['signature_gardienne'] = '';
        $nouveau = (string)($_POST['nouveau_mdp'] ?? '');
        if ($nouveau !== '') {
            if (mb_strlen($nouveau) < 10) aller('admin.php?p=parametres', 'Le nouveau mot de passe doit faire au moins 10 caractères.');
            $P['mot_de_passe'] = password_hash($nouveau, PASSWORD_DEFAULT);
        }
        enregistrer_parametres($P);
        aller('admin.php?p=parametres', 'Paramètres enregistrés.');
    }

    if ($action === 'test_mail') {
        $ok = envoyer_mail($P['gardienne']['email'], 'Test de l\'espace contrats', "Bonjour,\n\nCet e-mail de test confirme que l'espace contrats de pattoune-chez-soi.fr peut envoyer des e-mails.\n");
        aller('admin.php?p=parametres', $ok ? 'E-mail de test envoyé à ' . $P['gardienne']['email'] . '. Vérifiez qu\'il n\'est pas arrivé dans les indésirables.' : 'L\'envoi a échoué : vérifiez l\'adresse de la gardienne et l\'expéditeur.');
    }

    if ($action === 'enregistrer') {
        if ($P['signature_gardienne'] === '' || $P['gardienne']['nom'] === '') aller('admin.php?p=parametres', 'Complétez d\'abord les informations et la signature de la gardienne.');
        $id = (string)($_POST['id'] ?? '');
        $c = $id !== '' ? charger_contrat($id) : null;
        if ($c && $c['statut'] !== 'en_attente') aller('admin.php?p=voir&id=' . $c['id'], 'Ce contrat ne peut plus être modifié.');
        $valeurs = lire_valeurs($_POST, array_keys(champs_modele()));
        $jours = max(1, min(90, (int)($_POST['validite'] ?? 30)));
        if (!$c) {
            $c = [
                'id' => bin2hex(random_bytes(6)),
                'jeton' => bin2hex(random_bytes(24)),
                'modele' => modele_chat()['code'],
                'statut' => 'en_attente',
                'cree_le' => time(),
                'expire_le' => time() + $jours * 86400,
                'gardienne' => $P['gardienne'],
                'signature_gardienne' => $P['signature_gardienne'],
                'valeurs_admin' => $valeurs,
                'valeurs_client' => [],
                'code' => null,
                'signature' => null,
                'evenements' => [],
            ];
            evenement($c, 'Contrat créé et signé par la personne en charge de la garde', 'empreinte signature gardienne ' . substr(hash('sha256', $c['signature_gardienne']), 0, 16), true);
        } else {
            $c['valeurs_admin'] = $valeurs;
            $c['expire_le'] = max($c['expire_le'], time() + $jours * 86400);
            evenement($c, 'Contrat modifié par Pattoune', '', true);
        }
        $l = clients();
        $cid = memoriser_client($l, $valeurs, ((string)($_POST['client_id'] ?? '')) ?: ($c['client_id'] ?? null));
        if ($cid !== '') { enregistrer_clients($l); $c['client_id'] = $cid; }
        enregistrer_contrat($c);
        aller('admin.php?p=voir&id=' . $c['id'], 'Contrat enregistré (fiche client mise à jour). Envoyez le lien au client.');
    }

    if ($action === 'enregistrer_client') {
        $l = clients();
        $cid = (string)($_POST['client_id'] ?? '');
        $valeurs = lire_valeurs($_POST, cles_fiche());
        if ($cid !== '' && isset($l[$cid])) { $l[$cid]['valeurs'] = $valeurs; $l[$cid]['maj_le'] = time(); }
        else $cid = memoriser_client($l, $valeurs, null);
        if ($cid === '') aller('admin.php?p=client', 'Indiquez au moins le nom ou l\'e-mail du client.');
        enregistrer_clients($l);
        aller('admin.php?p=clients', 'Fiche client enregistrée.');
    }
    if ($action === 'supprimer_client') {
        $l = clients();
        unset($l[(string)($_POST['client_id'] ?? '')]);
        enregistrer_clients($l);
        aller('admin.php?p=clients', 'Fiche client supprimée. Ses contrats sont conservés.');
    }

    $c = charger_contrat((string)($_POST['id'] ?? ''));
    if (!$c) aller('admin.php', 'Contrat introuvable.');
    if ($action === 'annuler' && $c['statut'] === 'en_attente') {
        $c['statut'] = 'annule';
        evenement($c, 'Lien de signature désactivé', '', true);
        enregistrer_contrat($c);
        aller('admin.php?p=voir&id=' . $c['id'], 'Le lien ne fonctionne plus.');
    }
    if ($action === 'supprimer' && $c['statut'] !== 'signe') {
        $d = dossier_contrat($c['id']);
        journal_global($c['id'], ['date' => date('c'), 'type' => 'Contrat non signé supprimé', 'detail' => '', 'acteur' => 'Pattoune (espace admin)', 'ip' => ip_client(), 'navigateur' => navigateur()]);
        foreach (glob("$d/*") as $f) unlink($f);
        rmdir($d);
        aller('admin.php', 'Contrat supprimé.');
    }
    aller('admin.php');
}

/* ---------- Pages ---------- */
entete_page('Contrats', true);
if ($message) echo '<p class="info">' . h($message) . '</p>';

if ($page === 'parametres') {
    $g = $P['gardienne'];
    echo '<div class="carte"><h1>Paramètres</h1><form method="post" data-signature-form><input type="hidden" name="csrf" value="' . jeton_csrf() . '"><input type="hidden" name="action" value="parametres">';
    echo '<h3>Personne en charge de la garde</h3><p class="discret">Ces informations sont recopiées dans chaque nouveau contrat.</p><div class="grille">';
    $libs = ['nom' => 'Nom', 'prenom' => 'Prénom', 'cp' => 'Code postal', 'ville' => 'Ville', 'portable' => 'Portable', 'email' => 'E-mail'];
    foreach ($libs as $k => $l) {
        echo '<div class="champ' . ' demi' . '"><label class="lib" for="g_' . $k . '">' . h($l) . '</label><input id="g_' . $k . '" name="g[' . $k . ']" value="' . h($g[$k] ?? '') . '"></div>';
    }
    echo '</div><h3>Signature de la gardienne</h3>';
    if ($P['signature_gardienne']) {
        echo '<p>Signature actuelle :</p><img class="sig-apercu" alt="Signature enregistrée" src="data:image/png;base64,' . h($P['signature_gardienne']) . '">';
        echo '<label class="opt"><input type="checkbox" name="effacer_signature" value="1"> Revenir à la signature par défaut (nom d\'Alicia en écriture manuscrite)</label><p class="discret">Pour la remplacer, tracez-en une nouvelle ci-dessous.</p>';
    } else {
        echo '<p class="discret">Tracez la signature d\'Alicia (au doigt sur téléphone ou à la souris). Elle sera apposée sur chaque contrat envoyé.</p>';
    }
    echo '<div class="pad"><canvas data-pad></canvas><button type="button" class="lien-mini" data-pad-effacer>Effacer le tracé</button></div><input type="hidden" name="signature" data-pad-valeur>';
    echo '<h3>E-mails et preuves</h3><div class="grille"><div class="champ"><label class="lib" for="exp">Adresse d\'expédition des e-mails</label><input id="exp" type="email" name="expediteur" value="' . h($P['expediteur']) . '"><small>Doit être une adresse en @pattoune-chez-soi.fr : sinon (Gmail…) les e-mails partent quand même de contrat@pattoune-chez-soi.fr. Les réponses des clients arrivent sur l\'e-mail de la gardienne.</small></div></div>';
    echo '<label class="opt"><input type="checkbox" name="code_email" value="1"' . ($P['code_email'] ? ' checked' : '') . '> Demander au client un code reçu par e-mail avant de signer (recommandé : prouve que l\'e-mail est bien le sien)</label>';
    echo '<label class="opt"><input type="checkbox" name="horodatage" value="1"' . ($P['horodatage'] ? ' checked' : '') . '> Faire horodater chaque contrat signé par un tiers (FreeTSA, gratuit)</label>';
    echo '<h3>Mot de passe</h3><div class="grille"><div class="champ demi"><label class="lib" for="nmdp">Nouveau mot de passe (laisser vide pour garder l\'actuel)</label><input id="nmdp" type="password" name="nouveau_mdp" autocomplete="new-password"></div></div>';
    echo '<button class="btn">Enregistrer</button></form>';
    echo '<form method="post" class="ligne"><input type="hidden" name="csrf" value="' . jeton_csrf() . '"><input type="hidden" name="action" value="test_mail"><button class="btn secondaire">Envoyer un e-mail de test à la gardienne</button></form></div>';

} elseif ($page === 'nouveau' || $page === 'modifier') {
    $c = $page === 'modifier' ? charger_contrat((string)($_GET['id'] ?? '')) : null;
    if ($P['signature_gardienne'] === '' || $P['gardienne']['nom'] === '') {
        echo '<div class="carte"><p class="alerte">Avant le premier contrat, complétez les informations et la signature de la gardienne dans <a href="admin.php?p=parametres">Paramètres</a>.</p></div>';
    } else {
        echo '<div class="carte"><h1>' . ($c ? 'Modifier le contrat ' . h($c['id']) : 'Nouveau contrat de garde') . '</h1>';
        echo '<p class="discret">Remplissez tout le contrat : le client n\'aura plus qu\'à le relire et le signer. Les champs marqués * sont obligatoires.</p>';
        $base = $c['valeurs_admin'] ?? [];
        if (!$c) {
            // Clients déjà connus (fiches) : on reprend leurs infos, sauf le tarif et la période
            $clients = clients();
            $client_id = '';
            $source = isset($_GET['depuis']) ? charger_contrat((string)$_GET['depuis']) : null;
            if ($source) $_GET['client'] = $source['client_id'] ?? '';
            if (isset($_GET['client'], $clients[$_GET['client']])) {
                $client_id = (string)$_GET['client'];
                $base = $clients[$client_id]['valeurs'];
                echo '<p class="info">Informations reprises de la fiche de ' . h(libelle_client($clients[$client_id])) . '. Vérifiez-les, puis remplissez le tarif et la période.</p>';
            } elseif ($source) {
                $base = array_intersect_key(valeurs_finales($source), array_flip(cles_fiche()));
                echo '<p class="info">Informations reprises du contrat ' . h($source['id']) . '. Vérifiez-les, puis remplissez le tarif et la période.</p>';
            }
            if ($clients) {
                uasort($clients, fn($a, $b) => strcasecmp(libelle_client($a), libelle_client($b)));
                echo '<form method="get" class="reprise"><input type="hidden" name="p" value="nouveau"><label class="lib" for="client">Client déjà venu ? Reprendre ses informations</label><div class="lien-box"><select id="client" name="client" onchange="this.form.submit()"><option value="">Nouveau client</option>';
                foreach ($clients as $cid => $cl) echo '<option value="' . h($cid) . '"' . ($client_id === $cid ? ' selected' : '') . '>' . h(libelle_client($cl)) . '</option>';
                echo '</select><noscript><button class="btn secondaire">Reprendre</button></noscript></div></form>';
            }
        }
        echo '<form method="post"><input type="hidden" name="csrf" value="' . jeton_csrf() . '"><input type="hidden" name="action" value="enregistrer"><input type="hidden" name="id" value="' . h($c['id'] ?? '') . '"><input type="hidden" name="client_id" value="' . h($c['client_id'] ?? ($client_id ?? '')) . '">';
        echo contrat_html([], $base, $c['gardienne'] ?? $P['gardienne'], 'admin');
        echo '<div class="grille"><div class="champ demi"><label class="lib" for="val">Validité du lien (jours)</label><input id="val" type="number" name="validite" min="1" max="90" value="30"></div></div>';
        echo '<p class="discret">En créant le contrat, la signature d\'Alicia y est apposée automatiquement.</p><button class="btn">' . ($c ? 'Enregistrer les modifications' : 'Créer le contrat et obtenir le lien') . '</button></form></div>';
    }

} elseif ($page === 'clients') {
    $l = clients();
    uasort($l, fn($a, $b) => strcasecmp(libelle_client($a), libelle_client($b)));
    echo '<div class="carte"><div class="titre-ligne"><h1>Clients</h1><a class="btn" href="admin.php?p=client">Ajouter un client</a></div>';
    echo '<p class="discret">Les fiches servent à pré-remplir les nouveaux contrats. Elles sont mises à jour à chaque contrat créé. Modifier ou supprimer une fiche ne change pas les contrats déjà envoyés ou signés.</p>';
    if (!$l) echo '<p class="discret">Aucun client pour l\'instant.</p>';
    else {
        echo '<table class="liste"><thead><tr><th>Client</th><th>E-mail</th><th>Portable</th><th></th></tr></thead><tbody>';
        foreach ($l as $cid => $cl) {
            $v = $cl['valeurs'];
            echo '<tr><td><a href="admin.php?p=client&id=' . h($cid) . '">' . h(libelle_client($cl)) . '</a></td><td>' . h($v['email'] ?? '') . '</td><td>' . h($v['portable'] ?? '') . '</td><td class="actions">'
                . '<a class="lien-mini" href="admin.php?p=client&id=' . h($cid) . '">Modifier</a> '
                . '<a class="lien-mini" href="admin.php?p=nouveau&client=' . h($cid) . '">Nouveau contrat</a> '
                . '<form method="post" class="ligne" onsubmit="return confirm(\'Supprimer la fiche de ce client ? Ses contrats sont conservés.\')"><input type="hidden" name="csrf" value="' . jeton_csrf() . '"><input type="hidden" name="action" value="supprimer_client"><input type="hidden" name="client_id" value="' . h($cid) . '"><button class="lien-mini danger">Supprimer</button></form></td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</div>';

} elseif ($page === 'client') {
    $l = clients();
    $cid = (string)($_GET['id'] ?? '');
    $cl = $l[$cid] ?? null;
    echo '<div class="carte"><p><a href="admin.php?p=clients">&larr; Tous les clients</a></p><h1>' . ($cl ? 'Modifier : ' . h(libelle_client($cl)) : 'Ajouter un client') . '</h1>';
    echo '<form method="post" novalidate><input type="hidden" name="csrf" value="' . jeton_csrf() . '"><input type="hidden" name="action" value="enregistrer_client"><input type="hidden" name="client_id" value="' . h($cl ? $cid : '') . '">';
    echo contrat_html([], $cl['valeurs'] ?? [], [], 'fiche');
    echo '<button class="btn">Enregistrer la fiche</button></form>';
    if ($cl) echo '<p><a class="btn secondaire" href="admin.php?p=nouveau&client=' . h($cid) . '">Nouveau contrat pour ce client</a></p>';
    echo '</div>';

} elseif ($page === 'voir') {
    $c = charger_contrat((string)($_GET['id'] ?? ''));
    if (!$c) { echo '<p class="alerte">Contrat introuvable.</p>'; pied_page(); exit; }
    $st = statut_contrat($c);
    $v = valeurs_finales($c);
    echo '<div class="carte"><p><a href="admin.php">&larr; Tous les contrats</a></p><h1>Contrat ' . h($c['id']) . ' · ' . h(nom_client($c)) . '</h1>';
    echo '<p><span class="statut s-' . $st . '">' . h(LIBELLES_STATUT[$st]) . '</span> Créé le ' . date_fr($c['cree_le']) . ($st === 'en_attente' ? ' · lien valable jusqu\'au ' . date_fr($c['expire_le'], false) : '') . '</p>';
    $manquants = champs_manquants($v);
    if ($st === 'en_attente' && $manquants) {
        echo '<p class="alerte">Le client ne pourra pas signer tant que ces champs sont vides : ' . h(implode(', ', $manquants)) . '. <a href="admin.php?p=modifier&id=' . h($c['id']) . '">Compléter</a></p>';
    }
    if ($st === 'en_attente') {
        $lien = lien_signature($c);
        $texte = "Bonjour,\n\nVoici le contrat de garde de " . ($v['nom_animal'] ?: 'votre animal') . " à vérifier, compléter et signer en ligne :\n$lien\n\nÀ bientôt,\nAlicia, Pattoune chez soi";
        echo '<h3>Lien à envoyer au client</h3><div class="lien-box"><input readonly value="' . h($lien) . '" id="lien"><button type="button" class="btn" data-copier="#lien">Copier</button></div>';
        echo '<p class="actions"><a class="btn secondaire" href="mailto:' . h(rawurlencode($v['email'] ?? '')) . '?subject=' . rawurlencode('Votre contrat de garde Pattoune chez soi') . '&body=' . rawurlencode($texte) . '">Envoyer par e-mail</a>';
        echo '<a class="btn secondaire" href="sms:' . h(preg_replace('/[^0-9+]/', '', $v['portable'] ?? '')) . '?&body=' . rawurlencode($texte) . '">Envoyer par SMS</a>';
        echo '<a class="btn secondaire" href="telecharger.php?id=' . h($c['id']) . '&f=projet">Aperçu PDF</a>';
        echo '<a class="btn secondaire" href="admin.php?p=modifier&id=' . h($c['id']) . '">Modifier</a>';
        echo '<a class="btn secondaire" href="admin.php?p=nouveau&depuis=' . h($c['id']) . '">Nouveau contrat pour ce client</a></p>';
        echo '<form method="post" class="ligne" onsubmit="return confirm(\'Désactiver ce lien ?\')"><input type="hidden" name="csrf" value="' . jeton_csrf() . '"><input type="hidden" name="action" value="annuler"><input type="hidden" name="id" value="' . h($c['id']) . '"><button class="lien-mini">Désactiver le lien</button></form>';
    }
    if ($st === 'signe') {
        $s = $c['signature'];
        echo '<h3>Signature</h3><p>Signé par <strong>' . h($s['nom']) . '</strong> le ' . date_fr($s['date']) . ' depuis l\'adresse IP ' . h($s['ip']) . '.</p>';
        echo '<p class="actions"><a class="btn" href="telecharger.php?id=' . h($c['id']) . '&f=signe">Télécharger le contrat signé (PDF)</a>';
        if (!empty($s['horodatage'])) echo '<a class="btn secondaire" href="telecharger.php?id=' . h($c['id']) . '&f=tsr">Jeton d\'horodatage (.tsr)</a>';
        echo '<a class="btn secondaire" href="admin.php?p=nouveau&depuis=' . h($c['id']) . '">Nouveau contrat pour ce client</a>';
        echo '</p><p class="discret mono">Empreinte SHA-256 du PDF : ' . h($s['empreinte_pdf']) . '<br>Empreinte du contenu : ' . h($s['empreinte']) . '</p>';
        echo '<p class="discret">E-mail de confirmation au client : ' . ($s['mail_client'] ? 'envoyé' : 'échec') . ' · à la gardienne : ' . ($s['mail_gardienne'] ? 'envoyé' : 'échec') . ' · horodatage tiers : ' . (!empty($s['horodatage']) ? 'obtenu' : 'non') . '</p>';
    }
    if ($st !== 'signe') {
        echo '<form method="post" class="ligne" onsubmit="return confirm(\'Supprimer définitivement ce contrat non signé ?\')"><input type="hidden" name="csrf" value="' . jeton_csrf() . '"><input type="hidden" name="action" value="supprimer"><input type="hidden" name="id" value="' . h($c['id']) . '"><button class="lien-mini danger">Supprimer ce contrat</button></form>';
    }
    echo '<h3>Journal</h3><table class="journal"><thead><tr><th>Date</th><th>Évènement</th><th>Par</th><th>IP</th></tr></thead><tbody>';
    foreach (array_reverse($c['evenements']) as $e) {
        echo '<tr><td>' . date_fr($e['date']) . '</td><td>' . h($e['type']) . ($e['detail'] ? '<br><small>' . h($e['detail']) . '</small>' : '') . '</td><td>' . h($e['acteur']) . '</td><td>' . h($e['ip']) . '</td></tr>';
    }
    echo '</tbody></table><h3>Contenu</h3>' . contrat_html($c['valeurs_admin'], $v, $c['gardienne'], 'lecture') . '</div>';

} else {
    $liste = tous_les_contrats();
    echo '<div class="carte"><div class="titre-ligne"><h1>Contrats</h1><a class="btn" href="admin.php?p=nouveau">Nouveau contrat</a></div>';
    if (!$liste) echo '<p class="discret">Aucun contrat pour l\'instant.</p>';
    else {
        echo '<table class="liste"><thead><tr><th>N°</th><th>Client</th><th>Animal</th><th>Garde</th><th>État</th><th>Créé le</th></tr></thead><tbody>';
        foreach ($liste as $c) {
            $v = valeurs_finales($c);
            $st = statut_contrat($c);
            $garde = trim(valeur_lisible(['t' => 'date'], $v['date_debut'] ?? '') . ' → ' . valeur_lisible(['t' => 'date'], $v['date_fin'] ?? ''), ' →');
            echo '<tr><td><a href="admin.php?p=voir&id=' . h($c['id']) . '">' . h($c['id']) . '</a></td><td>' . h(nom_client($c)) . '</td><td>' . h($v['nom_animal'] ?? '') . '</td><td>' . h($garde) . '</td><td><span class="statut s-' . $st . '">' . h(LIBELLES_STATUT[$st]) . '</span></td><td>' . date_fr($c['cree_le'], false) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</div>';
}
pied_page();
