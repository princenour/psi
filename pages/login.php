<?php
// Fonction de sécurisation contre les failles XSS
if (!function_exists('e')) {
    function e($valeur) {
        return htmlspecialchars($valeur ?? '', ENT_QUOTES, 'UTF-8');
    }
}

require_once __DIR__ . '/../includes/auth.php';

// Déjà connecté -> redirection
if (utilisateur_connecte()) {
    header('Location: /psi-admin/pages/dashboard.php');
    exit;
}

$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $erreur = 'Session expirée, veuillez réessayer.';
    } else {
        $email = trim($_POST['email'] ?? '');
        $motDePasse = $_POST['mot_de_passe'] ?? '';

        if ($email === '' || $motDePasse === '') {
            $erreur = 'Veuillez renseigner votre email et votre mot de passe.';
        } else {
            $resultat = tenter_connexion($email, $motDePasse);
            if ($resultat['success']) {
                header('Location: /psi-admin/pages/dashboard.php');
                exit;
            }
            $erreur = $resultat['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Connexion — PSI Administration</title>
<link rel="stylesheet" href="/psi-admin/assets/css/style.css">
</head>
<body class="login-page">
    <div class="login-box">
        <div class="brand">PSI<span>Admin</span></div>
        <p class="text-muted" style="text-align:center;margin-top:-14px;margin-bottom:24px;">
            Plateforme Scolaire Intégrée — Espace Direction / Secrétariat / Enseignants
        </p>

        <?php if ($erreur): ?>
            <div class="alert alert-danger"><?= e($erreur) ?></div>
        <?php endif; ?>

        <form method="post" action="">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="email">Adresse email</label>
                <input type="email" id="email" name="email" required autofocus value="<?= e($_POST['email'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="mot_de_passe">Mot de passe</label>
                <input type="password" id="mot_de_passe" name="mot_de_passe" required>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;">Se connecter</button>
        </form>
    </div>
</body>
</html>
