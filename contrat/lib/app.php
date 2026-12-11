<?php
/*
 * Pattoune chez soi : signature de contrats en ligne.
 * Fonctions communes (données, sécurité, journal de preuve, e-mails).
 */
if (!defined('PATTOUNE')) { http_response_code(404); exit; }

date_default_timezone_set('Europe/Paris');
mb_internal_encoding('UTF-8');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

const APP_VERSION = '1.0';
const SIRET = '920 022 464 00019';
// Empreinte de la clé d'installation (demandée une seule fois, au tout premier accès à l'espace)
const CLE_INSTALLATION = '08f9574aa723650e23b398989f175554e600708d877b79483be100f8a4e103f9';

require_once __DIR__ . '/modele_chat.php';

/* ---------- Dossier de données (hors du site public si possible) ---------- */

function data_dir(): string
{
    static $dir = null;
    if ($dir !== null) return $dir;
    $cands = [];
    if (getenv('PATTOUNE_DATA')) $cands[] = getenv('PATTOUNE_DATA');
    $docroot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
    if ($docroot === '') $docroot = dirname(__DIR__, 2);
    $cands[] = dirname($docroot) . '/pattoune-contrats';     // au-dessus de www/ : jamais servi par le web
    $cands[] = dirname(__DIR__) . '/_donnees';                // secours, protégé par .htaccess
    foreach ($cands as $c) {
        if (is_dir($c) && is_writable($c)) { proteger_dossier($c); return $dir = $c; }
        if (!file_exists($c) && @mkdir($c, 0700, true)) { proteger_dossier($c); return $dir = $c; }
    }
    erreur_fatale('Impossible de créer le dossier de données des contrats.');
}

function proteger_dossier(string $d): void
{
    if (!file_exists("$d/.htaccess")) {
        @file_put_contents("$d/.htaccess", "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n");
    }
    if (!file_exists("$d/index.html")) @file_put_contents("$d/index.html", '');
}

function lire_json(string $f, $defaut = null)
{
    if (!is_file($f)) return $defaut;
    $d = json_decode((string)file_get_contents($f), true);
    return is_array($d) ? $d : $defaut;
}

function ecrire_json(string $f, array $data): void
{
    $tmp = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
    file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    @chmod($tmp, 0600);
    rename($tmp, $f);
}

/* ---------- Paramètres ---------- */

function parametres(): array
{
    $p = lire_json(data_dir() . '/parametres.json', []);
    $hote = preg_replace('/^www\./', '', strtolower($_SERVER['HTTP_HOST'] ?? 'pattoune-chez-soi.fr'));
    $hote = preg_replace('/:\d+$/', '', $hote);
    // Valeurs par défaut (demandées par Kevin) : utilisées tant que le champ n'est pas rempli dans Paramètres
    $gardienne = ['nom' => 'Lafaye', 'prenom' => 'Alicia', 'cp' => '64000', 'ville' => 'Pau', 'portable' => '06 26 32 31 67', 'email' => 'pattounechezsoi@gmail.com'];
    foreach ($gardienne as $k => $def) {
        if (trim((string)($p['gardienne'][$k] ?? '')) !== '') $gardienne[$k] = $p['gardienne'][$k];
    }
    $p['gardienne'] = $gardienne;
    if (empty($p['signature_gardienne'])) $p['signature_gardienne'] = base64_encode((string)@file_get_contents(__DIR__ . '/signature-alicia.png'));
    return $p + [
        'mot_de_passe' => '',
        'expediteur' => 'contrat@' . $hote,
        'code_email' => true,                 // vérifier l'e-mail du client par un code
        'horodatage' => true,                 // jeton d'horodatage RFC 3161 externe
        'horodatage_url' => 'https://freetsa.org/tsr',
        'echecs' => ['n' => 0, 'jusqua' => 0],
    ];
}

function enregistrer_parametres(array $p): void
{
    ecrire_json(data_dir() . '/parametres.json', $p);
}

/* ---------- Contrats ---------- */

function dossier_contrat(string $id): string
{
    if (!preg_match('/^[a-f0-9]{12}$/', $id)) erreur_fatale('Contrat introuvable.', 404);
    return data_dir() . '/contrats/' . $id;
}

function charger_contrat(string $id): ?array
{
    if (!preg_match('/^[a-f0-9]{12}$/', $id)) return null;
    return lire_json(data_dir() . "/contrats/$id/contrat.json");
}

function enregistrer_contrat(array $c): void
{
    $d = data_dir() . '/contrats/' . $c['id'];
    if (!is_dir($d)) { mkdir($d, 0700, true); }
    ecrire_json("$d/contrat.json", $c);
}

function tous_les_contrats(): array
{
    $out = [];
    foreach (glob(data_dir() . '/contrats/*/contrat.json') ?: [] as $f) {
        $c = lire_json($f);
        if ($c) $out[] = $c;
    }
    usort($out, fn($a, $b) => strcmp($b['cree_le'], $a['cree_le']));
    return $out;
}

function contrat_par_jeton(string $jeton): ?array
{
    if (!preg_match('/^[a-f0-9]{48}$/', $jeton)) return null;
    foreach (glob(data_dir() . '/contrats/*/contrat.json') ?: [] as $f) {
        $c = lire_json($f);
        if ($c && hash_equals($c['jeton'], $jeton)) return $c;
    }
    return null;
}

/** Valeurs finales : celles saisies par Pattoune priment, le client complète les champs restés vides. */
function valeurs_finales(array $c): array
{
    $v = $c['valeurs_admin'];
    foreach ($c['valeurs_client'] ?? [] as $k => $val) {
        if (!est_rempli($v[$k] ?? null)) $v[$k] = $val;
    }
    return $v;
}

function est_rempli($v): bool
{
    if (is_array($v)) return count($v) > 0;
    return trim((string)$v) !== '';
}

function statut_contrat(array $c): string
{
    if ($c['statut'] === 'en_attente' && time() > $c['expire_le']) return 'expire';
    return $c['statut'];
}

const LIBELLES_STATUT = ['en_attente' => 'En attente de signature', 'signe' => 'Signé', 'annule' => 'Annulé', 'expire' => 'Lien expiré'];

/* ---------- Journal de preuve ---------- */

function ip_client(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
}

function navigateur(): string
{
    return mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300);
}

/** Ajoute un évènement au contrat et au journal global chaîné (chaque ligne contient l'empreinte de la précédente). */
function evenement(array &$c, string $type, string $detail = '', bool $par_admin = false): void
{
    $e = [
        'date' => date('c'),
        'type' => $type,
        'detail' => $detail,
        'acteur' => $par_admin ? 'Pattoune (espace admin)' : 'Client (lien de signature)',
        'ip' => ip_client(),
        'navigateur' => navigateur(),
    ];
    $c['evenements'][] = $e;
    journal_global($c['id'], $e);
}

function journal_global(string $id, array $e): void
{
    $f = data_dir() . '/journal.log';
    $h = fopen($f, 'c+');
    if (!$h) return;
    flock($h, LOCK_EX);
    $prec = str_repeat('0', 64);
    $taille = fstat($h)['size'];
    if ($taille > 0) {
        fseek($h, max(0, $taille - 4096));
        $fin = stream_get_contents($h);
        $lignes = array_values(array_filter(explode("\n", $fin)));
        $derniere = json_decode(end($lignes) ?: '', true);
        if (isset($derniere['empreinte'])) $prec = $derniere['empreinte'];
    }
    $ligne = ['contrat' => $id] + $e + ['precedente' => $prec];
    $ligne['empreinte'] = hash('sha256', json_encode($ligne, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    fseek($h, 0, SEEK_END);
    fwrite($h, json_encode($ligne, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    fflush($h);
    flock($h, LOCK_UN);
    fclose($h);
}

/** Empreinte SHA-256 du contenu du contrat (modèle + texte + valeurs + parties). */
function empreinte_contenu(array $c, array $valeurs): string
{
    $m = modele_chat();
    $canon = [
        'contrat' => $c['id'],
        'modele' => $m['code'],
        'modele_version' => $m['version'],
        'modele_texte' => hash('sha256', json_encode($m, JSON_UNESCAPED_UNICODE)),
        'gardienne' => $c['gardienne'],
        'signature_gardienne' => hash('sha256', $c['signature_gardienne']),
        'valeurs' => ksort_rec($valeurs),
    ];
    return hash('sha256', json_encode($canon, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function ksort_rec(array $a): array
{
    ksort($a);
    foreach ($a as &$v) if (is_array($v)) $v = ksort_rec($v);
    return $a;
}

/* ---------- Sécurité ---------- */

function demarrer_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('pattoune_admin');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/contrat/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
}

function jeton_csrf(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}

function verifier_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) erreur_fatale('Session expirée, rechargez la page.', 400);
}

function est_admin(): bool
{
    return !empty($_SESSION['admin']) && ($_SESSION['admin_ua'] ?? '') === hash('sha256', navigateur());
}

/** Vérifie une image PNG de signature envoyée par le navigateur (data URL). Renvoie le PNG en base64 ou null. */
function signature_valide(string $dataurl): ?string
{
    if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataurl, $m)) return null;
    $bin = base64_decode($m[1], true);
    if ($bin === false || strlen($bin) < 200 || strlen($bin) > 600000) return null;
    $info = @getimagesizefromstring($bin);
    if (!$info || $info[2] !== IMAGETYPE_PNG || $info[0] > 2000 || $info[1] > 1000) return null;
    return base64_encode($bin);
}

/* ---------- Affichage ---------- */

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function date_fr($ts, bool $heure = true): string
{
    if (!is_numeric($ts)) $ts = strtotime((string)$ts);
    return $heure ? date('d/m/Y à H:i:s', (int)$ts) : date('d/m/Y', (int)$ts);
}

function url_base(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'pattoune-chez-soi.fr') . '/contrat/';
}

function lien_signature(array $c): string
{
    return url_base() . 'signer.php?t=' . $c['jeton'];
}

function nom_client(array $c): string
{
    $v = valeurs_finales($c);
    $n = trim(($v['prenom'] ?? '') . ' ' . ($v['nom'] ?? ''));
    return $n !== '' ? $n : '(client à compléter)';
}

function entete_page(string $titre, bool $admin = false): void
{
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<meta name="robots" content="noindex,nofollow"><title>' . h($titre) . ' · Pattoune chez soi</title>';
    echo '<link rel="icon" href="/assets/img/favicon.png"><link rel="stylesheet" href="/contrat/contrat.css?v=' . APP_VERSION . '"></head><body>';
    echo '<header class="top"><div class="wrap"><a class="marque" href="/"><img src="/assets/img/logo-pattoune.png" alt="" width="34" height="44"><span>Pattoune <em>chez soi</em></span></a>';
    if ($admin && est_admin()) {
        echo '<nav><a href="admin.php">Contrats</a><a href="admin.php?p=nouveau">Nouveau contrat</a><a href="admin.php?p=clients">Clients</a><a href="admin.php?p=parametres">Paramètres</a><a href="admin.php?p=sortir">Déconnexion</a></nav>';
    }
    echo '</div></header><main class="wrap">';
}

function pied_page(): void
{
    echo '</main><footer class="bas"><div class="wrap">Pattoune chez soi · SIRET ' . SIRET . ' · <a href="/">pattoune-chez-soi.fr</a></div></footer>';
    echo '<script src="/contrat/contrat.js?v=' . APP_VERSION . '"></script></body></html>';
}

function erreur_fatale(string $msg, int $code = 500): void
{
    http_response_code($code);
    entete_page('Erreur');
    echo '<div class="carte"><h1>Oups</h1><p>' . h($msg) . '</p></div>';
    pied_page();
    exit;
}

/* ---------- E-mails ---------- */

function envoyer_mail(string $a, string $sujet, string $texte, array $pieces = []): bool
{
    $p = parametres();
    $exp = $p['expediteur'];
    $repondre = $p['gardienne']['email'] ?? '';
    // Le serveur OVH n'a pas le droit d'envoyer « de la part de » Gmail, Hotmail, etc. : ces e-mails sont rejetés
    // ou classés en indésirables. On envoie donc depuis une adresse du site, et les réponses vont à l'adresse choisie.
    $domaine = preg_replace('/:\d+$/', '', preg_replace('/^www\./', '', strtolower($_SERVER['HTTP_HOST'] ?? 'pattoune-chez-soi.fr')));
    $dom_exp = strtolower(substr(strrchr($exp, '@') ?: '', 1));
    if ($dom_exp !== $domaine) {
        if (filter_var($exp, FILTER_VALIDATE_EMAIL) && !filter_var($repondre, FILTER_VALIDATE_EMAIL)) $repondre = $exp;
        $exp = 'contrat@' . $domaine;
    }
    if (!filter_var($a, FILTER_VALIDATE_EMAIL) || !filter_var($exp, FILTER_VALIDATE_EMAIL)) return false;
    $entetes = 'From: ' . mb_encode_mimeheader('Pattoune chez soi', 'UTF-8') . " <$exp>\r\n";
    if (filter_var($repondre, FILTER_VALIDATE_EMAIL)) $entetes .= "Reply-To: $repondre\r\n";
    $entetes .= 'Date: ' . date('r') . "\r\n";
    $entetes .= 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domaine . ">\r\n";
    $entetes .= "MIME-Version: 1.0\r\n";
    if (!$pieces) {
        $entetes .= "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
        $corps = $texte;
    } else {
        $b = 'pattoune_' . bin2hex(random_bytes(8));
        $entetes .= "Content-Type: multipart/mixed; boundary=\"$b\"";
        $corps = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n$texte\r\n";
        foreach ($pieces as $nom => [$type, $contenu]) {
            $corps .= "--$b\r\nContent-Type: $type; name=\"$nom\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$nom\"\r\n\r\n"
                . chunk_split(base64_encode($contenu)) . "\r\n";
        }
        $corps .= "--$b--";
    }
    $ok = @mail($a, mb_encode_mimeheader($sujet, 'UTF-8'), $corps, $entetes, '-f' . $exp);
    if (!$ok) error_log("Pattoune contrat : mail() a échoué vers $a");
    return $ok;
}

/* ---------- Fiches clients (mémoire pour pré-remplir les contrats) ---------- */
// Supprimer ou modifier une fiche ne touche jamais aux contrats déjà créés ni aux PDF signés.

/** Clés des champs mémorisés dans une fiche client : tout sauf le tarif, la période et « Fait à ». */
function cles_fiche(): array
{
    $out = [];
    foreach (modele_chat()['sections'] as $s) {
        if (!empty($s['admin'])) continue;
        foreach ($s['champs'] ?? [] as $f) if ($f['t'] !== 'fixe') $out[] = $f['k'];
    }
    return $out;
}

function clients(): array
{
    $f = data_dir() . '/clients.json';
    $l = lire_json($f);
    if ($l !== null) return $l;
    // Première utilisation : fiches créées à partir des contrats existants (le plus récent l'emporte)
    $l = [];
    foreach (array_reverse(tous_les_contrats()) as $c) memoriser_client($l, valeurs_finales($c), null);
    ecrire_json($f, $l);
    return $l;
}

function enregistrer_clients(array $l): void
{
    ecrire_json(data_dir() . '/clients.json', $l);
}

/** Crée ou met à jour la fiche (par id, sinon par e-mail, sinon par nom + prénom). Renvoie l'id. */
function memoriser_client(array &$l, array $valeurs, ?string $id): string
{
    $fiche = array_intersect_key($valeurs, array_flip(cles_fiche()));
    $email = mb_strtolower(trim($fiche['email'] ?? ''));
    $nom = mb_strtolower(trim(($fiche['prenom'] ?? '') . ' ' . ($fiche['nom'] ?? '')));
    if ($email === '' && $nom === '') return '';
    if ($id === null || !isset($l[$id])) {
        $id = null;
        foreach ($l as $k => $c) {
            $ce = mb_strtolower(trim($c['valeurs']['email'] ?? ''));
            $cn = mb_strtolower(trim(($c['valeurs']['prenom'] ?? '') . ' ' . ($c['valeurs']['nom'] ?? '')));
            if (($email !== '' && $ce === $email) || ($email === '' && $nom !== '' && $cn === $nom)) { $id = $k; break; }
        }
    }
    if ($id === null) { $id = bin2hex(random_bytes(5)); $l[$id] = ['cree_le' => time()]; }
    $l[$id]['valeurs'] = $fiche;
    $l[$id]['maj_le'] = time();
    return $id;
}

function libelle_client(array $c): string
{
    $v = $c['valeurs'];
    $n = trim(($v['prenom'] ?? '') . ' ' . ($v['nom'] ?? '')) ?: ($v['email'] ?? '?');
    return $n . (est_rempli($v['nom_animal'] ?? '') ? ' · ' . $v['nom_animal'] : '');
}
