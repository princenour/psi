<?php
/**
 * api/eleves_api.php — Endpoint JSON pour le CRUD élèves (appelé en AJAX depuis
 * pages/eleves/liste.php, ajouter.php, modifier.php).
 *
 * Actions supportées (paramètre "action") :
 *   - lister   (GET)  : liste paginée + recherche + filtre statut
 *   - detail   (GET)  : détail d'un élève
 *   - creer    (POST) : inscription d'un nouvel élève (+ inscription en classe)
 *   - modifier (POST) : mise à jour d'un élève
 *   - supprimer(POST) : suppression (direction uniquement)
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
        $recherche = trim($_GET['q'] ?? '');
        $statut = trim($_GET['statut'] ?? '');
        $classeId = (int)($_GET['classe_id'] ?? 0);
        $page = max(1, (int)($_GET['page'] ?? 1));
        $parPage = 15;
        $offset = ($page - 1) * $parPage;

        $join = '';
        $where = ['e.etablissement_id = :e'];
        $params = ['e' => $user['etablissement_id']];

        if ($user['role'] === 'enseignant') {
            // Lecture seule, strictement limitée aux élèves inscrits dans une classe
            // de son périmètre pédagogique (pas tous les élèves de l'établissement).
            $classeIdsPerimetre = classesDuPerimetre($pdo, $user['enseignant_id'] ?? 0, $user['etablissement_id']);

            if ($classeId > 0 && !in_array($classeId, $classeIdsPerimetre, true)) {
                refuserAccesPerimetre($pdo, $user, "eleves_api.php?action=lister (classe={$classeId})");
            }
            if (empty($classeIdsPerimetre)) {
                json_response(true, '', ['eleves' => [], 'total' => 0, 'page' => 1, 'total_pages' => 0]);
            }

            if ($classeId > 0) {
                $join = "JOIN inscriptions i ON i.eleve_id = e.id AND i.classe_id = :classe_id AND i.statut = 'en_cours'";
                $params['classe_id'] = $classeId;
            } else {
                $placeholders = [];
                foreach ($classeIdsPerimetre as $idx => $cid) {
                    $placeholders[] = ":perim{$idx}";
                    $params["perim{$idx}"] = $cid;
                }
                $join = "JOIN inscriptions i ON i.eleve_id = e.id AND i.classe_id IN (" . implode(',', $placeholders) . ") AND i.statut = 'en_cours'";
            }
        } elseif ($classeId > 0) {
            $join = "JOIN inscriptions i ON i.eleve_id = e.id AND i.classe_id = :classe_id AND i.statut = 'en_cours'";
            $params['classe_id'] = $classeId;
        }
        if ($recherche !== '') {
            $where[] = '(e.nom LIKE :q OR e.prenom LIKE :q OR e.matricule LIKE :q)';
            $params['q'] = '%' . $recherche . '%';
        }
        if ($statut !== '') {
            $where[] = 'e.statut = :statut';
            $params['statut'] = $statut;
        }
        $whereSql = implode(' AND ', $where);

        $countStmt = $pdo->prepare("SELECT COUNT(*) c FROM eleves e $join WHERE $whereSql");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetch()['c'];

        $stmt = $pdo->prepare(
            "SELECT e.id, e.matricule, e.nom, e.prenom, e.sexe, e.photo, e.contact_parent, e.statut, e.date_inscription
             FROM eleves e $join WHERE $whereSql
             ORDER BY e.nom, e.prenom
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $parPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $eleves = $stmt->fetchAll();

        foreach ($eleves as &$el) {
            $el['photo_url'] = !empty($el['photo']) ? UPLOAD_ELEVES_URL . $el['photo'] : null;
        }

        json_response(true, '', [
            'eleves' => $eleves,
            'total' => $total,
            'page' => $page,
            'total_pages' => (int)ceil($total / $parPage),
        ]);
        break;

    case 'detail':
        $id = (int)($_GET['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM eleves WHERE id = :id AND etablissement_id = :e');
        $stmt->execute(['id' => $id, 'e' => $user['etablissement_id']]);
        $eleve = $stmt->fetch();
        if (!$eleve) {
            json_response(false, 'Élève introuvable.', [], 404);
        }

        if ($user['role'] === 'enseignant') {
            $stmtInscr = $pdo->prepare(
                "SELECT classe_id FROM inscriptions WHERE eleve_id = :el AND statut = 'en_cours' LIMIT 1"
            );
            $stmtInscr->execute(['el' => $id]);
            $inscription = $stmtInscr->fetch();
            $classeIdEleve = $inscription ? (int)$inscription['classe_id'] : 0;

            if (!$classeIdEleve || !classeDansPerimetre($pdo, $user['enseignant_id'] ?? 0, $user['etablissement_id'], $classeIdEleve)) {
                refuserAccesPerimetre($pdo, $user, "eleves_api.php?action=detail (eleve={$id})");
            }
        }

        json_response(true, '', ['eleve' => $eleve]);
        break;

    case 'creer':
        // Création réservée à direction + secretariat (droits de modification majeure
        // conservés intégralement pour ces deux rôles — voir includes/perimetre.php).
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Vous n\'avez pas les droits pour inscrire un élève.', [], 403);
        }

        $nom = trim($_POST['nom'] ?? '');
        $prenom = trim($_POST['prenom'] ?? '');
        $sexe = $_POST['sexe'] ?? '';
        $classeId = (int)($_POST['classe_id'] ?? 0);
        $nomParent = trim($_POST['nom_parent'] ?? '');
        $contactParent = trim($_POST['contact_parent'] ?? '');

        if ($nom === '' || $prenom === '' || !in_array($sexe, ['M', 'F'], true) || $classeId <= 0
            || $nomParent === '' || $contactParent === '') {
            json_response(false, 'Veuillez remplir tous les champs obligatoires.', [], 422);
        }

        // Vérifier que la classe appartient bien à l'établissement + récupérer son année scolaire
        $stmtClasse = $pdo->prepare('SELECT annee_scolaire_id FROM classes WHERE id = :id AND etablissement_id = :e');
        $stmtClasse->execute(['id' => $classeId, 'e' => $user['etablissement_id']]);
        $classe = $stmtClasse->fetch();
        if (!$classe) {
            json_response(false, 'Classe invalide.', [], 422);
        }

        try {
            $photoFichier = traiterUploadPhoto($_FILES['photo'] ?? [], 'eleve');
        } catch (RuntimeException $ex) {
            json_response(false, $ex->getMessage(), [], 422);
        }

        try {
            $pdo->beginTransaction();

            $matricule = genererMatricule($pdo, $user['etablissement_id']);

            $stmt = $pdo->prepare(
                'INSERT INTO eleves
                    (etablissement_id, matricule, nom, prenom, sexe, date_naissance, lieu_naissance,
                     photo, adresse, telephone, nom_parent, contact_parent, statut, date_inscription)
                 VALUES
                    (:etab, :matricule, :nom, :prenom, :sexe, :date_naissance, :lieu_naissance,
                     :photo, :adresse, :telephone, :nom_parent, :contact_parent, "actif", CURDATE())'
            );
            $stmt->execute([
                'etab' => $user['etablissement_id'],
                'matricule' => $matricule,
                'nom' => $nom,
                'prenom' => $prenom,
                'sexe' => $sexe,
                'date_naissance' => ($_POST['date_naissance'] ?? '') ?: null,
                'lieu_naissance' => trim($_POST['lieu_naissance'] ?? '') ?: null,
                'photo' => $photoFichier,
                'adresse' => trim($_POST['adresse'] ?? '') ?: null,
                'telephone' => trim($_POST['telephone'] ?? '') ?: null,
                'nom_parent' => $nomParent,
                'contact_parent' => $contactParent,
            ]);
            $eleveId = (int)$pdo->lastInsertId();

            $stmtInscription = $pdo->prepare(
                'INSERT INTO inscriptions (eleve_id, classe_id, annee_scolaire_id, date_inscription, statut)
                 VALUES (:eleve_id, :classe_id, :annee_id, CURDATE(), "en_cours")'
            );
            $stmtInscription->execute([
                'eleve_id' => $eleveId,
                'classe_id' => $classeId,
                'annee_id' => $classe['annee_scolaire_id'],
            ]);

            $pdo->commit();

            enregistrerActivite(
                $pdo, $user['etablissement_id'], 'inscription',
                "Nouvel élève inscrit : {$prenom} {$nom} ({$matricule})",
                $user['id'], $eleveId
            );
        } catch (Exception $ex) {
            $pdo->rollBack();
            json_response(false, 'Erreur lors de l\'enregistrement : ' . ($ex instanceof PDOException && MODE_DEBUG ? $ex->getMessage() : 'veuillez réessayer.'), [], 500);
        }

        json_response(true, "Élève inscrit avec succès (matricule {$matricule}).", ['id' => $eleveId, 'matricule' => $matricule]);
        break;

    case 'modifier':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Vous n\'avez pas les droits pour modifier cet élève.', [], 403);
        }

        $id = (int)($_POST['id'] ?? 0);
        $stmtCheck = $pdo->prepare('SELECT photo FROM eleves WHERE id = :id AND etablissement_id = :e');
        $stmtCheck->execute(['id' => $id, 'e' => $user['etablissement_id']]);
        $existant = $stmtCheck->fetch();
        if (!$existant) {
            json_response(false, 'Élève introuvable.', [], 404);
        }

        $nom = trim($_POST['nom'] ?? '');
        $prenom = trim($_POST['prenom'] ?? '');
        $sexe = $_POST['sexe'] ?? '';
        $nomParent = trim($_POST['nom_parent'] ?? '');
        $contactParent = trim($_POST['contact_parent'] ?? '');
        $statut = $_POST['statut'] ?? 'actif';

        if ($nom === '' || $prenom === '' || !in_array($sexe, ['M', 'F'], true)
            || $nomParent === '' || $contactParent === '') {
            json_response(false, 'Veuillez remplir tous les champs obligatoires.', [], 422);
        }

        $photoFichier = $existant['photo'];
        try {
            $nouvellePhoto = traiterUploadPhoto($_FILES['photo'] ?? [], 'eleve');
            if ($nouvellePhoto) {
                if (!empty($existant['photo']) && file_exists(UPLOAD_ELEVES_DIR . $existant['photo'])) {
                    @unlink(UPLOAD_ELEVES_DIR . $existant['photo']);
                }
                $photoFichier = $nouvellePhoto;
            }
        } catch (RuntimeException $ex) {
            json_response(false, $ex->getMessage(), [], 422);
        }

        $stmt = $pdo->prepare(
            'UPDATE eleves SET
                nom = :nom, prenom = :prenom, sexe = :sexe, date_naissance = :date_naissance,
                lieu_naissance = :lieu_naissance, photo = :photo, adresse = :adresse,
                telephone = :telephone, nom_parent = :nom_parent, contact_parent = :contact_parent,
                statut = :statut
             WHERE id = :id AND etablissement_id = :etab'
        );
        $stmt->execute([
            'nom' => $nom,
            'prenom' => $prenom,
            'sexe' => $sexe,
            'date_naissance' => ($_POST['date_naissance'] ?? '') ?: null,
            'lieu_naissance' => trim($_POST['lieu_naissance'] ?? '') ?: null,
            'photo' => $photoFichier,
            'adresse' => trim($_POST['adresse'] ?? '') ?: null,
            'telephone' => trim($_POST['telephone'] ?? '') ?: null,
            'nom_parent' => $nomParent,
            'contact_parent' => $contactParent,
            'statut' => $statut,
            'id' => $id,
            'etab' => $user['etablissement_id'],
        ]);

        json_response(true, 'Élève mis à jour avec succès.');
        break;

    case 'supprimer':
        csrf_verify_or_die();
        if ($user['role'] !== 'direction') {
            json_response(false, 'Seule la direction peut supprimer un élève.', [], 403);
        }

        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT photo FROM eleves WHERE id = :id AND etablissement_id = :e');
        $stmt->execute(['id' => $id, 'e' => $user['etablissement_id']]);
        $eleve = $stmt->fetch();
        if (!$eleve) {
            json_response(false, 'Élève introuvable.', [], 404);
        }

        $del = $pdo->prepare('DELETE FROM eleves WHERE id = :id AND etablissement_id = :e');
        $del->execute(['id' => $id, 'e' => $user['etablissement_id']]);

        if (!empty($eleve['photo']) && file_exists(UPLOAD_ELEVES_DIR . $eleve['photo'])) {
            @unlink(UPLOAD_ELEVES_DIR . $eleve['photo']);
        }

        json_response(true, 'Élève supprimé.');
        break;

    default:
        json_response(false, 'Action inconnue.', [], 400);
}
