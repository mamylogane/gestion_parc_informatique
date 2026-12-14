
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien', 'Agent']);

date_default_timezone_set('Indian/Antananarivo');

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

// --------------------------------------------------
// IDENTIFIANT
// --------------------------------------------------

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: liste.php?erreur=id_invalide');
    exit;
}

$peutGerer = isTechnicienOuAdmin();

// --------------------------------------------------
// CHARGEMENT DU FOURNISSEUR
// --------------------------------------------------

try {
    $stmt = $pdo->prepare("
        SELECT
            id_fournisseur,
            nom_fournisseur,
            email_fournisseur,
            contact,
            adresse
        FROM fournisseur
        WHERE id_fournisseur = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);
    $f = $stmt->fetch();

    if (!$f) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

} catch (PDOException $e) {
    error_log('Erreur chargement fournisseur : ' . $e->getMessage());

    http_response_code(500);
    die('Une erreur technique est survenue.');
}

// --------------------------------------------------
// CHARGEMENT DES MATERIELS
// --------------------------------------------------

$materiels = [];
$erreurMateriels = false;

try {
    $stmtMat = $pdo->prepare("
        SELECT
            m.id_materiel,
            m.type_materiel,
            m.marque,
            m.modele,
            m.numero_inventaire,
            m.etat,
            m.date_acquisition,
            s.nom_service,
            s.numero_bureau
        FROM materiel m
        LEFT JOIN service s
            ON s.id_service = m.id_service
        WHERE m.id_fournisseur = ?
        ORDER BY m.type_materiel ASC
    ");

    $stmtMat->execute([$id]);
    $materiels = $stmtMat->fetchAll();

} catch (PDOException $e) {
    error_log('Erreur chargement matériels fournisseur : ' . $e->getMessage());
    $erreurMateriels = true;
}

// --------------------------------------------------
// STATISTIQUES
// --------------------------------------------------

$totalMateriels = count($materiels);
$fonctionnels = 0;
$aReparer = 0;
$horsService = 0;

foreach ($materiels as $m) {
    switch ($m['etat']) {
        case 'Fonctionnel':
            $fonctionnels++;
            break;

        case 'A_reparer':
            $aReparer++;
            break;

        case 'Hors_service':
            $horsService++;
            break;
    }
}

// --------------------------------------------------
// BADGES ET LIBELLES
// --------------------------------------------------

$couleursEtats = [
    'Fonctionnel' => 'success',
    'A_reparer' => 'warning text-dark',
    'Hors_service' => 'danger'
];

$libellesEtats = [
    'Fonctionnel' => 'Fonctionnel',
    'A_reparer' => 'À réparer',
    'Hors_service' => 'Hors service'
];

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        Fournisseur #<?= (int)$f['id_fournisseur'] ?> - DSIC
    </title>

    <link rel="stylesheet" href="../../assets/bootstrap/css/bootstrap.min.css">

    <style>
        body {
            background-color: #f5f7fa;
        }

        .container-fluid {
            padding: 25px;
        }

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
        }

        .card-header {
            border-bottom: 1px solid #eee;
        }

        .info-label {
            color: #6c757d;
            font-size: 0.85rem;
            margin-bottom: 4px;
        }

        .info-value {
            font-weight: 500;
            overflow-wrap: anywhere;
        }

        .stat-card {
            padding: 15px;
            height: 100%;
        }

        .stat-title {
            color: #6c757d;
            font-size: 0.82rem;
        }

        .stat-number {
            font-size: 23px;
            font-weight: 700;
            margin-top: 5px;
        }

        .table th {
            font-size: 13px;
            white-space: nowrap;
        }

        .table td {
            font-size: 14px;
            vertical-align: middle;
        }

        .badge {
            font-weight: 500;
            padding: 7px 10px;
        }

        @media (max-width: 768px) {
            .container-fluid {
                padding: 15px;
            }
        }
    </style>
</head>

<body>

<div class="container-fluid">

    <!-- EN-TETE -->

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">

        <div>
            <h3 class="mb-1">
                <?= e($f['nom_fournisseur']) ?>
            </h3>

            <p class="text-muted mb-0">
                Fournisseur #<?= (int)$f['id_fournisseur'] ?>
            </p>
        </div>

        <div class="d-flex flex-wrap gap-2">

            <a href="liste.php" class="btn btn-outline-secondary btn-sm">
                Retour
            </a>

            <?php if ($peutGerer): ?>

                <a href="modifier.php?id=<?= (int)$id ?>"
                   class="btn btn-primary btn-sm">
                    Modifier
                </a>

                <a href="supprimer.php?id=<?= (int)$id ?>"
                   class="btn btn-danger btn-sm">
                    Supprimer
                </a>

            <?php endif; ?>

        </div>

    </div>

    <!-- MESSAGE DE SUCCES -->

    <?php if (isset($_GET['success'])): ?>

        <?php
        $msg = match ($_GET['success']) {
            'modifie' => 'Le fournisseur a été modifié avec succès.',
            default => ''
        };
        ?>

        <?php if ($msg !== ''): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <?= e($msg) ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert">
                </button>
            </div>
        <?php endif; ?>

    <?php endif; ?>

    <div class="row g-4">

        <!-- COLONNE GAUCHE : INFORMATIONS -->

        <div class="col-lg-5">

            <div class="card">

                <div class="card-header bg-white py-3">
                    <strong>Informations du fournisseur</strong>
                </div>

                <div class="card-body p-4">

                    <div class="mb-3">
                        <div class="info-label">
                            Nom du fournisseur
                        </div>

                        <div class="info-value">
                            <?= e($f['nom_fournisseur']) ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="info-label">
                            Contact
                        </div>

                        <div class="info-value">
                            <?= !empty($f['contact'])
                                ? e($f['contact'])
                                : '<span class="text-muted">Non renseigné</span>' ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="info-label">
                            Adresse e-mail
                        </div>

                        <div class="info-value">

                            <?php if (!empty($f['email_fournisseur'])): ?>

                                <a href="mailto:<?= e($f['email_fournisseur']) ?>">
                                    <?= e($f['email_fournisseur']) ?>
                                </a>

                            <?php else: ?>

                                <span class="text-muted">
                                    Non renseignée
                                </span>

                            <?php endif; ?>

                        </div>
                    </div>

                    <div>
                        <div class="info-label">
                            Adresse
                        </div>

                        <div class="info-value" style="white-space: pre-wrap;">
                            <?= !empty($f['adresse'])
                                ? e($f['adresse'])
                                : '<span class="text-muted">Non renseignée</span>' ?>
                        </div>
                    </div>

                </div>
            </div>

        </div>

        <!-- COLONNE DROITE : MATERIELS -->

        <div class="col-lg-7">

            <!-- STATISTIQUES -->

            <?php if (!$erreurMateriels): ?>

                <div class="row g-3 mb-4">

                    <div class="col-6">
                        <div class="card stat-card">
                            <div class="stat-title">
                                Total matériels
                            </div>

                            <div class="stat-number text-primary">
                                <?= $totalMateriels ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-6">
                        <div class="card stat-card">
                            <div class="stat-title">
                                Fonctionnels
                            </div>

                            <div class="stat-number text-success">
                                <?= $fonctionnels ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-6">
                        <div class="card stat-card">
                            <div class="stat-title">
                                À réparer
                            </div>

                            <div class="stat-number text-warning">
                                <?= $aReparer ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-6">
                        <div class="card stat-card">
                            <div class="stat-title">
                                Hors service
                            </div>

                            <div class="stat-number text-danger">
                                <?= $horsService ?>
                            </div>
                        </div>
                    </div>

                </div>

            <?php endif; ?>

            <!-- TABLEAU DES MATERIELS -->

            <div class="card">

                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">

                    <strong>Matériels fournis</strong>

                    <?php if (!$erreurMateriels): ?>
                        <span class="badge bg-secondary">
                            <?= $totalMateriels ?>
                        </span>
                    <?php endif; ?>

                </div>

                <div class="card-body p-0">

                    <?php if ($erreurMateriels): ?>

                        <div class="alert alert-danger m-3">
                            Impossible de charger les matériels associés.
                            Les informations du fournisseur restent disponibles.
                        </div>

                    <?php elseif (empty($materiels)): ?>

                        <p class="text-muted mb-0 p-4">
                            Aucun matériel lié à ce fournisseur.
                        </p>

                    <?php else: ?>

                        <div class="table-responsive">

                            <table class="table table-hover align-middle mb-0">

                                <thead class="table-light">

                                    <tr>
                                        <th class="ps-3">N° Inventaire</th>
                                        <th>Type</th>
                                        <th>Marque / Modèle</th>
                                        <th>Service</th>
                                        <th>État</th>
                                        <th class="text-end pe-3">Action</th>
                                    </tr>

                                </thead>

                                <tbody>

                                    <?php foreach ($materiels as $m): ?>

                                        <?php
                                        $etat = $m['etat'];

                                        $badge = $couleursEtats[$etat] ?? 'secondary';

                                        $libelleEtat = $libellesEtats[$etat] ?? $etat;

                                        $marqueModele = trim(
                                            ($m['marque'] ?? '') . ' ' .
                                            ($m['modele'] ?? '')
                                        );
                                        ?>

                                        <tr>

                                            <td class="ps-3 fw-semibold">
                                                <?= e($m['numero_inventaire'] ?: 'N/A') ?>
                                            </td>

                                            <td>
                                                <?= e($m['type_materiel']) ?>
                                            </td>

                                            <td>
                                                <?= e($marqueModele ?: '-') ?>
                                            </td>

                                            <td>

                                                <?php if (!empty($m['nom_service'])): ?>

                                                    <?= e($m['nom_service']) ?>

                                                    <?php if (!empty($m['numero_bureau'])): ?>
                                                        <small class="text-muted">
                                                            (<?= e($m['numero_bureau']) ?>)
                                                        </small>
                                                    <?php endif; ?>

                                                <?php else: ?>

                                                    <span class="text-muted">
                                                        Non affecté
                                                    </span>

                                                <?php endif; ?>

                                            </td>

                                            <td>
                                                <span class="badge bg-<?= e($badge) ?>">
                                                    <?= e($libelleEtat) ?>
                                                </span>
                                            </td>

                                            <td class="text-end pe-3">

                                                <a href="../materiels/details.php?id=<?= (int)$m['id_materiel'] ?>"
                                                   class="btn btn-sm btn-outline-primary">
                                                    Voir
                                                </a>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php endif; ?>

                </div>
            </div>

        </div>

    </div>

    <div class="text-center text-muted small mt-4">
        Gestion du parc informatique - DSIC
    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>