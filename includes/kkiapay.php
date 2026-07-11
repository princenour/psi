<?php
/**
 * includes/kkiapay.php — Intégration Kkiapay (Mobile Money : MTN, Moov, Wave).
 *
 * Flux retenu :
 *   1. Le navigateur ouvre le widget Kkiapay (JS, clé PUBLIQUE) qui gère le paiement
 *      directement avec l'opérateur choisi par le parent/la famille.
 *   2. Le widget renvoie un transactionId côté client.
 *   3. Le serveur (ce fichier) vérifie CETTE transaction auprès de l'API Kkiapay avec la
 *      clé PRIVÉE avant de la considérer comme valide — on ne fait jamais confiance
 *      au seul retour JS pour valider un encaissement.
 */

require_once __DIR__ . '/../config.php';

/**
 * Interroge l'API Kkiapay pour vérifier le statut réel d'une transaction.
 * Retourne le tableau de réponse Kkiapay, ou null en cas d'échec réseau.
 */
function kkiapay_verifier_transaction(string $transactionId): ?array
{
    $url = KKIAPAY_SANDBOX
        ? 'https://api-sandbox.kkiapay.me/api/v1/transactions/status'
        : 'https://api.kkiapay.me/api/v1/transactions/status';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['transactionId' => $transactionId]),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'x-api-key: ' . KKIAPAY_PUBLIC_KEY,
            'x-private-key: ' . KKIAPAY_PRIVATE_KEY,
        ],
        CURLOPT_TIMEOUT => 15,
    ]);

    $reponse = curl_exec($ch);
    $erreur = curl_error($ch);
    curl_close($ch);

    if ($erreur || !$reponse) {
        error_log('Kkiapay: erreur de vérification transaction - ' . $erreur);
        return null;
    }

    $data = json_decode($reponse, true);
    return is_array($data) ? $data : null;
}

/**
 * Détermine l'opérateur (mtn/moov/wave) à partir de la réponse Kkiapay.
 */
function kkiapay_operateur_depuis_reponse(array $reponse): ?string
{
    $methode = strtolower($reponse['method'] ?? $reponse['paymentMethod'] ?? '');
    if (str_contains($methode, 'mtn')) return 'mtn';
    if (str_contains($methode, 'moov')) return 'moov';
    if (str_contains($methode, 'wave')) return 'wave';
    return null;
}
