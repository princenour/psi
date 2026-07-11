<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
$user = require_auth(['direction', 'secretariat']);

$pageTitle = "Emploi du temps";
$currentPage = 'emploi_temps';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="flex-between">
        <h2 class="mb-0">Emploi du temps par classe</h2>
    </div>

    <div class="form-group mt-16" style="max-width:320px;">
        <label for="select-classe">Choisir une classe</label>
        <select id="select-classe"><option value="">Chargement des classes...</option></select>
    </div>
</div>

<div class="card" id="carte-grille" style="display:none;">
    <div class="flex-between">
        <h2 class="mb-0" id="titre-grille">Grille hebdomadaire</h2>
        <button class="btn btn-primary" id="btn-ajouter-creneau">+ Ajouter un créneau</button>
    </div>
    <div id="grille-emploi-temps" class="mt-16"></div>
</div>

<!-- Modale d'ajout/modification de créneau -->
<div id="modale-creneau" class="modale-overlay" style="display:none;">
    <div class="modale-boite">
        <h3 id="modale-titre" class="mb-0">Ajouter un créneau</h3>
        <form id="form-creneau" class="mt-16">
            <input type="hidden" id="creneau-id" value="">
            <div class="form-row">
                <div class="form-group">
                    <label for="creneau-jour">Jour</label>
                    <select id="creneau-jour" required>
                        <option value="1">Lundi</option>
                        <option value="2">Mardi</option>
                        <option value="3">Mercredi</option>
                        <option value="4">Jeudi</option>
                        <option value="5">Vendredi</option>
                        <option value="6">Samedi</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="creneau-matiere">Matière (enseignant assigné)</label>
                    <select id="creneau-matiere" required></select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="creneau-debut">Heure de début</label>
                    <input type="time" id="creneau-debut" required>
                </div>
                <div class="form-group">
                    <label for="creneau-fin">Heure de fin</label>
                    <input type="time" id="creneau-fin" required>
                </div>
            </div>
            <div class="form-group">
                <label for="creneau-salle">Salle (optionnel)</label>
                <input type="text" id="creneau-salle" placeholder="Ex : Salle 4, Labo...">
            </div>
            <div id="creneau-erreur" class="alert alert-danger" style="display:none;"></div>
            <div class="flex-between mt-16">
                <button type="button" class="btn btn-outline" id="btn-supprimer-creneau" style="display:none;">Supprimer</button>
                <div style="display:flex; gap:10px; margin-left:auto;">
                    <button type="button" class="btn btn-outline" id="btn-annuler-creneau">Annuler</button>
                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>const CSRF_TOKEN = "<?= csrf_token() ?>";</script>
<script src="/psi-admin/assets/js/emploi-temps.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
