<?php
/**
 * includes/sms.php — Intégration Africa's Talking (envoi de SMS).
 * Utilisée pour les relances d'impayés et les alertes aux parents.
 */

require_once __DIR__ . '/../config.php';

/**
 * Envoie un SMS via l'API Africa's Talking.
 * Retourne ['success' => bool, 'reponse' => string] — la réponse brute est conservée
 * pour être journalisée dans relances_sms.reponse_fournisseur.
 */
function envoyer_sms(string $telephone, string $message): array
{
    $url = 'https://api.africastalking.com/version1/messaging';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'username' => AT_USERNAME,
            'to' => $telephone,
            'message' => $message,
            'from' => AT_SENDER_ID,
        ]),
        CURLOPT_HTTPHEADER => [
            'apiKey: ' . AT_API_KEY,
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json',
        ],
        CURLOPT_TIMEOUT => 15,
    ]);

    $reponse = curl_exec($ch);
    $erreur = curl_error($ch);
    curl_close($ch);

    if ($erreur || !$reponse) {
        return ['success' => false, 'reponse' => $erreur ?: 'Aucune réponse du fournisseur SMS.'];
    }

    $data = json_decode($reponse, true);
    $statut = $data['SMSMessageData']['Recipients'][0]['status'] ?? '';
    $succes = stripos($statut, 'Success') !== false;

    return ['success' => $succes, 'reponse' => $reponse];
}
