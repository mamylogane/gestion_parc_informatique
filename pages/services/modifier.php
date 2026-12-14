
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien']);

function e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

// Zones autorisées
$zones = ['Rez-de-chaussée', 'Étages', 'Annexe'];

$erreurs = [];
$success = false;

// Vérification de l'identifiant
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(400);
    die('ID de service invalide.');
}

// Récupération du service
$stmt = $pdo->prepare("
    SELECT id_service, nom_service, localisation,
           numero_bureau, responsable
    FROM service
    WHERE id_service = ?
    LIMIT 1
");

$stmt->execute([$id]);
$service = $stmt->fetch();

if (!$service) {
    http_response_code(404);
    die('Service introuvable.');
}

// Initialisation des champs
$nom_service = $service['nom_service'];
$localisation = $service['localisation'];
$numero_bureau = $service['numero_bureau'];
$responsable = $service['responsable'] ?? '';

// Protection CSRF (même session que ajouter.php)
if (empty($_SESSION['csrf_service'])) {
    $_SESSION['csrf_service'] = bin2hex(random_bytes(32));
}

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nom_service = trim($_POST['nom_service'] ?? '');
    $localisation = trim($_POST['localisation'] ?? '');
    $numero_bureau = trim($_POST['numero_bureau'] ?? '');
    $responsable = trim($_POST['responsable'] ?? '');

    // Vérification CSRF
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_service'], $token)) {
        $erreurs[] = "Formulaire invalide. Veuillez réessayer.";
    }

    // Validation du nom
    if ($nom_service === '') {
        $erreurs[] = "Le nom du service est obligatoire.";
    } elseif (mb_strlen($nom_service, 'UTF-8') > 100) {
        $erreurs[] = "Le nom du service ne doit pas dépasser 100 caractères.";
    }

    // Validation de la zone
    if (!in_array($localisation, $zones, true)) {
        $erreurs[] = "Veuillez choisir une zone valide.";
    }

    // Validation du numéro de bureau
    if ($numero_bureau === '') {
        $erreurs[] = "Le numéro de bureau est obligatoire.";
    } elseif (mb_strlen($numero_bureau, 'UTF-8') > 30) {
        $erreurs[] = "Le numéro de bureau ne doit pas dépasser 30 caractères.";
    }

    // Validation du responsable
    if (mb_strlen($responsable, 'UTF-8') > 100) {
        $erreurs[] = "Le nom du responsable ne doit pas dépasser 100 caractères.";
    }

    // Mise à jour
    if (empty($erreurs)) {

        try {
            // Vérification des doublons
            $verification = $pdo->prepare("
                SELECT id_service
                FROM service
                WHERE nom_service = :nom
                  AND numero_bureau = :numero
                  AND id_service != :id
                LIMIT 1
            ");

            $verification->execute([
                ':nom' => $nom_service,
                ':numero' => $numero_bureau,
                ':id' => $id
            ]);

            if ($verification->fetch()) {

                $erreurs[] = "Ce service existe déjà avec ce numéro de bureau.";

            } else {

                $update = $pdo->prepare("
                    UPDATE service
                    SET nom_service = :nom,
                        localisation = :localisation,
                        numero_bureau = :numero,
                        responsable = :responsable
                    WHERE id_service = :id
                ");

                $update->execute([
                    ':nom' => $nom_service,
                    ':localisation' => $localisation,
                    ':numero' => $numero_bureau,
                    ':responsable' => $responsable !== '' ? $responsable : null,
                    ':id' => $id
                ]);

                // Rechargement des données enregistrées
                $refresh = $pdo->prepare("
                    SELECT id_service, nom_service, localisation,
                           numero_bureau, responsable
                    FROM service
                    WHERE id_service = ?
                    LIMIT 1
                ");

                $refresh->execute([$id]);
                $service = $refresh->fetch();

                if (!$service) {
                    throw new RuntimeException("Le service modifié est introuvable.");
                }

                $nom_service = $service['nom_service'];
                $localisation = $service['localisation'];
                $numero_bureau = $service['numero_bureau'];
                $responsable = $service['responsable'] ?? '';

                $success = true;

                // Renouvellement du jeton CSRF
                $_SESSION['csrf_service'] = bin2hex(random_bytes(32));
            }

        } catch (Throwable $e) {

            error_log($e->getMessage());
            $erreurs[] = "Une erreur est survenue lors de la mise à jour.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Modifier un service - DSIC</title>

    <link href="../../assets/bootstrap/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container py-4">

    <div class="d-flex justify-content-between align-items-center mb-4">

        <h2 class="mb-0">Modifier le service</h2>

        <a href="liste.php" class="btn btn-outline-secondary btn-sm">
            ← Retour à la liste
        </a>

    </div>

    <?php if ($success): ?>
        <div class="alert alert-success">
            Service modifié avec succès.
            <a href="liste.php" class="alert-link">Voir la liste</a>
        </div>
    <?php endif; ?>

    <?php if (!empty($erreurs)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">

                <?php foreach ($erreurs as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>

            </ul>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm border-0">

        <div class="card-body p-4">

            <form method="POST" action="">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($_SESSION['csrf_service']) ?>">

                <div class="mb-3">

                    <label for="nom_service" class="form-label">
                        Nom du service <span class="text-danger">*</span>
                    </label>

                    <input type="text"
                           class="form-control"
                           id="nom_service"
                           name="nom_service"
                           maxlength="100"
                           value="<?= e($nom_service) ?>"
                           required>

                </div>

                <div class="mb-3">

                    <label for="localisation" class="form-label">
                        Zone <span class="text-danger">*</span>
                    </label>

                    <select class="form-select"
                            id="localisation"
                            name="localisation"
                            required>

                        <option value="">-- Choisir une zone --</option>

                        <?php foreach ($zones as $z): ?>

                            <option value="<?= e($z) ?>"
                                <?= $localisation === $z ? 'selected' : '' ?>>

                                <?= e($z) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="mb-3">

                    <label for="numero_bureau" class="form-label">
                        Numéro de bureau <span class="text-danger">*</span>
                    </label>

                    <input type="text"
                           class="form-control"
                           id="numero_bureau"
                           name="numero_bureau"
                           maxlength="30"
                           value="<?= e($numero_bureau) ?>"
                           required>

                </div>

                <div class="mb-4">

                    <label for="responsable" class="form-label">
                        Responsable
                    </label>

                    <input type="text"
                           class="form-control"
                           id="responsable"
                           name="responsable"
                           maxlength="100"
                           value="<?= e($responsable) ?>">

                </div>

                <div class="d-flex gap-2">

                    <button type="submit" class="btn btn-primary">
                        Enregistrer les modifications
                    </button>

                    <a href="liste.php" class="btn btn-outline-secondary">
                        Annuler
                    </a>

                </div>

            </form>

        </div>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>