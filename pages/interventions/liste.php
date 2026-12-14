
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

// Seuls les Admins et Techniciens peuvent gérer les interventions
verifierRole(['Admin', 'Technicien']);

function e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

// Valeurs autorisées selon la BDD
$types = ['Corrective', 'Preventive'];
$statuts = ['Planifie', 'En_cours', 'Termine'];
$priorites = ['Basse', 'Moyenne', 'Haute', 'Critique'];

// Libellés français
$labelsStatuts = [
    'Planifie' => 'Planifiée',
    'En_cours' => 'En cours',
    'Termine' => 'Terminée'
];

$labelsTypes = [
    'Corrective' => 'Corrective',
    'Preventive' => 'Préventive'
];

// Récupération et validation des filtres
$filtre_type = trim($_GET['type'] ?? '');
$filtre_statut = trim($_GET['statut'] ?? '');
$filtre_priorite = trim($_GET['priorite'] ?? '');
$recherche = trim($_GET['q'] ?? '');

if (!in_array($filtre_type, $types, true)) $filtre_type = '';
if (!in_array($filtre_statut, $statuts, true)) $filtre_statut = '';
if (!in_array($filtre_priorite, $priorites, true)) $filtre_priorite = '';

// Limiter la longueur de la recherche
$recherche = mb_substr($recherche, 0, 100, 'UTF-8');

// Construction de la requête
$sql = "
    SELECT
        i.id_intervention,
        i.type_intervention,
        i.statut,
        i.priorite,
        i.date_intervention,
        i.date_fin,
        i.description,
        u.nom_utilisateur,
        u.prenom_utilisateur,
        m.type_materiel,
        m.marque,
        m.modele,
        s.nom_service,
        s.numero_bureau,
        inc.id_incident
    FROM intervention i
    LEFT JOIN utilisateur u ON i.id_utilisateur = u.id_utilisateur
    LEFT JOIN materiel m ON i.id_materiel = m.id_materiel
    LEFT JOIN service s ON i.id_service = s.id_service
    LEFT JOIN incident inc ON i.id_incident = inc.id_incident
    WHERE 1 = 1
";

$params = [];

if ($filtre_type !== '') {
    $sql .= " AND i.type_intervention = :type";
    $params[':type'] = $filtre_type;
}

if ($filtre_statut !== '') {
    $sql .= " AND i.statut = :statut";
    $params[':statut'] = $filtre_statut;
}

if ($filtre_priorite !== '') {
    $sql .= " AND i.priorite = :priorite";
    $params[':priorite'] = $filtre_priorite;
}

if ($recherche !== '') {
    $sql .= " AND (
        i.description LIKE :rech1
        OR m.type_materiel LIKE :rech2
        OR m.marque LIKE :rech3
        OR m.modele LIKE :rech4
        OR s.nom_service LIKE :rech5
        OR u.nom_utilisateur LIKE :rech6
        OR u.prenom_utilisateur LIKE :rech7
    )";

    $mot = '%' . $recherche . '%';

    $params[':rech1'] = $mot;
    $params[':rech2'] = $mot;
    $params[':rech3'] = $mot;
    $params[':rech4'] = $mot;
    $params[':rech5'] = $mot;
    $params[':rech6'] = $mot;
    $params[':rech7'] = $mot;
}

$sql .= " ORDER BY i.date_intervention DESC";

try {
    // Liste des interventions
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $interventions = $stmt->fetchAll();

    // Statistiques générales
    $stats = $pdo->query("
        SELECT statut, COUNT(*) AS total
        FROM intervention
        GROUP BY statut
    ")->fetchAll();

    $totalGeneral = (int) $pdo->query("
        SELECT COUNT(*) FROM intervention
    ")->fetchColumn();

} catch (PDOException $ex) {
    error_log('Erreur chargement interventions : ' . $ex->getMessage());
    die('Une erreur est survenue lors du chargement des interventions.');
}

// Organisation des statistiques
$statsMap = [];

foreach ($stats as $s) {
    $statsMap[$s['statut']] = (int) $s['total'];
}

// Classes des badges
function classeStatutIntervention($statut) {
    return match($statut) {
        'Planifie' => 'bg-info text-dark',
        'En_cours' => 'bg-warning text-dark',
        'Termine' => 'bg-success',
        default => 'bg-secondary'
    };
}

function classePrioriteIntervention($priorite) {
    return match($priorite) {
        'Critique' => 'bg-danger',
        'Haute' => 'bg-warning text-dark',
        'Moyenne' => 'bg-info text-dark',
        'Basse' => 'bg-secondary',
        default => 'bg-secondary'
    };
}

// Informations de l'utilisateur
$role = $_SESSION['user_role'] ?? '';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des interventions - DSIC</title>
    <link href="../../assets/bootstrap/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container-fluid py-4 px-3 px-lg-4">

    <!-- EN-TÊTE -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h2 class="mb-1 fw-bold">Gestion des interventions</h2>
            <p class="text-muted mb-0">
                Suivi des actions correctives et préventives sur le parc informatique.
            </p>
        </div>

        <div class="d-flex gap-2 flex-wrap">
            <a href="../dashboard.php" class="btn btn-outline-secondary btn-sm">
                ← Tableau de bord
            </a>

            <a href="ajouter.php" class="btn btn-primary btn-sm">
                + Nouvelle intervention
            </a>
        </div>

    </div>

    <!-- CARTES STATISTIQUES -->
    <div class="row g-3 mb-4">

        <div class="col-6 col-md-3">
            <div class="card shadow-sm border-0 p-3 h-100">
                <h6 class="text-muted mb-1">Total interventions</h6>
                <h2 class="mb-0 fw-bold"><?= $totalGeneral ?></h2>
                <small class="text-muted">Toutes les interventions</small>
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="card shadow-sm border-0 p-3 h-100">
                <h6 class="text-muted mb-1">Planifiées</h6>
                <h2 class="mb-0 fw-bold">
                    <?= (int)($statsMap['Planifie'] ?? 0) ?>
                </h2>
                <span class="badge bg-info text-dark align-self-start mt-2">
                    Planifiée
                </span>
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="card shadow-sm border-0 p-3 h-100">
                <h6 class="text-muted mb-1">En cours</h6>
                <h2 class="mb-0 fw-bold">
                    <?= (int)($statsMap['En_cours'] ?? 0) ?>
                </h2>
                <span class="badge bg-warning text-dark align-self-start mt-2">
                    En cours
                </span>
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="card shadow-sm border-0 p-3 h-100">
                <h6 class="text-muted mb-1">Terminées</h6>
                <h2 class="mb-0 fw-bold">
                    <?= (int)($statsMap['Termine'] ?? 0) ?>
                </h2>
                <span class="badge bg-success align-self-start mt-2">
                    Terminée
                </span>
            </div>
        </div>

    </div>

    <!-- FILTRES -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">

            <form method="GET" action="liste.php" class="row g-3 align-items-end">

                <div class="col-md-3">
                    <label class="form-label">Type</label>
                    <select name="type" class="form-select">
                        <option value="">Tous les types</option>

                        <?php foreach ($types as $t): ?>
                            <option value="<?= e($t) ?>"
                                <?= $filtre_type === $t ? 'selected' : '' ?>>
                                <?= e($labelsTypes[$t]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label">Statut</label>
                    <select name="statut" class="form-select">
                        <option value="">Tous les statuts</option>

                        <?php foreach ($statuts as $s): ?>
                            <option value="<?= e($s) ?>"
                                <?= $filtre_statut === $s ? 'selected' : '' ?>>
                                <?= e($labelsStatuts[$s]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label">Priorité</label>
                    <select name="priorite" class="form-select">
                        <option value="">Toutes les priorités</option>

                        <?php foreach ($priorites as $p): ?>
                            <option value="<?= e($p) ?>"
                                <?= $filtre_priorite === $p ? 'selected' : '' ?>>
                                <?= e($p) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Recherche</label>
                    <input
                        type="text"
                        name="q"
                        class="form-control"
                        placeholder="Description, matériel, service..."
                        value="<?= e($recherche) ?>"
                    >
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

        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <strong>Liste des interventions</strong>

            <span class="badge bg-secondary">
                <?= count($interventions) ?> résultat(s)
            </span>
        </div>

        <div class="card-body p-0">

            <?php if (empty($interventions)): ?>

                <div class="text-center text-muted py-5">
                    <h5>Aucune intervention trouvée</h5>
                    <p class="mb-0">
                        Aucune intervention ne correspond aux critères sélectionnés.
                    </p>
                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover align-middle mb-0">

                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Date</th>
                                <th>Type</th>
                                <th>Service</th>
                                <th>Matériel</th>
                                <th>Description</th>
                                <th>Technicien</th>
                                <th>Priorité</th>
                                <th>Statut</th>
                                <th class="text-end pe-3">Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($interventions as $int): ?>

                            <?php
                            // Description raccourcie
                            $desc = $int['description'] ?? '';

                            if (function_exists('mb_strimwidth')) {
                                $desc = mb_strimwidth($desc, 0, 60, '...', 'UTF-8');
                            } elseif (strlen($desc) > 60) {
                                $desc = substr($desc, 0, 57) . '...';
                            }

                            // Matériel
                            $materiel = 'Non renseigné';

                            if (!empty($int['type_materiel'])) {
                                $materiel = $int['type_materiel'];

                                if (!empty($int['marque'])) {
                                    $materiel .= ' - ' . $int['marque'];
                                }

                                if (!empty($int['modele'])) {
                                    $materiel .= ' ' . $int['modele'];
                                }
                            }

                            // Technicien
                            $technicien = trim(
                                ($int['prenom_utilisateur'] ?? '') . ' ' .
                                ($int['nom_utilisateur'] ?? '')
                            );

                            if ($technicien === '') {
                                $technicien = 'Non renseigné';
                            }

                            // Date
                            $date = !empty($int['date_intervention'])
                                ? date('d/m/Y H:i', strtotime($int['date_intervention']))
                                : '-';
                            ?>

                            <tr>

                                <td class="ps-3">
                                    <?= e($date) ?>
                                </td>

                                <td>
                                    <span class="badge bg-secondary">
                                        <?= e($labelsTypes[$int['type_intervention']] ?? $int['type_intervention']) ?>
                                    </span>
                                </td>

                                <td>
                                    <strong>
                                        <?= e($int['nom_service'] ?? 'N/A') ?>
                                    </strong>
                                    <br>
                                    <small class="text-muted">
                                        <?= e($int['numero_bureau'] ?? '-') ?>
                                    </small>
                                </td>

                                <td><?= e($materiel) ?></td>

                                <td title="<?= e($int['description'] ?? '') ?>">
                                    <?= e($desc) ?>
                                </td>

                                <td><?= e($technicien) ?></td>

                                <td>
                                    <span class="badge <?= e(classePrioriteIntervention($int['priorite'])) ?>">
                                        <?= e($int['priorite']) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="badge <?= e(classeStatutIntervention($int['statut'])) ?>">
                                        <?= e($labelsStatuts[$int['statut']] ?? $int['statut']) ?>
                                    </span>
                                </td>

                                <!-- ACTIONS -->
                                <td class="text-end pe-3">
                                    <div class="d-flex justify-content-end gap-1 flex-wrap">

                                        <a
                                            href="details.php?id=<?= (int)$int['id_intervention'] ?>"
                                            class="btn btn-sm btn-outline-primary">
                                            Voir
                                        </a>

                                        <a
                                            href="modifier.php?id=<?= (int)$int['id_intervention'] ?>"
                                            class="btn btn-sm btn-outline-warning">
                                            Modifier
                                        </a>

                                        <a
                                            href="supprimer.php?id=<?= (int)$int['id_intervention'] ?>"
                                            class="btn btn-sm btn-outline-danger">
                                            Supprimer
                                        </a>

                                    </div>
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