<?php
/**
 * api/recherche_api.php — Recherche globale instantanée, accessible depuis la topbar
 * de n'importe quelle page. Cherche par nom, prénom, matricule, classe, téléphone parent.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/perimetre.php';

header('Content-Type: application/json; charset=utf-8');

$user = utilisateur_connecte();
if (!$user) {
    json_response(false, 'Session expirée.', [], 401);
}

$q = trim($_GET['q'] ?? '');
if (mb_strlen($q) < 2) {
    json_response(true, '', ['eleves' => [], 'classes' => [], 'enseignants' => []]);
}

$pdo = getDB();
$etabId = $user['etablissement_id'];
$like = '%' . $q . '%';

// --- Contrôle d'accès (correctif sécurité) ---
// Avant ce correctif, la recherche globale n'appliquait AUCUN filtre de
// périmètre : un enseignant pouvait retrouver n'importe quel élève de
// l'établissement (nom, photo, classe) depuis la barre de recherche de la
// topbar, indépendamment de ses classes réelles — ce qui contournait tout
// le modèle de périmètre appliqué ailleurs (profil_api.php, absences_api.php...).
// Un enseignant ne doit désormais retrouver que les élèves inscrits dans
// une classe de son périmètre (matière enseignée) ou dont il est
// professeur principal.
$classesAutoriseesRecherche = null;
if ($user['role'] === 'enseignant') {
    $enseignantId = (int)($user['enseignant_id'] ?? 0);
    $classesAutoriseesRecherche = array_values(array_unique(array_merge(
        classesDuPerimetre($pdo, $enseignantId, $etabId),
        classesDontProfPrincipal($pdo, $enseignantId, $etabId)
    )));
}

// Élèves : nom, prénom, matricule, contact parent
if ($user['role'] === 'enseignant') {
    if (empty($classesAutoriseesRecherche)) {
        $eleves = [];
    } else {
        $placeholders = [];
        $params = ['etab' => $etabId, 'q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like, 'q5' => $like];
        foreach ($classesAutoriseesRecherche as $i => $cid) {
            $key = "perim{$i}";
            $placeholders[] = ":{$key}";
            $params[$key] = $cid;
        }
        $stmt = $pdo->prepare(
            "SELECT e.id, e.nom, e.prenom, e.matricule, e.photo,
                    cl.nom AS classe_nom
             FROM eleves e
             JOIN inscriptions i ON i.eleve_id = e.id AND i.statut = 'en_cours'
             JOIN classes cl ON cl.id = i.classe_id
             WHERE e.etablissement_id = :etab AND i.classe_id IN (" . implode(',', $placeholders) . ")
               AND (e.nom LIKE :q1 OR e.prenom LIKE :q2 OR e.matricule LIKE :q3 OR e.contact_parent LIKE :q4
                    OR CONCAT(e.prenom, ' ', e.nom) LIKE :q5)
             ORDER BY e.nom LIMIT 8"
        );
        $stmt->execute($params);
        $eleves = $stmt->fetchAll();
    }
} else {
    $stmt = $pdo->prepare(
        "SELECT e.id, e.nom, e.prenom, e.matricule, e.photo,
                (SELECT cl.nom FROM inscriptions i JOIN classes cl ON cl.id = i.classe_id
                 WHERE i.eleve_id = e.id AND i.statut = 'en_cours' LIMIT 1) AS classe_nom
         FROM eleves e
         WHERE e.etablissement_id = :etab
           AND (e.nom LIKE :q1 OR e.prenom LIKE :q2 OR e.matricule LIKE :q3 OR e.contact_parent LIKE :q4
                OR CONCAT(e.prenom, ' ', e.nom) LIKE :q5)
         ORDER BY e.nom LIMIT 8"
    );
    $stmt->execute(['etab' => $etabId, 'q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like, 'q5' => $like]);
    $eleves = $stmt->fetchAll();
}
foreach ($eleves as &$el) {
    $el['photo_url'] = !empty($el['photo']) ? UPLOAD_ELEVES_URL . $el['photo'] : null;
}
unset($el);

// Classes (par nom de classe ou de niveau) — un enseignant ne voit que ses classes de périmètre
if ($user['role'] === 'enseignant') {
    if (empty($classesAutoriseesRecherche)) {
        $classes = [];
    } else {
        $placeholders = [];
        $params = ['etab' => $etabId, 'q1' => $like, 'q2' => $like];
        foreach ($classesAutoriseesRecherche as $i => $cid) {
            $key = "perim{$i}";
            $placeholders[] = ":{$key}";
            $params[$key] = $cid;
        }
        $stmt = $pdo->prepare(
            "SELECT cl.id, cl.nom, n.nom AS niveau
             FROM classes cl
             JOIN niveaux n ON n.id = cl.niveau_id
             JOIN annees_scolaires a ON a.id = cl.annee_scolaire_id
             WHERE cl.etablissement_id = :etab AND a.active = 1 AND cl.id IN (" . implode(',', $placeholders) . ")
               AND (cl.nom LIKE :q1 OR n.nom LIKE :q2)
             ORDER BY cl.nom LIMIT 5"
        );
        $stmt->execute($params);
        $classes = $stmt->fetchAll();
    }
} else {
    $stmt = $pdo->prepare(
        "SELECT cl.id, cl.nom, n.nom AS niveau
         FROM classes cl
         JOIN niveaux n ON n.id = cl.niveau_id
         JOIN annees_scolaires a ON a.id = cl.annee_scolaire_id
         WHERE cl.etablissement_id = :etab AND a.active = 1
           AND (cl.nom LIKE :q1 OR n.nom LIKE :q2)
         ORDER BY cl.nom LIMIT 5"
    );
    $stmt->execute(['etab' => $etabId, 'q1' => $like, 'q2' => $like]);
    $classes = $stmt->fetchAll();
}

// Enseignants : annuaire, réservé direction/secrétariat (cf. enseignants_api.php)
if (in_array($user['role'], ['direction', 'secretariat'], true)) {
    $stmt = $pdo->prepare(
        "SELECT id, nom, prenom, specialite FROM enseignants
         WHERE etablissement_id = :etab AND (nom LIKE :q1 OR prenom LIKE :q2 OR CONCAT(prenom,' ',nom) LIKE :q3)
         ORDER BY nom LIMIT 5"
    );
    $stmt->execute(['etab' => $etabId, 'q1' => $like, 'q2' => $like, 'q3' => $like]);
    $enseignants = $stmt->fetchAll();
} else {
    $enseignants = [];
}

json_response(true, '', ['eleves' => $eleves, 'classes' => $classes, 'enseignants' => $enseignants]);
