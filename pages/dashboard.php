<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
$user = require_auth();

$pageTitle = 'Tableau de bord';
$currentPage = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if ($user['role'] === 'enseignant'): ?>

    <!-- Dashboard enseignant : pas de statistiques globales de l'établissement,
         uniquement le périmètre pédagogique de l'enseignant connecté. -->
    <div class="card">
        <h2 class="mb-0">Mes classes</h2>
        <p class="text-muted">Vos classes et matières pour l'année scolaire en cours.</p>
        <div id="mes-classes-grille" class="mt-16">
            <p class="text-muted">Chargement...</p>
        </div>
    </div>

    <style>
    .carte-classe-ens {
        display: flex; align-items: center; justify-content: space-between;
        background: var(--color-surface); border: 1px solid var(--color-border);
        border-radius: var(--radius-md); padding: 16px 20px; margin-bottom: 12px;
    }
    .carte-classe-ens .infos-classe { display: flex; flex-direction: column; gap: 4px; }
    .carte-classe-ens .nom-classe { font-size: 16px; font-weight: 700; color: var(--color-primary-deep); }
    .carte-classe-ens .nom-matiere { font-size: 13px; color: var(--color-slate); }
    .carte-classe-ens .effectif-badge {
        background: var(--color-slate-light); color: var(--color-primary-deep);
        border-radius: 999px; padding: 4px 12px; font-size: 12px; font-weight: 600; margin-right: 16px;
    }
    </style>

    <script src="/psi-admin/assets/js/dashboard.js"></script>

<?php else: ?>

    <div class="kpi-grid" id="kpi-grid">
        <div class="kpi-card"><div class="kpi-label">Élèves (G / F)</div><div class="kpi-value" id="kpi-eleves">—</div></div>
        <div class="kpi-card"><div class="kpi-label">Enseignants</div><div class="kpi-value" id="kpi-enseignants">—</div></div>
        <div class="kpi-card"><div class="kpi-label">Classes actives</div><div class="kpi-value" id="kpi-classes">—</div></div>
        <div class="kpi-card"><div class="kpi-label">Comptes parents</div><div class="kpi-value" id="kpi-parents">—</div></div>
        <div class="kpi-card"><div class="kpi-label">Connectés (15 min)</div><div class="kpi-value" id="kpi-connectes">—</div></div>
        <div class="kpi-card"><div class="kpi-label">Absents aujourd'hui</div><div class="kpi-value" id="kpi-absents">—</div></div>
        <div class="kpi-card"><div class="kpi-label">Paiements en attente</div><div class="kpi-value" id="kpi-paiements-attente">—</div></div>
        <div class="kpi-card"><div class="kpi-label">Bulletins générés</div><div class="kpi-value" id="kpi-bulletins">—</div></div>
    </div>

    <div class="form-row" style="grid-template-columns: 1.4fr 1fr;align-items:stretch;">
        <div class="card">
            <h2>Évolution des paiements (12 derniers mois)</h2>
            <canvas id="chart-paiements" height="110"></canvas>
        </div>
        <div class="card">
            <h2>Répartition garçons / filles</h2>
            <canvas id="chart-sexe" height="110"></canvas>
        </div>
    </div>

    <div class="form-row" style="grid-template-columns: 1fr 1fr;align-items:stretch;">
        <div class="card">
            <h2>Nouvelles inscriptions (12 derniers mois)</h2>
            <canvas id="chart-effectifs" height="130"></canvas>
        </div>
        <div class="card">
            <h2>Évolution de la moyenne générale de l'établissement</h2>
            <canvas id="chart-resultats" height="130"></canvas>
            <p class="text-muted mb-0" id="note-resultats"></p>
        </div>
    </div>

    <div class="form-row" style="grid-template-columns: 1.2fr 1fr;align-items:start;">
        <div class="card">
            <h2>Taux de réussite par classe <span class="text-muted" id="periode-reussite"></span></h2>
            <table class="mt-16">
                <thead><tr><th>Classe</th><th>Effectif noté</th><th>Réussite (≥10)</th><th>Taux</th></tr></thead>
                <tbody id="tbody-reussite"><tr><td colspan="4" class="text-muted">Chargement...</td></tr></tbody>
            </table>
        </div>

        <div class="card">
            <h2>Activité récente</h2>
            <div id="liste-activite" class="text-muted">Chargement...</div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script src="/psi-admin/assets/js/dashboard.js"></script>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
