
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

function lienPage($num, $params) {
    $params['page'] = $num;
    return '?' . http_build_query($params);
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
$recherche = mb_substr($recherche, 0, 100, 'UTF-8');

$idMateriel = filter_var(
    $_GET['materiel'] ?? null,
    FILTER_VALIDATE_INT
);

$idConsommable = filter_var(
    $_GET['consommable'] ?? null,
    FILTER_VALIDATE_INT
);

if ($idMateriel === false || $idMateriel < 1) {
    $idMateriel = null;
}

if ($idConsommable === false || $idConsommable < 1) {
    $idConsommable = null;
}

$paramsFiltres = [
    'q' => $recherche,
    'materiel' => $idMateriel,
    'consommable' => $idConsommable
];

// --------------------------------------------------
// PAGINATION
// --------------------------------------------------

$parPage = 15;

$page = filter_var(
    $_GET['page'] ?? 1,
    FILTER_VALIDATE_INT
);

if ($page === false || $page < 1) {
    $page = 1;
}

$debut = ($page - 1) * $parPage;

// --------------------------------------------------
// DONNEES
// --------------------------------------------------

$materiels = [];
$consommables = [];
$utilisations = [];

$total = 0;
$totalPages = 1;
$erreur = null;

try {

    // Liste des matériels pour le filtre
    $stmt = $pdo->query("
        SELECT
            id_materiel,
            numero_inventaire,
            type_materiel,
            marque
        FROM materiel
        ORDER BY numero_inventaire ASC
    ");

    $materiels = $stmt->fetchAll();

    // Liste des consommables pour le filtre
    $stmt = $pdo->query("
        SELECT
            id_consommable,
            nom_consommable,
            type_consommable
        FROM consommable
        ORDER BY nom_consommable ASC
    ");

    $consommables = $stmt->fetchAll();

    // --------------------------------------------------
    // CONDITIONS DE RECHERCHE
    // --------------------------------------------------

    $conditions = [];
    $params = [];

    if ($recherche !== '') {
        $conditions[] = "(
            m.numero_inventaire LIKE :rech1
            OR c.nom_consommable LIKE :rech2
        )";

        $params[':rech1'] = '%' . $recherche . '%';
        $params[':rech2'] = '%' . $recherche . '%';
    }

    if ($idMateriel !== null) {
        $conditions[] = "u.id_materiel = :materiel";
        $params[':materiel'] = $idMateriel;
    }

    if ($idConsommable !== null) {
        $conditions[] = "u.id_consommable = :consommable";
        $params[':consommable'] = $idConsommable;
    }

    $sqlWhere = '';

    if (!empty($conditions)) {
        $sqlWhere = ' WHERE ' . implode(' AND ', $conditions);
    }

    // --------------------------------------------------
    // NOMBRE TOTAL DE RESULTATS
    // --------------------------------------------------

    $sqlCount = "
        SELECT COUNT(*)
        FROM utiliser u
        INNER JOIN materiel m
            ON u.id_materiel = m.id_materiel
        INNER JOIN consommable c
            ON u.id_consommable = c.id_consommable
        $sqlWhere
    ";

    $stmt = $pdo->prepare($sqlCount);
    $stmt->execute($params);

    $total = (int) $stmt->fetchColumn();

    $totalPages = max(1, (int) ceil($total / $parPage));

    if ($page > $totalPages) {
        $page = $totalPages;
        $debut = ($page - 1) * $parPage;
    }

    // --------------------------------------------------
    // LISTE DES UTILISATIONS
    // --------------------------------------------------

    $sql = "
        SELECT
            u.id_materiel,
            u.id_consommable,
            u.quantite_utilisee,

            m.numero_inventaire,
            m.type_materiel,
            m.marque,
            m.modele,

            c.nom_consommable,
            c.type_consommable,
            c.stock_actuel,
            c.stock_minimum

        FROM utiliser u

        INNER JOIN materiel m
            ON u.id_materiel = m.id_materiel

        INNER JOIN consommable c
            ON u.id_consommable = c.id_consommable

        $sqlWhere

        ORDER BY
            m.numero_inventaire ASC,
            c.nom_consommable ASC

        LIMIT :limite OFFSET :debut
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $cle => $valeur) {
        $stmt->bindValue($cle, $valeur);
    }

    $stmt->bindValue(':limite', $parPage, PDO::PARAM_INT);
    $stmt->bindValue(':debut', $debut, PDO::PARAM_INT);

    $stmt->execute();

    $utilisations = $stmt->fetchAll();

} catch (PDOException $e) {

    error_log(
        'Erreur liste utilisations : ' . $e->getMessage()
    );

    $erreur = "Impossible de charger les utilisations.";
}

// --------------------------------------------------
// MESSAGES
// --------------------------------------------------

$message = '';

if (isset($_GET['success'])) {

    switch ($_GET['success']) {

        case 'ajoute':
            $message = "Utilisation enregistrée avec succès.";
            break;

        case 'modifie':
            $message = "Utilisation modifiée avec succès.";
            break;

        case 'supprime':
            $message = "Utilisation supprimée avec succès.";
            break;
    }
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Utilisation des consommables</title>

    <link rel="stylesheet"
          href="../../assets/bootstrap/css/bootstrap.min.css">
</head>

<body>

<div class="container-fluid py-4">

    <!-- EN-TETE -->

    <div class="d-flex flex-wrap justify-content-between
                align-items-center mb-4 gap-2">

        <div>
            <h2 class="mb-1">
                Utilisation des consommables
            </h2>

            <p class="text-muted mb-0">
                Suivi des consommables utilisés sur les matériels.
            </p>
        </div>

        <div class="d-flex gap-2">

            <a href="../dashboard.php"
               class="btn btn-outline-secondary">
                Tableau de bord
            </a>

            <?php if ($peutGerer): ?>

                <a href="ajouter.php"
                   class="btn btn-primary">
                    Nouvelle utilisation
                </a>

            <?php endif; ?>

        </div>

    </div>

    <!-- MESSAGES -->

    <?php if ($message !== ''): ?>

        <div class="alert alert-success alert-dismissible fade show"
             role="alert">

            <?= e($message) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Fermer">
            </button>

        </div>

    <?php endif; ?>

    <?php if ($erreur !== null): ?>

        <div class="alert alert-danger">
            <?= e($erreur) ?>
        </div>

    <?php else: ?>

    <!-- FILTRES -->

    <div class="card shadow-sm mb-4">

        <div class="card-header bg-white">
            <strong>Recherche et filtres</strong>
        </div>

        <div class="card-body">

            <form method="GET"
                  action="liste.php">

                <div class="row g-3">

                    <div class="col-md-4">

                        <label for="q"
                               class="form-label">
                            Recherche
                        </label>

                        <input
                            type="text"
                            name="q"
                            id="q"
                            class="form-control"
                            maxlength="100"
                            placeholder="Numéro d'inventaire ou consommable..."
                            value="<?= e($recherche) ?>"
                        >

                    </div>

                    <div class="col-md-3">

                        <label for="materiel"
                               class="form-label">
                            Matériel
                        </label>

                        <select name="materiel"
                                id="materiel"
                                class="form-select">

                            <option value="">
                                Tous les matériels
                            </option>

                            <?php foreach ($materiels as $m): ?>

                                <option
                                    value="<?= (int)$m['id_materiel'] ?>"
                                    <?= $idMateriel == $m['id_materiel']
                                        ? 'selected' : '' ?>
                                >

                                    <?= e($m['numero_inventaire']) ?>
                                    -
                                    <?= e($m['type_materiel']) ?>

                                    <?php if (!empty($m['marque'])): ?>
                                        (<?= e($m['marque']) ?>)
                                    <?php endif; ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-3">

                        <label for="consommable"
                               class="form-label">
                            Consommable
                        </label>

                        <select name="consommable"
                                id="consommable"
                                class="form-select">

                            <option value="">
                                Tous les consommables
                            </option>

                            <?php foreach ($consommables as $c): ?>

                                <option
                                    value="<?= (int)$c['id_consommable'] ?>"
                                    <?= $idConsommable == $c['id_consommable']
                                        ? 'selected' : '' ?>
                                >

                                    <?= e($c['nom_consommable']) ?>

                                    <?php if (!empty($c['type_consommable'])): ?>
                                        (<?= e($c['type_consommable']) ?>)
                                    <?php endif; ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-2 d-flex align-items-end">

                        <button type="submit"
                                class="btn btn-primary w-100">
                            Filtrer
                        </button>

                    </div>

                </div>

                <div class="mt-3">

                    <a href="liste.php"
                       class="btn btn-sm btn-outline-secondary">
                        Réinitialiser les filtres
                    </a>

                </div>

            </form>

        </div>

    </div>

    <!-- TABLEAU -->

    <div class="card shadow-sm">

        <div class="card-header bg-white
                    d-flex justify-content-between
                    align-items-center flex-wrap gap-2">

            <strong>Liste des utilisations</strong>

            <span class="badge bg-secondary">
                <?= $total ?> résultat(s)
            </span>

        </div>

        <div class="card-body p-0">

            <div class="table-responsive">

                <table class="table table-hover
                              table-striped align-middle mb-0">

                    <thead class="table-light">

                        <tr>

                            <th>Matériel</th>

                            <th>Consommable</th>

                            <th>Quantité utilisée</th>

                            <th>Stock actuel</th>

                            <th>État du stock</th>

                            <th class="text-center">
                                Actions
                            </th>

                        </tr>

                    </thead>

                    <tbody>

                    <?php if (empty($utilisations)): ?>

                        <tr>

                            <td colspan="6"
                                class="text-center py-4 text-muted">

                                Aucune utilisation trouvée.

                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach ($utilisations as $a): ?>

                            <?php

                            $stockActuel = (int)($a['stock_actuel'] ?? 0);
                            $stockMinimum = (int)($a['stock_minimum'] ?? 0);

                            $stockAlerte = (
                                $stockActuel <= $stockMinimum
                            );

                            ?>

                            <tr>

                                <td>

                                    <strong>
                                        <?= e($a['numero_inventaire']) ?>
                                    </strong>

                                    <br>

                                    <small class="text-muted">
                                        <?= e($a['type_materiel']) ?>

                                        <?php if (!empty($a['marque'])): ?>
                                            - <?= e($a['marque']) ?>
                                        <?php endif; ?>

                                        <?php if (!empty($a['modele'])): ?>
                                            <?= e($a['modele']) ?>
                                        <?php endif; ?>
                                    </small>

                                </td>

                                <td>

                                    <strong>
                                        <?= e($a['nom_consommable']) ?>
                                    </strong>

                                    <?php if (!empty($a['type_consommable'])): ?>

                                        <br>

                                        <small class="text-muted">
                                            <?= e($a['type_consommable']) ?>
                                        </small>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <span class="badge bg-primary">
                                        <?= (int)$a['quantite_utilisee'] ?>
                                    </span>

                                </td>

                                <td>

                                    <?= $stockActuel ?>

                                </td>

                                <td>

                                    <?php if ($stockAlerte): ?>

                                        <span class="badge bg-danger">
                                            Stock faible
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-success">
                                            Stock suffisant
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td class="text-center">

                                    <div class="d-flex justify-content-center
                                                flex-wrap gap-1">

                                        <a
                                            href="details.php?mat=<?= (int)$a['id_materiel'] ?>&cons=<?= (int)$a['id_consommable'] ?>"
                                            class="btn btn-sm btn-outline-info"
                                        >
                                            Détails
                                        </a>

                                        <?php if ($peutGerer): ?>

                                            <a
                                                href="modifier.php?mat=<?= (int)$a['id_materiel'] ?>&cons=<?= (int)$a['id_consommable'] ?>"
                                                class="btn btn-sm btn-outline-warning"
                                            >
                                                Modifier
                                            </a>

                                            <a
                                                href="supprimer.php?mat=<?= (int)$a['id_materiel'] ?>&cons=<?= (int)$a['id_consommable'] ?>"
                                                class="btn btn-sm btn-outline-danger"
                                            >
                                                Supprimer
                                            </a>

                                        <?php endif; ?>

                                    </div>

                                </td>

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

                    <ul class="pagination
                               justify-content-center mb-0">

                        <li class="page-item
                            <?= $page <= 1 ? 'disabled' : '' ?>">

                            <a class="page-link"
                               href="<?= e(lienPage($page - 1, $paramsFiltres)) ?>">
                                Précédent
                            </a>

                        </li>

                        <?php

                        $debutPagination = max(1, $page - 2);
                        $finPagination = min(
                            $totalPages,
                            $page + 2
                        );

                        ?>

                        <?php for (
                            $i = $debutPagination;
                            $i <= $finPagination;
                            $i++
                        ): ?>

                            <li class="page-item
                                <?= $i === $page ? 'active' : '' ?>">

                                <a class="page-link"
                                   href="<?= e(lienPage($i, $paramsFiltres)) ?>">

                                    <?= $i ?>

                                </a>

                            </li>

                        <?php endfor; ?>

                        <li class="page-item
                            <?= $page >= $totalPages ? 'disabled' : '' ?>">

                            <a class="page-link"
                               href="<?= e(lienPage($page + 1, $paramsFiltres)) ?>">
                                Suivant
                            </a>

                        </li>

                    </ul>

                </nav>

                <p class="text-center text-muted small mt-2 mb-0">

                    Page <?= $page ?> sur <?= $totalPages ?>

                </p>

            </div>

        <?php endif; ?>

    </div>

    <?php endif; ?>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>