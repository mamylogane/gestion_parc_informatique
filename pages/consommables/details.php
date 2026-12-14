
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

function dateFr($date) {
    if (empty($date)) {
        return '—';
    }

    $ts = strtotime($date);

    return $ts !== false ? date('d/m/Y', $ts) : '—';
}

function dateHeureFr($date) {
    if (empty($date)) {
        return '—';
    }

    $ts = strtotime($date);

    return $ts !== false ? date('d/m/Y à H:i', $ts) : '—';
}

// --------------------------------------------------
// DROITS
// --------------------------------------------------

$peutGerer = in_array(
    $_SESSION['user_role'] ?? '',
    ['Admin', 'Technicien'],
    true
);

// --------------------------------------------------
// IDENTIFIANT
// --------------------------------------------------

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: liste.php?erreur=id_invalide');
    exit;
}

// --------------------------------------------------
// CHARGEMENT DES DONNÉES
// --------------------------------------------------

try {

    // Informations du consommable
    $stmt = $pdo->prepare("
        SELECT
            id_consommable,
            nom_consommable,
            type_consommable,
            stock_actuel,
            stock_minimum,
            date_ajout
        FROM consommable
        WHERE id_consommable = :id
        LIMIT 1
    ");

    $stmt->execute([':id' => $id]);

    $c = $stmt->fetch();

    if (!$c) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

    // Statistiques des mouvements
    $stmtStats = $pdo->prepare("
        SELECT
            COUNT(*) AS total_mouvements,

            COALESCE(
                SUM(
                    CASE
                        WHEN type_mouvement = 'Entree'
                        THEN quantite
                        ELSE 0
                    END
                ), 0
            ) AS total_entrees,

            COALESCE(
                SUM(
                    CASE
                        WHEN type_mouvement = 'Sortie'
                        THEN quantite
                        ELSE 0
                    END
                ), 0
            ) AS total_sorties

        FROM mouvement_consommable
        WHERE id_consommable = :id
    ");

    $stmtStats->execute([':id' => $id]);

    $stats = $stmtStats->fetch();

    // Les 10 derniers mouvements
    $stmtMouv = $pdo->prepare("
        SELECT
            m.id_mouvement,
            m.type_mouvement,
            m.quantite,
            m.date_mouvement,
            m.motif,
            m.id_intervention,
            u.prenom_utilisateur,
            u.nom_utilisateur

        FROM mouvement_consommable m

        LEFT JOIN utilisateur u
            ON m.id_utilisateur = u.id_utilisateur

        WHERE m.id_consommable = :id

        ORDER BY
            m.date_mouvement DESC,
            m.id_mouvement DESC

        LIMIT 10
    ");

    $stmtMouv->execute([':id' => $id]);

    $mouvements = $stmtMouv->fetchAll();

} catch (PDOException $ex) {

    error_log(
        'Erreur détails consommable : ' . $ex->getMessage()
    );

    http_response_code(500);

    die('Une erreur technique est survenue.');
}

// --------------------------------------------------
// ÉTAT DU STOCK
// --------------------------------------------------

$stock = (int)$c['stock_actuel'];
$minimum = (int)$c['stock_minimum'];

if ($stock <= 0) {

    $etatStock = 'Rupture de stock';
    $couleurBadge = 'danger';
    $classeAlerte = 'alert-danger';
    $couleurTexte = 'danger';

} elseif ($stock <= $minimum) {

    $etatStock = 'Stock faible';
    $couleurBadge = 'warning';
    $classeAlerte = 'alert-warning';
    $couleurTexte = 'warning';

} else {

    $etatStock = 'Stock normal';
    $couleurBadge = 'success';
    $classeAlerte = 'alert-success';
    $couleurTexte = 'success';
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Détails du consommable - DSIC</title>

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
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
        }

        .info-label {
            color: #6c757d;
            font-size: 0.85rem;
            margin-bottom: 4px;
        }

        .info-value {
            font-weight: 600;
            color: #212529;
            font-size: 1.05rem;
            overflow-wrap: anywhere;
        }

        .stat-box {
            text-align: center;
            padding: 15px;
            border-radius: 8px;
            background: #f8f9fa;
            height: 100%;
        }

        .stat-number {
            font-size: 1.8rem;
            font-weight: 700;
        }

        .table th {
            white-space: nowrap;
            font-size: 13px;
            color: #475467;
        }

        .table td {
            vertical-align: middle;
        }

        .card-header {
            border-bottom: 1px solid #f0f0f0;
            border-radius: 12px 12px 0 0 !important;
        }
    </style>

</head>

<body>

<div class="container-fluid py-4 px-3 px-md-4">

    <!-- EN-TÊTE -->

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>

            <h3 class="fw-bold mb-1">
                Détails du consommable
            </h3>

            <p class="text-muted mb-0">
                Fiche n°<?= (int)$c['id_consommable'] ?> :
                <?= e($c['nom_consommable']) ?>
            </p>

        </div>

        <div class="d-flex gap-2 flex-wrap">

            <a href="liste.php" class="btn btn-outline-secondary">
                ← Retour
            </a>

            <a
                href="mouvements.php?id=<?= (int)$c['id_consommable'] ?>"
                class="btn btn-primary"
            >
                Nouveau mouvement
            </a>

            <?php if ($peutGerer): ?>

                <a
                    href="modifier.php?id=<?= (int)$c['id_consommable'] ?>"
                    class="btn btn-outline-warning"
                >
                    Modifier
                </a>

                <a
                    href="supprimer.php?id=<?= (int)$c['id_consommable'] ?>"
                    class="btn btn-outline-danger"
                >
                    Supprimer
                </a>

            <?php endif; ?>

        </div>

    </div>

    <!-- COLONNES PRINCIPALES -->

    <div class="row g-4">

        <!-- COLONNE GAUCHE : INFORMATIONS -->

        <div class="col-lg-5">

            <div class="card mb-4">

                <div class="card-header bg-white py-3 fw-bold">
                    Informations générales
                </div>

                <div class="card-body">

                    <div class="mb-4">

                        <div class="info-label">
                            Nom du consommable
                        </div>

                        <div class="info-value">
                            <?= e($c['nom_consommable']) ?>
                        </div>

                    </div>

                    <div class="mb-4">

                        <div class="info-label">
                            Type
                        </div>

                        <div class="info-value">
                            <?= e($c['type_consommable'] ?: 'Non spécifié') ?>
                        </div>

                    </div>

                    <div class="mb-4">

                        <div class="info-label">
                            Date d'ajout au système
                        </div>

                        <div class="info-value">
                            <?= e(dateFr($c['date_ajout'])) ?>
                        </div>

                    </div>

                    <hr>

                    <!-- INDICATEURS DE STOCK -->

                    <div class="alert <?= e($classeAlerte) ?> mb-3">

                        <div class="d-flex align-items-center gap-3">

                            <div class="fs-3">
                                <?= $stock <= 0 ? '⚠️' : ($stock <= $minimum ? '!' : '✓') ?>
                            </div>

                            <div>

                                <strong>
                                    État actuel : <?= e($etatStock) ?>
                                </strong>

                                <div class="small mt-1">
                                    Le stock minimum d'alerte est fixé à
                                    <?= number_format($minimum, 0, ',', ' ') ?>
                                    unité(s).
                                </div>

                            </div>

                        </div>

                    </div>

                    <div class="row g-3">

                        <div class="col-6">

                            <div class="stat-box">

                                <div class="info-label">
                                    Stock actuel
                                </div>

                                <div class="stat-number text-<?= e($couleurTexte) ?>">
                                    <?= number_format($stock, 0, ',', ' ') ?>
                                </div>

                            </div>

                        </div>

                        <div class="col-6">

                            <div class="stat-box">

                                <div class="info-label">
                                    Seuil minimum
                                </div>

                                <div class="stat-number text-secondary">
                                    <?= number_format($minimum, 0, ',', ' ') ?>
                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

        <!-- COLONNE DROITE : HISTORIQUE -->

        <div class="col-lg-7">

            <div class="card h-100">

                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">

                    <span class="fw-bold">
                        Historique des mouvements (10 derniers)
                    </span>

                    <a
                        href="mouvements.php?id=<?= (int)$c['id_consommable'] ?>"
                        class="btn btn-sm btn-outline-primary"
                    >
                        Voir tout l'historique
                    </a>

                </div>

                <div class="card-body p-0">

                    <?php if (empty($mouvements)): ?>

                        <div class="text-center text-muted py-5">

                            <div class="fs-1 mb-2">
                                📦
                            </div>

                            Aucun mouvement enregistré pour ce consommable.

                        </div>

                    <?php else: ?>

                        <div class="table-responsive">

                            <table class="table table-hover align-middle mb-0">

                                <thead class="table-light">

                                    <tr>
                                        <th>Type</th>
                                        <th>Quantité</th>
                                        <th>Motif / Utilisateur</th>
                                        <th>Date</th>
                                        <th>Intervention</th>
                                    </tr>

                                </thead>

                                <tbody>

                                <?php foreach ($mouvements as $m): ?>

                                    <?php

                                    $isEntree = (
                                        $m['type_mouvement'] === 'Entree'
                                    );

                                    $couleurMouv = $isEntree
                                        ? 'success'
                                        : 'danger';

                                    $signe = $isEntree ? '+' : '-';

                                    $utilisateur = trim(
                                        ($m['prenom_utilisateur'] ?? '') . ' ' .
                                        ($m['nom_utilisateur'] ?? '')
                                    );

                                    if ($utilisateur === '') {
                                        $utilisateur = 'Non renseigné';
                                    }

                                    ?>

                                    <tr>

                                        <td>

                                            <span class="badge bg-<?= e($couleurMouv) ?>">
                                                <?= $isEntree ? 'Entrée' : 'Sortie' ?>
                                            </span>

                                        </td>

                                        <td class="fw-bold text-<?= e($couleurMouv) ?>">

                                            <?= $signe ?>
                                            <?= number_format((int)$m['quantite'], 0, ',', ' ') ?>

                                        </td>

                                        <td>

                                            <?= e($m['motif'] ?: 'Aucun motif') ?>

                                            <br>

                                            <small class="text-muted">
                                                Par : <?= e($utilisateur) ?>
                                            </small>

                                        </td>

                                        <td class="text-muted small">

                                            <?= e(dateHeureFr($m['date_mouvement'])) ?>

                                        </td>

                                        <td>

                                            <?php if (!empty($m['id_intervention'])): ?>

                                                #<?= (int)$m['id_intervention'] ?>

                                            <?php else: ?>

                                                —

                                            <?php endif; ?>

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

    <!-- STATISTIQUES GLOBALES -->

    <h5 class="fw-bold mt-4 mb-3">
        Résumé des mouvements
    </h5>

    <div class="row g-3">

        <div class="col-md-4">

            <div class="card">

                <div class="card-body">

                    <div class="info-label">
                        Nombre total de mouvements
                    </div>

                    <div class="stat-number text-primary">
                        <?= (int)$stats['total_mouvements'] ?>
                    </div>

                </div>

            </div>

        </div>

        <div class="col-md-4">

            <div class="card">

                <div class="card-body">

                    <div class="info-label">
                        Quantité totale entrée
                    </div>

                    <div class="stat-number text-success">
                        +<?= number_format((int)$stats['total_entrees'], 0, ',', ' ') ?>
                    </div>

                </div>

            </div>

        </div>

        <div class="col-md-4">

            <div class="card">

                <div class="card-body">

                    <div class="info-label">
                        Quantité totale sortie
                    </div>

                    <div class="stat-number text-danger">
                        -<?= number_format((int)$stats['total_sorties'], 0, ',', ' ') ?>
                    </div>

                </div>

            </div>

        </div>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>