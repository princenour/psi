<?php
/**
 * auth.php — Gestion de session, connexion/déconnexion, anti brute-force.
 * Système de connexion PROPRE à psi-admin (aucune session partagée avec psi-parents).
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/db.php';

session_name(SESSION_NAME);
if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        // 'cookie_secure' => true, // à activer en production (HTTPS)
    ]);
}

require_once __DIR__ . '/csrf.php';

/**
 * Retourne l'utilisateur connecté (tableau associatif) ou null.
 */
function utilisateur_connecte(): ?array
{
    return $_SESSION['utilisateur'] ?? null;
}

/**
 * Bloque l'accès à la page si aucun utilisateur n'est connecté.
 * Optionnellement, restreint l'accès à certains rôles.
 */
function require_auth(array $roles_autorises = []): array
{
    $user = utilisateur_connecte();
    if (!$user) {
        header('Location: /psi-admin/pages/login.php');
        exit;
    }
    if (!empty($roles_autorises) && !in_array($user['role'], $roles_autorises, true)) {
        http_response_code(403);
        die('Accès refusé : vous n\'avez pas les droits nécessaires pour accéder à cette page.');
    }
    return $user;
}

/**
 * Tente de connecter un utilisateur. Gère le compteur d'échecs et le verrouillage temporaire.
 * Retourne ['success' => bool, 'message' => string]
 */
function tenter_connexion(string $email, string $mot_de_passe): array
{
    $pdo = getDB();

    $stmt = $pdo->prepare(
        'SELECT id, etablissement_id, enseignant_id, nom, prenom, email, mot_de_passe, role, statut,
                tentatives_echouees, verrouille_jusqu_a
         FROM utilisateurs WHERE email = :email LIMIT 1'
    );
    $stmt->execute(['email' => $email]);
    $user = $stmt->fetch();

    if (!$user) {
        // Message volontairement générique (ne pas révéler si l'email existe)
        return ['success' => false, 'message' => 'Identifiants incorrects.'];
    }

    // Vérouillage actif ?
    if (!empty($user['verrouille_jusqu_a']) && strtotime($user['verrouille_jusqu_a']) > time()) {
        $minutes = ceil((strtotime($user['verrouille_jusqu_a']) - time()) / 60);
        return ['success' => false, 'message' => "Compte temporairement verrouillé. Réessayez dans {$minutes} min."];
    }

    if ($user['statut'] !== 'actif') {
        return ['success' => false, 'message' => 'Ce compte a été désactivé. Contactez la direction.'];
    }

    if (!password_verify($mot_de_passe, $user['mot_de_passe'])) {
        $tentatives = (int)$user['tentatives_echouees'] + 1;
        $verrouille_jusqu_a = null;

        if ($tentatives >= MAX_TENTATIVES_CONNEXION) {
            $verrouille_jusqu_a = date('Y-m-d H:i:s', time() + DUREE_VERROUILLAGE_MINUTES * 60);
            $tentatives = 0; // on repart à zéro après verrouillage
        }

        $upd = $pdo->prepare(
            'UPDATE utilisateurs SET tentatives_echouees = :t, verrouille_jusqu_a = :v WHERE id = :id'
        );
        $upd->execute(['t' => $tentatives, 'v' => $verrouille_jusqu_a, 'id' => $user['id']]);

        if ($verrouille_jusqu_a) {
            return ['success' => false, 'message' => 'Trop de tentatives échouées. Compte verrouillé ' . DUREE_VERROUILLAGE_MINUTES . ' minutes.'];
        }
        return ['success' => false, 'message' => 'Identifiants incorrects.'];
    }

    // Connexion réussie : réinitialiser le compteur, enregistrer la dernière connexion
    $upd = $pdo->prepare(
        'UPDATE utilisateurs SET tentatives_echouees = 0, verrouille_jusqu_a = NULL, derniere_connexion = NOW() WHERE id = :id'
    );
    $upd->execute(['id' => $user['id']]);

    session_regenerate_id(true);
    $_SESSION['utilisateur'] = [
        'id'               => $user['id'],
        'etablissement_id' => $user['etablissement_id'],
        'enseignant_id'    => $user['enseignant_id'] !== null ? (int)$user['enseignant_id'] : null,
        'nom'              => $user['nom'],
        'prenom'           => $user['prenom'],
        'email'            => $user['email'],
        'role'             => $user['role'],
    ];

    return ['success' => true, 'message' => 'Connexion réussie.'];
}

function deconnexion(): void
{
    $_SESSION = [];
    session_destroy();
}
