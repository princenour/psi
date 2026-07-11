<?php
/**
 * api/absences_api.php — Saisie et consultation des absences.
 * Actions : eleves_de_classe, lister, creer, supprimer, compter_periode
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

/**
 * Vérifie qu'une classe appartient bien à l'établissement de l'utilisateur ET,
 * si le rôle est "enseignant", que la classe fait partie de son périmètre
 * (matière enseignée dans la classe) ou qu'il en est professeur principal.
 * Termine la requête en 403/404 si ce n'est pas le cas.
 */
function verifierAccesClasseAbsences(PDO $pdo, array $user, int $classeId, string $contexte): void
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
        verifierAccesClasseAbsences($pdo, $user, $classeId, "absences_api.php?action=eleves_de_classe (classe={$classeId})");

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

        if ($classeId > 0) {
            // Classe précise demandée : vérifie le périmètre sur CETTE classe.
            verifierAccesClasseAbsences($pdo, $user, $classeId, "absences_api.php?action=lister (classe={$classeId})");
            $where = 'a.classe_id = :c';
            $params = ['c' => $classeId];
        } elseif ($user['role'] === 'enseignant') {
            // Aucune classe précisée : un enseignant ne doit voir que les absences
            // des classes de son périmètre (matière enseignée ou prof principal),
            // jamais l'ensemble de l'établissement.
            $enseignantId = (int)($user['enseignant_id'] ?? 0);
            $classesAutorisees = array_values(array_unique(array_merge(
                classesDuPerimetre($pdo, $enseignantId, $user['etablissement_id']),
                classesDontProfPrincipal($pdo, $enseignantId, $user['etablissement_id'])
            )));
            if (empty($classesAutorisees)) {
                json_response(true, '', ['absences' => []]);
            }
            $placeholders = [];
            $params = [];
            foreach ($classesAutorisees as $i => $cid) {
                $key = "c{$i}";
                $placeholders[] = ":{$key}";
                $params[$key] = $cid;
            }
            $where = 'a.classe_id IN (' . implode(',', $placeholders) . ')';
        } else {
            // direction/secretariat : vue globale de l'établissement, inchangée.
            $where = '1=1';
            $params = [];
        }

        $stmt = $pdo->prepare(
            "SELECT a.id, a.date_absence, a.justifiee, a.motif,
                    e.nom, e.prenom, cl.nom AS classe_nom
             FROM absences a
             JOIN eleves e ON e.id = a.eleve_id
             JOIN classes cl ON cl.id = a.classe_id
             WHERE cl.etablissement_id = :etab AND $where
             ORDER BY a.date_absence DESC, a.id DESC
             LIMIT 100"
        );
        $params['etab'] = $user['etablissement_id'];
        $stmt->execute($params);
        json_response(true, '', ['absences' => $stmt->fetchAll()]);
        break;

    case 'creer':
        csrf_verify_or_die();
        $eleveId = (int)($_POST['eleve_id'] ?? 0);
        $classeId = (int)($_POST['classe_id'] ?? 0);
        $date = $_POST['date_absence'] ?? '';
        $justifiee = (int)($_POST['justifiee'] ?? 0);

        if (!$eleveId || !$classeId || !$date) {
            json_response(false, 'Veuillez renseigner la classe, l\'élève et la date.', [], 422);
        }

        // Correctif périmètre : avant ce correctif, n'importe quel enseignant pouvait
        // enregistrer une absence pour n'importe quelle classe/élève de l'établissement,
        // simplement en changeant classe_id/eleve_id dans la requête.
        verifierAccesClasseAbsences($pdo, $user, $classeId, "absences_api.php?action=creer (classe={$classeId})");

        // Vérifie que l'élève est bien inscrit dans la classe indiquée (cohérence des données).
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
            'INSERT INTO absences (eleve_id, classe_id, enseignant_id, date_absence, justifiee, motif)
             VALUES (:e, :c, :ens, :date, :j, :motif)'
        );
        $stmt->execute([
            'e' => $eleveId,
            'c' => $classeId,
            // absences.enseignant_id référence enseignants.id (PAS utilisateurs.id) —
            // même bug que celui corrigé dans notes_api.php : on utilisait $user['id'] par erreur.
            'ens' => $user['role'] === 'enseignant' ? ($user['enseignant_id'] ?? null) : null,
            'date' => $date,
            'j' => $justifiee,
            'motif' => trim($_POST['motif'] ?? '') ?: null,
        ]);

        $eleveInfo = $pdo->prepare('SELECT nom, prenom, etablissement_id FROM eleves WHERE id = :id');
        $eleveInfo->execute(['id' => $eleveId]);
        $eleveInfo = $eleveInfo->fetch();
        if ($eleveInfo) {
            enregistrerActivite(
                $pdo, $eleveInfo['etablissement_id'], 'absence',
                "Absence " . ($justifiee ? 'justifiée' : 'non justifiée') . " enregistrée pour {$eleveInfo['prenom']} {$eleveInfo['nom']}",
                $user['id'] ?? null, $eleveId
            );
        }

        json_response(true, 'Absence enregistrée.', ['id' => (int)$pdo->lastInsertId()]);
        break;

    case 'supprimer':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Droits insuffisants.', [], 403);
        }
        $id = (int)($_POST['id'] ?? 0);
        $del = $pdo->prepare(
            'DELETE a FROM absences a JOIN classes cl ON cl.id = a.classe_id
             WHERE a.id = :id AND cl.etablissement_id = :e'
        );
        $del->execute(['id' => $id, 'e' => $user['etablissement_id']]);
        json_response(true, 'Absence supprimée.');
        break;

    // Utilisée en interne par le module Bulletins pour pré-remplir les compteurs d'assiduité
    case 'compter_periode':
        $eleveId = (int)($_GET['eleve_id'] ?? 0);
        $periodeId = (int)($_GET['periode_id'] ?? 0);

        $stmt = $pdo->prepare(
            "SELECT
                SUM(CASE WHEN a.justifiee = 1 THEN 1 ELSE 0 END) AS justifiees,
                SUM(CASE WHEN a.justifiee = 0 THEN 1 ELSE 0 END) AS non_justifiees
             FROM absences a
             JOIN periodes p ON p.id = :periode_id
             WHERE a.eleve_id = :eleve_id
               AND a.date_absence BETWEEN p.date_debut AND p.date_fin"
        );
        $stmt->execute(['eleve_id' => $eleveId, 'periode_id' => $periodeId]);
        $row = $stmt->fetch();

        json_response(true, '', [
            'absences_justifiees' => (int)($row['justifiees'] ?? 0),
            'absences_non_justifiees' => (int)($row['non_justifiees'] ?? 0),
        ]);
        break;

    default:
        json_response(false, 'Action inconnue.', [], 400);
}
