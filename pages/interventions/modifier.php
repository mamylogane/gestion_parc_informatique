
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

function postString($key, $default = '') {
    return isset($_POST[$key]) && is_string($_POST[$key])
        ? trim($_POST[$key])
        : $default;
}

function dateValide($value) {
    if ($value === '') {
        return false;
    }

    $date = DateTime::createFromFormat('!Y-m-d\TH:i', $value);
    $errors = DateTime::getLastErrors();

    if (
        !$date ||
        ($errors !== false &&
            ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) ||
        $date->format('Y-m-d\TH:i') !== $value
    ) {
        return false;
    }

    return $date;
}

function longueurTexte($texte) {
    return function_exists('mb_strlen')
        ? mb_strlen($texte, 'UTF-8')
        : strlen($texte);
}

function referenceExiste($pdo, $sql, $id, $params = []) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge([$id], $params));

    return (bool) $stmt->fetchColumn();
}

function libelleStatut($statut) {
    return match ($statut) {
        'En_cours' => 'En cours',
        'Planifie' => 'Planifiée',
        'Termine' => 'Terminée',
        default => $statut
    };
}

function classeStatut($statut) {
    return match ($statut) {
        'En_cours' => 'warning',
        'Planifie' => 'info',
        'Termine' => 'success',
        default => 'secondary'
    };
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

if (empty($_SESSION['csrf_intervention_modif'])) {
    $_SESSION['csrf_intervention_modif'] = bin2hex(random_bytes(32));
}

// --------------------------------------------------
// CONFIGURATION
// --------------------------------------------------

$types = ['Corrective', 'Preventive'];

$priorites = [
    'Basse',
    'Moyenne',
    'Haute',
    'Critique'
];

$erreurs = [];

// --------------------------------------------------
// CHARGEMENT DES DONNEES
// --------------------------------------------------

try {

    // Intervention concernée
    $stmt = $pdo->prepare("
        SELECT *
        FROM intervention
        WHERE id_intervention = :id
        LIMIT 1
    ");

    $stmt->execute(['id' => $id]);
    $intervention = $stmt->fetch();

    if (!$intervention) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

    // Services
    $services = $pdo->query("
        SELECT
            id_service,
            nom_service,
            numero_bureau
        FROM service
        ORDER BY numero_bureau ASC, nom_service ASC
    ")->fetchAll();

    // Matériels
    $materiels = $pdo->query("
        SELECT
            id_materiel,
            id_service,
            type_materiel,
            marque,
            modele,
            numero_inventaire
        FROM materiel
        ORDER BY type_materiel ASC
    ")->fetchAll();

    // Responsables autorisés
    $utilisateurs = $pdo->query("
        SELECT
            id_utilisateur,
            nom_utilisateur,
            prenom_utilisateur,
            role
        FROM utilisateur
        WHERE role IN ('Admin', 'Technicien')
        ORDER BY nom_utilisateur ASC, prenom_utilisateur ASC
    ")->fetchAll();

    // Incidents ouverts + incident déjà associé
    $stmtInc = $pdo->prepare("
        SELECT
            i.id_incident,
            i.type_incident,
            i.statut,
            s.nom_service
        FROM incident i
        LEFT JOIN service s
            ON i.id_service = s.id_service
        WHERE
            i.statut IN ('Signale', 'En_cours')
            OR i.id_incident = :current_incident
        ORDER BY i.date_signalement DESC
    ");

    $stmtInc->execute([
        'current_incident' => $intervention['id_incident']
    ]);

    $incidents = $stmtInc->fetchAll();

} catch (PDOException $e) {

    error_log("Erreur chargement modification intervention : " . $e->getMessage());

    http_response_code(500);
    die("Une erreur technique est survenue lors du chargement des données.");
}

// --------------------------------------------------
// VALEURS PAR DEFAUT
// --------------------------------------------------

$type = $intervention['type_intervention'];
$priorite = $intervention['priorite'];

$id_service = (string)($intervention['id_service'] ?? '');
$id_materiel = (string)($intervention['id_materiel'] ?? '');
$id_utilisateur = (string)$intervention['id_utilisateur'];
$id_incident = (string)($intervention['id_incident'] ?? '');

$description = $intervention['description'] ?? '';

$date_intervention = date(
    'Y-m-d\TH:i',
    strtotime($intervention['date_intervention'])
);

// --------------------------------------------------
// TRAITEMENT DU FORMULAIRE
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Récupération des données
    $type = postString('type_intervention');
    $priorite = postString('priorite');

    $id_service = postString('id_service');
    $id_materiel = postString('id_materiel');
    $id_utilisateur = postString('id_utilisateur');
    $id_incident = postString('id_incident');

    $description = postString('description');
    $date_intervention = postString('date_intervention');

    // --------------------------------------------------
    // VERIFICATION CSRF
    // --------------------------------------------------

    $token = postString('csrf_token');

    if (
        $token === '' ||
        !hash_equals($_SESSION['csrf_intervention_modif'], $token)
    ) {
        $erreurs[] = "Jeton de sécurité invalide. Rechargez la page.";
    }

    // --------------------------------------------------
    // VERIFICATION DU TYPE ET DE LA PRIORITE
    // --------------------------------------------------

    if (!in_array($type, $types, true)) {
        $erreurs[] = "Type d'intervention invalide.";
    }

    if (!in_array($priorite, $priorites, true)) {
        $erreurs[] = "Priorité invalide.";
    }

    // --------------------------------------------------
    // VERIFICATION DES IDENTIFIANTS
    // --------------------------------------------------

    $id_service_int = filter_var(
        $id_service,
        FILTER_VALIDATE_INT
    );

    $id_utilisateur_int = filter_var(
        $id_utilisateur,
        FILTER_VALIDATE_INT
    );

    $id_materiel_int = $id_materiel !== ''
        ? filter_var($id_materiel, FILTER_VALIDATE_INT)
        : null;

    $id_incident_int = $id_incident !== ''
        ? filter_var($id_incident, FILTER_VALIDATE_INT)
        : null;

    if ($id_service_int === false || $id_service_int < 1) {
        $erreurs[] = "Veuillez sélectionner un service valide.";
    }

    if ($id_utilisateur_int === false || $id_utilisateur_int < 1) {
        $erreurs[] = "Veuillez sélectionner un responsable valide.";
    }

    if (
        $id_materiel_int !== null &&
        ($id_materiel_int === false || $id_materiel_int < 1)
    ) {
        $erreurs[] = "Le matériel sélectionné est invalide.";
    }

    if (
        $id_incident_int !== null &&
        ($id_incident_int === false || $id_incident_int < 1)
    ) {
        $erreurs[] = "L'incident sélectionné est invalide.";
    }

    // --------------------------------------------------
    // VERIFICATION DE LA DESCRIPTION
    // --------------------------------------------------

    if ($description === '') {
        $erreurs[] = "La description est obligatoire.";
    } elseif (longueurTexte($description) > 10000) {
        $erreurs[] = "La description ne doit pas dépasser 10 000 caractères.";
    }

    // --------------------------------------------------
    // VERIFICATION DE LA DATE
    // --------------------------------------------------

    $dateDebut = dateValide($date_intervention);

    if (!$dateDebut) {
        $erreurs[] = "La date de début est invalide.";
    }

    // La nouvelle date de début ne doit pas dépasser
    // la date de fin déjà enregistrée.
    if (
        $dateDebut &&
        !empty($intervention['date_fin'])
    ) {
        $dateFinExistante = new DateTime($intervention['date_fin']);

        if (
            $dateDebut->getTimestamp() >
            $dateFinExistante->getTimestamp()
        ) {
            $erreurs[] = "La date de début ne peut pas être postérieure à la date de fin déjà enregistrée.";
        }
    }

    // --------------------------------------------------
    // VERIFICATION DES REFERENCES EN BASE
    // --------------------------------------------------

    if (empty($erreurs)) {

        try {

            // Vérification du service
            if (!referenceExiste(
                $pdo,
                "SELECT id_service
                 FROM service
                 WHERE id_service = ?",
                $id_service_int
            )) {
                $erreurs[] = "Le service sélectionné n'existe pas.";
            }

            // Vérification du responsable
            if (!referenceExiste(
                $pdo,
                "SELECT id_utilisateur
                 FROM utilisateur
                 WHERE id_utilisateur = ?
                 AND role IN ('Admin', 'Technicien')",
                $id_utilisateur_int
            )) {
                $erreurs[] = "Le responsable sélectionné n'existe pas ou n'a pas les droits nécessaires.";
            }

            // Vérification du matériel et de son service
            if ($id_materiel_int !== null) {

                $materielValide = referenceExiste(
                    $pdo,
                    "SELECT id_materiel
                     FROM materiel
                     WHERE id_materiel = ?
                     AND (
                         id_service IS NULL
                         OR id_service = ?
                     )",
                    $id_materiel_int,
                    [$id_service_int]
                );

                if (!$materielValide) {
                    $erreurs[] = "Le matériel sélectionné n'existe pas ou n'appartient pas au service choisi.";
                }
            }

            // Vérification de l'incident
            // Un incident ouvert est autorisé.
            // Un incident fermé reste autorisé uniquement
            // s'il est déjà associé à cette intervention.
            if ($id_incident_int !== null) {

                $incidentValide = referenceExiste(
                    $pdo,
                    "SELECT id_incident
                     FROM incident
                     WHERE id_incident = ?
                     AND (
                         statut IN ('Signale', 'En_cours')
                         OR id_incident = ?
                     )",
                    $id_incident_int,
                    [$intervention['id_incident']]
                );

                if (!$incidentValide) {
                    $erreurs[] = "L'incident sélectionné n'existe pas, n'est plus ouvert ou ne peut pas être associé.";
                }
            }

        } catch (PDOException $e) {

            error_log("Erreur vérification références intervention : " . $e->getMessage());

            $erreurs[] = "Une erreur est survenue lors de la vérification des références.";
        }
    }

    // --------------------------------------------------
    // MISE A JOUR
    // --------------------------------------------------

    if (empty($erreurs)) {

        try {

            $sql = "
                UPDATE intervention
                SET
                    id_materiel = :materiel,
                    id_utilisateur = :utilisateur,
                    date_intervention = :date_intervention,
                    description = :description,
                    type_intervention = :type,
                    id_service = :service,
                    id_incident = :incident,
                    priorite = :priorite
                WHERE id_intervention = :id
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                'materiel' => $id_materiel_int,
                'utilisateur' => $id_utilisateur_int,
                'date_intervention' => $dateDebut->format('Y-m-d H:i:s'),
                'description' => $description,
                'type' => $type,
                'service' => $id_service_int,
                'incident' => $id_incident_int,
                'priorite' => $priorite,
                'id' => $id
            ]);

            // Renouvellement du jeton CSRF
            $_SESSION['csrf_intervention_modif'] = bin2hex(random_bytes(32));

            header('Location: details.php?id=' . $id . '&success=modifie');
            exit;

        } catch (PDOException $e) {

            error_log("Erreur modification intervention : " . $e->getMessage());

            $erreurs[] = "Une erreur est survenue lors de la modification de l'intervention.";
        }
    }
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Modifier l'intervention #<?= (int)$id ?> - DSIC</title>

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

        .form-label {
            font-weight: 500;
        }

        .required {
            color: #dc3545;
        }

        .form-text {
            font-size: 0.82rem;
        }
    </style>
</head>

<body>

<div class="container py-4">

    <!-- EN-TETE -->

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">

        <div>
            <h3 class="mb-1">
                Modifier l'intervention #<?= (int)$id ?>
            </h3>

            <p class="text-muted mb-0">
                Ajuster les informations générales de la maintenance
            </p>
        </div>

        <a href="details.php?id=<?= (int)$id ?>"
           class="btn btn-outline-secondary">
            Retour aux détails
        </a>

    </div>

    <!-- ERREURS -->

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

    <!-- FORMULAIRE -->

    <div class="card">

        <div class="card-header py-3">
            Informations générales de l'intervention
        </div>

        <div class="card-body p-4">

            <form method="POST" action="modifier.php?id=<?= (int)$id ?>">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_intervention_modif']) ?>"
                >

                <div class="row g-3">

                    <!-- TYPE -->

                    <div class="col-md-6">

                        <label for="type_intervention" class="form-label">
                            Type d'intervention <span class="required">*</span>
                        </label>

                        <select
                            name="type_intervention"
                            id="type_intervention"
                            class="form-select"
                            required
                        >

                            <option value="Corrective"
                                <?= $type === 'Corrective' ? 'selected' : '' ?>>
                                Corrective
                            </option>

                            <option value="Preventive"
                                <?= $type === 'Preventive' ? 'selected' : '' ?>>
                                Préventive
                            </option>

                        </select>

                    </div>

                    <!-- PRIORITE -->

                    <div class="col-md-6">

                        <label for="priorite" class="form-label">
                            Priorité <span class="required">*</span>
                        </label>

                        <select
                            name="priorite"
                            id="priorite"
                            class="form-select"
                            required
                        >

                            <?php foreach ($priorites as $p): ?>

                                <option value="<?= e($p) ?>"
                                    <?= $priorite === $p ? 'selected' : '' ?>>
                                    <?= e($p) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <!-- SERVICE -->

                    <div class="col-md-6">

                        <label for="id_service" class="form-label">
                            Service concerné <span class="required">*</span>
                        </label>

                        <select
                            name="id_service"
                            id="id_service"
                            class="form-select"
                            required
                        >

                            <option value="">
                                Sélectionner un service
                            </option>

                            <?php foreach ($services as $service): ?>

                                <option
                                    value="<?= e($service['id_service']) ?>"
                                    <?= (string)$id_service === (string)$service['id_service'] ? 'selected' : '' ?>
                                >

                                    <?= e($service['nom_service']) ?>

                                    <?php if (!empty($service['numero_bureau'])): ?>
                                        - Bureau <?= e($service['numero_bureau']) ?>
                                    <?php endif; ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <!-- MATERIEL -->

                    <div class="col-md-6">

                        <label for="id_materiel" class="form-label">
                            Matériel concerné
                        </label>

                        <select
                            name="id_materiel"
                            id="id_materiel"
                            class="form-select"
                        >

                            <option value="">
                                Aucun matériel associé
                            </option>

                            <?php foreach ($materiels as $materiel): ?>

                                <?php
                                $labelMat = e($materiel['type_materiel']);

                                if (!empty($materiel['marque'])) {
                                    $labelMat .= ' - ' . e($materiel['marque']);
                                }

                                if (!empty($materiel['modele'])) {
                                    $labelMat .= ' ' . e($materiel['modele']);
                                }

                                if (!empty($materiel['numero_inventaire'])) {
                                    $labelMat = e($materiel['numero_inventaire']) . ' | ' . $labelMat;
                                }
                                ?>

                                <option
                                    value="<?= (int)$materiel['id_materiel'] ?>"
                                    <?= (string)$id_materiel === (string)$materiel['id_materiel'] ? 'selected' : '' ?>
                                >
                                    <?= $labelMat ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <!-- INCIDENT -->

                    <div class="col-md-6">

                        <label for="id_incident" class="form-label">
                            Incident associé
                        </label>

                        <select
                            name="id_incident"
                            id="id_incident"
                            class="form-select"
                        >

                            <option value="">
                                Aucun incident associé
                            </option>

                            <?php foreach ($incidents as $incident): ?>

                                <option
                                    value="<?= (int)$incident['id_incident'] ?>"
                                    <?= (string)$id_incident === (string)$incident['id_incident'] ? 'selected' : '' ?>
                                >

                                    Incident #<?= (int)$incident['id_incident'] ?>
                                    - <?= e($incident['type_incident']) ?>

                                    <?php if (!empty($incident['nom_service'])): ?>
                                        - <?= e($incident['nom_service']) ?>
                                    <?php endif; ?>

                                    (<?= e($incident['statut']) ?>)

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <!-- RESPONSABLE -->

                    <div class="col-md-6">

                        <label for="id_utilisateur" class="form-label">
                            Responsable <span class="required">*</span>
                        </label>

                        <select
                            name="id_utilisateur"
                            id="id_utilisateur"
                            class="form-select"
                            required
                        >

                            <option value="">
                                Sélectionner un responsable
                            </option>

                            <?php foreach ($utilisateurs as $utilisateur): ?>

                                <option
                                    value="<?= (int)$utilisateur['id_utilisateur'] ?>"
                                    <?= (string)$id_utilisateur === (string)$utilisateur['id_utilisateur'] ? 'selected' : '' ?>
                                >

                                    <?= e($utilisateur['prenom_utilisateur']) ?>
                                    <?= e($utilisateur['nom_utilisateur']) ?>
                                    (<?= e($utilisateur['role']) ?>)

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <!-- DATE DE DEBUT -->

                    <div class="col-md-6">

                        <label for="date_intervention" class="form-label">
                            Date de début <span class="required">*</span>
                        </label>

                        <input
                            type="datetime-local"
                            name="date_intervention"
                            id="date_intervention"
                            class="form-control"
                            value="<?= e($date_intervention) ?>"
                            required
                        >

                        <div class="form-text">
                            La date ne peut pas dépasser la date de fin déjà enregistrée.
                        </div>

                    </div>

                    <!-- STATUT ACTUEL -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Statut actuel
                        </label>

                        <div class="form-control bg-light d-flex align-items-center">

                            <span class="badge bg-<?= e(classeStatut($intervention['statut'])) ?>">
                                <?= e(libelleStatut($intervention['statut'])) ?>
                            </span>

                            <small class="text-muted ms-2">
                                Modifiable depuis la page des détails.
                            </small>

                        </div>

                    </div>

                    <!-- DESCRIPTION -->

                    <div class="col-12">

                        <label for="description" class="form-label">
                            Description de l'intervention
                            <span class="required">*</span>
                        </label>

                        <textarea
                            name="description"
                            id="description"
                            class="form-control"
                            rows="4"
                            maxlength="10000"
                            required
                        ><?= e($description) ?></textarea>

                        <div class="form-text">
                            Décris le problème ou les travaux concernés par cette intervention.
                            Maximum : 10 000 caractères.
                        </div>

                    </div>

                </div>

                <hr class="my-4">

                <!-- BOUTONS -->

                <div class="d-flex flex-wrap justify-content-end gap-2">

                    <a
                        href="details.php?id=<?= (int)$id ?>"
                        class="btn btn-outline-secondary"
                    >
                        Annuler
                    </a>

                    <button type="submit" class="btn btn-primary">
                        Enregistrer les modifications
                    </button>

                </div>

            </form>

        </div>
    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>