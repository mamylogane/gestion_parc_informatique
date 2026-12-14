
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien', 'Agent']);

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
        ? date('d/m/Y', $timestamp)
        : 'Date invalide';
}

// --------------------------------------------------
// DROITS
// --------------------------------------------------

$peutGerer = in_array(
    $_SESSION['user_role'] ?? '',
    ['Admin', 'Technicien'],
    true
);

// --------------------------------------------------
// FILTRES
// --------------------------------------------------

$recherche = trim($_GET['q'] ?? '');

if (function_exists('mb_substr')) {
    $recherche = mb_substr($recherche, 0, 100, 'UTF-8');
} else {
    $recherche = substr($recherche, 0, 100);
}

$etatFiltre = $_GET['etat'] ?? '';

$etatsAutorises = [
    'Fonctionnel',
    'A_reparer',
    'Hors_service'
];

if (!in_array($etatFiltre, $etatsAutorises, true)) {
    $etatFiltre = '';
}

$idService = filter_var(
    $_GET['service'] ?? '',
    FILTER_VALIDATE_INT
);

if ($idService === false || $idService < 1) {
    $idService = '';
}

// --------------------------------------------------
// PAGINATION
// --------------------------------------------------

$parPage = 10;

$page = filter_var(
    $_GET['page'] ?? 1,
    FILTER_VALIDATE_INT
);

if ($page === false || $page < 1) {
    $page = 1;
}

// --------------------------------------------------
// DONNEES
// --------------------------------------------------

try {

    // Services disponibles
    $stmtServices = $pdo->query("
        SELECT
            id_service,
            nom_service,
            numero_bureau
        FROM service
        ORDER BY numero_bureau ASC, nom_service ASC
    ");

    $services = $stmtServices->fetchAll();

    // Statistiques générales
    $stmtStats = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN etat = 'Fonctionnel' THEN 1 ELSE 0 END) AS fonctionnels,
            SUM(CASE WHEN etat = 'A_reparer' THEN 1 ELSE 0 END) AS a_reparer,
            SUM(CASE WHEN etat = 'Hors_service' THEN 1 ELSE 0 END) AS hors_service
        FROM materiel
    ");

    $stats = $stmtStats->fetch();

    // Construction des conditions
    $conditions = [];
    $params = [];

    if ($recherche !== '') {

        $conditions[] = "(
            m.numero_inventaire LIKE ?
            OR m.numero_serie LIKE ?
            OR m.type_materiel LIKE ?
            OR m.marque LIKE ?
            OR m.modele LIKE ?
            OR s.nom_service LIKE ?
            OR f.nom_fournisseur LIKE ?
            OR CONCAT(
                COALESCE(u.prenom_utilisateur, ''),
                ' ',
                COALESCE(u.nom_utilisateur, '')
            ) LIKE ?
        )";

        $terme = '%' . $recherche . '%';

        for ($i = 0; $i < 8; $i++) {
            $params[] = $terme;
        }
    }

    if ($etatFiltre !== '') {
        $conditions[] = "m.etat = ?";
        $params[] = $etatFiltre;
    }

    if ($idService !== '') {
        $conditions[] = "m.id_service = ?";
        $params[] = $idService;
    }

    $where = '';

    if (!empty($conditions)) {
        $where = ' WHERE ' . implode(' AND ', $conditions);
    }

    // Nombre total de résultats filtrés
    $sqlCount = "
        SELECT COUNT(*)
        FROM materiel m
        LEFT JOIN service s
            ON m.id_service = s.id_service
        LEFT JOIN fournisseur f
            ON m.id_fournisseur = f.id_fournisseur
        LEFT JOIN utilisateur u
            ON m.id_utilisateur = u.id_utilisateur
        $where
    ";

    $stmtCount = $pdo->prepare($sqlCount);
    $stmtCount->execute($params);

    $totalResultats = (int)$stmtCount->fetchColumn();

    $totalPages = max(
        1,
        (int)ceil($totalResultats / $parPage)
    );

    if ($page > $totalPages) {
        $page = $totalPages;
    }

    $offset = ($page - 1) * $parPage;

    // Liste des matériels
    $sql = "
        SELECT
            m.*,
            s.nom_service,
            s.numero_bureau,
            f.nom_fournisseur,
            u.prenom_utilisateur,
            u.nom_utilisateur
        FROM materiel m
        LEFT JOIN service s
            ON m.id_service = s.id_service
        LEFT JOIN fournisseur f
            ON m.id_fournisseur = f.id_fournisseur
        LEFT JOIN utilisateur u
            ON m.id_utilisateur = u.id_utilisateur
        $where
        ORDER BY m.date_acquisition DESC, m.id_materiel DESC
        LIMIT ? OFFSET ?
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $index => $param) {
        $stmt->bindValue(
            $index + 1,
            $param,
            PDO::PARAM_STR
        );
    }

    $stmt->bindValue(
        count($params) + 1,
        $parPage,
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        count($params) + 2,
        $offset,
        PDO::PARAM_INT
    );

    $stmt->execute();

    $materiels = $stmt->fetchAll();

} catch (PDOException $e) {

    error_log(
        'Erreur liste matériels : ' . $e->getMessage()
    );

    http_response_code(500);
    die("Une erreur est survenue lors du chargement des matériels.");
}

// --------------------------------------------------
// LIBELLES
// --------------------------------------------------

$libellesEtats = [
    'Fonctionnel' => 'Fonctionnel',
    'A_reparer' => 'À réparer',
    'Hors_service' => 'Hors service'
];

$couleursEtats = [
    'Fonctionnel' => 'success',
    'A_reparer' => 'warning text-dark',
    'Hors_service' => 'danger'
];

// Conservation des filtres dans la pagination
$parametresPagination = [];

if ($recherche !== '') {
    $parametresPagination['q'] = $recherche;
}

if ($etatFiltre !== '') {
    $parametresPagination['etat'] = $etatFiltre;
}

if ($idService !== '') {
    $parametresPagination['service'] = $idService;
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gestion du matériel - DSIC</title>

    <link rel="stylesheet" href="../../assets/bootstrap/css/bootstrap.min.css">
</head>

<body class="bg-light">

<div class="container-fluid py-4 px-4">

    <!-- EN-TETE -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h2 class="mb-1">Gestion du matériel</h2>
            <p class="text-muted mb-0">
                Inventaire du parc informatique et électronique.
            </p>
        </div>

        <div class="d-flex gap-2 flex-wrap">

            <a href="../dashboard.php" class="btn btn-outline-secondary btn-sm">
                ← Tableau de bord
            </a>

            <?php if ($peutGerer): ?>
                <a href="ajouter.php" class="btn btn-primary btn-sm">
                    + Ajouter du matériel
                </a>
            <?php endif; ?>

        </div>

    </div>

    <!-- MESSAGES -->
    <?php if (isset($_GET['success'])): ?>

        <?php if ($_GET['success'] === 'ajoute'): ?>
            <div class="alert alert-success">
                Le matériel a été ajouté avec succès.
            </div>

        <?php elseif ($_GET['success'] === 'modifie'): ?>
            <div class="alert alert-success">
                Le matériel a été modifié avec succès.
            </div>

        <?php elseif ($_GET['success'] === 'supprime'): ?>
            <div class="alert alert-success">
                Le matériel a été supprimé avec succès.
            </div>
        <?php endif; ?>

    <?php endif; ?>

    <?php if (isset($_GET['erreur'])): ?>

        <?php
        $messagesErreurs = [
            'id_invalide' => 'Identifiant de matériel invalide.',
            'introuvable' => 'Le matériel demandé est introuvable.',
            'csrf' => 'La vérification de sécurité a échoué.',
            'sql' => 'Une erreur est survenue lors du traitement.',
            'dependance' => 'Ce matériel est encore utilisé par d’autres données.'
        ];
        ?>

        <div class="alert alert-danger">
            <?= e($messagesErreurs[$_GET['erreur']] ?? 'Une erreur est survenue.') ?>
        </div>

    <?php endif; ?>

    <!-- STATISTIQUES -->
    <div class="row g-3 mb-4">

        <div class="col-6 col-lg-3">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <p class="text-muted mb-1">Total matériels</p>
                    <h3 class="mb-0">
                        <?= (int)$stats['total'] ?>
                    </h3>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <p class="text-muted mb-1">Fonctionnels</p>
                    <h3 class="text-success mb-0">
                        <?= (int)$stats['fonctionnels'] ?>
                    </h3>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <p class="text-muted mb-1">À réparer</p>
                    <h3 class="text-warning mb-0">
                        <?= (int)$stats['a_reparer'] ?>
                    </h3>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <p class="text-muted mb-1">Hors service</p>
                    <h3 class="text-danger mb-0">
                        <?= (int)$stats['hors_service'] ?>
                    </h3>
                </div>
            </div>
        </div>

    </div>

    <!-- FILTRES -->
    <div class="card shadow-sm border-0 mb-4">

        <div class="card-body">

            <form method="GET" action="liste.php" class="row g-3 align-items-end">

                <div class="col-md-5">

                    <label for="q" class="form-label">
                        Recherche
                    </label>

                    <input
                        type="text"
                        name="q"
                        id="q"
                        class="form-control"
                        placeholder="Type, marque, modèle, inventaire, numéro de série..."
                        value="<?= e($recherche) ?>"
                    >

                </div>

                <div class="col-md-3">

                    <label for="service" class="form-label">
                        Service
                    </label>

                    <select name="service" id="service" class="form-select">

                        <option value="">Tous les services</option>

                        <?php foreach ($services as $service): ?>

                            <option
                                value="<?= (int)$service['id_service'] ?>"
                                <?= (string)$idService === (string)$service['id_service'] ? 'selected' : '' ?>
                            >
                                <?= e($service['numero_bureau'] ?? '-') ?>
                                -
                                <?= e($service['nom_service']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-md-2">

                    <label for="etat" class="form-label">
                        État
                    </label>

                    <select name="etat" id="etat" class="form-select">

                        <option value="">Tous les états</option>

                        <?php foreach ($libellesEtats as $valeur => $libelle): ?>

                            <option
                                value="<?= e($valeur) ?>"
                                <?= $etatFiltre === $valeur ? 'selected' : '' ?>
                            >
                                <?= e($libelle) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-md-2 d-flex gap-2">

                    <button type="submit" class="btn btn-primary flex-fill">
                        Filtrer
                    </button>

                    <a href="liste.php" class="btn btn-outline-secondary">
                        ✕
                    </a>

                </div>

            </form>

        </div>

    </div>

    <!-- TABLEAU -->
    <div class="card shadow-sm border-0">

        <div class="card-header bg-white py-3">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                <strong>Liste du matériel</strong>

                <span class="badge bg-secondary">
                    <?= $totalResultats ?> élément(s)
                </span>

            </div>

        </div>

        <div class="card-body p-0">

            <div class="table-responsive">

                <table class="table table-hover align-middle mb-0">

                    <thead class="table-light">

                        <tr>
                            <th>N° Inventaire</th>
                            <th>Matériel</th>
                            <th>Numéro de série</th>
                            <th>Service</th>
                            <th>Fournisseur</th>
                            <th>Utilisateur</th>
                            <th>État</th>
                            <th>Date d'acquisition</th>

                            <?php if ($peutGerer): ?>
                                <th class="text-center">Actions</th>
                            <?php endif; ?>

                        </tr>

                    </thead>

                    <tbody>

                        <?php if (empty($materiels)): ?>

                            <tr>

                                <td
                                    colspan="<?= $peutGerer ? 9 : 8 ?>"
                                    class="text-center py-5 text-muted"
                                >
                                    Aucun matériel trouvé.
                                </td>

                            </tr>

                        <?php else: ?>

                            <?php foreach ($materiels as $m): ?>

                                <?php

                                $nomUtilisateur = trim(
                                    ($m['prenom_utilisateur'] ?? '') . ' ' .
                                    ($m['nom_utilisateur'] ?? '')
                                );

                                if ($nomUtilisateur === '') {
                                    $nomUtilisateur = 'Non affecté';
                                }

                                $etat = $m['etat'] ?? '';

                                $couleur = $couleursEtats[$etat] ?? 'secondary';

                                $libelleEtat = $libellesEtats[$etat] ?? $etat;

                                ?>

                                <tr>

                                    <td class="fw-bold">
                                        <?= e($m['numero_inventaire'] ?: 'N/A') ?>
                                    </td>

                                    <td>

                                        <strong>
                                            <?= e($m['type_materiel']) ?>
                                        </strong>

                                        <div class="text-muted small">
                                            <?= e(trim(
                                                ($m['marque'] ?? '') . ' ' .
                                                ($m['modele'] ?? '')
                                            ) ?: 'Marque et modèle non renseignés') ?>
                                        </div>

                                    </td>

                                    <td>
                                        <?= e($m['numero_serie'] ?: 'Non renseigné') ?>
                                    </td>

                                    <td>

                                        <strong>
                                            <?= e($m['numero_bureau'] ?? '-') ?>
                                        </strong>

                                        <div class="text-muted small">
                                            <?= e($m['nom_service'] ?? 'Non affecté') ?>
                                        </div>

                                    </td>

                                    <td>
                                        <?= e($m['nom_fournisseur'] ?? 'Non renseigné') ?>
                                    </td>

                                    <td>
                                        <?= e($nomUtilisateur) ?>
                                    </td>

                                    <td>

                                        <span class="badge bg-<?= e($couleur) ?>">
                                            <?= e($libelleEtat) ?>
                                        </span>

                                    </td>

                                    <td>
                                        <?= e(afficherDate($m['date_acquisition'] ?? null)) ?>
                                    </td>

                                    <?php if ($peutGerer): ?>

                                        <td class="text-center">

                                            <div class="d-flex justify-content-center gap-1 flex-wrap">

                                                <a
                                                    href="details.php?id=<?= (int)$m['id_materiel'] ?>"
                                                    class="btn btn-sm btn-outline-info"
                                                >
                                                    Voir
                                                </a>

                                                <a
                                                    href="modifier.php?id=<?= (int)$m['id_materiel'] ?>"
                                                    class="btn btn-sm btn-outline-primary"
                                                >
                                                    Modifier
                                                </a>

                                                <a
                                                    href="supprimer.php?id=<?= (int)$m['id_materiel'] ?>"
                                                    class="btn btn-sm btn-outline-danger"
                                                >
                                                    Supprimer
                                                </a>

                                            </div>

                                        </td>

                                    <?php endif; ?>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

        <!-- PAGINATION -->
        <?php if ($totalPages > 1): ?>

            <div class="card-footer bg-white">

                <nav aria-label="Pagination">

                    <ul class="pagination justify-content-center mb-0">

                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                            <a
                                class="page-link"
                                href="?<?= e(http_build_query(array_merge(
                                    $parametresPagination,
                                    ['page' => max(1, $page - 1)]
                                ))) ?>"
                            >
                                Précédent
                            </a>

                        </li>

                        <?php
                        $debut = max(1, $page - 2);
                        $fin = min($totalPages, $page + 2);
                        ?>

                        <?php for ($i = $debut; $i <= $fin; $i++): ?>

                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">

                                <a
                                    class="page-link"
                                    href="?<?= e(http_build_query(array_merge(
                                        $parametresPagination,
                                        ['page' => $i]
                                    ))) ?>"
                                >
                                    <?= $i ?>
                                </a>

                            </li>

                        <?php endfor; ?>

                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                            <a
                                class="page-link"
                                href="?<?= e(http_build_query(array_merge(
                                    $parametresPagination,
                                    ['page' => min($totalPages, $page + 1)]
                                ))) ?>"
                            >
                                Suivant
                            </a>

                        </li>

                    </ul>

                </nav>

            </div>

        <?php endif; ?>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>