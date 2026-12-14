
<?php
// includes/auth.php
// Protection des pages et gestion des rôles

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['user_id'])) {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$pagesPosition = strpos($scriptName, '/pages/');

$basePath = ($pagesPosition !== false)
    ? substr($scriptName, 0, $pagesPosition)
    : '';

header('Location: ' . $basePath . '/login.php');
    exit;
}

// Fonction pour vérifier le rôle
function verifierRole($rolesAutorises) {
    if (!is_array($rolesAutorises) ||
        !in_array($_SESSION['user_role'] ?? '', $rolesAutorises, true)) {
        http_response_code(403);
        die('Accès refusé. Vous n\'avez pas les droits nécessaires.');
    }
}

// Récupérer les informations de l'utilisateur
function getUserInfo() {
    return [
        'id' => $_SESSION['user_id'] ?? null,
        'nom' => $_SESSION['user_nom'] ?? '',
        'prenom' => $_SESSION['user_prenom'] ?? '',
        'role' => $_SESSION['user_role'] ?? '',
        'service' => $_SESSION['user_service'] ?? null
    ];
}

// Vérifier si l'utilisateur est administrateur
function isAdmin() {
    return ($_SESSION['user_role'] ?? '') === 'Admin';
}

// Vérifier si l'utilisateur est technicien ou administrateur
function isTechnicienOuAdmin() {
    return in_array(
        $_SESSION['user_role'] ?? '',
        ['Admin', 'Technicien'],
        true
    );
}
?>