<?php
/**
 * En-tête HTML global - DSIC
 * À inclure après auth.php et fonctions.php
 *
 * Variables attendues :
 * - $pageTitle (optionnel) : Titre de la page
 * - $baseUrl (optionnel) : Chemin racine du projet
 */

// Chemin racine du projet
$baseUrl = $baseUrl ?? '/gestion_parc_informatique';
$baseUrl = rtrim($baseUrl, '/');

// Informations utilisateur pour la navbar
// Les clés de session doivent correspondre à celles définies dans auth.php
$nomCompletHeader = trim(
    ($_SESSION['user_prenom'] ?? '') . ' ' .
    ($_SESSION['user_nom'] ?? '')
);

if ($nomCompletHeader === '') {
    $nomCompletHeader = 'Utilisateur';
}

$roleHeader = (string)($_SESSION['user_role'] ?? '');

// Titre de la page
$pageTitle = $pageTitle ?? 'DSIC - Gestion de Parc';
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="author" content="DSIC">

    <title><?= e($pageTitle) ?></title>

    <!-- Bootstrap CSS -->
     <link rel="stylesheet" href="<?= e($baseUrl) ?>/assets/bootstrap/css/bootstrap.min.css">
    <style>
        body {
            background-color: #f5f7fa;
            color: #344767;
        }

        .navbar {
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.04);
        }

        .navbar-brand {
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .header-user {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 6px;
        }
    </style>
</head>

<body>

<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg navbar-light bg-white mb-4">

    <div class="container-fluid px-3 px-md-4">

        <!-- Logo / Nom du projet -->
        <a class="navbar-brand text-primary"
           href="<?= e($baseUrl) ?>/dashboard.php">

            🖥️ DSIC

        </a>

        <!-- Bouton menu mobile -->
        <button
            class="navbar-toggler"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#navbarTop"
            aria-controls="navbarTop"
            aria-expanded="false"
            aria-label="Afficher le menu">

            <span class="navbar-toggler-icon"></span>

        </button>

        <!-- Contenu de la navbar -->
        <div class="collapse navbar-collapse" id="navbarTop">

            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-3">

                <!-- Informations utilisateur -->
                <li class="nav-item">

                    <div class="header-user">

                        <span class="text-muted small">
                            Connecté :
                        </span>

                        <strong>
                            <?= e($nomCompletHeader) ?>
                        </strong>

                        <span class="badge bg-<?= e(couleurRole($roleHeader)) ?>">

                            <?= e(libelleRole($roleHeader)) ?>

                        </span>

                    </div>

                </li>

                <!-- Déconnexion -->
                <li class="nav-item mt-2 mt-lg-0">

                    <a
                        href="<?= e($baseUrl) ?>/logout.php"
                        class="btn btn-outline-danger btn-sm">

                        Déconnexion

                    </a>

                </li>

            </ul>

        </div>

    </div>

</nav>