<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
$user = require_auth();

$pageTitle = 'Élèves — Par classe';
$currentPage = 'eleves';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="flex-between">
        <h2 class="mb-0">Choisissez un niveau</h2>
        <a href="/psi-admin/pages/eleves/ajouter.php" class="btn btn-primary">+ Inscrire un élève</a>
    </div>
    <p class="text-muted">Cliquez sur un niveau pour afficher ses classes (groupes), puis sur une classe pour voir la liste des élèves.</p>

    <div class="niveaux-grid mt-16" id="grille-niveaux">
        <div class="text-muted">Chargement...</div>
    </div>
</div>

<div class="card" id="carte-groupes" style="display:none;">
    <h2 id="titre-niveau">Classes</h2>
    <div id="tabs-groupes" style="display:flex;gap:8px;flex-wrap:wrap;"></div>
</div>

<style>
.niveaux-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
    gap: 16px;
}
.niveau-card {
    background: var(--color-surface);
    border: 1px solid var(--color-border);
    border-radius: var(--radius-md);
    padding: 18px;
    cursor: pointer;
    transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
}
.niveau-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-strong); border-color: var(--color-primary); }
.niveau-card.selected { border-color: var(--color-primary); background: #FAF9FE; }
.niveau-card .niveau-nom { font-size: 17px; font-weight: 700; color: var(--color-primary-deep); margin-bottom: 8px; }
.niveau-card .niveau-stat { font-size: 13px; color: var(--color-slate); margin-bottom: 2px; }
.tab-groupe {
    padding: 9px 16px;
    border-radius: 999px;
    background: var(--color-slate-light);
    color: var(--color-primary-deep);
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    border: none;
}
.tab-groupe.active { background: var(--color-primary); color: #fff; }
</style>

<script src="/psi-admin/assets/js/eleves-classes.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
