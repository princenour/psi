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

$pageTitle = 'Absences & retards';
$currentPage = 'absences';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <h2>Enregistrer une absence ou un retard</h2>
    <div id="alert-absence"></div>
    <form id="form-absence" class="form-row" style="grid-template-columns: 1.4fr 1fr 1fr 1fr auto;align-items:end;">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <div class="form-group mb-0">
            <label for="classe_id">Classe *</label>
            <select id="classe_id" name="classe_id" required>
                <option value="">— Choisir —</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= (int)$c['id'] ?>"><?= e($c['niveau'] . ' — ' . $c['nom']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-0">
            <label for="eleve_id">Élève *</label>
            <select id="eleve_id" name="eleve_id" required disabled>
                <option value="">— Choisir une classe —</option>
            </select>
        </div>
        <div class="form-group mb-0">
            <label for="date_absence">Date *</label>
            <input type="date" id="date_absence" name="date_absence" required value="<?= date('Y-m-d') ?>">
        </div>
        <div class="form-group mb-0">
            <label for="justifiee">Statut</label>
            <select id="justifiee" name="justifiee">
                <option value="0">Absence non justifiée</option>
                <option value="1">Absence justifiée</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary" style="height:42px;">Enregistrer</button>
    </form>
    <div class="form-group mt-16">
        <label for="motif">Motif (optionnel)</label>
        <input type="text" id="motif" form="form-absence" name="motif" placeholder="Ex: Maladie, transport...">
    </div>
    <p class="text-muted mb-0">Les retards restent saisis directement dans la fiche « Conseil de classe » du module Bulletins.</p>
</div>

<div class="card">
    <div class="flex-between">
        <h2 class="mb-0">Historique récent</h2>
        <select id="filtre-classe" style="width:auto;">
            <option value="">Toutes les classes</option>
            <?php foreach ($classes as $c): ?>
                <option value="<?= (int)$c['id'] ?>"><?= e($c['niveau'] . ' — ' . $c['nom']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <table class="mt-16">
        <thead><tr><th>Date</th><th>Élève</th><th>Classe</th><th>Type</th><th>Motif</th><th style="text-align:right;">Actions</th></tr></thead>
        <tbody id="tbody-absences"><tr><td colspan="6" class="text-muted">Chargement...</td></tr></tbody>
    </table>
</div>

<script>const CSRF_TOKEN = "<?= csrf_token() ?>";</script>
<script src="/psi-admin/assets/js/absences.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
