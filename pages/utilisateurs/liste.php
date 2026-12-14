
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

// Seuls les Admins peuvent gérer les utilisateurs
verifierRole(['Admin']);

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

function lienPage($num, $params) {
    $params['page'] = $num;
    return '?' . http_build_query($params);
}

// --------------------------------------------------
// FILTRES
// --------------------------------------------------

$recherche = trim($_GET['q'] ?? '');
$recherche = mb_substr($recherche, 0, 100, 'UTF-8');

$filtreRole = $_GET['role'] ?? '';

$rolesAutorises = ['Admin', 'Technicien', 'Agent'];

if (!in_array($filtreRole, $rolesAutorises, true)) {
    $filtreRole = '';
}

$filtreService = filter_input(
    INPUT_GET,
    'service',
    FILTER_VALIDATE_INT
);

if (!$filtreService || $filtreService < 1) {
    $filtreService = null;
}

// --------------------------------------------------
// PAGINATION
// --------------------------------------------------

$parPage = 15;

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);

if (!$page || $page < 1) {
    $page = 1;
}

// --------------------------------------------------
// VARIABLES
// --------------------------------------------------

$services = [];
$utilisateurs = [];

$total = 0;
$totalPages = 1;

$erreurServices = false;
$erreurStats = false;
$erreurChargement = false;

// --------------------------------------------------
// CHARGEMENT DES SERVICES
// --------------------------------------------------

try {

    $stmtServices = $pdo->query("
        SELECT id_service, nom_service
        FROM service
        ORDER BY nom_service ASC
    ");

    $services = $stmtServices->fetchAll();

} catch (PDOException $ex) {

    error_log(
        'Erreur chargement services utilisateurs : ' .
        $ex->getMessage()
    );

    $erreurServices = true;
}

// --------------------------------------------------
// STATISTIQUES
// --------------------------------------------------

$stats = [
    'total' => 0,
    'admin' => 0,
    'technicien' => 0,
    'agent' => 0
];

try {

    $stmtStats = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN role = 'Admin' THEN 1 ELSE 0 END) AS admin,
            SUM(CASE WHEN role = 'Technicien' THEN 1 ELSE 0 END) AS technicien,
            SUM(CASE WHEN role = 'Agent' THEN 1 ELSE 0 END) AS agent
        FROM utilisateur
    ");

    $res = $stmtStats->fetch();

    if ($res) {

        foreach ($stats as $k => $v) {
            $stats[$k] = (int)($res[$k] ?? 0);
        }
    }

} catch (PDOException $ex) {

    error_log(
        'Erreur statistiques utilisateurs : ' .
        $ex->getMessage()
    );

    $erreurStats = true;
}

// --------------------------------------------------
// CONSTRUCTION DES CONDITIONS
// --------------------------------------------------

$conditions = [];
$params = [];

if ($recherche !== '') {

    $conditions[] = "(
        u.nom_utilisateur LIKE :rech1
        OR u.prenom_utilisateur LIKE :rech2
        OR u.email_utilisateur LIKE :rech3
        OR s.nom_service LIKE :rech4
    )";

    $mot = '%' . $recherche . '%';

    $params[':rech1'] = $mot;
    $params[':rech2'] = $mot;
    $params[':rech3'] = $mot;
    $params[':rech4'] = $mot;
}

if ($filtreRole !== '') {

    $conditions[] = "u.role = :role";

    $params[':role'] = $filtreRole;
}

if ($filtreService !== null) {

    $conditions[] = "u.id_service = :service";

    $params[':service'] = $filtreService;
}

$sqlWhere = $conditions
    ? 'WHERE ' . implode(' AND ', $conditions)
    : '';

// --------------------------------------------------
// REQUÊTES PRINCIPALES
// --------------------------------------------------

try {

    // Nombre total de résultats

    $stmtCount = $pdo->prepare("
        SELECT COUNT(*)
        FROM utilisateur u
        INNER JOIN service s
            ON u.id_service = s.id_service
        $sqlWhere
    ");

    foreach ($params as $k => $v) {
        $stmtCount->bindValue($k, $v);
    }

    $stmtCount->execute();

    $total = (int)$stmtCount->fetchColumn();

    // Calcul pagination

    $totalPages = max(
        1,
        (int)ceil($total / $parPage)
    );

    if ($page > $totalPages) {
        $page = $totalPages;
    }

    $offset = ($page - 1) * $parPage;

    // Liste des utilisateurs

    $stmt = $pdo->prepare("
        SELECT
            u.id_utilisateur,
            u.nom_utilisateur,
            u.prenom_utilisateur,
            u.role,
            u.email_utilisateur,
            u.date_creation,
            s.nom_service

        FROM utilisateur u

        INNER JOIN service s
            ON u.id_service = s.id_service

        $sqlWhere

        ORDER BY
            u.nom_utilisateur ASC,
            u.prenom_utilisateur ASC

        LIMIT :limite OFFSET :debut
    ");

    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }

    $stmt->bindValue(':limite', $parPage, PDO::PARAM_INT);
    $stmt->bindValue(':debut', $offset, PDO::PARAM_INT);

    $stmt->execute();

    $utilisateurs = $stmt->fetchAll();

} catch (PDOException $ex) {

    error_log(
        'Erreur liste utilisateurs : ' .
        $ex->getMessage()
    );

    $erreurChargement = true;
}

// --------------------------------------------------
// PARAMÈTRES DE PAGINATION
// --------------------------------------------------

$paramUrl = [];

if ($recherche !== '') {
    $paramUrl['q'] = $recherche;
}

if ($filtreRole !== '') {
    $paramUrl['role'] = $filtreRole;
}

if ($filtreService !== null) {
    $paramUrl['service'] = $filtreService;
}

// --------------------------------------------------
// MESSAGES
// --------------------------------------------------

$success = '';

if (isset($_GET['success']) && is_string($_GET['success'])) {

    $success = match ($_GET['success']) {

        'ajoute' => 'L’utilisateur a été créé avec succès.',

        'modifie' => 'L’utilisateur a été modifié avec succès.',

        'supprime' => 'L’utilisateur a été supprimé avec succès.',

        default => ''
    };
}

// --------------------------------------------------
// COULEURS ET LIBELLÉS
// --------------------------------------------------

$couleursRole = [
    'Admin' => 'danger',
    'Technicien' => 'primary',
    'Agent' => 'success'
];

$libellesRole = [
    'Admin' => 'Administrateur',
    'Technicien' => 'Technicien',
    'Agent' => 'Agent'
];

?>
<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Gestion des utilisateurs - DSIC</title>

    <link rel="stylesheet"
          href="../../assets/bootstrap/css/bootstrap.min.css">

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

        .table th {
            font-size: 13px;
            white-space: nowrap;
        }

        .table td {
            vertical-align: middle;
        }

        .badge {
            padding: 6px 10px;
        }

        .avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: #e9ecef;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            color: #495057;
            margin-right: 10px;
            flex-shrink: 0;
        }

    </style>

</head>

<body>

<div class="container-fluid py-4 px-3 px-md-4">

    <!-- EN-TÊTE -->

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>

            <h3 class="fw-bold mb-1">
                Gestion des utilisateurs
            </h3>

            <p class="text-muted mb-0">
                Administrer les comptes et les rôles d'accès.
            </p>

        </div>

        <div class="d-flex gap-2">

            <a href="../dashboard.php"
               class="btn btn-outline-secondary btn-sm">

                ← Tableau de bord

            </a>

            <a href="ajouter.php"
               class="btn btn-primary btn-sm">

                + Nouvel utilisateur

            </a>

        </div>

    </div>

    <!-- MESSAGES -->

    <?php if ($success !== ''): ?>

        <div class="alert alert-success alert-dismissible fade show">

            <?= e($success) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <?php if ($erreurServices): ?>

        <div class="alert alert-warning">
            Impossible de charger la liste des services pour le filtre.
        </div>

    <?php endif; ?>

    <?php if ($erreurStats): ?>

        <div class="alert alert-warning">
            Les statistiques des utilisateurs n'ont pas pu être chargées.
        </div>

    <?php endif; ?>

    <?php if ($erreurChargement): ?>

        <div class="alert alert-danger">
            Une erreur est survenue lors du chargement des utilisateurs.
        </div>

    <?php else: ?>

    <!-- STATISTIQUES -->

    <div class="row g-3 mb-4">

        <div class="col-6 col-md-3">

            <div class="card stat-card p-3 h-100">

                <div class="text-muted small">
                    Total utilisateurs
                </div>

                <div class="stat-number text-dark">
                    <?= $stats['total'] ?>
                </div>

            </div>

        </div>

        <div class="col-6 col-md-3">

            <div class="card stat-card p-3 h-100">

                <div class="text-muted small">
                    Administrateurs
                </div>

                <div class="stat-number text-danger">
                    <?= $stats['admin'] ?>
                </div>

            </div>

        </div>

        <div class="col-6 col-md-3">

            <div class="card stat-card p-3 h-100">

                <div class="text-muted small">
                    Techniciens
                </div>

                <div class="stat-number text-primary">
                    <?= $stats['technicien'] ?>
                </div>

            </div>

        </div>

        <div class="col-6 col-md-3">

            <div class="card stat-card p-3 h-100">

                <div class="text-muted small">
                    Agents
                </div>

                <div class="stat-number text-success">
                    <?= $stats['agent'] ?>
                </div>

            </div>

        </div>

    </div>

    <!-- FILTRES -->

    <div class="card shadow-sm mb-4">

        <div class="card-body">

            <form method="GET" action="liste.php">

                <div class="row g-3 align-items-end">

                    <div class="col-md-4">

                        <label class="form-label">
                            Recherche
                        </label>

                        <input type="text"
                               name="q"
                               class="form-control"
                               placeholder="Nom, prénom, email ou service..."
                               value="<?= e($recherche) ?>"
                               maxlength="100">

                    </div>

                    <div class="col-md-3">

                        <label class="form-label">
                            Rôle
                        </label>

                        <select name="role" class="form-select">

                            <option value="">
                                Tous les rôles
                            </option>

                            <?php foreach ($rolesAutorises as $r): ?>

                                <option value="<?= e($r) ?>"
                                    <?= $filtreRole === $r ? 'selected' : '' ?>>

                                    <?= e($libellesRole[$r]) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-3">

                        <label class="form-label">
                            Service
                        </label>

                        <select name="service" class="form-select">

                            <option value="">
                                Tous les services
                            </option>

                            <?php foreach ($services as $s): ?>

                                <option value="<?= (int)$s['id_service'] ?>"
                                    <?= $filtreService === (int)$s['id_service'] ? 'selected' : '' ?>>

                                    <?= e($s['nom_service']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-2 d-flex gap-2">

                        <button type="submit"
                                class="btn btn-primary flex-fill">

                            Filtrer

                        </button>

                        <a href="liste.php"
                           class="btn btn-outline-secondary">

                            ✕

                        </a>

                    </div>

                </div>

            </form>

        </div>

    </div>

    <!-- TABLEAU -->

    <div class="card shadow-sm">

        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">

            <strong>
                Liste des utilisateurs
            </strong>

            <span class="badge bg-secondary">
                <?= $total ?> utilisateur(s)
            </span>

        </div>

        <div class="card-body p-0">

            <?php if (empty($utilisateurs)): ?>

                <div class="text-center text-muted py-5">
                    Aucun utilisateur trouvé.
                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover align-middle mb-0">

                        <thead class="table-light">

                            <tr>

                                <th class="ps-3">Utilisateur</th>

                                <th>Email</th>

                                <th>Service</th>

                                <th>Rôle</th>

                                <th>Date de création</th>

                                <th class="text-end pe-4">Actions</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($utilisateurs as $u): ?>

                                <?php

                                $prenom = $u['prenom_utilisateur'] ?? '';
                                $nom = $u['nom_utilisateur'] ?? '';

                                $initiales =
                                    mb_strtoupper(
                                        mb_substr($prenom, 0, 1, 'UTF-8'),
                                        'UTF-8'
                                    )
                                    .
                                    mb_strtoupper(
                                        mb_substr($nom, 0, 1, 'UTF-8'),
                                        'UTF-8'
                                    );

                                $couleurRole =
                                    $couleursRole[$u['role']] ?? 'secondary';

                                $estMoi = (
                                    (int)$u['id_utilisateur'] ===
                                    (int)($_SESSION['user_id'] ?? 0)
                                );

                                ?>

                                <tr>

                                    <td class="ps-3">

                                        <div class="d-flex align-items-center">

                                            <div class="avatar">
                                                <?= e($initiales) ?>
                                            </div>

                                            <div>

                                                <div class="fw-bold">

                                                    <?= e($prenom) ?>
                                                    <?= e($nom) ?>

                                                </div>

                                                <?php if ($estMoi): ?>

                                                    <small class="text-primary">
                                                        (vous)
                                                    </small>

                                                <?php endif; ?>

                                            </div>

                                        </div>

                                    </td>

                                    <td>

                                        <a href="mailto:<?= e($u['email_utilisateur']) ?>"
                                           class="text-decoration-none">

                                            <?= e($u['email_utilisateur']) ?>

                                        </a>

                                    </td>

                                    <td>
                                        <?= e($u['nom_service']) ?>
                                    </td>

                                    <td>

                                        <span class="badge bg-<?= e($couleurRole) ?>">

                                            <?= e(
                                                $libellesRole[$u['role']]
                                                ?? $u['role']
                                            ) ?>

                                        </span>

                                    </td>

                                    <td class="text-muted small">

                                        <?= e(dateFr($u['date_creation'])) ?>

                                    </td>

                                    <td class="text-end pe-4">

                                        <div class="d-flex justify-content-end gap-1">

                                            <a href="details.php?id=<?= (int)$u['id_utilisateur'] ?>"
                                               class="btn btn-sm btn-outline-info">

                                                Voir

                                            </a>

                                            <a href="modifier.php?id=<?= (int)$u['id_utilisateur'] ?>"
                                               class="btn btn-sm btn-outline-primary">

                                                Modifier

                                            </a>

                                            <?php if (!$estMoi): ?>

                                                <a href="supprimer.php?id=<?= (int)$u['id_utilisateur'] ?>"
                                                   class="btn btn-sm btn-outline-danger">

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

                <nav>

                    <ul class="pagination justify-content-center mb-0">

                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                            <a class="page-link"
                               href="<?= e(lienPage(max(1, $page - 1), $paramUrl)) ?>">

                                Précédent

                            </a>

                        </li>

                        <?php
                        $debutPage = max(1, $page - 2);
                        $finPage = min($totalPages, $page + 2);
                        ?>

                        <?php for ($i = $debutPage; $i <= $finPage; $i++): ?>

                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">

                                <a class="page-link"
                                   href="<?= e(lienPage($i, $paramUrl)) ?>">

                                    <?= $i ?>

                                </a>

                            </li>

                        <?php endfor; ?>

                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                            <a class="page-link"
                               href="<?= e(lienPage(min($totalPages, $page + 1), $paramUrl)) ?>">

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