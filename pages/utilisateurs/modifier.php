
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
// IDENTIFIANT
// --------------------------------------------------

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: liste.php?erreur=id_invalide');
    exit;
}

// --------------------------------------------------
// CONSTANTES
// --------------------------------------------------

$rolesAutorises = ['Admin', 'Technicien', 'Agent'];

// --------------------------------------------------
// CSRF
// --------------------------------------------------

if (empty($_SESSION['csrf_utilisateur_modif'])) {
    $_SESSION['csrf_utilisateur_modif'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_utilisateur_modif'];

// --------------------------------------------------
// CHARGEMENT DE L'UTILISATEUR
// --------------------------------------------------

$utilisateur = null;
$services = [];
$erreurChargement = false;
$erreurChargementServices = false;

try {

    $stmt = $pdo->prepare("
        SELECT
            u.id_utilisateur,
            u.nom_utilisateur,
            u.prenom_utilisateur,
            u.role,
            u.email_utilisateur,
            u.id_service,
            s.nom_service
        FROM utilisateur u
        INNER JOIN service s
            ON u.id_service = s.id_service
        WHERE u.id_utilisateur = :id
        LIMIT 1
    ");

    $stmt->execute([
        ':id' => $id
    ]);

    $utilisateur = $stmt->fetch();

    if (!$utilisateur) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

} catch (PDOException $ex) {

    error_log(
        'Erreur chargement utilisateur : ' . $ex->getMessage()
    );

    $erreurChargement = true;
}

// --------------------------------------------------
// CHARGEMENT DES SERVICES
// --------------------------------------------------

if (!$erreurChargement) {

    try {

        $services = $pdo->query("
            SELECT id_service, nom_service
            FROM service
            ORDER BY nom_service ASC
        ")->fetchAll();

    } catch (PDOException $ex) {

        error_log(
            'Erreur chargement services utilisateur : ' .
            $ex->getMessage()
        );

        $erreurChargementServices = true;
    }
}

// --------------------------------------------------
// VARIABLES
// --------------------------------------------------

$erreurs = [];

$nom = $utilisateur['nom_utilisateur'] ?? '';
$prenom = $utilisateur['prenom_utilisateur'] ?? '';
$role = $utilisateur['role'] ?? 'Agent';
$email = $utilisateur['email_utilisateur'] ?? '';
$idService = (string)($utilisateur['id_service'] ?? '');

// --------------------------------------------------
// TRAITEMENT
// --------------------------------------------------

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    !$erreurChargement &&
    !$erreurChargementServices
) {

    $nom = postString('nom_utilisateur');
    $prenom = postString('prenom_utilisateur');
    $role = postString('role');
    $email = postString('email_utilisateur');
    $idService = postString('id_service');
    $token = postString('csrf_token');

    $idPost = filter_var(
        $_POST['id_utilisateur'] ?? null,
        FILTER_VALIDATE_INT
    );

    $motDePasse = (
        isset($_POST['mot_de_passe']) &&
        is_string($_POST['mot_de_passe'])
    ) ? $_POST['mot_de_passe'] : '';

    $confirmation = (
        isset($_POST['mot_de_passe_confirm']) &&
        is_string($_POST['mot_de_passe_confirm'])
    ) ? $_POST['mot_de_passe_confirm'] : '';

    $changerMotDePasse = ($motDePasse !== '');

    // --------------------------------------------------
    // 1. IDENTIFIANT ET CSRF
    // --------------------------------------------------

    if (
        !$idPost ||
        (int)$idPost !== (int)$id
    ) {
        $erreurs[] = "Identifiant utilisateur invalide.";
    }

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

    if ($email === '') {

        $erreurs[] = "L'email est obligatoire.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $erreurs[] = "Le format de l'email est invalide.";

    } elseif (longueur($email) > 150) {

        $erreurs[] = "L'email ne doit pas dépasser 150 caractères.";

    } else {

        $emailValide = true;
    }

    if ($emailValide) {

        try {

            $stmtEmail = $pdo->prepare("
                SELECT id_utilisateur
                FROM utilisateur
                WHERE email_utilisateur = :email
                  AND id_utilisateur <> :id
                LIMIT 1
            ");

            $stmtEmail->execute([
                ':email' => $email,
                ':id' => $id
            ]);

            if ($stmtEmail->fetch()) {
                $erreurs[] = "Cet email est déjà utilisé par un autre utilisateur.";
            }

        } catch (PDOException $ex) {

            error_log(
                'Erreur vérification email utilisateur : ' .
                $ex->getMessage()
            );

            $erreurs[] =
                "Impossible de vérifier l'adresse email pour le moment.";
        }
    }

    // --------------------------------------------------
    // 5. MOT DE PASSE FACULTATIF
    // --------------------------------------------------

    if ($changerMotDePasse) {

        if (strlen($motDePasse) < 8) {

            $erreurs[] = "Le mot de passe doit contenir au moins 8 caractères.";

        } elseif (strlen($motDePasse) > 72) {

            $erreurs[] = "Le mot de passe ne doit pas dépasser 72 octets.";
        }

        if ($confirmation === '') {

            $erreurs[] = "Veuillez confirmer le mot de passe.";

        } elseif ($motDePasse !== $confirmation) {

            $erreurs[] = "Les mots de passe ne correspondent pas.";
        }

    } elseif ($confirmation !== '') {

        $erreurs[] =
            "Veuillez saisir le nouveau mot de passe avant sa confirmation.";
    }

    // --------------------------------------------------
    // 6. SERVICE
    // --------------------------------------------------

    $idServiceInt = filter_var(
        $idService,
        FILTER_VALIDATE_INT
    );

    if (!$idServiceInt || $idServiceInt < 1) {

        $erreurs[] = "Veuillez sélectionner un service.";

    } else {

        try {

            $stmtServ = $pdo->prepare("
                SELECT id_service
                FROM service
                WHERE id_service = :id
                LIMIT 1
            ");

            $stmtServ->execute([
                ':id' => $idServiceInt
            ]);

            if (!$stmtServ->fetch()) {
                $erreurs[] = "Le service sélectionné n'existe plus.";
            }

        } catch (PDOException $ex) {

            error_log(
                'Erreur vérification service utilisateur : ' .
                $ex->getMessage()
            );

            $erreurs[] =
                "Impossible de vérifier le service sélectionné pour le moment.";
        }
    }

    // --------------------------------------------------
    // 7. MISE À JOUR
    // --------------------------------------------------

    if (empty($erreurs)) {

        try {

            $pdo->beginTransaction();

            if ($changerMotDePasse) {

                $hash = password_hash(
                    $motDePasse,
                    PASSWORD_DEFAULT
                );

                if ($hash === false) {
                    throw new RuntimeException(
                        "Échec du hachage du mot de passe."
                    );
                }

                $stmt = $pdo->prepare("
                    UPDATE utilisateur
                    SET
                        nom_utilisateur = :nom,
                        prenom_utilisateur = :prenom,
                        role = :role,
                        email_utilisateur = :email,
                        id_service = :id_service,
                        mot_de_passe = :mot_de_passe
                    WHERE id_utilisateur = :id
                ");

                $stmt->execute([
                    ':nom' => $nom,
                    ':prenom' => $prenom,
                    ':role' => $role,
                    ':email' => $email,
                    ':id_service' => $idServiceInt,
                    ':mot_de_passe' => $hash,
                    ':id' => $id
                ]);

            } else {

                $stmt = $pdo->prepare("
                    UPDATE utilisateur
                    SET
                        nom_utilisateur = :nom,
                        prenom_utilisateur = :prenom,
                        role = :role,
                        email_utilisateur = :email,
                        id_service = :id_service
                    WHERE id_utilisateur = :id
                ");

                $stmt->execute([
                    ':nom' => $nom,
                    ':prenom' => $prenom,
                    ':role' => $role,
                    ':email' => $email,
                    ':id_service' => $idServiceInt,
                    ':id' => $id
                ]);
            }

            $pdo->commit();

            // Renouvellement du token

            $_SESSION['csrf_utilisateur_modif'] =
                bin2hex(random_bytes(32));

            header(
                'Location: details.php?id=' .
                $id .
                '&success=modifie'
            );

            exit;

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erreur modification utilisateur : ' .
                $ex->getMessage()
            );

            if ($ex->getCode() === '23000') {

                $erreurs[] = "Cet email est déjà utilisé ou une contrainte empêche la modification.";

            } else {

                $erreurs[] =
                    "Une erreur est survenue lors de la modification.";
            }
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

    <title>Modifier l'utilisateur - DSIC</title>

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

        .separator {
            border-top: 1px dashed #dee2e6;
            margin: 20px 0;
            padding-top: 10px;
        }

    </style>

</head>

<body>

<div class="container py-4" style="max-width: 800px;">

    <!-- EN-TÊTE -->

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">

        <div>

            <h3 class="fw-bold mb-1">
                Modifier l'utilisateur
            </h3>

            <p class="text-muted mb-0">
                Mise à jour des informations du compte.
            </p>

        </div>

        <a href="details.php?id=<?= (int)$id ?>"
           class="btn btn-outline-secondary">

            ← Retour aux détails

        </a>

    </div>

    <!-- ERREUR DE CHARGEMENT -->

    <?php if ($erreurChargement): ?>

        <div class="alert alert-danger">
            Impossible de charger les données de l'utilisateur.
        </div>

    <?php elseif ($erreurChargementServices): ?>

        <div class="alert alert-warning">
            Impossible de charger les services. Veuillez réessayer ultérieurement.
        </div>

    <?php else: ?>

        <!-- ERREURS DE VALIDATION -->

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

                <form method="POST"
                      action="modifier.php?id=<?= (int)$id ?>">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($csrfToken) ?>">

                    <input type="hidden"
                           name="id_utilisateur"
                           value="<?= (int)$id ?>">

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

                        <!-- SERVICE -->

                        <div class="col-12">

                            <label class="form-label">
                                Service d'affectation <span class="required">*</span>
                            </label>

                            <select name="id_service"
                                    class="form-select"
                                    required>

                                <?php foreach ($services as $s): ?>

                                    <option value="<?= (int)$s['id_service'] ?>"
                                        <?= (string)$idService === (string)$s['id_service'] ? 'selected' : '' ?>>

                                        <?= e($s['nom_service']) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <!-- MOT DE PASSE -->

                        <div class="col-12 separator">

                            <h6 class="fw-bold text-muted mb-3">

                                Changer le mot de passe

                            </h6>

                            <small class="text-muted">
                                Laissez les deux champs vides pour conserver le mot de passe actuel.
                            </small>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Nouveau mot de passe
                            </label>

                            <input type="password"
                                   name="mot_de_passe"
                                   class="form-control"
                                   minlength="8"
                                   maxlength="72"
                                   autocomplete="new-password">

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Confirmation
                            </label>

                            <input type="password"
                                   name="mot_de_passe_confirm"
                                   class="form-control"
                                   minlength="8"
                                   maxlength="72"
                                   autocomplete="new-password">

                        </div>

                    </div>

                    <hr class="my-4">

                    <!-- BOUTONS -->

                    <div class="d-flex justify-content-end gap-2">

                        <a href="details.php?id=<?= (int)$id ?>"
                           class="btn btn-light border">

                            Annuler

                        </a>

                        <button type="submit"
                                class="btn btn-primary">

                            Enregistrer les modifications

                        </button>

                    </div>

                </form>

            </div>

        </div>

    <?php endif; ?>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>