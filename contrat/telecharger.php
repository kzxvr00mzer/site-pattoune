<?php
/* Téléchargement du PDF : client (avec son lien) ou Pattoune (connectée). */
define('PATTOUNE', 1);
require __DIR__ . '/lib/app.php';
require __DIR__ . '/lib/pdf.php';

function envoyer_fichier(string $contenu, string $nom, string $type = 'application/pdf'): void
{
    header('Content-Type: ' . $type);
    header('Content-Disposition: attachment; filename="' . $nom . '"');
    header('Content-Length: ' . strlen($contenu));
    echo $contenu;
    exit;
}

if (isset($_GET['t'])) {
    $c = contrat_par_jeton((string)$_GET['t']);
    if (!$c) erreur_fatale('Lien introuvable.', 404);
    $st = statut_contrat($c);
    if ($st === 'signe') {
        envoyer_fichier((string)file_get_contents(dossier_contrat($c['id']) . '/contrat-signe.pdf'), 'contrat-garde-' . $c['id'] . '-signe.pdf');
    }
    if ($st === 'en_attente') {
        envoyer_fichier(generer_pdf($c, valeurs_finales($c), null), 'contrat-garde-' . $c['id'] . '-projet.pdf');
    }
    erreur_fatale('Ce lien n\'est plus valable.', 410);
}

demarrer_session();
if (!est_admin()) { header('Location: admin.php'); exit; }
$c = charger_contrat((string)($_GET['id'] ?? ''));
if (!$c) erreur_fatale('Contrat introuvable.', 404);
$d = dossier_contrat($c['id']);
$f = $_GET['f'] ?? 'projet';
if ($f === 'signe' && is_file("$d/contrat-signe.pdf")) envoyer_fichier((string)file_get_contents("$d/contrat-signe.pdf"), 'contrat-garde-' . $c['id'] . '-signe.pdf');
if ($f === 'tsr' && is_file("$d/horodatage.tsr")) envoyer_fichier((string)file_get_contents("$d/horodatage.tsr"), 'contrat-garde-' . $c['id'] . '.tsr', 'application/timestamp-reply');
if ($f === 'projet') envoyer_fichier(generer_pdf($c, valeurs_finales($c), $c['statut'] === 'signe' ? $c['signature'] : null), 'contrat-garde-' . $c['id'] . '-projet.pdf');
erreur_fatale('Fichier introuvable.', 404);
