<?php
/* Affichage HTML des champs du contrat (espace admin et page client). */
if (!defined('PATTOUNE')) { http_response_code(404); exit; }

/** Un champ : modifiable (input) ou verrouillé (texte). */
function champ_html(array $f, $val, bool $modifiable): string
{
    $id = 'c_' . $f['k'];
    $req = !empty($f['req']) ? ' <abbr title="obligatoire">*</abbr>' : '';
    $classe = 'champ' . (!empty($f['demi']) ? ' demi' : '') . ($modifiable ? '' : ' fige');
    $aide = !empty($f['aide']) ? '<small>' . h($f['aide']) . '</small>' : '';
    if ($f['t'] === 'fixe') {
        return '<div class="' . $classe . ' fige"><span class="lib">' . h($f['l']) . '</span><span class="val">' . h($f['valeur']) . '</span></div>';
    }
    if (!$modifiable) {
        $txt = valeur_lisible($f, $val);
        return '<div class="' . $classe . '"><span class="lib">' . h($f['l']) . '</span><span class="val">' . ($txt === '' ? '<em>non renseigné</em>' : nl2br(h($txt))) . '</span></div>';
    }
    $nom = 'c[' . $f['k'] . ']';
    $html = '<div class="' . $classe . '">';
    if ($f['t'] === 'choix' || $f['t'] === 'cases') {
        $html .= '<fieldset><legend class="lib">' . h($f['l']) . $req . '</legend><div class="opts">';
        $coches = is_array($val) ? $val : [$val];
        foreach ($f['opts'] as $i => $o) {
            $type = $f['t'] === 'choix' ? 'radio' : 'checkbox';
            $n = $f['t'] === 'choix' ? $nom : $nom . '[]';
            $html .= '<label class="opt"><input type="' . $type . '"' . (!empty($f['req']) && $f['t'] === 'choix' && $i === 0 ? ' required' : '') . ' data-t="' . $type . '" name="' . h($n) . '" value="' . h($o) . '"' . (in_array($o, $coches, true) ? ' checked' : '') . '> ' . h($o) . '</label>';
        }
        if ($f['t'] === 'choix') $html .= '<button type="button" class="lien-mini" data-effacer="' . h($nom) . '">effacer</button>';
        $html .= '</div>' . $aide . '</fieldset></div>';
        return $html;
    }
    $html .= '<label class="lib" for="' . $id . '">' . h($f['l']) . $req . '</label>';
    $r = !empty($f['req']) ? ' required' : '';
    if ($f['t'] === 'long') {
        $html .= '<textarea id="' . $id . '" name="' . h($nom) . '" rows="3" maxlength="2000"' . $r . '>' . h($val) . '</textarea>';
    } else {
        $types = ['email' => 'email', 'tel' => 'tel', 'date' => 'date', 'nombre' => 'number', 'euros' => 'text'];
        $t = $types[$f['t']] ?? 'text';
        $extra = $f['t'] === 'euros' ? ' inputmode="decimal" placeholder="0,00"' : '';
        $extra .= $f['t'] === 'nombre' ? ' min="0" step="1"' : '';
        $extra .= $f['t'] === 'email' ? ' autocomplete="email"' : '';
        $html .= '<input id="' . $id . '" type="' . $t . '" name="' . h($nom) . '" value="' . h($val) . '" maxlength="200"' . $extra . $r . '>';
    }
    return $html . $aide . '</div>';
}

function gardienne_html(array $g): string
{
    $l = [
        'Nom' => trim(($g['prenom'] ?? '') . ' ' . ($g['nom'] ?? '')),
        'Ville' => trim(($g['cp'] ?? '') . ' ' . ($g['ville'] ?? '')),
        'Portable' => $g['portable'] ?? '',
        'E-mail' => $g['email'] ?? '',
    ];
    $html = '';
    foreach ($l as $k => $v) {
        $html .= '<div class="champ demi fige"><span class="lib">' . h($k) . '</span><span class="val">' . ($v !== '' ? h($v) : '<em>à compléter dans Paramètres</em>') . '</span></div>';
    }
    return $html;
}

function conditions_html(array $blocs): string
{
    $html = '<div class="conditions">';
    foreach ($blocs as [$t, $c]) {
        if ($t === 'h') $html .= '<h4>' . h($c) . '</h4>';
        elseif ($t === 'p') $html .= '<p>' . h($c) . '</p>';
        else { $html .= '<ul>'; foreach ($c as $li) $html .= '<li>' . h(ltrim($li, '- ')) . '</li>'; $html .= '</ul>'; }
    }
    return $html . '</div>';
}

/**
 * Le contrat complet en HTML.
 * $mode = 'admin' (tout modifiable), 'client' (seuls les champs vides hors tarif sont modifiables), 'lecture'.
 */
function contrat_html(array $valeurs_admin, array $valeurs_affichees, array $gardienne, string $mode): string
{
    $m = modele_chat();
    $fiche = $mode === 'fiche';
    if ($fiche) $mode = 'admin';
    $html = $fiche ? '' : '<p class="intro">' . h($m['intro']) . '</p>';
    foreach ($m['sections'] as $s) {
        if ($fiche && (!empty($s['admin']) || !empty($s['gardienne']) || !empty($s['conditions']) || empty($s['champs']) || $s['id'] === 'accord')) continue;
        $html .= '<section class="bloc" id="s-' . h($s['id']) . '">';
        if ($s['titre']) $html .= '<h3>' . h($s['titre']) . '</h3>';
        foreach ($s['textes'] ?? [] as $t) $html .= '<p>' . h($t) . '</p>';
        if (!empty($s['gardienne'])) $html .= '<div class="grille">' . gardienne_html($gardienne) . '</div>';
        if (!empty($s['conditions'])) $html .= conditions_html($s['conditions']);
        if (!empty($s['champs'])) {
            $html .= '<div class="grille">';
            foreach ($s['champs'] as $f) {
                $k = $f['k'];
                $val = $valeurs_affichees[$k] ?? ($mode === 'admin' ? ($f['defaut'] ?? '') : '');
                if ($mode === 'admin') $modif = true;
                else $modif = false;
                $html .= champ_html($f, $val, $modif && $f['t'] !== 'fixe');
            }
            $html .= '</div>';
        }
        $html .= '</section>';
    }
    return $html;
}

/** Champs obligatoires que Pattoune n'a pas remplis (le client ne peut pas signer tant qu'il en manque). */
function champs_manquants(array $valeurs): array
{
    $out = [];
    foreach (champs_modele() as $k => $f) {
        if (!empty($f['req']) && !est_rempli($valeurs[$k] ?? null)) $out[] = $f['l'];
    }
    return $out;
}
