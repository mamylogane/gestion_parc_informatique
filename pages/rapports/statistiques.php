
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';
verifierRole(['Admin', 'Technicien']);

date_default_timezone_set('Indian/Antananarivo');

// --------------------------------------------------
// FONCTIONS
// --------------------------------------------------

function e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function pourcentage($valeur, $total) {
    if ((int)$total <= 0) return 0;
    return round(((float)$valeur / (float)$total) * 100, 1);
}

function nombre($valeur) {
    return (int)($valeur ?? 0);
}

// --------------------------------------------------
// INITIALISATION
// --------------------------------------------------

$stats = [];
$incidentsMensuels = [];
$materielsParService = [];
$stocksFaibles = [];
$maintenancesProchaines = [];

$erreurChargement = false;

// --------------------------------------------------
// CHARGEMENT DES STATISTIQUES
// --------------------------------------------------

try {

    // 1. MATÉRIELS
    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN etat = 'Fonctionnel' THEN 1 ELSE 0 END) AS fonctionnel,
            SUM(CASE WHEN etat = 'A_reparer' THEN 1 ELSE 0 END) AS a_reparer,
            SUM(CASE WHEN etat = 'Hors_service' THEN 1 ELSE 0 END) AS hors_service,
            SUM(
                CASE
                    WHEN systeme_exploitation LIKE '%Windows XP%' THEN 1
                    ELSE 0
                END
            ) AS windows_xp
        FROM materiel
    ");
    $stats['materiel'] = $stmt->fetch();

    // 2. INCIDENTS
    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN statut = 'Signale' THEN 1 ELSE 0 END) AS signale,
            SUM(CASE WHEN statut = 'En_cours' THEN 1 ELSE 0 END) AS en_cours,
            SUM(CASE WHEN statut = 'Resolu' THEN 1 ELSE 0 END) AS resolu,
            SUM(CASE WHEN statut = 'Cloture' THEN 1 ELSE 0 END) AS cloture,
            SUM(CASE WHEN priorite = 'Critique' THEN 1 ELSE 0 END) AS critique,
            SUM(CASE WHEN priorite = 'Haute' THEN 1 ELSE 0 END) AS haute,
            SUM(CASE WHEN priorite = 'Moyenne' THEN 1 ELSE 0 END) AS moyenne,
            SUM(CASE WHEN priorite = 'Basse' THEN 1 ELSE 0 END) AS basse
        FROM incident
    ");
    $stats['incident'] = $stmt->fetch();

    // 3. DÉLAI MOYEN DE RÉSOLUTION
    // Calcul uniquement pour les incidents ayant une date de résolution.
    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total_resolus,
            AVG(
                TIMESTAMPDIFF(
                    MINUTE,
                    date_signalement,
                    date_resolution
                )
            ) AS moyenne_minutes
        FROM incident
        WHERE date_resolution IS NOT NULL
          AND date_resolution >= date_signalement
    ");
    $stats['delai_resolution'] = $stmt->fetch();

    // 4. INTERVENTIONS
    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN statut = 'En_cours' THEN 1 ELSE 0 END) AS en_cours,
            SUM(CASE WHEN statut = 'Termine' THEN 1 ELSE 0 END) AS termine,
            SUM(CASE WHEN statut = 'Planifie' THEN 1 ELSE 0 END) AS planifie,
            SUM(CASE WHEN type_intervention = 'Corrective' THEN 1 ELSE 0 END) AS corrective,
            SUM(CASE WHEN type_intervention = 'Preventive' THEN 1 ELSE 0 END) AS preventive
        FROM intervention
    ");
    $stats['intervention'] = $stmt->fetch();

    // 5. PLANNING DE MAINTENANCE
    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN statut = 'Planifie' THEN 1 ELSE 0 END) AS planifie,
            SUM(CASE WHEN statut = 'En_cours' THEN 1 ELSE 0 END) AS en_cours,
            SUM(CASE WHEN statut = 'Termine' THEN 1 ELSE 0 END) AS termine,
            SUM(CASE WHEN statut = 'Suspendu' THEN 1 ELSE 0 END) AS suspendu,
            SUM(
                CASE
                    WHEN prochaine_date < CURDATE()
                     AND statut IN ('Planifie', 'En_cours')
                    THEN 1 ELSE 0
                END
            ) AS retard,
            SUM(
                CASE
                    WHEN prochaine_date BETWEEN CURDATE()
                         AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                     AND statut IN ('Planifie', 'En_cours')
                    THEN 1 ELSE 0
                END
            ) AS a_venir
        FROM planning_maintenance
    ");
    $stats['planning'] = $stmt->fetch();

    // 6. CONSOMMABLES
    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN stock_actuel <= stock_minimum THEN 1 ELSE 0 END) AS stock_faible,
            SUM(CASE WHEN stock_actuel = 0 THEN 1 ELSE 0 END) AS rupture
        FROM consommable
    ");
    $stats['consommable'] = $stmt->fetch();

    // Liste des stocks faibles
    $stmt = $pdo->query("
        SELECT
            nom_consommable,
            type_consommable,
            stock_actuel,
            stock_minimum
        FROM consommable
        WHERE stock_actuel <= stock_minimum
        ORDER BY stock_actuel ASC, nom_consommable ASC
        LIMIT 10
    ");
    $stocksFaibles = $stmt->fetchAll();

    // 7. MOUVEMENTS DES 30 DERNIERS JOURS
    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN type_mouvement = 'Entree' THEN 1 ELSE 0 END) AS entrees,
            SUM(CASE WHEN type_mouvement = 'Sortie' THEN 1 ELSE 0 END) AS sorties,
            COALESCE(
                SUM(CASE WHEN type_mouvement = 'Entree' THEN quantite ELSE 0 END),
                0
            ) AS qte_entrees,
            COALESCE(
                SUM(CASE WHEN type_mouvement = 'Sortie' THEN quantite ELSE 0 END),
                0
            ) AS qte_sorties
        FROM mouvement_consommable
        WHERE date_mouvement >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
    $stats['mouvements'] = $stmt->fetch();

    // 8. UTILISATEURS
    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN role = 'Admin' THEN 1 ELSE 0 END) AS admin,
            SUM(CASE WHEN role = 'Technicien' THEN 1 ELSE 0 END) AS technicien,
            SUM(CASE WHEN role = 'Agent' THEN 1 ELSE 0 END) AS agent
        FROM utilisateur
    ");
    $stats['utilisateur'] = $stmt->fetch();

    // 9. COMPOSANTS
    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN etat = 'Fonctionnel' THEN 1 ELSE 0 END) AS fonctionnel,
            SUM(CASE WHEN etat = 'Defectueux' THEN 1 ELSE 0 END) AS defectueux,
            SUM(CASE WHEN etat = 'Absent' THEN 1 ELSE 0 END) AS absent
        FROM composant
    ");
    $stats['composant'] = $stmt->fetch();

    // 10. SERVICES
    $stmt = $pdo->query("
        SELECT COUNT(*) AS total
        FROM service
    ");
    $stats['service'] = $stmt->fetch();

    // 11. RÉPARTITION DU MATÉRIEL PAR SERVICE
    $stmt = $pdo->query("
        SELECT
            s.nom_service,
            COUNT(m.id_materiel) AS total,
            SUM(
                CASE WHEN m.etat = 'Fonctionnel' THEN 1 ELSE 0 END
            ) AS fonctionnel,
            SUM(
                CASE WHEN m.etat = 'A_reparer' THEN 1 ELSE 0 END
            ) AS a_reparer,
            SUM(
                CASE WHEN m.etat = 'Hors_service' THEN 1 ELSE 0 END
            ) AS hors_service
        FROM service s
        LEFT JOIN materiel m ON m.id_service = s.id_service
        GROUP BY s.id_service, s.nom_service
        ORDER BY total DESC, s.nom_service ASC
    ");
    $materielsParService = $stmt->fetchAll();

    // 12. ÉVOLUTION DES INCIDENTS SUR LES 12 DERNIERS MOIS
    $stmt = $pdo->query("
        SELECT
            DATE_FORMAT(date_signalement, '%Y-%m') AS mois,
            COUNT(*) AS total
        FROM incident
        WHERE date_signalement >= DATE_FORMAT(
            DATE_SUB(CURDATE(), INTERVAL 11 MONTH),
            '%Y-%m-01'
        )
        GROUP BY DATE_FORMAT(date_signalement, '%Y-%m')
        ORDER BY mois ASC
    ");

    $resultatsMensuels = $stmt->fetchAll();

    // Préparation des 12 mois, y compris les mois sans incident.
    $periode = new DateTime('first day of this month');
    $periode->modify('-11 months');

    $donneesMois = [];

    for ($i = 0; $i < 12; $i++) {
        $cle = $periode->format('Y-m');

        $donneesMois[$cle] = [
            'mois' => $periode->format('m/Y'),
            'total' => 0
        ];

        $periode->modify('+1 month');
    }

    foreach ($resultatsMensuels as $ligne) {
        if (isset($donneesMois[$ligne['mois']])) {
            $donneesMois[$ligne['mois']]['total'] = nombre($ligne['total']);
        }
    }

    $incidentsMensuels = array_values($donneesMois);

    // 13. MAINTENANCES EN RETARD OU À VENIR
    $stmt = $pdo->query("
        SELECT
            p.type_tache,
            p.prochaine_date,
            p.statut,
            s.nom_service,
            m.numero_inventaire
        FROM planning_maintenance p
        INNER JOIN service s ON s.id_service = p.id_service
        LEFT JOIN materiel m ON m.id_materiel = p.id_materiel
        WHERE p.statut IN ('Planifie', 'En_cours')
          AND p.prochaine_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
        ORDER BY p.prochaine_date ASC
        LIMIT 10
    ");
    $maintenancesProchaines = $stmt->fetchAll();

} catch (PDOException $ex) {
    error_log('Erreur statistiques : ' . $ex->getMessage());
    $erreurChargement = true;
} catch (Throwable $ex) {
    error_log('Erreur générale statistiques : ' . $ex->getMessage());
    $erreurChargement = true;
}

// --------------------------------------------------
// VALEURS POUR L'AFFICHAGE
// --------------------------------------------------

$totalMateriel = nombre($stats['materiel']['total'] ?? 0);
$totalIncident = nombre($stats['incident']['total'] ?? 0);
$totalIntervention = nombre($stats['intervention']['total'] ?? 0);
$totalUtilisateur = nombre($stats['utilisateur']['total'] ?? 0);

$totalIncidentsMois = 0;
foreach ($incidentsMensuels as $ligne) {
    $totalIncidentsMois += nombre($ligne['total']);
}

$maxIncidentsMois = 1;
foreach ($incidentsMensuels as $ligne) {
    $maxIncidentsMois = max($maxIncidentsMois, nombre($ligne['total']));
}

$moyenneMinutes = (float)($stats['delai_resolution']['moyenne_minutes'] ?? 0);
$moyenneHeures = $moyenneMinutes / 60;

if ($moyenneHeures >= 24) {
    $joursMoyens = floor($moyenneHeures / 24);
    $heuresRestantes = round($moyenneHeures - ($joursMoyens * 24));
    $delaiMoyenTexte = $joursMoyens . ' j ' . $heuresRestantes . ' h';
} else {
    $delaiMoyenTexte = round($moyenneHeures, 1) . ' h';
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Statistiques - DSIC</title>

    <link rel="stylesheet" href="../assets/bootstrap/css/bootstrap.min.css">

    <style>
        body {
            background: #f5f7fa;
            color: #344767;
        }

        .page-header {
            background: #fff;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 2px 10px rgba(0,0,0,.04);
        }

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,.05);
        }

        .stat-card {
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 16px rgba(0,0,0,.08);
        }

        .stat-number {
            font-size: 1.9rem;
            font-weight: 750;
            line-height: 1.3;
        }

        .section-title {
            font-size: 1rem;
            font-weight: 700;
            color: #344767;
            border-bottom: 1px solid #e9ecef;
            padding-bottom: 12px;
            margin-bottom: 18px;
        }

        .progress {
            height: 20px;
            border-radius: 6px;
            background: #edf0f4;
        }

        .progress-bar {
            font-size: .75rem;
            font-weight: 600;
        }

        .mini-stat {
            border-radius: 9px;
            padding: 13px 8px;
            height: 100%;
        }

        .table th {
            background: #f8f9fa;
            color: #495057;
            font-size: .85rem;
            white-space: nowrap;
        }

        .table td {
            vertical-align: middle;
            font-size: .9rem;
        }

        .month-bar {
            min-width: 22px;
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            align-items: center;
            height: 155px;
        }

        .month-bar-fill {
            width: 65%;
            min-height: 3px;
            border-radius: 5px 5px 0 0;
            background: #0d6efd;
        }

        .month-label {
            font-size: .68rem;
            color: #6c757d;
            margin-top: 7px;
            white-space: nowrap;
            transform: rotate(-35deg);
            transform-origin: top center;
        }

        .chart-area {
            display: flex;
            align-items: flex-end;
            gap: 8px;
            overflow-x: auto;
            padding: 12px 4px 35px;
        }

        .muted-label {
            color: #8392ab;
            font-size: .8rem;
        }

        @media (max-width: 576px) {
            .stat-number {
                font-size: 1.55rem;
            }

            .page-header {
                padding: 16px;
            }
        }
    </style>
</head>

<body>

<div class="container-fluid py-4 px-3 px-md-4">

    <!-- EN-TÊTE -->
    <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
        <div>
            <h3 class="fw-bold mb-1">Statistiques générales</h3>
            <p class="text-muted mb-0">
                Vue d'ensemble du parc informatique et suivi des activités de la DSIC.
            </p>
            <small class="muted-label">
                Mise à jour : <?= date('d/m/Y à H:i') ?>
            </small>
        </div>

        <div class="d-flex gap-2 flex-wrap">
            <a href="../pages/dashboard.php" class="btn btn-outline-secondary btn-sm">
                ← Tableau de bord
            </a>

            <a href="export.php" class="btn btn-primary btn-sm">
                Exporter
            </a>
        </div>
    </div>

    <?php if ($erreurChargement): ?>

        <div class="alert alert-danger">
            <strong>Erreur :</strong>
            Une erreur est survenue lors du chargement des statistiques.
            Consultez le journal des erreurs PHP pour plus de détails.
        </div>

    <?php else: ?>

    <!-- KPI GLOBAUX -->
    <div class="row g-3 mb-4">

        <div class="col-6 col-md-3">
            <div class="card stat-card p-3 h-100">
                <div class="text-muted small">Matériels</div>
                <div class="stat-number text-primary"><?= $totalMateriel ?></div>
                <small class="text-muted">Équipements enregistrés</small>
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="card stat-card p-3 h-100">
                <div class="text-muted small">Incidents</div>
                <div class="stat-number text-danger"><?= $totalIncident ?></div>
                <small class="text-muted">Incidents enregistrés</small>
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="card stat-card p-3 h-100">
                <div class="text-muted small">Interventions</div>
                <div class="stat-number text-success"><?= $totalIntervention ?></div>
                <small class="text-muted">Interventions enregistrées</small>
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="card stat-card p-3 h-100">
                <div class="text-muted small">Utilisateurs</div>
                <div class="stat-number text-info"><?= $totalUtilisateur ?></div>
                <small class="text-muted">Comptes enregistrés</small>
            </div>
        </div>

    </div>

    <!-- INDICATEURS IMPORTANTS DU RAPPORT -->
    <h5 class="fw-bold mb-3">Indicateurs de suivi du parc</h5>

    <div class="row g-3 mb-4">

        <div class="col-6 col-lg-3">
            <div class="card p-3 h-100">
                <div class="muted-label">Matériels fonctionnels</div>
                <div class="stat-number text-success">
                    <?= pourcentage($stats['materiel']['fonctionnel'], $totalMateriel) ?>%
                </div>
                <small class="text-muted">
                    <?= nombre($stats['materiel']['fonctionnel']) ?> sur <?= $totalMateriel ?>
                </small>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="card p-3 h-100">
                <div class="muted-label">Postes Windows XP</div>
                <div class="stat-number text-danger">
                    <?= nombre($stats['materiel']['windows_xp']) ?>
                </div>
                <small class="text-muted">Système ancien détecté</small>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="card p-3 h-100">
                <div class="muted-label">Délai moyen de résolution</div>
                <div class="stat-number text-primary" style="font-size:1.45rem;">
                    <?= nombre($stats['delai_resolution']['total_resolus']) > 0
                        ? e($delaiMoyenTexte)
                        : 'N/D' ?>
                </div>
                <small class="text-muted">
                    Incidents avec date de résolution renseignée
                </small>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="card p-3 h-100">
                <div class="muted-label">Incidents sur 12 mois</div>
                <div class="stat-number text-warning">
                    <?= $totalIncidentsMois ?>
                </div>
                <small class="text-muted">Signalements sur la période</small>
            </div>
        </div>

    </div>

    <div class="row g-4">

        <!-- MATÉRIEL -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-body">

                    <h5 class="section-title">État du matériel</h5>

                    <?php
                    $total = $totalMateriel;
                    $etatsMateriel = [
                        ['Fonctionnel', 'fonctionnel', 'success'],
                        ['À réparer', 'a_reparer', 'warning'],
                        ['Hors service', 'hors_service', 'danger']
                    ];
                    ?>

                    <?php foreach ($etatsMateriel as $etat): ?>
                        <?php $val = nombre($stats['materiel'][$etat[1]]); ?>
                        <?php $pct = pourcentage($val, $total); ?>

                        <div class="mb-3">
                            <div class="d-flex justify-content-between mb-1">
                                <span><?= e($etat[0]) ?></span>
                                <strong><?= $val ?> (<?= $pct ?>%)</strong>
                            </div>

                            <div class="progress">
                                <div class="progress-bar bg-<?= e($etat[2]) ?>"
                                     style="width: <?= $pct ?>%">
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                </div>
            </div>
        </div>

        <!-- INCIDENTS PAR STATUT -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-body">

                    <h5 class="section-title">Incidents par statut</h5>

                    <?php
                    $statutsIncident = [
                        ['Signalé', 'signale', 'info'],
                        ['En cours', 'en_cours', 'warning'],
                        ['Résolu', 'resolu', 'success'],
                        ['Clôturé', 'cloture', 'secondary']
                    ];
                    ?>

                    <?php foreach ($statutsIncident as $statut): ?>
                        <?php $val = nombre($stats['incident'][$statut[1]]); ?>
                        <?php $pct = pourcentage($val, $totalIncident); ?>

                        <div class="mb-3">
                            <div class="d-flex justify-content-between mb-1">
                                <span>
                                    <span class="badge bg-<?= e($statut[2]) ?>">
                                        <?= e($statut[0]) ?>
                                    </span>
                                </span>
                                <strong><?= $val ?> (<?= $pct ?>%)</strong>
                            </div>

                            <div class="progress">
                                <div class="progress-bar bg-<?= e($statut[2]) ?>"
                                     style="width: <?= $pct ?>%">
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                </div>
            </div>
        </div>

        <!-- PRIORITÉ INCIDENTS -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-body">

                    <h5 class="section-title">Incidents par priorité</h5>

                    <div class="row g-2 text-center">

                        <div class="col-3">
                            <div class="mini-stat bg-danger bg-opacity-10">
                                <div class="fw-bold text-danger fs-4">
                                    <?= nombre($stats['incident']['critique']) ?>
                                </div>
                                <small class="text-muted">Critique</small>
                            </div>
                        </div>

                        <div class="col-3">
                            <div class="mini-stat bg-warning bg-opacity-10">
                                <div class="fw-bold text-warning fs-4">
                                    <?= nombre($stats['incident']['haute']) ?>
                                </div>
                                <small class="text-muted">Haute</small>
                            </div>
                        </div>

                        <div class="col-3">
                            <div class="mini-stat bg-info bg-opacity-10">
                                <div class="fw-bold text-info fs-4">
                                    <?= nombre($stats['incident']['moyenne']) ?>
                                </div>
                                <small class="text-muted">Moyenne</small>
                            </div>
                        </div>

                        <div class="col-3">
                            <div class="mini-stat bg-success bg-opacity-10">
                                <div class="fw-bold text-success fs-4">
                                    <?= nombre($stats['incident']['basse']) ?>
                                </div>
                                <small class="text-muted">Basse</small>
                            </div>
                        </div>

                    </div>

                </div>
            </div>
        </div>

        <!-- INTERVENTIONS -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-body">

                    <h5 class="section-title">Interventions</h5>

                    <div class="mb-3">
                        <div class="fw-semibold mb-2">Par statut</div>

                        <div class="d-flex gap-2 flex-wrap">
                            <span class="badge bg-warning text-dark">
                                En cours : <?= nombre($stats['intervention']['en_cours']) ?>
                            </span>

                            <span class="badge bg-success">
                                Terminées : <?= nombre($stats['intervention']['termine']) ?>
                            </span>

                            <span class="badge bg-primary">
                                Planifiées : <?= nombre($stats['intervention']['planifie']) ?>
                            </span>
                        </div>
                    </div>

                    <div class="fw-semibold mb-2">Par type</div>

                    <?php
                    $total = nombre($stats['intervention']['total']);
                    $corr = nombre($stats['intervention']['corrective']);
                    $prev = nombre($stats['intervention']['preventive']);
                    ?>

                    <div class="progress" style="height:30px;">
                        <div class="progress-bar bg-danger"
                             style="width:<?= pourcentage($corr, $total) ?>%">
                            <?= $corr > 0 ? 'Corrective ' . $corr : '' ?>
                        </div>

                        <div class="progress-bar bg-success"
                             style="width:<?= pourcentage($prev, $total) ?>%">
                            <?= $prev > 0 ? 'Préventive ' . $prev : '' ?>
                        </div>
                    </div>

                </div>
            </div>
        </div>

        <!-- PLANNING -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-body">

                    <h5 class="section-title">Planning de maintenance</h5>

                    <div class="row g-2 text-center mb-3">

                        <div class="col-6">
                            <div class="mini-stat bg-danger bg-opacity-10">
                                <div class="fw-bold text-danger fs-4">
                                    <?= nombre($stats['planning']['retard']) ?>
                                </div>
                                <small class="text-muted">En retard</small>
                            </div>
                        </div>

                        <div class="col-6">
                            <div class="mini-stat bg-primary bg-opacity-10">
                                <div class="fw-bold text-primary fs-4">
                                    <?= nombre($stats['planning']['a_venir']) ?>
                                </div>
                                <small class="text-muted">Dans les 30 jours</small>
                            </div>
                        </div>

                    </div>

                    <?php
                    $total = nombre($stats['planning']['total']);
                    $statutsPlanning = [
                        ['Planifié', 'planifie', 'primary'],
                        ['En cours', 'en_cours', 'warning'],
                        ['Terminé', 'termine', 'success'],
                        ['Suspendu', 'suspendu', 'secondary']
                    ];
                    ?>

                    <?php foreach ($statutsPlanning as $statut): ?>
                        <?php $val = nombre($stats['planning'][$statut[1]]); ?>
                        <div class="mb-2">
                            <div class="d-flex justify-content-between mb-1">
                                <span><?= e($statut[0]) ?></span>
                                <strong><?= $val ?></strong>
                            </div>

                            <div class="progress">
                                <div class="progress-bar bg-<?= e($statut[2]) ?>"
                                     style="width:<?= pourcentage($val, $total) ?>%">
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                </div>
            </div>
        </div>

        <!-- CONSOMMABLES -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-body">

                    <h5 class="section-title">État des consommables</h5>

                    <div class="row g-2 text-center">

                        <div class="col-4">
                            <div class="mini-stat bg-primary bg-opacity-10">
                                <div class="fw-bold text-primary fs-4">
                                    <?= nombre($stats['consommable']['total']) ?>
                                </div>
                                <small class="text-muted">Total</small>
                            </div>
                        </div>

                        <div class="col-4">
                            <div class="mini-stat bg-warning bg-opacity-10">
                                <div class="fw-bold text-warning fs-4">
                                    <?= nombre($stats['consommable']['stock_faible']) ?>
                                </div>
                                <small class="text-muted">Stock faible</small>
                            </div>
                        </div>

                        <div class="col-4">
                            <div class="mini-stat bg-danger bg-opacity-10">
                                <div class="fw-bold text-danger fs-4">
                                    <?= nombre($stats['consommable']['rupture']) ?>
                                </div>
                                <small class="text-muted">Rupture</small>
                            </div>
                        </div>

                    </div>

                </div>
            </div>
        </div>

        <!-- MOUVEMENTS -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-body">

                    <h5 class="section-title">Mouvements des 30 derniers jours</h5>

                    <div class="text-center text-muted small mb-3">
                        <?= nombre($stats['mouvements']['total']) ?> mouvements enregistrés
                    </div>

                    <div class="row g-2 text-center">

                        <div class="col-6">
                            <div class="mini-stat bg-success bg-opacity-10">
                                <div class="fw-bold text-success fs-4">
                                    +<?= nombre($stats['mouvements']['qte_entrees']) ?>
                                </div>
                                <small class="text-muted">
                                    <?= nombre($stats['mouvements']['entrees']) ?> entrées
                                </small>
                            </div>
                        </div>

                        <div class="col-6">
                            <div class="mini-stat bg-danger bg-opacity-10">
                                <div class="fw-bold text-danger fs-4">
                                    -<?= nombre($stats['mouvements']['qte_sorties']) ?>
                                </div>
                                <small class="text-muted">
                                    <?= nombre($stats['mouvements']['sorties']) ?> sorties
                                </small>
                            </div>
                        </div>

                    </div>

                </div>
            </div>
        </div>

        <!-- UTILISATEURS -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-body">

                    <h5 class="section-title">Utilisateurs par rôle</h5>

                    <div class="row g-2 text-center">

                        <div class="col-4">
                            <div class="mini-stat bg-danger bg-opacity-10">
                                <div class="fw-bold text-danger fs-4">
                                    <?= nombre($stats['utilisateur']['admin']) ?>
                                </div>
                                <small class="text-muted">Admin</small>
                            </div>
                        </div>

                        <div class="col-4">
                            <div class="mini-stat bg-primary bg-opacity-10">
                                <div class="fw-bold text-primary fs-4">
                                    <?= nombre($stats['utilisateur']['technicien']) ?>
                                </div>
                                <small class="text-muted">Technicien</small>
                            </div>
                        </div>

                        <div class="col-4">
                            <div class="mini-stat bg-success bg-opacity-10">
                                <div class="fw-bold text-success fs-4">
                                    <?= nombre($stats['utilisateur']['agent']) ?>
                                </div>
                                <small class="text-muted">Agent</small>
                            </div>
                        </div>

                    </div>

                </div>
            </div>
        </div>

        <!-- COMPOSANTS -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-body">

                    <h5 class="section-title">Composants par état</h5>

                    <?php
                    $total = nombre($stats['composant']['total']);
                    $etatsComposants = [
                        ['Fonctionnel', 'fonctionnel', 'success'],
                        ['Défectueux', 'defectueux', 'danger'],
                        ['Absent', 'absent', 'secondary']
                    ];
                    ?>

                    <?php foreach ($etatsComposants as $etat): ?>
                        <?php $val = nombre($stats['composant'][$etat[1]]); ?>
                        <?php $pct = pourcentage($val, $total); ?>

                        <div class="mb-3">
                            <div class="d-flex justify-content-between mb-1">
                                <span><?= e($etat[0]) ?></span>
                                <strong><?= $val ?> (<?= $pct ?>%)</strong>
                            </div>

                            <div class="progress">
                                <div class="progress-bar bg-<?= e($etat[2]) ?>"
                                     style="width:<?= $pct ?>%">
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                </div>
            </div>
        </div>

        <!-- ÉVOLUTION DES INCIDENTS -->
        <div class="col-12">
            <div class="card">
                <div class="card-body">

                    <h5 class="section-title">
                        Évolution des incidents sur les 12 derniers mois
                    </h5>

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-muted small">Nombre de signalements par mois</span>
                        <strong><?= $totalIncidentsMois ?> incidents</strong>
                    </div>

                    <div class="chart-area">

                        <?php foreach ($incidentsMensuels as $ligne): ?>
                            <?php
                            $val = nombre($ligne['total']);
                            $hauteur = ($val / $maxIncidentsMois) * 115;
                            ?>

                            <div class="month-bar">
                                <small class="fw-bold text-muted mb-1">
                                    <?= $val ?>
                                </small>

                                <div class="month-bar-fill"
                                     style="height:<?= max(3, $hauteur) ?>px;">
                                </div>

                                <div class="month-label">
                                    <?= e($ligne['mois']) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>

                    </div>

                </div>
            </div>
        </div>

        <!-- MATÉRIEL PAR SERVICE -->
        <div class="col-12">
            <div class="card">
                <div class="card-body">

                    <h5 class="section-title">Répartition du matériel par service</h5>

                    <?php if (empty($materielsParService)): ?>

                        <div class="text-muted text-center py-3">
                            Aucun service enregistré.
                        </div>

                    <?php else: ?>

                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">

                                <thead>
                                    <tr>
                                        <th>Service</th>
                                        <th class="text-center">Total</th>
                                        <th class="text-center">Fonctionnels</th>
                                        <th class="text-center">À réparer</th>
                                        <th class="text-center">Hors service</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach ($materielsParService as $service): ?>
                                        <tr>
                                            <td class="fw-semibold">
                                                <?= e($service['nom_service']) ?>
                                            </td>

                                            <td class="text-center">
                                                <?= nombre($service['total']) ?>
                                            </td>

                                            <td class="text-center">
                                                <span class="badge bg-success">
                                                    <?= nombre($service['fonctionnel']) ?>
                                                </span>
                                            </td>

                                            <td class="text-center">
                                                <span class="badge bg-warning text-dark">
                                                    <?= nombre($service['a_reparer']) ?>
                                                </span>
                                            </td>

                                            <td class="text-center">
                                                <span class="badge bg-danger">
                                                    <?= nombre($service['hors_service']) ?>
                                                </span>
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

        <!-- LISTE DES STOCKS FAIBLES -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-body">

                    <h5 class="section-title">
                        Consommables à réapprovisionner
                    </h5>

                    <?php if (empty($stocksFaibles)): ?>

                        <div class="alert alert-success mb-0">
                            Aucun consommable sous son seuil minimum.
                        </div>

                    <?php else: ?>

                        <div class="table-responsive">
                            <table class="table table-hover mb-0">

                                <thead>
                                    <tr>
                                        <th>Consommable</th>
                                        <th>Stock</th>
                                        <th>Minimum</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach ($stocksFaibles as $stock): ?>
                                        <tr>
                                            <td>
                                                <strong><?= e($stock['nom_consommable']) ?></strong>
                                                <br>
                                                <small class="text-muted">
                                                    <?= e($stock['type_consommable'] ?: 'Type non précisé') ?>
                                                </small>
                                            </td>

                                            <td>
                                                <?php if (nombre($stock['stock_actuel']) === 0): ?>
                                                    <span class="badge bg-danger">Rupture</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning text-dark">
                                                        <?= nombre($stock['stock_actuel']) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </td>

                                            <td><?= nombre($stock['stock_minimum']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>

                            </table>
                        </div>

                    <?php endif; ?>

                </div>
            </div>
        </div>

        <!-- MAINTENANCES À VENIR -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-body">

                    <h5 class="section-title">
                        Maintenances en retard et à venir
                    </h5>

                    <?php if (empty($maintenancesProchaines)): ?>

                        <div class="alert alert-success mb-0">
                            Aucune maintenance en retard ou prévue dans les 30 prochains jours.
                        </div>

                    <?php else: ?>

                        <div class="table-responsive">
                            <table class="table table-hover mb-0">

                                <thead>
                                    <tr>
                                        <th>Tâche</th>
                                        <th>Matériel</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach ($maintenancesProchaines as $maintenance): ?>
                                        <?php
                                        $dateMaintenance = new DateTime($maintenance['prochaine_date']);
                                        $aujourdhui = new DateTime('today');
                                        $enRetard = $dateMaintenance < $aujourdhui;
                                        ?>

                                        <tr>
                                            <td>
                                                <strong><?= e($maintenance['type_tache']) ?></strong>
                                                <br>
                                                <small class="text-muted">
                                                    <?= e($maintenance['nom_service']) ?>
                                                </small>
                                            </td>

                                            <td>
                                                <?= e($maintenance['numero_inventaire'] ?: 'Non précisé') ?>
                                            </td>

                                            <td>
                                                <?php if ($enRetard): ?>
                                                    <span class="badge bg-danger">
                                                        <?= $dateMaintenance->format('d/m/Y') ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-primary">
                                                        <?= $dateMaintenance->format('d/m/Y') ?>
                                                    </span>
                                                <?php endif; ?>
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

    </div>

    <?php endif; ?>

</div>

<script src="../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>