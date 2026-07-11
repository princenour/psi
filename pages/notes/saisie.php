<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/perimetre.php';
$user = require_auth();

$pdo = getDB();

if ($user['role'] === 'enseignant') {
    // Un enseignant ne doit se voir proposer que les classes de son périmètre pédagogique
    // (affichage pour l'ergonomie ; la sécurité réelle est appliquée côté api/notes_api.php).
    $classeIds = classesDuPerimetre($pdo, $user['enseignant_id'] ?? 0, $user['etablissement_id']);
    if (empty($classeIds)) {
        $classes = [];
    } else {
        $placeholders = implode(',', array_fill(0, count($classeIds), '?'));
        $stmt = $pdo->prepare(
            "SELECT cl.id, cl.nom, n.nom AS niveau FROM classes cl
             JOIN annees_scolaires a ON a.id = cl.annee_scolaire_id
             JOIN niveaux n ON n.id = cl.niveau_id
             WHERE cl.etablissement_id = ? AND a.active = 1 AND cl.id IN ($placeholders)
             ORDER BY n.ordre, cl.nom"
        );
        $stmt->execute([$user['etablissement_id'], ...$classeIds]);
        $classes = $stmt->fetchAll();
    }
} else {
    // Classes de l'année active
    $stmt = $pdo->prepare(
        "SELECT cl.id, cl.nom, n.nom AS niveau FROM classes cl
         JOIN annees_scolaires a ON a.id = cl.annee_scolaire_id
         JOIN niveaux n ON n.id = cl.niveau_id
         WHERE cl.etablissement_id = :e AND a.active = 1
         ORDER BY n.ordre, cl.nom"
    );
    $stmt->execute(['e' => $user['etablissement_id']]);
    $classes = $stmt->fetchAll();
}

// Périodes (semestres) de l'année active
$stmt = $pdo->prepare(
    "SELECT p.id, p.nom FROM periodes p
     JOIN annees_scolaires a ON a.id = p.annee_scolaire_id
     WHERE a.etablissement_id = :e AND a.active = 1
     ORDER BY p.ordre"
);
$stmt->execute(['e' => $user['etablissement_id']]);
$periodes = $stmt->fetchAll();

$pageTitle = 'Saisie des notes';
$currentPage = 'notes';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <h2>Sélection</h2>
    <div class="form-row" style="grid-template-columns: 1fr 1fr 1fr;">
        <div class="form-group">
            <label for="select-classe">Classe *</label>
            <select id="select-classe">
                <option value="">— Choisir —</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= (int)$c['id'] ?>"><?= e($c['niveau'] . ' — ' . $c['nom']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="select-matiere">Matière *</label>
            <select id="select-matiere" disabled>
                <option value="">— Choisir une classe d'abord —</option>
            </select>
        </div>
        <div class="form-group">
            <label for="select-periode">Semestre *</label>
            <select id="select-periode">
                <?php foreach ($periodes as $p): ?>
                    <option value="<?= (int)$p['id'] ?>"><?= e($p['nom']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
</div>

<div class="card" id="carte-saisie" style="display:none;">
    <div class="flex-between">
        <h2 class="mb-0">Notes — <span id="titre-contexte"></span></h2>
        <button id="btn-calculer" class="btn btn-primary">Enregistrer &amp; calculer les moyennes</button>
    </div>
    <p class="text-muted">
        Coefficient de la matière pour cette classe : <strong id="coef-affiche">—</strong>.
        Formules : Moy. de classe = (Interro + Devoir) / 2 &nbsp;•&nbsp; Moy./20 = (Moy. de classe + Composition) / 2 &nbsp;•&nbsp; Moy. Coef. = Moy./20 × Coefficient.
    </p>
    <div id="alert-notes"></div>

    <table class="mt-16">
        <thead>
            <tr>
                <th>Élève</th>
                <th style="width:110px;">Interrogation /20</th>
                <th style="width:110px;">Devoir /20</th>
                <th style="width:110px;">Composition /20</th>
                <th style="width:110px;">Moy. classe</th>
                <th style="width:110px;">Moy./20</th>
                <th style="width:90px;">Rang</th>
                <th>Appréciation</th>
            </tr>
        </thead>
        <tbody id="tbody-notes">
            <tr><td colspan="8" class="text-muted">Sélectionnez une classe et une matière.</td></tr>
        </tbody>
    </table>
</div>

<script>const CSRF_TOKEN = "<?= csrf_token() ?>";</script>
<script src="/psi-admin/assets/js/notes.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
