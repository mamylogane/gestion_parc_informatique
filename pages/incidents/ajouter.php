
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien', 'Agent']);

function e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

$role = $_SESSION['user_role'];
$idConnecte = (int) $_SESSION['user_id'];

// Domaines autorisés
$domaines = [
    'Poste_de_travail' => 'Poste de travail',
    'Imprimante' => 'Imprimante',
    'Reseau' => 'Réseau',
    'Electrique' => 'Électrique',
    'Securite' => 'Sécurité',
    'Autre' => 'Autre'
];

$priorites = ['Basse', 'Moyenne', 'Haute', 'Critique'];

// Jeton CSRF
if (empty($_SESSION['csrf_incident'])) {
    $_SESSION['csrf_incident'] = bin2hex(random_bytes(32));
}

// Valeurs du formulaire
$valeurs = [
    'id_service' => '',
    'id_materiel' => '',
    'id_utilisateur' => (string) $idConnecte,
    'type_incident' => '',
    'priorite' => 'Moyenne',
    'description' => ''
];

$erreurs = [];

// Chargement des listes
try {
    $services = $pdo->query("
        SELECT id_service, nom_service, localisation, numero_bureau
        FROM service
        ORDER BY numero_bureau ASC
    ")->fetchAll();

    $materiels = $pdo->query("
        SELECT id_materiel, type_materiel, marque, modele
        FROM materiel
        ORDER BY type_materiel ASC
    ")->fetchAll();

    $utilisateurs = [];

    if (in_array($role, ['Admin', 'Technicien'], true)) {
        $utilisateurs = $pdo->query("
            SELECT id_utilisateur, nom_utilisateur,
                   prenom_utilisateur, role
            FROM utilisateur
            ORDER BY nom_utilisateur ASC
        ")->fetchAll();
    }

} catch (PDOException $ex) {
    error_log("Chargement formulaire incident : " . $ex->getMessage());
    die("Impossible de charger les données du formulaire.");
}

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $valeurs['id_service'] = trim($_POST['id_service'] ?? '');
    $valeurs['id_materiel'] = trim($_POST['id_materiel'] ?? '');
    $valeurs['type_incident'] = trim($_POST['type_incident'] ?? '');
    $valeurs['priorite'] = trim($_POST['priorite'] ?? '');
    $valeurs['description'] = trim($_POST['description'] ?? '');

    if ($role !== 'Agent') {
        $valeurs['id_utilisateur'] = trim($_POST['id_utilisateur'] ?? '');
    }

    // Vérification CSRF
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_incident'], $token)
    ) {
        $erreurs[] = "Formulaire invalide. Veuillez réessayer.";
    }

    // Validation du service
    $idService = filter_var(
        $valeurs['id_service'],
        FILTER_VALIDATE_INT
    );

    if (!$idService || $idService < 1) {
        $erreurs[] = "Veuillez sélectionner un service valide.";
    } else {
        $stmt = $pdo->prepare("
            SELECT id_service FROM service WHERE id_service = ?
        ");
        $stmt->execute([$idService]);

        if (!$stmt->fetch()) {
            $erreurs[] = "Le service sélectionné n'existe pas.";
        }
    }

    // Validation du matériel facultatif
    $idMateriel = null;

    if ($valeurs['id_materiel'] !== '') {
        $idMateriel = filter_var(
            $valeurs['id_materiel'],
            FILTER_VALIDATE_INT
        );

        if (!$idMateriel || $idMateriel < 1) {
            $erreurs[] = "Le matériel sélectionné est invalide.";
        } else {
            $stmt = $pdo->prepare("
                SELECT id_materiel FROM materiel WHERE id_materiel = ?
            ");
            $stmt->execute([$idMateriel]);

            if (!$stmt->fetch()) {
                $erreurs[] = "Le matériel sélectionné n'existe pas.";
            }
        }
    }

    // Détermination du déclarant
    if ($role === 'Agent') {
        $idUtilisateur = $idConnecte;
    } else {
        $idUtilisateur = filter_var(
            $valeurs['id_utilisateur'],
            FILTER_VALIDATE_INT
        );

        if (!$idUtilisateur || $idUtilisateur < 1) {
            $erreurs[] = "Veuillez sélectionner un déclarant.";
        } else {
            $stmt = $pdo->prepare("
                SELECT id_utilisateur
                FROM utilisateur
                WHERE id_utilisateur = ?
            ");
            $stmt->execute([$idUtilisateur]);

            if (!$stmt->fetch()) {
                $erreurs[] = "Le déclarant sélectionné n'existe pas.";
            }
        }
    }

    // Validation du domaine
    if (!array_key_exists($valeurs['type_incident'], $domaines)) {
        $erreurs[] = "Veuillez choisir un domaine d'incident valide.";
    }

    // Validation de la priorité
    if (!in_array($valeurs['priorite'], $priorites, true)) {
        $erreurs[] = "Veuillez choisir une priorité valide.";
    }

    // Validation de la description
    if ($valeurs['description'] === '') {
        $erreurs[] = "La description de l'incident est obligatoire.";
    } elseif (function_exists('mb_strlen')
        ? mb_strlen($valeurs['description'], 'UTF-8') > 5000
        : strlen($valeurs['description']) > 20000) {
        $erreurs[] = "La description est trop longue (5000 caractères maximum).";
    }

    // Enregistrement
    if (empty($erreurs)) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO incident (
                    id_service,
                    id_materiel,
                    id_utilisateur,
                    type_incident,
                    priorite,
                    description
                ) VALUES (
                    :service,
                    :materiel,
                    :utilisateur,
                    :type,
                    :priorite,
                    :description
                )
            ");

            $stmt->execute([
                ':service' => $idService,
                ':materiel' => $idMateriel,
                ':utilisateur' => $idUtilisateur,
                ':type' => $valeurs['type_incident'],
                ':priorite' => $valeurs['priorite'],
                ':description' => $valeurs['description']
            ]);

            $_SESSION['csrf_incident'] = bin2hex(random_bytes(32));

            header('Location: liste.php?success=ajoute');
            exit;

        } catch (PDOException $ex) {
            error_log("Erreur ajout incident : " . $ex->getMessage());
            $erreurs[] = "Une erreur est survenue lors de l'enregistrement.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Signaler un incident - DSIC</title>

    <link href="../../assets/bootstrap/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container py-4">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="mb-1">Signaler un incident</h2>
            <p class="text-muted mb-0">Enregistrer un nouveau problème informatique</p>
        </div>

        <a href="liste.php" class="btn btn-outline-secondary btn-sm">
            Retour à la liste
        </a>
    </div>

    <?php if (!empty($erreurs)): ?>
        <div class="alert alert-danger">
            <strong>Veuillez corriger les erreurs suivantes :</strong>
            <ul class="mb-0 mt-2">
                <?php foreach ($erreurs as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (empty($services)): ?>
        <div class="alert alert-warning">
            Aucun service n'est enregistré. Ajoutez d'abord un service.
        </div>
    <?php else: ?>

    <div class="card shadow-sm border-0">
        <div class="card-body p-4">

            <form method="POST" action="">

                <input type="hidden" name="csrf_token"
                       value="<?= e($_SESSION['csrf_incident']) ?>">

                <div class="row">

                    <div class="col-md-6 mb-3">
                        <label for="id_service" class="form-label">
                            Service / Bureau <span class="text-danger">*</span>
                        </label>

                        <select class="form-select" id="id_service"
                                name="id_service" required>
                            <option value="">-- Choisir un service --</option>

                            <?php foreach ($services as $s): ?>
                                <option value="<?= (int)$s['id_service'] ?>"
                                    <?= $valeurs['id_service'] == $s['id_service'] ? 'selected' : '' ?>>
                                    <?= e($s['numero_bureau']) ?> -
                                    <?= e($s['nom_service']) ?>
                                    (<?= e($s['localisation']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="id_materiel" class="form-label">
                            Matériel concerné (optionnel)
                        </label>

                        <select class="form-select" id="id_materiel"
                                name="id_materiel">
                            <option value="">-- Aucun matériel spécifique --</option>

                            <?php foreach ($materiels as $m): ?>
                                <?php
                                $label = $m['type_materiel'];

                                if (!empty($m['marque'])) {
                                    $label .= ' - ' . $m['marque'];
                                }

                                if (!empty($m['modele'])) {
                                    $label .= ' ' . $m['modele'];
                                }
                                ?>

                                <option value="<?= (int)$m['id_materiel'] ?>"
                                    <?= $valeurs['id_materiel'] == $m['id_materiel'] ? 'selected' : '' ?>>
                                    <?= e($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <?php if (empty($materiels)): ?>
                            <small class="text-muted">
                                Aucun matériel n'est encore enregistré.
                            </small>
                        <?php endif; ?>
                    </div>

                </div>

                <div class="row">

                    <div class="col-md-6 mb-3">
                        <label for="type_incident" class="form-label">
                            Domaine <span class="text-danger">*</span>
                        </label>

                        <select class="form-select" id="type_incident"
                                name="type_incident" required>
                            <option value="">-- Choisir un domaine --</option>

                            <?php foreach ($domaines as $k => $v): ?>
                                <option value="<?= e($k) ?>"
                                    <?= $valeurs['type_incident'] === $k ? 'selected' : '' ?>>
                                    <?= e($v) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="priorite" class="form-label">
                            Priorité <span class="text-danger">*</span>
                        </label>

                        <select class="form-select" id="priorite"
                                name="priorite" required>
                            <?php foreach ($priorites as $p): ?>
                                <option value="<?= e($p) ?>"
                                    <?= $valeurs['priorite'] === $p ? 'selected' : '' ?>>
                                    <?= e($p) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                </div>

                <div class="mb-3">
                    <label for="id_utilisateur" class="form-label">
                        Déclarant <span class="text-danger">*</span>
                    </label>

                    <?php if ($role === 'Agent'): ?>

                        <input type="text" class="form-control"
                               value="<?= e(($_SESSION['user_prenom'] ?? '') . ' ' . ($_SESSION['user_nom'] ?? '')) ?>"
                               disabled>

                        <small class="text-muted">
                            Votre compte sera automatiquement enregistré comme déclarant.
                        </small>

                    <?php else: ?>

                        <select class="form-select" id="id_utilisateur"
                                name="id_utilisateur" required>
                            <option value="">-- Choisir un déclarant --</option>

                            <?php foreach ($utilisateurs as $u): ?>
                                <option value="<?= (int)$u['id_utilisateur'] ?>"
                                    <?= $valeurs['id_utilisateur'] == $u['id_utilisateur'] ? 'selected' : '' ?>>
                                    <?= e($u['prenom_utilisateur'] . ' ' . $u['nom_utilisateur']) ?>
                                    (<?= e($u['role']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <small class="text-muted">
                            Votre compte est sélectionné par défaut. Vous pouvez choisir une autre personne.
                        </small>

                    <?php endif; ?>
                </div>

                <div class="mb-4">
                    <label for="description" class="form-label">
                        Description du problème <span class="text-danger">*</span>
                    </label>

                    <textarea class="form-control" id="description"
                              name="description" rows="4" maxlength="5000"
                              required><?= e($valeurs['description']) ?></textarea>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        Enregistrer l'incident
                    </button>

                    <a href="liste.php" class="btn btn-outline-secondary">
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
