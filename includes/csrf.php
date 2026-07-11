<?php
/**
 * csrf.php — Génération et vérification des jetons CSRF.
 * A inclure après le démarrage de session (includes/auth.php).
 */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token()) . '">';
}

/**
 * Vérifie le jeton CSRF fourni (POST ou header X-CSRF-Token pour l'AJAX).
 * Termine la requête avec une erreur 403 JSON si invalide.
 */
function csrf_verify(?string $token): bool
{
    if (empty($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function csrf_verify_or_die(): void
{
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!csrf_verify($token)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Jeton de sécurité invalide. Veuillez recharger la page.']);
        exit;
    }
}
