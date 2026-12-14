
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien', 'Agent']);

date_default_timezone_set('Indian/Antananarivo');

// --------------------------------------------------
// FONCTIONS
// --------------------------------------------------

function e($valeur) {
    return htmlspecialchars(
        (string)($valeur ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function dateFr($date) {
    if (empty($date)) {
        return 'Non renseignée';
    }

    try {
        return (new DateTime($date))->format('d/m/Y');
    } catch (Exception $e) {
        return 'Date invalide';
    }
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

$idComposant = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$idComposant || $idComposant <= 0) {
    header('Location: liste.php?erreur=id_invalide');
    exit;
}

// --------------------------------------------------
// RÉCUPÉRATION DU COMPOSANT
// --------------------------------------------------

try {
    $sql = "
        SELECT
            c.id_composant,
            c.type_composant,
            c.etat,
            c.date_verification,

            m.id_materiel,
            m.numero_inventaire,
            m.type_materiel,
            m.marque,
            m.modele,
            m.etat AS etat_materiel,

            s.nom_service,
            s.numero_bureau,

            u.prenom_utilisateur,
            u.nom_utilisateur

        FROM composant c

        INNER JOIN materiel m
            ON c.id_materiel = m.id_materiel

        LEFT JOIN service s
            ON m.id_service = s.id_service

        LEFT JOIN utilisateur u
            ON m.id_utilisateur = u.id_utilisateur

        WHERE c.id_composant = :id
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id' => $idComposant]);

    $composant = $stmt->fetch();

    if (!$composant) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

} catch (PDOException $e) {
    error_log(
        'Erreur détails composant : ' . $e->getMessage()
    );

    http_response_code(500);
    die('Une erreur est survenue lors du chargement du composant.');
}

// --------------------------------------------------
// LIBELLÉS
// --------------------------------------------------

$typesComposants = [
    'RAM' => 'Mémoire RAM',
    'Disque_dur' => 'Disque dur',
    'Alimentation' => 'Alimentation',
    'Carte_son' => 'Carte son',
    'Pile_BIOS' => 'Pile BIOS',
    'Carte_graphique' => 'Carte graphique'
];

$couleursEtats = [
    'Fonctionnel' => 'success',
    'Defectueux' => 'danger',
    'Absent' => 'secondary'
];

$libellesEtats = [
    'Fonctionnel' => 'Fonctionnel',
    'Defectueux' => 'Défectueux',
    'Absent' => 'Absent'
];

$couleursEtatsMateriel = [
    'Fonctionnel' => 'success',
    'A_reparer' => 'warning text-dark',
    'Hors_service' => 'danger'
];

$libellesEtatsMateriel = [
    'Fonctionnel' => 'Fonctionnel',
    'A_reparer' => 'À réparer',
    'Hors_service' => 'Hors service'
];

// --------------------------------------------------
// INFORMATIONS AFFICHÉES
// --------------------------------------------------

$typeComposant = $typesComposants[
    $composant['type_composant']
] ?? $composant['type_composant'];

$etatComposant = $composant['etat'];

$couleurEtat = $couleursEtats[$etatComposant] ?? 'secondary';

$libelleEtat = $libellesEtats[$etatComposant] ?? $etatComposant;

$etatMateriel = $composant['etat_materiel'];

$couleurEtatMateriel =
    $couleursEtatsMateriel[$etatMateriel] ?? 'secondary';

$libelleEtatMateriel =
    $libellesEtatsMateriel[$etatMateriel] ?? $etatMateriel;

$nomUtilisateur = trim(
    ($composant['prenom_utilisateur'] ?? '') . ' ' .
    ($composant['nom_utilisateur'] ?? '')
);

if ($nomUtilisateur === '') {
    $nomUtilisateur = 'Non affecté';
}

$success = $_GET['success'] ?? '';

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Détails du composant</title>

    <link rel="stylesheet"
          href="../../assets/bootstrap/css/bootstrap.min.css">

    <style>
        body {
            background: #f5f7fa;
        }

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
        }

        .card-header {
            background: #fff;
            border-bottom: 1px solid #eee;
            font-weight: 600;
        }

        .info-label {
            color: #6c757d;
            font-size: 13px;
            margin-bottom: 5px;
        }

        .info-value {
            font-weight: 500;
            color: #212529;
            overflow-wrap: anywhere;
        }

        .section-title {
            font-size: 15px;
            font-weight: 600;
            margin-bottom: 18px;
            color: #343a40;
        }

        .btn {
            border-radius: 7px;
        }
    </style>
</head>

<body>

<div class="container-fluid py-4 px-4">

    <!-- EN-TÊTE -->

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

        <div>
            <h3 class="mb-1">Détails du composant</h3>

            <p class="text-muted mb-0">
                Informations détaillées du composant enregistré.
            </p>
        </div>

        <div class="d-flex gap-2 flex-wrap">

            <a href="liste.php" class="btn btn-outline-secondary">
                Retour à la liste
            </a>

            <?php if ($peutGerer): ?>

                <a href="modifier.php?id=<?= (int)$composant['id_composant'] ?>"
                   class="btn btn-primary">
                    Modifier
                </a>

                <a href="supprimer.php?id=<?= (int)$composant['id_composant'] ?>"
                   class="btn btn-danger">
                    Supprimer
                </a>

            <?php endif; ?>

        </div>
    </div>

    <!-- MESSAGE DE SUCCÈS -->

    <?php if ($success === 'modifie'): ?>

        <div class="alert alert-success alert-dismissible fade show">
            Le composant a été modifié avec succès.

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Fermer">
            </button>
        </div>

    <?php endif; ?>

    <div class="row g-4">

        <!-- INFORMATIONS DU COMPOSANT -->

        <div class="col-lg-6">

            <div class="card h-100">

                <div class="card-header py-3">
                    Informations du composant
                </div>

                <div class="card-body">

                    <div class="section-title">
                        Identification
                    </div>

                    <div class="row g-3">

                        <div class="col-md-6">
                            <div class="info-label">
                                Identifiant
                            </div>

                            <div class="info-value">
                                #<?= (int)$composant['id_composant'] ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="info-label">
                                Type de composant
                            </div>

                            <div class="info-value">
                                <?= e($typeComposant) ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="info-label">
                                État du composant
                            </div>

                            <span class="badge bg-<?= e($couleurEtat) ?>">
                                <?= e($libelleEtat) ?>
                            </span>
                        </div>

                        <div class="col-md-6">
                            <div class="info-label">
                                Date de vérification
                            </div>

                            <div class="info-value">
                                <?= e(dateFr($composant['date_verification'])) ?>
                            </div>
                        </div>

                    </div>

                </div>
            </div>

        </div>

        <!-- INFORMATIONS DU MATÉRIEL -->

        <div class="col-lg-6">

            <div class="card h-100">

                <div class="card-header py-3">
                    Matériel associé
                </div>

                <div class="card-body">

                    <div class="section-title">
                        Identification du matériel
                    </div>

                    <div class="row g-3">

                        <div class="col-md-6">
                            <div class="info-label">
                                Numéro d'inventaire
                            </div>

                            <div class="info-value">
                                <?= e($composant['numero_inventaire'] ?: 'Non renseigné') ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="info-label">
                                Type de matériel
                            </div>

                            <div class="info-value">
                                <?= e($composant['type_materiel']) ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="info-label">
                                Marque
                            </div>

                            <div class="info-value">
                                <?= e($composant['marque'] ?: 'Non renseignée') ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="info-label">
                                Modèle
                            </div>

                            <div class="info-value">
                                <?= e($composant['modele'] ?: 'Non renseigné') ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="info-label">
                                État du matériel
                            </div>

                            <span class="badge bg-<?= e($couleurEtatMateriel) ?>">
                                <?= e($libelleEtatMateriel) ?>
                            </span>
                        </div>

                        <div class="col-md-6">
                            <div class="info-label">
                                Identifiant du matériel
                            </div>

                            <div class="info-value">
                                #<?= (int)$composant['id_materiel'] ?>
                            </div>
                        </div>

                    </div>

                    <hr class="my-4">

                    <div class="section-title">
                        Affectation
                    </div>

                    <div class="row g-3">

                        <div class="col-md-6">
                            <div class="info-label">
                                Service
                            </div>

                            <div class="info-value">
                                <?= e($composant['nom_service'] ?: 'Non affecté') ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="info-label">
                                Numéro de bureau
                            </div>

                            <div class="info-value">
                                <?= e($composant['numero_bureau'] ?: 'Non renseigné') ?>
                            </div>
                        </div>

                        <div class="col-md-12">
                            <div class="info-label">
                                Utilisateur affecté
                            </div>

                            <div class="info-value">
                                <?= e($nomUtilisateur) ?>
                            </div>
                        </div>

                    </div>

                    <div class="mt-4">

                        <a href="../materiels/details.php?id=<?= (int)$composant['id_materiel'] ?>"
                           class="btn btn-outline-primary btn-sm">
                            Voir les détails du matériel
                        </a>

                    </div>

                </div>
            </div>

        </div>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>