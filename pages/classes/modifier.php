<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
$user = require_auth(['direction', 'secretariat']);

$id = (int)($_GET['id'] ?? 0);
$pdo = getDB();

$stmt = $pdo->prepare('SELECT * FROM classes WHERE id = :id AND etablissement_id = :e');
$stmt->execute(['id' => $id, 'e' => $user['etablissement_id']]);
$classe = $stmt->fetch();
if (!$classe) {
    header('Location: /psi-admin/pages/classes/liste.php');
    exit;
}

$niveaux = $pdo->prepare('SELECT id, nom FROM niveaux WHERE etablissement_id = :e ORDER BY ordre');
$niveaux->execute(['e' => $user['etablissement_id']]);
$niveaux = $niveaux->fetchAll();

$enseignants = $pdo->prepare("SELECT id, nom, prenom FROM enseignants WHERE etablissement_id = :e AND statut = 'actif' ORDER BY nom");
$enseignants->execute(['e' => $user['etablissement_id']]);
$enseignants = $enseignants->fetchAll();

$pageTitle = 'Modifier la classe';
$currentPage = 'classes';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card" style="max-width:700px;">
    <h2>Modifier — <?= e($classe['nom']) ?></h2>
    <div id="form-alert"></div>

    <form id="form-classe">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="id" value="<?= (int)$classe['id'] ?>">

        <div class="form-row">
            <div class="form-group">
                <label for="niveau_id">Niveau *</label>
                <select id="niveau_id" name="niveau_id" required>
                    <?php foreach ($niveaux as $n): ?>
                        <option value="<?= (int)$n['id'] ?>" <?= $n['id'] == $classe['niveau_id'] ? 'selected' : '' ?>><?= e($n['nom']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="nom">Nom de la classe *</label>
                <input type="text" id="nom" name="nom" required value="<?= e($classe['nom']) ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="enseignant_principal_id">Professeur principal</label>
                <select id="enseignant_principal_id" name="enseignant_principal_id">
                    <option value="">— Aucun —</option>
                    <?php foreach ($enseignants as $ens): ?>
                        <option value="<?= (int)$ens['id'] ?>" <?= $ens['id'] == $classe['enseignant_principal_id'] ? 'selected' : '' ?>><?= e($ens['prenom'] . ' ' . $ens['nom']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="effectif_max">Effectif maximum</label>
                <input type="number" id="effectif_max" name="effectif_max" min="1" value="<?= e((string)$classe['effectif_max']) ?>">
            </div>
        </div>

        <div class="flex-between mt-16">
            <a href="/psi-admin/pages/classes/liste.php" class="btn btn-outline">Annuler</a>
            <button type="submit" class="btn btn-primary">Enregistrer</button>
        </div>
    </form>
</div>

<script src="/psi-admin/assets/js/classes-form.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
