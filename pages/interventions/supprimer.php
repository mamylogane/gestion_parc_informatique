
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien']);

date_default_timezone_set('Indian/Antananarivo');

// --------------------------------------------------
// FONCTIONS
// --------------------------------------------------

function e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function afficherDate($date) {
    if (empty($date)) {
        return 'Non renseignée';
    }

    $timestamp = strtotime($date);

    return $timestamp !== false
        ? date('d/m/Y à H:i', $timestamp)
        : 'Date invalide';
}

// --------------------------------------------------
// VERIFICATION DE L'ID
// --------------------------------------------------

$id = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idPost = filter_input(
        INPUT_POST,
        'id_intervention',
        FILTER_VALIDATE_INT
    );

    if (
        !$idPost ||
        $idPost < 1 ||
        !$id ||
        $idPost !== $id
    ) {
        header('Location: liste.php?erreur=id_invalide');
        exit;
    }

} elseif (!$id || $id < 1) {

    header('Location: liste.php?erreur=id_invalide');
    exit;
}

// --------------------------------------------------
// JETON CSRF
// --------------------------------------------------

if (empty($_SESSION['csrf_intervention_suppr'])) {
    $_SESSION['csrf_intervention_suppr'] = bin2hex(random_bytes(32));
}

// --------------------------------------------------
// TRAITEMENT POST
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';
    $confirmation = $_POST['confirmation'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_intervention_suppr'], $token)
    ) {
        header('Location: liste.php?erreur=csrf');
        exit;
    }

    if ($confirmation !== 'oui') {
        header('Location: liste.php?erreur=confirmation');
        exit;
    }

    try {

        $pdo->beginTransaction();

        // Verrouillage de l'intervention
        $stmt = $pdo->prepare("
            SELECT id_intervention
            FROM intervention
            WHERE id_intervention = ?
            FOR UPDATE
        ");

        $stmt->execute([$id]);

        if (!$stmt->fetch()) {
            $pdo->rollBack();
            header('Location: liste.php?erreur=introuvable');
            exit;
        }

        // Suppression de l'intervention uniquement
        $delete = $pdo->prepare("
            DELETE FROM intervention
            WHERE id_intervention = ?
        ");

        $delete->execute([$id]);

        if ($delete->rowCount() !== 1) {
            $pdo->rollBack();
            header('Location: liste.php?erreur=suppression');
            exit;
        }

        $pdo->commit();

        // Renouvellement du jeton CSRF
        $_SESSION['csrf_intervention_suppr'] = bin2hex(random_bytes(32));

        header('Location: liste.php?success=supprime');
        exit;

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            'Erreur suppression intervention : ' . $e->getMessage()
        );

        header('Location: liste.php?erreur=sql');
        exit;
    }
}

// --------------------------------------------------
// RECUPERATION DES INFORMATIONS
// --------------------------------------------------

try {

    $stmt = $pdo->prepare("
        SELECT
            i.*,
            s.nom_service,
            m.type_materiel,
            m.numero_inventaire,
            m.marque,
            m.modele,
            u.prenom_utilisateur,
            u.nom_utilisateur
        FROM intervention i
        LEFT JOIN service s
            ON i.id_service = s.id_service
        LEFT JOIN materiel m
            ON i.id_materiel = m.id_materiel
        LEFT JOIN utilisateur u
            ON i.id_utilisateur = u.id_utilisateur
        WHERE i.id_intervention = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);

    $intervention = $stmt->fetch();

    if (!$intervention) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

} catch (PDOException $e) {

    error_log(
        'Erreur chargement suppression intervention : ' . $e->getMessage()
    );

    http_response_code(500);
    die('Une erreur technique est survenue.');
}

// --------------------------------------------------
// LIBELLES
// --------------------------------------------------

$statuts = [
    'Planifie' => 'Planifiée',
    'En_cours' => 'En cours',
    'Termine' => 'Terminée'
];

$types = [
    'Corrective' => 'Corrective',
    'Preventive' => 'Préventive'
];

$priorites = [
    'Basse' => 'Basse',
    'Moyenne' => 'Moyenne',
    'Haute' => 'Haute',
    'Critique' => 'Critique'
];

$statut = $statuts[$intervention['statut']] ?? $intervention['statut'];
$type = $types[$intervention['type_intervention']] ?? $intervention['type_intervention'];
$priorite = $priorites[$intervention['priorite']] ?? $intervention['priorite'];

// Matériel
$materiel = 'Aucun matériel associé';

if (!empty($intervention['id_materiel'])) {

    $elementsMateriel = array_filter([
        $intervention['numero_inventaire'] ?? '',
        $intervention['type_materiel'] ?? '',
        $intervention['marque'] ?? '',
        $intervention['modele'] ?? ''
    ], function ($valeur) {
        return trim((string)$valeur) !== '';
    });

    $materiel = implode(' - ', $elementsMateriel);

    if ($materiel === '') {
        $materiel = 'Matériel #' . $intervention['id_materiel'];
    }
}

// Technicien
$technicien = trim(
    ($intervention['prenom_utilisateur'] ?? '') . ' ' .
    ($intervention['nom_utilisateur'] ?? '')
);

if ($technicien === '') {
    $technicien = 'Utilisateur inconnu';
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Supprimer intervention #<?= (int)$id ?></title>

    <link rel="stylesheet" href="../../assets/bootstrap/css/bootstrap.min.css">
</head>

<body class="bg-light">

<div class="container mt-5">

    <div class="row justify-content-center">

        <div class="col-md-8">

            <div class="card shadow-sm border-0">

                <div class="card-header bg-danger text-white py-3">

                    <h5 class="mb-0">
                        Confirmation de suppression
                    </h5>

                </div>

                <div class="card-body p-4">

                    <div class="alert alert-warning">
                        <strong>Attention !</strong>
                        Vous êtes sur le point de supprimer définitivement
                        cette intervention. Cette action est irréversible.
                    </div>

                    <p class="lead">
                        Voulez-vous vraiment supprimer l'intervention
                        <strong>#<?= (int)$intervention['id_intervention'] ?></strong> ?
                    </p>

                    <h6 class="mb-3">Informations de l'intervention</h6>

                    <div class="table-responsive">

                        <table class="table table-bordered">

                            <tr>
                                <th width="40%">Type</th>
                                <td><?= e($type) ?></td>
                            </tr>

                            <tr>
                                <th>Statut</th>
                                <td><?= e($statut) ?></td>
                            </tr>

                            <tr>
                                <th>Priorité</th>
                                <td><?= e($priorite) ?></td>
                            </tr>

                            <tr>
                                <th>Service</th>
                                <td><?= e($intervention['nom_service'] ?? 'Non renseigné') ?></td>
                            </tr>

                            <tr>
                                <th>Matériel</th>
                                <td><?= e($materiel) ?></td>
                            </tr>

                            <tr>
                                <th>Technicien</th>
                                <td><?= e($technicien) ?></td>
                            </tr>

                            <tr>
                                <th>Date d'intervention</th>
                                <td><?= e(afficherDate($intervention['date_intervention'])) ?></td>
                            </tr>

                            <tr>
                                <th>Date de fin</th>
                                <td><?= e(afficherDate($intervention['date_fin'])) ?></td>
                            </tr>

                            <tr>
                                <th>Incident associé</th>
                                <td>
                                    <?= !empty($intervention['id_incident'])
                                        ? 'Incident #' . (int)$intervention['id_incident']
                                        : 'Aucun incident associé' ?>
                                </td>
                            </tr>

                            <tr>
                                <th>Description</th>
                                <td>
                                    <?= nl2br(e($intervention['description'] ?? 'Non renseignée')) ?>
                                </td>
                            </tr>

                        </table>

                    </div>

                    <div class="alert alert-danger">
                        Cette suppression est définitive.
                        L'incident associé, s'il existe, ne sera pas supprimé.
                    </div>

                    <form method="POST"
                          action="supprimer.php?id=<?= (int)$id ?>"
                          onsubmit="return confirm('Confirmer définitivement la suppression de cette intervention ?');">

                        <input
                            type="hidden"
                            name="id_intervention"
                            value="<?= (int)$intervention['id_intervention'] ?>"
                        >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION['csrf_intervention_suppr']) ?>"
                        >

                        <input
                            type="hidden"
                            name="confirmation"
                            value="oui"
                        >

                        <div class="d-flex justify-content-between flex-wrap gap-2 mt-4">

                            <a href="liste.php" class="btn btn-secondary">
                                Annuler
                            </a>

                            <button type="submit" class="btn btn-danger">
                                Confirmer la suppression
                            </button>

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