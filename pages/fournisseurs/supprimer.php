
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

// --------------------------------------------------
// IDENTIFIANT
// --------------------------------------------------

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: liste.php?erreur=id_invalide');
    exit;
}

// --------------------------------------------------
// CSRF
// --------------------------------------------------

if (
    empty($_SESSION['csrf_fournisseur_suppr']) ||
    !is_string($_SESSION['csrf_fournisseur_suppr'])
) {
    $_SESSION['csrf_fournisseur_suppr'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_fournisseur_suppr'];

// --------------------------------------------------
// VARIABLES
// --------------------------------------------------

$erreur = '';
$f = null;
$nbMateriels = 0;

// --------------------------------------------------
// TRAITEMENT DE LA SUPPRESSION
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idPost = filter_var(
        $_POST['id_fournisseur'] ?? null,
        FILTER_VALIDATE_INT
    );

    $token = $_POST['csrf_token'] ?? '';
    $confirmation = $_POST['confirmation'] ?? '';

    // Vérification de l'identifiant
    if (!$idPost || $idPost !== $id) {

        $erreur = "Identifiant du fournisseur invalide.";

    // Vérification CSRF
    } elseif (
        !is_string($token) ||
        !hash_equals($csrfToken, $token)
    ) {

        $erreur = "Jeton de sécurité invalide. Rechargez la page.";

    // Confirmation obligatoire
    } elseif (
        !is_string($confirmation) ||
        $confirmation !== 'oui'
    ) {

        $erreur = "Veuillez confirmer la suppression.";

    } else {

        try {
            $pdo->beginTransaction();

            // Verrouillage du fournisseur
            $stmtLock = $pdo->prepare("
                SELECT id_fournisseur
                FROM fournisseur
                WHERE id_fournisseur = ?
                FOR UPDATE
            ");

            $stmtLock->execute([$id]);

            if (!$stmtLock->fetchColumn()) {
                throw new DomainException(
                    "Ce fournisseur n'existe plus."
                );
            }

            // Vérification des matériels associés
            $stmtCount = $pdo->prepare("
                SELECT COUNT(*)
                FROM materiel
                WHERE id_fournisseur = ?
            ");

            $stmtCount->execute([$id]);
            $nbMateriels = (int)$stmtCount->fetchColumn();

            if ($nbMateriels > 0) {
                throw new DomainException(
                    "Suppression impossible : ce fournisseur est lié à "
                    . $nbMateriels . " matériel(s). Réaffectez-les avant de continuer."
                );
            }

            // Suppression du fournisseur uniquement
            $stmtDelete = $pdo->prepare("
                DELETE FROM fournisseur
                WHERE id_fournisseur = ?
            ");

            $stmtDelete->execute([$id]);

            if ($stmtDelete->rowCount() !== 1) {
                throw new DomainException(
                    "La suppression du fournisseur n'a pas pu être effectuée."
                );
            }

            $pdo->commit();

            // Renouvellement du token
            $_SESSION['csrf_fournisseur_suppr'] = bin2hex(random_bytes(32));

            header('Location: liste.php?success=supprime');
            exit;

        } catch (DomainException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $erreur = $ex->getMessage();

        } catch (PDOException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erreur SQL suppression fournisseur ID ' . $id . ' : '
                . $ex->getMessage()
            );

            $erreur = "Une erreur technique empêche la suppression du fournisseur.";

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erreur suppression fournisseur ID ' . $id . ' : '
                . $ex->getMessage()
            );

            $erreur = "Une erreur inattendue est survenue.";
        }
    }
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

    // Comptage actualisé des matériels associés
    $stmtCount = $pdo->prepare("
        SELECT COUNT(*)
        FROM materiel
        WHERE id_fournisseur = ?
    ");

    $stmtCount->execute([$id]);
    $nbMateriels = (int)$stmtCount->fetchColumn();

} catch (PDOException $ex) {

    error_log(
        'Erreur chargement suppression fournisseur ID ' . $id . ' : '
        . $ex->getMessage()
    );

    http_response_code(500);
    die("Impossible de charger les informations du fournisseur.");
}

$peutSupprimer = ($nbMateriels === 0);

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Supprimer fournisseur - DSIC</title>

    <link rel="stylesheet" href="../../assets/bootstrap/css/bootstrap.min.css">

    <style>
        body {
            background-color: #f5f7fa;
        }

        .container-main {
            max-width: 850px;
            margin: 35px auto;
        }

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.08);
        }

        .card-header {
            background-color: #dc3545;
            color: white;
            padding: 18px 22px;
            border-radius: 12px 12px 0 0 !important;
        }

        .warning-box {
            border-radius: 8px;
        }

        .table th {
            width: 38%;
            background-color: #f8f9fa;
        }
    </style>

</head>

<body>

<div class="container container-main">

    <div class="card">

        <div class="card-header">

            <h4 class="mb-0">
                Suppression d'un fournisseur
            </h4>

        </div>

        <div class="card-body p-4">

            <!-- ERREUR -->

            <?php if ($erreur !== ''): ?>

                <div class="alert alert-danger alert-dismissible fade show">

                    <?= e($erreur) ?>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="alert">
                    </button>

                </div>

            <?php endif; ?>

            <h5 class="mb-3">
                Informations du fournisseur
            </h5>

            <!-- TABLEAU FOURNISSEUR -->

            <div class="table-responsive">

                <table class="table table-bordered align-middle">

                    <tr>
                        <th>Nom</th>
                        <td><?= e($f['nom_fournisseur']) ?></td>
                    </tr>

                    <tr>
                        <th>Contact</th>
                        <td><?= e($f['contact'] ?: 'Non renseigné') ?></td>
                    </tr>

                    <tr>
                        <th>E-mail</th>
                        <td><?= e($f['email_fournisseur'] ?: 'Non renseigné') ?></td>
                    </tr>

                    <tr>
                        <th>Adresse</th>
                        <td><?= e($f['adresse'] ?: 'Non renseignée') ?></td>
                    </tr>

                </table>

            </div>

            <hr>

            <h5 class="mb-3">
                Vérification des données associées
            </h5>

            <div class="border rounded p-3 mb-4 bg-white">

                <div class="d-flex justify-content-between align-items-center mb-2">

                    <span>Matériels liés</span>

                    <span class="badge bg-<?= $nbMateriels > 0 ? 'danger' : 'success' ?>">
                        <?= $nbMateriels ?>
                    </span>

                </div>

                <hr>

                <?php if (!$peutSupprimer): ?>

                    <div class="alert alert-warning warning-box mb-0">

                        <strong>Suppression bloquée.</strong>

                        Ce fournisseur est lié à
                        <?= $nbMateriels ?>
                        matériel(s).

                        Réaffectez ces matériels avant de pouvoir le supprimer.

                    </div>

                <?php else: ?>

                    <div class="alert alert-danger warning-box mb-0">

                        <strong>Attention :</strong>

                        Cette suppression est
                        <strong>définitive</strong> et irréversible.

                    </div>

                <?php endif; ?>

            </div>

            <!-- ACTIONS -->

            <div class="d-flex flex-wrap gap-2 justify-content-between">

                <a href="liste.php" class="btn btn-secondary">
                    Annuler et retourner à la liste
                </a>

                <?php if ($peutSupprimer): ?>

                    <form method="POST"
                          action="supprimer.php?id=<?= (int)$id ?>">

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

                        <div class="form-check mb-3">

                            <input
                                type="checkbox"
                                class="form-check-input"
                                id="confirmation"
                                name="confirmation"
                                value="oui"
                                required
                            >

                            <label class="form-check-label"
                                   for="confirmation">
                                Je confirme vouloir supprimer ce fournisseur.
                            </label>

                        </div>

                        <button type="submit"
                                class="btn btn-danger">
                            Confirmer la suppression
                        </button>

                    </form>

                <?php else: ?>

                    <button type="button"
                            class="btn btn-danger"
                            disabled>
                        Suppression impossible
                    </button>

                <?php endif; ?>

            </div>

        </div>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>
