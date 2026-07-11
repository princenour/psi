<?php
/**
 * api/notes_api.php — Saisie des notes (interro/devoir/composition) et calcul
 * automatique des moyennes/rangs, selon les formules officielles :
 *   Moyenne de classe = (Interrogation + Devoir) / 2
 *   Moyenne matière    = (Moyenne de classe + Composition) / 2
 *   Points coefficientés = Moyenne matière × Coefficient
 *   Rang = classement décroissant sur la Moyenne matière (ex-aequo => même rang)
 *
 * Actions :
 *   - matieres_de_classe (GET)  : matières affectées à une classe (avec coefficient)
 *   - lister             (GET)  : élèves inscrits + notes existantes + moyennes calculées
 *   - enregistrer        (POST) : enregistre les notes saisies puis recalcule
 *                                  moyennes/rangs pour toute la classe/matière/période
 *   - modifier_appreciation (POST) : modifie uniquement l'appréciation (texte libre enseignant)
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
 * Recalcule moyennes_matieres pour l'ensemble des élèves d'une classe, sur une
 * matière et une période données. Retourne le tableau des résultats calculés.
 */
function recalculerMoyennes(PDO $pdo, int $classeId, int $matiereId, int $periodeId): array
{
    // Coefficient de la matière pour cette classe
    $stmtCoef = $pdo->prepare('SELECT coefficient FROM matieres_classes WHERE classe_id = :c AND matiere_id = :m');
    $stmtCoef->execute(['c' => $classeId, 'm' => $matiereId]);
    $coefRow = $stmtCoef->fetch();
    $coefficient = $coefRow ? (float)$coefRow['coefficient'] : 1.0;

    // Élèves inscrits (en cours) dans la classe
    $stmtEleves = $pdo->prepare(
        "SELECT e.id FROM eleves e
         JOIN inscriptions i ON i.eleve_id = e.id
         WHERE i.classe_id = :c AND i.statut = 'en_cours'"
    );
    $stmtEleves->execute(['c' => $classeId]);
    $eleveIds = array_column($stmtEleves->fetchAll(), 'id');

    $resultats = [];

    foreach ($eleveIds as $eleveId) {
        $stmtNotes = $pdo->prepare(
            "SELECT type_evaluation, AVG(note) AS moyenne
             FROM notes
             WHERE eleve_id = :e AND matiere_id = :m AND classe_id = :c AND periode_id = :p
             GROUP BY type_evaluation"
        );
        $stmtNotes->execute(['e' => $eleveId, 'm' => $matiereId, 'c' => $classeId, 'p' => $periodeId]);
        $parType = [];
        foreach ($stmtNotes->fetchAll() as $row) {
            $parType[$row['type_evaluation']] = round((float)$row['moyenne'], 2);
        }

        $interro = $parType['interrogation'] ?? null;
        $devoir = $parType['devoir'] ?? null;
        $composition = $parType['composition'] ?? null;

        // Aucune note saisie pour cet élève dans cette matière/période -> on ignore
        if ($interro === null && $devoir === null && $composition === null) {
            continue;
        }

        // Moyenne de classe = (Interro + Devoir) / 2 (valeur manquante traitée comme 0 pour ne pas bloquer le calcul)
        $moyenneClasse = round((($interro ?? 0) + ($devoir ?? 0)) / 2, 2);

        // Moyenne matière = (Moyenne de classe + Composition) / 2 ; si composition absente, on retient la moyenne de classe
        $moyenne = $composition !== null ? round(($moyenneClasse + $composition) / 2, 2) : $moyenneClasse;

        $pointsCoef = round($moyenne * $coefficient, 2);

        $resultats[] = [
            'eleve_id' => $eleveId,
            'interrogation' => $interro,
            'devoir' => $devoir,
            'composition' => $composition,
            'moyenne_classe' => $moyenneClasse,
            'moyenne' => $moyenne,
            'coefficient' => $coefficient,
            'points_coef' => $pointsCoef,
        ];
    }

    // Classement (rang) décroissant sur "moyenne" — ex-aequo = même rang (classement olympique)
    usort($resultats, fn($a, $b) => $b['moyenne'] <=> $a['moyenne']);
    $rangCourant = 0;
    $moyennePrecedente = null;
    $nbAffiches = 0;
    foreach ($resultats as &$r) {
        $nbAffiches++;
        if ($moyennePrecedente === null || $r['moyenne'] < $moyennePrecedente) {
            $rangCourant = $nbAffiches;
        }
        $r['rang'] = $rangCourant;
        $moyennePrecedente = $r['moyenne'];
    }
    unset($r);

    // Upsert dans moyennes_matieres
    $stmtUpsert = $pdo->prepare(
        'INSERT INTO moyennes_matieres
            (eleve_id, matiere_id, classe_id, periode_id, moyenne_classe, composition, moyenne, coefficient, points_coef, rang, appreciation)
         VALUES
            (:eleve_id, :matiere_id, :classe_id, :periode_id, :moyenne_classe, :composition, :moyenne, :coefficient, :points_coef, :rang, :appreciation)
         ON DUPLICATE KEY UPDATE
            moyenne_classe = :moyenne_classe2, composition = :composition2, moyenne = :moyenne2,
            coefficient = :coefficient2, points_coef = :points_coef2, rang = :rang2, appreciation = :appreciation2'
    );

    foreach ($resultats as $r) {
        $appreciation = appreciationAuto((float)$r['moyenne']);
        $stmtUpsert->execute([
            'eleve_id' => $r['eleve_id'], 'matiere_id' => $matiereId, 'classe_id' => $classeId, 'periode_id' => $periodeId,
            'moyenne_classe' => $r['moyenne_classe'], 'composition' => $r['composition'], 'moyenne' => $r['moyenne'],
            'coefficient' => $r['coefficient'], 'points_coef' => $r['points_coef'], 'rang' => $r['rang'], 'appreciation' => $appreciation,
            'moyenne_classe2' => $r['moyenne_classe'], 'composition2' => $r['composition'], 'moyenne2' => $r['moyenne'],
            'coefficient2' => $r['coefficient'], 'points_coef2' => $r['points_coef'], 'rang2' => $r['rang'], 'appreciation2' => $appreciation,
        ]);
    }

    return $resultats;
}

switch ($action) {

    case 'matieres_de_classe':
        $classeId = (int)($_GET['classe_id'] ?? 0);

        if ($user['role'] === 'enseignant') {
            // Un enseignant ne doit voir QUE sa propre matière dans cette classe —
            // il ne doit même pas savoir qu'une autre matière y est enseignée.
            $stmt = $pdo->prepare(
                "SELECT m.id, m.nom, mc.coefficient
                 FROM matieres_classes mc
                 JOIN matieres m ON m.id = mc.matiere_id
                 WHERE mc.classe_id = :c AND mc.enseignant_id = :ens
                 ORDER BY m.nom"
            );
            $stmt->execute(['c' => $classeId, 'ens' => $user['enseignant_id'] ?? 0]);
        } else {
            $stmt = $pdo->prepare(
                "SELECT m.id, m.nom, mc.coefficient
                 FROM matieres_classes mc
                 JOIN matieres m ON m.id = mc.matiere_id
                 WHERE mc.classe_id = :c
                 ORDER BY m.nom"
            );
            $stmt->execute(['c' => $classeId]);
        }
        json_response(true, '', ['matieres' => $stmt->fetchAll()]);
        break;

    case 'lister':
        $classeId = (int)($_GET['classe_id'] ?? 0);
        $matiereId = (int)($_GET['matiere_id'] ?? 0);
        $periodeId = (int)($_GET['periode_id'] ?? 0);

        if (!$classeId || !$matiereId || !$periodeId) {
            json_response(false, 'Paramètres manquants.', [], 422);
        }

        if ($user['role'] === 'enseignant'
            && !classeMatiereDansPerimetre($pdo, $user['enseignant_id'] ?? 0, $user['etablissement_id'], $classeId, $matiereId)) {
            refuserAccesPerimetre($pdo, $user, "notes_api.php?action=lister (classe={$classeId}, matiere={$matiereId})");
        }

        // Coefficient
        $stmtCoef = $pdo->prepare('SELECT coefficient FROM matieres_classes WHERE classe_id = :c AND matiere_id = :m');
        $stmtCoef->execute(['c' => $classeId, 'm' => $matiereId]);
        $coefRow = $stmtCoef->fetch();
        $coefficient = $coefRow ? (float)$coefRow['coefficient'] : 1.0;

        // Élèves inscrits + notes existantes (moyenne par type) + moyenne_matieres déjà calculée
        $stmt = $pdo->prepare(
            "SELECT e.id AS eleve_id, e.nom, e.prenom,
                    (SELECT AVG(note) FROM notes WHERE eleve_id = e.id AND matiere_id = :m1 AND classe_id = :c1 AND periode_id = :p1 AND type_evaluation = 'interrogation') AS interrogation,
                    (SELECT AVG(note) FROM notes WHERE eleve_id = e.id AND matiere_id = :m2 AND classe_id = :c2 AND periode_id = :p2 AND type_evaluation = 'devoir') AS devoir,
                    (SELECT AVG(note) FROM notes WHERE eleve_id = e.id AND matiere_id = :m3 AND classe_id = :c3 AND periode_id = :p3 AND type_evaluation = 'composition') AS composition,
                    mm.moyenne_classe, mm.moyenne, mm.rang, mm.appreciation
             FROM eleves e
             JOIN inscriptions i ON i.eleve_id = e.id
             LEFT JOIN moyennes_matieres mm ON mm.eleve_id = e.id AND mm.matiere_id = :m4 AND mm.periode_id = :p4
             WHERE i.classe_id = :c4 AND i.statut = 'en_cours'
             ORDER BY e.nom, e.prenom"
        );
        $stmt->execute([
            'm1' => $matiereId, 'c1' => $classeId, 'p1' => $periodeId,
            'm2' => $matiereId, 'c2' => $classeId, 'p2' => $periodeId,
            'm3' => $matiereId, 'c3' => $classeId, 'p3' => $periodeId,
            'm4' => $matiereId, 'p4' => $periodeId, 'c4' => $classeId,
        ]);
        $eleves = $stmt->fetchAll();
        foreach ($eleves as &$el) {
            foreach (['interrogation', 'devoir', 'composition'] as $champ) {
                $el[$champ] = $el[$champ] !== null ? round((float)$el[$champ], 2) : null;
            }
        }

        json_response(true, '', ['eleves' => $eleves, 'coefficient' => $coefficient]);
        break;

    case 'enregistrer':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'enseignant'], true)) {
            json_response(false, 'Vous n\'avez pas les droits pour saisir des notes.', [], 403);
        }

        $classeId = (int)($_POST['classe_id'] ?? 0);
        $matiereId = (int)($_POST['matiere_id'] ?? 0);
        $periodeId = (int)($_POST['periode_id'] ?? 0);
        $notesJson = $_POST['notes'] ?? '';
        $notes = json_decode($notesJson, true);

        if (!$classeId || !$matiereId || !$periodeId || !is_array($notes)) {
            json_response(false, 'Données invalides.', [], 422);
        }

        if ($user['role'] === 'enseignant'
            && !classeMatiereDansPerimetre($pdo, $user['enseignant_id'] ?? 0, $user['etablissement_id'], $classeId, $matiereId)) {
            refuserAccesPerimetre($pdo, $user, "notes_api.php?action=enregistrer (classe={$classeId}, matiere={$matiereId})");
        }

        try {
            $pdo->beginTransaction();

            // Bonne pratique défensive : revérifier le périmètre juste avant l'écriture
            // (au cas où la session aurait été altérée entre le contrôle ci-dessus et ici).
            if ($user['role'] === 'enseignant'
                && !classeMatiereDansPerimetre($pdo, $user['enseignant_id'] ?? 0, $user['etablissement_id'], $classeId, $matiereId)) {
                $pdo->rollBack();
                refuserAccesPerimetre($pdo, $user, "notes_api.php?action=enregistrer [double contrôle transactionnel]");
            }

            foreach ($notes as $ligne) {
                $eleveId = (int)($ligne['eleve_id'] ?? 0);
                if ($eleveId <= 0) continue;

                foreach (['interrogation', 'devoir', 'composition'] as $type) {
                    $valeur = $ligne[$type] ?? null;

                    // Supprime les anciennes saisies de ce type pour cet élève/matière/période
                    // (on garde une seule valeur par type, conformément aux colonnes du bulletin)
                    $del = $pdo->prepare(
                        'DELETE FROM notes WHERE eleve_id = :e AND matiere_id = :m AND classe_id = :c AND periode_id = :p AND type_evaluation = :t'
                    );
                    $del->execute(['e' => $eleveId, 'm' => $matiereId, 'c' => $classeId, 'p' => $periodeId, 't' => $type]);

                    if ($valeur !== null && $valeur !== '') {
                        $note = (float)$valeur;
                        if ($note < 0 || $note > 20) continue; // valeur hors limites ignorée

                        $ins = $pdo->prepare(
                            'INSERT INTO notes (eleve_id, matiere_id, classe_id, enseignant_id, periode_id, type_evaluation, note, note_sur, date_evaluation)
                             VALUES (:e, :m, :c, :ens, :p, :t, :note, 20.00, CURDATE())'
                        );
                        $ins->execute([
                            'e' => $eleveId, 'm' => $matiereId, 'c' => $classeId,
                            // notes.enseignant_id référence enseignants.id (PAS utilisateurs.id) —
                            // bug corrigé : on utilisait $user['id'] par erreur.
                            'ens' => $user['role'] === 'enseignant' ? ($user['enseignant_id'] ?? null) : null,
                            'p' => $periodeId, 't' => $type, 'note' => $note,
                        ]);
                    }
                }
            }

            $resultats = recalculerMoyennes($pdo, $classeId, $matiereId, $periodeId);

            $pdo->commit();
        } catch (Exception $ex) {
            $pdo->rollBack();
            json_response(false, 'Erreur lors de l\'enregistrement des notes.', [], 500);
        }

        json_response(true, 'Notes enregistrées et moyennes recalculées.', ['resultats' => $resultats]);
        break;

    case 'modifier_appreciation':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'enseignant'], true)) {
            json_response(false, 'Droits insuffisants.', [], 403);
        }
        $eleveId = (int)($_POST['eleve_id'] ?? 0);
        $matiereId = (int)($_POST['matiere_id'] ?? 0);
        $periodeId = (int)($_POST['periode_id'] ?? 0);
        $classeId = (int)($_POST['classe_id'] ?? 0);
        $appreciation = trim($_POST['appreciation'] ?? '');

        if ($user['role'] === 'enseignant'
            && !classeMatiereDansPerimetre($pdo, $user['enseignant_id'] ?? 0, $user['etablissement_id'], $classeId, $matiereId)) {
            refuserAccesPerimetre($pdo, $user, "notes_api.php?action=modifier_appreciation (classe={$classeId}, matiere={$matiereId})");
        }

        $stmt = $pdo->prepare(
            'UPDATE moyennes_matieres SET appreciation = :a WHERE eleve_id = :e AND matiere_id = :m AND periode_id = :p'
        );
        $stmt->execute(['a' => $appreciation, 'e' => $eleveId, 'm' => $matiereId, 'p' => $periodeId]);

        json_response(true, 'Appréciation mise à jour.');
        break;

    default:
        json_response(false, 'Action inconnue.', [], 400);
}
