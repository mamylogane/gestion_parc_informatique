<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien']);

date_default_timezone_set('Indian/Antananarivo');

// --------------------------------------------------
// FONCTIONS
// --------------------------------------------------

function e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function postString($key, $default = '') {
    return isset($_POST[$key]) && is_string($_POST[$key])
        ? trim($_POST[$key])
        : $default;
}

function dateValide($value) {
    if ($value === '') {
        return false;
    }

    $date = DateTime::createFromFormat('!Y-m-d\TH:i', $value);
    $errors = DateTime::getLastErrors();

    if (
        !$date ||
        ($errors !== false &&
        ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) ||
        $date->format('Y-m-d\TH:i') !== $value
    ) {
        return false;
    }

    return $date;
}

function referenceExiste($pdo, $sql, $id, $params = []) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge([$id], $params));
    return (bool) $stmt->fetchColumn();
}

// --------------------------------------------------
// CONFIGURATION
// --------------------------------------------------

$types = ['Corrective', 'Preventive'];
$statuts = ['Planifie', 'En_cours', 'Termine'];

// CORRECTION : Conforme à l'ENUM SQL de la table `intervention`
$priorites = ['Basse', 'Moyenne', 'Haute', 'Critique'];

$erreurs = [];

// Jeton CSRF
if (empty($_SESSION['csrf_intervention_ajout'])) {
    $_SESSION['csrf_intervention_ajout'] = bin2hex(random_bytes(32));
}

// --------------------------------------------------
// CHARGEMENT DES DONNEES
// --------------------------------------------------

$services = $pdo->query("
    SELECT id_service, nom_service, numero_bureau
    FROM service
    ORDER BY numero_bureau ASC
")->fetchAll();

$materiels = $pdo->query("
    SELECT id_materiel, type_materiel, marque, modele
    FROM materiel
    ORDER BY type_materiel ASC
")->fetchAll();

$utilisateurs = $pdo->query("
    SELECT id_utilisateur, nom_utilisateur, prenom_utilisateur, role
    FROM utilisateur
    WHERE role IN ('Admin', 'Technicien')
    ORDER BY nom_utilisateur ASC
")->fetchAll();

$incidents = $pdo->query("
    SELECT i.id_incident, i.type_incident, s.nom_service
    FROM incident i
    LEFT JOIN service s ON i.id_service = s.id_service
    WHERE i.statut IN ('Signale', 'En_cours')
    ORDER BY i.date_signalement DESC
")->fetchAll();

// --------------------------------------------------
// VALEURS PAR DEFAUT
// --------------------------------------------------

$type = 'Corrective';
$statut = 'En_cours';
$priorite = 'Moyenne'; // Conforme au DEFAULT SQL

$id_service = '';
$id_materiel = '';
$id_utilisateur = (string) $_SESSION['user_id'];
$id_incident = '';

$description = '';
$diagnostic = '';
$solution = '';

$date_intervention = date('Y-m-d\TH:i');
$date_fin = '';

// --------------------------------------------------
// TRAITEMENT DU FORMULAIRE
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $type = postString('type_intervention');
    $statut = postString('statut');
    $priorite = postString('priorite');

    $id_service = postString('id_service');
    $id_materiel = postString('id_materiel');
    $id_utilisateur = postString('id_utilisateur');
    $id_incident = postString('id_incident');

    $description = postString('description');
    $diagnostic = postString('diagnostic');
    $solution = postString('solution');

    $date_intervention = postString('date_intervention');
    $date_fin = postString('date_fin');

    // CSRF
    $token = postString('csrf_token');

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_intervention_ajout'], $token)
    ) {
        $erreurs[] = "Jeton de sécurité invalide. Rechargez la page.";
    }

    // Vérification des listes autorisées
    if (!in_array($type, $types, true)) {
        $erreurs[] = "Type d'intervention invalide.";
    }

    if (!in_array($statut, $statuts, true)) {
        $erreurs[] = "Statut invalide.";
    }

    if (!in_array($priorite, $priorites, true)) {
        $erreurs[] = "Priorité invalide.";
    }

    // Vérification des identifiants
    $id_service_int = filter_var($id_service, FILTER_VALIDATE_INT);
    $id_utilisateur_int = filter_var($id_utilisateur, FILTER_VALIDATE_INT);

    $id_materiel_int = null;
    $id_incident_int = null;

    if ($id_service_int === false || $id_service_int < 1) {
        $erreurs[] = "Veuillez sélectionner un service valide.";
    }

    if ($id_utilisateur_int === false || $id_utilisateur_int < 1) {
        $erreurs[] = "Veuillez sélectionner un technicien valide.";
    }

    if ($id_materiel !== '') {
        $id_materiel_int = filter_var($id_materiel, FILTER_VALIDATE_INT);

        if ($id_materiel_int === false || $id_materiel_int < 1) {
            $erreurs[] = "Matériel sélectionné invalide.";
        }
    }

    if ($id_incident !== '') {
        $id_incident_int = filter_var($id_incident, FILTER_VALIDATE_INT);

        if ($id_incident_int === false || $id_incident_int < 1) {
            $erreurs[] = "Incident sélectionné invalide.";
        }
    }

    // Vérification de la description
    if ($description === '') {
        $erreurs[] = "La description est obligatoire.";
    } elseif (mb_strlen($description, 'UTF-8') > 5000) {
        $erreurs[] = "La description ne doit pas dépasser 5000 caractères.";
    }

    if (mb_strlen($diagnostic, 'UTF-8') > 5000) {
        $erreurs[] = "Le diagnostic ne doit pas dépasser 5000 caractères.";
    }

    if (mb_strlen($solution, 'UTF-8') > 5000) {
        $erreurs[] = "La solution ne doit pas dépasser 5000 caractères.";
    }

   // --------------------------------------------------
    // VERIFICATION DES DATES
// --------------------------------------------------

    $dateDebut = dateValide($date_intervention);
    $dateFin = null;

        if (!$dateDebut) {
            $erreurs[] = "La date de début est invalide.";
        }

    // Une intervention en cours ne doit pas avoir de date de fin
        if ($statut === 'En_cours' && $date_fin !== '') {
            $erreurs[] = "Une intervention en cours ne peut pas avoir de date de fin.";
        }

    // Vérification de la date de fin si elle est renseignée
        if ($date_fin !== '' && $statut !== 'En_cours') {

            $dateFin = dateValide($date_fin);

        if (!$dateFin) {
                $erreurs[] = "La date de fin est invalide.";
            } elseif ($dateDebut && $dateFin < $dateDebut) {
                $erreurs[] = "La date de fin ne peut pas être antérieure à la date de début.";
            }
        }

    // Date de fin obligatoire pour une intervention terminée
        if ($statut === 'Termine' && !$dateFin) {
            $erreurs[] = "La date de fin est obligatoire pour une intervention terminée.";
        }

    // Vérification de l'existence des références (Intégrité proactive)
    if (
        !$erreurs &&
        !referenceExiste(
            $pdo,
            "SELECT id_service FROM service WHERE id_service = ?",
            $id_service_int
        )
    ) {
        $erreurs[] = "Le service sélectionné n'existe pas.";
    }

    if (
        !$erreurs &&
        !referenceExiste(
            $pdo,
            "SELECT id_utilisateur FROM utilisateur
             WHERE id_utilisateur = ? AND role IN ('Admin', 'Technicien')",
            $id_utilisateur_int
        )
    ) {
        $erreurs[] = "Le technicien sélectionné n'existe pas ou n'a pas les droits nécessaires.";
    }

    if (
        !$erreurs &&
        $id_materiel_int !== null &&
        !referenceExiste(
            $pdo,
            "SELECT id_materiel FROM materiel WHERE id_materiel = ?",
            $id_materiel_int
        )
    ) {
        $erreurs[] = "Le matériel sélectionné n'existe pas.";
    }

    if (
        !$erreurs &&
        $id_incident_int !== null &&
        !referenceExiste(
            $pdo,
            "SELECT id_incident FROM incident
             WHERE id_incident = ? AND statut IN ('Signale', 'En_cours')",
            $id_incident_int
        )
    ) {
        $erreurs[] = "L'incident sélectionné n'existe plus ou n'est plus ouvert.";
    }

    // --------------------------------------------------
    // INSERTION
    // --------------------------------------------------

    if (!$erreurs) {
        try {

            $sql = "
                INSERT INTO intervention (
                    id_materiel,
                    id_utilisateur,
                    date_intervention,
                    description,
                    statut,
                    type_intervention,
                    id_service,
                    id_incident,
                    priorite,
                    date_fin,
                    diagnostic,
                    solution
                ) VALUES (
                    :materiel,
                    :utilisateur,
                    :date_intervention,
                    :description,
                    :statut,
                    :type,
                    :service,
                    :incident,
                    :priorite,
                    :date_fin,
                    :diagnostic,
                    :solution
                )
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                ':materiel' => $id_materiel_int,
                ':utilisateur' => $id_utilisateur_int,
                ':date_intervention' => $dateDebut->format('Y-m-d H:i:s'),
                ':description' => $description,
                ':statut' => $statut,
                ':type' => $type,
                ':service' => $id_service_int,
                ':incident' => $id_incident_int,
                ':priorite' => $priorite,
                ':date_fin' => $dateFin ? $dateFin->format('Y-m-d H:i:s') : null,
                ':diagnostic' => $diagnostic !== '' ? $diagnostic : null,
                ':solution' => $solution !== '' ? $solution : null
            ]);

            header('Location: liste.php?success=ajoute');
            exit;

        } catch (PDOException $ex) {
            error_log("Erreur ajout intervention : " . $ex->getMessage());
            $erreurs[] = "Une erreur est survenue lors de l'enregistrement.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajouter une intervention - DSIC</title>
    <link rel="stylesheet" href="../../assets/bootstrap/css/bootstrap.min.css">
</head>

<body class="bg-light">

<div class="container py-4">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="mb-1">Nouvelle intervention</h3>
            <p class="text-muted mb-0">Enregistrer une opération de maintenance</p>
        </div>
        <a href="liste.php" class="btn btn-outline-secondary">Retour</a>
    </div>

    <?php if ($erreurs): ?>
        <div class="alert alert-danger">
            <strong>Veuillez corriger les erreurs suivantes :</strong>
            <ul class="mb-0 mt-2">
                <?php foreach ($erreurs as $erreur): ?>
                    <li><?= e($erreur) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-4">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_intervention_ajout']) ?>">

                <div class="row g-3">
                    <!-- TYPE -->
                    <div class="col-md-6">
                        <label class="form-label">Type d'intervention *</label>
                        <select name="type_intervention" class="form-select" required>
                            <option value="Corrective" <?= $type === 'Corrective' ? 'selected' : '' ?>>Corrective</option>
                            <option value="Preventive" <?= $type === 'Preventive' ? 'selected' : '' ?>>Préventive</option>
                        </select>
                    </div>

                    <!-- STATUT -->
                    <div class="col-md-6">
                        <label class="form-label">Statut *</label>
                        <select name="statut" id="statut" class="form-select" required>
                            <option value="Planifie" <?= $statut === 'Planifie' ? 'selected' : '' ?>>Planifiée</option>
                            <option value="En_cours" <?= $statut === 'En_cours' ? 'selected' : '' ?>>En cours</option>
                            <option value="Termine" <?= $statut === 'Termine' ? 'selected' : '' ?>>Terminée</option>
                        </select>
                    </div>

                    <!-- SERVICE -->
                    <div class="col-md-6">
                        <label class="form-label">Service concerné *</label>
                        <select name="id_service" class="form-select" required>
                            <option value="">Sélectionner un service</option>
                            <?php foreach ($services as $service): ?>
                                <option value="<?= e($service['id_service']) ?>"
                                    <?= (string)$id_service === (string)$service['id_service'] ? 'selected' : '' ?>>
                                    <?= e($service['nom_service']) ?>
                                    <?php if (!empty($service['numero_bureau'])): ?>
                                        - Bureau <?= e($service['numero_bureau']) ?>
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- MATERIEL -->
                    <div class="col-md-6">
                        <label class="form-label">Matériel concerné</label>
                        <select name="id_materiel" class="form-select">
                            <option value="">Aucun matériel sélectionné</option>
                            <?php foreach ($materiels as $materiel): ?>
                                <option value="<?= e($materiel['id_materiel']) ?>"
                                    <?= (string)$id_materiel === (string)$materiel['id_materiel'] ? 'selected' : '' ?>>
                                    <?= e($materiel['type_materiel']) ?> - <?= e($materiel['marque']) ?> <?= e($materiel['modele']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- INCIDENT -->
                    <div class="col-md-6">
                        <label class="form-label">Incident associé</label>
                        <select name="id_incident" class="form-select">
                            <option value="">Aucun incident associé</option>
                            <?php foreach ($incidents as $incident): ?>
                                <option value="<?= e($incident['id_incident']) ?>"
                                    <?= (string)$id_incident === (string)$incident['id_incident'] ? 'selected' : '' ?>>
                                    #<?= e($incident['id_incident']) ?> - <?= e($incident['type_incident']) ?>
                                    <?= !empty($incident['nom_service']) ? '- ' . e($incident['nom_service']) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Seuls les incidents signalés ou en cours sont affichés.</small>
                    </div>

                    <!-- TECHNICIEN -->
                    <div class="col-md-6">
                        <label class="form-label">Technicien responsable *</label>
                        <select name="id_utilisateur" class="form-select" required>
                            <option value="">Sélectionner un technicien</option>
                            <?php foreach ($utilisateurs as $utilisateur): ?>
                                <option value="<?= e($utilisateur['id_utilisateur']) ?>"
                                    <?= (string)$id_utilisateur === (string)$utilisateur['id_utilisateur'] ? 'selected' : '' ?>>
                                    <?= e($utilisateur['prenom_utilisateur']) ?> <?= e($utilisateur['nom_utilisateur']) ?> (<?= e($utilisateur['role']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- PRIORITE -->
                    <div class="col-md-6">
                        <label class="form-label">Priorité *</label>
                        <select name="priorite" class="form-select" required>
                            <?php foreach ($priorites as $p): ?>
                                <option value="<?= e($p) ?>" <?= $priorite === $p ? 'selected' : '' ?>>
                                    <?= e($p) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- DATE DEBUT -->
                    <div class="col-md-6">
                        <label class="form-label">Date de début *</label>
                        <input type="datetime-local" name="date_intervention" id="date_intervention"
                               class="form-control" value="<?= e($date_intervention) ?>" required>
                    </div>

                    <!-- DATE FIN -->
                    <div class="col-md-6">
                        <label class="form-label">Date de fin</label>
                        <input type="datetime-local" name="date_fin" id="date_fin"
                               class="form-control" value="<?= e($date_fin) ?>">
                        <small class="text-muted">Obligatoire si l'intervention est terminée.</small>
                    </div>

                    <!-- DESCRIPTION -->
                    <div class="col-12">
                        <label class="form-label">Description de l'intervention *</label>
                        <textarea name="description" class="form-control" rows="3" maxlength="5000" required><?= e($description) ?></textarea>
                    </div>

                    <!-- DIAGNOSTIC -->
                    <div class="col-12">
                        <label class="form-label">Diagnostic</label>
                        <textarea name="diagnostic" class="form-control" rows="3" maxlength="5000"><?= e($diagnostic) ?></textarea>
                    </div>

                    <!-- SOLUTION -->
                    <div class="col-12">
                        <label class="form-label">Solution apportée</label>
                        <textarea name="solution" class="form-control" rows="3" maxlength="5000"><?= e($solution) ?></textarea>
                    </div>
                </div>

                <hr class="my-4">

                <div class="d-flex justify-content-end gap-2">
                    <a href="liste.php" class="btn btn-light border">Annuler</a>
                    <button type="submit" class="btn btn-primary">Enregistrer l'intervention</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>
<script>
const statut = document.getElementById('statut');
const dateFin = document.getElementById('date_fin');
const dateDebut = document.getElementById('date_intervention');

function gererDateFin() {

    if (statut.value === 'Termine') {

        dateFin.disabled = false;
        dateFin.required = true;

        if (!dateFin.value && dateDebut.value) {
            dateFin.value = dateDebut.value;
        }

    } else if (statut.value === 'En_cours') {

        dateFin.value = '';
        dateFin.required = false;
        dateFin.disabled = true;

    } else {

        dateFin.disabled = false;
        dateFin.required = false;
    }
}

statut.addEventListener('change', gererDateFin);
gererDateFin();
</script>

</body>
</html>