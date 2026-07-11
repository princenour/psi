<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
$user = require_auth();

$pdo = getDB();

$stmt = $pdo->prepare(
    "SELECT cl.id, cl.nom, n.nom AS niveau FROM classes cl
     JOIN annees_scolaires a ON a.id = cl.annee_scolaire_id
     JOIN niveaux n ON n.id = cl.niveau_id
     WHERE cl.etablissement_id = :e AND a.active = 1
     ORDER BY n.ordre, cl.nom"
);
$stmt->execute(['e' => $user['etablissement_id']]);
$classes = $stmt->fetchAll();

$classeSelectionneeId = (int)($_GET['classe_id'] ?? ($classes[0]['id'] ?? 0));

$pageTitle = 'Matières & coefficients';
$currentPage = 'matieres';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <h2>Catalogue des matières de l'établissement</h2>
    <div id="alert-matiere"></div>
    <form id="form-nouvelle-matiere" class="form-row" style="grid-template-columns: 2fr 1fr 1fr auto; align-items:end;">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <div class="form-group mb-0">
            <label for="nom_matiere">Nom de la matière</label>
            <input type="text" id="nom_matiere" name="nom" required placeholder="Ex: Philosophie">
        </div>
        <div class="form-group mb-0">
            <label for="code_matiere">Code (optionnel)</label>
            <input type="text" id="code_matiere" name="code" placeholder="Ex: PHILO">
        </div>
        <div class="form-group mb-0">
            <label for="categorie_matiere">Catégorie</label>
            <select id="categorie_matiere" name="categorie">
                <option value="litteraire">Littéraire</option>
                <option value="scientifique">Scientifique</option>
                <option value="sportive">Sportive</option>
                <option value="autre" selected>Autre</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary" style="height:42px;">Ajouter</button>
    </form>
    <table class="mt-16">
        <thead><tr><th>Nom</th><th>Code</th><th>Catégorie</th></tr></thead>
        <tbody id="tbody-catalogue"><tr><td colspan="3" class="text-muted">Chargement...</td></tr></tbody>
    </table>
</div>

<div class="card">
    <div class="flex-between">
        <h2 class="mb-0">Affectation par classe (coefficients &amp; enseignants)</h2>
        <select id="select-classe" style="width:auto;">
            <?php foreach ($classes as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $c['id'] == $classeSelectionneeId ? 'selected' : '' ?>>
                    <?= e($c['niveau'] . ' — ' . $c['nom']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <p class="text-muted">Sélectionnez, pour la classe choisie, les matières enseignées, leur coefficient et l'enseignant responsable.</p>
    <table class="mt-16">
        <thead><tr><th>Matière</th><th>Coefficient</th><th>Enseignant</th><th style="text-align:right;">Action</th></tr></thead>
        <tbody id="tbody-affectations"><tr><td colspan="4" class="text-muted">Sélectionnez une classe...</td></tr></tbody>
    </table>
</div>

<script>const CSRF_TOKEN = "<?= csrf_token() ?>"; const USER_ROLE = "<?= e($user['role']) ?>";</script>
<script src="/psi-admin/assets/js/matieres.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
