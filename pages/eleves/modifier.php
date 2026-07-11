<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
$user = require_auth(['direction', 'secretariat']);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: /psi-admin/pages/eleves/liste.php');
    exit;
}

$pdo = getDB();
$stmt = $pdo->prepare('SELECT * FROM eleves WHERE id = :id AND etablissement_id = :e');
$stmt->execute(['id' => $id, 'e' => $user['etablissement_id']]);
$eleve = $stmt->fetch();

if (!$eleve) {
    header('Location: /psi-admin/pages/eleves/liste.php');
    exit;
}

$pageTitle = 'Modifier un élève';
$currentPage = 'eleves';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card" style="max-width:900px;">
    <h2>Modifier — <?= e($eleve['prenom'] . ' ' . $eleve['nom']) ?> (<?= e($eleve['matricule']) ?>)</h2>
    <div id="form-alert"></div>

    <?php if (!empty($eleve['photo'])): ?>
        <img src="<?= e(UPLOAD_ELEVES_URL . $eleve['photo']) ?>" alt="Photo" style="width:90px;height:90px;object-fit:cover;border-radius:12px;margin-bottom:16px;">
    <?php endif; ?>

    <form id="form-eleve" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="id" value="<?= (int)$eleve['id'] ?>">

        <div class="form-row">
            <div class="form-group">
                <label for="nom">Nom *</label>
                <input type="text" id="nom" name="nom" required value="<?= e($eleve['nom']) ?>">
            </div>
            <div class="form-group">
                <label for="prenom">Prénom *</label>
                <input type="text" id="prenom" name="prenom" required value="<?= e($eleve['prenom']) ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="sexe">Sexe *</label>
                <select id="sexe" name="sexe" required>
                    <option value="M" <?= $eleve['sexe'] === 'M' ? 'selected' : '' ?>>Masculin</option>
                    <option value="F" <?= $eleve['sexe'] === 'F' ? 'selected' : '' ?>>Féminin</option>
                </select>
            </div>
            <div class="form-group">
                <label for="date_naissance">Date de naissance</label>
                <input type="date" id="date_naissance" name="date_naissance" value="<?= e($eleve['date_naissance']) ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="lieu_naissance">Lieu de naissance</label>
                <input type="text" id="lieu_naissance" name="lieu_naissance" value="<?= e($eleve['lieu_naissance']) ?>">
            </div>
            <div class="form-group">
                <label for="statut">Statut</label>
                <select id="statut" name="statut">
                    <?php foreach (['actif','transfere','exclu','diplome','abandon'] as $s): ?>
                        <option value="<?= $s ?>" <?= $eleve['statut'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label for="adresse">Adresse</label>
            <input type="text" id="adresse" name="adresse" value="<?= e($eleve['adresse']) ?>">
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="telephone">Téléphone de l'élève</label>
                <input type="tel" id="telephone" name="telephone" value="<?= e($eleve['telephone']) ?>">
            </div>
            <div class="form-group">
                <label for="photo">Changer la photo (optionnel)</label>
                <input type="file" id="photo" name="photo" accept=".jpg,.jpeg,.png,.webp">
            </div>
        </div>

        <h2 style="margin-top:28px;">Parent / Tuteur</h2>
        <div class="form-row">
            <div class="form-group">
                <label for="nom_parent">Nom du parent ou tuteur *</label>
                <input type="text" id="nom_parent" name="nom_parent" required value="<?= e($eleve['nom_parent']) ?>">
            </div>
            <div class="form-group">
                <label for="contact_parent">Contact du parent ou tuteur *</label>
                <input type="tel" id="contact_parent" name="contact_parent" required value="<?= e($eleve['contact_parent']) ?>">
            </div>
        </div>

        <div class="flex-between mt-16">
            <a href="/psi-admin/pages/eleves/liste.php" class="btn btn-outline">Annuler</a>
            <button type="submit" class="btn btn-primary">Enregistrer les modifications</button>
        </div>
    </form>
</div>

<script src="/psi-admin/assets/js/eleves-form.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
