
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien']);

date_default_timezone_set('Indian/Antananarivo');

// --------------------------------------------------
// FONCTIONS
// --------------------------------------------------

function e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function dateFr($date) {
    if (empty($date)) {
        return 'Non renseignée';
    }

    $timestamp = strtotime($date);

    return $timestamp !== false
        ? date('d/m/Y à H:i', $timestamp)
        : 'Date invalide';
}

function postString($key) {
    return isset($_POST[$key]) && is_string($_POST[$key])
        ? trim($_POST[$key])
        : '';
}

function dateValide($date) {
    if ($date === '') {
        return null;
    }

    $objet = DateTime::createFromFormat('!Y-m-d\TH:i', $date);
    $erreurs = DateTime::getLastErrors();

    if (
        !$objet ||
        ($erreurs !== false &&
            ($erreurs['warning_count'] > 0 || $erreurs['error_count'] > 0)) ||
        $objet->format('Y-m-d\TH:i') !== $date
    ) {
        return null;
    }

    return $objet;
}

// --------------------------------------------------
// VERIFICATION DE L'IDENTIFIANT
// --------------------------------------------------

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header('Location: liste.php?erreur=id_invalide');
    exit;
}

// --------------------------------------------------
// JETON CSRF
// --------------------------------------------------

if (empty($_SESSION['csrf_intervention_details'])) {
    $_SESSION['csrf_intervention_details'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_intervention_details'];

// --------------------------------------------------
// RECUPERATION DE L'INTERVENTION
// --------------------------------------------------

try {
    $sql = "
        SELECT
            i.*,
            s.nom_service,
            m.type_materiel,
            m.marque,
            m.modele,
            m.numero_inventaire,
            u.nom_utilisateur,
            u.prenom_utilisateur,
            u.role,
            inc.id_incident AS incident_id,
            inc.type_incident AS incident_type
        FROM intervention i
        LEFT JOIN service s
            ON i.id_service = s.id_service
        LEFT JOIN materiel m
            ON i.id_materiel = m.id_materiel
        LEFT JOIN utilisateur u
            ON i.id_utilisateur = u.id_utilisateur
        LEFT JOIN incident inc
            ON i.id_incident = inc.id_incident
        WHERE i.id_intervention = :id
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['id' => $id]);
    $intervention = $stmt->fetch();

} catch (PDOException $e) {
    error_log("Erreur récupération intervention : " . $e->getMessage());
    http_response_code(500);
    die("Une erreur technique est survenue. Veuillez contacter l'administrateur.");
}

if (!$intervention) {
    header('Location: liste.php?erreur=introuvable');
    exit;
}

// --------------------------------------------------
// VALEURS DU FORMULAIRE
// --------------------------------------------------

$nouveau_statut = $intervention['statut'];

$nouvelle_date_fin = !empty($intervention['date_fin'])
    ? date('Y-m-d\TH:i', strtotime($intervention['date_fin']))
    : '';

$nouveau_diagnostic = $intervention['diagnostic'] ?? '';
$nouvelle_solution = $intervention['solution'] ?? '';

$erreurs = [];
$message = '';

// --------------------------------------------------
// TRAITEMENT DU FORMULAIRE
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $tokenRecu = postString('csrf_token');

    if (
        $tokenRecu === '' ||
        !hash_equals($csrfToken, $tokenRecu)
    ) {
        $erreurs[] = "Le formulaire a expiré. Veuillez réessayer.";
    }

    $nouveau_statut = postString('statut');
    $nouvelle_date_fin = postString('date_fin');
    $nouveau_diagnostic = postString('diagnostic');
    $nouvelle_solution = postString('solution');

    $statutsAutorises = [
        'En_cours',
        'Planifie',
        'Termine'
    ];

    if (!in_array($nouveau_statut, $statutsAutorises, true)) {
        $erreurs[] = "Le statut sélectionné est invalide.";
    }

    // Vérification de la date de début enregistrée
    try {
        $dateDebut = new DateTime($intervention['date_intervention']);
    } catch (Exception $e) {
        $dateDebut = null;
        $erreurs[] = "La date de début enregistrée est invalide.";
    }

    $dateFin = null;

    // Une intervention en cours ne doit pas avoir de date de fin
    if (
        $nouveau_statut === 'En_cours' &&
        $nouvelle_date_fin !== ''
    ) {
        $erreurs[] = "Une intervention en cours ne peut pas avoir de date de fin.";
    }

    // Vérification de la date de fin si elle est renseignée
    if (
        $nouvelle_date_fin !== '' &&
        $nouveau_statut !== 'En_cours'
    ) {
        $dateFin = dateValide($nouvelle_date_fin);

        if (!$dateFin) {
            $erreurs[] = "La date de fin est invalide.";
        } elseif (
            $dateDebut &&
            $dateFin->getTimestamp() < $dateDebut->getTimestamp()
        ) {
            $erreurs[] = "La date de fin ne peut pas être antérieure à la date de début.";
        }
    }

    // Date obligatoire pour une intervention terminée
    if (
        $nouveau_statut === 'Termine' &&
        !$dateFin
    ) {
        $erreurs[] = "La date de fin est obligatoire pour une intervention terminée.";
    }

    // Solution obligatoire pour une intervention terminée
    if (
        $nouveau_statut === 'Termine' &&
        $nouvelle_solution === ''
    ) {
        $erreurs[] = "La solution est obligatoire pour terminer une intervention.";
    }

    // Vérification de la longueur du diagnostic et de la solution
    $longueurDiagnostic = function_exists('mb_strlen')
        ? mb_strlen($nouveau_diagnostic, 'UTF-8')
        : strlen($nouveau_diagnostic);

    $longueurSolution = function_exists('mb_strlen')
        ? mb_strlen($nouvelle_solution, 'UTF-8')
        : strlen($nouvelle_solution);

    if ($longueurDiagnostic > 10000) {
        $erreurs[] = "Le diagnostic ne doit pas dépasser 10 000 caractères.";
    }

    if ($longueurSolution > 10000) {
        $erreurs[] = "La solution ne doit pas dépasser 10 000 caractères.";
    }

    // --------------------------------------------------
    // ENREGISTREMENT
    // --------------------------------------------------

    if (empty($erreurs)) {

        $dateFinSql = $dateFin
            ? $dateFin->format('Y-m-d H:i:s')
            : null;

        try {
            $update = $pdo->prepare("
                UPDATE intervention
                SET
                    statut = :statut,
                    date_fin = :date_fin,
                    diagnostic = :diagnostic,
                    solution = :solution
                WHERE id_intervention = :id
            ");

            $update->execute([
                'statut' => $nouveau_statut,
                'date_fin' => $dateFinSql,
                'diagnostic' => $nouveau_diagnostic !== ''
                    ? $nouveau_diagnostic
                    : null,
                'solution' => $nouvelle_solution !== ''
                    ? $nouvelle_solution
                    : null,
                'id' => $id
            ]);

            // Renouvellement du jeton CSRF
            $_SESSION['csrf_intervention_details'] = bin2hex(random_bytes(32));

            header('Location: details.php?id=' . $id . '&success=modifie');
            exit;

        } catch (PDOException $e) {
            error_log("Erreur mise à jour intervention : " . $e->getMessage());

            $erreurs[] = "Une erreur est survenue lors de la mise à jour de l'intervention.";
        }
    }
}

// --------------------------------------------------
// MESSAGE DE SUCCES
// --------------------------------------------------

if (isset($_GET['success']) && $_GET['success'] === 'modifie') {
    $message = "Les informations de l'intervention ont été mises à jour avec succès.";

    // Actualiser les informations après modification
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['id' => $id]);
    $intervention = $stmt->fetch();
}

// --------------------------------------------------
// AFFICHAGE DES BADGES
// --------------------------------------------------

function classeStatut($statut) {
    return match ($statut) {
        'En_cours' => 'warning',
        'Planifie' => 'info',
        'Termine' => 'success',
        default => 'secondary'
    };
}

function libelleStatut($statut) {
    return match ($statut) {
        'En_cours' => 'En cours',
        'Planifie' => 'Planifiée',
        'Termine' => 'Terminée',
        default => $statut
    };
}

function classePriorite($priorite) {
    return match ($priorite) {
        'Basse' => 'success',
        'Moyenne' => 'info',
        'Haute' => 'warning',
        'Critique' => 'danger',
        default => 'secondary'
    };
}

function classeType($type) {
    return match ($type) {
        'Corrective' => 'warning',
        'Preventive' => 'primary',
        default => 'secondary'
    };
}

// Date de début au format attendu par datetime-local
$dateDebutForm = date(
    'Y-m-d\TH:i',
    strtotime($intervention['date_intervention'])
);

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Détails de l'intervention</title>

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

        .card-header {
            background: #fff;
            font-weight: 600;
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

        .description-box {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .section-title {
            font-weight: 600;
            margin-bottom: 15px;
        }
    </style>
</head>

<body>

<div class="container-fluid py-4 px-3 px-md-4">

    <!-- EN-TETE -->

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">

        <div>
            <h3 class="mb-1">Détails de l'intervention</h3>
            <div class="text-muted">
                Intervention N° <?= e($intervention['id_intervention']) ?>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <a href="liste.php" class="btn btn-outline-secondary">
                Retour à la liste
            </a>

            <a href="modifier.php?id=<?= (int)$id ?>" class="btn btn-primary">
                Modifier
            </a>
        </div>

    </div>

    <!-- MESSAGES -->

    <?php if ($message !== ''): ?>
        <div class="alert alert-success">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($erreurs)): ?>
        <div class="alert alert-danger">
            <strong>Veuillez corriger les erreurs suivantes :</strong>
            <ul class="mb-0 mt-2">
                <?php foreach ($erreurs as $erreur): ?>
                    <li><?= e($erreur) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- COLONNE GAUCHE -->

        <div class="col-lg-7">

            <!-- INFORMATIONS GENERALES -->

            <div class="card mb-4">

                <div class="card-header py-3">
                    Informations générales
                </div>

                <div class="card-body">

                    <div class="row g-3">

                        <div class="col-md-6">
                            <div class="info-label">Statut</div>
                            <div class="info-value">
                                <span class="badge bg-<?= e(classeStatut($intervention['statut'])) ?>">
                                    <?= e(libelleStatut($intervention['statut'])) ?>
                                </span>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="info-label">Priorité</div>
                            <div class="info-value">
                                <span class="badge bg-<?= e(classePriorite($intervention['priorite'])) ?>">
                                    <?= e($intervention['priorite']) ?>
                                </span>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="info-label">Type d'intervention</div>
                            <div class="info-value">
                                <span class="badge bg-<?= e(classeType($intervention['type_intervention'])) ?>">
                                    <?= e($intervention['type_intervention']) ?>
                                </span>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="info-label">Date de début</div>
                            <div class="info-value">
                                <?= e(dateFr($intervention['date_intervention'])) ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="info-label">Date de fin</div>
                            <div class="info-value">
                                <?= e(dateFr($intervention['date_fin'])) ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="info-label">Service concerné</div>
                            <div class="info-value">
                                <?= e($intervention['nom_service'] ?? 'Non renseigné') ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="info-label">Responsable de l'intervention</div>
                            <div class="info-value">
                                <?= e(trim(($intervention['prenom_utilisateur'] ?? '') . ' ' . ($intervention['nom_utilisateur'] ?? ''))) ?: 'Non renseigné' ?>
                            </div>
                        </div>

                    </div>

                </div>
            </div>

            <!-- MATERIEL -->

            <div class="card mb-4">

                <div class="card-header py-3">
                    Matériel concerné
                </div>

                <div class="card-body">

                    <?php if ($intervention['id_materiel']): ?>

                        <div class="row g-3">

                            <div class="col-md-6">
                                <div class="info-label">Type de matériel</div>
                                <div class="info-value">
                                    <?= e($intervention['type_materiel']) ?>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="info-label">Marque</div>
                                <div class="info-value">
                                    <?= e($intervention['marque']) ?>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="info-label">Modèle</div>
                                <div class="info-value">
                                    <?= e($intervention['modele']) ?>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="info-label">Numéro d'inventaire</div>
                                <div class="info-value">
                                    <?= e($intervention['numero_inventaire'] ?? 'Non renseigné') ?>
                                </div>
                            </div>

                        </div>

                    <?php else: ?>

                        <p class="text-muted mb-0">
                            Aucun matériel directement associé à cette intervention.
                        </p>

                    <?php endif; ?>

                </div>
            </div>

            <!-- DESCRIPTION -->

            <div class="card mb-4">

                <div class="card-header py-3">
                    Description de l'intervention
                </div>

                <div class="card-body">
                    <div class="description-box"><?= e($intervention['description'] ?: 'Aucune description renseignée.') ?></div>
                </div>

            </div>

            <!-- INCIDENT ASSOCIE -->

            <?php if (!empty($intervention['incident_id'])): ?>

                <div class="card mb-4">

                    <div class="card-header py-3">
                        Incident associé
                    </div>

                    <div class="card-body">

                        <p class="mb-2">
                            Incident N° <?= e($intervention['incident_id']) ?>
                        </p>

                        <p class="text-muted">
                            Type :
                            <?= e($intervention['incident_type'] ?? 'Non renseigné') ?>
                        </p>

                        <a href="../incidents/details.php?id=<?= (int)$intervention['incident_id'] ?>"
                           class="btn btn-outline-primary btn-sm">
                            Consulter l'incident
                        </a>

                    </div>

                </div>

            <?php endif; ?>

        </div>

        <!-- COLONNE DROITE -->

        <div class="col-lg-5">

            <!-- MISE A JOUR -->

            <div class="card mb-4">

                <div class="card-header py-3">
                    Mise à jour de l'intervention
                </div>

                <div class="card-body">

                    <form method="POST" action="details.php?id=<?= (int)$id ?>">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e($_SESSION['csrf_intervention_details']) ?>">

                        <div class="mb-3">

                            <label for="statut" class="form-label">
                                Statut
                            </label>

                            <select name="statut" id="statut" class="form-select" required>

                                <option value="Planifie" <?= $nouveau_statut === 'Planifie' ? 'selected' : '' ?>>
                                    Planifiée
                                </option>

                                <option value="En_cours" <?= $nouveau_statut === 'En_cours' ? 'selected' : '' ?>>
                                    En cours
                                </option>

                                <option value="Termine" <?= $nouveau_statut === 'Termine' ? 'selected' : '' ?>>
                                    Terminée
                                </option>

                            </select>

                        </div>

                        <div class="mb-3">

                            <label for="date_fin" class="form-label">
                                Date de fin
                            </label>

                            <input type="datetime-local"
                                   name="date_fin"
                                   id="date_fin"
                                   class="form-control"
                                   value="<?= e($nouvelle_date_fin) ?>">

                            <div class="form-text">
                                Facultative pour une intervention planifiée, obligatoire pour une intervention terminée.
                            </div>

                        </div>

                        <div class="mb-3">

                            <label for="diagnostic" class="form-label">
                                Diagnostic
                            </label>

                            <textarea name="diagnostic"
                                      id="diagnostic"
                                      class="form-control"
                                      rows="4"><?= e($nouveau_diagnostic) ?></textarea>

                        </div>

                        <div class="mb-3">

                            <label for="solution" class="form-label">
                                Solution apportée
                            </label>

                            <textarea name="solution"
                                      id="solution"
                                      class="form-control"
                                      rows="4"><?= e($nouvelle_solution) ?></textarea>

                            <div class="form-text">
                                Obligatoire pour terminer l'intervention.
                            </div>

                        </div>

                        <button type="submit" class="btn btn-primary w-100">
                            Enregistrer les modifications
                        </button>

                    </form>

                </div>
            </div>

            <!-- DIAGNOSTIC ENREGISTRE -->

            <div class="card mb-4">

                <div class="card-header py-3">
                    Diagnostic enregistré
                </div>

                <div class="card-body">
                    <div class="description-box"><?= e($intervention['diagnostic'] ?: 'Aucun diagnostic renseigné.') ?></div>
                </div>

            </div>

            <!-- SOLUTION ENREGISTREE -->

            <div class="card mb-4">

                <div class="card-header py-3">
                    Solution enregistrée
                </div>

                <div class="card-body">
                    <div class="description-box"><?= e($intervention['solution'] ?: 'Aucune solution renseignée.') ?></div>
                </div>

            </div>

        </div>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const statut = document.getElementById('statut');
    const dateFin = document.getElementById('date_fin');

    const dateDebut = <?= json_encode($dateDebutForm) ?>;

    function gererDateFin() {

        if (statut.value === 'En_cours') {

            dateFin.value = '';
            dateFin.required = false;
            dateFin.disabled = true;

        } else if (statut.value === 'Termine') {

            dateFin.disabled = false;
            dateFin.required = true;

            if (!dateFin.value) {
                dateFin.value = dateDebut;
            }

        } else {

            dateFin.disabled = false;
            dateFin.required = false;

        }
    }

    statut.addEventListener('change', gererDateFin);

    gererDateFin();

});
</script>

</body>
</html>
