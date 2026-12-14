
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien', 'Agent']);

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
    if (empty($date)) {
        return '-';
    }

    $timestamp = strtotime($date);

    return $timestamp !== false
        ? date('d/m/Y', $timestamp)
        : '-';
}

function lienPage($numero, $parametres) {
    $parametres['page'] = $numero;
    return '?' . http_build_query($parametres);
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
// VALEURS AUTORISÉES
// --------------------------------------------------

$libellesTypes = [
    'RAM' => 'Mémoire RAM',
    'Disque_dur' => 'Disque dur',
    'Alimentation' => 'Bloc d\'alimentation',
    'Carte_son' => 'Carte son',
    'Pile_BIOS' => 'Pile BIOS',
    'Carte_graphique' => 'Carte graphique'
];

$couleursEtats = [
    'Fonctionnel' => 'success',
    'Defectueux' => 'danger',
    'Absent' => 'secondary'
];

// --------------------------------------------------
// RECHERCHE
// --------------------------------------------------

$recherche = '';

if (isset($_GET['q']) && is_string($_GET['q'])) {
    $recherche = trim($_GET['q']);

    $recherche = function_exists('mb_substr')
        ? mb_substr($recherche, 0, 100, 'UTF-8')
        : substr($recherche, 0, 100);
}

// --------------------------------------------------
// FILTRES
// --------------------------------------------------

$filtre_type = '';

if (
    isset($_GET['type']) &&
    is_string($_GET['type']) &&
    array_key_exists($_GET['type'], $libellesTypes)
) {
    $filtre_type = $_GET['type'];
}

$etatsAutorises = [
    'Fonctionnel',
    'Defectueux',
    'Absent'
];

$filtre_etat = '';

if (
    isset($_GET['etat']) &&
    is_string($_GET['etat']) &&
    in_array($_GET['etat'], $etatsAutorises, true)
) {
    $filtre_etat = $_GET['etat'];
}

// --------------------------------------------------
// PAGINATION
// --------------------------------------------------

$parPage = 15;

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);

if (!$page || $page < 1) {
    $page = 1;
}

$offset = ($page - 1) * $parPage;

// --------------------------------------------------
// VARIABLES
// --------------------------------------------------

$composants = [];
$total = 0;
$totalPages = 1;

$stats = [
    'total' => 0,
    'fonctionnel' => 0,
    'defectueux' => 0,
    'absent' => 0
];

$erreurChargement = false;

// --------------------------------------------------
// REQUÊTES SQL
// --------------------------------------------------

try {

    // Statistiques générales
    $stmtStats = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN etat = 'Fonctionnel' THEN 1 ELSE 0 END) AS fonctionnel,
            SUM(CASE WHEN etat = 'Defectueux' THEN 1 ELSE 0 END) AS defectueux,
            SUM(CASE WHEN etat = 'Absent' THEN 1 ELSE 0 END) AS absent
        FROM composant
    ");

    $resultatStats = $stmtStats->fetch();

    if ($resultatStats) {
        $stats = [
            'total' => (int)$resultatStats['total'],
            'fonctionnel' => (int)$resultatStats['fonctionnel'],
            'defectueux' => (int)$resultatStats['defectueux'],
            'absent' => (int)$resultatStats['absent']
        ];
    }

    // Construction des conditions
    $conditions = [];
    $params = [];

    if ($recherche !== '') {

        $conditions[] = "(
            m.numero_inventaire LIKE :rech_inventaire
            OR m.type_materiel LIKE :rech_type
            OR m.marque LIKE :rech_marque
            OR m.modele LIKE :rech_modele
            OR s.nom_service LIKE :rech_service
            OR CAST(c.id_composant AS CHAR) LIKE :rech_id
        )";

        $motif = '%' . $recherche . '%';

        $params[':rech_inventaire'] = $motif;
        $params[':rech_type'] = $motif;
        $params[':rech_marque'] = $motif;
        $params[':rech_modele'] = $motif;
        $params[':rech_service'] = $motif;
        $params[':rech_id'] = $motif;
    }

    if ($filtre_type !== '') {
        $conditions[] = "c.type_composant = :type";
        $params[':type'] = $filtre_type;
    }

    if ($filtre_etat !== '') {
        $conditions[] = "c.etat = :etat";
        $params[':etat'] = $filtre_etat;
    }

    $sqlWhere = !empty($conditions)
        ? 'WHERE ' . implode(' AND ', $conditions)
        : '';

    // Nombre de résultats filtrés
    $sqlCount = "
        SELECT COUNT(*)
        FROM composant c
        LEFT JOIN materiel m
            ON m.id_materiel = c.id_materiel
        LEFT JOIN service s
            ON s.id_service = m.id_service
        $sqlWhere
    ";

    $stmtCount = $pdo->prepare($sqlCount);
    $stmtCount->execute($params);

    $total = (int)$stmtCount->fetchColumn();

    $totalPages = max(
        1,
        (int)ceil($total / $parPage)
    );

    if ($page > $totalPages) {
        $page = $totalPages;
    }

    $offset = ($page - 1) * $parPage;

    // Liste des composants
    $sqlListe = "
        SELECT
            c.id_composant,
            c.id_materiel,
            c.type_composant,
            c.etat,
            c.date_verification,

            m.numero_inventaire,
            m.type_materiel,
            m.marque,
            m.modele,

            s.nom_service

        FROM composant c

        LEFT JOIN materiel m
            ON m.id_materiel = c.id_materiel

        LEFT JOIN service s
            ON s.id_service = m.id_service

        $sqlWhere

        ORDER BY
            c.date_verification DESC,
            c.id_composant DESC

        LIMIT :limite OFFSET :debut
    ";

    $stmt = $pdo->prepare($sqlListe);

    foreach ($params as $nom => $valeur) {
        $stmt->bindValue(
            $nom,
            $valeur,
            PDO::PARAM_STR
        );
    }

    $stmt->bindValue(
        ':limite',
        $parPage,
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        ':debut',
        $offset,
        PDO::PARAM_INT
    );

    $stmt->execute();

    $composants = $stmt->fetchAll();

} catch (PDOException $ex) {

    error_log(
        'Erreur liste composants : ' . $ex->getMessage()
    );

    $erreurChargement = true;
}

// --------------------------------------------------
// PARAMÈTRES DE PAGINATION
// --------------------------------------------------

$parametresUrl = [];

if ($recherche !== '') {
    $parametresUrl['q'] = $recherche;
}

if ($filtre_type !== '') {
    $parametresUrl['type'] = $filtre_type;
}

if ($filtre_etat !== '') {
    $parametresUrl['etat'] = $filtre_etat;
}

// --------------------------------------------------
// MESSAGE DE SUCCÈS
// --------------------------------------------------

$success = '';

if (isset($_GET['success']) && is_string($_GET['success'])) {

    $success = match ($_GET['success']) {
        'ajoute' => 'Le composant a été ajouté avec succès.',
        'modifie' => 'Le composant a été modifié avec succès.',
        'supprime' => 'Le composant a été supprimé avec succès.',
        default => ''
    };
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gestion des composants - DSIC</title>

    <link rel="stylesheet" href="../../assets/bootstrap/css/bootstrap.min.css">

    <style>
        body {
            background-color: #f5f7fa;
        }

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
        }

        .stat-card {
            transition: transform 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-3px);
        }

        .stat-number {
            font-size: 25px;
            font-weight: 700;
        }

        .table {
            vertical-align: middle;
        }

        .table thead th {
            white-space: nowrap;
        }

        .badge {
            padding: 7px 10px;
        }

        @media (max-width: 768px) {
            .container-fluid {
                padding-left: 12px !important;
                padding-right: 12px !important;
            }
        }
    </style>

</head>

<body>

<div class="container-fluid py-4 px-4">

    <!-- EN-TÊTE -->

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>

            <h3 class="mb-1">
                Gestion des composants
            </h3>

            <p class="text-muted mb-0">
                Suivi des pièces détachées et de leur état.
            </p>

        </div>

        <div class="d-flex gap-2">

            <a href="../dashboard.php"
               class="btn btn-outline-secondary btn-sm">
                Retour au tableau de bord
            </a>

            <?php if ($peutGerer): ?>

                <a href="ajouter.php"
                   class="btn btn-primary btn-sm">
                    + Ajouter un composant
                </a>

            <?php endif; ?>

        </div>

    </div>

    <!-- MESSAGE DE SUCCÈS -->

    <?php if ($success !== ''): ?>

        <div class="alert alert-success alert-dismissible fade show">

            <?= e($success) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <?php if ($erreurChargement): ?>

        <div class="alert alert-danger">
            Une erreur est survenue lors du chargement des composants.
            Veuillez réessayer ultérieurement.
        </div>

    <?php else: ?>

        <!-- STATISTIQUES -->

        <div class="row g-3 mb-4">

            <div class="col-6 col-md-3">

                <div class="card stat-card p-3">

                    <div class="text-muted">
                        Total composants
                    </div>

                    <div class="stat-number text-primary">
                        <?= $stats['total'] ?>
                    </div>

                </div>

            </div>

            <div class="col-6 col-md-3">

                <div class="card stat-card p-3">

                    <div class="text-muted">
                        Fonctionnels
                    </div>

                    <div class="stat-number text-success">
                        <?= $stats['fonctionnel'] ?>
                    </div>

                </div>

            </div>

            <div class="col-6 col-md-3">

                <div class="card stat-card p-3">

                    <div class="text-muted">
                        Défectueux
                    </div>

                    <div class="stat-number text-danger">
                        <?= $stats['defectueux'] ?>
                    </div>

                </div>

            </div>

            <div class="col-6 col-md-3">

                <div class="card stat-card p-3">

                    <div class="text-muted">
                        Absents
                    </div>

                    <div class="stat-number text-secondary">
                        <?= $stats['absent'] ?>
                    </div>

                </div>

            </div>

        </div>

        <!-- FILTRES -->

        <div class="card shadow-sm mb-4">

            <div class="card-body">

                <form method="GET"
                      action="liste.php"
                      class="row g-2 align-items-end">

                    <div class="col-md-4">

                        <label class="form-label">
                            Recherche
                        </label>

                        <input
                            type="text"
                            name="q"
                            class="form-control"
                            placeholder="Inventaire, matériel, marque, service..."
                            value="<?= e($recherche) ?>"
                            maxlength="100"
                        >

                    </div>

                    <div class="col-md-3">

                        <label class="form-label">
                            Type de composant
                        </label>

                        <select name="type" class="form-select">

                            <option value="">
                                Tous les types
                            </option>

                            <?php foreach ($libellesTypes as $val => $lib): ?>

                                <option
                                    value="<?= e($val) ?>"
                                    <?= $filtre_type === $val ? 'selected' : '' ?>
                                >
                                    <?= e($lib) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-3">

                        <label class="form-label">
                            État
                        </label>

                        <select name="etat" class="form-select">

                            <option value="">
                                Tous les états
                            </option>

                            <option value="Fonctionnel"
                                <?= $filtre_etat === 'Fonctionnel' ? 'selected' : '' ?>>
                                Fonctionnel
                            </option>

                            <option value="Defectueux"
                                <?= $filtre_etat === 'Defectueux' ? 'selected' : '' ?>>
                                Défectueux
                            </option>

                            <option value="Absent"
                                <?= $filtre_etat === 'Absent' ? 'selected' : '' ?>>
                                Absent
                            </option>

                        </select>

                    </div>

                    <div class="col-md-2 d-flex gap-2">

                        <button type="submit"
                                class="btn btn-primary flex-fill">
                            Filtrer
                        </button>

                        <a href="liste.php"
                           class="btn btn-outline-secondary">
                            Réinitialiser
                        </a>

                    </div>

                </form>

            </div>

        </div>

        <!-- TABLEAU -->

        <div class="card shadow-sm">

            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">

                <strong>Liste des composants</strong>

                <span class="badge bg-secondary">
                    <?= $total ?> élément(s)
                </span>

            </div>

            <div class="card-body p-0">

                <?php if (empty($composants)): ?>

                    <div class="text-center text-muted py-5">
                        Aucun composant trouvé.
                    </div>

                <?php else: ?>

                    <div class="table-responsive">

                        <table class="table table-hover align-middle mb-0">

                            <thead class="table-light">

                                <tr>

                                    <th>Matériel associé</th>

                                    <th>Type de composant</th>

                                    <th>Service</th>

                                    <th>État</th>

                                    <th>Date de vérification</th>

                                    <th class="text-end pe-4">
                                        Actions
                                    </th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($composants as $c): ?>

                                    <?php
                                    $etat = $c['etat'] ?? '';

                                    $couleur = $couleursEtats[$etat] ?? 'secondary';

                                    $type = $c['type_composant'] ?? '';
                                    ?>

                                    <tr>

                                        <!-- MATÉRIEL -->

                                        <td>

                                            <?php if (!empty($c['numero_inventaire'])): ?>

                                                <strong>
                                                    <?= e($c['numero_inventaire']) ?>
                                                </strong>

                                                <br>

                                                <small class="text-muted">
                                                    <?= e($c['type_materiel']) ?>
                                                    <?= e($c['marque']) ?>
                                                    <?= e($c['modele']) ?>
                                                </small>

                                            <?php else: ?>

                                                <span class="text-muted">
                                                    Matériel non disponible
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <!-- TYPE -->

                                        <td>
                                            <?= e($libellesTypes[$type] ?? $type) ?>
                                        </td>

                                        <!-- SERVICE -->

                                        <td>
                                            <?= e($c['nom_service'] ?: 'Non affecté') ?>
                                        </td>

                                        <!-- ÉTAT -->

                                        <td>

                                            <span class="badge bg-<?= e($couleur) ?>">
                                                <?= e($etat ?: 'Non renseigné') ?>
                                            </span>

                                        </td>

                                        <!-- DATE -->

                                        <td>
                                            <?= e(dateFr($c['date_verification'])) ?>
                                        </td>

                                        <!-- ACTIONS -->

                                        <td class="text-end pe-4">

                                            <div class="d-flex justify-content-end flex-wrap gap-1">

                                                <a
                                                    href="details.php?id=<?= (int)$c['id_composant'] ?>"
                                                    class="btn btn-sm btn-outline-primary"
                                                >
                                                    Voir
                                                </a>

                                                <?php if ($peutGerer): ?>

                                                    <a
                                                        href="modifier.php?id=<?= (int)$c['id_composant'] ?>"
                                                        class="btn btn-sm btn-outline-warning"
                                                    >
                                                        Modifier
                                                    </a>

                                                    <a
                                                        href="supprimer.php?id=<?= (int)$c['id_composant'] ?>"
                                                        class="btn btn-sm btn-outline-danger"
                                                    >
                                                        Supprimer
                                                    </a>

                                                <?php endif; ?>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </div>

            <!-- PAGINATION -->

            <?php if ($totalPages > 1): ?>

                <div class="card-footer bg-white">

                    <nav aria-label="Pagination des composants">

                        <ul class="pagination justify-content-center flex-wrap mb-0">

                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                                <a class="page-link"
                                   href="<?= e(lienPage(max(1, $page - 1), $parametresUrl)) ?>">
                                    Précédent
                                </a>

                            </li>

                            <?php
                            $debut = max(1, $page - 2);
                            $fin = min($totalPages, $page + 2);
                            ?>

                            <?php for ($i = $debut; $i <= $fin; $i++): ?>

                                <li class="page-item <?= $i === $page ? 'active' : '' ?>">

                                    <a class="page-link"
                                       href="<?= e(lienPage($i, $parametresUrl)) ?>">
                                        <?= $i ?>
                                    </a>

                                </li>

                            <?php endfor; ?>

                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                                <a class="page-link"
                                   href="<?= e(lienPage(min($totalPages, $page + 1), $parametresUrl)) ?>">
                                    Suivant
                                </a>

                            </li>

                        </ul>

                    </nav>

                </div>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>
