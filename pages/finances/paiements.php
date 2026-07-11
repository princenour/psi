<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
$user = require_auth(['direction', 'secretariat']);

$pdo = getDB();

// Élèves actifs (pour le formulaire de paiement manuel)
$eleves = $pdo->prepare("SELECT id, nom, prenom, matricule FROM eleves WHERE etablissement_id = :e AND statut = 'actif' ORDER BY nom");
$eleves->execute(['e' => $user['etablissement_id']]);
$eleves = $eleves->fetchAll();

$pageTitle = 'Finances & Paiements';
$currentPage = 'finances';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="kpi-grid" id="kpi-tresorerie">
    <div class="kpi-card"><div class="kpi-label">Recettes du mois</div><div class="kpi-value" id="kpi-recettes-mois">—</div></div>
    <div class="kpi-card"><div class="kpi-label">Total encaissé (année)</div><div class="kpi-value" id="kpi-total-encaisse">—</div></div>
    <div class="kpi-card"><div class="kpi-label">Taux de recouvrement</div><div class="kpi-value" id="kpi-taux">—</div></div>
    <div class="kpi-card"><div class="kpi-label">Élèves actifs</div><div class="kpi-value" id="kpi-eleves">—</div></div>
</div>

<div class="card">
    <div class="flex-between">
        <h2 class="mb-0">Enregistrer un paiement</h2>
        <a href="/psi-admin/pages/finances/tranches.php" class="btn btn-outline btn-sm">Gérer les tranches</a>
    </div>
    <div id="alert-paiement"></div>

    <div class="form-row mt-16" style="grid-template-columns: 1.4fr 1fr;">
        <div class="form-group">
            <label for="paiement-eleve">Élève *</label>
            <select id="paiement-eleve" required>
                <option value="">— Choisir —</option>
                <?php foreach ($eleves as $el): ?>
                    <option value="<?= (int)$el['id'] ?>"><?= e($el['prenom'] . ' ' . $el['nom'] . ' (' . $el['matricule'] . ')') ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="paiement-tranche">Tranche *</label>
            <select id="paiement-tranche" required>
                <option value="">Chargement...</option>
            </select>
        </div>
    </div>

    <div class="form-row" style="grid-template-columns: 1fr 1fr auto;align-items:end;">
        <div class="form-group mb-0">
            <label for="paiement-montant">Montant (FCFA) *</label>
            <input type="number" id="paiement-montant" min="0" step="100" required>
        </div>
        <div class="form-group mb-0">
            <label for="paiement-mode">Mode de paiement</label>
            <select id="paiement-mode">
                <option value="especes">Espèces</option>
                <option value="cheque">Chèque</option>
                <option value="virement">Virement</option>
                <option value="mobile_money">Mobile Money (Kkiapay)</option>
            </select>
        </div>
        <button id="btn-enregistrer-paiement" class="btn btn-primary" style="height:42px;">Enregistrer</button>
    </div>
    <p class="text-muted mb-0">
        En choisissant « Mobile Money », le bouton ouvre directement le widget Kkiapay (MTN, Moov, Wave) ;
        le paiement n'est enregistré qu'après vérification serveur de la transaction.
    </p>
</div>

<div class="card">
    <div class="flex-between">
        <h2 class="mb-0">Relance des impayés par SMS</h2>
        <select id="select-tranche-impayes" style="width:auto;">
            <option value="">— Choisir une tranche —</option>
        </select>
    </div>
    <table class="mt-16">
        <thead><tr><th>Élève</th><th>Contact parent</th><th style="text-align:right;">Action</th></tr></thead>
        <tbody id="tbody-impayes"><tr><td colspan="3" class="text-muted">Sélectionnez une tranche.</td></tr></tbody>
    </table>
</div>

<div class="card">
    <h2>Historique des paiements</h2>
    <table class="mt-16">
        <thead><tr><th>Reçu</th><th>Élève</th><th>Tranche</th><th>Montant</th><th>Mode</th><th>Date</th><th style="text-align:right;">Reçu PDF</th></tr></thead>
        <tbody id="tbody-paiements"><tr><td colspan="7" class="text-muted">Chargement...</td></tr></tbody>
    </table>
</div>

<script src="https://cdn.kkiapay.me/k.js"></script>
<script>
    const CSRF_TOKEN = "<?= csrf_token() ?>";
    const KKIAPAY_PUBLIC_KEY = "<?= e(KKIAPAY_PUBLIC_KEY) ?>";
    const KKIAPAY_SANDBOX = <?= KKIAPAY_SANDBOX ? 'true' : 'false' ?>;
</script>
<script src="/psi-admin/assets/js/finances.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
