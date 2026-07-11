<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
$user = require_auth();

$pdo = getDB();
$enseignantId = (int)($_GET['id'] ?? 0);
$consultationDeSoiMeme = $enseignantId <= 0;

// Un enseignant connecté sans paramètre "id" consulte automatiquement son propre planning.
if ($enseignantId <= 0 && $user['role'] === 'enseignant') {
    $stmt = $pdo->prepare('SELECT enseignant_id FROM utilisateurs WHERE id = :id');
    $stmt->execute(['id' => $user['id']]);
    $enseignantId = (int)($stmt->fetch()['enseignant_id'] ?? 0);
}

if ($enseignantId <= 0) {
    $pageTitle = 'Planning enseignant';
    $currentPage = 'enseignants';
    require_once __DIR__ . '/../../includes/header.php';
    echo '<div class="card"><p class="alert alert-danger">Aucun enseignant sélectionné.</p></div>';
    require_once __DIR__ . '/../../includes/footer.php';
    exit;
}

$stmtEns = $pdo->prepare('SELECT id, nom, prenom, specialite FROM enseignants WHERE id = :id AND etablissement_id = :e');
$stmtEns->execute(['id' => $enseignantId, 'e' => $user['etablissement_id']]);
$enseignant = $stmtEns->fetch();

if (!$enseignant) {
    http_response_code(404);
    die('Enseignant introuvable.');
}

$pageTitle = 'Planning de ' . $enseignant['prenom'] . ' ' . $enseignant['nom'];
$currentPage = $consultationDeSoiMeme ? 'emploi_temps' : 'enseignants';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="flex-between">
        <div>
            <h2 class="mb-0"><?= e($enseignant['prenom'] . ' ' . $enseignant['nom']) ?></h2>
            <p class="text-muted mb-0"><?= e($enseignant['specialite'] ?: 'Spécialité non renseignée') ?></p>
        </div>
        <div class="kpi-card" style="margin:0; padding:12px 20px;">
            <div class="kpi-label">Charge horaire hebdomadaire</div>
            <div class="kpi-value" id="total-heures">—</div>
        </div>
    </div>

    <div id="grille-planning-enseignant" class="mt-16"></div>
</div>

<script>
    const ENSEIGNANT_ID = <?= (int)$enseignant['id'] ?>;
</script>
<script src="/psi-admin/assets/js/emploi-temps.js" data-mode="planning-enseignant"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
