<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
$user = require_auth();

$classeIdInitial = (int)($_GET['classe_id'] ?? 0);
$nomClasseInitiale = '';
if ($classeIdInitial > 0) {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        "SELECT cl.nom, n.nom AS niveau FROM classes cl JOIN niveaux n ON n.id = cl.niveau_id
         WHERE cl.id = :id AND cl.etablissement_id = :e"
    );
    $stmt->execute(['id' => $classeIdInitial, 'e' => $user['etablissement_id']]);
    $classeInfo = $stmt->fetch();
    if ($classeInfo) $nomClasseInitiale = $classeInfo['niveau'] . ' — ' . $classeInfo['nom'];
}

$pageTitle = 'Gestion des élèves';
$currentPage = 'eleves';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="flex-between">
        <h2 class="mb-0">
            Liste des élèves
            <?php if ($nomClasseInitiale): ?>
                <span class="badge badge-neutral" style="font-size:13px;"><?= e($nomClasseInitiale) ?></span>
                <a href="/psi-admin/pages/eleves/liste.php" class="text-muted" style="font-size:13px;margin-left:6px;">(voir tous les élèves)</a>
            <?php endif; ?>
        </h2>
        <a href="/psi-admin/pages/eleves/ajouter.php" class="btn btn-primary">+ Inscrire un élève</a>
    </div>

    <div class="form-row mt-16" style="grid-template-columns: 2fr 1fr 1fr;">
        <div class="form-group">
            <label for="recherche">Rechercher (nom, prénom, matricule)</label>
            <input type="text" id="recherche" placeholder="Ex: Koffi, ELV20260012...">
        </div>
        <div class="form-group">
            <label for="filtre-statut">Statut</label>
            <select id="filtre-statut">
                <option value="">Tous</option>
                <option value="actif">Actif</option>
                <option value="transfere">Transféré</option>
                <option value="exclu">Exclu</option>
                <option value="diplome">Diplômé</option>
                <option value="abandon">Abandon</option>
            </select>
        </div>
        <div class="form-group">
            <label>&nbsp;</label>
            <a href="/psi-admin/pages/eleves/classes.php" class="btn btn-outline" style="width:100%;display:block;text-align:center;">Voir par classes</a>
        </div>
    </div>

    <table class="mt-16">
        <thead>
            <tr>
                <th>Photo</th>
                <th>Matricule</th>
                <th>Nom &amp; Prénom</th>
                <th>Sexe</th>
                <th>Contact parent</th>
                <th>Statut</th>
                <th style="text-align:right;">Actions</th>
            </tr>
        </thead>
        <tbody id="tbody-eleves">
            <tr><td colspan="7" class="text-muted">Chargement...</td></tr>
        </tbody>
    </table>
    <div id="pagination-eleves" class="mt-16 text-muted"></div>
</div>

<script>
const CSRF_TOKEN = "<?= csrf_token() ?>";
const CLASSE_ID_INITIAL = <?= $classeIdInitial ?: 'null' ?>;
</script>
<script src="/psi-admin/assets/js/eleves.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
