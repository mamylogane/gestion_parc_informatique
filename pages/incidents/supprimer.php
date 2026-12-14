
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

// Seuls les Admins et Techniciens peuvent supprimer
verifierRole(['Admin', 'Technicien']);

function e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

// Autoriser uniquement GET et POST
$method = $_SERVER['REQUEST_METHOD'];

if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    exit('Méthode non autorisée.');
}

// Jeton CSRF dédié
if (empty($_SESSION['csrf_incident_suppr'])) {
    $_SESSION['csrf_incident_suppr'] = bin2hex(random_bytes(32));
}

// Récupération de l'identifiant
$id = filter_input(
    $method === 'POST' ? INPUT_POST : INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
    header('Location: liste.php?erreur=id_invalide');
    exit;
}

// --- TRAITEMENT DE LA SUPPRESSION ---
if ($method === 'POST') {

    $token = $_POST['csrf_token'] ?? '';
    $idConfirmation = filter_input(INPUT_POST, 'id_confirmation', FILTER_VALIDATE_INT);

    // Vérification CSRF
    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_incident_suppr'], $token)
    ) {
        header('Location: liste.php?erreur=csrf');
        exit;
    }

    // Vérification de l'identifiant confirmé
    if (!$idConfirmation || $idConfirmation !== $id) {
        header('Location: liste.php?erreur=id_invalide');
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Verrouillage de l'incident
        $stmt = $pdo->prepare("
            SELECT id_incident
            FROM incident
            WHERE id_incident = ?
            FOR UPDATE
        ");
        $stmt->execute([$id]);

        if (!$stmt->fetch()) {
            $pdo->rollBack();
            header('Location: liste.php?erreur=introuvable');
            exit;
        }

        // Suppression de l'incident
        // Les interventions liées seront conservées grâce à ON DELETE SET NULL
        $delete = $pdo->prepare("
            DELETE FROM incident
            WHERE id_incident = ?
        ");
        $delete->execute([$id]);

        if ($delete->rowCount() !== 1) {
            throw new RuntimeException("La suppression n'a pas été effectuée.");
        }

        $pdo->commit();

        // Renouvellement du jeton CSRF
        $_SESSION['csrf_incident_suppr'] = bin2hex(random_bytes(32));

        header('Location: liste.php?success=supprime');
        exit;

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Erreur suppression incident #' . $id . ' : ' . $e->getMessage());

        header('Location: liste.php?erreur=suppression');
        exit;
    }
}

// --- AFFICHAGE DE LA CONFIRMATION ---
try {
    $stmt = $pdo->prepare("
        SELECT
            i.id_incident,
            i.type_incident,
            i.priorite,
            i.statut,
            i.description,
            i.date_signalement,
            s.nom_service,
            s.numero_bureau
        FROM incident i
        LEFT JOIN service s ON i.id_service = s.id_service
        WHERE i.id_incident = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);
    $incident = $stmt->fetch();

    if (!$incident) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

    // Nombre d'interventions liées
    $stmtInt = $pdo->prepare("
        SELECT COUNT(*)
        FROM intervention
        WHERE id_incident = ?
    ");
    $stmtInt->execute([$id]);
    $nbInterventions = (int) $stmtInt->fetchColumn();

} catch (PDOException $e) {

    error_log('Erreur chargement suppression incident : ' . $e->getMessage());

    http_response_code(500);
    exit('Une erreur est survenue lors du chargement de l’incident.');
}

// Traduction des domaines
$domaines = [
    'Poste_de_travail' => 'Poste de travail',
    'Imprimante' => 'Imprimante',
    'Reseau' => 'Réseau',
    'Electrique' => 'Électrique',
    'Securite' => 'Sécurité',
    'Autre' => 'Autre'
];

// Traduction des statuts
$statuts = [
    'Signale' => 'Signalé',
    'En_cours' => 'En cours',
    'Resolu' => 'Résolu',
    'Cloture' => 'Clôturé'
];

$priorites = [
    'Basse' => 'Basse',
    'Moyenne' => 'Moyenne',
    'Haute' => 'Haute',
    'Critique' => 'Critique'
];
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Suppression d'incident - DSIC</title>

    <link rel="stylesheet" href="../../assets/bootstrap/css/bootstrap.min.css">
</head>

<body class="bg-light">

<div class="container mt-5 mb-5">

    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-7">

            <div class="card shadow-sm border-0">

                <div class="card-header bg-danger text-white py-3">
                    <h5 class="mb-0">
                        Confirmation de suppression
                    </h5>
                </div>

                <div class="card-body p-4">

                    <p class="lead">
                        Voulez-vous vraiment supprimer l'incident
                        <strong>#<?= (int) $incident['id_incident'] ?></strong> ?
                    </p>

                    <div class="alert alert-light border">

                        <p class="mb-2">
                            <strong>Domaine :</strong>
                            <?= e($domaines[$incident['type_incident']] ?? $incident['type_incident']) ?>
                        </p>

                        <p class="mb-2">
                            <strong>Service :</strong>
                            <?= e($incident['nom_service'] ?? 'N/A') ?>
                        </p>

                        <p class="mb-2">
                            <strong>Bureau :</strong>
                            <?= e($incident['numero_bureau'] ?? '-') ?>
                        </p>

                        <p class="mb-2">
                            <strong>Priorité :</strong>
                            <?= e($priorites[$incident['priorite']] ?? $incident['priorite']) ?>
                        </p>

                        <p class="mb-2">
                            <strong>Statut :</strong>
                            <?= e($statuts[$incident['statut']] ?? $incident['statut']) ?>
                        </p>

                        <p class="mb-2">
                            <strong>Date de signalement :</strong>
                            <?= e(date('d/m/Y H:i', strtotime($incident['date_signalement']))) ?>
                        </p>

                        <p class="mb-0">
                            <strong>Description :</strong><br>
                            <small class="text-muted">
                                <?= nl2br(e(mb_strimwidth(
                                    $incident['description'],
                                    0,
                                    250,
                                    '...',
                                    'UTF-8'
                                ))) ?>
                            </small>
                        </p>

                    </div>

                    <?php if ($nbInterventions > 0): ?>

                        <div class="alert alert-warning">
                            <strong>Attention :</strong>
                            Cet incident est lié à
                            <strong><?= $nbInterventions ?> intervention(s)</strong>.

                            La suppression de l'incident ne supprimera pas ces interventions.
                            Elles seront simplement dissociées et leur historique sera conservé.
                        </div>

                    <?php endif; ?>

                    <div class="alert alert-danger">
                        Cette action est <strong>définitive</strong>
                        et ne peut pas être annulée.
                    </div>

                    <form method="POST" action="supprimer.php">

                        <input
                            type="hidden"
                            name="id"
                            value="<?= (int) $incident['id_incident'] ?>"
                        >

                        <input
                            type="hidden"
                            name="id_confirmation"
                            value="<?= (int) $incident['id_incident'] ?>"
                        >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION['csrf_incident_suppr']) ?>"
                        >

                        <div class="d-flex flex-wrap gap-2">

                            <button
                                type="submit"
                                class="btn btn-danger"
                                onclick="return confirm('Confirmer définitivement la suppression de cet incident ?');"
                            >
                                Confirmer la suppression
                            </button>

                            <a href="liste.php" class="btn btn-secondary">
                                Annuler
                            </a>

                        </div>

                    </form>

                </div>
            </div>

        </div>
    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>
