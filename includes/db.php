<?php
/**
 * db.php — Connexion PDO unique (singleton) vers la base MySQL commune `psi`.
 * Utilisée par toutes les pages et endpoints API de psi-admin.
 * Toutes les requêtes de l'application doivent passer par des requêtes préparées PDO.
 */

require_once __DIR__ . '/../config.php';

function getDB(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            if (MODE_DEBUG) {
                die('Erreur de connexion à la base de données : ' . $e->getMessage());
            }
            die('Erreur de connexion à la base de données. Veuillez contacter l\'administrateur.');
        }
    }

    return $pdo;
}
