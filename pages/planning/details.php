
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
    if (empty($date)) return '—';

    $ts = strtotime($date);

    return $ts !== false ? date('d/m/Y', $ts) : '—';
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
    $stmt = $pdo->prepare("
        SELECT
            p.id_planning,
            p.type_tache,
            p.frequence,
            p.prochaine_date,
            p.date_derniere,
            p.statut,
            p.observations,

            s.nom_service,
            s.localisation,
            s.numero_bureau,
            s.responsable AS responsable_service,

            m.id_materiel,
            m.numero_inventaire,
            m.type_materiel,
            m.marque,
            m.modele,
            m.etat AS etat_materiel,

            u.prenom_utilisateur,
            u.nom_utilisateur,
            u.role

        FROM planning_maintenance p

        INNER JOIN service s
            ON p.id_service = s.id_service

        LEFT JOIN materiel m
            ON p.id_materiel = m.id_materiel

        LEFT JOIN utilisateur u
            ON p.id_utilisateur = u.id_utilisateur

        WHERE p.id_planning = ?

        LIMIT 1
    ");

    $stmt->execute([$id]);

    $p = $stmt->fetch();

    if (!$p) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

} catch (PDOException $ex) {
    error_log('Erreur détails planning : ' . $ex->getMessage());

    http_response_code(500);
    die('Une erreur technique est survenue.');
}

// --------------------------------------------------
// LIBELLÉS ET COULEURS
// --------------------------------------------------

$libellesStatut = [
    'Planifie' => 'Planifié',
    'En_cours' => 'En cours',
    'Termine' => 'Terminé',
    'Suspendu' => 'Suspendu'
];

$couleursStatut = [
    'Planifie' => 'primary',
    'En_cours' => 'warning text-dark',
    'Termine' => 'success',
    'Suspendu' => 'secondary'
];

$libellesFrequence = [
    'Mensuelle' => 'Mensuelle',
    'Trimestrielle' => 'Trimestrielle',
    'Annuelle' => 'Annuelle'
];

$couleursFrequence = [
    'Mensuelle' => 'info text-dark',
    'Trimestrielle' => 'primary',
    'Annuelle' => 'dark'
];

$statut = $p['statut'] ?? 'Planifie';

$couleurStatut = $couleursStatut[$statut] ?? 'secondary';

$couleurFrequence = $couleursFrequence[$p['frequence']] ?? 'secondary';

$aujourdhui = date('Y-m-d');

$enRetard = (
    $p['prochaine_date'] < $aujourdhui
    && !in_array($statut, ['Termine', 'Suspendu'], true)
);

$nomTechnicien = trim(
    ($p['prenom_utilisateur'] ?? '') . ' ' .
    ($p['nom_utilisateur'] ?? '')
);

if ($nomTechnicien === '') {
    $nomTechnicien = 'Non attribué';
}

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Détails tâche #<?= (int)$p['id_planning'] ?> - DSIC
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

        .observations {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }
    </style>
</head>

<body>

<div class="container-fluid py-4 px-3 px-md-4">

    <!-- EN-TÊTE -->

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h3 class="mb-1">
                Tâche de maintenance #<?= (int)$p['id_planning'] ?>
            </h3>

            <p class="text-muted mb-0">
                <?= e($p['type_tache']) ?>
            </p>
        </div>

        <div class="d-flex gap-2 flex-wrap">

            <a href="liste.php"
               class="btn btn-outline-secondary btn-sm">
                ← Retour
            </a>

            <?php if ($peutGerer): ?>

                <a href="modifier.php?id=<?= (int)$p['id_planning'] ?>"
                   class="btn btn-primary btn-sm">
                    Modifier
                </a>

                <a href="supprimer.php?id=<?= (int)$p['id_planning'] ?>"
                   class="btn btn-danger btn-sm">
                    Supprimer
                </a>

            <?php endif; ?>

        </div>

    </div>

    <!-- MESSAGE DE SUCCÈS -->

    <?php if (isset($_GET['success']) && $_GET['success'] === 'modifie'): ?>

        <div class="alert alert-success alert-dismissible fade show">

            La tâche a été modifiée avec succès.

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <!-- ALERTE RETARD -->

    <?php if ($enRetard): ?>

        <div class="alert alert-danger">
            <strong>⚠ Maintenance en retard !</strong>

            La date prévue était le
            <?= e(dateFr($p['prochaine_date'])) ?>.

            Cette tâche n'est pas encore terminée.
        </div>

    <?php endif; ?>

    <div class="row g-4">

        <!-- COLONNE GAUCHE : TÂCHE -->

        <div class="col-lg-6">

            <!-- INFORMATIONS DE LA TÂCHE -->

            <div class="card mb-4">

                <div class="card-body">

                    <h5 class="section-title">
                        Informations de la tâche
                    </h5>

                    <div class="row g-3">

                        <div class="col-md-6">

                            <div class="info-label">
                                Type de tâche
                            </div>

                            <div class="info-value">
                                <?= e($p['type_tache']) ?>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">
                                Fréquence
                            </div>

                            <div>
                                <span class="badge bg-<?= e($couleurFrequence) ?> bg-opacity-10 border">
                                    <?= e($libellesFrequence[$p['frequence']] ?? $p['frequence']) ?>
                                </span>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">
                                Statut
                            </div>

                            <div>
                                <span class="badge bg-<?= e($couleurStatut) ?>">
                                    <?= e($libellesStatut[$statut] ?? $statut) ?>
                                </span>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">
                                Prochaine date prévue
                            </div>

                            <div class="info-value <?= $enRetard ? 'text-danger' : '' ?>">

                                <?= e(dateFr($p['prochaine_date'])) ?>

                                <?php if ($enRetard): ?>
                                    <br>
                                    <small class="text-danger fw-bold">
                                        ⚠ En retard
                                    </small>
                                <?php endif; ?>

                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">
                                Date de dernière maintenance
                            </div>

                            <div class="info-value">
                                <?= e(dateFr($p['date_derniere'])) ?>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

            <!-- OBSERVATIONS -->

            <div class="card">

                <div class="card-body">

                    <h5 class="section-title">
                        Observations
                    </h5>

                    <?php if (!empty($p['observations'])): ?>

                        <p class="mb-0 text-muted observations">
                            <?= nl2br(e($p['observations'])) ?>
                        </p>

                    <?php else: ?>

                        <p class="mb-0 text-muted">
                            Aucune observation enregistrée.
                        </p>

                    <?php endif; ?>

                </div>

            </div>

        </div>

        <!-- COLONNE DROITE : AFFECTATION -->

        <div class="col-lg-6">

            <div class="card h-100">

                <div class="card-body">

                    <h5 class="section-title">
                        Affectation
                    </h5>

                    <div class="row g-3">

                        <!-- SERVICE -->

                        <div class="col-12">

                            <div class="info-label">
                                Service concerné
                            </div>

                            <div class="info-value">
                                <?= e($p['nom_service']) ?>
                            </div>

                            <?php if (!empty($p['localisation']) || !empty($p['numero_bureau'])): ?>

                                <small class="text-muted">

                                    <?= e($p['localisation']) ?>

                                    <?= !empty($p['numero_bureau'])
                                        ? '(Bureau ' . e($p['numero_bureau']) . ')'
                                        : '' ?>

                                </small>

                            <?php endif; ?>

                        </div>

                        <!-- RESPONSABLE DU SERVICE -->

                        <div class="col-12">

                            <div class="info-label">
                                Responsable du service
                            </div>

                            <div class="info-value">
                                <?= e($p['responsable_service'] ?: 'Non renseigné') ?>
                            </div>

                        </div>

                        <!-- MATERIEL -->

                        <div class="col-12">

                            <div class="info-label">
                                Matériel concerné
                            </div>

                            <?php if ($p['id_materiel'] !== null): ?>

                                <div class="info-value">

                                    <a href="../materiels/details.php?id=<?= (int)$p['id_materiel'] ?>"
                                       class="text-decoration-none">

                                        <?= e($p['numero_inventaire'] ?: 'Matériel sans numéro d’inventaire') ?>

                                    </a>

                                </div>

                                <small class="text-muted">

                                    <?= e($p['type_materiel']) ?>

                                    <?= e($p['marque']) ?>

                                    <?= e($p['modele']) ?>

                                </small>

                                <div class="mt-2">

                                    <span class="text-muted small">
                                        État du matériel :
                                    </span>

                                    <span class="badge bg-secondary">
                                        <?= e($p['etat_materiel'] ?: 'Non renseigné') ?>
                                    </span>

                                </div>

                            <?php else: ?>

                                <div class="info-value text-muted">
                                    Maintenance générale
                                </div>

                                <small class="text-muted">
                                    Aucun matériel spécifique n'est associé.
                                </small>

                            <?php endif; ?>

                        </div>

                        <!-- TECHNICIEN RESPONSABLE -->

                        <div class="col-12">

                            <div class="info-label">
                                Technicien responsable
                            </div>

                            <div class="info-value">
                                <?= e($nomTechnicien) ?>
                            </div>

                            <?php if (!empty($p['role'])): ?>

                                <small class="text-muted">
                                    (<?= e($p['role']) ?>)
                                </small>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- ACTIONS BAS DE PAGE -->

    <div class="d-flex justify-content-between flex-wrap gap-2 mt-4">

        <a href="liste.php"
           class="btn btn-outline-secondary">
            ← Retour à la liste
        </a>

        <?php if ($peutGerer): ?>

            <a href="modifier.php?id=<?= (int)$p['id_planning'] ?>"
               class="btn btn-primary">
                Modifier cette tâche
            </a>

        <?php endif; ?>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>