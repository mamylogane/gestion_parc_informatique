
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien']);

function e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

// Jeton CSRF
if (empty($_SESSION['csrf_incident_modif'])) {
    $_SESSION['csrf_incident_modif'] = bin2hex(random_bytes(32));
}

// Validation de l'identifiant
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: liste.php?erreur=id_invalide');
    exit;
}

// Valeurs autorisées
$domaines = [
    'Poste_de_travail' => 'Poste de travail',
    'Imprimante' => 'Imprimante',
    'Reseau' => 'Réseau',
    'Electrique' => 'Électrique',
    'Securite' => 'Sécurité',
    'Autre' => 'Autre'
];

$priorites = ['Basse', 'Moyenne', 'Haute', 'Critique'];

$statuts = [
    'Signale' => 'Signalé',
    'En_cours' => 'En cours',
    'Resolu' => 'Résolu',
    'Cloture' => 'Clôturé'
];

$erreurs = [];

// Récupération de l'incident
try {
    $stmt = $pdo->prepare("
        SELECT
            id_incident,
            id_service,
            id_materiel,
            id_utilisateur,
            type_incident,
            priorite,
            statut,
            description,
            solution,
            date_resolution
        FROM incident
        WHERE id_incident = :id
        LIMIT 1
    ");

    $stmt->execute(['id' => $id]);
    $incident = $stmt->fetch();

    if (!$incident) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

    // Chargement des services
    $services = $pdo->query("
        SELECT id_service, nom_service, numero_bureau, localisation
        FROM service
        ORDER BY numero_bureau ASC
    ")->fetchAll();

    // Chargement des matériels
    $materiels = $pdo->query("
        SELECT
            id_materiel,
            type_materiel,
            marque,
            modele,
            numero_inventaire
        FROM materiel
        ORDER BY type_materiel ASC
    ")->fetchAll();

    // Chargement des utilisateurs
    $utilisateurs = $pdo->query("
        SELECT
            id_utilisateur,
            nom_utilisateur,
            prenom_utilisateur,
            role
        FROM utilisateur
        ORDER BY nom_utilisateur ASC
    ")->fetchAll();

} catch (PDOException $ex) {
    error_log('Erreur chargement incident : ' . $ex->getMessage());
    http_response_code(500);
    die('Une erreur est survenue lors du chargement de cet incident.');
}

// Valeurs initiales
$valeurs = [
    'id_service' => (string)$incident['id_service'],
    'id_materiel' => (string)($incident['id_materiel'] ?? ''),
    'id_utilisateur' => (string)($incident['id_utilisateur'] ?? ''),
    'type_incident' => $incident['type_incident'],
    'priorite' => $incident['priorite'],
    'statut' => $incident['statut'],
    'description' => $incident['description'],
    'solution' => $incident['solution'] ?? ''
];

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Récupération des valeurs
    $valeurs['id_service'] = trim($_POST['id_service'] ?? '');
    $valeurs['id_materiel'] = trim($_POST['id_materiel'] ?? '');
    $valeurs['id_utilisateur'] = trim($_POST['id_utilisateur'] ?? '');
    $valeurs['type_incident'] = $_POST['type_incident'] ?? '';
    $valeurs['priorite'] = $_POST['priorite'] ?? '';
    $valeurs['statut'] = $_POST['statut'] ?? '';
    $valeurs['description'] = trim($_POST['description'] ?? '');
    $valeurs['solution'] = trim($_POST['solution'] ?? '');

    // Vérification CSRF
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_incident_modif'], $token)
    ) {
        $erreurs[] = 'Formulaire invalide. Veuillez actualiser la page et réessayer.';
    }

    // Vérification du service
    $idService = filter_var(
        $valeurs['id_service'],
        FILTER_VALIDATE_INT
    );

    if (!$idService || $idService < 1) {
        $erreurs[] = 'Veuillez sélectionner un service valide.';
    }

    // Vérification du matériel facultatif
    $idMateriel = null;

    if ($valeurs['id_materiel'] !== '') {
        $idMateriel = filter_var(
            $valeurs['id_materiel'],
            FILTER_VALIDATE_INT
        );

        if (!$idMateriel || $idMateriel < 1) {
            $erreurs[] = 'Le matériel sélectionné est invalide.';
        }
    }

    // Vérification du déclarant obligatoire
    $idUtilisateur = filter_var(
        $valeurs['id_utilisateur'],
        FILTER_VALIDATE_INT
    );

    if (!$idUtilisateur || $idUtilisateur < 1) {
        $erreurs[] = 'Veuillez sélectionner un déclarant valide.';
    }

    // Vérification du domaine
    if (
        !is_string($valeurs['type_incident']) ||
        !array_key_exists($valeurs['type_incident'], $domaines)
    ) {
        $erreurs[] = 'Veuillez choisir un domaine d’incident valide.';
    }

    // Vérification de la priorité
    if (
        !is_string($valeurs['priorite']) ||
        !in_array($valeurs['priorite'], $priorites, true)
    ) {
        $erreurs[] = 'Veuillez choisir une priorité valide.';
    }

    // Vérification du statut
    if (
        !is_string($valeurs['statut']) ||
        !array_key_exists($valeurs['statut'], $statuts)
    ) {
        $erreurs[] = 'Veuillez choisir un statut valide.';
    }

    // Vérification de la description
    if ($valeurs['description'] === '') {
        $erreurs[] = 'La description est obligatoire.';
    } elseif (mb_strlen($valeurs['description'], 'UTF-8') > 5000) {
        $erreurs[] = 'La description ne doit pas dépasser 5 000 caractères.';
    }

    // Vérification de la solution
    if (mb_strlen($valeurs['solution'], 'UTF-8') > 5000) {
        $erreurs[] = 'La solution ne doit pas dépasser 5 000 caractères.';
    }

    if (
        in_array($valeurs['statut'], ['Resolu', 'Cloture'], true) &&
        $valeurs['solution'] === ''
    ) {
        $erreurs[] = 'Une solution est obligatoire pour résoudre ou clôturer un incident.';
    }

    // Vérification des relations dans la base
    if (empty($erreurs)) {
        try {
            // Vérifier le service
            $stmt = $pdo->prepare("
                SELECT id_service
                FROM service
                WHERE id_service = :id
            ");
            $stmt->execute(['id' => $idService]);

            if (!$stmt->fetch()) {
                $erreurs[] = 'Le service sélectionné n’existe pas.';
            }

            // Vérifier le matériel
            if (empty($erreurs) && $idMateriel !== null) {
                $stmt = $pdo->prepare("
                    SELECT id_materiel
                    FROM materiel
                    WHERE id_materiel = :id
                ");
                $stmt->execute(['id' => $idMateriel]);

                if (!$stmt->fetch()) {
                    $erreurs[] = 'Le matériel sélectionné n’existe pas.';
                }
            }

            // Vérifier le déclarant
            if (empty($erreurs)) {
                $stmt = $pdo->prepare("
                    SELECT id_utilisateur
                    FROM utilisateur
                    WHERE id_utilisateur = :id
                ");
                $stmt->execute(['id' => $idUtilisateur]);

                if (!$stmt->fetch()) {
                    $erreurs[] = 'Le déclarant sélectionné n’existe pas.';
                }
            }

            // Enregistrement
            if (empty($erreurs)) {

                // Gestion de la date de résolution
                if (in_array($valeurs['statut'], ['Resolu', 'Cloture'], true)) {

                    // Conserver la date si l'incident était déjà résolu ou clôturé
                    if (
                        in_array($incident['statut'], ['Resolu', 'Cloture'], true) &&
                        !empty($incident['date_resolution'])
                    ) {
                        $dateResolution = $incident['date_resolution'];
                    } else {
                        $dateResolution = date('Y-m-d H:i:s');
                    }

                } else {
                    // Incident réouvert ou encore en cours
                    $dateResolution = null;
                }

                $stmt = $pdo->prepare("
                    UPDATE incident SET
                        id_service = :service,
                        id_materiel = :materiel,
                        id_utilisateur = :utilisateur,
                        type_incident = :type,
                        priorite = :priorite,
                        statut = :statut,
                        description = :description,
                        solution = :solution,
                        date_resolution = :date_res
                    WHERE id_incident = :id
                ");

                $stmt->execute([
                    'service' => $idService,
                    'materiel' => $idMateriel,
                    'utilisateur' => $idUtilisateur,
                    'type' => $valeurs['type_incident'],
                    'priorite' => $valeurs['priorite'],
                    'statut' => $valeurs['statut'],
                    'description' => $valeurs['description'],
                    'solution' => $valeurs['solution'] !== ''
                        ? $valeurs['solution']
                        : null,
                    'date_res' => $dateResolution,
                    'id' => $id
                ]);

                // Renouvellement du jeton
                $_SESSION['csrf_incident_modif'] =
                    bin2hex(random_bytes(32));

                header('Location: details.php?id=' . $id . '&success=modifie');
                exit;
            }

        } catch (PDOException $ex) {
            error_log('Erreur modification incident : ' . $ex->getMessage());
            $erreurs[] = 'Une erreur est survenue lors de la mise à jour.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Modifier l'incident #<?= (int)$id ?> - DSIC</title>

    <link href="../../assets/bootstrap/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container py-4">

    <!-- En-tête -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">

        <div>
            <h2 class="mb-1">Modifier l'incident #<?= (int)$id ?></h2>
            <p class="text-muted mb-0">
                Modification des informations du signalement
            </p>
        </div>

        <a href="details.php?id=<?= (int)$id ?>"
           class="btn btn-outline-secondary btn-sm">
            Retour aux détails
        </a>

    </div>

    <!-- Erreurs -->
    <?php if (!empty($erreurs)): ?>

        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($erreurs as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>

    <?php endif; ?>

    <?php if (empty($services)): ?>

        <div class="alert alert-warning">
            Aucun service n'est disponible. Veuillez d'abord créer un service.
        </div>

    <?php else: ?>

        <div class="card shadow-sm border-0">

            <div class="card-header bg-white py-3">
                <h5 class="mb-0">Informations de l'incident</h5>
            </div>

            <div class="card-body p-4">

                <form method="POST" action="modifier.php?id=<?= (int)$id ?>">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_incident_modif']) ?>"
                    >

                    <!-- Service et matériel -->
                    <div class="row">

                        <div class="col-md-6 mb-3">

                            <label for="id_service" class="form-label">
                                Service / Bureau <span class="text-danger">*</span>
                            </label>

                            <select
                                class="form-select"
                                id="id_service"
                                name="id_service"
                                required
                            >

                                <option value="">-- Choisir un service --</option>

                                <?php foreach ($services as $s): ?>

                                    <option
                                        value="<?= (int)$s['id_service'] ?>"
                                        <?= $valeurs['id_service'] == $s['id_service'] ? 'selected' : '' ?>
                                    >
                                        <?= e($s['numero_bureau']) ?>
                                        - <?= e($s['nom_service']) ?>
                                        (<?= e($s['localisation']) ?>)
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-6 mb-3">

                            <label for="id_materiel" class="form-label">
                                Matériel concerné
                            </label>

                            <select
                                class="form-select"
                                id="id_materiel"
                                name="id_materiel"
                            >

                                <option value="">-- Aucun matériel spécifique --</option>

                                <?php foreach ($materiels as $m):

                                    $label = $m['type_materiel'];

                                    if (!empty($m['marque'])) {
                                        $label .= ' - ' . $m['marque'];
                                    }

                                    if (!empty($m['modele'])) {
                                        $label .= ' ' . $m['modele'];
                                    }

                                    if (!empty($m['numero_inventaire'])) {
                                        $label .= ' (' . $m['numero_inventaire'] . ')';
                                    }
                                ?>

                                    <option
                                        value="<?= (int)$m['id_materiel'] ?>"
                                        <?= $valeurs['id_materiel'] == $m['id_materiel'] ? 'selected' : '' ?>
                                    >
                                        <?= e($label) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                    </div>

                    <!-- Domaine, priorité et statut -->
                    <div class="row">

                        <div class="col-md-4 mb-3">

                            <label for="type_incident" class="form-label">
                                Domaine <span class="text-danger">*</span>
                            </label>

                            <select
                                class="form-select"
                                id="type_incident"
                                name="type_incident"
                                required
                            >

                                <?php foreach ($domaines as $k => $v): ?>

                                    <option
                                        value="<?= e($k) ?>"
                                        <?= $valeurs['type_incident'] === $k ? 'selected' : '' ?>
                                    >
                                        <?= e($v) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-4 mb-3">

                            <label for="priorite" class="form-label">
                                Priorité <span class="text-danger">*</span>
                            </label>

                            <select
                                class="form-select"
                                id="priorite"
                                name="priorite"
                                required
                            >

                                <?php foreach ($priorites as $p): ?>

                                    <option
                                        value="<?= e($p) ?>"
                                        <?= $valeurs['priorite'] === $p ? 'selected' : '' ?>
                                    >
                                        <?= e($p) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-4 mb-3">

                            <label for="statut" class="form-label">
                                Statut <span class="text-danger">*</span>
                            </label>

                            <select
                                class="form-select"
                                id="statut"
                                name="statut"
                                required
                            >

                                <?php foreach ($statuts as $k => $v): ?>

                                    <option
                                        value="<?= e($k) ?>"
                                        <?= $valeurs['statut'] === $k ? 'selected' : '' ?>
                                    >
                                        <?= e($v) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                    </div>

                    <!-- Déclarant -->
                    <div class="mb-3">

                        <label for="id_utilisateur" class="form-label">
                            Déclarant <span class="text-danger">*</span>
                        </label>

                        <select
                            class="form-select"
                            id="id_utilisateur"
                            name="id_utilisateur"
                            required
                        >

                            <option value="">-- Choisir un déclarant --</option>

                            <?php foreach ($utilisateurs as $u): ?>

                                <option
                                    value="<?= (int)$u['id_utilisateur'] ?>"
                                    <?= $valeurs['id_utilisateur'] == $u['id_utilisateur'] ? 'selected' : '' ?>
                                >
                                    <?= e($u['prenom_utilisateur'] . ' ' . $u['nom_utilisateur']) ?>
                                    (<?= e($u['role']) ?>)
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <!-- Description -->
                    <div class="mb-3">

                        <label for="description" class="form-label">
                            Description <span class="text-danger">*</span>
                        </label>

                        <textarea
                            class="form-control"
                            id="description"
                            name="description"
                            rows="4"
                            maxlength="5000"
                            required
                        ><?= e($valeurs['description']) ?></textarea>

                        <div class="form-text">
                            Maximum : 5 000 caractères.
                        </div>

                    </div>

                    <!-- Solution -->
                    <div class="mb-4">

                        <label for="solution" class="form-label">
                            Solution apportée
                        </label>

                        <textarea
                            class="form-control"
                            id="solution"
                            name="solution"
                            rows="3"
                            maxlength="5000"
                        ><?= e($valeurs['solution']) ?></textarea>

                        <div class="form-text">
                            Obligatoire si le statut est Résolu ou Clôturé.
                        </div>

                    </div>

                    <hr>

                    <!-- Boutons -->
                    <div class="d-flex gap-2 flex-wrap">

                        <button type="submit" class="btn btn-primary">
                            Enregistrer les modifications
                        </button>

                        <a
                            href="details.php?id=<?= (int)$id ?>"
                            class="btn btn-outline-secondary"
                        >
                            Annuler
                        </a>

                    </div>

                </form>

            </div>
        </div>

    <?php endif; ?>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>