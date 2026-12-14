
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
        return 'Non renseignée';
    }

    return date('d/m/Y H:i', strtotime($date));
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
// IDENTIFIANTS (CLÉ COMPOSITE)
// --------------------------------------------------

$idMat = filter_input(INPUT_GET, 'mat', FILTER_VALIDATE_INT);
$idCons = filter_input(INPUT_GET, 'cons', FILTER_VALIDATE_INT);

if (!$idMat || $idMat < 1 || !$idCons || $idCons < 1) {
    header('Location: liste.php?erreur=id_invalide');
    exit;
}

// --------------------------------------------------
// CHARGEMENT DE L'ASSOCIATION
// --------------------------------------------------

$asso = null;
$mouvements = [];
$totalMouvements = 0;

try {
    $stmt = $pdo->prepare("
        SELECT
            u.quantite_utilisee,

            m.id_materiel,
            m.numero_inventaire,
            m.type_materiel,
            m.marque,
            m.modele,
            m.etat AS etat_materiel,

            c.id_consommable,
            c.nom_consommable,
            c.type_consommable,
            c.stock_actuel,
            c.stock_minimum

        FROM utiliser u

        INNER JOIN materiel m
            ON u.id_materiel = m.id_materiel

        INNER JOIN consommable c
            ON u.id_consommable = c.id_consommable

        WHERE u.id_materiel = ?
          AND u.id_consommable = ?

        LIMIT 1
    ");

    $stmt->execute([$idMat, $idCons]);
    $asso = $stmt->fetch();

    if (!$asso) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

    // --------------------------------------------------
    // NOMBRE TOTAL DE MOUVEMENTS DU CONSOMMABLE
    // --------------------------------------------------

    $stmtCount = $pdo->prepare("
        SELECT COUNT(*)
        FROM mouvement_consommable
        WHERE id_consommable = ?
    ");

    $stmtCount->execute([$idCons]);
    $totalMouvements = (int)$stmtCount->fetchColumn();

    // --------------------------------------------------
    // DERNIERS MOUVEMENTS
    // --------------------------------------------------

    $stmtMouvements = $pdo->prepare("
        SELECT
            mc.id_mouvement,
            mc.type_mouvement,
            mc.quantite,
            mc.date_mouvement,
            mc.motif,
            mc.id_intervention,

            u.nom_utilisateur,
            u.prenom_utilisateur

        FROM mouvement_consommable mc

        LEFT JOIN utilisateur u
            ON mc.id_utilisateur = u.id_utilisateur

        WHERE mc.id_consommable = ?

        ORDER BY mc.date_mouvement DESC, mc.id_mouvement DESC

        LIMIT 15
    ");

    $stmtMouvements->execute([$idCons]);
    $mouvements = $stmtMouvements->fetchAll();

} catch (PDOException $ex) {
    error_log('Erreur détails utiliser : ' . $ex->getMessage());
    http_response_code(500);
    die('Une erreur technique est survenue.');
}

// --------------------------------------------------
// VARIABLES D'AFFICHAGE
// --------------------------------------------------

$etatCouleurs = [
    'Fonctionnel' => 'success',
    'A_reparer' => 'warning',
    'Hors_service' => 'danger'
];

$couleurEtatMat =
    $etatCouleurs[$asso['etat_materiel']] ?? 'secondary';

// Alerte lorsque le stock restant atteint ou passe sous le seuil minimum
$stockAlerte =
    (int)$asso['stock_actuel'] <= (int)$asso['stock_minimum'];

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Détails association - DSIC</title>

    <link rel="stylesheet" href="../../assets/bootstrap/css/bootstrap.min.css">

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
        }

        .section-title {
            font-size: 15px;
            font-weight: 700;
            color: #344767;
            border-bottom: 1px solid #e9ecef;
            padding-bottom: 8px;
            margin-bottom: 18px;
        }

        .qty-box {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            border: 1px solid #e9ecef;
        }

        .qty-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: #0d6efd;
        }

        .table th,
        .table td {
            vertical-align: middle;
            white-space: nowrap;
        }

        .motif-cell {
            white-space: normal !important;
            min-width: 150px;
        }
    </style>
</head>

<body>

<div class="container-fluid py-4 px-3 px-md-4">

    <!-- EN-TÊTE -->

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h3 class="mb-1">Détails de l'association</h3>
            <p class="text-muted mb-0">
                Lien entre matériel et consommable.
            </p>
        </div>

        <div class="d-flex gap-2 flex-wrap">

            <a href="liste.php" class="btn btn-outline-secondary btn-sm">
                ← Retour
            </a>

            <?php if ($peutGerer): ?>

                <a
                    href="modifier.php?mat=<?= (int)$asso['id_materiel'] ?>&cons=<?= (int)$asso['id_consommable'] ?>"
                    class="btn btn-primary btn-sm"
                >
                    Modifier
                </a>

                <a
                    href="supprimer.php?mat=<?= (int)$asso['id_materiel'] ?>&cons=<?= (int)$asso['id_consommable'] ?>"
                    class="btn btn-danger btn-sm"
                >
                    Supprimer
                </a>

            <?php endif; ?>

        </div>
    </div>

    <div class="row g-4">

        <!-- COLONNE GAUCHE : MATÉRIEL -->

        <div class="col-lg-6">

            <div class="card h-100">

                <div class="card-body">

                    <h5 class="section-title">Matériel concerné</h5>

                    <div class="row g-3">

                        <div class="col-12">

                            <div class="info-label">
                                Numéro d'inventaire
                            </div>

                            <div class="info-value">
                                <?= e($asso['numero_inventaire'] ?: 'Sans numéro') ?>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">Type</div>

                            <div class="info-value">
                                <?= e($asso['type_materiel']) ?>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">Marque / Modèle</div>

                            <div class="info-value">
                                <?= e($asso['marque']) ?>
                                <?= e($asso['modele']) ?>
                            </div>

                        </div>

                        <div class="col-12">

                            <div class="info-label">État actuel</div>

                            <span class="badge bg-<?= e($couleurEtatMat) ?>">
                                <?= e(str_replace('_', ' ', $asso['etat_materiel'])) ?>
                            </span>

                        </div>

                    </div>

                </div>

            </div>

        </div>

        <!-- COLONNE DROITE : CONSOMMABLE -->

        <div class="col-lg-6">

            <div class="card h-100">

                <div class="card-body">

                    <h5 class="section-title">Consommable utilisé</h5>

                    <div class="row g-3">

                        <div class="col-12">

                            <div class="info-label">
                                Nom du consommable
                            </div>

                            <div class="info-value">
                                <?= e($asso['nom_consommable']) ?>
                            </div>

                            <?php if (!empty($asso['type_consommable'])): ?>

                                <small class="text-muted">
                                    Type : <?= e($asso['type_consommable']) ?>
                                </small>

                            <?php endif; ?>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">Stock actuel</div>

                            <div class="info-value">
                                <?= (int)$asso['stock_actuel'] ?> unités
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">Seuil minimum</div>

                            <div class="info-value">
                                <?= (int)$asso['stock_minimum'] ?> unités
                            </div>

                        </div>

                    </div>

                    <?php if ($stockAlerte): ?>

                        <div class="alert alert-warning mt-3 mb-0">

                            <strong>⚠️ Stock faible :</strong>

                            Le stock actuel a atteint ou est passé sous
                            le seuil minimum.

                        </div>

                    <?php endif; ?>

                </div>

            </div>

        </div>

        <!-- QUANTITÉ UTILISÉE -->

        <div class="col-12">

            <div class="card">

                <div class="card-body text-center py-5">

                    <h5 class="section-title border-0 pb-0 mb-4">
                        Quantité utilisée / allouée
                    </h5>

                    <div class="qty-box d-inline-block px-5">

                        <div class="qty-number">
                            x<?= (int)$asso['quantite_utilisee'] ?>
                        </div>

                        <div class="text-muted mt-2">
                            Unités liées à ce matériel
                        </div>

                    </div>

                </div>

            </div>

        </div>

        <!-- HISTORIQUE DES MOUVEMENTS -->

        <div class="col-12">

            <div class="card">

                <div class="card-body">

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

                        <h5 class="section-title border-0 mb-0">
                            Historique des mouvements
                        </h5>

                        <span class="badge bg-primary">
                            <?= $totalMouvements ?> mouvement(s)
                        </span>

                    </div>

                    <?php if (empty($mouvements)): ?>

                        <div class="alert alert-info mb-0">
                            Aucun mouvement enregistré pour ce consommable.
                        </div>

                    <?php else: ?>

                        <div class="table-responsive">

                            <table class="table table-hover table-bordered align-middle">

                                <thead class="table-light">

                                    <tr>
                                        <th>ID</th>
                                        <th>Date</th>
                                        <th>Type</th>
                                        <th>Quantité</th>
                                        <th>Utilisateur</th>
                                        <th>Intervention</th>
                                        <th>Motif</th>
                                    </tr>

                                </thead>

                                <tbody>

                                    <?php foreach ($mouvements as $m): ?>

                                        <?php
                                        $couleurMouvement =
                                            $m['type_mouvement'] === 'Entree'
                                            ? 'success'
                                            : 'danger';

                                        $nomUtilisateur = trim(
                                            ($m['prenom_utilisateur'] ?? '') . ' ' .
                                            ($m['nom_utilisateur'] ?? '')
                                        );
                                        ?>

                                        <tr>

                                            <td>
                                                #<?= (int)$m['id_mouvement'] ?>
                                            </td>

                                            <td>
                                                <?= e(dateFr($m['date_mouvement'])) ?>
                                            </td>

                                            <td>
                                                <span class="badge bg-<?= $couleurMouvement ?>">
                                                    <?= e($m['type_mouvement']) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <?= (int)$m['quantite'] ?> unités
                                            </td>

                                            <td>
                                                <?= e($nomUtilisateur ?: 'Non renseigné') ?>
                                            </td>

                                            <td>
                                                <?= $m['id_intervention']
                                                    ? '#' . (int)$m['id_intervention']
                                                    : 'Aucune' ?>
                                            </td>

                                            <td class="motif-cell">
                                                <?= e($m['motif'] ?: 'Non renseigné') ?>
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                        <?php if ($totalMouvements > 15): ?>

                            <p class="text-muted small mb-0 mt-2">
                                Affichage des 15 mouvements les plus récents
                                sur <?= $totalMouvements ?> au total.
                            </p>

                        <?php endif; ?>

                    <?php endif; ?>

                    <div class="alert alert-secondary mt-3 mb-0">

                        <strong>Information :</strong>

                        Cet historique concerne l'ensemble du consommable.
                        La structure actuelle de la base de données ne permet
                        pas d'attribuer directement chaque mouvement à ce matériel.

                    </div>

                </div>

            </div>

        </div>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>
