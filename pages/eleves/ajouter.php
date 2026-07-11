<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
$user = require_auth(['direction', 'secretariat']);

$pdo = getDB();

// Classes de l'année scolaire active, pour affectation directe à l'inscription
$stmt = $pdo->prepare(
    "SELECT cl.id, cl.nom, n.nom AS niveau
     FROM classes cl
     JOIN annees_scolaires a ON a.id = cl.annee_scolaire_id
     JOIN niveaux n ON n.id = cl.niveau_id
     WHERE cl.etablissement_id = :e AND a.active = 1
     ORDER BY n.ordre, cl.nom"
);
$stmt->execute(['e' => $user['etablissement_id']]);
$classes = $stmt->fetchAll();

$pageTitle = 'Inscrire un élève';
$currentPage = 'eleves';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card" style="max-width:900px;">
    <h2>Nouvelle inscription</h2>
    <div id="form-alert"></div>

    <form id="form-eleve" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

        <div class="form-row">
            <div class="form-group">
                <label for="nom">Nom *</label>
                <input type="text" id="nom" name="nom" required>
            </div>
            <div class="form-group">
                <label for="prenom">Prénom *</label>
                <input type="text" id="prenom" name="prenom" required>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="sexe">Sexe *</label>
                <select id="sexe" name="sexe" required>
                    <option value="M">Masculin</option>
                    <option value="F">Féminin</option>
                </select>
            </div>
            <div class="form-group">
                <label for="date_naissance">Date de naissance</label>
                <input type="date" id="date_naissance" name="date_naissance">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="lieu_naissance">Lieu de naissance</label>
                <input type="text" id="lieu_naissance" name="lieu_naissance">
            </div>
            <div class="form-group">
                <label for="classe_id">Classe (année en cours) *</label>
                <select id="classe_id" name="classe_id" required>
                    <option value="">— Sélectionner —</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= (int)$c['id'] ?>"><?= e($c['niveau'] . ' — ' . $c['nom']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label for="adresse">Adresse</label>
            <input type="text" id="adresse" name="adresse">
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="telephone">Téléphone de l'élève (optionnel)</label>
                <input type="tel" id="telephone" name="telephone" placeholder="+228 90 00 00 00">
            </div>
            <div class="form-group">
                <label for="photo">Photo (jpg, png, webp — 2 Mo max)</label>
                <input type="file" id="photo" name="photo" accept=".jpg,.jpeg,.png,.webp">
            </div>
        </div>

        <h2 style="margin-top:28px;">Parent / Tuteur</h2>
        <div class="form-row">
            <div class="form-group">
                <label for="nom_parent">Nom du parent ou tuteur *</label>
                <input type="text" id="nom_parent" name="nom_parent" required>
            </div>
            <div class="form-group">
                <label for="contact_parent">Contact du parent ou tuteur *</label>
                <input type="tel" id="contact_parent" name="contact_parent" required placeholder="+228 90 00 00 00">
            </div>
        </div>

        <div class="flex-between mt-16">
            <a href="/psi-admin/pages/eleves/liste.php" class="btn btn-outline">Annuler</a>
            <button type="submit" class="btn btn-primary">Enregistrer l'élève</button>
        </div>
    </form>
</div>

<script src="/psi-admin/assets/js/eleves-form.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
