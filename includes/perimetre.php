<?php
/**
 * includes/perimetre.php — Périmètre pédagogique des enseignants.
 *
 * Source de vérité UNIQUE pour déterminer sur quelles classes/matières un
 * enseignant a le droit d'agir (lecture ou écriture). Toute vérification de
 * périmètre, dans n'importe quel endpoint api/*.php, doit passer par les
 * fonctions de ce fichier — ne jamais réimplémenter la logique ailleurs
 * (défense en profondeur : le front peut filtrer l'affichage pour
 * l'ergonomie, mais ce n'est pas une mesure de sécurité suffisante).
 */

require_once __DIR__ . '/db.php';

/**
 * Retourne la liste des couples (classe_id, matiere_id, matiere_nom, classe_nom, coefficient)
 * que l'enseignant connecté est autorisé à gérer, pour l'année scolaire active
 * de l'établissement donné.
 *
 * @return array<int, array{classe_id:int, matiere_id:int, matiere_nom:string, classe_nom:string, coefficient:float}>
 */
function perimetreEnseignant(PDO $pdo, int $enseignantId, int $etablissementId): array
{
    if ($enseignantId <= 0) {
        return [];
    }

    static $cache = [];
    $cleCache = $enseignantId . ':' . $etablissementId;
    if (isset($cache[$cleCache])) {
        return $cache[$cleCache];
    }

    $stmt = $pdo->prepare(
        "SELECT mc.classe_id, mc.matiere_id, m.nom AS matiere_nom, cl.nom AS classe_nom, mc.coefficient
         FROM matieres_classes mc
         JOIN classes cl ON cl.id = mc.classe_id
         JOIN matieres m ON m.id = mc.matiere_id
         JOIN annees_scolaires a ON a.id = cl.annee_scolaire_id
         WHERE mc.enseignant_id = :ens
           AND cl.etablissement_id = :etab
           AND a.active = 1
         ORDER BY cl.nom, m.nom"
    );
    $stmt->execute(['ens' => $enseignantId, 'etab' => $etablissementId]);
    $lignes = $stmt->fetchAll();

    foreach ($lignes as &$l) {
        $l['classe_id'] = (int)$l['classe_id'];
        $l['matiere_id'] = (int)$l['matiere_id'];
        $l['coefficient'] = (float)$l['coefficient'];
    }
    unset($l);

    $cache[$cleCache] = $lignes;
    return $lignes;
}

/**
 * Retourne uniquement les identifiants de classes distinctes du périmètre
 * (pratique pour les clauses WHERE classe_id IN (...)).
 *
 * @return int[]
 */
function classesDuPerimetre(PDO $pdo, int $enseignantId, int $etablissementId): array
{
    $classes = array_column(perimetreEnseignant($pdo, $enseignantId, $etablissementId), 'classe_id');
    return array_values(array_unique($classes));
}

/**
 * Vérifie que le couple (classe_id, matiere_id) demandé fait bien partie du
 * périmètre de l'enseignant connecté. À utiliser en tête de chaque action
 * d'API sensible (lecture ET écriture) dès que $user['role'] === 'enseignant'.
 */
function classeMatiereDansPerimetre(PDO $pdo, int $enseignantId, int $etablissementId, int $classeId, int $matiereId): bool
{
    foreach (perimetreEnseignant($pdo, $enseignantId, $etablissementId) as $ligne) {
        if ($ligne['classe_id'] === $classeId && $ligne['matiere_id'] === $matiereId) {
            return true;
        }
    }
    return false;
}

/**
 * Vérifie qu'une classe (peu importe la matière) fait partie du périmètre.
 */
function classeDansPerimetre(PDO $pdo, int $enseignantId, int $etablissementId, int $classeId): bool
{
    return in_array($classeId, classesDuPerimetre($pdo, $enseignantId, $etablissementId), true);
}

/**
 * Retourne l'id de la classe actuelle (inscription en cours) d'un élève, ou null
 * si l'élève n'a pas d'inscription "en_cours" (élève radié/transféré par exemple).
 */
function classeActuelleEleve(PDO $pdo, int $eleveId): ?int
{
    $stmt = $pdo->prepare(
        "SELECT classe_id FROM inscriptions WHERE eleve_id = :e AND statut = 'en_cours' ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute(['e' => $eleveId]);
    $row = $stmt->fetch();
    return $row ? (int)$row['classe_id'] : null;
}

/**
 * Vérifie si l'enseignant est le professeur principal de la classe donnée
 * (classes.enseignant_principal_id). Un professeur principal a un accès en
 * lecture élargi à toute sa classe (absences, moyenne générale, bulletins,
 * contacts parents) même sur les matières qu'il n'enseigne pas — mais PAS
 * aux données financières, qui restent réservées à direction/secrétariat.
 */
function estProfPrincipal(PDO $pdo, int $enseignantId, int $classeId): bool
{
    if ($enseignantId <= 0 || $classeId <= 0) {
        return false;
    }
    $stmt = $pdo->prepare('SELECT 1 FROM classes WHERE id = :c AND enseignant_principal_id = :ens');
    $stmt->execute(['c' => $classeId, 'ens' => $enseignantId]);
    return (bool)$stmt->fetch();
}

/**
 * Raccourci : l'enseignant est-il le professeur principal de la classe
 * actuelle de cet élève (inscription en cours) ?
 */
function estProfPrincipalDeEleve(PDO $pdo, int $enseignantId, int $eleveId): bool
{
    $classeId = classeActuelleEleve($pdo, $eleveId);
    if ($classeId === null) {
        return false;
    }
    return estProfPrincipal($pdo, $enseignantId, $classeId);
}

/**
 * Retourne les identifiants des classes dont l'enseignant est professeur
 * principal, pour l'établissement donné (utile pour des clauses WHERE IN).
 *
 * @return int[]
 */
function classesDontProfPrincipal(PDO $pdo, int $enseignantId, int $etablissementId): array
{
    if ($enseignantId <= 0) {
        return [];
    }
    $stmt = $pdo->prepare(
        'SELECT id FROM classes WHERE enseignant_principal_id = :ens AND etablissement_id = :e'
    );
    $stmt->execute(['ens' => $enseignantId, 'e' => $etablissementId]);
    return array_map('intval', array_column($stmt->fetchAll(), 'id'));
}

/**
 * Journalise une tentative d'accès hors périmètre (défense en profondeur +
 * traçabilité) puis termine la requête avec une réponse JSON 403.
 * Utilise le journal_activite existant (aucune nouvelle table nécessaire).
 */
function refuserAccesPerimetre(PDO $pdo, array $user, string $contexte): void
{
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO journal_activite (etablissement_id, type, description, utilisateur_id, eleve_id)
             VALUES (:e, :type, :desc, :user, NULL)'
        );
        $stmt->execute([
            'e' => $user['etablissement_id'],
            // journal_activite.type est un ENUM fermé (inscription/paiement/absence/bulletin/
            // note/message/autre) : pas de valeur "acces_refuse" dédiée, donc on utilise 'autre'
            // et on rend l'événement identifiable sans ambiguïté dans la description.
            'type' => 'autre',
            'desc' => "[Accès refusé] {$user['prenom']} {$user['nom']} — {$contexte}",
            'user' => $user['id'],
        ]);
    } catch (Exception $ex) {
        error_log('Journal activité (accès refusé) : échec d\'enregistrement - ' . $ex->getMessage());
    }

    json_response(false, 'Accès non autorisé à cette matière/classe.', [], 403);
}
