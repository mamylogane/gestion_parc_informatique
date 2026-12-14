<?php
// config/connexion.php

$host = '127.0.0.1';
$dbname = 'gestion_parc_informatique';
$user = 'root';
$pass = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
    
    // Configuration des erreurs et du mode de récupération
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    
} catch (PDOException $e) {
    // En production, loggez l'erreur au lieu de l'afficher
    die("Erreur de connexion à la base de données : " . $e->getMessage());
}
?>