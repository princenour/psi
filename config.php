<?php
/**
 * config.php — psi-admin
 * Configuration du Site 1 (Administration & Pédagogie).
 * Ce fichier pointe vers la base MySQL commune `psi`, partagée en lecture/écriture
 * avec psi-parents/ (chacun via sa propre connexion PDO — aucun fichier partagé).
 *
 * IMPORTANT : ne jamais committer ce fichier avec de vrais identifiants.
 * En production, dupliquer ce fichier en dehors du dépôt Git ou utiliser des variables d'environnement.
 */

// ---------------------------------------------------------------------
// Base de données MySQL (commune aux deux sites)
// ---------------------------------------------------------------------
define('DB_HOST', 'localhost');
define('DB_NAME', 'psi');
define('DB_USER', 'root');          // sous WampServer par défaut : root
define('DB_PASS', '');              // sous WampServer par défaut : mot de passe vide
define('DB_CHARSET', 'utf8mb4');

// ---------------------------------------------------------------------
// Établissement courant (mode mono-école ; en SaaS multi-écoles,
// cette valeur serait déterminée dynamiquement selon le sous-domaine)
// ---------------------------------------------------------------------
define('ETABLISSEMENT_ID', 1);

// ---------------------------------------------------------------------
// Sécurité
// ---------------------------------------------------------------------
define('SESSION_NAME', 'PSI_ADMIN_SESSION');
define('MAX_TENTATIVES_CONNEXION', 5);       // nombre d'échecs avant verrouillage
define('DUREE_VERROUILLAGE_MINUTES', 15);    // durée du verrouillage du compte

// ---------------------------------------------------------------------
// Kkiapay (paiement Mobile Money — MTN, Moov, Wave) — À COMPLÉTER
// ---------------------------------------------------------------------
define('KKIAPAY_PUBLIC_KEY', 'VOTRE_CLE_PUBLIQUE_KKIAPAY');
define('KKIAPAY_PRIVATE_KEY', 'VOTRE_CLE_PRIVEE_KKIAPAY');
define('KKIAPAY_SECRET', 'VOTRE_SECRET_KKIAPAY');
define('KKIAPAY_SANDBOX', true); // false en production

// ---------------------------------------------------------------------
// Africa's Talking (SMS) — À COMPLÉTER
// ---------------------------------------------------------------------
define('AT_USERNAME', 'VOTRE_USERNAME_AFRICASTALKING');
define('AT_API_KEY', 'VOTRE_API_KEY_AFRICASTALKING');
define('AT_SENDER_ID', 'PSI');

// ---------------------------------------------------------------------
// Chemins
// ---------------------------------------------------------------------
define('BASE_PATH', __DIR__);
define('UPLOAD_ELEVES_DIR', BASE_PATH . '/assets/uploads/eleves/');
define('UPLOAD_ELEVES_URL', '/psi-admin/assets/uploads/eleves/');

// ---------------------------------------------------------------------
// Fuseau horaire & affichage
// ---------------------------------------------------------------------
date_default_timezone_set('Africa/Lome');
define('DEVISE', 'FCFA');

// ---------------------------------------------------------------------
// Environnement (mettre à false en production pour masquer les erreurs)
// ---------------------------------------------------------------------
define('MODE_DEBUG', true);
if (MODE_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}
