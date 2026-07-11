<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
$user = require_auth();

$pageTitle = 'Gestion des enseignants';
$currentPage = 'enseignants';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="flex-between">
        <h2 class="mb-0">Liste des enseignants</h2>
        <?php if ($user['role'] === 'direction'): ?>
            <a href="/psi-admin/pages/enseignants/ajouter.php" class="btn btn-primary">+ Ajouter un enseignant</a>
        <?php endif; ?>
    </div>

    <div class="form-group mt-16" style="max-width:400px;">
        <label for="recherche">Rechercher (nom, prénom, spécialité)</label>
        <input type="text" id="recherche" placeholder="Ex: Amegan, Mathématiques...">
    </div>

    <table class="mt-16">
        <thead>
            <tr>
                <th>Matricule</th>
                <th>Nom &amp; Prénom</th>
                <th>Spécialité</th>
                <th>Téléphone</th>
                <th>Charge horaire</th>
                <th>Statut</th>
                <th style="text-align:right;">Actions</th>
            </tr>
        </thead>
        <tbody id="tbody-enseignants">
            <tr><td colspan="7" class="text-muted">Chargement...</td></tr>
        </tbody>
    </table>
</div>

<script>const CSRF_TOKEN = "<?= csrf_token() ?>"; const USER_ROLE = "<?= e($user['role']) ?>";</script>
<script src="/psi-admin/assets/js/enseignants.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
