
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

function dateValide($date) {
    if ($date === '') {
        return false;
    }

    $d = DateTime::createFromFormat('!Y-m-d', $date);

    return $d !== false && $d->format('Y-m-d') === $date;
}

// --------------------------------------------------
// CSRF
// --------------------------------------------------

if (empty($_SESSION['csrf_consommable_ajout'])) {
    $_SESSION['csrf_consommable_ajout'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_consommable_ajout'];

// --------------------------------------------------
// VARIABLES
// --------------------------------------------------

$erreurs = [];

$nom = '';
$type = '';
$stockActuel = '0';
$stockMinimum = '0';
$dateAjout = date('Y-m-d');

// Valeur maximale d'un INT signé MySQL
$stockMax = 2147483647;

// --------------------------------------------------
// TRAITEMENT DU FORMULAIRE
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nom = postString('nom_consommable');
    $type = postString('type_consommable');
    $stockActuel = postString('stock_actuel');
    $stockMinimum = postString('stock_minimum');
    $dateAjout = postString('date_ajout');
    $token = postString('csrf_token');

    // Vérification CSRF
    if (
        $token === '' ||
        !hash_equals($csrfToken, $token)
    ) {
        $erreurs[] = "Jeton de sécurité invalide. Rechargez la page.";
    }

    // Nom
    if ($nom === '') {
        $erreurs[] = "Le nom du consommable est obligatoire.";
    } elseif (mb_strlen($nom, 'UTF-8') > 150) {
        $erreurs[] = "Le nom ne doit pas dépasser 150 caractères.";
    }

    // Type
    if (
        $type !== '' &&
        mb_strlen($type, 'UTF-8') > 100
    ) {
        $erreurs[] = "Le type ne doit pas dépasser 100 caractères.";
    }

    // Stock actuel
    if (!ctype_digit($stockActuel)) {
        $erreurs[] = "Le stock actuel doit être un nombre entier positif ou zéro.";
    } elseif ((float)$stockActuel > $stockMax) {
        $erreurs[] = "Le stock actuel dépasse la valeur maximale autorisée.";
    }

    // Stock minimum
    if (!ctype_digit($stockMinimum)) {
        $erreurs[] = "Le stock minimum doit être un nombre entier positif ou zéro.";
    } elseif ((float)$stockMinimum > $stockMax) {
        $erreurs[] = "Le stock minimum dépasse la valeur maximale autorisée.";
    }

    // Date
    if (!dateValide($dateAjout)) {
        $erreurs[] = "La date d'ajout est invalide.";
    }

    // --------------------------------------------------
    // ENREGISTREMENT
    // --------------------------------------------------

    if (empty($erreurs)) {

        try {

            $pdo->beginTransaction();

            // 1. Ajouter le consommable
            $stmt = $pdo->prepare("
                INSERT INTO consommable (
                    nom_consommable,
                    type_consommable,
                    stock_actuel,
                    stock_minimum,
                    date_ajout
                ) VALUES (
                    :nom,
                    :type,
                    :stock_actuel,
                    :stock_minimum,
                    :date_ajout
                )
            ");

            $stmt->execute([
                ':nom' => $nom,
                ':type' => $type !== '' ? $type : null,
                ':stock_actuel' => (int)$stockActuel,
                ':stock_minimum' => (int)$stockMinimum,
                ':date_ajout' => $dateAjout
            ]);

            // Récupérer l'identifiant créé
            $idConsommable = (int)$pdo->lastInsertId();

            // 2. Enregistrer le stock initial comme une entrée
            if ((int)$stockActuel > 0) {

                $stmtMouvement = $pdo->prepare("
                    INSERT INTO mouvement_consommable (
                        id_consommable,
                        id_utilisateur,
                        type_mouvement,
                        quantite,
                        motif
                    ) VALUES (
                        :id_consommable,
                        :id_utilisateur,
                        'Entree',
                        :quantite,
                        :motif
                    )
                ");

                $stmtMouvement->execute([
                    ':id_consommable' => $idConsommable,
                    ':id_utilisateur' => (int)$_SESSION['user_id'],
                    ':quantite' => (int)$stockActuel,
                    ':motif' => 'Stock initial'
                ]);
            }

            // 3. Valider les deux opérations
            $pdo->commit();

            // Renouveler le jeton CSRF
            $_SESSION['csrf_consommable_ajout'] = bin2hex(random_bytes(32));

            header('Location: liste.php?success=ajoute');
            exit;

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erreur ajout consommable : ' . $e->getMessage()
            );

            $erreurs[] = "Une erreur est survenue lors de l'enregistrement. Veuillez réessayer.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Ajouter un consommable - DSIC</title>

    <link rel="stylesheet" href="../../assets/bootstrap/css/bootstrap.min.css">

    <style>
        body {
            background-color: #f5f7fa;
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

<div class="container py-4">

    <!-- EN-TÊTE -->

    <div class="d-flex justify-content-between align-items-center mb-4">

        <div>
            <h3 class="fw-bold mb-1">
                Ajouter un consommable
            </h3>

            <p class="text-muted mb-0">
                Enregistrer un nouvel article dans le stock
                (encre, toner, papier, etc.).
            </p>
        </div>

        <a href="liste.php" class="btn btn-outline-secondary">
            ← Retour à la liste
        </a>

    </div>

    <!-- ERREURS -->

    <?php if (!empty($erreurs)): ?>

        <div class="alert alert-danger alert-dismissible fade show">

            <strong>
                Veuillez corriger les erreurs suivantes :
            </strong>

            <ul class="mb-0 mt-2">

                <?php foreach ($erreurs as $err): ?>

                    <li><?= e($err) ?></li>

                <?php endforeach; ?>

            </ul>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <!-- FORMULAIRE -->

    <div class="card">

        <div class="card-body p-4">

            <form method="POST" action="ajouter.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($csrfToken) ?>"
                >

                <div class="row g-3">

                    <!-- NOM -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Nom du consommable
                            <span class="required">*</span>
                        </label>

                        <input
                            type="text"
                            name="nom_consommable"
                            class="form-control"
                            value="<?= e($nom) ?>"
                            maxlength="150"
                            placeholder="Ex : Toner HP 85A"
                            required
                        >

                    </div>

                    <!-- TYPE -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Type de consommable
                        </label>

                        <input
                            type="text"
                            name="type_consommable"
                            class="form-control"
                            value="<?= e($type) ?>"
                            maxlength="100"
                            placeholder="Ex : Encre, Toner, Papier"
                        >

                    </div>

                    <!-- STOCK ACTUEL -->

                    <div class="col-md-4">

                        <label class="form-label">
                            Stock actuel
                            <span class="required">*</span>
                        </label>

                        <input
                            type="number"
                            name="stock_actuel"
                            class="form-control"
                            value="<?= e($stockActuel) ?>"
                            min="0"
                            max="<?= $stockMax ?>"
                            required
                        >

                    </div>

                    <!-- STOCK MINIMUM -->

                    <div class="col-md-4">

                        <label class="form-label">
                            Stock minimum (alerte)
                            <span class="required">*</span>
                        </label>

                        <input
                            type="number"
                            name="stock_minimum"
                            class="form-control"
                            value="<?= e($stockMinimum) ?>"
                            min="0"
                            max="<?= $stockMax ?>"
                            required
                        >

                        <small class="text-muted">
                            Déclenche une alerte lorsque le stock atteint ce seuil.
                        </small>

                    </div>

                    <!-- DATE -->

                    <div class="col-md-4">

                        <label class="form-label">
                            Date d'ajout
                            <span class="required">*</span>
                        </label>

                        <input
                            type="date"
                            name="date_ajout"
                            class="form-control"
                            value="<?= e($dateAjout) ?>"
                            required
                        >

                    </div>

                </div>

                <hr class="my-4">

                <div class="alert alert-info">
                    <strong>Information :</strong>
                    Si le stock initial est supérieur à zéro,
                    une entrée sera automatiquement enregistrée
                    dans l'historique des mouvements.
                </div>

                <!-- BOUTONS -->

                <div class="d-flex justify-content-end gap-2">

                    <a
                        href="liste.php"
                        class="btn btn-light border">
                        Annuler
                    </a>

                    <button
                        type="submit"
                        class="btn btn-primary">
                        Enregistrer le consommable
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>