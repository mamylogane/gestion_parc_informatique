
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien']);

if (empty($_SESSION['csrf_service'])) {
    $_SESSION['csrf_service'] = bin2hex(random_bytes(32));
}

$method = $_SERVER['REQUEST_METHOD'];

$id = filter_input(
    $method === 'POST' ? INPUT_POST : INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
    header('Location: liste.php?erreur=id_invalide');
    exit;
}

// Traitement de la suppression après confirmation
if ($method === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_service'], $token)
    ) {
        header('Location: liste.php?erreur=csrf');
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Vérifier que le service existe
        $stmt = $pdo->prepare(
            "SELECT id_service FROM service
             WHERE id_service = ?
             FOR UPDATE"
        );
        $stmt->execute([$id]);
        $serviceExiste = $stmt->fetch();

        if (!$serviceExiste) {
            $pdo->rollBack();
            header('Location: liste.php?erreur=introuvable');
            exit;
        }

        // Vérifier les dépendances
        $tables = [
            'utilisateur',
            'incident',
            'planning_maintenance',
            'materiel',
            'intervention'
        ];

        foreach ($tables as $table) {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM `$table` WHERE id_service = ?"
            );
            $stmt->execute([$id]);

            if ((int) $stmt->fetchColumn() > 0) {
                $pdo->rollBack();
                header('Location: liste.php?erreur=dependance');
                exit;
            }
        }

        // Supprimer le service
        $delete = $pdo->prepare(
            "DELETE FROM service WHERE id_service = ?"
        );
        $delete->execute([$id]);

        $pdo->commit();

        // Renouveler le jeton CSRF
        $_SESSION['csrf_service'] = bin2hex(random_bytes(32));

        header('Location: liste.php?success=supprime');
        exit;

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log($e->getMessage());

        header('Location: liste.php?erreur=sql');
        exit;
    }
}

// Refuser les autres méthodes HTTP
if ($method !== 'GET') {
    header('Location: liste.php');
    exit;
}

// Récupérer les informations du service
$stmt = $pdo->prepare(
    "SELECT id_service, nom_service, localisation,
            numero_bureau, responsable
     FROM service
     WHERE id_service = ?
     LIMIT 1"
);
$stmt->execute([$id]);
$service = $stmt->fetch();

if (!$service) {
    header('Location: liste.php?erreur=introuvable');
    exit;
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Confirmation de suppression</title>

    <link rel="stylesheet" href="../../assets/bootstrap/css/bootstrap.min.css">
</head>

<body>

<div class="container mt-5">

    <div class="row justify-content-center">
        <div class="col-md-7">

            <div class="card shadow-sm">

                <div class="card-header">
                    <h5 class="mb-0">Confirmation de suppression</h5>
                </div>

                <div class="card-body">

                    <p>Voulez-vous vraiment supprimer ce service ?</p>

                    <ul class="list-group mb-4">

                        <li class="list-group-item">
                            <strong>Nom du service :</strong>
                            <?= e($service['nom_service']) ?>
                        </li>

                        <li class="list-group-item">
                            <strong>Localisation :</strong>
                            <?= e($service['localisation'] ?? '') ?>
                        </li>

                        <li class="list-group-item">
                            <strong>Numéro de bureau :</strong>
                            <?= e($service['numero_bureau'] ?? '') ?>
                        </li>

                        <li class="list-group-item">
                            <strong>Responsable :</strong>
                            <?= e($service['responsable'] ?? 'Non renseigné') ?>
                        </li>

                    </ul>

                    <div class="alert alert-warning">
                        Attention : cette opération est définitive.
                        La suppression sera refusée si des données sont
                        encore associées à ce service.
                    </div>

                    <form method="POST" action="supprimer.php">

                        <input
                            type="hidden"
                            name="id"
                            value="<?= (int) $service['id_service'] ?>"
                        >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION['csrf_service']) ?>"
                        >

                        <button type="submit" class="btn btn-danger">
                            Confirmer la suppression
                        </button>

                        <a href="liste.php" class="btn btn-secondary">
                            Annuler
                        </a>

                    </form>

                </div>
            </div>

        </div>
    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>
