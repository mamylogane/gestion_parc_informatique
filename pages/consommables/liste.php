
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien', 'Agent']);

date_default_timezone_set('Indian/Antananarivo');

$role = $_SESSION['user_role'] ?? '';
$peutGerer = in_array($role, ['Admin', 'Technicien'], true);

// --------------------------------------------------
// FONCTIONS
// --------------------------------------------------

function e($valeur)
{
    return htmlspecialchars(
        (string)($valeur ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function dateFr($date)
{
    if (empty($date)) {
        return '—';
    }

    $timestamp = strtotime($date);

    return $timestamp
        ? date('d/m/Y', $timestamp)
        : '—';
}

function lienPage($page, $parametres = [])
{
    $parametres['page'] = $page;

    return '?' . http_build_query($parametres);
}

// --------------------------------------------------
// RECHERCHE ET FILTRES
// --------------------------------------------------

$recherche = trim($_GET['q'] ?? '');
$recherche = mb_substr($recherche, 0, 100, 'UTF-8');

$typeFiltre = trim($_GET['type'] ?? '');
$stockFiltre = $_GET['stock'] ?? '';
$filtreAlerte = isset($_GET['alerte']) && $_GET['alerte'] === '1';

$typesAutorises = [
    'normal',
    'faible',
    'rupture'
];

if (!in_array($stockFiltre, $typesAutorises, true)) {
    $stockFiltre = '';
}

// --------------------------------------------------
// TYPES DE CONSOMMABLES DISPONIBLES
// --------------------------------------------------

$requeteTypes = $pdo->query("
    SELECT DISTINCT type_consommable
    FROM consommable
    WHERE type_consommable IS NOT NULL
      AND TRIM(type_consommable) <> ''
    ORDER BY type_consommable ASC
");

$typesConsommables = $requeteTypes->fetchAll(PDO::FETCH_COLUMN);

if (
    $typeFiltre !== ''
    && !in_array($typeFiltre, $typesConsommables, true)
) {
    $typeFiltre = '';
}

// --------------------------------------------------
// CONDITIONS SQL
// --------------------------------------------------

$conditions = [];
$parametres = [];

if ($recherche !== '') {
    $conditions[] = "(
        c.nom_consommable LIKE :rech1
        OR c.type_consommable LIKE :rech2
        OR CAST(c.id_consommable AS CHAR) LIKE :rech3
    )";

    $valeurRecherche = '%' . $recherche . '%';

    $parametres[':rech1'] = $valeurRecherche;
    $parametres[':rech2'] = $valeurRecherche;
    $parametres[':rech3'] = $valeurRecherche;
}

if ($typeFiltre !== '') {
    $conditions[] = "c.type_consommable = :type";
    $parametres[':type'] = $typeFiltre;
}

if ($filtreAlerte) {
    $conditions[] = "
        COALESCE(c.stock_actuel, 0)
        <= COALESCE(c.stock_minimum, 0)
    ";
}

if ($stockFiltre === 'rupture') {
    $conditions[] = "COALESCE(c.stock_actuel, 0) <= 0";
} elseif ($stockFiltre === 'faible') {
    $conditions[] = "
        COALESCE(c.stock_actuel, 0) > 0
        AND COALESCE(c.stock_actuel, 0)
            <= COALESCE(c.stock_minimum, 0)
    ";
} elseif ($stockFiltre === 'normal') {
    $conditions[] = "
        COALESCE(c.stock_actuel, 0)
        > COALESCE(c.stock_minimum, 0)
    ";
}

$whereSQL = '';

if (!empty($conditions)) {
    $whereSQL = ' WHERE ' . implode(' AND ', $conditions);
}

// --------------------------------------------------
// STATISTIQUES GÉNÉRALES
// --------------------------------------------------

$requeteStats = $pdo->query("
    SELECT
        COUNT(*) AS total,

        SUM(
            CASE
                WHEN COALESCE(stock_actuel, 0) <= 0
                THEN 1 ELSE 0
            END
        ) AS ruptures,

        SUM(
            CASE
                WHEN COALESCE(stock_actuel, 0) > 0
                 AND COALESCE(stock_actuel, 0)
                     <= COALESCE(stock_minimum, 0)
                THEN 1 ELSE 0
            END
        ) AS stocks_faibles,

        SUM(
            CASE
                WHEN COALESCE(stock_actuel, 0)
                     > COALESCE(stock_minimum, 0)
                THEN 1 ELSE 0
            END
        ) AS stocks_normaux

    FROM consommable
");

$stats = $requeteStats->fetch();

$totalConsommables = (int)($stats['total'] ?? 0);
$totalRuptures = (int)($stats['ruptures'] ?? 0);
$totalFaibles = (int)($stats['stocks_faibles'] ?? 0);
$totalNormaux = (int)($stats['stocks_normaux'] ?? 0);

$totalAlertes = $totalRuptures + $totalFaibles;

// --------------------------------------------------
// PAGINATION
// --------------------------------------------------

$parPage = 15;

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);

if (!$page || $page < 1) {
    $page = 1;
}

// Nombre de résultats correspondant aux filtres
$sqlCount = "
    SELECT COUNT(*)
    FROM consommable c
    $whereSQL
";

$stmtCount = $pdo->prepare($sqlCount);

foreach ($parametres as $cle => $valeur) {
    $stmtCount->bindValue($cle, $valeur, PDO::PARAM_STR);
}

$stmtCount->execute();

$totalResultats = (int)$stmtCount->fetchColumn();

$totalPages = max(1, (int)ceil($totalResultats / $parPage));

if ($page > $totalPages) {
    $page = $totalPages;
}

$debut = ($page - 1) * $parPage;

// --------------------------------------------------
// LISTE DES CONSOMMABLES ET MOUVEMENTS
// --------------------------------------------------

$sql = "
    SELECT
        c.id_consommable,
        c.nom_consommable,
        c.type_consommable,
        c.stock_actuel,
        c.stock_minimum,
        c.date_ajout,

        COALESCE(m.total_entrees, 0) AS total_entrees,
        COALESCE(m.total_sorties, 0) AS total_sorties,
        m.dernier_mouvement

    FROM consommable c

    LEFT JOIN (
        SELECT
            id_consommable,

            SUM(
                CASE
                    WHEN type_mouvement = 'Entree'
                    THEN quantite ELSE 0
                END
            ) AS total_entrees,

            SUM(
                CASE
                    WHEN type_mouvement = 'Sortie'
                    THEN quantite ELSE 0
                END
            ) AS total_sorties,

            MAX(date_mouvement) AS dernier_mouvement

        FROM mouvement_consommable
        GROUP BY id_consommable
    ) m ON m.id_consommable = c.id_consommable

    $whereSQL

    ORDER BY
        CASE
            WHEN COALESCE(c.stock_actuel, 0) <= 0 THEN 0
            WHEN COALESCE(c.stock_actuel, 0)
                 <= COALESCE(c.stock_minimum, 0) THEN 1
            ELSE 2
        END ASC,

        COALESCE(c.stock_actuel, 0) ASC,
        c.nom_consommable ASC

    LIMIT :limite OFFSET :debut
";

$stmt = $pdo->prepare($sql);

foreach ($parametres as $cle => $valeur) {
    $stmt->bindValue($cle, $valeur, PDO::PARAM_STR);
}

$stmt->bindValue(':limite', $parPage, PDO::PARAM_INT);
$stmt->bindValue(':debut', $debut, PDO::PARAM_INT);

$stmt->execute();

$consommables = $stmt->fetchAll();

// --------------------------------------------------
// PARAMÈTRES DE PAGINATION
// --------------------------------------------------

$parametresPagination = [];

if ($recherche !== '') {
    $parametresPagination['q'] = $recherche;
}

if ($typeFiltre !== '') {
    $parametresPagination['type'] = $typeFiltre;
}

if ($stockFiltre !== '') {
    $parametresPagination['stock'] = $stockFiltre;
}

if ($filtreAlerte) {
    $parametresPagination['alerte'] = '1';
}

// --------------------------------------------------
// MESSAGES DE CONFIRMATION
// --------------------------------------------------

$messages = [
    'ajoute' => 'Consommable ajouté avec succès.',
    'modifie' => 'Consommable modifié avec succès.',
    'supprime' => 'Consommable supprimé avec succès.',
    'mouvement' => 'Mouvement de stock enregistré avec succès.'
];

$success = $_GET['success'] ?? '';
$messageSucces = $messages[$success] ?? '';

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gestion des consommables</title>

    <link
        rel="stylesheet"
        href="../../assets/bootstrap/css/bootstrap.min.css"
    >

    <style>
        body {
            background: #f5f7fa;
            color: #263445;
        }

        .page-title {
            font-weight: 700;
            color: #243447;
        }

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.05);
        }

        .stat-card {
            height: 100%;
        }

        .stat-number {
            font-size: 1.8rem;
            font-weight: 700;
        }

        .table th {
            white-space: nowrap;
            font-size: 0.88rem;
            background: #f1f4f8;
        }

        .table td {
            vertical-align: middle;
        }

        .badge-alerte {
            animation: pulse 1.8s infinite;
        }

        @keyframes pulse {
            0%, 100% {
                opacity: 1;
            }

            50% {
                opacity: 0.65;
            }
        }

        .ligne-rupture {
            background-color: #fff0f0 !important;
        }

        .ligne-faible {
            background-color: #fff8e6 !important;
        }

        .actions {
            white-space: nowrap;
        }

        .btn {
            border-radius: 7px;
        }

        .filtre-card {
            background: #fff;
        }

        @media (max-width: 768px) {
            .stat-number {
                font-size: 1.4rem;
            }

            .page-header {
                align-items: flex-start !important;
                flex-direction: column;
                gap: 12px;
            }
        }
    </style>
</head>

<body>

<div class="container-fluid py-4 px-3 px-md-4">

    <!-- EN-TÊTE -->

    <div class="d-flex justify-content-between page-header mb-4">

        <div>
            <h2 class="page-title mb-1">
                Gestion des consommables
            </h2>

            <p class="text-muted mb-0">
                Suivi des stocks, des entrées et des sorties.
            </p>
        </div>

        <div class="d-flex flex-wrap gap-2">

            <a href="../dashboard.php" class="btn btn-outline-secondary">
                ← Tableau de bord
            </a>

            <?php if ($peutGerer): ?>
                <a href="ajouter.php" class="btn btn-primary">
                    + Ajouter un consommable
                </a>
            <?php endif; ?>

        </div>

    </div>

    <!-- MESSAGE -->

    <?php if ($messageSucces !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <?= e($messageSucces) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Fermer"
            ></button>
        </div>
    <?php endif; ?>

    <!-- STATISTIQUES -->

    <div class="row g-3 mb-4">

        <div class="col-6 col-lg-3">
            <div class="card stat-card p-3">
                <div class="text-muted small">
                    Total consommables
                </div>

                <div class="stat-number text-primary">
                    <?= $totalConsommables ?>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="card stat-card p-3">
                <div class="text-muted small">
                    Stock normal
                </div>

                <div class="stat-number text-success">
                    <?= $totalNormaux ?>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="card stat-card p-3">
                <div class="text-muted small">
                    Stock faible
                </div>

                <div class="stat-number text-warning">
                    <?= $totalFaibles ?>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="card stat-card p-3">
                <div class="text-muted small">
                    Rupture de stock
                </div>

                <div class="stat-number text-danger">
                    <?= $totalRuptures ?>
                </div>
            </div>
        </div>

    </div>

    <!-- FILTRES -->

    <div class="card filtre-card p-3 mb-4">

        <form method="GET" action="liste.php">

            <div class="row g-3 align-items-end">

                <div class="col-12 col-md-4">

                    <label for="q" class="form-label">
                        Rechercher
                    </label>

                    <input
                        type="text"
                        name="q"
                        id="q"
                        class="form-control"
                        placeholder="Nom, type ou identifiant..."
                        value="<?= e($recherche) ?>"
                        maxlength="100"
                    >

                </div>

                <div class="col-12 col-md-3">

                    <label for="type" class="form-label">
                        Type de consommable
                    </label>

                    <select
                        name="type"
                        id="type"
                        class="form-select"
                    >

                        <option value="">
                            Tous les types
                        </option>

                        <?php foreach ($typesConsommables as $type): ?>

                            <option
                                value="<?= e($type) ?>"
                                <?= $typeFiltre === $type ? 'selected' : '' ?>
                            >
                                <?= e($type) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-12 col-md-3">

                    <label for="stock" class="form-label">
                        État du stock
                    </label>

                    <select
                        name="stock"
                        id="stock"
                        class="form-select"
                    >

                        <option value="">Tous les stocks</option>

                        <option
                            value="normal"
                            <?= $stockFiltre === 'normal' ? 'selected' : '' ?>
                        >
                            Stock normal
                        </option>

                        <option
                            value="faible"
                            <?= $stockFiltre === 'faible' ? 'selected' : '' ?>
                        >
                            Stock faible
                        </option>

                        <option
                            value="rupture"
                            <?= $stockFiltre === 'rupture' ? 'selected' : '' ?>
                        >
                            Rupture
                        </option>

                    </select>

                </div>

                <div class="col-12 col-md-2">

                    <div class="form-check mb-2">

                        <input
                            type="checkbox"
                            class="form-check-input"
                            name="alerte"
                            id="alerte"
                            value="1"
                            <?= $filtreAlerte ? 'checked' : '' ?>
                        >

                        <label class="form-check-label" for="alerte">
                            Alertes uniquement
                        </label>

                    </div>

                    <button type="submit" class="btn btn-primary w-100">
                        Filtrer
                    </button>

                </div>

            </div>

            <?php if (
                $recherche !== ''
                || $typeFiltre !== ''
                || $stockFiltre !== ''
                || $filtreAlerte
            ): ?>

                <div class="mt-3">
                    <a href="liste.php" class="btn btn-sm btn-outline-secondary">
                        Réinitialiser les filtres
                    </a>
                </div>

            <?php endif; ?>

        </form>

    </div>

    <!-- TABLEAU -->

    <div class="card p-3">

        <div class="d-flex justify-content-between align-items-center mb-3">

            <h5 class="mb-0">
                Liste des consommables
            </h5>

            <span class="badge bg-secondary">
                <?= $totalResultats ?> résultat(s)
            </span>

        </div>

        <div class="table-responsive">

            <table class="table table-hover align-middle">

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nom</th>
                        <th>Type</th>
                        <th>Stock actuel</th>
                        <th>Stock minimum</th>
                        <th>État</th>
                        <th>Entrées</th>
                        <th>Sorties</th>
                        <th>Dernier mouvement</th>
                        <th>Date d'ajout</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($consommables)): ?>

                    <tr>
                        <td colspan="11" class="text-center text-muted py-4">
                            Aucun consommable trouvé.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($consommables as $c): ?>

                        <?php
                        $stock = (int)($c['stock_actuel'] ?? 0);
                        $minimum = (int)($c['stock_minimum'] ?? 0);

                        if ($stock <= 0) {
                            $etatStock = 'Rupture';
                            $couleur = 'danger';
                            $classeLigne = 'ligne-rupture';
                        } elseif ($stock <= $minimum) {
                            $etatStock = 'Stock faible';
                            $couleur = 'warning text-dark';
                            $classeLigne = 'ligne-faible';
                        } else {
                            $etatStock = 'Normal';
                            $couleur = 'success';
                            $classeLigne = '';
                        }
                        ?>

                        <tr class="<?= e($classeLigne) ?>">

                            <td>
                                #<?= (int)$c['id_consommable'] ?>
                            </td>

                            <td class="fw-semibold">
                                <?= e($c['nom_consommable']) ?>
                            </td>

                            <td>
                                <?= e($c['type_consommable'] ?: '—') ?>
                            </td>

                            <td class="fw-bold">
                                <?= $stock ?>
                            </td>

                            <td>
                                <?= $minimum ?>
                            </td>

                            <td>

                                <span class="badge bg-<?= e($couleur) ?> <?= $stock <= $minimum ? 'badge-alerte' : '' ?>">
                                    <?= e($etatStock) ?>
                                </span>

                            </td>

                            <td class="text-success fw-semibold">
                                +<?= (int)$c['total_entrees'] ?>
                            </td>

                            <td class="text-danger fw-semibold">
                                -<?= (int)$c['total_sorties'] ?>
                            </td>

                            <td>
                                <?= e(dateFr($c['dernier_mouvement'])) ?>
                            </td>

                            <td>
                                <?= e(dateFr($c['date_ajout'])) ?>
                            </td>

                            <td class="actions">

                                <a
                                    href="details.php?id=<?= (int)$c['id_consommable'] ?>"
                                    class="btn btn-sm btn-outline-primary"
                                    title="Voir les détails"
                                >
                                    Voir
                                </a>

                                <a
                                    href="mouvements.php?id=<?= (int)$c['id_consommable'] ?>"
                                    class="btn btn-sm btn-outline-info"
                                    title="Voir les mouvements"
                                >
                                    Mouvements
                                </a>

                                <?php if ($peutGerer): ?>

                                    <a
                                        href="modifier.php?id=<?= (int)$c['id_consommable'] ?>"
                                        class="btn btn-sm btn-outline-warning"
                                        title="Modifier"
                                    >
                                        Modifier
                                    </a>

                                    <a
                                        href="supprimer.php?id=<?= (int)$c['id_consommable'] ?>"
                                        class="btn btn-sm btn-outline-danger"
                                        title="Supprimer"
                                    >
                                        Supprimer
                                    </a>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <!-- PAGINATION -->

        <?php if ($totalPages > 1): ?>

            <nav aria-label="Pagination des consommables">

                <ul class="pagination justify-content-center flex-wrap mb-0">

                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                        <a
                            class="page-link"
                            href="<?= e(lienPage(max(1, $page - 1), $parametresPagination)) ?>"
                        >
                            Précédent
                        </a>

                    </li>

                    <?php
                    $debutPage = max(1, $page - 2);
                    $finPage = min($totalPages, $page + 2);
                    ?>

                    <?php for ($i = $debutPage; $i <= $finPage; $i++): ?>

                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">

                            <a
                                class="page-link"
                                href="<?= e(lienPage($i, $parametresPagination)) ?>"
                            >
                                <?= $i ?>
                            </a>

                        </li>

                    <?php endfor; ?>

                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                        <a
                            class="page-link"
                            href="<?= e(lienPage(min($totalPages, $page + 1), $parametresPagination)) ?>"
                        >
                            Suivant
                        </a>

                    </li>

                </ul>

            </nav>

        <?php endif; ?>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>