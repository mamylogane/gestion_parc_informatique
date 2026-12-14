
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin']);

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

    return $ts !== false ? date('d/m/Y à H:i', $ts) : '—';
}

function initiales($prenom, $nom) {
    if (function_exists('mb_substr') && function_exists('mb_strtoupper')) {
        return mb_strtoupper(
            mb_substr($prenom, 0, 1, 'UTF-8') .
            mb_substr($nom, 0, 1, 'UTF-8'),
            'UTF-8'
        );
    }

    return strtoupper(
        substr($prenom, 0, 1) .
        substr($nom, 0, 1)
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

// --------------------------------------------------
// CHARGEMENT DE L'UTILISATEUR
// --------------------------------------------------

try {

    $stmt = $pdo->prepare("
        SELECT
            u.id_utilisateur,
            u.nom_utilisateur,
            u.prenom_utilisateur,
            u.role,
            u.email_utilisateur,
            u.date_creation,
            s.id_service,
            s.nom_service,
            s.localisation,
            s.numero_bureau,
            s.responsable
        FROM utilisateur u
        INNER JOIN service s
            ON u.id_service = s.id_service
        WHERE u.id_utilisateur = :id
        LIMIT 1
    ");

    $stmt->execute([
        ':id' => $id
    ]);

    $u = $stmt->fetch();

    if (!$u) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

} catch (PDOException $ex) {

    error_log('Erreur détails utilisateur : ' . $ex->getMessage());

    http_response_code(500);
    die('Une erreur technique est survenue.');
}

// --------------------------------------------------
// CHARGEMENT DES MATÉRIELS ASSOCIÉS
// --------------------------------------------------

$materiels = [];
$erreurMateriels = false;

try {

    $stmtMateriels = $pdo->prepare("
        SELECT
            m.id_materiel,
            m.numero_inventaire,
            m.type_materiel,
            m.marque,
            m.modele,
            m.etat,
            s.nom_service
        FROM materiel m
        LEFT JOIN service s
            ON m.id_service = s.id_service
        WHERE m.id_utilisateur = :id
        ORDER BY m.id_materiel DESC
    ");

    $stmtMateriels->execute([
        ':id' => $id
    ]);

    $materiels = $stmtMateriels->fetchAll();

} catch (PDOException $ex) {

    error_log('Erreur matériels utilisateur : ' . $ex->getMessage());

    $erreurMateriels = true;
}

// --------------------------------------------------
// VARIABLES D'AFFICHAGE
// --------------------------------------------------

$estMoi = (
    (int)$u['id_utilisateur'] ===
    (int)($_SESSION['user_id'] ?? 0)
);

$couleursRole = [
    'Admin' => 'danger',
    'Technicien' => 'primary',
    'Agent' => 'success'
];

$libellesRole = [
    'Admin' => 'Administrateur',
    'Technicien' => 'Technicien',
    'Agent' => 'Agent'
];

$couleurRole = $couleursRole[$u['role']] ?? 'secondary';
$libelleRole = $libellesRole[$u['role']] ?? $u['role'];

$initialesUtilisateur = initiales(
    $u['prenom_utilisateur'],
    $u['nom_utilisateur']
);

$couleursEtats = [
    'Fonctionnel' => 'success',
    'A_reparer' => 'warning',
    'Hors_service' => 'danger'
];

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Profil de <?= e($u['prenom_utilisateur']) ?>
        <?= e($u['nom_utilisateur']) ?> - DSIC
    </title>

    <link rel="stylesheet"
          href="../../assets/bootstrap/css/bootstrap.min.css">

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

        .section-title {
            font-size: 15px;
            font-weight: 700;
            color: #344767;
            border-bottom: 1px solid #e9ecef;
            padding-bottom: 8px;
            margin-bottom: 18px;
        }

        .avatar-large {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: #e9ecef;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            font-weight: 700;
            color: #495057;
            margin: 0 auto 15px;
        }

        .table th {
            white-space: nowrap;
            font-size: 13px;
            color: #667085;
        }

        .table td {
            vertical-align: middle;
        }

    </style>

</head>

<body>

<div class="container-fluid py-4 px-3 px-md-4">

    <!-- EN-TÊTE -->

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>

            <h3 class="mb-1">
                Fiche utilisateur
            </h3>

            <p class="text-muted mb-0">

                <?= e($u['prenom_utilisateur']) ?>
                <?= e($u['nom_utilisateur']) ?>

                <span class="badge bg-<?= e($couleurRole) ?> ms-2">
                    <?= e($libelleRole) ?>
                </span>

                <?php if ($estMoi): ?>

                    <span class="badge bg-info text-dark ms-2">
                        (Vous)
                    </span>

                <?php endif; ?>

            </p>

        </div>

        <div class="d-flex gap-2 flex-wrap">

            <a href="liste.php"
               class="btn btn-outline-secondary btn-sm">

                ← Retour

            </a>

            <a href="modifier.php?id=<?= (int)$u['id_utilisateur'] ?>"
               class="btn btn-primary btn-sm">

                Modifier

            </a>

            <?php if (!$estMoi): ?>

                <a href="supprimer.php?id=<?= (int)$u['id_utilisateur'] ?>"
                   class="btn btn-danger btn-sm">

                    Supprimer

                </a>

            <?php endif; ?>

        </div>

    </div>

    <!-- MESSAGE DE SUCCÈS -->

    <?php if (isset($_GET['success']) && $_GET['success'] === 'modifie'): ?>

        <div class="alert alert-success alert-dismissible fade show">

            L'utilisateur a été modifié avec succès.

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <div class="row g-4">

        <!-- COLONNE GAUCHE : PROFIL -->

        <div class="col-lg-5">

            <div class="card mb-4">

                <div class="card-body text-center pt-4">

                    <div class="avatar-large">
                        <?= e($initialesUtilisateur) ?>
                    </div>

                    <h4 class="fw-bold mb-1">

                        <?= e($u['prenom_utilisateur']) ?>
                        <?= e($u['nom_utilisateur']) ?>

                    </h4>

                    <p class="text-muted mb-3">
                        <?= e($libelleRole) ?>
                    </p>

                    <a href="mailto:<?= e($u['email_utilisateur']) ?>"
                       class="btn btn-outline-primary btn-sm">

                        ✉️ Contacter par email

                    </a>

                </div>

            </div>

            <!-- INFORMATIONS DU COMPTE -->

            <div class="card">

                <div class="card-body">

                    <h5 class="section-title">
                        Informations du compte
                    </h5>

                    <div class="row g-3">

                        <div class="col-12">

                            <div class="info-label">
                                Identifiant utilisateur
                            </div>

                            <div class="info-value">
                                #<?= (int)$u['id_utilisateur'] ?>
                            </div>

                        </div>

                        <div class="col-12">

                            <div class="info-label">
                                Adresse email
                            </div>

                            <div class="info-value">
                                <?= e($u['email_utilisateur']) ?>
                            </div>

                        </div>

                        <div class="col-12">

                            <div class="info-label">
                                Date de création du compte
                            </div>

                            <div class="info-value">
                                <?= e(dateFr($u['date_creation'])) ?>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

        <!-- COLONNE DROITE : SERVICE -->

        <div class="col-lg-7">

            <div class="card h-100">

                <div class="card-body">

                    <h5 class="section-title">
                        Affectation professionnelle
                    </h5>

                    <div class="row g-3">

                        <div class="col-12">

                            <div class="info-label">
                                Service d'affectation
                            </div>

                            <div class="info-value">
                                <?= e($u['nom_service']) ?>
                            </div>

                        </div>

                        <?php if (!empty($u['localisation'])): ?>

                            <div class="col-md-6">

                                <div class="info-label">
                                    Localisation
                                </div>

                                <div class="info-value">
                                    <?= e($u['localisation']) ?>
                                </div>

                            </div>

                        <?php endif; ?>

                        <?php if (!empty($u['numero_bureau'])): ?>

                            <div class="col-md-6">

                                <div class="info-label">
                                    Numéro de bureau
                                </div>

                                <div class="info-value">
                                    <?= e($u['numero_bureau']) ?>
                                </div>

                            </div>

                        <?php endif; ?>

                        <?php if (!empty($u['responsable'])): ?>

                            <div class="col-12">

                                <div class="info-label">
                                    Responsable du service
                                </div>

                                <div class="info-value">
                                    <?= e($u['responsable']) ?>
                                </div>

                            </div>

                        <?php endif; ?>

                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- MATÉRIELS ASSOCIÉS -->

    <div class="card mt-4">

        <div class="card-body p-0">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 p-3 border-bottom">

                <h5 class="section-title mb-0 border-0 pb-0">
                    Matériels associés
                </h5>

                <?php if (!$erreurMateriels): ?>

                    <span class="badge bg-primary">
                        <?= count($materiels) ?> matériel(s)
                    </span>

                <?php endif; ?>

            </div>

            <?php if ($erreurMateriels): ?>

                <div class="alert alert-danger m-3 mb-0">

                    Impossible de charger les matériels associés.

                </div>

            <?php elseif (empty($materiels)): ?>

                <div class="text-center py-4">

                    <p class="text-muted mb-0">

                        Aucun matériel n'est actuellement associé à cet utilisateur.

                    </p>

                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover mb-0">

                        <thead class="table-light">

                            <tr>

                                <th class="ps-3">N° inventaire</th>
                                <th>Type</th>
                                <th>Marque / Modèle</th>
                                <th>Service</th>
                                <th>État</th>
                                <th class="text-center">Action</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($materiels as $m): ?>

                                <?php
                                $couleurEtat = $couleursEtats[$m['etat']] ?? 'secondary';

                                $marqueModele = trim(
                                    ($m['marque'] ?? '') . ' ' .
                                    ($m['modele'] ?? '')
                                );
                                ?>

                                <tr>

                                    <td class="ps-3">

                                        <?= e($m['numero_inventaire'] ?: '—') ?>

                                    </td>

                                    <td>
                                        <?= e($m['type_materiel']) ?>
                                    </td>

                                    <td>
                                        <?= e($marqueModele ?: '—') ?>
                                    </td>

                                    <td>
                                        <?= e($m['nom_service'] ?: 'Non affecté') ?>
                                    </td>

                                    <td>

                                        <span class="badge bg-<?= e($couleurEtat) ?>">

                                            <?= e(str_replace('_', ' ', $m['etat'])) ?>

                                        </span>

                                    </td>

                                    <td class="text-center">

                                        <a href="../materiels/details.php?id=<?= (int)$m['id_materiel'] ?>"
                                           class="btn btn-sm btn-outline-primary">

                                            Détails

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

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>