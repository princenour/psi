<?php
/**
 * header.php — Ouvre le layout HTML + sidebar. À inclure après require_auth().
 * Attend éventuellement une variable $pageTitle définie avant l'inclusion.
 */
$user = utilisateur_connecte();
$pageTitle = $pageTitle ?? 'Tableau de bord';
$currentPage = $currentPage ?? '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?> — PSI Administration</title>
<link rel="stylesheet" href="/psi-admin/assets/css/style.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <div class="brand">PSI<span>Admin</span></div>
        <nav>
            <a href="/psi-admin/pages/dashboard.php" class="<?= $currentPage === 'dashboard' ? 'active' : '' ?>">🏠 Tableau de bord</a>
            <?php if ($user['role'] !== 'enseignant'): ?>
                <a href="/psi-admin/pages/eleves/classes.php" class="<?= $currentPage === 'eleves' ? 'active' : '' ?>">🎓 Élèves</a>
            <?php endif; ?>
            <a href="/psi-admin/pages/classes/liste.php" class="<?= $currentPage === 'classes' ? 'active' : '' ?>">🏫 <?= $user['role'] === 'enseignant' ? 'Mes classes' : 'Classes' ?></a>
            <?php if ($user['role'] !== 'enseignant'): ?>
                <a href="/psi-admin/pages/enseignants/liste.php" class="<?= $currentPage === 'enseignants' ? 'active' : '' ?>">👩‍🏫 Enseignants</a>
            <?php endif; ?>
            <?php $lienEmploiTemps = $user['role'] === 'enseignant' ? '/psi-admin/pages/emploi_temps/planning_enseignant.php' : '/psi-admin/pages/emploi_temps/edition.php'; ?>
            <a href="<?= $lienEmploiTemps ?>" class="<?= $currentPage === 'emploi_temps' ? 'active' : '' ?>">🗓️ Emploi du temps</a>
            <a href="/psi-admin/pages/notes/saisie.php" class="<?= $currentPage === 'notes' ? 'active' : '' ?>">📝 Notes</a>
            <a href="/psi-admin/pages/bulletins/liste.php" class="<?= $currentPage === 'bulletins' ? 'active' : '' ?>">📄 Bulletins</a>
            <?php if ($user['role'] !== 'enseignant'): ?>
                <a href="/psi-admin/pages/absences/liste.php" class="<?= $currentPage === 'absences' ? 'active' : '' ?>">📅 Absences</a>
            <?php if ($user['role'] !== 'enseignant'): ?>
                <a href="/psi-admin/pages/finances/paiements.php" class="<?= $currentPage === 'finances' ? 'active' : '' ?>">💰 Finances</a>
            <?php endif; ?>
            <?php endif; ?>
            <a href="/psi-admin/pages/logout.php" style="margin-top:20px;">🚪 Déconnexion</a>
        </nav>
    </aside>
    <main class="main-content">
        <div class="topbar">
            <?php if ($currentPage !== 'login'): ?>
                <button type="button" class="btn btn-outline btn-sm btn-retour" onclick="retourPagePrecedente()">← Retour</button>
            <?php endif; ?>
            <h1><?= e($pageTitle) ?></h1>
            <div style="display:flex;align-items:center;gap:16px;flex:1;justify-content:flex-end;">
                <div id="recherche-globale-conteneur" style="position:relative;width:320px;">
                    <input type="text" id="recherche-globale" placeholder="🔍 Rechercher un élève, une classe, un parent..."
                        style="width:100%;padding:9px 14px;border-radius:999px;border:1px solid var(--color-border);background:#FBFAFE;font-size:13px;">
                    <div id="recherche-globale-resultats" style="display:none;position:absolute;top:110%;left:0;right:0;background:#fff;border-radius:var(--radius-md);box-shadow:var(--shadow-strong);border:1px solid var(--color-border);max-height:360px;overflow-y:auto;z-index:200;"></div>
                </div>
                <div class="user-chip">
                    <div class="avatar"><?= e(mb_strtoupper(mb_substr($user['prenom'], 0, 1) . mb_substr($user['nom'], 0, 1))) ?></div>
                    <div>
                        <div style="font-weight:600;"><?= e($user['prenom'] . ' ' . $user['nom']) ?></div>
                        <div class="text-muted" style="text-transform:capitalize;"><?= e($user['role']) ?></div>
                    </div>
                </div>
            </div>
        </div>
