<?php
/*
 * Modèle « Questionnaire & Contrat de garde Chat » (repris du contrat PDF de mai 2023).
 * Pour modifier le texte : changer ce fichier et augmenter 'version'.
 * Les contrats déjà signés gardent leur PDF : seule la version du modèle change pour les suivants.
 *
 * Types de champs : texte, long (plusieurs lignes), email, tel, date, nombre, euros, choix (un seul), cases (plusieurs).
 * 'demi' => deux champs côte à côte ; 'req' => obligatoire avant signature ;
 * section 'admin' => remplie uniquement par Pattoune (le client ne peut pas la modifier).
 */
if (!defined('PATTOUNE')) { http_response_code(404); exit; }

function modele_chat(): array
{
    static $m = null;
    if ($m) return $m;
    return $m = [
        'code' => 'garde-chat',
        'version' => '2023-05/2',
        'titre' => 'Questionnaire & Contrat de garde',
        'intro' => "Le contrat de garde est signé entre le propriétaire de l'animal et la personne en charge de la garde. Les engagements sont effectifs durant toute la durée de la garde.",
        'sections' => [
            ['id' => 'proprietaire', 'titre' => "Propriétaire de l'animal", 'champs' => [
                ['k' => 'nom', 'l' => 'Nom', 't' => 'texte', 'demi' => true, 'req' => true],
                ['k' => 'prenom', 'l' => 'Prénom', 't' => 'texte', 'demi' => true, 'req' => true],
                ['k' => 'adresse', 'l' => 'Adresse', 't' => 'texte', 'req' => true],
                ['k' => 'cp', 'l' => 'Code postal', 't' => 'texte', 'demi' => true, 'req' => true],
                ['k' => 'ville', 'l' => 'Ville', 't' => 'texte', 'demi' => true, 'req' => true],
                ['k' => 'telephone', 'l' => 'Téléphone', 't' => 'tel', 'demi' => true],
                ['k' => 'portable', 'l' => 'Portable', 't' => 'tel', 'demi' => true, 'req' => true],
                ['k' => 'email', 'l' => 'E-mail', 't' => 'email', 'req' => true, 'aide' => 'Le client y reçoit son code de signature puis le contrat signé.'],
            ]],
            ['id' => 'gardienne', 'titre' => 'Personne en charge de la garde', 'gardienne' => true, 'champs' => []],
            ['id' => 'accord', 'titre' => '', 'textes' => [
                "Entre le propriétaire de l'animal et la personne en charge de la garde désignés ci-dessus, il a été convenu et arrêté ce qui suit :",
                "Le propriétaire confie la garde de l'animal désigné ci-dessous, à la personne en charge de la garde, aux conditions stipulées par le présent contrat.",
            ], 'champs' => [
                ['k' => 'lieu', 'l' => "L'animal sera gardé", 't' => 'fixe', 'valeur' => "Au domicile du propriétaire de l'animal"],
            ]],
            ['id' => 'veterinaire', 'titre' => 'Vétérinaire habituel', 'champs' => [
                ['k' => 'veterinaire', 'l' => 'Vétérinaire (nom, adresse, téléphone)', 't' => 'long'],
            ]],
            ['id' => 'animal', 'titre' => 'Animal à garder', 'champs' => [
                ['k' => 'espece', 'l' => 'Animal', 't' => 'choix', 'opts' => ['Chat', 'Chien', 'Autre'], 'req' => true, 'demi' => true],
                ['k' => 'espece_autre', 'l' => 'Si autre, lequel ?', 't' => 'texte', 'demi' => true, 'aide' => 'Par exemple : lapin, cochon d\'Inde, oiseau'],
                ['k' => 'nb_chats', 'l' => "Nombre d'animaux", 't' => 'nombre', 'demi' => true],
                ['k' => 'race', 'l' => 'Race', 't' => 'texte', 'demi' => true],
                ['k' => 'nom_animal', 'l' => "Nom de l'animal (ou des animaux)", 't' => 'texte', 'req' => true],
                ['k' => 'sexe', 'l' => 'Sexe', 't' => 'cases', 'opts' => ['Mâle(s)', 'Femelle(s)'], 'demi' => true],
                ['k' => 'sterilisation', 'l' => 'Stérilisation', 't' => 'cases', 'opts' => ['Castré(s)', 'Stérilisée(s)'], 'demi' => true],
                ['k' => 'puce', 'l' => 'Numéro de puce électronique', 't' => 'texte'],
                ['k' => 'age', 'l' => 'Âge', 't' => 'texte', 'demi' => true],
                ['k' => 'poids', 'l' => 'Poids', 't' => 'texte', 'demi' => true],
                ['k' => 'taille', 'l' => 'Taille', 't' => 'choix', 'opts' => ['Petite taille', 'Moyenne taille', 'Grande taille']],
            ]],
            ['id' => 'nourriture', 'titre' => 'Nourriture', 'champs' => [
                ['k' => 'nourriture', 'l' => 'Que mange-t-il ?', 't' => 'texte'],
                ['k' => 'nb_repas', 'l' => 'Nombre de repas par jour', 't' => 'texte', 'demi' => true],
                ['k' => 'heure_repas', 'l' => 'À quelle heure', 't' => 'texte', 'demi' => true],
            ]],
            ['id' => 'sante', 'titre' => "Renseignements complémentaires sur l'animal", 'champs' => [
                ['k' => 'vaccins', 'l' => 'Est-il à jour de ses vaccins ?', 't' => 'choix', 'opts' => ['Oui', 'Non'], 'aide' => 'Joindre une photocopie du carnet de santé ou le carnet de santé.'],
                ['k' => 'probleme_sante', 'l' => 'A-t-il un problème de santé ?', 't' => 'long'],
                ['k' => 'traitement', 'l' => 'Suit-il un traitement ? Si oui, précisez lequel', 't' => 'long', 'aide' => 'Ordonnance à l\'appui si besoin.'],
                ['k' => 'antipuces', 'l' => 'Traitement anti-puces à jour', 't' => 'choix', 'opts' => ['Oui', 'Non'], 'demi' => true],
                ['k' => 'vermifuge', 'l' => 'Vermifuge', 't' => 'choix', 'opts' => ['Oui', 'Non'], 'demi' => true],
                ['k' => 'caractere', 'l' => 'Caractère(s), comportement(s)', 't' => 'long'],
                ['k' => 'litiere', 'l' => 'Litières nettoyées (si besoin)', 't' => 'choix', 'opts' => ['Tous les jours', 'Tous les X jours (chat d\'extérieur)'], 'demi' => true],
                ['k' => 'litiere_jours', 'l' => 'Si tous les X jours : X =', 't' => 'nombre', 'demi' => true],
            ]],
            ['id' => 'visite', 'titre' => 'La visite à domicile', 'champs' => [
                ['k' => 'nb_cles', 'l' => 'Nombre de clefs confiées', 't' => 'texte', 'demi' => true],
                ['k' => 'frequence', 'l' => 'Fréquence des visites', 't' => 'texte', 'demi' => true],
                ['k' => 'jours_heures', 'l' => 'Jours et heures de préférence', 't' => 'long'],
            ]],
            ['id' => 'tarif', 'titre' => 'Tarif et période de garde', 'admin' => true, 'champs' => [
                ['k' => 'date_debut', 'l' => 'La garde s\'effectue du', 't' => 'date', 'demi' => true],
                ['k' => 'date_fin', 'l' => 'Au', 't' => 'date', 'demi' => true],
                ['k' => 'nb_jours', 'l' => 'Soit (nombre de jours)', 't' => 'nombre', 'demi' => true],
                ['k' => 'visites_jour', 'l' => 'Visites par jour', 't' => 'nombre', 'demi' => true],
                ['k' => 'duree_visite', 'l' => 'Durée de chaque visite', 't' => 'texte', 'aide' => 'Par exemple : 30 min'],
                ['k' => 'frais_sup', 'l' => 'Frais supplémentaires éventuels', 't' => 'texte', 'demi' => true],
                ['k' => 'frais_sup_montant', 'l' => 'Montant des frais supplémentaires', 't' => 'euros', 'demi' => true],
                ['k' => 'total', 'l' => 'Total', 't' => 'euros', 'demi' => true],
                ['k' => 'verse_le', 'l' => 'Argent versé le', 't' => 'date', 'demi' => true],
                ['k' => 'solde', 'l' => 'Solde à régler', 't' => 'choix', 'opts' => ['La moitié de la somme au début de la garde et la seconde à la fin', 'Au début de la garde'], 'lignes' => true],
                ['k' => 'montant_1', 'l' => 'Si moitié : au début', 't' => 'euros', 'demi' => true],
                ['k' => 'montant_2', 'l' => 'et à la fin', 't' => 'euros', 'demi' => true],
                ['k' => 'montant_debut', 'l' => 'Si au début : montant', 't' => 'euros'],
            ]],
            ['id' => 'conditions', 'titre' => 'Conditions générales', 'conditions' => [
                ['p', 'Le contrat de garde est régi par les articles 1915 et suivants du code civil. Il s\'agit d\'un acte par lequel on reçoit la chose d\'autrui, à la charge de la garder et de la restituer.'],
                ['h', 'Responsabilités (article 1385 du code civil)'],
                ['p', 'Si des incidents surviennent durant la garde d\'un animal, c\'est la personne en charge de la garde, au moment des faits, qui est responsable de ces incidents. Cette responsabilité subsiste, même si l\'animal s\'échappe ou s\'égare. L\'assurance « responsabilité civile », incluse dans la plupart des contrats multirisques habitation, couvre les dommages que l\'animal peut causer à des tiers, dans le cadre d\'une prestation gratuite. Cette garantie n\'est plus acquise lorsque la prestation est effectuée moyennant rémunération. Il est donc important, dans ce cas, de demander une extension de garantie à son assureur ou de souscrire une assurance spécifique.'],
                ['h', 'Obligations de la personne en charge de la garde'],
                ['li', [
                    '1. Restituer l\'animal et tous ses accessoires à son propriétaire à la fin de la garde.',
                    '2. S\'occuper correctement de l\'animal confié, le nourrir, le tenir propre, lui prodiguer les soins nécessaires et le conduire chez un vétérinaire si besoin.',
                    '3. Tenir informé le propriétaire en cas de soucis.',
                ]],
                ['h', 'Obligations du propriétaire de l\'animal'],
                ['p', '1. Rémunération'],
                ['li', [
                    '- Si le contrat prévoit une rémunération, le propriétaire devra payer la somme convenue.',
                    '- Si le contrat prévoit la gratuité du service, mais que celui en charge de la garde a dû effectuer des dépenses pour l\'entretien de l\'animal (frais de vétérinaires ou autres), le propriétaire sera tenu de les lui rembourser.',
                    '- Si le propriétaire ne paie pas la rémunération prévue, celui en charge de la garde pourra conserver l\'animal tant que la rémunération n\'aura pas été perçue (article 1948).',
                ]],
                ['p', '2. Non-respect des dates'],
                ['li', [
                    'Le propriétaire s\'engage à récupérer l\'animal à la date prévue au présent contrat. Si ce n\'est pas le cas, le propriétaire de l\'animal sera tenu de verser une indemnité égale au tarif de garde prévu au présent contrat, par jour de retard, majorée d\'une pénalité de 20 %.',
                    'Un animal non repris à la date prévue au contrat sera considéré comme abandonné et pourra entraîner des poursuites pour abandon.',
                ]],
                ['p', '3. Frais vétérinaires'],
                ['li', [
                    'La personne en charge de la garde est habilitée à engager les frais de vétérinaires qu\'elle estimera nécessaires pour la bonne santé et la sauvegarde de l\'animal. Le propriétaire de l\'animal s\'engage à lui rembourser la totalité des frais engagés.',
                ]],
                ['h', 'Cas particulier des chiens dangereux'],
                ['p', 'La détention de chiens dressés à l\'attaque ou de certaines races réputées dangereuses nécessite une autorisation spéciale ou un certificat de capacité. La personne en charge de la garde doit, elle aussi, avoir cette autorisation. Cette détention doit être déclarée à la mairie du lieu de résidence du propriétaire de l\'animal ou de celui qui le détient, s\'il est différent. Ces catégories de chiens peuvent faire l\'objet d\'une exclusion au titre de la garantie responsabilité civile incluse dans les contrats multirisques habitation. Renseignez-vous auprès de votre assureur.'],
                ['h', 'Cas des personnes mineures'],
                ['p', 'Si la garde de l\'animal est confiée à une personne mineure, le présent contrat doit être signé par l\'un des parents (ou représentant légal), ou une autorisation parentale doit être fournie.'],
            ]],
            ['id' => 'observations', 'titre' => 'Observations éventuelles', 'champs' => [
                ['k' => 'observations', 'l' => 'Observations', 't' => 'long'],
                ['k' => 'trouve', 'l' => 'Comment m\'avez-vous trouvée ? (Google, bouche à oreille, carte de visite, etc.)', 't' => 'texte'],
            ]],
            ['id' => 'fait', 'titre' => '', 'admin' => true, 'champs' => [
                ['k' => 'fait_a', 'l' => 'Fait à', 't' => 'texte', 'defaut' => 'Pau'],
            ]],
        ],
    ];
}

/** Titre du contrat selon l'animal choisi : « ... de garde Chat » ou « ... de garde Chien ». */
function titre_contrat(array $v): string
{
    $e = $v['espece'] ?? '';
    if ($e === 'Autre') $e = trim((string)($v['espece_autre'] ?? '')) !== '' ? mb_convert_case(trim($v['espece_autre']), MB_CASE_TITLE) : 'Animal';
    return modele_chat()['titre'] . ' ' . ($e !== '' ? $e : 'Animal');
}

/** Tous les champs du modèle, indexés par clé, avec l'info « réservé à Pattoune ». */
function champs_modele(): array
{
    $out = [];
    foreach (modele_chat()['sections'] as $s) {
        foreach ($s['champs'] ?? [] as $f) {
            if ($f['t'] === 'fixe') continue;
            $f['admin_seul'] = !empty($s['admin']);
            $out[$f['k']] = $f;
        }
    }
    return $out;
}

/** Lit et nettoie les valeurs envoyées par un formulaire, pour les champs autorisés. */
function lire_valeurs(array $post, array $cles): array
{
    $champs = champs_modele();
    $v = [];
    foreach ($cles as $k) {
        $f = $champs[$k];
        $brut = $post['c'][$k] ?? null;
        if ($f['t'] === 'cases') {
            $v[$k] = array_values(array_intersect($f['opts'], is_array($brut) ? $brut : []));
        } elseif ($f['t'] === 'choix') {
            $v[$k] = in_array($brut, $f['opts'], true) ? $brut : '';
        } else {
            $s = trim(str_replace("\r", '', (string)$brut));
            $max = $f['t'] === 'long' ? 2000 : 200;
            $v[$k] = mb_substr($s, 0, $max);
        }
    }
    return $v;
}

/** Valeur lisible d'un champ (pour le PDF et l'affichage). */
function valeur_lisible(array $f, $v): string
{
    if (is_array($v)) return implode(', ', $v);
    $v = (string)$v;
    if ($v === '') return '';
    if ($f['t'] === 'date' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) return "$m[3]/$m[2]/$m[1]";
    if ($f['t'] === 'euros') return str_replace('.', ',', $v) . ' €';
    return $v;
}
