
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien', 'Agent']);

date_default_timezone_set('Indian/Antananarivo');

// --------------------------------------------------
// FONCTIONS
// --------------------------------------------------

function e($v)
{
    return htmlspecialchars(
        (string)($v ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function dateFr($date)
{
    if (empty($date)) {
        return '—';
    }

    $ts = strtotime($date);

    return $ts !== false ? date('d/m/Y', $ts) : '—';
}

function dateValide($date)
{
    if ($date === '') {
        return false;
    }

    $objet = DateTime::createFromFormat('!Y-m-d', $date);

    return $objet && $objet->format('Y-m-d') === $date;
}

function lienPage($num, $params)
{
    $params['page'] = $num;

    return '?' . http_build_query($params);
}

// --------------------------------------------------
// DROITS
// --------------------------------------------------

$role = $_SESSION['user_role'] ?? '';
$peutGerer = in_array($role, ['Admin', 'Technicien'], true);

// --------------------------------------------------
// FILTRES
// --------------------------------------------------

$recherche = trim($_GET['q'] ?? '');
$recherche = mb_substr($recherche, 0, 100, 'UTF-8');

$filtreStatut = $_GET['statut'] ?? '';

$statutsAutorises = [
    'Planifie',
    'En_cours',
    'Termine',
    'Suspendu'
];

if (!in_array($filtreStatut, $statutsAutorises, true)) {
    $filtreStatut = '';
}

$filtreFrequence = $_GET['frequence'] ?? '';

$frequencesAutorisees = [
    'Mensuelle',
    'Trimestrielle',
    'Annuelle'
];

if (!in_array($filtreFrequence, $frequencesAutorisees, true)) {
    $filtreFrequence = '';
}

$filtreService = filter_input(INPUT_GET, 'service', FILTER_VALIDATE_INT);

if ($filtreService === false || $filtreService < 1) {
    $filtreService = null;
}

$dateDebut = $_GET['date_debut'] ?? '';
$dateFin = $_GET['date_fin'] ?? '';

if (!is_string($dateDebut) || !dateValide($dateDebut)) {
    $dateDebut = '';
}

if (!is_string($dateFin) || !dateValide($dateFin)) {
    $dateFin = '';
}

if ($dateDebut !== '' && $dateFin !== '' && $dateDebut > $dateFin) {
    $dateDebut = '';
    $dateFin = '';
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

$plannings = [];
$services = [];

$stats = [
    'total' => 0,
    'planifie' => 0,
    'en_cours' => 0,
    'termine' => 0,
    'suspendu' => 0,
    'retard' => 0
];

$total = 0;
$totalPages = 1;

$erreurChargement = false;

// --------------------------------------------------
// REQUETES SQL
// --------------------------------------------------

try {

    // SERVICES POUR LE FILTRE

    $stmtServices = $pdo->query("
        SELECT id_service, nom_service
        FROM service
        ORDER BY nom_service ASC
    ");

    $services = $stmtServices->fetchAll();

    // STATISTIQUES GENERALES

    $stmtStats = $pdo->query("
        SELECT
            COUNT(*) AS total,

            SUM(CASE
                WHEN statut = 'Planifie'
                THEN 1 ELSE 0
            END) AS planifie,

            SUM(CASE
                WHEN statut = 'En_cours'
                THEN 1 ELSE 0
            END) AS en_cours,

            SUM(CASE
                WHEN statut = 'Termine'
                THEN 1 ELSE 0
            END) AS termine,

            SUM(CASE
                WHEN statut = 'Suspendu'
                THEN 1 ELSE 0
            END) AS suspendu,

            SUM(CASE
                WHEN prochaine_date < CURDATE()
                AND statut IN ('Planifie', 'En_cours')
                THEN 1 ELSE 0
            END) AS retard

        FROM planning_maintenance
    ");

    $resultatStats = $stmtStats->fetch();

    if ($resultatStats) {
        foreach ($stats as $cle => $valeur) {
            $stats[$cle] = (int)($resultatStats[$cle] ?? 0);
        }
    }

    // CONDITIONS DES FILTRES

    $conditions = [];
    $params = [];

    if ($recherche !== '') {

        $conditions[] = "(
            p.type_tache LIKE :rech1
            OR s.nom_service LIKE :rech2
            OR m.numero_inventaire LIKE :rech3
            OR m.type_materiel LIKE :rech4
            OR m.marque LIKE :rech5
            OR m.modele LIKE :rech6
            OR p.observations LIKE :rech7
            OR u.nom_utilisateur LIKE :rech8
            OR u.prenom_utilisateur LIKE :rech9
        )";

        $motif = '%' . $recherche . '%';

        for ($i = 1; $i <= 9; $i++) {
            $params[':rech' . $i] = $motif;
        }
    }

    if ($filtreStatut !== '') {
        $conditions[] = "p.statut = :statut";
        $params[':statut'] = $filtreStatut;
    }

    if ($filtreFrequence !== '') {
        $conditions[] = "p.frequence = :frequence";
        $params[':frequence'] = $filtreFrequence;
    }

    if ($filtreService !== null) {
        $conditions[] = "p.id_service = :service";
        $params[':service'] = $filtreService;
    }

    if ($dateDebut !== '') {
        $conditions[] = "p.prochaine_date >= :date_debut";
        $params[':date_debut'] = $dateDebut;
    }

    if ($dateFin !== '') {
        $conditions[] = "p.prochaine_date <= :date_fin";
        $params[':date_fin'] = $dateFin;
    }

    $sqlWhere = '';

    if (!empty($conditions)) {
        $sqlWhere = 'WHERE ' . implode(' AND ', $conditions);
    }

    // NOMBRE DE RESULTATS

    $stmtCount = $pdo->prepare("
        SELECT COUNT(*)

        FROM planning_maintenance p

        INNER JOIN service s
            ON p.id_service = s.id_service

        LEFT JOIN materiel m
            ON p.id_materiel = m.id_materiel

        LEFT JOIN utilisateur u
            ON p.id_utilisateur = u.id_utilisateur

        $sqlWhere
    ");

    foreach ($params as $k => $v) {
        $stmtCount->bindValue($k, $v);
    }

    $stmtCount->execute();

    $total = (int)$stmtCount->fetchColumn();

    $totalPages = max(1, (int)ceil($total / $parPage));

    if ($page > $totalPages) {
        $page = $totalPages;
    }

    $offset = ($page - 1) * $parPage;

    // LISTE DES PLANNINGS

    $stmt = $pdo->prepare("
        SELECT
            p.id_planning,
            p.type_tache,
            p.frequence,
            p.prochaine_date,
            p.date_derniere,
            p.statut,
            p.observations,

            s.nom_service,

            m.id_materiel,
            m.numero_inventaire,
            m.type_materiel,
            m.marque,
            m.modele,

            u.id_utilisateur,
            u.prenom_utilisateur,
            u.nom_utilisateur

        FROM planning_maintenance p

        INNER JOIN service s
            ON p.id_service = s.id_service

        LEFT JOIN materiel m
            ON p.id_materiel = m.id_materiel

        LEFT JOIN utilisateur u
            ON p.id_utilisateur = u.id_utilisateur

        $sqlWhere

        ORDER BY
            CASE
                WHEN p.prochaine_date < CURDATE()
                AND p.statut IN ('Planifie', 'En_cours')
                THEN 0
                ELSE 1
            END ASC,

            p.prochaine_date ASC,
            p.id_planning DESC

        LIMIT :limite OFFSET :debut
    ");

    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }

    $stmt->bindValue(':limite', $parPage, PDO::PARAM_INT);
    $stmt->bindValue(':debut', $offset, PDO::PARAM_INT);

    $stmt->execute();

    $plannings = $stmt->fetchAll();

} catch (PDOException $ex) {

    error_log('Erreur liste planning : ' . $ex->getMessage());

    $erreurChargement = true;
}

// --------------------------------------------------
// PARAMETRES DE PAGINATION
// --------------------------------------------------

$paramUrl = [];

if ($recherche !== '') {
    $paramUrl['q'] = $recherche;
}

if ($filtreStatut !== '') {
    $paramUrl['statut'] = $filtreStatut;
}

if ($filtreFrequence !== '') {
    $paramUrl['frequence'] = $filtreFrequence;
}

if ($filtreService !== null) {
    $paramUrl['service'] = $filtreService;
}

if ($dateDebut !== '') {
    $paramUrl['date_debut'] = $dateDebut;
}

if ($dateFin !== '') {
    $paramUrl['date_fin'] = $dateFin;
}

// --------------------------------------------------
// MESSAGES
// --------------------------------------------------

$success = '';

if (isset($_GET['success']) && is_string($_GET['success'])) {

    $success = match ($_GET['success']) {
        'ajoute' => 'La tâche de maintenance a été ajoutée.',
        'modifie' => 'La tâche a été modifiée.',
        'supprime' => 'La tâche a été supprimée.',
        default => ''
    };
}

// --------------------------------------------------
// LIBELLES ET COULEURS
// --------------------------------------------------

$libellesStatut = [
    'Planifie' => 'Planifié',
    'En_cours' => 'En cours',
    'Termine' => 'Terminé',
    'Suspendu' => 'Suspendu'
];

$couleursStatut = [
    'Planifie' => 'primary',
    'En_cours' => 'warning',
    'Termine' => 'success',
    'Suspendu' => 'secondary'
];

$libellesFrequence = [
    'Mensuelle' => 'Mensuelle',
    'Trimestrielle' => 'Trimestrielle',
    'Annuelle' => 'Annuelle'
];

$aujourdhui = date('Y-m-d');

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Planning de maintenance - DSIC</title>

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

        .table th {
            font-size: 13px;
            white-space: nowrap;
        }

        .table td {
            vertical-align: middle;
            font-size: 14px;
        }

        .badge {
            padding: 6px 10px;
        }

        .ligne-retard {
            background-color: #fff0f0 !important;
        }

        .badge-frequence {
            background-color: #eee9ff;
            color: #5b3bb5;
            border: 1px solid #d8ccff;
        }

        .actions {
            white-space: nowrap;
        }
    </style>

</head>

<body>

<div class="container-fluid py-4 px-3 px-md-4">

    <!-- EN-TETE -->

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h3 class="mb-1">Planning de maintenance</h3>

            <p class="text-muted mb-0">
                Suivi des tâches préventives et correctives planifiées.
            </p>
        </div>

        <div class="d-flex gap-2">

            <a href="../dashboard.php" class="btn btn-outline-secondary btn-sm">
                ← Tableau de bord
            </a>

            <?php if ($peutGerer): ?>
                <a href="ajouter.php" class="btn btn-primary btn-sm">
                    + Nouvelle tâche
                </a>
            <?php endif; ?>

        </div>

    </div>

    <?php if ($success !== ''): ?>

        <div class="alert alert-success alert-dismissible fade show">

            <?= e($success) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Fermer">
            </button>

        </div>

    <?php endif; ?>

    <?php if ($erreurChargement): ?>

        <div class="alert alert-danger">
            Une erreur est survenue lors du chargement du planning.
        </div>

    <?php else: ?>

    <!-- STATISTIQUES -->

    <div class="row g-3 mb-4">

        <div class="col-6 col-md-4 col-xl-2">
            <div class="card stat-card p-3 h-100">
                <div class="text-muted small">Total tâches</div>
                <div class="stat-number text-primary">
                    <?= $stats['total'] ?>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <div class="card stat-card p-3 h-100">
                <div class="text-muted small">Planifiées</div>
                <div class="stat-number text-primary">
                    <?= $stats['planifie'] ?>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <div class="card stat-card p-3 h-100">
                <div class="text-muted small">En cours</div>
                <div class="stat-number text-warning">
                    <?= $stats['en_cours'] ?>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <div class="card stat-card p-3 h-100">
                <div class="text-muted small">Terminées</div>
                <div class="stat-number text-success">
                    <?= $stats['termine'] ?>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <div class="card stat-card p-3 h-100">
                <div class="text-muted small">Suspendues</div>
                <div class="stat-number text-secondary">
                    <?= $stats['suspendu'] ?>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <div class="card stat-card p-3 h-100">
                <div class="text-muted small">En retard</div>
                <div class="stat-number text-danger">
                    <?= $stats['retard'] ?>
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

                        <input
                            type="text"
                            name="q"
                            class="form-control"
                            placeholder="Tâche, service, matériel..."
                            value="<?= e($recherche) ?>"
                            maxlength="100"
                        >

                    </div>

                    <div class="col-md-2">

                        <label class="form-label">
                            Statut
                        </label>

                        <select name="statut" class="form-select">

                            <option value="">
                                Tous les statuts
                            </option>

                            <?php foreach ($statutsAutorises as $s): ?>

                                <option
                                    value="<?= e($s) ?>"
                                    <?= $filtreStatut === $s ? 'selected' : '' ?>
                                >
                                    <?= e($libellesStatut[$s]) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-2">

                        <label class="form-label">
                            Fréquence
                        </label>

                        <select name="frequence" class="form-select">

                            <option value="">
                                Toutes
                            </option>

                            <?php foreach ($frequencesAutorisees as $f): ?>

                                <option
                                    value="<?= e($f) ?>"
                                    <?= $filtreFrequence === $f ? 'selected' : '' ?>
                                >
                                    <?= e($libellesFrequence[$f]) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-4">

                        <label class="form-label">
                            Service
                        </label>

                        <select name="service" class="form-select">

                            <option value="">
                                Tous les services
                            </option>

                            <?php foreach ($services as $service): ?>

                                <option
                                    value="<?= (int)$service['id_service'] ?>"
                                    <?= $filtreService === (int)$service['id_service'] ? 'selected' : '' ?>
                                >
                                    <?= e($service['nom_service']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-3">

                        <label class="form-label">
                            Prochaine date : du
                        </label>

                        <input
                            type="date"
                            name="date_debut"
                            class="form-control"
                            value="<?= e($dateDebut) ?>"
                        >

                    </div>

                    <div class="col-md-3">

                        <label class="form-label">
                            Prochaine date : au
                        </label>

                        <input
                            type="date"
                            name="date_fin"
                            class="form-control"
                            value="<?= e($dateFin) ?>"
                        >

                    </div>

                    <div class="col-md-6 d-flex gap-2">

                        <button type="submit" class="btn btn-primary">
                            Filtrer
                        </button>

                        <a href="liste.php" class="btn btn-outline-secondary">
                            Réinitialiser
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
                Liste des tâches de maintenance
            </strong>

            <span class="badge bg-secondary">
                <?= $total ?> élément(s)
            </span>

        </div>

        <div class="card-body p-0">

            <?php if (empty($plannings)): ?>

                <div class="text-center text-muted py-5">
                    Aucune tâche trouvée.
                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover align-middle mb-0">

                        <thead class="table-light">

                            <tr>
                                <th class="ps-3">Tâche</th>
                                <th>Service</th>
                                <th>Matériel</th>
                                <th>Fréquence</th>
                                <th>Prochaine date</th>
                                <th>Dernière date</th>
                                <th>Responsable</th>
                                <th>Statut</th>
                                <th class="text-end pe-4">Actions</th>
                            </tr>

                        </thead>

                        <tbody>

                        <?php foreach ($plannings as $p): ?>

                            <?php
                            $enRetard =
                                $p['prochaine_date'] < $aujourdhui
                                && in_array(
                                    $p['statut'],
                                    ['Planifie', 'En_cours'],
                                    true
                                );

                            $couleurStatut =
                                $couleursStatut[$p['statut']] ?? 'secondary';

                            ?>

                            <tr class="<?= $enRetard ? 'ligne-retard' : '' ?>">

                                <td class="ps-3 fw-bold">

                                    <?= e($p['type_tache']) ?>

                                    <?php if ($enRetard): ?>
                                        <br>
                                        <small class="text-danger fw-bold">
                                            ⚠ En retard
                                        </small>
                                    <?php endif; ?>

                                    <?php if (!empty($p['observations'])): ?>
                                        <br>
                                        <small class="text-muted fw-normal">
                                            <?= e(mb_substr($p['observations'], 0, 65, 'UTF-8')) ?>
                                            <?= mb_strlen($p['observations'], 'UTF-8') > 65 ? '...' : '' ?>
                                        </small>
                                    <?php endif; ?>

                                </td>

                                <td>
                                    <?= e($p['nom_service'] ?: '—') ?>
                                </td>

                                <td>

                                    <?php if ($p['id_materiel'] !== null): ?>

                                        <?php if (!empty($p['numero_inventaire'])): ?>

                                            <strong>
                                                <?= e($p['numero_inventaire']) ?>
                                            </strong>

                                            <br>

                                        <?php endif; ?>

                                        <small class="text-muted">
                                            <?= e($p['type_materiel']) ?>
                                            <?= e($p['marque']) ?>
                                            <?= e($p['modele']) ?>
                                        </small>

                                    <?php else: ?>

                                        <span class="text-muted">
                                            Maintenance générale
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <span class="badge badge-frequence">
                                        <?= e($libellesFrequence[$p['frequence']] ?? $p['frequence']) ?>
                                    </span>

                                </td>

                                <td class="<?= $enRetard ? 'text-danger fw-bold' : '' ?>">

                                    <?= e(dateFr($p['prochaine_date'])) ?>

                                </td>

                                <td class="text-muted">

                                    <?= e(dateFr($p['date_derniere'])) ?>

                                </td>

                                <td>

                                    <?php if ($p['id_utilisateur'] !== null): ?>

                                        <?= e(
                                            $p['prenom_utilisateur']
                                            . ' '
                                            . $p['nom_utilisateur']
                                        ) ?>

                                    <?php else: ?>

                                        <span class="text-muted">
                                            Non attribué
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <span class="badge bg-<?= e($couleurStatut) ?> <?= $p['statut'] === 'En_cours' ? 'text-dark' : '' ?>">

                                        <?= e($libellesStatut[$p['statut']] ?? $p['statut']) ?>

                                    </span>

                                </td>

                                <td class="text-end pe-4 actions">

                                    <div class="d-flex justify-content-end gap-1">

                                        <a
                                            href="details.php?id=<?= (int)$p['id_planning'] ?>"
                                            class="btn btn-sm btn-outline-info"
                                        >
                                            Voir
                                        </a>

                                        <?php if ($peutGerer): ?>

                                            <a
                                                href="modifier.php?id=<?= (int)$p['id_planning'] ?>"
                                                class="btn btn-sm btn-outline-primary"
                                            >
                                                Modifier
                                            </a>

                                            <a
                                                href="supprimer.php?id=<?= (int)$p['id_planning'] ?>"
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

                <nav aria-label="Pagination">

                    <ul class="pagination justify-content-center mb-0">

                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                            <a
                                class="page-link"
                                href="<?= e(lienPage(max(1, $page - 1), $paramUrl)) ?>"
                            >
                                Précédent
                            </a>

                        </li>

                        <?php
                        $premierePage = max(1, $page - 2);
                        $dernierePage = min($totalPages, $page + 2);
                        ?>

                        <?php for ($i = $premierePage; $i <= $dernierePage; $i++): ?>

                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">

                                <a
                                    class="page-link"
                                    href="<?= e(lienPage($i, $paramUrl)) ?>"
                                >
                                    <?= $i ?>
                                </a>

                            </li>

                        <?php endfor; ?>

                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                            <a
                                class="page-link"
                                href="<?= e(lienPage(min($totalPages, $page + 1), $paramUrl)) ?>"
                            >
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