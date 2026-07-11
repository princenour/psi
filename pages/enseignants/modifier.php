<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
$user = require_auth(['direction']);

$id = (int)($_GET['id'] ?? 0);
$pdo = getDB();
$stmt = $pdo->prepare('SELECT * FROM enseignants WHERE id = :id AND etablissement_id = :e');
$stmt->execute(['id' => $id, 'e' => $user['etablissement_id']]);
$enseignant = $stmt->fetch();
if (!$enseignant) {
    header('Location: /psi-admin/pages/enseignants/liste.php');
    exit;
}

$pageTitle = 'Modifier un enseignant';
$currentPage = 'enseignants';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card" style="max-width:800px;">
    <h2>Modifier — <?= e($enseignant['prenom'] . ' ' . $enseignant['nom']) ?></h2>
    <div id="form-alert"></div>

    <form id="form-enseignant" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="id" value="<?= (int)$enseignant['id'] ?>">

        <div class="form-row">
            <div class="form-group">
                <label for="nom">Nom *</label>
                <input type="text" id="nom" name="nom" required value="<?= e($enseignant['nom']) ?>">
            </div>
            <div class="form-group">
                <label for="prenom">Prénom *</label>
                <input type="text" id="prenom" name="prenom" required value="<?= e($enseignant['prenom']) ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="sexe">Sexe *</label>
                <select id="sexe" name="sexe" required>
                    <option value="M" <?= $enseignant['sexe'] === 'M' ? 'selected' : '' ?>>Masculin</option>
                    <option value="F" <?= $enseignant['sexe'] === 'F' ? 'selected' : '' ?>>Féminin</option>
                </select>
            </div>
            <div class="form-group">
                <label for="date_naissance">Date de naissance</label>
                <input type="date" id="date_naissance" name="date_naissance" value="<?= e($enseignant['date_naissance']) ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="telephone">Téléphone *</label>
                <input type="tel" id="telephone" name="telephone" required value="<?= e($enseignant['telephone']) ?>">
            </div>
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" value="<?= e($enseignant['email']) ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="specialite">Spécialité</label>
                <input type="text" id="specialite" name="specialite" value="<?= e($enseignant['specialite']) ?>">
            </div>
            <div class="form-group">
                <label for="statut">Statut</label>
                <select id="statut" name="statut">
                    <option value="actif" <?= $enseignant['statut'] === 'actif' ? 'selected' : '' ?>>Actif</option>
                    <option value="inactif" <?= $enseignant['statut'] === 'inactif' ? 'selected' : '' ?>>Inactif</option>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label for="photo">Changer la photo (optionnel)</label>
            <input type="file" id="photo" name="photo" accept=".jpg,.jpeg,.png,.webp">
        </div>

        <div class="flex-between mt-16">
            <a href="/psi-admin/pages/enseignants/liste.php" class="btn btn-outline">Annuler</a>
            <button type="submit" class="btn btn-primary">Enregistrer</button>
        </div>
    </form>
</div>

<script src="/psi-admin/assets/js/enseignants-form.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
