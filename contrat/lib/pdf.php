<?php
/*
 * Génération du PDF du contrat (projet ou signé) avec FPDF.
 * Le texte est celui de modele_chat.php ; la dernière page d'un contrat signé est le certificat de signature.
 */
if (!defined('PATTOUNE')) { http_response_code(404); exit; }

require_once __DIR__ . '/fpdf/fpdf.php';
if (!defined('FPDF_FONTPATH')) define('FPDF_FONTPATH', __DIR__ . '/fpdf/font/');

function w1252(string $s): string
{
    $s = str_replace(["\u{2019}", "\u{2018}", "\u{201C}", "\u{201D}", "\u{2013}", "\u{2014}", "\u{00A0}", "\u{202F}"], ["'", "'", '"', '"', '-', '-', ' ', ' '], $s);
    $r = @iconv('UTF-8', 'windows-1252//TRANSLIT', $s);
    return $r === false ? mb_convert_encoding($s, 'Windows-1252', 'UTF-8') : $r;
}

class PdfContrat extends FPDF
{
    public $numero = '';
    public $projet = false;
    const BLEU = [63, 138, 147];
    const ENCRE = [65, 67, 67];
    const GRIS = [110, 113, 115];

    function Header()
    {
        $logo = dirname(__DIR__, 2) . '/assets/img/logo-pattoune.png';
        if (is_file($logo)) $this->Image($logo, 18, 9, 7);
        $this->SetXY(27, 11);
        $this->SetFont('Helvetica', 'B', 10);
        $this->SetTextColor(...self::ENCRE);
        $this->Cell(80, 5, w1252('Pattoune chez soi'));
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(...self::GRIS);
        $this->SetXY(110, 11);
        $this->Cell(82, 5, w1252('Contrat n° ' . $this->numero), 0, 0, 'R');
        if ($this->projet) {
            $this->SetXY(110, 15);
            $this->SetFont('Helvetica', 'B', 8);
            $this->SetTextColor(200, 70, 60);
            $this->Cell(82, 4, w1252('PROJET - NON SIGNÉ'), 0, 0, 'R');
        }
        $this->SetDrawColor(...self::BLEU);
        $this->SetLineWidth(0.3);
        $this->Line(18, 21, 192, 21);
        $this->SetY(26);
        $this->SetTextColor(...self::ENCRE);
    }

    function Footer()
    {
        $this->SetY(-15);
        $this->SetDrawColor(220, 222, 224);
        $this->Line(18, $this->GetY(), 192, $this->GetY());
        $this->SetFont('Helvetica', '', 7.5);
        $this->SetTextColor(...self::GRIS);
        $this->Cell(140, 6, w1252('Pattoune chez soi · N° SIRET ' . SIRET . ' · pattounechezsoi@gmail.com · pattoune-chez-soi.fr'));
        $this->Cell(34, 6, w1252('Page ' . $this->PageNo() . ' sur {nb}'), 0, 0, 'R');
    }

    function Titre(string $t)
    {
        if ($this->GetY() > 245) $this->AddPage();
        $this->Ln(3);
        $this->SetFont('Helvetica', 'B', 11.5);
        $this->SetTextColor(...self::BLEU);
        $this->Cell(0, 7, w1252($t), 0, 1);
        $this->SetDrawColor(...self::BLEU);
        $this->SetLineWidth(0.2);
        $this->Line(18, $this->GetY(), 60, $this->GetY());
        $this->Ln(2.5);
        $this->SetTextColor(...self::ENCRE);
    }

    function Para(string $t, string $style = '', float $taille = 9.5, float $retrait = 0)
    {
        $this->SetFont('Helvetica', $style, $taille);
        $this->SetX(18 + $retrait);
        $this->MultiCell(174 - $retrait, 4.6, w1252($t));
        $this->Ln(1);
    }

    /** Écrit un champ « Libellé : valeur » entre $x1 et $x2 (mm) ; renvoie le Y atteint. */
    function Champ(array $f, $v, float $x1, float $x2, float $y): float
    {
        $this->SetLeftMargin($x1);
        $this->SetRightMargin(210 - $x2);
        $this->SetXY($x1, $y);
        $this->SetFont('Helvetica', 'B', 9);
        $this->SetTextColor(...self::GRIS);
        $this->Write(5.2, w1252($f['l'] . ' : '));
        $this->SetTextColor(...self::ENCRE);
        $this->SetFont('Helvetica', '', 9.5);
        if ($f['t'] === 'choix' || $f['t'] === 'cases') {
            $coches = is_array($v) ? $v : [$v];
            foreach ($f['opts'] as $o) {
                if (!empty($f['lignes'])) { $this->Ln(5.6); $this->SetX($x1 + 3); }
                $largeur = $this->GetStringWidth(w1252($o)) + 9;
                if ($this->GetX() + $largeur > $x2) { $this->Ln(5.6); }
                $bx = $this->GetX() + 0.5;
                $by = $this->GetY() + 1.1;
                $this->SetDrawColor(...self::ENCRE);
                $this->SetLineWidth(0.25);
                $this->Rect($bx, $by, 3, 3);
                if (in_array($o, $coches, true)) {
                    $this->SetLineWidth(0.45);
                    $this->Line($bx + 0.5, $by + 0.5, $bx + 2.5, $by + 2.5);
                    $this->Line($bx + 2.5, $by + 0.5, $bx + 0.5, $by + 2.5);
                }
                $this->SetX($bx + 4.2);
                $this->Write(5.2, w1252($o) . '    ');
            }
        } elseif ($f['t'] === 'fixe') {
            $this->Write(5.2, w1252($f['valeur']));
        } else {
            $txt = valeur_lisible($f, $v);
            if ($txt === '') {
                $this->SetTextColor(185, 188, 190);
                $this->Write(5.2, str_repeat('.', 30));
                $this->SetTextColor(...self::ENCRE);
            } elseif ($f['t'] === 'long' || mb_strlen($txt) > 60) {
                $this->Ln(5.2);
                $this->SetX($x1 + 3);
                $this->SetLeftMargin($x1 + 3);
                $this->Write(5, w1252($txt));
            } else {
                $this->Write(5.2, w1252($txt));
            }
        }
        $this->Ln(6.2);
        $yfin = $this->GetY();
        $this->SetLeftMargin(18);
        $this->SetRightMargin(18);
        return $yfin;
    }

    function Champs(array $champs, array $v)
    {
        $n = count($champs);
        for ($i = 0; $i < $n; $i++) {
            $f = $champs[$i];
            if ($this->GetY() > 262) $this->AddPage();
            $y = $this->GetY();
            if (!empty($f['demi']) && $i + 1 < $n && !empty($champs[$i + 1]['demi'])) {
                $g = $champs[$i + 1];
                $y1 = $this->Champ($f, $v[$f['k']] ?? '', 18, 102, $y);
                $y2 = $this->Champ($g, $v[$g['k']] ?? '', 108, 192, $y);
                $this->SetY(max($y1, $y2));
                $i++;
            } else {
                $this->Champ($f, $v[$f['k'] ?? ''] ?? '', 18, 192, $y);
            }
        }
    }
}

/**
 * $signature : null pour un projet, sinon ['date' => ts, 'image' => base64 PNG, 'nom' => ..., 'empreinte' => ..., ...]
 */
function generer_pdf(array $c, array $v, ?array $signature): string
{
    $m = modele_chat();
    $pdf = new PdfContrat('P', 'mm', 'A4');
    $pdf->numero = $c['id'];
    $pdf->projet = $signature === null;
    $pdf->SetTitle(w1252($m['titre'] . ' - ' . $c['id']));
    $pdf->SetAuthor('Pattoune chez soi');
    $pdf->SetCreator('pattoune-chez-soi.fr/contrat');
    $pdf->SetMargins(18, 26, 18);
    $pdf->SetAutoPageBreak(true, 20);
    $pdf->AliasNbPages('{nb}');
    $pdf->AddPage();

    $pdf->SetFont('Times', 'B', 19);
    $pdf->SetTextColor(...PdfContrat::ENCRE);
    $pdf->Cell(0, 10, w1252($m['titre']), 0, 1, 'C');
    $pdf->Ln(1);
    $pdf->Para($m['intro'], 'I', 9.5);

    foreach ($m['sections'] as $s) {
        if (!empty($s['titre'])) $pdf->Titre($s['titre']);
        foreach ($s['textes'] ?? [] as $t) $pdf->Para($t);
        if (!empty($s['gardienne'])) {
            $g = $c['gardienne'];
            $pdf->Champs([
                ['k' => 'nom', 'l' => 'Nom', 't' => 'texte', 'demi' => true],
                ['k' => 'prenom', 'l' => 'Prénom', 't' => 'texte', 'demi' => true],
                ['k' => 'adresse', 'l' => 'Adresse', 't' => 'texte'],
                ['k' => 'cp', 'l' => 'Code postal', 't' => 'texte', 'demi' => true],
                ['k' => 'ville', 'l' => 'Ville', 't' => 'texte', 'demi' => true],
                ['k' => 'portable', 'l' => 'Portable', 't' => 'texte', 'demi' => true],
                ['k' => 'age', 'l' => 'Âge', 't' => 'texte', 'demi' => true],
                ['k' => 'email', 'l' => 'E-mail', 't' => 'texte'],
            ], $g);
        }
        if (!empty($s['conditions'])) {
            foreach ($s['conditions'] as [$type, $contenu]) {
                if ($pdf->GetY() > 255) $pdf->AddPage();
                if ($type === 'h') { $pdf->Ln(1); $pdf->Para($contenu, 'B', 9.5); }
                elseif ($type === 'p') $pdf->Para($contenu, '', 9);
                else foreach ($contenu as $li) $pdf->Para($li, '', 9, 5);
            }
            continue;
        }
        if (!empty($s['champs'])) $pdf->Champs($s['champs'], $v);
    }

    // Bloc des signatures
    if ($pdf->GetY() > 200) $pdf->AddPage();
    $pdf->Ln(4);
    $date = $signature ? date('d/m/Y', $signature['date']) : '..................';
    $pdf->Para('Fait à ' . ($v['fait_a'] ?: '..................') . ', le ' . $date . ', par voie électronique. Chaque partie reçoit un exemplaire du présent contrat au format PDF (article 1375 du code civil).', '', 9.5);
    $pdf->Ln(2);
    $y = $pdf->GetY();
    $cadres = [
        [18, 'Signature du propriétaire de l\'animal', $signature ? $signature['nom'] : nom_client($c), $signature['image'] ?? null,
            $signature ? 'Signé électroniquement le ' . date_fr($signature['date']) : 'En attente de signature'],
        [108, 'Signature de la personne en charge de la garde', trim($c['gardienne']['prenom'] . ' ' . $c['gardienne']['nom']), $c['signature_gardienne'] ?: null,
            'Signé électroniquement le ' . date_fr($c['cree_le'])],
    ];
    foreach ($cadres as [$x, $titre, $nom, $img, $mention]) {
        $pdf->SetDrawColor(200, 203, 205);
        $pdf->SetLineWidth(0.3);
        $pdf->Rect($x, $y, 84, 56);
        $pdf->SetXY($x + 3, $y + 2);
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->Cell(78, 5, w1252($titre), 0, 2);
        $pdf->SetFont('Helvetica', 'I', 9);
        $pdf->Cell(78, 5, w1252($img ? 'Lu et approuvé' : ''), 0, 2);
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->Cell(78, 5, w1252($nom), 0, 2);
        if ($img) {
            $tmp = tempnam(sys_get_temp_dir(), 'sig');
            file_put_contents($tmp, base64_decode($img));
            [$wi, $hi] = getimagesize($tmp);
            $h = 24; $w = $h * $wi / max(1, $hi);
            if ($w > 76) { $w = 76; $h = $w * $hi / $wi; }
            $pdf->Image($tmp, $x + 4, $y + 19, $w, $h, 'PNG');
            unlink($tmp);
        }
        $pdf->SetXY($x + 3, $y + 47);
        $pdf->SetFont('Helvetica', '', 7.5);
        $pdf->SetTextColor(...PdfContrat::GRIS);
        $pdf->MultiCell(78, 3.6, w1252($mention));
        $pdf->SetTextColor(...PdfContrat::ENCRE);
    }
    $pdf->SetY($y + 60);

    if ($signature) certificat($pdf, $c, $v, $signature);
    return $pdf->Output('S');
}

function certificat(PdfContrat $pdf, array $c, array $v, array $s): void
{
    $pdf->AddPage();
    $pdf->SetFont('Times', 'B', 16);
    $pdf->Cell(0, 9, w1252('Certificat de signature électronique'), 0, 1);
    $pdf->Para('Ce certificat fait partie du contrat. Il récapitule les éléments techniques qui permettent d\'identifier le signataire et de vérifier que le contrat n\'a pas été modifié après la signature (signature électronique simple, article 1367 du code civil et règlement européen eIDAS n° 910/2014).', '', 8.5);
    $lignes = [
        ['Contrat', $c['id'] . ' · modèle « ' . modele_chat()['titre'] . ' » version ' . modele_chat()['version']],
        ['Signataire', $s['nom']],
        ['E-mail du signataire', ($v['email'] ?? '') . ($s['email_verifie'] ? ' (vérifié par code à usage unique le ' . date_fr($s['email_verifie']) . ')' : ' (non vérifié par code)')],
        ['Date et heure de signature', date_fr($s['date']) . ' (heure de Paris), ' . gmdate('Y-m-d\TH:i:s\Z', $s['date']) . ' UTC'],
        ['Adresse IP', $s['ip']],
        ['Navigateur', $s['navigateur']],
        ['Consentement', 'Case « J\'ai lu et j\'approuve le contrat et ses conditions générales » cochée, nom saisi et signature manuscrite tracée à l\'écran.'],
        ['Empreinte du contenu (SHA-256)', $s['empreinte']],
        ['Empreinte du tracé de signature', hash('sha256', base64_decode($s['image']))],
        ['Personne en charge de la garde', trim($c['gardienne']['prenom'] . ' ' . $c['gardienne']['nom']) . ', signature apposée à l\'envoi du contrat le ' . date_fr($c['cree_le'])],
    ];
    foreach ($lignes as [$l, $val]) {
        $pdf->SetFont('Helvetica', 'B', 8.5);
        $pdf->SetTextColor(...PdfContrat::GRIS);
        $pdf->Cell(58, 4.8, w1252($l));
        $pdf->SetFont('Helvetica', '', 8.5);
        $pdf->SetTextColor(...PdfContrat::ENCRE);
        $pdf->MultiCell(116, 4.8, w1252($val));
        $pdf->Ln(0.8);
    }
    $pdf->Ln(2);
    $pdf->SetFont('Helvetica', 'B', 9.5);
    $pdf->Cell(0, 6, w1252('Journal des évènements'), 0, 1);
    foreach ($c['evenements'] as $e) {
        if ($pdf->GetY() > 268) $pdf->AddPage();
        $pdf->SetFont('Helvetica', '', 7.8);
        $pdf->SetTextColor(...PdfContrat::GRIS);
        $pdf->Cell(36, 4.2, w1252(date('d/m/Y H:i:s', strtotime($e['date']))));
        $pdf->SetTextColor(...PdfContrat::ENCRE);
        $pdf->MultiCell(138, 4.2, w1252($e['type'] . ($e['detail'] ? ' · ' . $e['detail'] : '') . ' · ' . $e['acteur'] . ' · IP ' . $e['ip']));
    }
    $pdf->Ln(3);
    $pdf->Para('Vérification : l\'empreinte SHA-256 de ce fichier PDF est communiquée dans l\'e-mail de confirmation envoyé aux deux parties et conservée dans le journal chaîné du serveur de Pattoune chez soi' . ($s['horodatage'] ?? false ? ', avec un jeton d\'horodatage RFC 3161 émis par un tiers' : '') . '. Toute modification du fichier change cette empreinte.', 'I', 8);
}
