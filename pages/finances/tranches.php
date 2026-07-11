<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
$user = require_auth(['direction', 'secretariat']);

$pdo = getDB();
$niveaux = $pdo->prepare('SELECT id, nom FROM niveaux WHERE etablissement_id = :e ORDER BY ordre');
$niveaux->execute(['e' => $user['etablissement_id']]);
$niveaux = $niveaux->fetchAll();

$pageTitle = 'Tranches de scolarité';
$currentPage = 'finances';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="flex-between">
        <h2 class="mb-0">Tranches de scolarité — Année active</h2>
        <a href="/psi-admin/pages/finances/paiements.php" class="btn btn-outline">Voir les paiements</a>
    </div>

    <form id="form-tranche" class="form-row mt-16" style="grid-template-columns: 2fr 1fr 1fr 1fr auto;align-items:end;">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <div class="form-group mb-0">
            <label for="nom">Nom de la tranche</label>
            <input type="text" id="nom" name="nom" required placeholder="Ex: Inscription, Tranche 1...">
        </div>
        <div class="form-group mb-0">
            <label for="montant">Montant (FCFA)</label>
            <input type="number" id="montant" name="montant" required min="0" step="500">
        </div>
        <div class="form-group mb-0">
            <label for="niveau_id">Niveau (optionnel)</label>
            <select id="niveau_id" name="niveau_id">
                <option value="">Tous niveaux</option>
                <?php foreach ($niveaux as $n): ?>
                    <option value="<?= (int)$n['id'] ?>"><?= e($n['nom']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-0">
            <label for="date_echeance">Échéance</label>
            <input type="date" id="date_echeance" name="date_echeance">
        </div>
        <button type="submit" class="btn btn-primary" style="height:42px;">Créer</button>
    </form>

    <div id="alert-tranche"></div>

    <table class="mt-16">
        <thead><tr><th>Nom</th><th>Niveau</th><th>Montant</th><th>Échéance</th></tr></thead>
        <tbody id="tbody-tranches"><tr><td colspan="4" class="text-muted">Chargement...</td></tr></tbody>
    </table>
</div>

<script>const CSRF_TOKEN = "<?= csrf_token() ?>";</script>
<script src="/psi-admin/assets/js/tranches.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
