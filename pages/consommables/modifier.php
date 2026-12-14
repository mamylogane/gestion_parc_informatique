
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien']);

date_default_timezone_set('Indian/Antananarivo');

// --------------------------------------------------
// FONCTIONS
// --------------------------------------------------

function e($valeur) {
    return htmlspecialchars(
        (string)($valeur ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function postString($nom) {
    return isset($_POST[$nom]) && is_string($_POST[$nom])
        ? trim($_POST[$nom])
        : '';
}

function dateValide($date) {
    if ($date === '') {
        return true;
    }

    $objetDate = DateTime::createFromFormat('Y-m-d', $date);

    return $objetDate && $objetDate->format('Y-m-d') === $date;
}

// --------------------------------------------------
// IDENTIFIANT
// --------------------------------------------------

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header('Location: liste.php');
    exit;
}

// --------------------------------------------------
// CHARGEMENT DU CONSOMMABLE
// --------------------------------------------------

try {
    $stmt = $pdo->prepare("
        SELECT
            id_consommable,
            nom_consommable,
            type_consommable,
            stock_actuel,
            stock_minimum,
            date_ajout
        FROM consommable
        WHERE id_consommable = ?
    ");

    $stmt->execute([$id]);
    $consommable = $stmt->fetch();

    if (!$consommable) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

} catch (PDOException $e) {
    error_log($e->getMessage());
    die("Erreur lors du chargement du consommable.");
}

// --------------------------------------------------
// INITIALISATION
// --------------------------------------------------

$erreurs = [];

$nom = $consommable['nom_consommable'];
$type = $consommable['type_consommable'] ?? '';
$stockActuel = (int)$consommable['stock_actuel'];
$stockMinimum = (int)$consommable['stock_minimum'];
$dateAjout = $consommable['date_ajout'] ?? '';

if (empty($_SESSION['csrf_consommable_modif'])) {
    $_SESSION['csrf_consommable_modif'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf_consommable_modif'];

// --------------------------------------------------
// TRAITEMENT DU FORMULAIRE
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nom = postString('nom_consommable');
    $type = postString('type_consommable');
    $stockMinimumPost = postString('stock_minimum');
    $dateAjout = postString('date_ajout');

    $token = postString('csrf_token');
    $idPost = filter_var(
        $_POST['id_consommable'] ?? null,
        FILTER_VALIDATE_INT
    );

    // Vérification CSRF
    if (
        !is_string($token) ||
        !hash_equals($csrf, $token)
    ) {
        $erreurs[] = "Session expirée. Veuillez réessayer.";
    }

    // Vérification de l'identifiant
    if ($idPost !== $id) {
        $erreurs[] = "Identifiant du consommable invalide.";
    }

    // Nom
    if ($nom === '') {
        $erreurs[] = "Le nom du consommable est obligatoire.";
    } elseif (mb_strlen($nom, 'UTF-8') > 150) {
        $erreurs[] = "Le nom ne doit pas dépasser 150 caractères.";
    }

    // Type
    if (mb_strlen($type, 'UTF-8') > 100) {
        $erreurs[] = "Le type ne doit pas dépasser 100 caractères.";
    }

    // Stock minimum
    if (
        $stockMinimumPost === '' ||
        !ctype_digit($stockMinimumPost) ||
        (float)$stockMinimumPost > 2147483647
    ) {
        $erreurs[] = "Le stock minimum doit être un entier positif valide.";
    }

    // Date facultative
    if (!dateValide($dateAjout)) {
        $erreurs[] = "La date d'ajout est invalide.";
    }

    // --------------------------------------------------
    // MISE À JOUR
    // --------------------------------------------------

    if (empty($erreurs)) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                UPDATE consommable
                SET
                    nom_consommable = ?,
                    type_consommable = ?,
                    stock_minimum = ?,
                    date_ajout = ?
                WHERE id_consommable = ?
            ");

            $stmt->execute([
                $nom,
                $type !== '' ? $type : null,
                (int)$stockMinimumPost,
                $dateAjout !== '' ? $dateAjout : null,
                $id
            ]);

            // Vérifier l'existence même si aucune valeur n'a changé
            if ($stmt->rowCount() === 0) {
                $verif = $pdo->prepare("
                    SELECT id_consommable
                    FROM consommable
                    WHERE id_consommable = ?
                ");

                $verif->execute([$id]);

                if (!$verif->fetch()) {
                    throw new RuntimeException(
                        "Le consommable n'existe plus."
                    );
                }
            }

            $pdo->commit();

            // Renouvellement du token
            $_SESSION['csrf_consommable_modif'] =
                bin2hex(random_bytes(32));

            header(
                'Location: details.php?id=' . $id . '&success=modifie'
            );
            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());

            $erreurs[] =
                "Une erreur est survenue lors de la modification.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Modifier un consommable</title>

    <link rel="stylesheet"
          href="../../assets/bootstrap/css/bootstrap.min.css">
</head>

<body class="bg-light">

<div class="container py-4">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="mb-1">Modifier un consommable</h3>
            <p class="text-muted mb-0">
                Modification des informations du stock
            </p>
        </div>

        <a href="details.php?id=<?= (int)$id ?>"
           class="btn btn-outline-secondary">
            Retour
        </a>
    </div>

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

    <div class="card shadow-sm border-0">
        <div class="card-body p-4">

            <form method="POST">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($csrf) ?>">

                <input type="hidden"
                       name="id_consommable"
                       value="<?= (int)$id ?>">

                <div class="row g-3">

                    <div class="col-md-6">
                        <label class="form-label">
                            Nom du consommable
                            <span class="text-danger">*</span>
                        </label>

                        <input type="text"
                               name="nom_consommable"
                               class="form-control"
                               maxlength="150"
                               value="<?= e($nom) ?>"
                               required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">
                            Type de consommable
                        </label>

                        <input type="text"
                               name="type_consommable"
                               class="form-control"
                               maxlength="100"
                               value="<?= e($type) ?>"
                               placeholder="Ex : Encre, toner, câble...">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">
                            Stock actuel
                        </label>

                        <input type="number"
                               class="form-control"
                               value="<?= $stockActuel ?>"
                               readonly>

                        <small class="text-muted">
                            Pour modifier le stock, utilisez les mouvements.
                        </small>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">
                            Stock minimum
                            <span class="text-danger">*</span>
                        </label>

                        <input type="number"
                               name="stock_minimum"
                               class="form-control"
                               min="0"
                               max="2147483647"
                               value="<?= e($stockMinimum) ?>"
                               required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">
                            Date d'ajout
                        </label>

                        <input type="date"
                               name="date_ajout"
                               class="form-control"
                               value="<?= e($dateAjout) ?>">
                    </div>

                </div>

                <hr class="my-4">

                <div class="d-flex justify-content-end gap-2">

                    <a href="details.php?id=<?= (int)$id ?>"
                       class="btn btn-secondary">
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

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>