
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien', 'Agent']);

// Protection des affichages HTML
function e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

// Valeurs autorisées selon la base SQL
$statuts = ['Signale', 'En_cours', 'Resolu', 'Cloture'];
$priorites = ['Basse', 'Moyenne', 'Haute', 'Critique'];

$domaines = [
    'Poste_de_travail' => 'Poste de travail',
    'Imprimante' => 'Imprimante',
    'Reseau' => 'Réseau',
    'Electrique' => 'Électrique',
    'Securite' => 'Sécurité',
    'Autre' => 'Autre'
];

// Récupération des filtres
$filtre_statut = trim($_GET['statut'] ?? '');
$filtre_priorite = trim($_GET['priorite'] ?? '');
$filtre_domaine = trim($_GET['domaine'] ?? '');
$recherche = trim($_GET['q'] ?? '');

// Validation des filtres
if (!in_array($filtre_statut, $statuts, true)) {
    $filtre_statut = '';
}

if (!in_array($filtre_priorite, $priorites, true)) {
    $filtre_priorite = '';
}

if (!array_key_exists($filtre_domaine, $domaines)) {
    $filtre_domaine = '';
}

// Requête principale
$sql = "
    SELECT
        i.id_incident,
        i.type_incident,
        i.priorite,
        i.description,
        i.statut,
        i.date_signalement,
        i.date_resolution,
        s.nom_service,
        s.numero_bureau,
        m.type_materiel,
        m.marque,
        m.modele,
        u.nom_utilisateur,
        u.prenom_utilisateur
    FROM incident i
    LEFT JOIN service s
        ON i.id_service = s.id_service
    LEFT JOIN materiel m
        ON i.id_materiel = m.id_materiel
    LEFT JOIN utilisateur u
        ON i.id_utilisateur = u.id_utilisateur
    WHERE 1 = 1
";

$params = [];

// Filtre statut
if ($filtre_statut !== '') {
    $sql .= " AND i.statut = :statut";
    $params[':statut'] = $filtre_statut;
}

// Filtre priorité
if ($filtre_priorite !== '') {
    $sql .= " AND i.priorite = :priorite";
    $params[':priorite'] = $filtre_priorite;
}

// Filtre domaine
if ($filtre_domaine !== '') {
    $sql .= " AND i.type_incident = :domaine";
    $params[':domaine'] = $filtre_domaine;
}

// Recherche
if ($recherche !== '') {
    $sql .= "
        AND (
            i.description LIKE :rech1
            OR s.nom_service LIKE :rech2
            OR s.numero_bureau LIKE :rech3
            OR u.nom_utilisateur LIKE :rech4
            OR u.prenom_utilisateur LIKE :rech5
            OR m.marque LIKE :rech6
            OR m.modele LIKE :rech7
        )
    ";

    $mot = '%' . $recherche . '%';

    $params[':rech1'] = $mot;
    $params[':rech2'] = $mot;
    $params[':rech3'] = $mot;
    $params[':rech4'] = $mot;
    $params[':rech5'] = $mot;
    $params[':rech6'] = $mot;
    $params[':rech7'] = $mot;
}

// Tri par priorité puis par date
$sql .= "
    ORDER BY
        FIELD(i.priorite, 'Critique', 'Haute', 'Moyenne', 'Basse'),
        i.date_signalement DESC
";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $incidents = $stmt->fetchAll();

    // Statistiques générales
    $stats = $pdo->query("
        SELECT statut, COUNT(*) AS total
        FROM incident
        GROUP BY statut
    ")->fetchAll();

} catch (PDOException $ex) {
    error_log($ex->getMessage());
    die("Une erreur est survenue lors du chargement des incidents.");
}

$total = count($incidents);

// Préparation des statistiques
$statsMap = [];

foreach ($stats as $s) {
    $statsMap[$s['statut']] = (int)$s['total'];
}

// Couleurs des priorités
function classePriorite($priorite) {
    switch ($priorite) {
        case 'Critique':
            return 'bg-danger';

        case 'Haute':
            return 'bg-warning text-dark';

        case 'Moyenne':
            return 'bg-info text-dark';

        case 'Basse':
            return 'bg-secondary';

        default:
            return 'bg-secondary';
    }
}

// Couleurs des statuts
function classeStatut($statut) {
    switch ($statut) {
        case 'Signale':
            return 'bg-secondary';

        case 'En_cours':
            return 'bg-primary';

        case 'Resolu':
            return 'bg-success';

        case 'Cloture':
            return 'bg-dark';

        default:
            return 'bg-secondary';
    }
}

// Libellés des statuts
$labelsStatuts = [
    'Signale' => 'Signalé',
    'En_cours' => 'En cours',
    'Resolu' => 'Résolu',
    'Cloture' => 'Clôturé'
];

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gestion des incidents - DSIC</title>

    <link href="../../assets/bootstrap/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container-fluid py-4 px-4">

    <!-- EN-TÊTE -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h2 class="mb-1">Gestion des incidents</h2>

            <p class="text-muted mb-0">
                Suivi des pannes et dysfonctionnements.
            </p>
        </div>

        <div class="d-flex gap-2">

            <a href="../dashboard.php" class="btn btn-outline-secondary btn-sm">
                ← Tableau de bord
            </a>

            <a href="ajouter.php" class="btn btn-primary btn-sm">
                + Signaler un incident
            </a>

        </div>

    </div>

    <!-- CARTES STATISTIQUES -->
    <div class="row g-3 mb-4">

        <?php
        $cartes = [
            ['Signale', 'Nouveaux', 'bg-secondary'],
            ['En_cours', 'En traitement', 'bg-primary'],
            ['Resolu', 'Résolus', 'bg-success'],
            ['Cloture', 'Clôturés', 'bg-dark']
        ];

        foreach ($cartes as $c):
        ?>

        <div class="col-md-3">

            <div class="card shadow-sm border-0 p-3">

                <h6 class="text-muted mb-1">
                    <?= e($c[1]) ?>
                </h6>

                <div class="d-flex justify-content-between align-items-center">

                    <h2 class="mb-0">
                        <?= (int)($statsMap[$c[0]] ?? 0) ?>
                    </h2>

                    <span class="badge <?= e($c[2]) ?>">
                        <?= e($labelsStatuts[$c[0]]) ?>
                    </span>

                </div>

            </div>

        </div>

        <?php endforeach; ?>

    </div>

    <!-- FILTRES -->
    <div class="card shadow-sm border-0 mb-4">

        <div class="card-body">

            <form method="GET" action="liste.php" class="row g-2 align-items-end">

                <div class="col-md-3">

                    <label class="form-label">Domaine</label>

                    <select name="domaine" class="form-select">

                        <option value="">-- Tous les domaines --</option>

                        <?php foreach ($domaines as $k => $v): ?>

                            <option value="<?= e($k) ?>"
                                <?= $filtre_domaine === $k ? 'selected' : '' ?>>

                                <?= e($v) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-md-2">

                    <label class="form-label">Priorité</label>

                    <select name="priorite" class="form-select">

                        <option value="">-- Toutes --</option>

                        <?php foreach ($priorites as $p): ?>

                            <option value="<?= e($p) ?>"
                                <?= $filtre_priorite === $p ? 'selected' : '' ?>>

                                <?= e($p) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-md-2">

                    <label class="form-label">Statut</label>

                    <select name="statut" class="form-select">

                        <option value="">-- Tous --</option>

                        <?php foreach ($statuts as $s): ?>

                            <option value="<?= e($s) ?>"
                                <?= $filtre_statut === $s ? 'selected' : '' ?>>

                                <?= e($labelsStatuts[$s]) ?>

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
                        placeholder="Description, service, utilisateur..."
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

    <!-- TABLEAU DES INCIDENTS -->
    <div class="card shadow-sm border-0">

        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">

            <strong>Liste des incidents</strong>

            <span class="badge bg-secondary">
                <?= $total ?> résultat(s)
            </span>

        </div>

        <div class="card-body p-0">

            <?php if (empty($incidents)): ?>

                <div class="text-center text-muted py-5">

                    <h5>Aucun incident trouvé</h5>

                    <p class="mb-0">
                        Aucun incident ne correspond aux critères sélectionnés.
                    </p>

                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover align-middle mb-0">

                        <thead class="table-light">

                            <tr>
                                <th>Date</th>
                                <th>Service</th>
                                <th>Domaine</th>
                                <th>Matériel</th>
                                <th>Description</th>
                                <th>Priorité</th>
                                <th>Signalé par</th>
                                <th>Statut</th>
                                <th class="text-end pe-4">Actions</th>
                            </tr>

                        </thead>

                        <tbody>

                        <?php foreach ($incidents as $inc): ?>

                            <?php
                            // Description raccourcie
                            $desc = $inc['description'] ?? '';

                            if (function_exists('mb_strimwidth')) {
                                $desc = mb_strimwidth($desc, 0, 60, '...', 'UTF-8');
                            } elseif (strlen($desc) > 60) {
                                $desc = substr($desc, 0, 57) . '...';
                            }

                            // Informations matériel
                            $materiel = 'Non renseigné';

                            if (!empty($inc['type_materiel'])) {
                                $materiel = $inc['type_materiel'];

                                if (!empty($inc['marque'])) {
                                    $materiel .= ' - ' . $inc['marque'];
                                }

                                if (!empty($inc['modele'])) {
                                    $materiel .= ' ' . $inc['modele'];
                                }
                            }

                            // Utilisateur
                            $utilisateur = trim(
                                ($inc['prenom_utilisateur'] ?? '') . ' ' .
                                ($inc['nom_utilisateur'] ?? '')
                            );

                            if ($utilisateur === '') {
                                $utilisateur = 'Non renseigné';
                            }

                            // Date
                            $date = '-';

                            if (!empty($inc['date_signalement'])) {
                                $timestamp = strtotime($inc['date_signalement']);

                                if ($timestamp !== false) {
                                    $date = date('d/m/Y H:i', $timestamp);
                                }
                            }

                            $libelle_domaine =
                                $domaines[$inc['type_incident']] ??
                                $inc['type_incident'];
                            ?>

                            <tr>

                                <td>
                                    <?= e($date) ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= e($inc['numero_bureau'] ?? '-') ?>
                                    </strong>

                                    <br>

                                    <small class="text-muted">
                                        <?= e($inc['nom_service'] ?? 'N/A') ?>
                                    </small>
                                </td>

                                <td>
                                    <?= e($libelle_domaine) ?>
                                </td>

                                <td>
                                    <?= e($materiel) ?>
                                </td>

                                <td title="<?= e($inc['description']) ?>">
                                    <?= e($desc) ?>
                                </td>

                                <td>
                                    <span class="badge <?= e(classePriorite($inc['priorite'])) ?>">
                                        <?= e($inc['priorite']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= e($utilisateur) ?>
                                </td>

                                <td>
                                    <span class="badge <?= e(classeStatut($inc['statut'])) ?>">
                                        <?= e($labelsStatuts[$inc['statut']] ?? $inc['statut']) ?>
                                    </span>
                                </td>

                                <td class="text-end pe-4">


                                 <div class="d-flex justify-content-end gap-1 flex-wrap">

                                 <a
                                       href="details.php?id=<?= (int)$inc['id_incident'] ?>"
                                     class="btn btn-sm btn-outline-primary"
                                 >
                                      Voir
                                </a>

                                 <?php if (in_array($_SESSION['user_role'] ?? '', ['Admin', 'Technicien'], true)): ?>

                                  <a
                                     href="modifier.php?id=<?= (int)$inc['id_incident'] ?>"
                                     class="btn btn-sm btn-outline-warning"
                                  >
                                     Modifier
                                 </a>

                                 <a
                                      href="supprimer.php?id=<?= (int)$inc['id_incident'] ?>"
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

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>
