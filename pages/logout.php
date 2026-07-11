<?php
require_once __DIR__ . '/../includes/auth.php';
deconnexion();
header('Location: /psi-admin/pages/login.php');
exit;
