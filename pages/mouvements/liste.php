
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

function dateValide($date) {
    if ($date === '') {
        return false;
    }

    $d = DateTime::createFromFormat('Y-m-d', $date);

    return $d && $d->format('Y-m-d') === $date;
}

// --------------------------------------------------
// IDENTIFIANT DU CONSOMMABLE (OPTIONNEL)
// --------------------------------------------------

$idConsommable = null;

if (isset($_GET['id'])) {
    $idConsommable = filter_var(
        $_GET['id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if (!$idConsommable) {
        header('Location: ../consommables/liste.php');
        exit;
    }
}

// --------------------------------------------------
// VÉRIFICATION DU CONSOMMABLE SI MODE DÉTAILLÉ
// --------------------------------------------------

$consommableSelectionne = null;

if ($idConsommable !== null) {
    $stmt = $pdo->prepare("
        SELECT
            id_consommable,
            nom_consommable,
            type_consommable,
            stock_actuel,
            stock_minimum
        FROM consommable
        WHERE id_consommable = :id
    ");

    $stmt->execute([':id' => $idConsommable]);

    $consommableSelectionne = $stmt->fetch();

    if (!$consommableSelectionne) {
        header('Location: ../consommables/liste.php');
        exit;
    }
}

// --------------------------------------------------
// FILTRES
// --------------------------------------------------

$recherche = trim($_GET['q'] ?? '');
$recherche = mb_substr($recherche, 0, 100, 'UTF-8');

$type = $_GET['type'] ?? '';

if (!in_array($type, ['', 'Entree', 'Sortie'], true)) {
    $type = '';
}

$idFiltreConsommable = null;

if ($idConsommable === null && isset($_GET['consommable'])) {
    $idFiltreConsommable = filter_var(
        $_GET['consommable'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if (!$idFiltreConsommable) {
        $idFiltreConsommable = null;
    }
}

$dateDebut = $_GET['date_debut'] ?? '';
$dateFin = $_GET['date_fin'] ?? '';

if (!dateValide($dateDebut)) {
    $dateDebut = '';
}

if (!dateValide($dateFin)) {
    $dateFin = '';
}

if ($dateDebut !== '' && $dateFin !== '' && $dateDebut > $dateFin) {
    $dateFin = '';
}

// --------------------------------------------------
// LISTE DES CONSOMMABLES POUR LE FILTRE
// --------------------------------------------------

$stmtConsommables = $pdo->query("
    SELECT id_consommable, nom_consommable
    FROM consommable
    ORDER BY nom_consommable ASC
");

$listeConsommables = $stmtConsommables->fetchAll();

// --------------------------------------------------
// STATISTIQUES
// --------------------------------------------------

$sqlStats = "
    SELECT
        COUNT(*) AS total_mouvements,

        COALESCE(SUM(
            CASE WHEN type_mouvement = 'Entree'
            THEN quantite ELSE 0 END
        ), 0) AS total_entrees,

        COALESCE(SUM(
            CASE WHEN type_mouvement = 'Sortie'
            THEN quantite ELSE 0 END
        ), 0) AS total_sorties,

        SUM(type_mouvement = 'Entree') AS nombre_entrees,
        SUM(type_mouvement = 'Sortie') AS nombre_sorties

    FROM mouvement_consommable
";

$paramsStats = [];

if ($idConsommable !== null) {
    $sqlStats .= " WHERE id_consommable = :id";
    $paramsStats[':id'] = $idConsommable;
}

$stmtStats = $pdo->prepare($sqlStats);
$stmtStats->execute($paramsStats);
$stats = $stmtStats->fetch();

// --------------------------------------------------
// CONSTRUCTION DES CONDITIONS DE RECHERCHE
// --------------------------------------------------

$conditions = [];
$params = [];

if ($idConsommable !== null) {
    $conditions[] = "mc.id_consommable = :id_cons";
    $params[':id_cons'] = $idConsommable;
} elseif ($idFiltreConsommable !== null) {
    $conditions[] = "mc.id_consommable = :filtre_cons";
    $params[':filtre_cons'] = $idFiltreConsommable;
}

if ($type !== '') {
    $conditions[] = "mc.type_mouvement = :type";
    $params[':type'] = $type;
}

if ($dateDebut !== '') {
    $conditions[] = "mc.date_mouvement >= :date_debut";
    $params[':date_debut'] = $dateDebut . ' 00:00:00';
}

if ($dateFin !== '') {
    $conditions[] = "mc.date_mouvement <= :date_fin";
    $params[':date_fin'] = $dateFin . ' 23:59:59';
}

if ($recherche !== '') {
    $conditions[] = "(
        c.nom_consommable LIKE :rech_nom
        OR mc.motif LIKE :rech_motif
        OR u.nom_utilisateur LIKE :rech_nom_user
        OR u.prenom_utilisateur LIKE :rech_prenom_user
    )";

    $mot = '%' . $recherche . '%';

    $params[':rech_nom'] = $mot;
    $params[':rech_motif'] = $mot;
    $params[':rech_nom_user'] = $mot;
    $params[':rech_prenom_user'] = $mot;
}

$where = '';

if (!empty($conditions)) {
    $where = ' WHERE ' . implode(' AND ', $conditions);
}

// --------------------------------------------------
// PAGINATION
// --------------------------------------------------

$parPage = 15;

$page = filter_var(
    $_GET['page'] ?? 1,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

$page = $page ?: 1;

// Nombre total de résultats
$sqlCount = "
    SELECT COUNT(*)
    FROM mouvement_consommable mc
    INNER JOIN consommable c
        ON c.id_consommable = mc.id_consommable
    LEFT JOIN utilisateur u
        ON u.id_utilisateur = mc.id_utilisateur
    $where
";

$stmtCount = $pdo->prepare($sqlCount);
$stmtCount->execute($params);

$totalResultats = (int) $stmtCount->fetchColumn();

$totalPages = max(1, (int) ceil($totalResultats / $parPage));

$page = min($page, $totalPages);

$offset = ($page - 1) * $parPage;

// --------------------------------------------------
// RÉCUPÉRATION DES MOUVEMENTS
// --------------------------------------------------

$sql = "
    SELECT
        mc.id_mouvement,
        mc.id_consommable,
        mc.id_utilisateur,
        mc.id_intervention,
        mc.type_mouvement,
        mc.quantite,
        mc.date_mouvement,
        mc.motif,

        c.nom_consommable,
        c.type_consommable,

        u.nom_utilisateur,
        u.prenom_utilisateur,

        i.description AS description_intervention

    FROM mouvement_consommable mc

    INNER JOIN consommable c
        ON c.id_consommable = mc.id_consommable

    LEFT JOIN utilisateur u
        ON u.id_utilisateur = mc.id_utilisateur

    LEFT JOIN intervention i
        ON i.id_intervention = mc.id_intervention

    $where

    ORDER BY mc.date_mouvement DESC, mc.id_mouvement DESC

    LIMIT :limite OFFSET :decalage
";

$stmt = $pdo->prepare($sql);

foreach ($params as $cle => $valeur) {
    $stmt->bindValue($cle, $valeur);
}

$stmt->bindValue(':limite', $parPage, PDO::PARAM_INT);
$stmt->bindValue(':decalage', $offset, PDO::PARAM_INT);

$stmt->execute();

$mouvements = $stmt->fetchAll();

// --------------------------------------------------
// LIENS DE PAGINATION
// --------------------------------------------------

$parametresURL = $_GET;
unset($parametresURL['page']);

function lienPage($page, $parametres) {
    $parametres['page'] = $page;

    return 'liste.php?' . http_build_query($parametres);
}

$peutGerer = in_array(
    $_SESSION['user_role'] ?? '',
    ['Admin', 'Technicien'],
    true
);

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Historique des mouvements</title>

    <link rel="stylesheet"
          href="../../assets/bootstrap/css/bootstrap.min.css">
</head>

<body>

<div class="container-fluid py-4">

    <!-- EN-TÊTE -->

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">

        <div>
            <h2 class="fw-bold mb-1">
                Historique des mouvements
            </h2>

            <p class="text-muted mb-0">
                Suivi des entrées et sorties des consommables.
            </p>
        </div>

        <div class="d-flex gap-2 mt-3 mt-md-0">

            <?php if ($peutGerer): ?>

                <a href="entre.php<?= $idConsommable !== null ? '?id=' . (int)$idConsommable : '' ?>"
                   class="btn btn-success">
                    + Entrée
                </a>

                <a href="sortie.php<?= $idConsommable !== null ? '?id=' . (int)$idConsommable : '' ?>"
                   class="btn btn-danger">
                    - Sortie
                </a>

            <?php endif; ?>

            <a href="../consommables/liste.php"
               class="btn btn-outline-secondary">
                Consommables
            </a>

        </div>
    </div>

    <!-- MODE D'AFFICHAGE -->

    <?php if ($consommableSelectionne): ?>

        <div class="alert alert-info">

            <strong>Consommable :</strong>
            <?= e($consommableSelectionne['nom_consommable']) ?>

            <br>

            <strong>Stock actuel :</strong>
            <?= (int)$consommableSelectionne['stock_actuel'] ?>

            <br>

            <strong>Stock minimum :</strong>
            <?= (int)$consommableSelectionne['stock_minimum'] ?>

            <div class="mt-2">
                <a href="liste.php" class="alert-link">
                    Voir l'historique général
                </a>
            </div>

        </div>

    <?php else: ?>

        <div class="alert alert-light border">
            <strong>Vue générale :</strong>
            Tous les mouvements de consommables sont affichés.
        </div>

    <?php endif; ?>

    <!-- STATISTIQUES -->

    <div class="row g-3 mb-4">

        <div class="col-12 col-md-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-muted">Nombre de mouvements</div>
                    <h3 class="fw-bold mb-0">
                        <?= (int)$stats['total_mouvements'] ?>
                    </h3>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-success">Quantités entrées</div>
                    <h3 class="fw-bold text-success mb-0">
                        +<?= (int)$stats['total_entrees'] ?>
                    </h3>
                    <small class="text-muted">
                        <?= (int)$stats['nombre_entrees'] ?> opération(s)
                    </small>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-danger">Quantités sorties</div>
                    <h3 class="fw-bold text-danger mb-0">
                        -<?= (int)$stats['total_sorties'] ?>
                    </h3>
                    <small class="text-muted">
                        <?= (int)$stats['nombre_sorties'] ?> opération(s)
                    </small>
                </div>
            </div>
        </div>

    </div>

    <!-- FILTRES -->

    <div class="card shadow-sm border-0 mb-4">

        <div class="card-header bg-white fw-bold">
            Recherche et filtres
        </div>

        <div class="card-body">

            <form method="GET" action="liste.php">

                <?php if ($idConsommable !== null): ?>
                    <input type="hidden"
                           name="id"
                           value="<?= (int)$idConsommable ?>">
                <?php endif; ?>

                <div class="row g-3">

                    <div class="col-12 col-md-4">

                        <label class="form-label">
                            Recherche
                        </label>

                        <input type="text"
                               name="q"
                               class="form-control"
                               placeholder="Consommable, motif, utilisateur..."
                               value="<?= e($recherche) ?>">

                    </div>

                    <?php if ($idConsommable === null): ?>

                        <div class="col-12 col-md-2">

                            <label class="form-label">
                                Consommable
                            </label>

                            <select name="consommable"
                                    class="form-select">

                                <option value="">
                                    Tous
                                </option>

                                <?php foreach ($listeConsommables as $c): ?>

                                    <option value="<?= (int)$c['id_consommable'] ?>"
                                        <?= $idFiltreConsommable == $c['id_consommable'] ? 'selected' : '' ?>>

                                        <?= e($c['nom_consommable']) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                    <?php endif; ?>

                    <div class="col-12 col-md-2">

                        <label class="form-label">
                            Type
                        </label>

                        <select name="type" class="form-select">

                            <option value="">Tous</option>

                            <option value="Entree"
                                <?= $type === 'Entree' ? 'selected' : '' ?>>
                                Entrée
                            </option>

                            <option value="Sortie"
                                <?= $type === 'Sortie' ? 'selected' : '' ?>>
                                Sortie
                            </option>

                        </select>

                    </div>

                    <div class="col-12 col-md-2">

                        <label class="form-label">
                            Date début
                        </label>

                        <input type="date"
                               name="date_debut"
                               class="form-control"
                               value="<?= e($dateDebut) ?>">

                    </div>

                    <div class="col-12 col-md-2">

                        <label class="form-label">
                            Date fin
                        </label>

                        <input type="date"
                               name="date_fin"
                               class="form-control"
                               value="<?= e($dateFin) ?>">

                    </div>

                    <div class="col-12 d-flex gap-2">

                        <button type="submit"
                                class="btn btn-primary">
                            Filtrer
                        </button>

                        <a href="liste.php<?= $idConsommable !== null ? '?id=' . (int)$idConsommable : '' ?>"
                           class="btn btn-outline-secondary">
                            Réinitialiser
                        </a>

                    </div>

                </div>

            </form>

        </div>

    </div>

    <!-- TABLEAU DES MOUVEMENTS -->

    <div class="card shadow-sm border-0">

        <div class="card-header bg-white d-flex justify-content-between align-items-center">

            <strong>Liste des mouvements</strong>

            <span class="badge bg-secondary">
                <?= $totalResultats ?> résultat(s)
            </span>

        </div>

        <div class="card-body p-0">

            <div class="table-responsive">

                <table class="table table-hover table-striped align-middle mb-0">

                    <thead class="table-light">

                        <tr>
                            <th>N°</th>
                            <th>Date</th>
                            <th>Consommable</th>
                            <th>Type</th>
                            <th>Quantité</th>
                            <th>Utilisateur</th>
                            <th>Motif</th>
                            <th>Intervention</th>
                            <th>Action</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if (empty($mouvements)): ?>

                        <tr>
                            <td colspan="9" class="text-center py-5 text-muted">
                                Aucun mouvement trouvé.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($mouvements as $m): ?>

                            <tr>

                                <td>
                                    #<?= (int)$m['id_mouvement'] ?>
                                </td>

                                <td>
                                    <?= $m['date_mouvement']
                                        ? date('d/m/Y H:i', strtotime($m['date_mouvement']))
                                        : '-' ?>
                                </td>

                                <td>
                                    <a href="../consommables/details.php?id=<?= (int)$m['id_consommable'] ?>"
                                       class="fw-semibold text-decoration-none">

                                        <?= e($m['nom_consommable']) ?>

                                    </a>

                                    <?php if (!empty($m['type_consommable'])): ?>
                                        <br>
                                        <small class="text-muted">
                                            <?= e($m['type_consommable']) ?>
                                        </small>
                                    <?php endif; ?>

                                </td>

                                <td>

                                    <?php if ($m['type_mouvement'] === 'Entree'): ?>

                                        <span class="badge bg-success">
                                            Entrée
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-danger">
                                            Sortie
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td class="fw-bold">

                                    <?php if ($m['type_mouvement'] === 'Entree'): ?>

                                        <span class="text-success">
                                            <?= (int)$m['quantite'] ?>
                                        </span>

                                    <?php else: ?>

                                        <span class="text-danger">
                                            <?= (int)$m['quantite'] ?>
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <?php if ($m['nom_utilisateur'] !== null): ?>

                                        <?= e($m['prenom_utilisateur'] . ' ' . $m['nom_utilisateur']) ?>

                                    <?php else: ?>

                                        <span class="text-muted">
                                            Non renseigné
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>
                                    <?= !empty($m['motif'])
                                        ? e($m['motif'])
                                        : '<span class="text-muted">-</span>' ?>
                                </td>

                                <td>

                                    <?php if (!empty($m['id_intervention'])): ?>

                                        <a href="../interventions/details.php?id=<?= (int)$m['id_intervention'] ?>"
                                           class="text-decoration-none">

                                            Intervention #<?= (int)$m['id_intervention'] ?>

                                        </a>

                                    <?php else: ?>

                                        <span class="text-muted">-</span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <a href="../consommables/details.php?id=<?= (int)$m['id_consommable'] ?>"
                                       class="btn btn-sm btn-outline-primary">

                                        Détails

                                    </a>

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

                    <ul class="pagination justify-content-center mb-0">

                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                            <a class="page-link"
                               href="<?= e(lienPage($page - 1, $parametresURL)) ?>">

                                Précédent

                            </a>

                        </li>

                        <?php
                        $debut = max(1, $page - 2);
                        $fin = min($totalPages, $page + 2);
                        ?>

                        <?php for ($p = $debut; $p <= $fin; $p++): ?>

                            <li class="page-item <?= $p === $page ? 'active' : '' ?>">

                                <a class="page-link"
                                   href="<?= e(lienPage($p, $parametresURL)) ?>">

                                    <?= $p ?>

                                </a>

                            </li>

                        <?php endfor; ?>

                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                            <a class="page-link"
                               href="<?= e(lienPage($page + 1, $parametresURL)) ?>">

                                Suivant

                            </a>

                        </li>

                    </ul>

                </nav>

                <div class="text-center text-muted small mt-2">

                    Page <?= $page ?> sur <?= $totalPages ?>

                </div>

            </div>

        <?php endif; ?>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>