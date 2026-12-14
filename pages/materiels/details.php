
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
    if (empty($date) || $date === '0000-00-00') {
        return 'Non renseignée';
    }

    $ts = strtotime($date);

    return $ts !== false
        ? date('d/m/Y', $ts)
        : 'Date invalide';
}

function afficherValeur($valeur) {
    return ($valeur !== null && trim((string)$valeur) !== '')
        ? e($valeur)
        : 'Non renseigné';
}

// --------------------------------------------------
// IDENTIFIANT DU MATERIEL
// --------------------------------------------------

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: liste.php?erreur=id_invalide');
    exit;
}

// --------------------------------------------------
// RECUPERATION DU MATERIEL
// --------------------------------------------------

try {
    $stmt = $pdo->prepare("
        SELECT
            m.*,
            s.nom_service,
            s.localisation,
            s.numero_bureau,
            s.responsable,
            f.nom_fournisseur,
            f.contact AS contact_fournisseur,
            f.email_fournisseur,
            f.adresse AS adresse_fournisseur,
            u.prenom_utilisateur,
            u.nom_utilisateur,
            u.email_utilisateur

        FROM materiel m

        LEFT JOIN service s
            ON m.id_service = s.id_service

        LEFT JOIN fournisseur f
            ON m.id_fournisseur = f.id_fournisseur

        LEFT JOIN utilisateur u
            ON m.id_utilisateur = u.id_utilisateur

        WHERE m.id_materiel = ?

        LIMIT 1
    ");

    $stmt->execute([$id]);
    $m = $stmt->fetch();

    if (!$m) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

} catch (PDOException $ex) {
    error_log('Erreur récupération matériel : ' . $ex->getMessage());

    http_response_code(500);
    die('Une erreur technique est survenue.');
}

// --------------------------------------------------
// INCIDENTS LIES
// --------------------------------------------------

$incidents = [];
$erreurIncidents = false;

try {
    $stmtInc = $pdo->prepare("
        SELECT
            id_incident,
            type_incident,
            statut,
            date_signalement

        FROM incident

        WHERE id_materiel = ?

        ORDER BY date_signalement DESC, id_incident DESC
    ");

    $stmtInc->execute([$id]);
    $incidents = $stmtInc->fetchAll();

} catch (PDOException $ex) {
    error_log('Erreur historique incidents matériel : ' . $ex->getMessage());
    $erreurIncidents = true;
}

// --------------------------------------------------
// INTERVENTIONS LIEES
// --------------------------------------------------

$interventions = [];
$erreurInterventions = false;

try {
    $stmtInt = $pdo->prepare("
        SELECT
            i.id_intervention,
            i.type_intervention,
            i.statut,
            i.priorite,
            i.date_intervention,
            i.date_fin,
            i.description,
            u.prenom_utilisateur,
            u.nom_utilisateur

        FROM intervention i

        LEFT JOIN utilisateur u
            ON i.id_utilisateur = u.id_utilisateur

        WHERE i.id_materiel = ?

        ORDER BY i.date_intervention DESC, i.id_intervention DESC
    ");

    $stmtInt->execute([$id]);
    $interventions = $stmtInt->fetchAll();

} catch (PDOException $ex) {
    error_log('Erreur historique interventions matériel : ' . $ex->getMessage());
    $erreurInterventions = true;
}

// --------------------------------------------------
// DROITS ET LIBELLES
// --------------------------------------------------

$peutGerer = in_array(
    $_SESSION['user_role'] ?? '',
    ['Admin', 'Technicien'],
    true
);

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

$couleur = $couleursEtats[$m['etat']] ?? 'secondary';
$etatLabel = $libellesEtats[$m['etat']] ?? $m['etat'];

$libellesIncidents = [
    'Signale' => 'Signalé',
    'En_cours' => 'En cours',
    'Resolu' => 'Résolu',
    'Cloture' => 'Clôturé'
];

$libellesInterventions = [
    'En_cours' => 'En cours',
    'Planifie' => 'Planifiée',
    'Termine' => 'Terminée'
];

$couleursInterventions = [
    'En_cours' => 'primary',
    'Planifie' => 'warning text-dark',
    'Termine' => 'success'
];

$libellesPriorites = [
    'Basse' => 'Basse',
    'Moyenne' => 'Moyenne',
    'Haute' => 'Haute',
    'Critique' => 'Critique'
];

$libellesTypesIntervention = [
    'Corrective' => 'Corrective',
    'Preventive' => 'Préventive'
];

$nomUtilisateur = trim(
    ($m['prenom_utilisateur'] ?? '') . ' ' .
    ($m['nom_utilisateur'] ?? '')
);

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Détails matériel - DSIC</title>

    <link rel="stylesheet"
          href="../../assets/bootstrap/css/bootstrap.min.css">

    <style>
        body {
            background-color: #f5f7fa;
        }

        .page-container {
            max-width: 1450px;
            margin: auto;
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
            font-weight: 500;
            overflow-wrap: anywhere;
        }

        .card-header {
            border-bottom: 1px solid #edf0f2;
            border-radius: 12px 12px 0 0 !important;
        }

        .list-group-item {
            border-left: 0;
            border-right: 0;
        }

        .badge {
            font-size: 0.75rem;
            padding: 7px 10px;
        }

        .historique-description {
            overflow-wrap: anywhere;
            cursor: help;
        }
    </style>

</head>

<body>

<div class="container-fluid page-container py-4 px-4">

    <!-- EN-TETE -->

    <div class="d-flex justify-content-between align-items-center
                flex-wrap gap-2 mb-4">

        <div>

            <h3 class="mb-1">
                Matériel #<?= (int)$m['id_materiel'] ?>
            </h3>

            <div class="text-muted">
                <?= afficherValeur($m['type_materiel']) ?>
                -
                <?= e(
                    trim(
                        ($m['marque'] ?? '') . ' ' .
                        ($m['modele'] ?? '')
                    ) ?: 'Marque et modèle non renseignés'
                ) ?>
            </div>

        </div>

        <div class="d-flex gap-2 flex-wrap">

            <a href="liste.php"
               class="btn btn-outline-secondary">
                ← Retour
            </a>

            <?php if ($peutGerer): ?>

                <a href="modifier.php?id=<?= (int)$id ?>"
                   class="btn btn-primary">
                    Modifier
                </a>

                <a href="supprimer.php?id=<?= (int)$id ?>"
                   class="btn btn-danger">
                    Supprimer
                </a>

            <?php endif; ?>

        </div>

    </div>

    <div class="row g-4">

        <!-- ==========================================
             COLONNE GAUCHE
        =========================================== -->

        <div class="col-lg-8">

            <!-- IDENTIFICATION -->

            <div class="card mb-4">

                <div class="card-header bg-white py-3">
                    <strong>Identification</strong>
                </div>

                <div class="card-body">

                    <div class="row g-3">

                        <div class="col-md-6">

                            <div class="info-label">Type</div>

                            <div class="info-value">
                                <?= afficherValeur($m['type_materiel']) ?>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">État</div>

                            <div class="info-value">
                                <span class="badge bg-<?= e($couleur) ?>">
                                    <?= e($etatLabel) ?>
                                </span>
                            </div>

                        </div>

                        <div class="col-md-4">

                            <div class="info-label">Marque</div>

                            <div class="info-value">
                                <?= afficherValeur($m['marque']) ?>
                            </div>

                        </div>

                        <div class="col-md-4">

                            <div class="info-label">Modèle</div>

                            <div class="info-value">
                                <?= afficherValeur($m['modele']) ?>
                            </div>

                        </div>

                        <div class="col-md-4">

                            <div class="info-label">N° Inventaire</div>

                            <div class="info-value fw-bold">
                                <?= afficherValeur($m['numero_inventaire']) ?>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">N° Série</div>

                            <div class="info-value">
                                <?= afficherValeur($m['numero_serie']) ?>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">QR Code</div>

                            <div class="info-value">
                                <?= afficherValeur($m['qr_code']) ?>
                            </div>

                        </div>

                    </div>

                </div>
            </div>

            <!-- SYSTEME ET SECURITE -->

            <div class="card mb-4">

                <div class="card-header bg-white py-3">
                    <strong>Système et sécurité</strong>
                </div>

                <div class="card-body">

                    <div class="row g-3">

                        <div class="col-md-6">

                            <div class="info-label">
                                Système d'exploitation
                            </div>

                            <div class="info-value">
                                <?= afficherValeur($m['systeme_exploitation']) ?>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">Antivirus</div>

                            <div class="info-value">
                                <?= afficherValeur($m['antivirus']) ?>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">Dernière MAJ OS</div>

                            <div class="info-value">
                                <?= dateFr($m['date_maj_os']) ?>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">
                                Dernière MAJ antivirus
                            </div>

                            <div class="info-value">
                                <?= dateFr($m['date_maj_antivirus']) ?>
                            </div>

                        </div>

                    </div>

                </div>
            </div>

            <!-- INCIDENTS LIES -->

            <div class="card mb-4">

                <div class="card-header bg-white py-3
                            d-flex justify-content-between
                            align-items-center">

                    <strong>Incidents liés</strong>

                    <span class="badge bg-secondary">
                        <?= count($incidents) ?>
                    </span>

                </div>

                <div class="card-body">

                    <?php if ($erreurIncidents): ?>

                        <div class="alert alert-warning mb-0">
                            Impossible de charger les incidents liés à ce matériel.
                        </div>

                    <?php elseif (empty($incidents)): ?>

                        <p class="text-muted mb-0">
                            Aucun incident lié à ce matériel.
                        </p>

                    <?php else: ?>

                        <div class="list-group list-group-flush">

                            <?php foreach ($incidents as $inc): ?>

                                <div class="list-group-item px-0
                                            d-flex justify-content-between
                                            align-items-center flex-wrap gap-2">

                                    <div>

                                        <a href="../incidents/details.php?id=<?= (int)$inc['id_incident'] ?>"
                                           class="text-decoration-none fw-semibold">

                                            #<?= (int)$inc['id_incident'] ?>
                                            -
                                            <?= afficherValeur($inc['type_incident']) ?>

                                        </a>

                                        <div class="small text-muted mt-1">
                                            Signalé le
                                            <?= dateFr($inc['date_signalement']) ?>
                                        </div>

                                    </div>

                                    <?php
                                    $statutIncident = $inc['statut'] ?? '';
                                    ?>

                                    <span class="badge bg-secondary">
                                        <?= e(
                                            $libellesIncidents[$statutIncident]
                                            ?? $statutIncident
                                        ) ?>
                                    </span>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </div>
            </div>

            <!-- INTERVENTIONS LIEES -->

            <div class="card mb-4">

                <div class="card-header bg-white py-3
                            d-flex justify-content-between
                            align-items-center">

                    <strong>Interventions liées</strong>

                    <span class="badge bg-secondary">
                        <?= count($interventions) ?>
                    </span>

                </div>

                <div class="card-body">

                    <?php if ($erreurInterventions): ?>

                        <div class="alert alert-warning mb-0">
                            Impossible de charger les interventions liées à ce matériel.
                        </div>

                    <?php elseif (empty($interventions)): ?>

                        <p class="text-muted mb-0">
                            Aucune intervention liée à ce matériel.
                        </p>

                    <?php else: ?>

                        <div class="list-group list-group-flush">

                            <?php foreach ($interventions as $int): ?>

                                <?php
                                $statutInt = $int['statut'] ?? '';
                                $typeInt = $int['type_intervention'] ?? '';
                                $desc = $int['description'] ?? '';

                                // Troncature sans casser les caractères accentués
                                $descAffichee = $desc;

                                if (
                                    $desc !== '' &&
                                    function_exists('mb_strimwidth')
                                ) {
                                    $descAffichee = mb_strimwidth(
                                        $desc,
                                        0,
                                        150,
                                        '...',
                                        'UTF-8'
                                    );
                                }

                                $nomTechnicien = trim(
                                    ($int['prenom_utilisateur'] ?? '') . ' ' .
                                    ($int['nom_utilisateur'] ?? '')
                                );
                                ?>

                                <div class="list-group-item px-0">

                                    <div class="d-flex justify-content-between
                                                align-items-center flex-wrap gap-2">

                                        <div>

                                            <?php if ($peutGerer): ?>

                                                <a href="../interventions/details.php?id=<?= (int)$int['id_intervention'] ?>"
                                                   class="text-decoration-none fw-semibold">

                                                    #<?= (int)$int['id_intervention'] ?>
                                                    -
                                                    <?= e(
                                                        $libellesTypesIntervention[$typeInt]
                                                        ?? $typeInt
                                                    ) ?>

                                                </a>

                                            <?php else: ?>

                                                <span class="fw-semibold">

                                                    #<?= (int)$int['id_intervention'] ?>
                                                    -
                                                    <?= e(
                                                        $libellesTypesIntervention[$typeInt]
                                                        ?? $typeInt
                                                    ) ?>

                                                </span>

                                            <?php endif; ?>

                                            <div class="small text-muted mt-1">
                                                <?= dateFr($int['date_intervention']) ?>
                                            </div>

                                        </div>

                                        <span class="badge bg-<?=
                                            e(
                                                $couleursInterventions[$statutInt]
                                                ?? 'secondary'
                                            )
                                        ?>">
                                            <?= e(
                                                $libellesInterventions[$statutInt]
                                                ?? $statutInt
                                            ) ?>
                                        </span>

                                    </div>

                                    <div class="small mt-2">

                                        <strong>Priorité :</strong>

                                        <?= e(
                                            $libellesPriorites[$int['priorite']]
                                            ?? ($int['priorite'] ?? 'Non renseignée')
                                        ) ?>

                                        <span class="text-muted ms-2">
                                            | Technicien :
                                            <?= e(
                                                $nomTechnicien
                                                ?: 'Non renseigné'
                                            ) ?>
                                        </span>

                                    </div>

                                    <?php if ($desc !== ''): ?>

                                        <div class="small text-muted mt-2
                                                    historique-description"
                                             title="<?= e($desc) ?>">

                                            <?= e($descAffichee) ?>

                                        </div>

                                    <?php endif; ?>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </div>
            </div>

            <!-- OBSERVATIONS -->

            <?php if (!empty($m['observations'])): ?>

                <div class="card mb-4">

                    <div class="card-header bg-white py-3">
                        <strong>Observations</strong>
                    </div>

                    <div class="card-body">

                        <p class="mb-0"
                           style="white-space: pre-wrap;"><?= e($m['observations']) ?></p>

                    </div>

                </div>

            <?php endif; ?>

        </div>

        <!-- ==========================================
             COLONNE DROITE
        =========================================== -->

        <div class="col-lg-4">

            <!-- AFFECTATION -->

            <div class="card mb-4">

                <div class="card-header bg-white py-3">
                    <strong>Affectation</strong>
                </div>

                <div class="card-body">

                    <div class="mb-3">

                        <div class="info-label">Service</div>

                        <div class="info-value">
                            <?= afficherValeur($m['nom_service']) ?>
                        </div>

                    </div>

                    <div class="mb-3">

                        <div class="info-label">Localisation</div>

                        <div class="info-value">
                            <?= afficherValeur($m['localisation']) ?>
                        </div>

                    </div>

                    <div class="mb-3">

                        <div class="info-label">Numéro de bureau</div>

                        <div class="info-value">
                            <?= afficherValeur($m['numero_bureau']) ?>
                        </div>

                    </div>

                    <div class="mb-3">

                        <div class="info-label">
                            Responsable du service
                        </div>

                        <div class="info-value">
                            <?= afficherValeur($m['responsable']) ?>
                        </div>

                    </div>

                    <hr>

                    <div class="mb-3">

                        <div class="info-label">Utilisateur affecté</div>

                        <div class="info-value">
                            <?= e(
                                $nomUtilisateur
                                ?: 'Aucun utilisateur affecté'
                            ) ?>
                        </div>

                    </div>

                    <div>

                        <div class="info-label">E-mail utilisateur</div>

                        <div class="info-value">
                            <?= afficherValeur($m['email_utilisateur']) ?>
                        </div>

                    </div>

                </div>
            </div>

            <!-- FOURNISSEUR -->

            <div class="card mb-4">

                <div class="card-header bg-white py-3">
                    <strong>Fournisseur</strong>
                </div>

                <div class="card-body">

                    <div class="mb-3">

                        <div class="info-label">Nom</div>

                        <div class="info-value">
                            <?= afficherValeur($m['nom_fournisseur']) ?>
                        </div>

                    </div>

                    <div class="mb-3">

                        <div class="info-label">Contact</div>

                        <div class="info-value">
                            <?= afficherValeur($m['contact_fournisseur']) ?>
                        </div>

                    </div>

                    <div class="mb-3">

                        <div class="info-label">E-mail</div>

                        <div class="info-value">
                            <?= afficherValeur($m['email_fournisseur']) ?>
                        </div>

                    </div>

                    <div>

                        <div class="info-label">Adresse</div>

                        <div class="info-value">
                            <?= afficherValeur($m['adresse_fournisseur']) ?>
                        </div>

                    </div>

                </div>
            </div>

            <!-- DATES CLES -->

            <div class="card mb-4">

                <div class="card-header bg-white py-3">
                    <strong>Dates clés</strong>
                </div>

                <div class="card-body">

                    <div class="mb-3">

                        <div class="info-label">Date d'acquisition</div>

                        <div class="info-value">
                            <?= dateFr($m['date_acquisition']) ?>
                        </div>

                    </div>

                    <div>

                        <div class="info-label">Fin de garantie</div>

                        <div class="info-value">
                            <?= dateFr($m['date_fin_garantie']) ?>
                        </div>

                    </div>

                </div>
            </div>

        </div>

    </div>

    <!-- PIED DE PAGE -->

    <div class="d-flex justify-content-end gap-2 flex-wrap mb-4">

        <a href="liste.php"
           class="btn btn-outline-secondary">
            Retour à la liste
        </a>

        <?php if ($peutGerer): ?>

            <a href="modifier.php?id=<?= (int)$id ?>"
               class="btn btn-primary">
                Modifier le matériel
            </a>

        <?php endif; ?>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>