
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
// IDENTIFIANTS (CLE COMPOSITE)
// --------------------------------------------------

$idMat = filter_input(INPUT_GET, 'mat', FILTER_VALIDATE_INT);
$idCons = filter_input(INPUT_GET, 'cons', FILTER_VALIDATE_INT);

if (!$idMat || $idMat < 1 || !$idCons || $idCons < 1) {
    header('Location: liste.php?erreur=id_invalide');
    exit;
}

// --------------------------------------------------
// CSRF
// --------------------------------------------------

if (empty($_SESSION['csrf_utiliser_suppr'])) {
    $_SESSION['csrf_utiliser_suppr'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_utiliser_suppr'];
$erreur = '';

// --------------------------------------------------
// TRAITEMENT DE LA SUPPRESSION
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idMatPost = filter_var(
        $_POST['id_materiel'] ?? null,
        FILTER_VALIDATE_INT
    );

    $idConsPost = filter_var(
        $_POST['id_consommable'] ?? null,
        FILTER_VALIDATE_INT
    );

    $token = $_POST['csrf_token'] ?? '';
    $confirmation = $_POST['confirmation_check'] ?? '';

    // 1. Vérification CSRF
    if (!is_string($token) || !hash_equals($csrfToken, $token)) {

        $erreur = "Jeton de sécurité invalide. Rechargez la page.";

    }
    // 2. Vérification des identifiants
    elseif (
        $idMatPost !== $idMat ||
        $idConsPost !== $idCons
    ) {

        $erreur = "Identifiants invalides.";

    }
    // 3. Confirmation obligatoire
    elseif ($confirmation !== 'oui') {

        $erreur = "Veuillez confirmer la suppression.";

    } else {

        try {

            $pdo->beginTransaction();

            // --------------------------------------------------
            // VERROUILLAGE DANS L'ORDRE UTILISE PAR LES AUTRES
            // OPERATIONS DU MODULE : MATERIEL -> CONSOMMABLE
            // --------------------------------------------------

            // 1. Verrouillage du matériel
            $stmtMat = $pdo->prepare("
                SELECT id_materiel
                FROM materiel
                WHERE id_materiel = ?
                FOR UPDATE
            ");

            $stmtMat->execute([$idMat]);

            if (!$stmtMat->fetch()) {
                throw new RuntimeException(
                    "Le matériel associé n'existe plus."
                );
            }

            // 2. Verrouillage du consommable
            $stmtCons = $pdo->prepare("
                SELECT id_consommable
                FROM consommable
                WHERE id_consommable = ?
                FOR UPDATE
            ");

            $stmtCons->execute([$idCons]);

            if (!$stmtCons->fetch()) {
                throw new RuntimeException(
                    "Le consommable associé n'existe plus."
                );
            }

            // 3. Verrouillage de l'association
            $stmtLock = $pdo->prepare("
                SELECT quantite_utilisee
                FROM utiliser
                WHERE id_materiel = ?
                  AND id_consommable = ?
                FOR UPDATE
            ");

            $stmtLock->execute([$idMat, $idCons]);

            $association = $stmtLock->fetch();

            if (!$association) {
                throw new RuntimeException(
                    "Cette association n'existe plus."
                );
            }

            // --------------------------------------------------
            // SUPPRESSION DE L'ASSOCIATION
            // --------------------------------------------------

            $stmtDelete = $pdo->prepare("
                DELETE FROM utiliser
                WHERE id_materiel = ?
                  AND id_consommable = ?
            ");

            $stmtDelete->execute([$idMat, $idCons]);

            if ($stmtDelete->rowCount() !== 1) {
                throw new RuntimeException(
                    "La suppression de l'association a échoué."
                );
            }

            // --------------------------------------------------
            // IMPORTANT :
            // - Aucun ajout automatique au stock.
            // - Aucun mouvement historique supprimé.
            // --------------------------------------------------

            $pdo->commit();

            // Renouvellement du token CSRF
            $_SESSION['csrf_utiliser_suppr'] =
                bin2hex(random_bytes(32));

            header('Location: liste.php?success=supprime');
            exit;

        } catch (PDOException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erreur SQL suppression utiliser : ' .
                $ex->getMessage()
            );

            $erreur = "Une erreur de base de données empêche la suppression.";

        } catch (RuntimeException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $erreur = $ex->getMessage();

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erreur suppression utiliser : ' .
                $ex->getMessage()
            );

            $erreur = "Une erreur technique empêche la suppression.";
        }
    }
}

// --------------------------------------------------
// CHARGEMENT DES INFORMATIONS DE L'ASSOCIATION
// --------------------------------------------------

$asso = null;

try {

    $stmt = $pdo->prepare("
        SELECT
            u.quantite_utilisee,

            m.numero_inventaire,
            m.type_materiel,
            m.marque,
            m.modele,

            c.nom_consommable,
            c.type_consommable

        FROM utiliser u

        INNER JOIN materiel m
            ON u.id_materiel = m.id_materiel

        INNER JOIN consommable c
            ON u.id_consommable = c.id_consommable

        WHERE u.id_materiel = ?
          AND u.id_consommable = ?

        LIMIT 1
    ");

    $stmt->execute([$idMat, $idCons]);

    $asso = $stmt->fetch();

    if (!$asso) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

} catch (Throwable $ex) {

    error_log(
        'Erreur chargement suppression utiliser : ' .
        $ex->getMessage()
    );

    http_response_code(500);

    die(
        "Impossible de charger les informations de l'association."
    );
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Supprimer l'association - DSIC</title>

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
                Suppression d'une association
            </h4>

        </div>

        <div class="card-body p-4">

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
                Informations de l'association
            </h5>

            <div class="table-responsive">

                <table class="table table-bordered align-middle">

                    <tr>

                        <th>Matériel</th>

                        <td>

                            <strong>
                                <?= e(
                                    $asso['numero_inventaire']
                                    ?: 'Sans numéro'
                                ) ?>
                            </strong>

                            <br>

                            <small class="text-muted">

                                <?= e($asso['type_materiel']) ?>

                                <?= e($asso['marque']) ?>

                                <?= e($asso['modele']) ?>

                            </small>

                        </td>

                    </tr>

                    <tr>

                        <th>Consommable</th>

                        <td>

                            <strong>
                                <?= e($asso['nom_consommable']) ?>
                            </strong>

                            <br>

                            <small class="text-muted">

                                <?= e(
                                    $asso['type_consommable']
                                    ?: 'Type non spécifié'
                                ) ?>

                            </small>

                        </td>

                    </tr>

                    <tr>

                        <th>Quantité liée</th>

                        <td>

                            <span class="badge bg-primary fs-6">

                                x<?= (int)$asso['quantite_utilisee'] ?>

                            </span>

                        </td>

                    </tr>

                </table>

            </div>

            <hr>

            <div class="alert alert-danger warning-box mb-4">

                <strong>Attention :</strong>

                Cette suppression est <strong>définitive</strong>.

                Le lien entre ce matériel et ce consommable sera rompu.

                <br><br>

                <em>
                    Cette action ne modifie pas automatiquement
                    le stock du consommable et ne supprime pas
                    les mouvements historiques.

                    Si une restitution physique a eu lieu,
                    enregistrez-la séparément dans le module
                    « Mouvements » avant ou après cette suppression.
                </em>

            </div>

            <div class="d-flex flex-wrap gap-2 justify-content-between">

                <a href="details.php?mat=<?= (int)$idMat ?>&cons=<?= (int)$idCons ?>"
                   class="btn btn-secondary">

                    Annuler et retourner aux détails

                </a>

                <form method="POST"
                      action="supprimer.php?mat=<?= (int)$idMat ?>&cons=<?= (int)$idCons ?>"
                      onsubmit="return confirm('Confirmez-vous définitivement la suppression de cette association ?');">

                    <input type="hidden"
                           name="id_materiel"
                           value="<?= (int)$idMat ?>">

                    <input type="hidden"
                           name="id_consommable"
                           value="<?= (int)$idCons ?>">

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

                            Je confirme vouloir supprimer cette association.

                        </label>

                    </div>

                    <button type="submit"
                            class="btn btn-danger">

                        Confirmer la suppression

                    </button>

                </form>

            </div>

        </div>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>