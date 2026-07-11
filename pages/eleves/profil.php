<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
$user = require_auth();

$eleveId = (int)($_GET['id'] ?? 0);
$pdo = getDB();
$stmt = $pdo->prepare('SELECT id, nom, prenom, matricule, photo, statut FROM eleves WHERE id = :id AND etablissement_id = :e');
$stmt->execute(['id' => $eleveId, 'e' => $user['etablissement_id']]);
$eleve = $stmt->fetch();

if (!$eleve) {
    header('Location: /psi-admin/pages/eleves/classes.php');
    exit;
}

$pageTitle = 'Profil élève';
$currentPage = 'eleves';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div style="display:flex;gap:20px;align-items:center;">
        <?php if (!empty($eleve['photo'])): ?>
            <img src="<?= e(UPLOAD_ELEVES_URL . $eleve['photo']) ?>" style="width:80px;height:80px;border-radius:14px;object-fit:cover;">
        <?php else: ?>
            <div style="width:80px;height:80px;border-radius:14px;background:var(--color-slate-light);display:flex;align-items:center;justify-content:center;font-size:26px;font-weight:700;color:var(--color-primary-deep);">
                <?= e(mb_substr($eleve['prenom'], 0, 1) . mb_substr($eleve['nom'], 0, 1)) ?>
            </div>
        <?php endif; ?>
        <div style="flex:1;">
            <h2 class="mb-0" style="font-size:20px;"><?= e($eleve['prenom'] . ' ' . $eleve['nom']) ?></h2>
            <p class="text-muted mb-0"><?= e($eleve['matricule']) ?> — <span id="badge-statut"></span></p>
        </div>
        <div>
            <a href="/psi-admin/pages/eleves/modifier.php?id=<?= (int)$eleve['id'] ?>" class="btn btn-outline">Modifier les infos</a>
        </div>
    </div>
</div>

<div class="card">
    <div id="tabs-profil" style="display:flex;gap:6px;flex-wrap:wrap;border-bottom:1px solid var(--color-border);padding-bottom:14px;margin-bottom:18px;">
        <button class="tab-profil active" data-tab="infos">Informations personnelles</button>
        <button class="tab-profil" data-tab="scolarite">Scolarité</button>
        <button class="tab-profil" data-tab="resultats">Résultats</button>
        <button class="tab-profil" data-tab="bulletins">Bulletins</button>
        <button class="tab-profil" data-tab="absences">Absences</button>
        <button class="tab-profil" data-tab="discipline">Discipline</button>
        <button class="tab-profil" data-tab="parents">Infos parentales</button>
        <button class="tab-profil" data-tab="finances">Situation financière</button>
    </div>

    <div id="contenu-tab" class="text-muted">Chargement...</div>
</div>

<style>
.tab-profil {
    padding: 8px 14px; border-radius: 999px; border: none;
    background: var(--color-slate-light); color: var(--color-primary-deep);
    font-size: 13px; font-weight: 600; cursor: pointer;
}
.tab-profil.active { background: var(--color-primary); color: #fff; }
.mini-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
.mini-table th { text-align:left; font-size:11px; text-transform:uppercase; color:var(--color-slate); padding:6px 8px; border-bottom:2px solid var(--color-border); }
.mini-table td { padding:8px; border-bottom:1px solid var(--color-border); font-size:13px; }
</style>

<script>
const ELEVE_ID = <?= (int)$eleve['id'] ?>;
const CSRF_TOKEN = "<?= csrf_token() ?>";
const ROLE_UTILISATEUR = "<?= e($user['role']) ?>";
</script>
<script src="/psi-admin/assets/js/profil.js"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
