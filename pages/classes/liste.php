<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
$user = require_auth();

$pageTitle = 'Gestion des classes';
$currentPage = 'classes';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="flex-between">
        <h2 class="mb-0">Classes — Année scolaire active</h2>
        <?php if (in_array($user['role'], ['direction', 'secretariat'], true)): ?>
            <a href="/psi-admin/pages/classes/ajouter.php" class="btn btn-primary">+ Créer une classe</a>
        <?php endif; ?>
    </div>

    <table class="mt-16">
        <thead>
            <tr>
                <th>Niveau</th>
                <th>Classe</th>
                <th>Professeur principal</th>
                <th>Effectif</th>
                <th style="text-align:right;">Actions</th>
            </tr>
        </thead>
        <tbody id="tbody-classes">
            <tr><td colspan="5" class="text-muted">Chargement...</td></tr>
        </tbody>
    </table>
</div>

<script>const CSRF_TOKEN = "<?= csrf_token() ?>"; const USER_ROLE = "<?= e($user['role']) ?>";</script>
<script src="/psi-admin/assets/js/classes.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
