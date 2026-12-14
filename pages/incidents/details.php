
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

//Fuseau horaire de madagascar
date_default_timezone_set('Indian/Antananarivo');

verifierRole(['Admin', 'Technicien', 'Agent']);

function e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

$role = $_SESSION['user_role'] ?? '';
$peutModifier = in_array($role, ['Admin', 'Technicien'], true);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: liste.php?erreur=id_invalide');
    exit;
}

// Jeton CSRF indépendant du formulaire d'ajout
if (empty($_SESSION['csrf_incident_details'])) {
    $_SESSION['csrf_incident_details'] = bin2hex(random_bytes(32));
}

$messageErreur = '';
$messageSucces = '';

// Récupération de l'incident
try {
    $sql = "
        SELECT
            i.id_incident,
            i.id_service,
            i.id_materiel,
            i.id_utilisateur,
            i.type_incident,
            i.priorite,
            i.description,
            i.statut,
            i.date_signalement,
            i.date_resolution,
            i.solution,

            s.nom_service,
            s.localisation,
            s.numero_bureau,

            m.type_materiel,
            m.marque,
            m.modele,
            m.numero_inventaire,
            m.numero_serie,

            u.nom_utilisateur,
            u.prenom_utilisateur,
            u.email_utilisateur

        FROM incident i
        LEFT JOIN service s ON i.id_service = s.id_service
        LEFT JOIN materiel m ON i.id_materiel = m.id_materiel
        LEFT JOIN utilisateur u ON i.id_utilisateur = u.id_utilisateur
        WHERE i.id_incident = :id
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['id' => $id]);
    $incident = $stmt->fetch();

    if (!$incident) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

    // Historique des interventions liées à cet incident
    $stmtInterventions = $pdo->prepare("
        SELECT
            iv.id_intervention,
            iv.date_intervention,
            iv.date_fin,
            iv.type_intervention,
            iv.statut,
            iv.priorite,
            iv.description,
            iv.diagnostic,
            iv.solution,
            u.nom_utilisateur,
            u.prenom_utilisateur

        FROM intervention iv
        LEFT JOIN utilisateur u
            ON iv.id_utilisateur = u.id_utilisateur

        WHERE iv.id_incident = :id
        ORDER BY iv.date_intervention DESC
    ");

    $stmtInterventions->execute(['id' => $id]);
    $interventions = $stmtInterventions->fetchAll();

} catch (PDOException $e) {
    error_log('Erreur détails incident : ' . $e->getMessage());
    http_response_code(500);
    die('Une erreur est survenue lors du chargement de cet incident.');
}

// Traitement de la modification du statut
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $peutModifier) {

    $csrf = $_POST['csrf_token'] ?? '';

    if (
        empty($_SESSION['csrf_incident_details']) ||
        !hash_equals($_SESSION['csrf_incident_details'], $csrf)
    ) {
        $messageErreur = 'Votre session a expiré. Veuillez actualiser la page.';
    } else {

        $nouveauStatut = $_POST['statut'] ?? '';
        $nouvelleSolution = trim($_POST['solution'] ?? '');

        $statutsAutorises = [
            'Signale',
            'En_cours',
            'Resolu',
            'Cloture'
        ];

        if (!in_array($nouveauStatut, $statutsAutorises, true)) {
            $messageErreur = 'Le statut sélectionné est invalide.';

        } elseif (mb_strlen($nouvelleSolution, 'UTF-8') > 5000) {
            $messageErreur = 'La solution ne doit pas dépasser 5 000 caractères.';

        } elseif (
            in_array($nouveauStatut, ['Resolu', 'Cloture'], true)
            && $nouvelleSolution === ''
        ) {
            $messageErreur = 'Veuillez renseigner la solution avant de résoudre ou clôturer cet incident.';

        } else {

            $dateResolution = in_array(
                $nouveauStatut,
                ['Resolu', 'Cloture'],
                true
            ) ? date('Y-m-d H:i:s') : null;

            try {
                $stmt = $pdo->prepare("
                    UPDATE incident
                    SET
                        statut = :statut,
                        solution = :solution,
                        date_resolution = :date_resolution
                    WHERE id_incident = :id
                ");

                $stmt->execute([
                    'statut' => $nouveauStatut,
                    'solution' => $nouvelleSolution !== ''
                        ? $nouvelleSolution
                        : null,
                    'date_resolution' => $dateResolution,
                    'id' => $id
                ]);

                $_SESSION['csrf_incident_details'] =
                    bin2hex(random_bytes(32));

                header('Location: details.php?id=' . $id . '&success=modifie');
                exit;

            } catch (PDOException $e) {
                error_log('Erreur modification incident : ' . $e->getMessage());
                $messageErreur = 'Impossible de modifier cet incident pour le moment.';
            }
        }
    }
}

// Rechargement des données après une éventuelle modification
try {
    $stmt = $pdo->prepare("
        SELECT
            i.id_incident,
            i.type_incident,
            i.priorite,
            i.description,
            i.statut,
            i.date_signalement,
            i.date_resolution,
            i.solution,
            s.nom_service,
            s.localisation,
            s.numero_bureau,
            m.type_materiel,
            m.marque,
            m.modele,
            m.numero_inventaire,
            m.numero_serie,
            u.nom_utilisateur,
            u.prenom_utilisateur,
            u.email_utilisateur
        FROM incident i
        LEFT JOIN service s ON i.id_service = s.id_service
        LEFT JOIN materiel m ON i.id_materiel = m.id_materiel
        LEFT JOIN utilisateur u ON i.id_utilisateur = u.id_utilisateur
        WHERE i.id_incident = :id
        LIMIT 1
    ");

    $stmt->execute(['id' => $id]);
    $incident = $stmt->fetch();

    if (!$incident) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

    $stmtInterventions->execute(['id' => $id]);
    $interventions = $stmtInterventions->fetchAll();

} catch (PDOException $e) {
    error_log('Erreur rechargement incident : ' . $e->getMessage());
    http_response_code(500);
    die('Une erreur est survenue lors du chargement de cet incident.');
}

// Messages
if (isset($_GET['success']) && $_GET['success'] === 'modifie') {
    $messageSucces = 'Les informations de l’incident ont été mises à jour.';
}

// Libellés
$domaines = [
    'Poste_de_travail' => 'Poste de travail',
    'Imprimante' => 'Imprimante',
    'Reseau' => 'Réseau',
    'Electrique' => 'Électrique',
    'Securite' => 'Sécurité',
    'Autre' => 'Autre'
];

$statuts = [
    'Signale' => 'Signalé',
    'En_cours' => 'En cours',
    'Resolu' => 'Résolu',
    'Cloture' => 'Clôturé'
];

function classePriorite($priorite) {
    return match ($priorite) {
        'Basse' => 'bg-success',
        'Moyenne' => 'bg-info text-dark',
        'Haute' => 'bg-warning text-dark',
        'Critique' => 'bg-danger',
        default => 'bg-secondary'
    };
}

function classeStatut($statut) {
    return match ($statut) {
        'Signale' => 'bg-secondary',
        'En_cours' => 'bg-warning text-dark',
        'Resolu' => 'bg-success',
        'Cloture' => 'bg-dark',
        default => 'bg-secondary'
    };
}

function dateFr($date) {
    if (empty($date)) {
        return 'Non renseignée';
    }

    return date('d/m/Y à H:i', strtotime($date));
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Détails de l'incident #<?= e($incident['id_incident']) ?></title>

    <link rel="stylesheet" href="../../assets/bootstrap/css/bootstrap.min.css">
</head>

<body class="bg-light">

<div class="container-fluid py-4 px-3 px-md-4">

    <!-- En-tête -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

        <div>
            <h3 class="mb-1">
                Incident #<?= e($incident['id_incident']) ?>
            </h3>

            <span class="text-muted">
                <?= e($domaines[$incident['type_incident']] ?? $incident['type_incident']) ?>
            </span>
        </div>

        <div class="d-flex gap-2 flex-wrap">
            <a href="liste.php" class="btn btn-outline-secondary">
                Retour à la liste
            </a>

            <?php if ($peutModifier): ?>
                <a href="modifier.php?id=<?= (int)$incident['id_incident'] ?>"
                   class="btn btn-primary">
                    Modifier l'incident
                </a>
            <?php endif; ?>
        </div>

    </div>

    <!-- Messages -->
    <?php if ($messageSucces): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <?= e($messageSucces) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($messageErreur): ?>
        <div class="alert alert-danger">
            <?= e($messageErreur) ?>
        </div>
    <?php endif; ?>

    <!-- Contenu principal -->
    <div class="row g-4">

        <!-- Colonne gauche -->
        <div class="col-lg-8">

            <!-- Description -->
            <div class="card border-0 shadow-sm mb-4">

                <div class="card-header bg-white py-3">
                    <h5 class="mb-0">Description de l'incident</h5>
                </div>

                <div class="card-body">

                    <p class="mb-0" style="white-space: pre-line;">
                        <?= e($incident['description']) ?>
                    </p>

                </div>
            </div>

            <!-- Solution actuelle -->
            <?php if (!empty($incident['solution'])): ?>
                <div class="card border-0 shadow-sm mb-4">

                    <div class="card-header bg-white py-3">
                        <h5 class="mb-0">Solution enregistrée</h5>
                    </div>

                    <div class="card-body">
                        <p class="mb-0" style="white-space: pre-line;">
                            <?= e($incident['solution']) ?>
                        </p>
                    </div>

                </div>
            <?php endif; ?>

            <!-- Historique des interventions -->
            <div class="card border-0 shadow-sm mb-4">

                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Historique des interventions</h5>

                    <span class="badge bg-secondary">
                        <?= count($interventions) ?>
                    </span>
                </div>

                <div class="card-body">

                    <?php if (empty($interventions)): ?>

                        <p class="text-muted mb-0">
                            Aucune intervention n'est encore associée à cet incident.
                        </p>

                    <?php else: ?>

                        <?php foreach ($interventions as $intervention): ?>

                            <div class="border rounded p-3 mb-3">

                                <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">

                                    <strong>
                                        <?= e($intervention['type_intervention']) ?>
                                    </strong>

                                    <span class="badge <?= $intervention['statut'] === 'Termine' ? 'bg-success' : ($intervention['statut'] === 'En_cours' ? 'bg-warning text-dark' : 'bg-secondary') ?>">
                                        <?= e($intervention['statut']) ?>
                                    </span>

                                </div>

                                <p class="mb-2">
                                    <?= nl2br(e($intervention['description'])) ?>
                                </p>

                                <?php if (!empty($intervention['diagnostic'])): ?>
                                    <div class="mb-2">
                                        <strong>Diagnostic :</strong>
                                        <p class="mb-0">
                                            <?= nl2br(e($intervention['diagnostic'])) ?>
                                        </p>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($intervention['solution'])): ?>
                                    <div class="mb-2">
                                        <strong>Solution :</strong>
                                        <p class="mb-0">
                                            <?= nl2br(e($intervention['solution'])) ?>
                                        </p>
                                    </div>
                                <?php endif; ?>

                                <hr>

                                <div class="d-flex flex-wrap justify-content-between gap-2 text-muted small">

                                    <span>
                                        Technicien :
                                        <?= e(trim(($intervention['prenom_utilisateur'] ?? '') . ' ' . ($intervention['nom_utilisateur'] ?? 'Non renseigné'))) ?>
                                    </span>

                                    <span>
                                        Début : <?= e(dateFr($intervention['date_intervention'])) ?>
                                    </span>

                                    <?php if (!empty($intervention['date_fin'])): ?>
                                        <span>
                                            Fin : <?= e(dateFr($intervention['date_fin'])) ?>
                                        </span>
                                    <?php endif; ?>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>
            </div>

            <!-- Modification du statut -->
            <?php if ($peutModifier): ?>

                <div class="card border-0 shadow-sm mb-4">

                    <div class="card-header bg-white py-3">
                        <h5 class="mb-0">Gestion de l'incident</h5>
                    </div>

                    <div class="card-body">

                        <form method="POST" action="details.php?id=<?= (int)$incident['id_incident'] ?>">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?= e($_SESSION['csrf_incident_details']) ?>">

                            <div class="mb-3">
                                <label for="statut" class="form-label">
                                    Statut de l'incident
                                </label>

                                <select name="statut" id="statut" class="form-select" required>

                                    <?php foreach ($statuts as $valeur => $libelle): ?>

                                        <option value="<?= e($valeur) ?>"
                                            <?= $incident['statut'] === $valeur ? 'selected' : '' ?>>
                                            <?= e($libelle) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <div class="mb-3">
                                <label for="solution" class="form-label">
                                    Solution apportée
                                </label>

                                <textarea
                                    name="solution"
                                    id="solution"
                                    class="form-control"
                                    rows="4"
                                    maxlength="5000"
                                    placeholder="Décrivez la solution apportée..."><?= e($incident['solution']) ?></textarea>

                                <div class="form-text">
                                    Une solution est obligatoire pour les statuts Résolu et Clôturé.
                                    Maximum : 5 000 caractères.
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary">
                                Enregistrer les modifications
                            </button>

                        </form>

                    </div>
                </div>

            <?php else: ?>

                <div class="alert alert-info">
                    Vous pouvez consulter cet incident et suivre son évolution.
                    Seuls les administrateurs et les techniciens peuvent modifier son statut.
                </div>

            <?php endif; ?>

        </div>

        <!-- Colonne droite -->
        <div class="col-lg-4">

            <!-- Informations générales -->
            <div class="card border-0 shadow-sm mb-4">

                <div class="card-header bg-white py-3">
                    <h5 class="mb-0">Informations générales</h5>
                </div>

                <div class="card-body">

                    <div class="mb-3">
                        <small class="text-muted d-block">Statut</small>

                        <span class="badge <?= classeStatut($incident['statut']) ?>">
                            <?= e($statuts[$incident['statut']] ?? $incident['statut']) ?>
                        </span>
                    </div>

                    <div class="mb-3">
                        <small class="text-muted d-block">Priorité</small>

                        <span class="badge <?= classePriorite($incident['priorite']) ?>">
                            <?= e($incident['priorite']) ?>
                        </span>
                    </div>

                    <div class="mb-3">
                        <small class="text-muted d-block">Date de signalement</small>
                        <strong><?= e(dateFr($incident['date_signalement'])) ?></strong>
                    </div>

                    <div>
                        <small class="text-muted d-block">Date de résolution</small>
                        <strong><?= e(dateFr($incident['date_resolution'])) ?></strong>
                    </div>

                </div>
            </div>

            <!-- Service concerné -->
            <div class="card border-0 shadow-sm mb-4">

                <div class="card-header bg-white py-3">
                    <h5 class="mb-0">Service concerné</h5>
                </div>

                <div class="card-body">

                    <div class="mb-2">
                        <small class="text-muted d-block">Nom du service</small>
                        <strong><?= e($incident['nom_service'] ?? 'Non renseigné') ?></strong>
                    </div>

                    <div class="mb-2">
                        <small class="text-muted d-block">Localisation</small>
                        <?= e($incident['localisation'] ?? 'Non renseignée') ?>
                    </div>

                    <div>
                        <small class="text-muted d-block">Numéro de bureau</small>
                        <?= e($incident['numero_bureau'] ?? 'Non renseigné') ?>
                    </div>

                </div>
            </div>

            <!-- Matériel concerné -->
            <div class="card border-0 shadow-sm mb-4">

                <div class="card-header bg-white py-3">
                    <h5 class="mb-0">Matériel concerné</h5>
                </div>

                <div class="card-body">

                    <?php if (!empty($incident['id_materiel'])): ?>

                        <div class="mb-2">
                            <small class="text-muted d-block">Type</small>
                            <strong><?= e($incident['type_materiel']) ?></strong>
                        </div>

                        <div class="mb-2">
                            <small class="text-muted d-block">Marque</small>
                            <?= e($incident['marque'] ?? 'Non renseignée') ?>
                        </div>

                        <div class="mb-2">
                            <small class="text-muted d-block">Modèle</small>
                            <?= e($incident['modele'] ?? 'Non renseigné') ?>
                        </div>

                        <div class="mb-2">
                            <small class="text-muted d-block">Numéro d'inventaire</small>
                            <?= e($incident['numero_inventaire'] ?? 'Non renseigné') ?>
                        </div>

                        <div>
                            <small class="text-muted d-block">Numéro de série</small>
                            <?= e($incident['numero_serie'] ?? 'Non renseigné') ?>
                        </div>

                    <?php else: ?>

                        <p class="text-muted mb-0">
                            Aucun matériel spécifique associé à cet incident.
                        </p>

                    <?php endif; ?>

                </div>
            </div>

            <!-- Déclarant -->
            <div class="card border-0 shadow-sm mb-4">

                <div class="card-header bg-white py-3">
                    <h5 class="mb-0">Déclarant</h5>
                </div>

                <div class="card-body">

                    <div class="mb-2">
                        <small class="text-muted d-block">Nom complet</small>

                        <strong>
                            <?= e(trim(($incident['prenom_utilisateur'] ?? '') . ' ' . ($incident['nom_utilisateur'] ?? ''))) ?: 'Non renseigné' ?>
                        </strong>
                    </div>

                    <div>
                        <small class="text-muted d-block">Adresse e-mail</small>
                        <?= e($incident['email_utilisateur'] ?? 'Non renseignée') ?>
                    </div>

                </div>
            </div>

        </div>
    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>