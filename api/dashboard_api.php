<?php
/**
 * api/dashboard_api.php — Alimente le tableau de bord administrateur enrichi.
 *
 * Actions :
 *   - stats_cartes       : cartes statistiques (effectifs, connectés, absents du jour...)
 *   - graphique_effectifs : nouvelles inscriptions par mois (12 derniers mois)
 *   - graphique_resultats  : moyenne générale de l'établissement par semestre
 *   - graphique_paiements  : recettes par mois (12 derniers mois)
 *   - repartition_sexe     : effectif garçons/filles
 *   - taux_reussite_classes: % de réussite (moyenne ≥ 10) par classe, dernier semestre calculé
 *   - activite_recente     : derniers événements du journal d'activité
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
$etabId = $user['etablissement_id'];
$action = $_GET['action'] ?? '';

// Les statistiques globales de l'établissement sont réservées à direction/secretariat.
// Un enseignant n'a accès qu'à sa propre action "mes_classes" (voir plus bas).
$actionsGlobalesReservees = [
    'stats_cartes', 'graphique_effectifs', 'graphique_resultats',
    'graphique_paiements', 'repartition_sexe', 'taux_reussite_classes', 'activite_recente',
];
if ($user['role'] === 'enseignant' && in_array($action, $actionsGlobalesReservees, true)) {
    json_response(false, 'Accès non autorisé.', [], 403);
}

switch ($action) {

    case 'mes_classes':
        // Tableau de bord enseignant : uniquement ses classes/matières + effectifs,
        // avec un raccourci direct vers la saisie de notes pré-filtrée.
        $perimetre = perimetreEnseignant($pdo, $user['enseignant_id'] ?? 0, $etabId);

        $resultat = [];
        foreach ($perimetre as $ligne) {
            $stmtEffectif = $pdo->prepare(
                "SELECT COUNT(*) c FROM inscriptions WHERE classe_id = :c AND statut = 'en_cours'"
            );
            $stmtEffectif->execute(['c' => $ligne['classe_id']]);
            $resultat[] = [
                'classe_id' => $ligne['classe_id'],
                'classe_nom' => $ligne['classe_nom'],
                'matiere_id' => $ligne['matiere_id'],
                'matiere_nom' => $ligne['matiere_nom'],
                'coefficient' => $ligne['coefficient'],
                'effectif' => (int)$stmtEffectif->fetch()['c'],
            ];
        }

        json_response(true, '', [
            'classes' => $resultat,
            'nb_classes_distinctes' => count(array_unique(array_column($resultat, 'classe_id'))),
        ]);
        break;

    case 'stats_cartes':
        $requeteUnique = function (string $sql, array $params = []) use ($pdo) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetch();
        };

        $eleves = $requeteUnique("SELECT COUNT(*) c, SUM(sexe='M') garcons, SUM(sexe='F') filles FROM eleves WHERE etablissement_id = :e AND statut = 'actif'", ['e' => $etabId]);
        $enseignants = $requeteUnique("SELECT COUNT(*) c FROM enseignants WHERE etablissement_id = :e AND statut = 'actif'", ['e' => $etabId]);
        $classes = $requeteUnique("SELECT COUNT(*) c FROM classes cl JOIN annees_scolaires a ON a.id = cl.annee_scolaire_id WHERE cl.etablissement_id = :e AND a.active = 1", ['e' => $etabId]);
        $parents = $requeteUnique("SELECT COUNT(DISTINCT pe.parent_id) c FROM parents_eleves pe JOIN eleves e ON e.id = pe.eleve_id WHERE e.etablissement_id = :e", ['e' => $etabId]);

        // "Connectés" = activité dans les 15 dernières minutes (approximation raisonnable
        // sans infrastructure de sessions temps réel dédiée)
        $connectesUtilisateurs = $requeteUnique(
            "SELECT COUNT(*) c FROM utilisateurs WHERE etablissement_id = :e AND derniere_connexion >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)",
            ['e' => $etabId]
        );

        $absentsJour = $requeteUnique(
            "SELECT COUNT(DISTINCT a.eleve_id) c FROM absences a JOIN classes cl ON cl.id = a.classe_id
             WHERE cl.etablissement_id = :e AND a.date_absence = CURDATE()",
            ['e' => $etabId]
        );

        $paiementsEnAttente = $requeteUnique(
            "SELECT COUNT(*) c FROM paiements p JOIN eleves e ON e.id = p.eleve_id
             WHERE e.etablissement_id = :e AND p.statut = 'en_attente'",
            ['e' => $etabId]
        );

        $bulletinsGeneres = $requeteUnique(
            "SELECT COUNT(*) c FROM bulletins b JOIN classes cl ON cl.id = b.classe_id
             JOIN annees_scolaires a ON a.id = cl.annee_scolaire_id
             WHERE cl.etablissement_id = :e AND a.active = 1",
            ['e' => $etabId]
        );

        json_response(true, '', [
            'eleves_total' => (int)$eleves['c'], 'garcons' => (int)$eleves['garcons'], 'filles' => (int)$eleves['filles'],
            'enseignants' => (int)$enseignants['c'],
            'classes' => (int)$classes['c'],
            'parents' => (int)$parents['c'],
            'connectes' => (int)$connectesUtilisateurs['c'],
            'absents_jour' => (int)$absentsJour['c'],
            'paiements_en_attente' => (int)$paiementsEnAttente['c'],
            'bulletins_generes' => (int)$bulletinsGeneres['c'],
        ]);
        break;

    case 'graphique_effectifs':
        $stmt = $pdo->prepare(
            "SELECT DATE_FORMAT(date_inscription, '%Y-%m') AS mois, COUNT(*) AS nb
             FROM eleves WHERE etablissement_id = :e AND date_inscription >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
             GROUP BY mois ORDER BY mois"
        );
        $stmt->execute(['e' => $etabId]);
        $parMois = array_column($stmt->fetchAll(), 'nb', 'mois');

        $resultat = [];
        for ($i = 11; $i >= 0; $i--) {
            $cle = date('Y-m', strtotime("-{$i} months"));
            $resultat[$cle] = (int)($parMois[$cle] ?? 0);
        }
        json_response(true, '', ['effectifs' => $resultat]);
        break;

    case 'graphique_resultats':
        $stmt = $pdo->prepare(
            "SELECT p.nom AS periode, p.ordre, AVG(b.moyenne_generale) AS moyenne
             FROM bulletins b
             JOIN periodes p ON p.id = b.periode_id
             JOIN annees_scolaires a ON a.id = p.annee_scolaire_id
             JOIN classes cl ON cl.id = b.classe_id
             WHERE cl.etablissement_id = :e AND a.active = 1
             GROUP BY p.id, p.nom, p.ordre
             ORDER BY p.ordre"
        );
        $stmt->execute(['e' => $etabId]);
        $lignes = $stmt->fetchAll();
        foreach ($lignes as &$l) $l['moyenne'] = round((float)$l['moyenne'], 2);
        json_response(true, '', ['resultats' => $lignes]);
        break;

    case 'graphique_paiements':
        $stmt = $pdo->prepare(
            "SELECT DATE_FORMAT(p.date_paiement, '%Y-%m') AS mois, SUM(p.montant) AS total
             FROM paiements p JOIN eleves e ON e.id = p.eleve_id
             WHERE e.etablissement_id = :e AND p.statut = 'valide'
               AND p.date_paiement >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
             GROUP BY mois ORDER BY mois"
        );
        $stmt->execute(['e' => $etabId]);
        $parMois = array_column($stmt->fetchAll(), 'total', 'mois');

        $resultat = [];
        for ($i = 11; $i >= 0; $i--) {
            $cle = date('Y-m', strtotime("-{$i} months"));
            $resultat[$cle] = (float)($parMois[$cle] ?? 0);
        }
        json_response(true, '', ['paiements' => $resultat]);
        break;

    case 'repartition_sexe':
        $stmt = $pdo->prepare("SELECT sexe, COUNT(*) c FROM eleves WHERE etablissement_id = :e AND statut = 'actif' GROUP BY sexe");
        $stmt->execute(['e' => $etabId]);
        $lignes = $stmt->fetchAll();
        $garcons = 0; $filles = 0;
        foreach ($lignes as $l) {
            if ($l['sexe'] === 'M') $garcons = (int)$l['c']; else $filles = (int)$l['c'];
        }
        json_response(true, '', ['garcons' => $garcons, 'filles' => $filles]);
        break;

    case 'taux_reussite_classes':
        // Dernière période pour laquelle des bulletins existent (l'année active)
        $periode = $pdo->prepare(
            "SELECT b.periode_id, p.nom FROM bulletins b
             JOIN periodes p ON p.id = b.periode_id
             JOIN classes cl ON cl.id = b.classe_id
             JOIN annees_scolaires a ON a.id = cl.annee_scolaire_id
             WHERE cl.etablissement_id = :e AND a.active = 1
             ORDER BY p.ordre DESC LIMIT 1"
        );
        $periode->execute(['e' => $etabId]);
        $periode = $periode->fetch();

        if (!$periode) {
            json_response(true, '', ['classes' => [], 'periode' => null]);
        }

        $stmt = $pdo->prepare(
            "SELECT cl.nom AS classe, n.nom AS niveau,
                    COUNT(*) AS total, SUM(b.moyenne_generale >= 10) AS reussite
             FROM bulletins b
             JOIN classes cl ON cl.id = b.classe_id
             JOIN niveaux n ON n.id = cl.niveau_id
             WHERE b.periode_id = :p AND cl.etablissement_id = :e
             GROUP BY cl.id, cl.nom, n.nom, n.ordre
             ORDER BY n.ordre, cl.nom"
        );
        $stmt->execute(['p' => $periode['periode_id'], 'e' => $etabId]);
        $classes = $stmt->fetchAll();
        foreach ($classes as &$c) {
            $c['total'] = (int)$c['total'];
            $c['reussite'] = (int)$c['reussite'];
            $c['taux'] = $c['total'] > 0 ? round(($c['reussite'] / $c['total']) * 100, 1) : 0;
        }

        json_response(true, '', ['classes' => $classes, 'periode' => $periode['nom']]);
        break;

    case 'activite_recente':
        $stmt = $pdo->prepare(
            "SELECT ja.type, ja.description, ja.created_at, u.prenom AS user_prenom, u.nom AS user_nom
             FROM journal_activite ja
             LEFT JOIN utilisateurs u ON u.id = ja.utilisateur_id
             WHERE ja.etablissement_id = :e
             ORDER BY ja.created_at DESC
             LIMIT 15"
        );
        $stmt->execute(['e' => $etabId]);
        json_response(true, '', ['activites' => $stmt->fetchAll()]);
        break;

    default:
        json_response(false, 'Action inconnue.', [], 400);
}
