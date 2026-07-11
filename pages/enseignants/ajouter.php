<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
$user = require_auth(['direction']);

$pageTitle = 'Ajouter un enseignant';
$currentPage = 'enseignants';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card" style="max-width:800px;">
    <h2>Nouvel enseignant</h2>
    <div id="form-alert"></div>

    <form id="form-enseignant" enctype="multipart/form-data">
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
                <label for="telephone">Téléphone *</label>
                <input type="tel" id="telephone" name="telephone" required placeholder="+228 90 00 00 00">
            </div>
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="specialite">Spécialité / matière principale</label>
                <input type="text" id="specialite" name="specialite" placeholder="Ex: Mathématiques">
            </div>
            <div class="form-group">
                <label for="photo">Photo (optionnel)</label>
                <input type="file" id="photo" name="photo" accept=".jpg,.jpeg,.png,.webp">
            </div>
        </div>

        <h2 style="margin-top:24px;">Compte de connexion (optionnel)</h2>
        <p class="text-muted">Si activé, cet enseignant pourra se connecter à psi-admin pour saisir ses notes.</p>
        <div class="form-row">
            <div class="form-group">
                <label><input type="checkbox" id="creer_compte" name="creer_compte" value="1" style="width:auto;display:inline-block;margin-right:8px;">Créer un compte de connexion</label>
            </div>
            <div class="form-group">
                <label for="mot_de_passe">Mot de passe initial</label>
                <input type="password" id="mot_de_passe" name="mot_de_passe" placeholder="Requis si compte activé">
            </div>
        </div>

        <div class="flex-between mt-16">
            <a href="/psi-admin/pages/enseignants/liste.php" class="btn btn-outline">Annuler</a>
            <button type="submit" class="btn btn-primary">Enregistrer</button>
        </div>
    </form>
</div>

<script src="/psi-admin/assets/js/enseignants-form.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
