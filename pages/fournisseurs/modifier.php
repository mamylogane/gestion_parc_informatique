
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien']);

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

function postString($key) {
    return isset($_POST[$key]) && is_string($_POST[$key])
        ? trim($_POST[$key])
        : '';
}

function longueurTexte($texte) {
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
// CHARGEMENT DU FOURNISSEUR
// --------------------------------------------------

try {
    $stmt = $pdo->prepare("
        SELECT
            id_fournisseur,
            nom_fournisseur,
            email_fournisseur,
            contact,
            adresse
        FROM fournisseur
        WHERE id_fournisseur = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);
    $f = $stmt->fetch();

    if (!$f) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

} catch (PDOException $e) {
    error_log('Erreur chargement modif fournisseur : ' . $e->getMessage());

    http_response_code(500);
    die('Une erreur technique est survenue.');
}

// --------------------------------------------------
// CSRF ET VARIABLES
// --------------------------------------------------

if (
    empty($_SESSION['csrf_fournisseur_modif']) ||
    !is_string($_SESSION['csrf_fournisseur_modif'])
) {
    $_SESSION['csrf_fournisseur_modif'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_fournisseur_modif'];

$erreurs = [];

$nom = $f['nom_fournisseur'];
$email = $f['email_fournisseur'] ?? '';
$contact = $f['contact'] ?? '';
$adresse = $f['adresse'] ?? '';

// --------------------------------------------------
// TRAITEMENT DU FORMULAIRE
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idPost = filter_var(
        $_POST['id_fournisseur'] ?? null,
        FILTER_VALIDATE_INT
    );

    $nom = postString('nom_fournisseur');
    $email = postString('email_fournisseur');
    $contact = postString('contact');
    $adresse = postString('adresse');

    $token = $_POST['csrf_token'] ?? '';

    // Vérification de l'identifiant
    if (!$idPost || $idPost !== $id) {
        $erreurs[] = "Identifiant du fournisseur invalide.";
    }

    // Vérification CSRF
    if (
        !is_string($token) ||
        !hash_equals($csrfToken, $token)
    ) {
        $erreurs[] = "Jeton de sécurité invalide. Rechargez la page.";
    }

    // Validation du nom
    if ($nom === '') {
        $erreurs[] = "Le nom du fournisseur est obligatoire.";
    } elseif (longueurTexte($nom) > 150) {
        $erreurs[] = "Le nom ne doit pas dépasser 150 caractères.";
    }

    // Validation de l'e-mail
    if ($email !== '') {
        if (longueurTexte($email) > 150) {
            $erreurs[] = "L'e-mail ne doit pas dépasser 150 caractères.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreurs[] = "Le format de l'e-mail est invalide.";
        }
    }

    // Validation du contact
    if (longueurTexte($contact) > 30) {
        $erreurs[] = "Le contact ne doit pas dépasser 30 caractères.";
    }

    // Validation de l'adresse (colonne TEXT)
    if (longueurTexte($adresse) > 65535) {
        $erreurs[] = "L'adresse est trop longue.";
    }

    // --------------------------------------------------
    // MISE A JOUR
    // --------------------------------------------------

    if (empty($erreurs)) {

        try {
            $stmtUpdate = $pdo->prepare("
                UPDATE fournisseur
                SET
                    nom_fournisseur = :nom,
                    email_fournisseur = :email,
                    contact = :contact,
                    adresse = :adresse
                WHERE id_fournisseur = :id
            ");

            $stmtUpdate->execute([
                ':nom' => $nom,
                ':email' => $email !== '' ? $email : null,
                ':contact' => $contact !== '' ? $contact : null,
                ':adresse' => $adresse !== '' ? $adresse : null,
                ':id' => $id
            ]);

            // Renouvellement du token CSRF
            $_SESSION['csrf_fournisseur_modif'] = bin2hex(random_bytes(32));

            header('Location: details.php?id=' . $id . '&success=modifie');
            exit;

        } catch (PDOException $e) {
            error_log('Erreur modification fournisseur : ' . $e->getMessage());

            $erreurs[] = "Une erreur est survenue lors de la modification.";
        }
    }
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Modifier fournisseur - DSIC</title>

    <link rel="stylesheet" href="../../assets/bootstrap/css/bootstrap.min.css">

    <style>
        body {
            background-color: #f5f7fa;
        }

        .container {
            padding-top: 25px;
            padding-bottom: 25px;
        }

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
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

<div class="container">

    <!-- EN-TETE -->

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">

        <div>
            <h3 class="fw-bold mb-1">
                Modifier le fournisseur
            </h3>

            <p class="text-muted mb-0">
                Mettre à jour les informations du partenaire.
            </p>
        </div>

        <a href="details.php?id=<?= (int)$id ?>"
           class="btn btn-outline-secondary">
            Retour aux détails
        </a>

    </div>

    <!-- ERREURS -->

    <?php if (!empty($erreurs)): ?>

        <div class="alert alert-danger alert-dismissible fade show">

            <strong>Veuillez corriger les erreurs suivantes :</strong>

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
                  action="modifier.php?id=<?= (int)$id ?>"
                  autocomplete="off">

                <input
                    type="hidden"
                    name="id_fournisseur"
                    value="<?= (int)$id ?>"
                >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($csrfToken) ?>"
                >

                <div class="row g-3">

                    <!-- NOM -->

                    <div class="col-md-6">

                        <label class="form-label" for="nom_fournisseur">
                            Nom du fournisseur
                            <span class="required">*</span>
                        </label>

                        <input
                            type="text"
                            id="nom_fournisseur"
                            name="nom_fournisseur"
                            class="form-control"
                            value="<?= e($nom) ?>"
                            maxlength="150"
                            required
                        >

                    </div>

                    <!-- CONTACT -->

                    <div class="col-md-6">

                        <label class="form-label" for="contact">
                            Contact téléphonique
                        </label>

                        <input
                            type="text"
                            id="contact"
                            name="contact"
                            class="form-control"
                            value="<?= e($contact) ?>"
                            maxlength="30"
                        >

                    </div>

                    <!-- EMAIL -->

                    <div class="col-md-6">

                        <label class="form-label" for="email_fournisseur">
                            Adresse e-mail
                        </label>

                        <input
                            type="email"
                            id="email_fournisseur"
                            name="email_fournisseur"
                            class="form-control"
                            value="<?= e($email) ?>"
                            maxlength="150"
                        >

                    </div>

                    <!-- ADRESSE -->

                    <div class="col-12">

                        <label class="form-label" for="adresse">
                            Adresse
                        </label>

                        <textarea
                            id="adresse"
                            name="adresse"
                            class="form-control"
                            rows="3"
                        ><?= e($adresse) ?></textarea>

                    </div>

                </div>

                <hr class="my-4">

                <!-- BOUTONS -->

                <div class="d-flex justify-content-end flex-wrap gap-2">

                    <a href="details.php?id=<?= (int)$id ?>"
                       class="btn btn-light border">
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