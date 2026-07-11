<?php
/**
 * api/classes_api.php — Endpoint JSON pour le CRUD classes.
 * Actions : lister, creer, modifier, supprimer, affecter_matieres, liste_matieres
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

function anneeActiveId(PDO $pdo, int $etabId): ?int
{
    $stmt = $pdo->prepare('SELECT id FROM annees_scolaires WHERE etablissement_id = :e AND active = 1 LIMIT 1');
    $stmt->execute(['e' => $etabId]);
    $row = $stmt->fetch();
    return $row ? (int)$row['id'] : null;
}

switch ($action) {

    case 'lister':
        $anneeId = anneeActiveId($pdo, $user['etablissement_id']);
        if (!$anneeId) {
            json_response(true, '', ['classes' => []]);
        }

        if ($user['role'] === 'enseignant') {
            // Un enseignant ne voit que les classes présentes dans son périmètre pédagogique.
            $classeIds = classesDuPerimetre($pdo, $user['enseignant_id'] ?? 0, $user['etablissement_id']);
            if (empty($classeIds)) {
                json_response(true, '', ['classes' => []]);
            }
            $placeholders = implode(',', array_fill(0, count($classeIds), '?'));
            $stmt = $pdo->prepare(
                "SELECT cl.id, cl.nom, cl.effectif_max, n.nom AS niveau,
                        CONCAT(e.prenom, ' ', e.nom) AS professeur_principal,
                        (SELECT COUNT(*) FROM inscriptions i WHERE i.classe_id = cl.id AND i.statut = 'en_cours') AS effectif_actuel
                 FROM classes cl
                 JOIN niveaux n ON n.id = cl.niveau_id
                 LEFT JOIN enseignants e ON e.id = cl.enseignant_principal_id
                 WHERE cl.etablissement_id = ? AND cl.annee_scolaire_id = ? AND cl.id IN ($placeholders)
                 ORDER BY n.ordre, cl.nom"
            );
            $stmt->execute([$user['etablissement_id'], $anneeId, ...$classeIds]);
        } else {
            $stmt = $pdo->prepare(
                "SELECT cl.id, cl.nom, cl.effectif_max, n.nom AS niveau,
                        CONCAT(e.prenom, ' ', e.nom) AS professeur_principal,
                        (SELECT COUNT(*) FROM inscriptions i WHERE i.classe_id = cl.id AND i.statut = 'en_cours') AS effectif_actuel
                 FROM classes cl
                 JOIN niveaux n ON n.id = cl.niveau_id
                 LEFT JOIN enseignants e ON e.id = cl.enseignant_principal_id
                 WHERE cl.etablissement_id = :e AND cl.annee_scolaire_id = :a
                 ORDER BY n.ordre, cl.nom"
            );
            $stmt->execute(['e' => $user['etablissement_id'], 'a' => $anneeId]);
        }
        json_response(true, '', ['classes' => $stmt->fetchAll()]);
        break;

    case 'creer':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Droits insuffisants.', [], 403);
        }

        $niveauId = (int)($_POST['niveau_id'] ?? 0);
        $nom = trim($_POST['nom'] ?? '');
        if ($niveauId <= 0 || $nom === '') {
            json_response(false, 'Veuillez renseigner le niveau et le nom de la classe.', [], 422);
        }

        $anneeId = anneeActiveId($pdo, $user['etablissement_id']);
        if (!$anneeId) {
            json_response(false, 'Aucune année scolaire active n\'est définie.', [], 422);
        }

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO classes (etablissement_id, annee_scolaire_id, niveau_id, nom, enseignant_principal_id, effectif_max)
                 VALUES (:e, :a, :n, :nom, :prof, :eff)'
            );
            $stmt->execute([
                'e' => $user['etablissement_id'],
                'a' => $anneeId,
                'n' => $niveauId,
                'nom' => $nom,
                'prof' => !empty($_POST['enseignant_principal_id']) ? (int)$_POST['enseignant_principal_id'] : null,
                'eff' => !empty($_POST['effectif_max']) ? (int)$_POST['effectif_max'] : null,
            ]);
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                json_response(false, 'Une classe portant ce nom existe déjà pour cette année scolaire.', [], 422);
            }
            json_response(false, 'Erreur lors de la création.', [], 500);
        }

        json_response(true, 'Classe créée avec succès.', ['id' => (int)$pdo->lastInsertId()]);
        break;

    case 'modifier':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Droits insuffisants.', [], 403);
        }

        $id = (int)($_POST['id'] ?? 0);
        $niveauId = (int)($_POST['niveau_id'] ?? 0);
        $nom = trim($_POST['nom'] ?? '');
        if ($id <= 0 || $niveauId <= 0 || $nom === '') {
            json_response(false, 'Données invalides.', [], 422);
        }

        try {
            $stmt = $pdo->prepare(
                'UPDATE classes SET niveau_id = :n, nom = :nom, enseignant_principal_id = :prof, effectif_max = :eff
                 WHERE id = :id AND etablissement_id = :e'
            );
            $stmt->execute([
                'n' => $niveauId,
                'nom' => $nom,
                'prof' => !empty($_POST['enseignant_principal_id']) ? (int)$_POST['enseignant_principal_id'] : null,
                'eff' => !empty($_POST['effectif_max']) ? (int)$_POST['effectif_max'] : null,
                'id' => $id,
                'e' => $user['etablissement_id'],
            ]);
        } catch (PDOException $ex) {
            json_response(false, 'Erreur lors de la modification.', [], 500);
        }

        json_response(true, 'Classe mise à jour.');
        break;

    case 'supprimer':
        csrf_verify_or_die();
        if ($user['role'] !== 'direction') {
            json_response(false, 'Seule la direction peut supprimer une classe.', [], 403);
        }
        $id = (int)($_POST['id'] ?? 0);

        $check = $pdo->prepare("SELECT COUNT(*) c FROM inscriptions WHERE classe_id = :id AND statut = 'en_cours'");
        $check->execute(['id' => $id]);
        if ((int)$check->fetch()['c'] > 0) {
            json_response(false, 'Impossible de supprimer : des élèves sont inscrits dans cette classe.', [], 422);
        }

        $del = $pdo->prepare('DELETE FROM classes WHERE id = :id AND etablissement_id = :e');
        $del->execute(['id' => $id, 'e' => $user['etablissement_id']]);
        json_response(true, 'Classe supprimée.');
        break;

    case 'niveaux_lister':
        // Correctif sécurité : cette action alimente une page (pages/eleves/classes.php)
        // explicitement masquée aux enseignants dans le menu, mais restait accessible
        // à tout enseignant appelant directement l'API (effectifs, garçons/filles,
        // moyenne générale de tout l'établissement).
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            refuserAccesPerimetre($pdo, $user, 'classes_api.php?action=niveaux_lister — réservé direction/secrétariat');
        }

        $anneeId = anneeActiveId($pdo, $user['etablissement_id']);
        if (!$anneeId) {
            json_response(true, '', ['niveaux' => []]);
        }

        // Cartes par niveau : effectif total, garçons/filles, moyenne générale (si bulletins calculés)
        $stmt = $pdo->prepare(
            "SELECT n.id, n.nom, n.ordre,
                    COUNT(DISTINCT i.eleve_id) AS effectif,
                    SUM(e.sexe = 'M') AS garcons,
                    SUM(e.sexe = 'F') AS filles,
                    (SELECT ROUND(AVG(b.moyenne_generale), 2) FROM bulletins b
                     JOIN classes cl2 ON cl2.id = b.classe_id
                     WHERE cl2.niveau_id = n.id) AS moyenne
             FROM niveaux n
             LEFT JOIN classes cl ON cl.niveau_id = n.id AND cl.annee_scolaire_id = :a
             LEFT JOIN inscriptions i ON i.classe_id = cl.id AND i.statut = 'en_cours'
             LEFT JOIN eleves e ON e.id = i.eleve_id
             WHERE n.etablissement_id = :e
             GROUP BY n.id, n.nom, n.ordre
             ORDER BY n.ordre"
        );
        $stmt->execute(['a' => $anneeId, 'e' => $user['etablissement_id']]);
        $niveaux = $stmt->fetchAll();
        foreach ($niveaux as &$n) {
            $n['effectif'] = (int)$n['effectif'];
            $n['garcons'] = (int)$n['garcons'];
            $n['filles'] = (int)$n['filles'];
        }
        json_response(true, '', ['niveaux' => $niveaux]);
        break;

    case 'groupes_du_niveau':
        // Même correctif que niveaux_lister : action réservée direction/secrétariat.
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            refuserAccesPerimetre($pdo, $user, 'classes_api.php?action=groupes_du_niveau — réservé direction/secrétariat');
        }

        $niveauId = (int)($_GET['niveau_id'] ?? 0);
        $anneeId = anneeActiveId($pdo, $user['etablissement_id']);
        $stmt = $pdo->prepare(
            "SELECT cl.id, cl.nom,
                    COUNT(DISTINCT i.eleve_id) AS effectif,
                    CONCAT(ens.prenom, ' ', ens.nom) AS professeur_principal
             FROM classes cl
             LEFT JOIN inscriptions i ON i.classe_id = cl.id AND i.statut = 'en_cours'
             LEFT JOIN enseignants ens ON ens.id = cl.enseignant_principal_id
             WHERE cl.niveau_id = :n AND cl.annee_scolaire_id = :a AND cl.etablissement_id = :e
             GROUP BY cl.id, cl.nom, ens.prenom, ens.nom
             ORDER BY cl.nom"
        );
        $stmt->execute(['n' => $niveauId, 'a' => $anneeId, 'e' => $user['etablissement_id']]);
        $groupes = $stmt->fetchAll();
        foreach ($groupes as &$g) $g['effectif'] = (int)$g['effectif'];
        json_response(true, '', ['groupes' => $groupes]);
        break;

    default:
        json_response(false, 'Action inconnue.', [], 400);
}
