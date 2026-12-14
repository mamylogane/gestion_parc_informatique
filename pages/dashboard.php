
<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/connexion.php';

$user = getUserInfo();

// --- STATISTIQUES GENERALES ---

$total_services = $pdo->query("
    SELECT COUNT(*) FROM service
")->fetchColumn();

$total_materiel = $pdo->query("
    SELECT COUNT(*) FROM materiel
")->fetchColumn();

$incidents_ouverts = $pdo->query("
    SELECT COUNT(*)
    FROM incident
    WHERE statut IN ('Signale', 'En_cours')
")->fetchColumn();

$alertes_stock = $pdo->query("
    SELECT COUNT(*)
    FROM consommable
    WHERE stock_actuel <= stock_minimum
")->fetchColumn();

// Maintenances planifiées entre aujourd'hui et les 7 prochains jours
$maintenance_7j = $pdo->query("
    SELECT COUNT(*)
    FROM planning_maintenance
    WHERE statut = 'Planifie'
    AND prochaine_date >= CURDATE()
    AND prochaine_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
")->fetchColumn();

// --- INCIDENTS PAR DOMAINE ---

$stats_domaines = $pdo->query("
    SELECT type_incident, COUNT(*) AS total
    FROM incident
    WHERE statut IN ('Signale', 'En_cours')
    GROUP BY type_incident
    ORDER BY total DESC
")->fetchAll();

// Libellés lisibles des domaines
$libelles_domaines = [
    'Poste_de_travail' => 'Poste de travail',
    'Imprimante' => 'Imprimante',
    'Reseau' => 'Réseau',
    'Electrique' => 'Électrique',
    'Securite' => 'Sécurité',
    'Autre' => 'Autre'
];

// --- INCIDENTS RECENTS ---

$incidents_recents = $pdo->query("
    SELECT
        i.id_incident,
        i.type_incident,
        i.priorite,
        i.description,
        i.statut,
        s.nom_service,
        i.date_signalement
    FROM incident i
    LEFT JOIN service s
        ON i.id_service = s.id_service
    ORDER BY i.date_signalement DESC
    LIMIT 5
")->fetchAll();

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Tableau de bord - DSIC</title>

    <link href="../assets/bootstrap/css/bootstrap.min.css" rel="stylesheet">

    <style>
        body {
            background-color: #f8f9fa;
        }

        .card-kpi {
            border: none;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            transition: transform 0.2s;
        }

        .card-kpi:hover {
            transform: translateY(-3px);
        }

        .bg-gradient-primary {
            background: linear-gradient(45deg, #0d6efd, #0a58ca);
            color: white;
        }

        .bg-gradient-success {
            background: linear-gradient(45deg, #198754, #146c43);
            color: white;
        }

        .bg-gradient-warning {
            background: linear-gradient(45deg, #ffc107, #cc9a06);
            color: white;
        }

        .bg-gradient-danger {
            background: linear-gradient(45deg, #dc3545, #b02a37);
            color: white;
        }

        .bg-gradient-info {
            background: linear-gradient(45deg, #0dcaf0, #0aa2c0);
            color: white;
        }
    </style>
</head>

<body>

<!-- EN-TETE -->
<nav class="navbar navbar-dark bg-dark mb-4">
    <div class="container-fluid">

        <span class="navbar-brand mb-0 h1">
            DSIC - Ministère du Tourisme
        </span>

        <span class="text-white">
            Bonjour,
            <?= htmlspecialchars($user['prenom']) ?>
            (<?= htmlspecialchars($user['role']) ?>)

            |
            <a href="../logout.php"
               class="text-white text-decoration-none">
                Déconnexion
            </a>
        </span>

    </div>
</nav>

<div class="container-fluid px-4">

    <h2 class="mb-4">Tableau de bord</h2>

    <!-- CARTES STATISTIQUES -->
    <div class="row g-3 mb-4">

        <div class="col-md-3">
            <div class="card card-kpi bg-gradient-primary p-3">
                <h6 class="mb-1">Bureaux (Services)</h6>
                <h2 class="mb-0">
                    <?= (int)$total_services ?>
                </h2>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card card-kpi bg-gradient-success p-3">
                <h6 class="mb-1">Matériel inventorié</h6>
                <h2 class="mb-0">
                    <?= (int)$total_materiel ?>
                </h2>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card card-kpi bg-gradient-warning p-3">
                <h6 class="mb-1">Incidents ouverts</h6>
                <h2 class="mb-0">
                    <?= (int)$incidents_ouverts ?>
                </h2>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card card-kpi bg-gradient-danger p-3">
                <h6 class="mb-1">Alertes stock</h6>
                <h2 class="mb-0">
                    <?= (int)$alertes_stock ?>
                </h2>
            </div>
        </div>

    </div>

    <div class="row g-3">

        <!-- INCIDENTS PAR DOMAINE -->
        <div class="col-md-6">

            <div class="card shadow-sm h-100">

                <div class="card-header bg-white fw-bold">
                    Incidents par domaine
                </div>

                <div class="card-body">

                    <?php if (empty($stats_domaines)): ?>

                        <p class="text-muted mb-0">
                            Aucun incident en cours.
                        </p>

                    <?php else: ?>

                        <?php
                        $max = max(array_map(
                            'intval',
                            array_column($stats_domaines, 'total')
                        ));
                        $max = max($max, 1);
                        ?>

                        <?php foreach ($stats_domaines as $stat): ?>

                            <?php
                            $type = $stat['type_incident'];

                            $libelle = $libelles_domaines[$type]
                                ?? $type;

                            $total = (int)$stat['total'];

                            $pourcentage = ($total / $max) * 100;
                            ?>

                            <div class="mb-3">

                                <div class="d-flex justify-content-between">

                                    <span>
                                        <?= htmlspecialchars($libelle) ?>
                                    </span>

                                    <span class="badge bg-primary">
                                        <?= $total ?>
                                    </span>

                                </div>

                                <div class="progress" style="height: 10px;">

                                    <div
                                        class="progress-bar"
                                        role="progressbar"
                                        style="width: <?= $pourcentage ?>%;"
                                        aria-valuenow="<?= $pourcentage ?>"
                                        aria-valuemin="0"
                                        aria-valuemax="100">
                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>
            </div>

        </div>

        <!-- MAINTENANCE PREVENTIVE -->
        <div class="col-md-6">

            <div class="card shadow-sm h-100">

                <div class="card-header bg-white fw-bold">
                    Maintenance préventive
                    (7 prochains jours)
                </div>

                <div class="card-body text-center">

                    <h1 class="display-4 text-info">
                        <?= (int)$maintenance_7j ?>
                    </h1>

                    <p class="text-muted">
                        Tâches planifiées à traiter.
                    </p>

                    <a href="maintenance/liste.php"
                       class="btn btn-outline-primary btn-sm">
                        Voir le planning
                    </a>

                </div>
            </div>

        </div>

        <!-- INCIDENTS RECENTS -->
        <div class="col-12">

            <div class="card shadow-sm">

                <div class="card-header bg-white fw-bold
                            d-flex justify-content-between
                            align-items-center">

                    <span>Incidents récents</span>
                
                    
                    <div class="d-flex gap-2 flex-wrap">

                        <a href="incidents/liste.php"
                             class="btn btn-outline-primary btn-sm">
                                Gestion des incidents
                        </a>

                        <a href="incidents/ajouter.php"
                             class="btn btn-primary btn-sm">
                                / Signaler un incident
                        </a>

                    </div>


                </div>

                <div class="card-body p-0">

                    <div class="table-responsive">

                        <table class="table table-hover mb-0">

                            <thead class="table-light">

                                <tr>
                                    <th>Date</th>
                                    <th>Service</th>
                                    <th>Domaine</th>
                                    <th>Description</th>
                                    <th>Priorité</th>
                                    <th>Statut</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php if (empty($incidents_recents)): ?>

                                    <tr>
                                        <td colspan="6"
                                            class="text-center text-muted py-4">
                                            Aucun incident enregistré.
                                        </td>
                                    </tr>

                                <?php else: ?>

                                    <?php foreach ($incidents_recents as $inc): ?>

                                        <?php
                                        $badge_prio = match($inc['priorite']) {
                                            'Critique' => 'bg-danger',
                                            'Haute' => 'bg-warning text-dark',
                                            'Moyenne' => 'bg-info text-dark',
                                            default => 'bg-secondary'
                                        };

                                        $badge_statut = match($inc['statut']) {
                                            'Signale' => 'bg-secondary',
                                            'En_cours' => 'bg-primary',
                                            'Resolu' => 'bg-success',
                                            'Cloture' => 'bg-dark',
                                            default => 'bg-secondary'
                                        };

                                        $description = $inc['description'] ?? '';

                                        $description_courte = mb_strimwidth(
                                            $description,
                                            0,
                                            50,
                                            '...',
                                            'UTF-8'
                                        );

                                        $type = $inc['type_incident'];

                                        $libelle = $libelles_domaines[$type]
                                            ?? $type;
                                        ?>

                                        <tr>

                                            <td>
                                                <?= $inc['date_signalement']
                                                    ? date(
                                                        'd/m/Y H:i',
                                                        strtotime($inc['date_signalement'])
                                                    )
                                                    : '-' ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars(
                                                    $inc['nom_service'] ?? 'N/A'
                                                ) ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars($libelle) ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars($description_courte) ?>
                                            </td>

                                            <td>
                                                <span class="badge <?= $badge_prio ?>">
                                                    <?= htmlspecialchars($inc['priorite'] ?? '') ?>
                                                </span>
                                            </td>

                                            <td>
                                                <span class="badge <?= $badge_statut ?>">
                                                    <?= htmlspecialchars($inc['statut'] ?? '') ?>
                                                </span>
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>
                </div>
            </div>

        </div>

    </div>

</div>

<script src="../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>
