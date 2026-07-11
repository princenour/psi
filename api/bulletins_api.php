<?php
/**
 * api/bulletins_api.php — Calcul des bulletins et gestion des informations
 * du conseil de classe (mention, appréciation, absences/retards).
 *
 * Formules :
 *   Moyenne générale = Σ (Moy./20 × Coefficient) / Σ Coefficient  (toutes matières)
 *   Moyenne littéraire / scientifique / sportive = même formule, restreinte
 *     aux matières de la catégorie correspondante (matieres.categorie)
 *   Rang général = classement décroissant sur la moyenne générale (ex-aequo => même rang)
 *   Stats classe = plus forte / plus faible moyenne générale, moyenne générale de la classe
 *
 * Actions :
 *   - calculer      (POST) : recalcule les bulletins de toute une classe pour une période
 *   - lister        (GET)  : bulletins calculés pour une classe/période
 *   - maj_infos     (POST) : met à jour mention, appréciation conseil, absences/retards
 *                             (champs saisis manuellement, non recalculés automatiquement)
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
 * Calcule la moyenne pondérée (Σ points_coef / Σ coefficient) pour un élève/période,
 * éventuellement restreinte à une catégorie de matière donnée.
 */
function moyennePonderee(PDO $pdo, int $eleveId, int $periodeId, ?string $categorie = null): ?float
{
    $sql = "SELECT mm.points_coef, mm.coefficient FROM moyennes_matieres mm
            JOIN matieres m ON m.id = mm.matiere_id
            WHERE mm.eleve_id = :e AND mm.periode_id = :p";
    $params = ['e' => $eleveId, 'p' => $periodeId];
    if ($categorie !== null) {
        $sql .= ' AND m.categorie = :cat';
        $params['cat'] = $categorie;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $lignes = $stmt->fetchAll();

    if (empty($lignes)) return null;

    $sommePoints = 0.0;
    $sommeCoef = 0.0;
    foreach ($lignes as $l) {
        $sommePoints += (float)$l['points_coef'];
        $sommeCoef += (float)$l['coefficient'];
    }
    if ($sommeCoef <= 0) return null;

    return round($sommePoints / $sommeCoef, 2);
}

function recalculerBulletins(PDO $pdo, int $classeId, int $periodeId): array
{
    $stmtEleves = $pdo->prepare(
        "SELECT e.id FROM eleves e
         JOIN inscriptions i ON i.eleve_id = e.id
         WHERE i.classe_id = :c AND i.statut = 'en_cours'"
    );
    $stmtEleves->execute(['c' => $classeId]);
    $eleveIds = array_column($stmtEleves->fetchAll(), 'id');

    $resultats = [];
    foreach ($eleveIds as $eleveId) {
        $moyGenerale = moyennePonderee($pdo, $eleveId, $periodeId);
        if ($moyGenerale === null) continue; // aucune note saisie pour cet élève sur la période

        $resultats[] = [
            'eleve_id' => $eleveId,
            'moyenne_generale' => $moyGenerale,
            'moyenne_litteraire' => moyennePonderee($pdo, $eleveId, $periodeId, 'litteraire'),
            'moyenne_scientifique' => moyennePonderee($pdo, $eleveId, $periodeId, 'scientifique'),
            'moyenne_sportive' => moyennePonderee($pdo, $eleveId, $periodeId, 'sportive'),
        ];
    }

    if (empty($resultats)) return [];

    // Rang général (classement olympique, ex-aequo => même rang)
    usort($resultats, fn($a, $b) => $b['moyenne_generale'] <=> $a['moyenne_generale']);
    $rangCourant = 0;
    $precedente = null;
    $n = 0;
    foreach ($resultats as &$r) {
        $n++;
        if ($precedente === null || $r['moyenne_generale'] < $precedente) {
            $rangCourant = $n;
        }
        $r['rang_general'] = $rangCourant;
        $precedente = $r['moyenne_generale'];
    }
    unset($r);

    // Statistiques de classe
    $moyennes = array_column($resultats, 'moyenne_generale');
    $plusForte = max($moyennes);
    $plusFaible = min($moyennes);
    $moyenneClasse = round(array_sum($moyennes) / count($moyennes), 2);
    $effectif = count($resultats);

    $stmtUpsert = $pdo->prepare(
        'INSERT INTO bulletins
            (eleve_id, classe_id, periode_id, moyenne_generale, rang_general, effectif_classe,
             moyenne_litteraire, moyenne_scientifique, moyenne_sportive,
             plus_forte_moyenne, plus_faible_moyenne, moyenne_classe_generale, date_generation)
         VALUES
            (:eleve_id, :classe_id, :periode_id, :moy_gen, :rang, :effectif,
             :moy_litt, :moy_sci, :moy_sport,
             :plus_forte, :plus_faible, :moy_classe, NOW())
         ON DUPLICATE KEY UPDATE
            moyenne_generale = :moy_gen2, rang_general = :rang2, effectif_classe = :effectif2,
            moyenne_litteraire = :moy_litt2, moyenne_scientifique = :moy_sci2, moyenne_sportive = :moy_sport2,
            plus_forte_moyenne = :plus_forte2, plus_faible_moyenne = :plus_faible2,
            moyenne_classe_generale = :moy_classe2, date_generation = NOW()'
    );

    foreach ($resultats as $r) {
        $stmtUpsert->execute([
            'eleve_id' => $r['eleve_id'], 'classe_id' => $classeId, 'periode_id' => $periodeId,
            'moy_gen' => $r['moyenne_generale'], 'rang' => $r['rang_general'], 'effectif' => $effectif,
            'moy_litt' => $r['moyenne_litteraire'], 'moy_sci' => $r['moyenne_scientifique'], 'moy_sport' => $r['moyenne_sportive'],
            'plus_forte' => $plusForte, 'plus_faible' => $plusFaible, 'moy_classe' => $moyenneClasse,
            'moy_gen2' => $r['moyenne_generale'], 'rang2' => $r['rang_general'], 'effectif2' => $effectif,
            'moy_litt2' => $r['moyenne_litteraire'], 'moy_sci2' => $r['moyenne_scientifique'], 'moy_sport2' => $r['moyenne_sportive'],
            'plus_forte2' => $plusForte, 'plus_faible2' => $plusFaible, 'moy_classe2' => $moyenneClasse,
        ]);
    }

    return $resultats;
}

switch ($action) {

    case 'calculer':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Droits insuffisants.', [], 403);
        }
        $classeId = (int)($_POST['classe_id'] ?? 0);
        $periodeId = (int)($_POST['periode_id'] ?? 0);
        if (!$classeId || !$periodeId) {
            json_response(false, 'Paramètres manquants.', [], 422);
        }

        $resultats = recalculerBulletins($pdo, $classeId, $periodeId);
        if (empty($resultats)) {
            json_response(false, 'Aucune note trouvée pour cette classe sur cette période. Saisissez d\'abord les notes.', [], 422);
        }

        $nomClasse = $pdo->prepare('SELECT nom FROM classes WHERE id = :id');
        $nomClasse->execute(['id' => $classeId]);
        $nomClasse = $nomClasse->fetch()['nom'] ?? '';
        enregistrerActivite(
            $pdo, $user['etablissement_id'], 'bulletin',
            count($resultats) . " bulletin(s) calculé(s) pour la classe {$nomClasse}",
            $user['id']
        );

        json_response(true, count($resultats) . ' bulletin(s) calculé(s).', ['nb' => count($resultats)]);
        break;

    case 'lister':
        $classeId = (int)($_GET['classe_id'] ?? 0);
        $periodeId = (int)($_GET['periode_id'] ?? 0);

        // Correctif sécurité : cette action n'avait ni isolation multi-établissement
        // ni contrôle de rôle — n'importe quel utilisateur authentifié pouvait lister
        // les bulletins de n'importe quelle classe, y compris d'un autre établissement.
        // Règle : direction/secrétariat = accès complet ; enseignant = uniquement s'il
        // est professeur principal de cette classe (aucun autre enseignant n'a accès
        // aux bulletins, même s'il enseigne une matière dans cette classe).
        $verifClasse = $pdo->prepare('SELECT id FROM classes WHERE id = :c AND etablissement_id = :e');
        $verifClasse->execute(['c' => $classeId, 'e' => $user['etablissement_id']]);
        if (!$verifClasse->fetch()) {
            json_response(false, 'Classe introuvable.', [], 404);
        }

        if ($user['role'] === 'enseignant') {
            $enseignantId = (int)($user['enseignant_id'] ?? 0);
            if (!estProfPrincipal($pdo, $enseignantId, $classeId)) {
                refuserAccesPerimetre($pdo, $user, "bulletins_api.php?action=lister (classe={$classeId}) — réservé au professeur principal");
            }
        }

        $stmt = $pdo->prepare(
            "SELECT b.*, e.nom, e.prenom, e.matricule
             FROM bulletins b
             JOIN eleves e ON e.id = b.eleve_id
             WHERE b.classe_id = :c AND b.periode_id = :p
             ORDER BY b.rang_general"
        );
        $stmt->execute(['c' => $classeId, 'p' => $periodeId]);
        json_response(true, '', ['bulletins' => $stmt->fetchAll()]);
        break;

    case 'maj_infos':
        csrf_verify_or_die();
        if (!in_array($user['role'], ['direction', 'secretariat'], true)) {
            json_response(false, 'Droits insuffisants.', [], 403);
        }

        $eleveId = (int)($_POST['eleve_id'] ?? 0);
        $periodeId = (int)($_POST['periode_id'] ?? 0);
        $mention = $_POST['mention'] ?? '';
        $mention = in_array($mention, ['felicitations', 'encouragements', 'tableau_honneur', 'avertissement', 'blame'], true) ? $mention : null;

        $stmt = $pdo->prepare(
            'UPDATE bulletins SET
                mention = :mention, appreciation_conseil = :appreciation,
                absences_justifiees = :aj, absences_non_justifiees = :anj,
                retards = :retards, expulsions = :expulsions
             WHERE eleve_id = :e AND periode_id = :p'
        );
        $stmt->execute([
            'mention' => $mention,
            'appreciation' => trim($_POST['appreciation_conseil'] ?? '') ?: null,
            'aj' => (int)($_POST['absences_justifiees'] ?? 0),
            'anj' => (int)($_POST['absences_non_justifiees'] ?? 0),
            'retards' => (int)($_POST['retards'] ?? 0),
            'expulsions' => (int)($_POST['expulsions'] ?? 0),
            'e' => $eleveId,
            'p' => $periodeId,
        ]);

        json_response(true, 'Informations du conseil de classe mises à jour.');
        break;

    default:
        json_response(false, 'Action inconnue.', [], 400);
}
