# Espace contrats (signature en ligne)

Adresse : `https://pattoune-chez-soi.fr/contrat/` (page non indexée, protégée par mot de passe).

## Utilisation
1. **Première visite** : choisir le mot de passe, puis dans *Paramètres* saisir les informations d'Alicia et tracer sa signature (elle est apposée sur chaque contrat créé).
2. **Nouveau contrat** : remplir ce qu'on sait. Les champs vides pourront être complétés par le client ; le tarif, la période et « Fait à » ne sont modifiables que par Pattoune.
3. **Envoyer le lien** (Copier, e-mail ou SMS). Le client vérifie, complète, reçoit un code par e-mail, coche « Lu et approuvé » et signe au doigt.
4. Le PDF signé est envoyé par e-mail au client et à la gardienne, et reste téléchargeable dans l'espace.

## Preuve de signature
- PDF signé avec une page « Certificat de signature » : nom, e-mail vérifié par code, date et heure, IP, navigateur, empreinte SHA-256 du contenu, journal des évènements.
- Empreinte SHA-256 du PDF dans l'e-mail envoyé aux deux parties.
- Journal global chaîné `journal.log` (chaque ligne contient l'empreinte de la précédente : une ligne modifiée casse la chaîne).
- Option : jeton d'horodatage RFC 3161 d'un tiers (FreeTSA). Vérification :
  `openssl ts -verify -data contrat.pdf -in contrat.tsr -CAfile cacert.pem -untrusted tsa.crt` (certificats sur freetsa.org).

## Technique
- PHP 7.4 ou plus (OVH : vérifier `.ovhconfig`), sans base de données, sans Composer. PDF généré avec FPDF 1.9 (`contrat/lib/fpdf`, licence libre).
- Texte du contrat : `contrat/lib/modele_chat.php` (augmenter `version` à chaque modification).
- Données (contrats, PDF signés, paramètres, mot de passe haché) : dossier `pattoune-contrats/` **à côté** de `www/`, donc jamais accessible en ligne ni dans Git. Secours si impossible : `contrat/_donnees/` (bloqué par .htaccess, ignoré par Git). **À sauvegarder** (FTP) de temps en temps.
- Les contrats signés ne peuvent pas être supprimés depuis l'espace.
- E-mails envoyés par `mail()` d'OVH depuis `contrat@pattoune-chez-soi.fr` (modifiable dans Paramètres ; tester avec le bouton « e-mail de test »).
