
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

if (empty($_SESSION['csrf_composant_suppr'])) {
    $_SESSION['csrf_composant_suppr'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_composant_suppr'];
$erreur = '';

// --------------------------------------------------
// TRAITEMENT DE LA SUPPRESSION
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idPost = filter_input(
        INPUT_POST,
        'id_composant',
        FILTER_VALIDATE_INT
    );

    $token = $_POST['csrf_token'] ?? '';
    $confirmation = $_POST['confirmation_check'] ?? '';

    if (!$idPost || $idPost !== $id) {

        $erreur = "Identifiant du composant invalide.";

    } elseif (
        !is_string($token) ||
        !hash_equals($csrfToken, $token)
    ) {

        $erreur = "Jeton de sécurité invalide. Rechargez la page.";

    } elseif ($confirmation !== 'oui') {

        $erreur = "Veuillez confirmer la suppression.";

    } else {

        try {

            $pdo->beginTransaction();

            // Verrouillage du composant
            $stmt = $pdo->prepare("
                SELECT id_composant
                FROM composant
                WHERE id_composant = ?
                FOR UPDATE
            ");

            $stmt->execute([$id]);

            if (!$stmt->fetch()) {
                throw new DomainException(
                    "Ce composant n'existe plus."
                );
            }

            // Suppression du composant uniquement
            $stmt = $pdo->prepare("
                DELETE FROM composant
                WHERE id_composant = ?
            ");

            $stmt->execute([$id]);

            if ($stmt->rowCount() !== 1) {
                throw new DomainException(
                    "La suppression du composant a échoué."
                );
            }

            $pdo->commit();

            // Renouvellement du token
            $_SESSION['csrf_composant_suppr'] =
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
                'Erreur suppression composant ID ' .
                $id . ' : ' . $ex->getMessage()
            );

            $erreur =
                "Une erreur technique empêche la suppression.";
        }
    }
}

// --------------------------------------------------
// CHARGEMENT DU COMPOSANT
// --------------------------------------------------

try {

    $stmt = $pdo->prepare("
        SELECT
            c.id_composant,
            c.type_composant,
            c.etat,
            c.date_verification,

            m.numero_inventaire,
            m.type_materiel,
            m.marque,
            m.modele

        FROM composant c

        LEFT JOIN materiel m
            ON c.id_materiel = m.id_materiel

        WHERE c.id_composant = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);

    $composant = $stmt->fetch();

    if (!$composant) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

} catch (Throwable $ex) {

    error_log(
        'Erreur chargement suppression composant ID ' .
        $id . ' : ' . $ex->getMessage()
    );

    http_response_code(500);

    die("Impossible de charger les informations du composant.");
}

// --------------------------------------------------
// LIBELLÉS
// --------------------------------------------------

$libellesTypes = [
    'RAM' => 'Mémoire RAM',
    'Disque_dur' => 'Disque dur',
    'Alimentation' => "Bloc d'alimentation",
    'Carte_son' => 'Carte son',
    'Pile_BIOS' => 'Pile BIOS',
    'Carte_graphique' => 'Carte graphique'
];

$couleursEtats = [
    'Fonctionnel' => 'success',
    'Defectueux' => 'danger',
    'Absent' => 'secondary'
];

$typeLabel = $libellesTypes[
    $composant['type_composant']
] ?? $composant['type_composant'];

$couleurEtat = $couleursEtats[
    $composant['etat']
] ?? 'secondary';

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Supprimer un composant - DSIC</title>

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
                Suppression d'un composant
            </h4>

        </div>

        <div class="card-body p-4">

            <?php if ($erreur !== ''): ?>

                <div class="alert alert-danger">
                    <?= e($erreur) ?>
                </div>

            <?php endif; ?>

            <h5 class="mb-3">
                Informations du composant
            </h5>

            <div class="table-responsive">

                <table class="table table-bordered align-middle">

                    <tr>
                        <th>Identifiant</th>

                        <td>
                            #<?= (int)$composant['id_composant'] ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Type de composant</th>

                        <td>
                            <?= e($typeLabel) ?>
                        </td>
                    </tr>

                    <tr>
                        <th>État</th>

                        <td>
                            <span class="badge bg-<?= e($couleurEtat) ?>">
                                <?= e($composant['etat']) ?>
                            </span>
                        </td>
                    </tr>

                    <tr>
                        <th>Date de vérification</th>

                        <td>
                            <?= e(
                                $composant['date_verification']
                                ? date(
                                    'd/m/Y',
                                    strtotime($composant['date_verification'])
                                )
                                : 'Non renseignée'
                            ) ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Matériel associé</th>

                        <td>

                            <?php if (!empty($composant['numero_inventaire'])): ?>

                                <strong>
                                    <?= e($composant['numero_inventaire']) ?>
                                </strong>

                                <br>

                                <small class="text-muted">

                                    <?= e($composant['type_materiel']) ?>

                                    <?= e($composant['marque']) ?>

                                    <?= e($composant['modele']) ?>

                                </small>

                            <?php else: ?>

                                <span class="text-muted">
                                    Matériel non disponible ou supprimé
                                </span>

                            <?php endif; ?>

                        </td>
                    </tr>

                </table>

            </div>

            <hr>

            <div class="alert alert-danger warning-box mb-4">

                <strong>Attention :</strong>

                Cette suppression est <strong>définitive</strong>
                et irréversible.

                Le composant sera retiré du matériel auquel
                il est associé. Le matériel lui-même ne sera pas supprimé.

            </div>

            <form method="POST"
                  action="supprimer.php?id=<?= (int)$id ?>"
                  onsubmit="return confirm('Confirmez-vous définitivement la suppression de ce composant ?');">

                <input
                    type="hidden"
                    name="id_composant"
                    value="<?= (int)$id ?>"
                >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($csrfToken) ?>"
                >

                <div class="form-check mb-4">

                    <input
                        type="checkbox"
                        class="form-check-input"
                        id="confirmation"
                        name="confirmation_check"
                        value="oui"
                        required
                    >

                    <label
                        class="form-check-label"
                        for="confirmation">

                        Je confirme vouloir supprimer définitivement
                        ce composant.

                    </label>

                </div>

                <div class="d-flex flex-wrap gap-2 justify-content-between">

                    <a href="liste.php"
                       class="btn btn-secondary">

                        Annuler et retourner à la liste

                    </a>

                    <button type="submit"
                            class="btn btn-danger">

                        Confirmer la suppression

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>