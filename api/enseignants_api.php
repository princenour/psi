<?php
/**
 * api/enseignants_api.php — Endpoint JSON pour le CRUD enseignants.
 * Actions : lister, creer, modifier, supprimer
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/perimetre.php';

header('Content-Type: application/json; charset=utf-8');

$user = utilisateur_connecte();
if (!$user) {
    json_response(false, 'Session expirée. Veuillez vous reconnecter.', [], 401);
}

$pdo = getDB();
$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {

    case 'lister':
        // Correctif sécurité : cette action alimente une page masquée aux
        // enseignants dans le menu (pages/enseignants/liste.php), mais restait
        // accessible en appel direct — exposant l'annuaire complet (téléphones
        // personnels inclus) de tous les enseignants de l'établissement.
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            refuserAccesPerimetre($pdo, $user, 'enseignants_api.php?action=lister — réservé direction/secrétariat');
        }

        $q = trim($_GET['q'] ?? '');
        $where = 'etablissement_id = :e';
        $params = ['e' => $user['etablissement_id']];
        if ($q !== '') {
            $where .= ' AND (nom LIKE :q OR prenom LIKE :q OR specialite LIKE :q)';
            $params['q'] = '%' . $q . '%';
        }
        $stmt = $pdo->prepare("SELECT id, matricule, nom, prenom, specialite, telephone, photo, statut FROM enseignants WHERE $where ORDER BY nom, prenom");
        $stmt->execute($params);
        $liste = $stmt->fetchAll();
        foreach ($liste as &$l) {
            $l['photo_url'] = !empty($l['photo']) ? '/psi-admin/assets/uploads/enseignants/' . $l['photo'] : null;
        }
        json_response(true, '', ['enseignants' => $liste]);
        break;

    case 'creer':
        csrf_verify_or_die();
        if ($user['role'] !== 'direction') {
            json_response(false, 'Seule la direction peut ajouter un enseignant.', [], 403);
        }

        $nom = trim($_POST['nom'] ?? '');
        $prenom = trim($_POST['prenom'] ?? '');
        $sexe = $_POST['sexe'] ?? '';
        $telephone = trim($_POST['telephone'] ?? '');

        if ($nom === '' || $prenom === '' || !in_array($sexe, ['M', 'F'], true) || $telephone === '') {
            json_response(false, 'Veuillez remplir tous les champs obligatoires.', [], 422);
        }

        $creerCompte = !empty($_POST['creer_compte']);
        $motDePasse = $_POST['mot_de_passe'] ?? '';
        if ($creerCompte && strlen($motDePasse) < 8) {
            json_response(false, 'Le mot de passe du compte doit contenir au moins 8 caractères.', [], 422);
        }
        if ($creerCompte && empty($_POST['email'])) {
            json_response(false, 'Un email est requis pour créer un compte de connexion.', [], 422);
        }

        try {
            $photo = null;
            if (!empty($_FILES['photo']['name'])) {
                $ancienDir = UPLOAD_ELEVES_DIR; // réutilise la logique de traiterUploadPhoto
                // Upload manuel car dossier différent (enseignants)
                $extensionsAutorisees = ['jpg', 'jpeg', 'png', 'webp'];
                $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, $extensionsAutorisees, true)) {
                    json_response(false, 'Format de photo non autorisé.', [], 422);
                }
                $photo = 'ens_' . bin2hex(random_bytes(8)) . '.' . $ext;
                move_uploaded_file($_FILES['photo']['tmp_name'], BASE_PATH . '/assets/uploads/enseignants/' . $photo);
            }

            $pdo->beginTransaction();

            // Génération matricule enseignant
            $annee = date('Y');
            $c = $pdo->prepare("SELECT COUNT(*) c FROM enseignants WHERE etablissement_id = :e AND matricule LIKE :p");
            $c->execute(['e' => $user['etablissement_id'], 'p' => "ENS{$annee}%"]);
            $matricule = sprintf('ENS%s%04d', $annee, (int)$c->fetch()['c'] + 1);

            $stmt = $pdo->prepare(
                'INSERT INTO enseignants (etablissement_id, matricule, nom, prenom, sexe, date_naissance, telephone, email, specialite, photo, statut)
                 VALUES (:e, :mat, :nom, :prenom, :sexe, :dn, :tel, :email, :spec, :photo, "actif")'
            );
            $stmt->execute([
                'e' => $user['etablissement_id'],
                'mat' => $matricule,
                'nom' => $nom,
                'prenom' => $prenom,
                'sexe' => $sexe,
                'dn' => ($_POST['date_naissance'] ?? '') ?: null,
                'tel' => $telephone,
                'email' => trim($_POST['email'] ?? '') ?: null,
                'spec' => trim($_POST['specialite'] ?? '') ?: null,
                'photo' => $photo,
            ]);
            $enseignantId = (int)$pdo->lastInsertId();

            if ($creerCompte) {
                $hash = password_hash($motDePasse, PASSWORD_BCRYPT);
                $stmtU = $pdo->prepare(
                    'INSERT INTO utilisateurs (etablissement_id, enseignant_id, nom, prenom, email, mot_de_passe, role)
                     VALUES (:e, :ens, :nom, :prenom, :email, :pass, "enseignant")'
                );
                $stmtU->execute([
                    'e' => $user['etablissement_id'],
                    'ens' => $enseignantId,
                    'nom' => $nom,
                    'prenom' => $prenom,
                    'email' => trim($_POST['email']),
                    'pass' => $hash,
                ]);
            }

            $pdo->commit();
        } catch (PDOException $ex) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            if ($ex->getCode() === '23000') {
                json_response(false, 'Cet email est déjà utilisé par un autre compte.', [], 422);
            }
            json_response(false, 'Erreur lors de l\'enregistrement.', [], 500);
        }

        json_response(true, "Enseignant ajouté avec succès (matricule {$matricule}).", ['id' => $enseignantId]);
        break;

    case 'modifier':
        csrf_verify_or_die();
        if ($user['role'] !== 'direction') {
            json_response(false, 'Droits insuffisants.', [], 403);
        }

        $id = (int)($_POST['id'] ?? 0);
        $stmtCheck = $pdo->prepare('SELECT photo FROM enseignants WHERE id = :id AND etablissement_id = :e');
        $stmtCheck->execute(['id' => $id, 'e' => $user['etablissement_id']]);
        $existant = $stmtCheck->fetch();
        if (!$existant) {
            json_response(false, 'Enseignant introuvable.', [], 404);
        }

        $photo = $existant['photo'];
        if (!empty($_FILES['photo']['name'])) {
            $extensionsAutorisees = ['jpg', 'jpeg', 'png', 'webp'];
            $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $extensionsAutorisees, true)) {
                if ($photo && file_exists(BASE_PATH . '/assets/uploads/enseignants/' . $photo)) {
                    @unlink(BASE_PATH . '/assets/uploads/enseignants/' . $photo);
                }
                $photo = 'ens_' . bin2hex(random_bytes(8)) . '.' . $ext;
                move_uploaded_file($_FILES['photo']['tmp_name'], BASE_PATH . '/assets/uploads/enseignants/' . $photo);
            }
        }

        $stmt = $pdo->prepare(
            'UPDATE enseignants SET nom=:nom, prenom=:prenom, sexe=:sexe, date_naissance=:dn,
                telephone=:tel, email=:email, specialite=:spec, photo=:photo, statut=:statut
             WHERE id=:id AND etablissement_id=:e'
        );
        $stmt->execute([
            'nom' => trim($_POST['nom'] ?? ''),
            'prenom' => trim($_POST['prenom'] ?? ''),
            'sexe' => $_POST['sexe'] ?? 'M',
            'dn' => ($_POST['date_naissance'] ?? '') ?: null,
            'tel' => trim($_POST['telephone'] ?? ''),
            'email' => trim($_POST['email'] ?? '') ?: null,
            'spec' => trim($_POST['specialite'] ?? '') ?: null,
            'photo' => $photo,
            'statut' => $_POST['statut'] ?? 'actif',
            'id' => $id,
            'e' => $user['etablissement_id'],
        ]);

        json_response(true, 'Enseignant mis à jour.');
        break;

    case 'supprimer':
        csrf_verify_or_die();
        if ($user['role'] !== 'direction') {
            json_response(false, 'Seule la direction peut supprimer un enseignant.', [], 403);
        }
        $id = (int)($_POST['id'] ?? 0);

        $check = $pdo->prepare('SELECT COUNT(*) c FROM matieres_classes WHERE enseignant_id = :id');
        $check->execute(['id' => $id]);
        if ((int)$check->fetch()['c'] > 0) {
            json_response(false, 'Impossible : cet enseignant est assigné à des matières/classes. Retirez d\'abord ces affectations.', [], 422);
        }

        $del = $pdo->prepare('DELETE FROM enseignants WHERE id = :id AND etablissement_id = :e');
        $del->execute(['id' => $id, 'e' => $user['etablissement_id']]);
        json_response(true, 'Enseignant supprimé.');
        break;

    default:
        json_response(false, 'Action inconnue.', [], 400);
}
