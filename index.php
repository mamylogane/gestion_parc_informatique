
<?php
// index.php - Point d'entrée de l'application

// Démarrer la session si elle n'est pas déjà active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Si l'utilisateur est déjà connecté
if (isset($_SESSION['user_id'])) {
    header('Location: pages/dashboard.php');
    exit;
}

// Sinon, rediriger vers la page de connexion
header('Location: login.php');
exit;
