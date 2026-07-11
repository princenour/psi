<?php
/**
 * api/matieres_api.php — Catalogue des matières + affectation par classe
 * (coefficient, enseignant responsable) dans matieres_classes.
 *
 * Actions :
 *   - catalogue_lister / catalogue_creer
 *   - affectations_lister (par classe) / affectations_options (matières + enseignants dispo)
 *   - affecter (créer/mettre à jour une ligne matieres_classes)
 *   - retirer
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

$user = utilisateur_connecte();
if (!$user) {
    json_response(false, 'Session expirée. Veuillez vous reconnecter.', [], 401);
}

$pdo = getDB();
$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {

    case 'catalogue_lister':
        $stmt = $pdo->prepare('SELECT id, nom, code, categorie FROM matieres WHERE etablissement_id = :e ORDER BY nom');
        $stmt->execute(['e' => $user['etablissement_id']]);
        json_response(true, '', ['matieres' => $stmt->fetchAll()]);
        break;

    case 'catalogue_creer':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Droits insuffisants.', [], 403);
        }
        $nom = trim($_POST['nom'] ?? '');
        $categorie = $_POST['categorie'] ?? 'autre';
        if ($nom === '' || !in_array($categorie, ['litteraire', 'scientifique', 'sportive', 'autre'], true)) {
            json_response(false, 'Nom de matière invalide.', [], 422);
        }
        try {
            $stmt = $pdo->prepare('INSERT INTO matieres (etablissement_id, nom, code, categorie) VALUES (:e, :nom, :code, :cat)');
            $stmt->execute([
                'e' => $user['etablissement_id'],
                'nom' => $nom,
                'code' => trim($_POST['code'] ?? '') ?: null,
                'cat' => $categorie,
            ]);
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                json_response(false, 'Cette matière existe déjà.', [], 422);
            }
            json_response(false, 'Erreur lors de la création.', [], 500);
        }
        json_response(true, 'Matière ajoutée au catalogue.', ['id' => (int)$pdo->lastInsertId()]);
        break;

    case 'affectations_lister':
        $classeId = (int)($_GET['classe_id'] ?? 0);
        // Correctif sécurité : aucune vérification d'établissement n'était faite ici,
        // ce qui permettait de consulter les affectations matière/enseignant d'une
        // classe appartenant à un AUTRE établissement en changeant classe_id.
        $verifClasse = $pdo->prepare('SELECT id FROM classes WHERE id = :c AND etablissement_id = :e');
        $verifClasse->execute(['c' => $classeId, 'e' => $user['etablissement_id']]);
        if (!$verifClasse->fetch()) {
            json_response(false, 'Classe introuvable.', [], 404);
        }
        $stmt = $pdo->prepare(
            "SELECT mc.id, m.id AS matiere_id, m.nom AS matiere, mc.coefficient,
                    mc.enseignant_id, CONCAT(e.prenom, ' ', e.nom) AS enseignant
             FROM matieres_classes mc
             JOIN matieres m ON m.id = mc.matiere_id
             LEFT JOIN enseignants e ON e.id = mc.enseignant_id
             WHERE mc.classe_id = :c
             ORDER BY m.nom"
        );
        $stmt->execute(['c' => $classeId]);
        json_response(true, '', ['affectations' => $stmt->fetchAll()]);
        break;

    case 'affectations_options':
        $matieres = $pdo->prepare('SELECT id, nom FROM matieres WHERE etablissement_id = :e ORDER BY nom');
        $matieres->execute(['e' => $user['etablissement_id']]);

        $enseignants = $pdo->prepare("SELECT id, nom, prenom FROM enseignants WHERE etablissement_id = :e AND statut = 'actif' ORDER BY nom");
        $enseignants->execute(['e' => $user['etablissement_id']]);

        json_response(true, '', [
            'matieres' => $matieres->fetchAll(),
            'enseignants' => $enseignants->fetchAll(),
        ]);
        break;

    case 'affecter':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Droits insuffisants.', [], 403);
        }

        $classeId = (int)($_POST['classe_id'] ?? 0);
        $matiereId = (int)($_POST['matiere_id'] ?? 0);
        $coefficient = (float)($_POST['coefficient'] ?? 0);
        $enseignantId = !empty($_POST['enseignant_id']) ? (int)$_POST['enseignant_id'] : null;

        if ($classeId <= 0 || $matiereId <= 0 || $coefficient <= 0) {
            json_response(false, 'Veuillez sélectionner une matière et un coefficient valide (> 0).', [], 422);
        }

        // Vérifie que la classe appartient à l'établissement de l'utilisateur
        $check = $pdo->prepare('SELECT id FROM classes WHERE id = :id AND etablissement_id = :e');
        $check->execute(['id' => $classeId, 'e' => $user['etablissement_id']]);
        if (!$check->fetch()) {
            json_response(false, 'Classe invalide.', [], 422);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO matieres_classes (classe_id, matiere_id, enseignant_id, coefficient)
             VALUES (:c, :m, :ens, :coef)
             ON DUPLICATE KEY UPDATE enseignant_id = :ens2, coefficient = :coef2'
        );
        $stmt->execute([
            'c' => $classeId, 'm' => $matiereId, 'ens' => $enseignantId, 'coef' => $coefficient,
            'ens2' => $enseignantId, 'coef2' => $coefficient,
        ]);

        json_response(true, 'Matière affectée à la classe.');
        break;

    case 'retirer':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Droits insuffisants.', [], 403);
        }
        $id = (int)($_POST['id'] ?? 0);

        // Correctif sécurité : ni la vérification d'existence des notes, ni la
        // suppression, ne vérifiaient l'établissement — un utilisateur direction/
        // secrétariat d'un établissement pouvait supprimer une affectation
        // matière/classe d'un AUTRE établissement en devinant son id.
        $verif = $pdo->prepare(
            'SELECT mc.matiere_id, mc.classe_id FROM matieres_classes mc
             JOIN classes cl ON cl.id = mc.classe_id
             WHERE mc.id = :id AND cl.etablissement_id = :e'
        );
        $verif->execute(['id' => $id, 'e' => $user['etablissement_id']]);
        $affectation = $verif->fetch();
        if (!$affectation) {
            json_response(false, 'Affectation introuvable.', [], 404);
        }

        $check = $pdo->prepare(
            'SELECT COUNT(*) c FROM notes WHERE matiere_id = :m AND classe_id = :c'
        );
        $check->execute(['m' => $affectation['matiere_id'], 'c' => $affectation['classe_id']]);
        if ((int)$check->fetch()['c'] > 0) {
            json_response(false, 'Impossible : des notes existent déjà pour cette matière dans cette classe.', [], 422);
        }

        $del = $pdo->prepare(
            'DELETE mc FROM matieres_classes mc
             JOIN classes cl ON cl.id = mc.classe_id
             WHERE mc.id = :id AND cl.etablissement_id = :e'
        );
        $del->execute(['id' => $id, 'e' => $user['etablissement_id']]);
        json_response(true, 'Affectation retirée.');
        break;

    default:
        json_response(false, 'Action inconnue.', [], 400);
}
