<?php
/**
 * api/emploi_temps_api.php — Endpoint JSON pour l'emploi du temps.
 * Actions :
 *   - creneaux_lister        (par classe_id)         → grille hebdomadaire d'une classe
 *   - creneaux_enseignant    (par enseignant_id)      → planning perso d'un enseignant
 *   - matieres_disponibles   (par classe_id)          → matières/enseignants déjà affectés à la classe
 *   - creer / modifier / supprimer
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

$user = utilisateur_connecte();
if (!$user) {
    json_response(false, 'Session expirée. Veuillez vous reconnecter.', [], 401);
}

$pdo = getDB();
$etabId = $user['etablissement_id'];
$action = $_GET['action'] ?? $_POST['action'] ?? '';

const JOURS = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi'];

function anneeActiveId(PDO $pdo, int $etabId): ?int
{
    $stmt = $pdo->prepare('SELECT id FROM annees_scolaires WHERE etablissement_id = :e AND active = 1 LIMIT 1');
    $stmt->execute(['e' => $etabId]);
    $row = $stmt->fetch();
    return $row ? (int)$row['id'] : null;
}

/** Vérifie qu'il n'y a pas de chevauchement horaire pour la classe, l'enseignant ou la salle. */
function creneauEnConflit(PDO $pdo, array $c, ?int $ignorerId = null): ?string
{
    $sql = "SELECT cet.id, cet.jour_semaine, cet.heure_debut, cet.heure_fin,
                   cl.nom AS classe_nom, m.nom AS matiere_nom
            FROM creneaux_emploi_temps cet
            JOIN classes cl ON cl.id = cet.classe_id
            JOIN matieres m ON m.id = cet.matiere_id
            WHERE cet.jour_semaine = :jour
              AND cet.heure_debut < :fin AND cet.heure_fin > :debut
              AND (cet.classe_id = :classe
                   OR (:ens IS NOT NULL AND cet.enseignant_id = :ens2)
                   OR (:salle IS NOT NULL AND cet.salle = :salle2))";
    $params = [
        'jour' => $c['jour_semaine'], 'fin' => $c['heure_fin'], 'debut' => $c['heure_debut'],
        'classe' => $c['classe_id'],
        'ens' => $c['enseignant_id'], 'ens2' => $c['enseignant_id'],
        'salle' => $c['salle'], 'salle2' => $c['salle'],
    ];
    if ($ignorerId !== null) {
        $sql .= ' AND cet.id != :ignore';
        $params['ignore'] = $ignorerId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $conflit = $stmt->fetch();
    if (!$conflit) return null;

    return "Conflit détecté : {$conflit['classe_nom']} — {$conflit['matiere_nom']} (" . JOURS[$conflit['jour_semaine']]
         . ' ' . substr($conflit['heure_debut'], 0, 5) . '–' . substr($conflit['heure_fin'], 0, 5) . ').';
}

switch ($action) {

    case 'creneaux_lister':
        $classeId = (int)($_GET['classe_id'] ?? 0);
        $check = $pdo->prepare('SELECT id FROM classes WHERE id = :id AND etablissement_id = :e');
        $check->execute(['id' => $classeId, 'e' => $etabId]);
        if (!$check->fetch()) {
            json_response(false, 'Classe invalide.', [], 404);
        }

        $stmt = $pdo->prepare(
            "SELECT cet.id, cet.jour_semaine, cet.heure_debut, cet.heure_fin, cet.salle,
                    m.id AS matiere_id, m.nom AS matiere,
                    cet.enseignant_id, CONCAT(e.prenom, ' ', e.nom) AS enseignant
             FROM creneaux_emploi_temps cet
             JOIN matieres m ON m.id = cet.matiere_id
             LEFT JOIN enseignants e ON e.id = cet.enseignant_id
             WHERE cet.classe_id = :c
             ORDER BY cet.jour_semaine, cet.heure_debut"
        );
        $stmt->execute(['c' => $classeId]);
        json_response(true, '', ['creneaux' => $stmt->fetchAll(), 'jours' => JOURS]);
        break;

    case 'creneaux_enseignant':
        $enseignantId = (int)($_GET['enseignant_id'] ?? 0);
        // Un enseignant ne peut consulter que son propre planning ; direction/secrétariat voient tout le monde
        if ($user['role'] === 'enseignant') {
            $stmtSelf = $pdo->prepare('SELECT enseignant_id FROM utilisateurs WHERE id = :id');
            $stmtSelf->execute(['id' => $user['id']]);
            $selfId = (int)($stmtSelf->fetch()['enseignant_id'] ?? 0);
            if ($enseignantId !== $selfId) {
                json_response(false, 'Vous ne pouvez consulter que votre propre planning.', [], 403);
            }
        } elseif (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Droits insuffisants.', [], 403);
        }

        // Correctif sécurité : le rôle direction/secrétariat ne vérifiait pas que
        // l'enseignant demandé appartenait bien à son établissement — un id d'un
        // AUTRE établissement aurait renvoyé son planning complet.
        $verifEns = $pdo->prepare('SELECT id FROM enseignants WHERE id = :id AND etablissement_id = :e');
        $verifEns->execute(['id' => $enseignantId, 'e' => $etabId]);
        if (!$verifEns->fetch()) {
            json_response(false, 'Enseignant introuvable.', [], 404);
        }

        $stmt = $pdo->prepare(
            "SELECT cet.id, cet.jour_semaine, cet.heure_debut, cet.heure_fin, cet.salle,
                    m.nom AS matiere, cl.nom AS classe
             FROM creneaux_emploi_temps cet
             JOIN matieres m ON m.id = cet.matiere_id
             JOIN classes cl ON cl.id = cet.classe_id
             WHERE cet.enseignant_id = :ens
             ORDER BY cet.jour_semaine, cet.heure_debut"
        );
        $stmt->execute(['ens' => $enseignantId]);
        $creneaux = $stmt->fetchAll();

        // Total d'heures/semaine (calcul simple à partir des écarts heure_debut/heure_fin)
        $totalMinutes = 0;
        foreach ($creneaux as $c) {
            $totalMinutes += (strtotime($c['heure_fin']) - strtotime($c['heure_debut'])) / 60;
        }

        json_response(true, '', [
            'creneaux' => $creneaux,
            'jours' => JOURS,
            'total_heures' => round($totalMinutes / 60, 1),
        ]);
        break;

    case 'matieres_disponibles':
        $classeId = (int)($_GET['classe_id'] ?? 0);
        // Correctif sécurité : aucune vérification d'établissement — permettait
        // de lire les affectations matière/enseignant d'une classe d'un AUTRE
        // établissement en changeant classe_id.
        $verifClasse = $pdo->prepare('SELECT id FROM classes WHERE id = :c AND etablissement_id = :e');
        $verifClasse->execute(['c' => $classeId, 'e' => $etabId]);
        if (!$verifClasse->fetch()) {
            json_response(false, 'Classe introuvable.', [], 404);
        }
        $stmt = $pdo->prepare(
            "SELECT mc.matiere_id, m.nom AS matiere, mc.enseignant_id,
                    CONCAT(e.prenom, ' ', e.nom) AS enseignant
             FROM matieres_classes mc
             JOIN matieres m ON m.id = mc.matiere_id
             LEFT JOIN enseignants e ON e.id = mc.enseignant_id
             WHERE mc.classe_id = :c
             ORDER BY m.nom"
        );
        $stmt->execute(['c' => $classeId]);
        json_response(true, '', ['matieres' => $stmt->fetchAll()]);
        break;

    case 'creer':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Droits insuffisants.', [], 403);
        }

        $classeId = (int)($_POST['classe_id'] ?? 0);
        $matiereId = (int)($_POST['matiere_id'] ?? 0);
        $enseignantId = !empty($_POST['enseignant_id']) ? (int)$_POST['enseignant_id'] : null;
        $jour = (int)($_POST['jour_semaine'] ?? 0);
        $debut = trim($_POST['heure_debut'] ?? '');
        $fin = trim($_POST['heure_fin'] ?? '');
        $salle = trim($_POST['salle'] ?? '') ?: null;

        if ($classeId <= 0 || $matiereId <= 0 || $jour < 1 || $jour > 6 || $debut === '' || $fin === '') {
            json_response(false, 'Veuillez renseigner la classe, la matière, le jour et les horaires.', [], 422);
        }
        if (strtotime($fin) <= strtotime($debut)) {
            json_response(false, "L'heure de fin doit être après l'heure de début.", [], 422);
        }

        $check = $pdo->prepare('SELECT id FROM classes WHERE id = :id AND etablissement_id = :e');
        $check->execute(['id' => $classeId, 'e' => $etabId]);
        if (!$check->fetch()) {
            json_response(false, 'Classe invalide.', [], 422);
        }

        $anneeId = anneeActiveId($pdo, $etabId);
        if (!$anneeId) {
            json_response(false, "Aucune année scolaire active n'est définie.", [], 422);
        }

        $conflit = creneauEnConflit($pdo, [
            'classe_id' => $classeId, 'enseignant_id' => $enseignantId, 'salle' => $salle,
            'jour_semaine' => $jour, 'heure_debut' => $debut, 'heure_fin' => $fin,
        ]);
        if ($conflit) {
            json_response(false, $conflit, [], 409);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO creneaux_emploi_temps
                (etablissement_id, annee_scolaire_id, classe_id, matiere_id, enseignant_id, salle, jour_semaine, heure_debut, heure_fin)
             VALUES (:e, :a, :cl, :m, :ens, :salle, :jour, :debut, :fin)'
        );
        $stmt->execute([
            'e' => $etabId, 'a' => $anneeId, 'cl' => $classeId, 'm' => $matiereId,
            'ens' => $enseignantId, 'salle' => $salle, 'jour' => $jour, 'debut' => $debut, 'fin' => $fin,
        ]);

        enregistrerActivite($pdo, $etabId, 'emploi_temps', 'Créneau ajouté à l\'emploi du temps.', $user['id']);
        json_response(true, 'Créneau ajouté.', ['id' => (int)$pdo->lastInsertId()]);
        break;

    case 'modifier':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Droits insuffisants.', [], 403);
        }

        $id = (int)($_POST['id'] ?? 0);
        $stmtExist = $pdo->prepare('SELECT * FROM creneaux_emploi_temps WHERE id = :id AND etablissement_id = :e');
        $stmtExist->execute(['id' => $id, 'e' => $etabId]);
        $existant = $stmtExist->fetch();
        if (!$existant) {
            json_response(false, 'Créneau introuvable.', [], 404);
        }

        $matiereId = (int)($_POST['matiere_id'] ?? 0);
        $enseignantId = !empty($_POST['enseignant_id']) ? (int)$_POST['enseignant_id'] : null;
        $jour = (int)($_POST['jour_semaine'] ?? 0);
        $debut = trim($_POST['heure_debut'] ?? '');
        $fin = trim($_POST['heure_fin'] ?? '');
        $salle = trim($_POST['salle'] ?? '') ?: null;

        if ($matiereId <= 0 || $jour < 1 || $jour > 6 || $debut === '' || $fin === '' || strtotime($fin) <= strtotime($debut)) {
            json_response(false, 'Données invalides.', [], 422);
        }

        $conflit = creneauEnConflit($pdo, [
            'classe_id' => $existant['classe_id'], 'enseignant_id' => $enseignantId, 'salle' => $salle,
            'jour_semaine' => $jour, 'heure_debut' => $debut, 'heure_fin' => $fin,
        ], $id);
        if ($conflit) {
            json_response(false, $conflit, [], 409);
        }

        $stmt = $pdo->prepare(
            'UPDATE creneaux_emploi_temps
                SET matiere_id = :m, enseignant_id = :ens, salle = :salle, jour_semaine = :jour,
                    heure_debut = :debut, heure_fin = :fin
             WHERE id = :id AND etablissement_id = :e'
        );
        $stmt->execute([
            'm' => $matiereId, 'ens' => $enseignantId, 'salle' => $salle, 'jour' => $jour,
            'debut' => $debut, 'fin' => $fin, 'id' => $id, 'e' => $etabId,
        ]);

        json_response(true, 'Créneau mis à jour.');
        break;

    case 'supprimer':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Droits insuffisants.', [], 403);
        }
        $id = (int)($_POST['id'] ?? 0);
        $del = $pdo->prepare('DELETE FROM creneaux_emploi_temps WHERE id = :id AND etablissement_id = :e');
        $del->execute(['id' => $id, 'e' => $etabId]);
        json_response(true, 'Créneau supprimé.');
        break;

    default:
        json_response(false, 'Action inconnue.', [], 400);
}
