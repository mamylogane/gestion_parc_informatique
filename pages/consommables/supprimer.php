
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

if (empty($_SESSION['csrf_consommable_suppr'])) {
    $_SESSION['csrf_consommable_suppr'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_consommable_suppr'];
$erreur = '';

// --------------------------------------------------
// TRAITEMENT DE LA SUPPRESSION
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idPost = filter_var(
        $_POST['id_consommable'] ?? null,
        FILTER_VALIDATE_INT
    );

    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    $confirmation = isset($_POST['confirmation_check'])
        && is_string($_POST['confirmation_check'])
        ? $_POST['confirmation_check']
        : '';

    if (!$idPost || $idPost !== $id) {

        $erreur = "Identifiant du consommable invalide.";

    } elseif (!hash_equals($csrfToken, $token)) {

        $erreur = "Jeton de sécurité invalide. Rechargez la page.";

    } elseif ($confirmation !== 'oui') {

        $erreur = "Veuillez confirmer la suppression.";

    } else {

        try {
            $pdo->beginTransaction();

            // Verrouillage du consommable
            $stmt = $pdo->prepare("
                SELECT id_consommable
                FROM consommable
                WHERE id_consommable = ?
                FOR UPDATE
            ");

            $stmt->execute([$id]);

            if (!$stmt->fetch()) {
                throw new DomainException(
                    "Ce consommable n'existe plus."
                );
            }

            // Vérification des mouvements de stock
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM mouvement_consommable
                WHERE id_consommable = ?
            ");

            $stmt->execute([$id]);
            $nbMouvements = (int)$stmt->fetchColumn();

            // Vérification des associations avec les matériels
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM utiliser
                WHERE id_consommable = ?
            ");

            $stmt->execute([$id]);
            $nbUtilisations = (int)$stmt->fetchColumn();

            // Blocage si des données associées existent
            if ($nbMouvements > 0 || $nbUtilisations > 0) {

                $messages = [];

                if ($nbMouvements > 0) {
                    $messages[] =
                        $nbMouvements
                        . " mouvement(s) de stock enregistré(s).";
                }

                if ($nbUtilisations > 0) {
                    $messages[] =
                        $nbUtilisations
                        . " association(s) avec des matériel(s).";
                }

                throw new DomainException(
                    "Suppression impossible : "
                    . implode(' ', $messages)
                    . " Les données associées doivent être conservées."
                );
            }

            // Suppression du consommable
            $stmt = $pdo->prepare("
                DELETE FROM consommable
                WHERE id_consommable = ?
            ");

            $stmt->execute([$id]);

            if ($stmt->rowCount() !== 1) {
                throw new DomainException(
                    "La suppression du consommable a échoué."
                );
            }

            $pdo->commit();

            // Renouvellement du token CSRF
            $_SESSION['csrf_consommable_suppr'] =
                bin2hex(random_bytes(32));

            header('Location: liste.php?success=supprime');
            exit;

        } catch (DomainException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $erreur = $ex->getMessage();

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erreur suppression consommable ID '
                . $id . ' : ' . $ex->getMessage()
            );

            $erreur =
                "Une erreur technique empêche la suppression.";
        }
    }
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
        LIMIT 1
    ");

    $stmt->execute([$id]);
    $c = $stmt->fetch();

    if (!$c) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

    // Comptage actualisé des mouvements
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM mouvement_consommable
        WHERE id_consommable = ?
    ");

    $stmt->execute([$id]);
    $nbMouvements = (int)$stmt->fetchColumn();

    // Comptage actualisé des associations matérielles
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM utiliser
        WHERE id_consommable = ?
    ");

    $stmt->execute([$id]);
    $nbUtilisations = (int)$stmt->fetchColumn();

} catch (Throwable $ex) {

    error_log(
        'Erreur chargement suppression consommable ID '
        . $id . ' : ' . $ex->getMessage()
    );

    http_response_code(500);
    die("Impossible de charger les informations du consommable.");
}

// Autorisation de suppression uniquement sans dépendances
$peutSupprimer = (
    $nbMouvements === 0 &&
    $nbUtilisations === 0
);

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Supprimer un consommable - DSIC</title>

    <link rel="stylesheet"
          href="../../assets/bootstrap/css/bootstrap.min.css">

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
            box-shadow: 0 3px 12px rgba(0,0,0,0.08);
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
            width: 40%;
            background-color: #f8f9fa;
        }

        .btn {
            border-radius: 7px;
        }
    </style>
</head>

<body>

<div class="container container-main">

    <div class="card">

        <div class="card-header">
            <h4 class="mb-0">
                Suppression d'un consommable
            </h4>
        </div>

        <div class="card-body p-4">

            <?php if ($erreur !== ''): ?>

                <div class="alert alert-danger alert-dismissible fade show"
                     role="alert">

                    <?= e($erreur) ?>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="alert"
                            aria-label="Fermer">
                    </button>

                </div>

            <?php endif; ?>

            <h5 class="mb-3">
                Informations du consommable
            </h5>

            <div class="table-responsive">

                <table class="table table-bordered align-middle">

                    <tr>
                        <th>Identifiant</th>
                        <td><?= (int)$c['id_consommable'] ?></td>
                    </tr>

                    <tr>
                        <th>Nom</th>
                        <td><?= e($c['nom_consommable']) ?></td>
                    </tr>

                    <tr>
                        <th>Type</th>
                        <td>
                            <?= e($c['type_consommable'] ?: 'Non spécifié') ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Stock actuel / Minimum</th>
                        <td>

                            <span class="badge bg-<?= (int)$c['stock_actuel'] <= (int)$c['stock_minimum'] ? 'danger' : 'success' ?>">

                                <?= (int)$c['stock_actuel'] ?>
                                /
                                <?= (int)$c['stock_minimum'] ?>

                            </span>

                        </td>
                    </tr>

                    <tr>
                        <th>Date d'ajout</th>
                        <td>
                            <?= e(
                                !empty($c['date_ajout'])
                                    ? date('d/m/Y', strtotime($c['date_ajout']))
                                    : 'Non renseignée'
                            ) ?>
                        </td>
                    </tr>

                </table>

            </div>

            <hr>

            <h5 class="mb-3">
                Vérification des données associées
            </h5>

            <div class="border rounded p-3 mb-4 bg-white">

                <div class="d-flex justify-content-between align-items-center mb-2">

                    <span>
                        Mouvements de stock (historique)
                    </span>

                    <span class="badge bg-<?= $nbMouvements > 0 ? 'danger' : 'success' ?>">
                        <?= $nbMouvements ?>
                    </span>

                </div>

                <hr>

                <div class="d-flex justify-content-between align-items-center mb-2">

                    <span>
                        Associations avec les matériels
                    </span>

                    <span class="badge bg-<?= $nbUtilisations > 0 ? 'danger' : 'success' ?>">
                        <?= $nbUtilisations ?>
                    </span>

                </div>

                <hr>

                <?php if (!$peutSupprimer): ?>

                    <div class="alert alert-warning warning-box mb-0">

                        <strong>Suppression bloquée.</strong><br>

                        Ce consommable possède des données associées.

                        Pour préserver l'historique des mouvements et
                        les associations avec les matériels,
                        sa suppression est interdite.

                    </div>

                <?php else: ?>

                    <div class="alert alert-danger warning-box mb-0">

                        <strong>Attention :</strong>

                        Cette suppression est
                        <strong>définitive</strong> et irréversible.

                    </div>

                <?php endif; ?>

            </div>

            <div class="d-flex flex-wrap gap-2 justify-content-between">

                <a href="liste.php"
                   class="btn btn-secondary">

                    Annuler et retourner à la liste

                </a>

                <?php if ($peutSupprimer): ?>

                    <form method="POST"
                          action="supprimer.php?id=<?= (int)$id ?>"
                          onsubmit="return confirm('Confirmez-vous définitivement la suppression de ce consommable ?');">

                        <input type="hidden"
                               name="id_consommable"
                               value="<?= (int)$id ?>">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e($csrfToken) ?>">

                        <div class="form-check mb-3">

                            <input type="checkbox"
                                   class="form-check-input"
                                   id="confirmation"
                                   name="confirmation_check"
                                   value="oui"
                                   required>

                            <label class="form-check-label"
                                   for="confirmation">

                                Je confirme vouloir supprimer ce consommable.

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