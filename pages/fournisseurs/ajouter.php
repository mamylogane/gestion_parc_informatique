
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
// CSRF
// --------------------------------------------------

if (empty($_SESSION['csrf_fournisseur_ajout'])) {
    $_SESSION['csrf_fournisseur_ajout'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_fournisseur_ajout'];

$erreurs = [];

$nom = '';
$email = '';
$contact = '';
$adresse = '';

// --------------------------------------------------
// TRAITEMENT DU FORMULAIRE
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nom = postString('nom_fournisseur');
    $email = postString('email_fournisseur');
    $contact = postString('contact');
    $adresse = postString('adresse');
    $token = postString('csrf_token');

    // Vérification CSRF
    if (
        empty($_SESSION['csrf_fournisseur_ajout']) ||
        $token === '' ||
        !hash_equals($_SESSION['csrf_fournisseur_ajout'], $token)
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
    if ($contact !== '' && longueurTexte($contact) > 30) {
        $erreurs[] = "Le contact ne doit pas dépasser 30 caractères.";
    }

    // --------------------------------------------------
    // INSERTION
    // --------------------------------------------------

    if (empty($erreurs)) {

        try {

            $stmt = $pdo->prepare("
                INSERT INTO fournisseur (
                    nom_fournisseur,
                    email_fournisseur,
                    contact,
                    adresse
                ) VALUES (
                    :nom,
                    :email,
                    :contact,
                    :adresse
                )
            ");

            $stmt->execute([
                ':nom' => $nom,
                ':email' => $email !== '' ? $email : null,
                ':contact' => $contact !== '' ? $contact : null,
                ':adresse' => $adresse !== '' ? $adresse : null
            ]);

            // Renouvellement du jeton CSRF
            $_SESSION['csrf_fournisseur_ajout'] =
                bin2hex(random_bytes(32));

            header('Location: liste.php?success=ajoute');
            exit;

        } catch (PDOException $e) {

            error_log(
                'Erreur ajout fournisseur : ' . $e->getMessage()
            );

            $erreurs[] =
                "Une erreur est survenue lors de l'enregistrement du fournisseur.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Ajouter un fournisseur - DSIC</title>

    <link rel="stylesheet"
          href="../../assets/bootstrap/css/bootstrap.min.css">

    <style>
        body {
            background-color: #f5f7fa;
        }

        .container-fluid {
            padding: 25px;
        }

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
        }

        .card-header {
            background: #fff;
            border-bottom: 1px solid #eee;
            border-radius: 12px 12px 0 0 !important;
        }

        .form-label {
            font-weight: 600;
            color: #344054;
        }

        .form-control {
            border-radius: 8px;
            padding: 10px 12px;
        }

        .required {
            color: #dc3545;
        }

        .btn {
            border-radius: 8px;
        }
    </style>
</head>

<body>

<div class="container-fluid">

    <!-- EN-TÊTE -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">

        <div>
            <h3 class="fw-bold mb-1">
                Ajouter un fournisseur
            </h3>

            <p class="text-muted mb-0">
                Enregistrer un nouveau partenaire dans le système.
            </p>
        </div>

        <a href="liste.php" class="btn btn-outline-secondary">
            ← Retour à la liste
        </a>

    </div>

    <!-- MESSAGES D'ERREUR -->
    <?php if (!empty($erreurs)): ?>

        <div class="alert alert-danger alert-dismissible fade show" role="alert">

            <strong>Veuillez corriger les erreurs suivantes :</strong>

            <ul class="mb-0 mt-2">
                <?php foreach ($erreurs as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Fermer">
            </button>

        </div>

    <?php endif; ?>

    <!-- FORMULAIRE -->
    <div class="card">

        <div class="card-header p-3">
            <h5 class="fw-semibold mb-0">
                Informations du fournisseur
            </h5>
        </div>

        <div class="card-body p-4">

            <form method="POST" action="ajouter.php">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($csrfToken) ?>">

                <div class="row g-3">

                    <!-- NOM -->
                    <div class="col-md-6">

                        <label for="nom_fournisseur" class="form-label">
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
                            placeholder="Ex : Société informatique"
                            required
                        >

                    </div>

                    <!-- CONTACT -->
                    <div class="col-md-6">

                        <label for="contact" class="form-label">
                            Contact téléphonique
                        </label>

                        <input
                            type="text"
                            id="contact"
                            name="contact"
                            class="form-control"
                            value="<?= e($contact) ?>"
                            maxlength="30"
                            placeholder="Ex : 034 00 000 00"
                        >

                    </div>

                    <!-- EMAIL -->
                    <div class="col-md-6">

                        <label for="email_fournisseur" class="form-label">
                            Adresse e-mail
                        </label>

                        <input
                            type="email"
                            id="email_fournisseur"
                            name="email_fournisseur"
                            class="form-control"
                            value="<?= e($email) ?>"
                            maxlength="150"
                            placeholder="Ex : contact@entreprise.mg"
                        >

                    </div>

                    <!-- ADRESSE -->
                    <div class="col-12">

                        <label for="adresse" class="form-label">
                            Adresse
                        </label>

                        <textarea
                            id="adresse"
                            name="adresse"
                            class="form-control"
                            rows="3"
                            placeholder="Adresse ou localisation du fournisseur..."
                        ><?= e($adresse) ?></textarea>

                    </div>

                </div>

                <hr class="my-4">

                <!-- BOUTONS -->
                <div class="d-flex justify-content-end flex-wrap gap-2">

                    <a href="liste.php"
                       class="btn btn-light border">
                        Annuler
                    </a>

                    <button type="submit" class="btn btn-primary">
                        Enregistrer le fournisseur
                    </button>

                </div>

            </form>

        </div>
    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>