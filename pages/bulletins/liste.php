<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/perimetre.php';
$user = require_auth();

$pdo = getDB();

// L'accès aux bulletins est réservé à direction/secrétariat et, pour un
// enseignant, uniquement aux classes dont il est professeur principal
// (cf. bulletins_api.php et pdf.php, qui appliquent la même règle côté API).
if ($user['role'] === 'enseignant') {
    $classesAutorisees = classesDontProfPrincipal($pdo, (int)($user['enseignant_id'] ?? 0), $user['etablissement_id']);
    if (empty($classesAutorisees)) {
        $classes = [];
    } else {
        $placeholders = implode(',', array_fill(0, count($classesAutorisees), '?'));
        $stmt = $pdo->prepare(
            "SELECT cl.id, cl.nom, n.nom AS niveau FROM classes cl
             JOIN annees_scolaires a ON a.id = cl.annee_scolaire_id
             JOIN niveaux n ON n.id = cl.niveau_id
             WHERE cl.etablissement_id = ? AND a.active = 1 AND cl.id IN ($placeholders)
             ORDER BY n.ordre, cl.nom"
        );
        $stmt->execute(array_merge([$user['etablissement_id']], $classesAutorisees));
        $classes = $stmt->fetchAll();
    }
} else {
    $stmt = $pdo->prepare(
        "SELECT cl.id, cl.nom, n.nom AS niveau FROM classes cl
         JOIN annees_scolaires a ON a.id = cl.annee_scolaire_id
         JOIN niveaux n ON n.id = cl.niveau_id
         WHERE cl.etablissement_id = :e AND a.active = 1
         ORDER BY n.ordre, cl.nom"
    );
    $stmt->execute(['e' => $user['etablissement_id']]);
    $classes = $stmt->fetchAll();
}

$stmt = $pdo->prepare(
    "SELECT p.id, p.nom FROM periodes p
     JOIN annees_scolaires a ON a.id = p.annee_scolaire_id
     WHERE a.etablissement_id = :e AND a.active = 1
     ORDER BY p.ordre"
);
$stmt->execute(['e' => $user['etablissement_id']]);
$periodes = $stmt->fetchAll();

$pageTitle = 'Bulletins';
$currentPage = 'bulletins';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <h2>Sélection</h2>
    <div class="form-row" style="grid-template-columns: 1fr 1fr auto;">
        <div class="form-group">
            <label for="select-classe">Classe *</label>
            <select id="select-classe">
                <option value="">— Choisir —</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= (int)$c['id'] ?>"><?= e($c['niveau'] . ' — ' . $c['nom']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="select-periode">Semestre *</label>
            <select id="select-periode">
                <?php foreach ($periodes as $p): ?>
                    <option value="<?= (int)$p['id'] ?>"><?= e($p['nom']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>&nbsp;</label>
            <button id="btn-calculer" class="btn btn-primary">Calculer les bulletins</button>
        </div>
    </div>
    <p class="text-muted mb-0">
        Le calcul utilise les moyennes déjà saisies dans le module Notes pour chaque matière.
        Assurez-vous d'avoir saisi les notes de toutes les matières avant de calculer.
    </p>
</div>

<div id="alert-bulletins"></div>

<div class="card" id="carte-bulletins" style="display:none;">
    <h2>Résultats — <span id="titre-contexte"></span></h2>
    <table class="mt-16">
        <thead>
            <tr>
                <th>Rang</th>
                <th>Élève</th>
                <th>Moy. générale</th>
                <th>Moy. Litt.</th>
                <th>Moy. Sci.</th>
                <th>Moy. Sport.</th>
                <th>Mention</th>
                <th style="text-align:right;">Actions</th>
            </tr>
        </thead>
        <tbody id="tbody-bulletins">
            <tr><td colspan="8" class="text-muted">Sélectionnez une classe et un semestre.</td></tr>
        </tbody>
    </table>
</div>

<!-- Modale d'édition du conseil de classe -->
<div id="modale-conseil" style="display:none;position:fixed;inset:0;background:rgba(20,16,31,0.55);align-items:center;justify-content:center;z-index:100;">
    <div class="card" style="width:520px;max-height:85vh;overflow-y:auto;">
        <h2 id="modale-titre">Conseil de classe</h2>
        <form id="form-conseil">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" id="modale-eleve-id" name="eleve_id">
            <input type="hidden" id="modale-periode-id" name="periode_id" value="">

            <div class="form-group">
                <label for="mention">Mention du conseil</label>
                <select id="mention" name="mention">
                    <option value="">— Aucune —</option>
                    <option value="felicitations">Félicitations</option>
                    <option value="encouragements">Encouragements</option>
                    <option value="tableau_honneur">Tableau d'honneur</option>
                    <option value="avertissement">Avertissement</option>
                    <option value="blame">Blâme</option>
                </select>
            </div>
            <div class="form-group">
                <label for="appreciation_conseil">Appréciation du conseil</label>
                <textarea id="appreciation_conseil" name="appreciation_conseil" rows="3"></textarea>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="absences_justifiees">Absences justifiées</label>
                    <input type="number" id="absences_justifiees" name="absences_justifiees" min="0" value="0">
                </div>
                <div class="form-group">
                    <label for="absences_non_justifiees">Absences non justifiées</label>
                    <input type="number" id="absences_non_justifiees" name="absences_non_justifiees" min="0" value="0">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="retards">Retards</label>
                    <input type="number" id="retards" name="retards" min="0" value="0">
                </div>
                <div class="form-group">
                    <label for="expulsions">Renvois de cours</label>
                    <input type="number" id="expulsions" name="expulsions" min="0" value="0">
                </div>
            </div>
            <div class="flex-between mt-16">
                <button type="button" class="btn btn-outline" onclick="fermerModaleConseil()">Fermer</button>
                <button type="submit" class="btn btn-primary">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<script>const CSRF_TOKEN = "<?= csrf_token() ?>";</script>
<script src="/psi-admin/assets/js/bulletins.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
