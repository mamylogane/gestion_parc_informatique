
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

function dateFr($date) {
    if (empty($date)) return '—';

    $ts = strtotime($date);

    return $ts !== false ? date('d/m/Y', $ts) : '—';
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

if (empty($_SESSION['csrf_planning_suppr'])) {
    $_SESSION['csrf_planning_suppr'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_planning_suppr'];

$erreur = '';

// --------------------------------------------------
// TRAITEMENT DE LA SUPPRESSION
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idPost = filter_input(INPUT_POST, 'id_planning', FILTER_VALIDATE_INT);

    $token = $_POST['csrf_token'] ?? '';

    $confirmation = $_POST['confirmation_check'] ?? '';

    if (!$idPost || $idPost !== $id) {

        $erreur = "Identifiant de la tâche invalide.";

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

            // Verrouillage de la tâche
            $stmt = $pdo->prepare("
                SELECT id_planning
                FROM planning_maintenance
                WHERE id_planning = ?
                FOR UPDATE
            ");

            $stmt->execute([$id]);

            if (!$stmt->fetch()) {
                throw new DomainException(
                    "Cette tâche de maintenance n'existe plus."
                );
            }

            // Suppression uniquement de la tâche
            $stmt = $pdo->prepare("
                DELETE FROM planning_maintenance
                WHERE id_planning = ?
            ");

            $stmt->execute([$id]);

            if ($stmt->rowCount() !== 1) {
                throw new DomainException(
                    "La suppression de la tâche a échoué."
                );
            }

            $pdo->commit();

            // Renouvellement du token CSRF
            $_SESSION['csrf_planning_suppr'] = bin2hex(random_bytes(32));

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
                'Erreur suppression planning ID ' . $id . ' : ' .
                $ex->getMessage()
            );

            $erreur = "Une erreur technique empêche la suppression.";
        }
    }
}

// --------------------------------------------------
// CHARGEMENT DE LA TÂCHE
// --------------------------------------------------

try {

    $stmt = $pdo->prepare("
        SELECT
            p.id_planning,
            p.type_tache,
            p.frequence,
            p.prochaine_date,
            p.date_derniere,
            p.statut,
            p.observations,

            s.nom_service,

            m.numero_inventaire,
            m.type_materiel,
            m.marque,
            m.modele

        FROM planning_maintenance p

        INNER JOIN service s
            ON p.id_service = s.id_service

        LEFT JOIN materiel m
            ON p.id_materiel = m.id_materiel

        WHERE p.id_planning = ?

        LIMIT 1
    ");

    $stmt->execute([$id]);

    $p = $stmt->fetch();

    if (!$p) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

} catch (Throwable $ex) {

    error_log(
        'Erreur chargement suppression planning ID ' . $id . ' : ' .
        $ex->getMessage()
    );

    http_response_code(500);

    die("Impossible de charger les informations de la tâche.");
}

// --------------------------------------------------
// LIBELLÉS
// --------------------------------------------------

$libellesFrequence = [
    'Mensuelle' => 'Mensuelle',
    'Trimestrielle' => 'Trimestrielle',
    'Annuelle' => 'Annuelle'
];

$libellesStatut = [
    'Planifie' => 'Planifié',
    'En_cours' => 'En cours',
    'Termine' => 'Terminé',
    'Suspendu' => 'Suspendu'
];

?>
<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Supprimer une tâche de maintenance - DSIC
    </title>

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

        .observations {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }
    </style>

</head>

<body>

<div class="container container-main">

    <div class="card">

        <!-- EN-TÊTE -->

        <div class="card-header">

            <h4 class="mb-0">
                Suppression d'une tâche de maintenance
            </h4>

        </div>

        <div class="card-body p-4">

            <!-- MESSAGE D'ERREUR -->

            <?php if ($erreur !== ''): ?>

                <div class="alert alert-danger alert-dismissible fade show">

                    <?= e($erreur) ?>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="alert">
                    </button>

                </div>

            <?php endif; ?>

            <!-- INFORMATIONS -->

            <h5 class="mb-3">
                Informations de la tâche
            </h5>

            <div class="table-responsive">

                <table class="table table-bordered align-middle">

                    <tr>
                        <th>Identifiant</th>

                        <td>
                            #<?= (int)$p['id_planning'] ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Type de tâche</th>

                        <td class="fw-bold">
                            <?= e($p['type_tache']) ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Service concerné</th>

                        <td>
                            <?= e($p['nom_service']) ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Matériel</th>

                        <td>

                            <?php if ($p['numero_inventaire'] || $p['type_materiel']): ?>

                                <strong>
                                    <?= e($p['numero_inventaire'] ?: 'Sans numéro d’inventaire') ?>
                                </strong>

                                <small class="text-muted d-block">

                                    <?= e($p['type_materiel']) ?>

                                    <?= e($p['marque']) ?>

                                    <?= e($p['modele']) ?>

                                </small>

                            <?php else: ?>

                                <span class="text-muted">
                                    Maintenance générale
                                </span>

                            <?php endif; ?>

                        </td>
                    </tr>

                    <tr>
                        <th>Fréquence</th>

                        <td>
                            <?= e($libellesFrequence[$p['frequence']] ?? $p['frequence']) ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Prochaine date</th>

                        <td>
                            <?= e(dateFr($p['prochaine_date'])) ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Dernière maintenance</th>

                        <td>
                            <?= e(dateFr($p['date_derniere'])) ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Statut</th>

                        <td>
                            <?= e($libellesStatut[$p['statut']] ?? $p['statut']) ?>
                        </td>
                    </tr>

                    <tr>
                        <th>Observations</th>

                        <td>

                            <?php if (!empty($p['observations'])): ?>

                                <div class="observations">
                                    <?= nl2br(e($p['observations'])) ?>
                                </div>

                            <?php else: ?>

                                <span class="text-muted">
                                    Aucune observation.
                                </span>

                            <?php endif; ?>

                        </td>
                    </tr>

                </table>

            </div>

            <hr>

            <!-- AVERTISSEMENT -->

            <div class="alert alert-danger warning-box mb-4">

                <strong>Attention :</strong>

                Cette suppression est <strong>définitive</strong> et irréversible.

                La tâche de maintenance sera définitivement retirée du planning.

                <br><br>

                Le matériel, le service et les autres informations associés
                ne seront pas supprimés.

            </div>

            <!-- ACTIONS -->

            <div class="d-flex flex-wrap gap-2 justify-content-between align-items-end">

                <a href="details.php?id=<?= (int)$id ?>"
                   class="btn btn-secondary">

                    Annuler et retourner aux détails

                </a>

                <form method="POST"
                      action="supprimer.php?id=<?= (int)$id ?>"
                      onsubmit="return confirm('Confirmez-vous définitivement la suppression de cette tâche ?');">

                    <input type="hidden"
                           name="id_planning"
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

                            Je confirme vouloir supprimer cette tâche de maintenance.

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