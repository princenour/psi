<?php
/**
 * discipline_api.php — Observations, avertissements, blâmes, sanctions et
 * félicitations. Mêmes conventions de périmètre que absences_api.php :
 *   - direction/secrétariat : accès complet à l'établissement.
 *   - enseignant : ne peut consulter/créer que pour les classes de son
 *     périmètre (matière enseignée) ou dont il est professeur principal.
 *   - suppression : réservée à direction/secrétariat (comme pour les
 *     absences), pour éviter qu'un enseignant efface un signalement.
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

const TYPES_DISCIPLINE = ['observation', 'avertissement', 'blame', 'sanction', 'felicitation'];
const GRAVITES_DISCIPLINE = ['mineure', 'moyenne', 'grave'];

/**
 * Vérifie qu'une classe appartient à l'établissement de l'utilisateur ET,
 * si le rôle est "enseignant", que la classe fait partie de son périmètre
 * (matière enseignée) ou qu'il en est professeur principal.
 */
function verifierAccesClasseDiscipline(PDO $pdo, array $user, int $classeId, string $contexte): void
{
    $verif = $pdo->prepare('SELECT id FROM classes WHERE id = :c AND etablissement_id = :e');
    $verif->execute(['c' => $classeId, 'e' => $user['etablissement_id']]);
    if (!$verif->fetch()) {
        json_response(false, 'Classe introuvable.', [], 404);
    }

    if ($user['role'] === 'enseignant') {
        $enseignantId = (int)($user['enseignant_id'] ?? 0);
        $auPerimetre = classeDansPerimetre($pdo, $enseignantId, $user['etablissement_id'], $classeId);
        $profPrincipal = estProfPrincipal($pdo, $enseignantId, $classeId);
        if (!$auPerimetre && !$profPrincipal) {
            refuserAccesPerimetre($pdo, $user, $contexte);
        }
    }
}

switch ($action) {

    case 'eleves_de_classe':
        $classeId = (int)($_GET['classe_id'] ?? 0);
        verifierAccesClasseDiscipline($pdo, $user, $classeId, "discipline_api.php?action=eleves_de_classe (classe={$classeId})");

        $stmt = $pdo->prepare(
            "SELECT e.id, e.nom, e.prenom FROM eleves e
             JOIN inscriptions i ON i.eleve_id = e.id
             WHERE i.classe_id = :c AND i.statut = 'en_cours'
             ORDER BY e.nom, e.prenom"
        );
        $stmt->execute(['c' => $classeId]);
        json_response(true, '', ['eleves' => $stmt->fetchAll()]);
        break;

    case 'lister':
        $classeId = (int)($_GET['classe_id'] ?? 0);
        $type = $_GET['type'] ?? '';

        if ($classeId > 0) {
            verifierAccesClasseDiscipline($pdo, $user, $classeId, "discipline_api.php?action=lister (classe={$classeId})");
            $where = 'd.classe_id = :c';
            $params = ['c' => $classeId];
        } elseif ($user['role'] === 'enseignant') {
            // Aucune classe précisée : un enseignant ne voit que les classes
            // de son périmètre (matière enseignée ou prof principal).
            $enseignantId = (int)($user['enseignant_id'] ?? 0);
            $classesAutorisees = array_values(array_unique(array_merge(
                classesDuPerimetre($pdo, $enseignantId, $user['etablissement_id']),
                classesDontProfPrincipal($pdo, $enseignantId, $user['etablissement_id'])
            )));
            if (empty($classesAutorisees)) {
                json_response(true, '', ['discipline' => []]);
            }
            $placeholders = [];
            $params = [];
            foreach ($classesAutorisees as $i => $cid) {
                $key = "c{$i}";
                $placeholders[] = ":{$key}";
                $params[$key] = $cid;
            }
            $where = 'd.classe_id IN (' . implode(',', $placeholders) . ')';
        } else {
            $where = '1=1';
            $params = [];
        }

        if (in_array($type, TYPES_DISCIPLINE, true)) {
            $where .= ' AND d.type = :type';
            $params['type'] = $type;
        }

        $stmt = $pdo->prepare(
            "SELECT d.id, d.type, d.gravite, d.motif, d.description, d.mesure_disciplinaire,
                    d.date_incident, d.created_at,
                    e.nom, e.prenom, cl.nom AS classe_nom,
                    ens.nom AS enseignant_nom, ens.prenom AS enseignant_prenom
             FROM discipline d
             JOIN eleves e ON e.id = d.eleve_id
             JOIN classes cl ON cl.id = d.classe_id
             LEFT JOIN enseignants ens ON ens.id = d.enseignant_id
             WHERE cl.etablissement_id = :etab AND $where
             ORDER BY d.date_incident DESC, d.id DESC
             LIMIT 100"
        );
        $params['etab'] = $user['etablissement_id'];
        $stmt->execute($params);
        json_response(true, '', ['discipline' => $stmt->fetchAll()]);
        break;

    case 'creer':
        csrf_verify_or_die();
        $eleveId = (int)($_POST['eleve_id'] ?? 0);
        $classeId = (int)($_POST['classe_id'] ?? 0);
        $type = $_POST['type'] ?? '';
        $gravite = $_POST['gravite'] ?? '';
        $motif = trim($_POST['motif'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $mesure = trim($_POST['mesure_disciplinaire'] ?? '');
        $dateIncident = $_POST['date_incident'] ?? '';

        if (!$eleveId || !$classeId || !$dateIncident || $motif === '') {
            json_response(false, 'Veuillez renseigner la classe, l\'élève, le motif et la date.', [], 422);
        }
        if (!in_array($type, TYPES_DISCIPLINE, true)) {
            json_response(false, 'Type d\'événement disciplinaire invalide.', [], 422);
        }
        if ($type === 'felicitation') {
            $gravite = null; // sans objet pour une félicitation
        } elseif ($gravite !== '' && !in_array($gravite, GRAVITES_DISCIPLINE, true)) {
            json_response(false, 'Gravité invalide.', [], 422);
        } elseif ($gravite === '') {
            $gravite = null;
        }

        // Correctif du même type que celui appliqué à absences_api.php :
        // un enseignant ne peut agir que sur les classes de son périmètre
        // ou dont il est professeur principal.
        verifierAccesClasseDiscipline($pdo, $user, $classeId, "discipline_api.php?action=creer (classe={$classeId})");

        $verifEleve = $pdo->prepare(
            "SELECT e.id FROM eleves e
             JOIN inscriptions i ON i.eleve_id = e.id
             WHERE e.id = :eid AND i.classe_id = :c AND i.statut = 'en_cours'"
        );
        $verifEleve->execute(['eid' => $eleveId, 'c' => $classeId]);
        if (!$verifEleve->fetch()) {
            json_response(false, 'Cet élève n\'est pas inscrit dans cette classe.', [], 422);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO discipline (eleve_id, classe_id, enseignant_id, type, gravite, motif, description, mesure_disciplinaire, date_incident)
             VALUES (:e, :c, :ens, :type, :gravite, :motif, :description, :mesure, :date)'
        );
        $stmt->execute([
            'e' => $eleveId,
            'c' => $classeId,
            // discipline.enseignant_id référence enseignants.id (pas utilisateurs.id) —
            // même vigilance que pour absences.enseignant_id.
            'ens' => $user['role'] === 'enseignant' ? ($user['enseignant_id'] ?? null) : null,
            'type' => $type,
            'gravite' => $gravite,
            'motif' => $motif,
            'description' => $description ?: null,
            'mesure' => $mesure ?: null,
            'date' => $dateIncident,
        ]);

        enregistrerActivite(
            $pdo,
            $user['etablissement_id'],
            'discipline',
            ucfirst($type) . ' enregistré(e) pour un élève',
            $user['id'],
            $eleveId
        );

        json_response(true, 'Événement disciplinaire enregistré.', ['id' => $pdo->lastInsertId()]);
        break;

    case 'supprimer':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            refuserAccesPerimetre($pdo, $user, 'discipline_api.php?action=supprimer — réservé direction/secrétariat');
        }
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare(
            'DELETE d FROM discipline d
             JOIN classes cl ON cl.id = d.classe_id
             WHERE d.id = :id AND cl.etablissement_id = :e'
        );
        $stmt->execute(['id' => $id, 'e' => $user['etablissement_id']]);
        json_response(true, 'Événement supprimé.');
        break;

    default:
        json_response(false, 'Action inconnue.', [], 400);
}
