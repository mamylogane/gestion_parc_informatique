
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

function postString($k) {
    return isset($_POST[$k]) && is_string($_POST[$k])
        ? trim($_POST[$k])
        : '';
}

function longueur($texte) {
    return function_exists('mb_strlen')
        ? mb_strlen($texte, 'UTF-8')
        : strlen($texte);
}

// --------------------------------------------------
// CONSTANTES
// --------------------------------------------------

$rolesAutorises = ['Admin', 'Technicien', 'Agent'];

// --------------------------------------------------
// CSRF
// --------------------------------------------------

if (empty($_SESSION['csrf_utilisateur_ajout'])) {
    $_SESSION['csrf_utilisateur_ajout'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_utilisateur_ajout'];

// --------------------------------------------------
// CHARGEMENT DES SERVICES
// --------------------------------------------------

$services = [];
$erreurChargementServices = false;

try {

    $services = $pdo->query("
        SELECT id_service, nom_service
        FROM service
        ORDER BY nom_service ASC
    ")->fetchAll();

} catch (PDOException $ex) {

    error_log(
        'Erreur chargement services : ' . $ex->getMessage()
    );

    $erreurChargementServices = true;
}

// --------------------------------------------------
// VARIABLES
// --------------------------------------------------

$erreurs = [];

$nom = '';
$prenom = '';
$role = 'Agent';
$email = '';
$idService = '';

// --------------------------------------------------
// TRAITEMENT
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nom = postString('nom_utilisateur');
    $prenom = postString('prenom_utilisateur');
    $role = postString('role');
    $email = postString('email_utilisateur');

    $motDePasse = (
        isset($_POST['mot_de_passe']) &&
        is_string($_POST['mot_de_passe'])
    ) ? $_POST['mot_de_passe'] : '';

    $confirmation = (
        isset($_POST['mot_de_passe_confirm']) &&
        is_string($_POST['mot_de_passe_confirm'])
    ) ? $_POST['mot_de_passe_confirm'] : '';

    $idService = postString('id_service');
    $token = postString('csrf_token');

    // --------------------------------------------------
    // 1. CSRF
    // --------------------------------------------------

    if (
        $token === '' ||
        !hash_equals($csrfToken, $token)
    ) {
        $erreurs[] = "Jeton de sécurité invalide. Rechargez la page.";
    }

    // --------------------------------------------------
    // 2. NOM ET PRÉNOM
    // --------------------------------------------------

    if ($nom === '') {

        $erreurs[] = "Le nom est obligatoire.";

    } elseif (longueur($nom) > 100) {

        $erreurs[] = "Le nom ne doit pas dépasser 100 caractères.";
    }

    if ($prenom === '') {

        $erreurs[] = "Le prénom est obligatoire.";

    } elseif (longueur($prenom) > 100) {

        $erreurs[] = "Le prénom ne doit pas dépasser 100 caractères.";
    }

    // --------------------------------------------------
    // 3. RÔLE
    // --------------------------------------------------

    if (!in_array($role, $rolesAutorises, true)) {
        $erreurs[] = "Le rôle sélectionné est invalide.";
    }

    // --------------------------------------------------
    // 4. EMAIL
    // --------------------------------------------------

    $emailValide = false;
    $emailVerificationOK = true;

    if ($email === '') {

        $erreurs[] = "L'email est obligatoire.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $erreurs[] = "Le format de l'email est invalide.";

    } elseif (longueur($email) > 150) {

        $erreurs[] = "L'email ne doit pas dépasser 150 caractères.";

    } else {

        $emailValide = true;
    }

    // Vérification de l'unicité

    if ($emailValide) {

        try {

            $stmt = $pdo->prepare("
                SELECT id_utilisateur
                FROM utilisateur
                WHERE email_utilisateur = :email
                LIMIT 1
            ");

            $stmt->execute([
                ':email' => $email
            ]);

            if ($stmt->fetch()) {
                $erreurs[] = "Cet email est déjà utilisé par un autre utilisateur.";
            }

        } catch (PDOException $ex) {

            error_log(
                'Erreur vérification email utilisateur : ' .
                $ex->getMessage()
            );

            $emailVerificationOK = false;

            $erreurs[] =
                "Impossible de vérifier l'adresse email pour le moment.";
        }
    }

    // --------------------------------------------------
    // 5. MOT DE PASSE
    // --------------------------------------------------

    if ($motDePasse === '') {

        $erreurs[] = "Le mot de passe est obligatoire.";

    } elseif (strlen($motDePasse) < 8) {

        $erreurs[] = "Le mot de passe doit contenir au moins 8 caractères.";

    } elseif (strlen($motDePasse) > 72) {

        $erreurs[] = "Le mot de passe ne doit pas dépasser 72 octets.";
    }

    if ($confirmation === '') {

        $erreurs[] = "Veuillez confirmer le mot de passe.";

    } elseif ($motDePasse !== $confirmation) {

        $erreurs[] = "Les mots de passe ne correspondent pas.";
    }

    // --------------------------------------------------
    // 6. SERVICE
    // --------------------------------------------------

    $idServiceInt = filter_var(
        $idService,
        FILTER_VALIDATE_INT
    );

    $serviceVerificationOK = true;

    if (!$idServiceInt || $idServiceInt < 1) {

        $erreurs[] = "Veuillez sélectionner un service.";

    } elseif ($erreurChargementServices) {

        $serviceVerificationOK = false;

        $erreurs[] =
            "Impossible de vérifier le service sélectionné.";

    } else {

        try {

            $stmt = $pdo->prepare("
                SELECT id_service
                FROM service
                WHERE id_service = :id
            ");

            $stmt->execute([
                ':id' => $idServiceInt
            ]);

            if (!$stmt->fetch()) {
                $erreurs[] = "Le service sélectionné n'existe plus.";
            }

        } catch (PDOException $ex) {

            error_log(
                'Erreur vérification service utilisateur : ' .
                $ex->getMessage()
            );

            $serviceVerificationOK = false;

            $erreurs[] =
                "Impossible de vérifier le service sélectionné.";
        }
    }

    // --------------------------------------------------
    // INSERTION
    // --------------------------------------------------

    if (empty($erreurs)) {

        try {

            // Hachage du mot de passe

            $hash = password_hash(
                $motDePasse,
                PASSWORD_DEFAULT
            );

            if ($hash === false) {
                throw new RuntimeException(
                    "Échec du hachage du mot de passe."
                );
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO utilisateur (
                    id_service,
                    nom_utilisateur,
                    prenom_utilisateur,
                    role,
                    email_utilisateur,
                    mot_de_passe
                ) VALUES (
                    :id_service,
                    :nom,
                    :prenom,
                    :role,
                    :email,
                    :mot_de_passe
                )
            ");

            $stmt->execute([
                ':id_service' => $idServiceInt,
                ':nom' => $nom,
                ':prenom' => $prenom,
                ':role' => $role,
                ':email' => $email,
                ':mot_de_passe' => $hash
            ]);

            $pdo->commit();

            // Renouvellement du token

            $_SESSION['csrf_utilisateur_ajout'] =
                bin2hex(random_bytes(32));

            header('Location: liste.php?success=ajoute');
            exit;

        } catch (PDOException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erreur ajout utilisateur : ' . $ex->getMessage()
            );

            if ($ex->getCode() === '23000') {

                $erreurs[] = "Cet email est déjà utilisé ou une contrainte empêche la création.";

            } else {

                $erreurs[] =
                    "Une erreur est survenue lors de la création.";
            }

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erreur création utilisateur : ' . $ex->getMessage()
            );

            $erreurs[] =
                "Impossible de créer le compte pour le moment.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Ajouter un utilisateur - DSIC</title>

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

        .form-label {
            font-weight: 600;
            color: #344054;
        }

        .required {
            color: #dc3545;
        }

    </style>

</head>

<body>

<div class="container py-4" style="max-width: 800px;">

    <!-- EN-TÊTE -->

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">

        <div>

            <h3 class="fw-bold mb-1">
                Nouvel utilisateur
            </h3>

            <p class="text-muted mb-0">
                Créer un compte d'accès à l'application.
            </p>

        </div>

        <a href="liste.php"
           class="btn btn-outline-secondary">

            ← Retour à la liste

        </a>

    </div>

    <!-- ERREUR DE CHARGEMENT DES SERVICES -->

    <?php if ($erreurChargementServices): ?>

        <div class="alert alert-warning">
            Impossible de charger les services. Veuillez réessayer plus tard.
        </div>

    <?php endif; ?>

    <!-- ERREURS -->

    <?php if (!empty($erreurs)): ?>

        <div class="alert alert-danger alert-dismissible fade show">

            <strong>Veuillez corriger les erreurs :</strong>

            <ul class="mb-0 mt-2">

                <?php foreach ($erreurs as $err): ?>

                    <li><?= e($err) ?></li>

                <?php endforeach; ?>

            </ul>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <!-- FORMULAIRE -->

    <div class="card">

        <div class="card-body p-4">

            <form method="POST" action="ajouter.php">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($csrfToken) ?>">

                <div class="row g-3">

                    <!-- NOM -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Nom <span class="required">*</span>
                        </label>

                        <input type="text"
                               name="nom_utilisateur"
                               class="form-control"
                               value="<?= e($nom) ?>"
                               maxlength="100"
                               required>

                    </div>

                    <!-- PRÉNOM -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Prénom <span class="required">*</span>
                        </label>

                        <input type="text"
                               name="prenom_utilisateur"
                               class="form-control"
                               value="<?= e($prenom) ?>"
                               maxlength="100"
                               required>

                    </div>

                    <!-- EMAIL -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Email <span class="required">*</span>
                        </label>

                        <input type="email"
                               name="email_utilisateur"
                               class="form-control"
                               value="<?= e($email) ?>"
                               maxlength="150"
                               required>

                    </div>

                    <!-- RÔLE -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Rôle <span class="required">*</span>
                        </label>

                        <select name="role"
                                class="form-select"
                                required>

                            <?php foreach ($rolesAutorises as $r): ?>

                                <option value="<?= e($r) ?>"
                                    <?= $role === $r ? 'selected' : '' ?>>

                                    <?= e($r) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <!-- MOT DE PASSE -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Mot de passe <span class="required">*</span>
                        </label>

                        <input type="password"
                               name="mot_de_passe"
                               class="form-control"
                               minlength="8"
                               maxlength="72"
                               autocomplete="new-password"
                               required>

                        <small class="text-muted">
                            Minimum 8 caractères.
                        </small>

                    </div>

                    <!-- CONFIRMATION -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Confirmation mot de passe <span class="required">*</span>
                        </label>

                        <input type="password"
                               name="mot_de_passe_confirm"
                               class="form-control"
                               minlength="8"
                               maxlength="72"
                               autocomplete="new-password"
                               required>

                    </div>

                    <!-- SERVICE -->

                    <div class="col-12">

                        <label class="form-label">
                            Service d'affectation <span class="required">*</span>
                        </label>

                        <select name="id_service"
                                class="form-select"
                                required
                                <?= $erreurChargementServices ? 'disabled' : '' ?>>

                            <option value="">
                                -- Sélectionner un service --
                            </option>

                            <?php foreach ($services as $s): ?>

                                <option value="<?= (int)$s['id_service'] ?>"
                                    <?= (string)$idService === (string)$s['id_service'] ? 'selected' : '' ?>>

                                    <?= e($s['nom_service']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                </div>

                <hr class="my-4">

                <!-- BOUTONS -->

                <div class="d-flex justify-content-end gap-2">

                    <a href="liste.php"
                       class="btn btn-light border">

                        Annuler

                    </a>

                    <button type="submit"
                            class="btn btn-primary"
                            <?= $erreurChargementServices ? 'disabled' : '' ?>>

                        Créer l'utilisateur

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>
