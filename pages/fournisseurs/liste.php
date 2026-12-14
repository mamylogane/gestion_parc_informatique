
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien', 'Agent']);

date_default_timezone_set('Indian/Antananarivo');

// --------------------------------------------------
// CONFIGURATION
// --------------------------------------------------

$peutGerer = in_array(
    $_SESSION['user_role'] ?? '',
    ['Admin', 'Technicien'],
    true
);

$parPage = 10;

// --------------------------------------------------
// FONCTIONS
// --------------------------------------------------

function e($v) {
    return htmlspecialchars(
        (string)($v ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function lienPage($numero, $recherche) {
    return '?' . http_build_query([
        'q' => $recherche,
        'page' => $numero
    ]);
}

// --------------------------------------------------
// RECHERCHE
// --------------------------------------------------

$recherche = '';

if (isset($_GET['q']) && is_string($_GET['q'])) {
    $recherche = trim($_GET['q']);

    if (function_exists('mb_substr')) {
        $recherche = mb_substr($recherche, 0, 100, 'UTF-8');
    } else {
        $recherche = substr($recherche, 0, 100);
    }
}

// --------------------------------------------------
// PAGINATION
// --------------------------------------------------

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);

if ($page === false || $page === null || $page < 1) {
    $page = 1;
}

$offset = 0;

// --------------------------------------------------
// INITIALISATION
// --------------------------------------------------

$fournisseurs = [];

$total = 0;
$totalPages = 1;

$totalAvecMateriel = 0;
$totalSansMateriel = 0;

$erreur = '';

// --------------------------------------------------
// TRAITEMENT
// --------------------------------------------------

try {

    // --------------------------------------------------
    // STATISTIQUES
    // --------------------------------------------------

    $stmtStats = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(
                CASE
                    WHEN EXISTS (
                        SELECT 1
                        FROM materiel m
                        WHERE m.id_fournisseur = f.id_fournisseur
                    )
                    THEN 1
                    ELSE 0
                END
            ) AS avec_materiel
        FROM fournisseur f
    ");

    $stats = $stmtStats->fetch();

    $totalGlobal = (int)($stats['total'] ?? 0);
    $totalAvecMateriel = (int)($stats['avec_materiel'] ?? 0);
    $totalSansMateriel = $totalGlobal - $totalAvecMateriel;

    // --------------------------------------------------
    // CONDITIONS DE RECHERCHE
    // --------------------------------------------------

    $where = '';
    $params = [];

    if ($recherche !== '') {

        $where = "
            WHERE (
                f.nom_fournisseur LIKE :rech_nom
                OR f.email_fournisseur LIKE :rech_email
                OR f.contact LIKE :rech_contact
                OR f.adresse LIKE :rech_adresse
            )
        ";

        $motif = '%' . $recherche . '%';

        $params = [
            ':rech_nom' => $motif,
            ':rech_email' => $motif,
            ':rech_contact' => $motif,
            ':rech_adresse' => $motif
        ];
    }

    // --------------------------------------------------
    // NOMBRE DE RESULTATS
    // --------------------------------------------------

    $stmtCount = $pdo->prepare("
        SELECT COUNT(*)
        FROM fournisseur f
        $where
    ");

    $stmtCount->execute($params);

    $total = (int)$stmtCount->fetchColumn();

    // --------------------------------------------------
    // CALCUL PAGINATION
    // --------------------------------------------------

    $totalPages = max(1, (int)ceil($total / $parPage));

    if ($page > $totalPages) {
        $page = $totalPages;
    }

    $offset = ($page - 1) * $parPage;

    // --------------------------------------------------
    // LISTE DES FOURNISSEURS
    // --------------------------------------------------

    $sql = "
        SELECT
            f.id_fournisseur,
            f.nom_fournisseur,
            f.email_fournisseur,
            f.contact,
            f.adresse,

            (
                SELECT COUNT(*)
                FROM materiel m
                WHERE m.id_fournisseur = f.id_fournisseur
            ) AS nb_materiels

        FROM fournisseur f

        $where

        ORDER BY f.nom_fournisseur ASC

        LIMIT :limite OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $cle => $valeur) {
        $stmt->bindValue($cle, $valeur, PDO::PARAM_STR);
    }

    $stmt->bindValue(':limite', $parPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();

    $fournisseurs = $stmt->fetchAll();

} catch (PDOException $ex) {

    error_log(
        'Erreur liste fournisseurs : ' . $ex->getMessage()
    );

    http_response_code(500);

    $erreur = "Impossible de charger les fournisseurs pour le moment.";
}

// --------------------------------------------------
// MESSAGES DE SUCCES
// --------------------------------------------------

$messageSuccess = '';

if (isset($_GET['success']) && is_string($_GET['success'])) {

    $messageSuccess = match ($_GET['success']) {
        'ajoute' => 'Le fournisseur a été ajouté avec succès.',
        'modifie' => 'Le fournisseur a été modifié avec succès.',
        'supprime' => 'Le fournisseur a été supprimé avec succès.',
        default => ''
    };
}

// --------------------------------------------------
// MESSAGES D'ERREUR
// --------------------------------------------------

$messageErreur = '';

if (isset($_GET['erreur']) && is_string($_GET['erreur'])) {

    $messageErreur = match ($_GET['erreur']) {
        'id_invalide' => 'Identifiant invalide.',
        'introuvable' => 'Fournisseur introuvable.',
        'dependance' => 'Suppression impossible : ce fournisseur est lié à du matériel.',
        'csrf' => 'Jeton de sécurité invalide.',
        default => 'Une erreur est survenue.'
    };
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gestion des fournisseurs - DSIC</title>

    <link
        rel="stylesheet"
        href="../../assets/bootstrap/css/bootstrap.min.css"
    >

    <style>
        body {
            background-color: #f5f7fa;
        }

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
        }
    </style>

</head>

<body>

<div class="container-fluid py-4 px-4">

    <!-- EN-TETE -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>

            <h3 class="mb-1">
                Gestion des fournisseurs
            </h3>

            <p class="text-muted mb-0">
                Liste des fournisseurs du parc informatique.
            </p>

        </div>

        <div class="d-flex gap-2 flex-wrap">

            <a
                href="../dashboard.php"
                class="btn btn-outline-secondary btn-sm"
            >
                ← Tableau de bord
            </a>

            <?php if ($peutGerer): ?>

                <a
                    href="ajouter.php"
                    class="btn btn-primary btn-sm"
                >
                    + Ajouter un fournisseur
                </a>

            <?php endif; ?>

        </div>

    </div>

    <!-- MESSAGES -->
    <?php if ($messageSuccess !== ''): ?>

        <div class="alert alert-success alert-dismissible fade show">

            <?= e($messageSuccess) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Fermer"
            ></button>

        </div>

    <?php endif; ?>

    <?php if ($messageErreur !== ''): ?>

        <div class="alert alert-danger">
            <?= e($messageErreur) ?>
        </div>

    <?php endif; ?>

    <?php if ($erreur !== ''): ?>

        <div class="alert alert-danger">
            <?= e($erreur) ?>
        </div>

    <?php else: ?>

        <!-- STATISTIQUES -->
        <div class="row g-3 mb-4">

            <div class="col-md-4">

                <div class="card h-100">

                    <div class="card-body">

                        <p class="text-muted mb-1">
                            Total fournisseurs
                        </p>

                        <h3 class="mb-0">
                            <?= e($totalGlobal) ?>
                        </h3>

                    </div>

                </div>

            </div>

            <div class="col-md-4">

                <div class="card h-100">

                    <div class="card-body">

                        <p class="text-muted mb-1">
                            Avec matériels
                        </p>

                        <h3 class="mb-0 text-success">
                            <?= e($totalAvecMateriel) ?>
                        </h3>

                    </div>

                </div>

            </div>

            <div class="col-md-4">

                <div class="card h-100">

                    <div class="card-body">

                        <p class="text-muted mb-1">
                            Sans matériels
                        </p>

                        <h3 class="mb-0 text-secondary">
                            <?= e($totalSansMateriel) ?>
                        </h3>

                    </div>

                </div>

            </div>

        </div>

        <!-- RECHERCHE -->
        <div class="card mb-4">

            <div class="card-body">

                <form
                    method="GET"
                    action="liste.php"
                    class="row g-2 align-items-end"
                >

                    <div class="col-md-8">

                        <label class="form-label" for="recherche">
                            Recherche
                        </label>

                        <input
                            type="text"
                            name="q"
                            id="recherche"
                            class="form-control"
                            placeholder="Nom, e-mail, contact ou adresse..."
                            value="<?= e($recherche) ?>"
                            maxlength="100"
                        >

                    </div>

                    <div class="col-md-4 d-flex gap-2">

                        <button
                            type="submit"
                            class="btn btn-primary flex-fill"
                        >
                            Rechercher
                        </button>

                        <a
                            href="liste.php"
                            class="btn btn-outline-secondary"
                            title="Effacer la recherche"
                        >
                            ✕
                        </a>

                    </div>

                </form>

            </div>

        </div>

        <!-- TABLEAU -->
        <div class="card">

            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">

                <strong>
                    Liste des fournisseurs
                </strong>

                <span class="badge bg-secondary">
                    <?= e($total) ?> élément(s)
                </span>

            </div>

            <div class="card-body p-0">

                <?php if (empty($fournisseurs)): ?>

                    <div class="text-center text-muted py-5">

                        <?php if ($recherche !== ''): ?>

                            Aucun fournisseur ne correspond à votre recherche.

                        <?php else: ?>

                            Aucun fournisseur enregistré pour le moment.

                        <?php endif; ?>

                    </div>

                <?php else: ?>

                    <div class="table-responsive">

                        <table class="table table-hover align-middle mb-0">

                            <thead class="table-light">

                                <tr>

                                    <th class="ps-3">
                                        Nom
                                    </th>

                                    <th>
                                        Contact
                                    </th>

                                    <th>
                                        E-mail
                                    </th>

                                    <th>
                                        Adresse
                                    </th>

                                    <th class="text-center">
                                        Matériels liés
                                    </th>

                                    <th class="text-end pe-4">
                                        Actions
                                    </th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($fournisseurs as $f): ?>

                                    <tr>

                                        <td class="ps-3 fw-bold">

                                            <?= e($f['nom_fournisseur']) ?>

                                        </td>

                                        <td>

                                            <?= e($f['contact'] ?: '-') ?>

                                        </td>

                                        <td>

                                            <?php if (!empty($f['email_fournisseur'])): ?>

                                                <a
                                                    href="mailto:<?= e($f['email_fournisseur']) ?>"
                                                    class="text-decoration-none"
                                                >
                                                    <?= e($f['email_fournisseur']) ?>
                                                </a>

                                            <?php else: ?>

                                                <span class="text-muted">-</span>

                                            <?php endif; ?>

                                        </td>

                                        <td>

                                            <span title="<?= e($f['adresse']) ?>">

                                                <?php

                                                $adresse = $f['adresse'] ?? '';

                                                if ($adresse !== '' && function_exists('mb_strimwidth')) {
                                                    echo e(mb_strimwidth(
                                                        $adresse,
                                                        0,
                                                        35,
                                                        '...',
                                                        'UTF-8'
                                                    ));
                                                } elseif ($adresse !== '') {
                                                    echo e(substr($adresse, 0, 35));
                                                } else {
                                                    echo '-';
                                                }

                                                ?>

                                            </span>

                                        </td>

                                        <td class="text-center">

                                            <?php if ((int)$f['nb_materiels'] > 0): ?>

                                                <span class="badge bg-success">
                                                    <?= e($f['nb_materiels']) ?>
                                                </span>

                                            <?php else: ?>

                                                <span class="badge bg-secondary">
                                                    0
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <td class="text-end pe-4">

                                            <div class="d-flex justify-content-end gap-1 flex-wrap">

                                                <a
                                                    href="details.php?id=<?= (int)$f['id_fournisseur'] ?>"
                                                    class="btn btn-sm btn-outline-info"
                                                >
                                                    Voir
                                                </a>

                                                <?php if ($peutGerer): ?>

                                                    <a
                                                        href="modifier.php?id=<?= (int)$f['id_fournisseur'] ?>"
                                                        class="btn btn-sm btn-outline-primary"
                                                    >
                                                        Modifier
                                                    </a>

                                                    <a
                                                        href="supprimer.php?id=<?= (int)$f['id_fournisseur'] ?>"
                                                        class="btn btn-sm btn-outline-danger"
                                                    >
                                                        Supprimer
                                                    </a>

                                                <?php endif; ?>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </div>

            <!-- PAGINATION -->
            <?php if ($totalPages > 1): ?>

                <div class="card-footer bg-white">

                    <nav aria-label="Pagination des fournisseurs">

                        <ul class="pagination justify-content-center mb-0 flex-wrap">

                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                                <a
                                    class="page-link"
                                    href="<?= e(lienPage(max(1, $page - 1), $recherche)) ?>"
                                >
                                    Précédent
                                </a>

                            </li>

                            <?php

                            $debut = max(1, $page - 2);
                            $fin = min($totalPages, $page + 2);

                            ?>

                            <?php for ($i = $debut; $i <= $fin; $i++): ?>

                                <li class="page-item <?= $i === $page ? 'active' : '' ?>">

                                    <a
                                        class="page-link"
                                        href="<?= e(lienPage($i, $recherche)) ?>"
                                    >
                                        <?= e($i) ?>
                                    </a>

                                </li>

                            <?php endfor; ?>

                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                                <a
                                    class="page-link"
                                    href="<?= e(lienPage(min($totalPages, $page + 1), $recherche)) ?>"
                                >
                                    Suivant
                                </a>

                            </li>

                        </ul>

                    </nav>

                </div>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>