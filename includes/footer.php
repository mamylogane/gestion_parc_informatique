
<?php
/**
 * Pied de page global - DSIC
 * À inclure à la fin de chaque page.
 *
 * Dépendances :
 * - auth.php
 * - fonctions.php
 * - header.php
 *
 * Variable attendue :
 * - $baseUrl : chemin racine du projet
 */

// Sécurisation du chemin de base
$baseUrl = $baseUrl ?? '/gestion_parc_informatique';
$baseUrl = rtrim($baseUrl, '/');

// Version de l'application
$versionApplication = '1.0';
?>

    <!-- FOOTER -->
    <footer class="bg-white border-top py-3 mt-auto">
        <div class="container-fluid px-3 px-md-4">

            <div class="row align-items-center gy-2">

                <!-- COPYRIGHT -->
                <div class="col-12 col-md-6 text-center text-md-start">
                    <small class="text-muted">
                        &copy; <?= date('Y') ?>
                        <strong>DSIC</strong> -
                        Ministère du Tourisme et de l'Artisanat.
                        Tous droits réservés.
                    </small>
                </div>

                <!-- VERSION -->
                <div class="col-12 col-md-6 text-center text-md-end">
                    <small class="text-muted">
                        Version <?= e($versionApplication) ?>
                    </small>
                </div>

            </div>

        </div>
    </footer>

    <!-- BOOTSTRAP JAVASCRIPT BUNDLE -->
   <script src="<?= e($baseUrl) ?>/assets/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>