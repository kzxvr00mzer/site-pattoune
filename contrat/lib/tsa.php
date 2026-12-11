<?php
/*
 * Horodatage RFC 3161 : un service tiers (par défaut FreeTSA) signe l'empreinte du PDF avec sa date.
 * Preuve indépendante que le PDF existait sous cette forme à cette date.
 * Vérification : openssl ts -verify -data contrat-signe.pdf -in horodatage.tsr -CAfile cacert.pem -untrusted tsa.crt
 */
if (!defined('PATTOUNE')) { http_response_code(404); exit; }

function requete_horodatage(string $sha256_binaire): string
{
    $algo = "\x30\x0d\x06\x09\x60\x86\x48\x01\x65\x03\x04\x02\x01\x05\x00";
    $empreinte = "\x30\x31" . $algo . "\x04\x20" . $sha256_binaire;
    $nonce = random_bytes(8);
    $nonce[0] = chr(ord($nonce[0]) & 0x7f | 0x01);
    $corps = "\x02\x01\x01" . $empreinte . "\x02\x08" . $nonce . "\x01\x01\xff";
    return "\x30" . chr(strlen($corps)) . $corps;
}

/** Lit la longueur DER à la position $i ; renvoie [longueur, position du contenu]. */
function der_longueur(string $d, int $i): array
{
    $o = ord($d[$i] ?? "\0");
    if ($o < 0x80) return [$o, $i + 1];
    $n = $o & 0x7f;
    $l = 0;
    for ($k = 1; $k <= $n; $k++) $l = ($l << 8) | ord($d[$i + $k] ?? "\0");
    return [$l, $i + 1 + $n];
}

/** Envoie la demande ; renvoie la réponse brute (.tsr) si le service l'a acceptée, sinon null. */
function horodater(string $fichier_pdf_contenu, string $url): ?string
{
    if (!function_exists('curl_init')) return null;
    $req = requete_horodatage(hash('sha256', $fichier_pdf_contenu, true));
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $req,
        CURLOPT_HTTPHEADER => ['Content-Type: application/timestamp-query'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_CONNECTTIMEOUT => 6,
    ]);
    $rep = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!is_string($rep) || $code !== 200 || strlen($rep) < 20 || $rep[0] !== "\x30") return null;
    // TimeStampResp ::= SEQUENCE { status SEQUENCE { INTEGER statut ... } ... } ; 0 = accordé, 1 = accordé avec modifications
    [, $i] = der_longueur($rep, 1);
    if (($rep[$i] ?? '') !== "\x30") return null;
    [, $j] = der_longueur($rep, $i + 1);
    if (($rep[$j] ?? '') !== "\x02") return null;
    [$l, $k] = der_longueur($rep, $j + 1);
    $statut = ord($rep[$k + $l - 1]);
    return ($statut === 0 || $statut === 1) ? $rep : null;
}
