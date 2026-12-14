
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

// Seuls les Admins et Techniciens peuvent gérer les services
verifierRole(['Admin', 'Technicien']);

// Messages de succès et d'erreur
$messages = [
    'id_invalide' => 'Identifiant de service invalide.',
    'introuvable' => 'Le service demandé est introuvable.',
    'dependance' => 'Impossible de supprimer ce service : des données y sont encore associées.',
    'csrf' => 'La demande est invalide ou a expiré. Veuillez réessayer.',
    'sql' => 'Une erreur est survenue lors de la suppression du service.'
];

$success = $_GET['success'] ?? '';
$codeErreur = $_GET['erreur'] ?? '';

$messageErreur = $messages[$codeErreur] ?? null;

// Récupération du mot-clé de recherche
$recherche = trim($_GET['q'] ?? '');

// Requête de récupération des services
$sql = "
    SELECT
        id_service,
        nom_service,
        localisation,
        numero_bureau,
        responsable
    FROM service
";

if ($recherche !== '') {
    $sql .= "
        WHERE nom_service LIKE :nom
           OR localisation LIKE :localisation
           OR responsable LIKE :responsable
    ";
}

$sql .= "
    ORDER BY
        FIELD(localisation, 'Rez-de-chaussée', 'Étages', 'Annexe'),
        numero_bureau ASC
";

// Préparation et exécution
$stmt = $pdo->prepare($sql);

if ($recherche !== '') {
    $motCle = '%' . $recherche . '%';

    $stmt->execute([
        ':nom' => $motCle,
        ':localisation' => $motCle,
        ':responsable' => $motCle
    ]);
} else {
    $stmt->execute();
}

$services = $stmt->fetchAll();
$total_services = count($services);

// Fonction d'échappement HTML
function e($valeur) {
    return htmlspecialchars(
        (string)($valeur ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gestion des services - DSIC</title>

    <link href="../../assets/bootstrap/css/bootstrap.min.css"
          rel="stylesheet">
</head>

<body class="bg-light">

<div class="container-fluid py-4 px-4">

    <!-- EN-TÊTE -->
    <div class="d-flex justify-content-between
                align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h2 class="mb-1">Gestion des services</h2>

            <p class="text-muted mb-0">
                Gestion et consultation des services de la DSIC.
            </p>
        </div>

        <div class="d-flex gap-2">

            <a href="../dashboard.php"
               class="btn btn-outline-secondary btn-sm">
                Retour au tableau de bord
            </a>

            <a href="ajouter.php"
               class="btn btn-primary btn-sm">
                + Ajouter un service
            </a>

        </div>

    </div>

    <!-- MESSAGES DE SUCCÈS ET D'ERREUR -->

    <?php if ($success === 'supprime'): ?>

        <div class="alert alert-success alert-dismissible fade show"
             role="alert">

            Service supprimé avec succès.

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Fermer">
            </button>

        </div>

    <?php endif; ?>

    <?php if ($messageErreur !== null): ?>

        <div class="alert alert-danger alert-dismissible fade show"
             role="alert">

            <?= e($messageErreur) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Fermer">
            </button>

        </div>

    <?php endif; ?>

    <!-- LISTE DES SERVICES -->
    <div class="card shadow-sm border-0">

        <div class="card-header bg-white py-3">

            <div class="d-flex justify-content-between
                        align-items-center flex-wrap gap-2">

                <strong>Liste des services</strong>

                <span class="badge bg-secondary">
                    <?= $total_services ?> résultat(s)
                </span>

            </div>

        </div>

        <div class="card-body">

            <!-- RECHERCHE -->
            <form method="GET" action="liste.php"
                  class="row g-2 mb-4">

                <div class="col-md-5">

                    <input
                        type="text"
                        name="q"
                        class="form-control"
                        placeholder="Rechercher par service, zone ou responsable..."
                        value="<?= e($recherche) ?>"
                    >

                </div>

                <div class="col-auto">

                    <button type="submit"
                            class="btn btn-primary">
                        Rechercher
                    </button>

                </div>

                <div class="col-auto">

                    <a href="liste.php"
                       class="btn btn-outline-secondary">
                        Réinitialiser
                    </a>

                </div>

            </form>

            <!-- TABLEAU -->
            <?php if (empty($services)): ?>

                <div class="text-center text-muted py-4">

                    <?php if ($recherche !== ''): ?>
                        Aucun service ne correspond à votre recherche.
                    <?php else: ?>
                        Aucun service enregistré.
                    <?php endif; ?>

                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover align-middle mb-0">

                        <thead class="table-light">

                            <tr>
                                <th>N° Bureau</th>
                                <th>Zone</th>
                                <th>Nom du service</th>
                                <th>Responsable</th>
                                <th class="text-end pe-4">Actions</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($services as $s): ?>

                                <?php
                                $badge_zone = match($s['localisation']) {
                                    'Rez-de-chaussée' => 'bg-primary',
                                    'Étages' => 'bg-success',
                                    'Annexe' => 'bg-warning text-dark',
                                    default => 'bg-secondary'
                                };

                                $id = (int)$s['id_service'];
                                ?>

                                <tr>

                                    <td class="fw-bold">
                                        <?= e($s['numero_bureau'] ?? '-') ?>
                                    </td>

                                    <td>
                                        <span class="badge <?= $badge_zone ?>">
                                            <?= e($s['localisation'] ?? 'N/A') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= e($s['nom_service']) ?>
                                    </td>

                                    <td>
                                        <?= e($s['responsable'] ?? '-') ?>
                                    </td>

                                    <td class="text-end pe-4">

                                        <a
                                            href="modifier.php?id=<?= $id ?>"
                                            class="btn btn-sm btn-outline-primary">
                                            Modifier
                                        </a>

                                        <a
                                            href="supprimer.php?id=<?= $id ?>"
                                            class="btn btn-sm btn-outline-danger">
                                            Supprimer
                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>
    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>
