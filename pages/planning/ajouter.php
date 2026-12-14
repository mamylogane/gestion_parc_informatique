
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien']);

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

function postString($k) {
    return isset($_POST[$k]) && is_string($_POST[$k])
        ? trim($_POST[$k])
        : '';
}

function dateValide($date, $obligatoire = false) {
    if ($date === '') {
        return !$obligatoire;
    }

    $d = DateTime::createFromFormat('!Y-m-d', $date);

    return $d !== false && $d->format('Y-m-d') === $date;
}

// --------------------------------------------------
// CONSTANTES
// --------------------------------------------------

$frequencesAutorisees = [
    'Mensuelle',
    'Trimestrielle',
    'Annuelle'
];

// --------------------------------------------------
// CSRF
// --------------------------------------------------

if (
    !isset($_SESSION['csrf_planning_ajout'])
    || !is_string($_SESSION['csrf_planning_ajout'])
) {
    $_SESSION['csrf_planning_ajout'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_planning_ajout'];

// --------------------------------------------------
// CHARGEMENT DES DONNEES
// --------------------------------------------------

$services = [];
$materiels = [];
$utilisateurs = [];

try {

    $services = $pdo->query("
        SELECT id_service, nom_service
        FROM service
        ORDER BY nom_service ASC
    ")->fetchAll();

    $materiels = $pdo->query("
        SELECT
            id_materiel,
            id_service,
            numero_inventaire,
            type_materiel,
            marque,
            modele
        FROM materiel
        ORDER BY numero_inventaire ASC, id_materiel DESC
    ")->fetchAll();

    $utilisateurs = $pdo->query("
        SELECT
            id_utilisateur,
            prenom_utilisateur,
            nom_utilisateur,
            role
        FROM utilisateur
        WHERE role IN ('Admin', 'Technicien')
        ORDER BY nom_utilisateur ASC, prenom_utilisateur ASC
    ")->fetchAll();

} catch (PDOException $ex) {

    error_log('Erreur chargement données planning : ' . $ex->getMessage());

    http_response_code(500);
    die('Impossible de charger les données nécessaires.');
}

// --------------------------------------------------
// VARIABLES DU FORMULAIRE
// --------------------------------------------------

$erreurs = [];

$idService = '';
$idMateriel = '';
$idUtilisateur = '';
$typeTache = '';
$frequence = 'Mensuelle';
$prochaineDate = date('Y-m-d');
$dateDerniere = '';
$observations = '';

// --------------------------------------------------
// TRAITEMENT DU FORMULAIRE
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idService = postString('id_service');
    $idMateriel = postString('id_materiel');
    $idUtilisateur = postString('id_utilisateur');
    $typeTache = postString('type_tache');
    $frequence = postString('frequence');
    $prochaineDate = postString('prochaine_date');
    $dateDerniere = postString('date_derniere');
    $observations = postString('observations');
    $token = postString('csrf_token');

    // --------------------------------------------------
    // 1. VERIFICATION CSRF
    // --------------------------------------------------

    if (
        $token === ''
        || !hash_equals($csrfToken, $token)
    ) {
        $erreurs[] = 'Jeton de sécurité invalide. Rechargez la page.';
    }

    // --------------------------------------------------
    // 2. VALIDATION DU TYPE DE TACHE
    // --------------------------------------------------

    if ($typeTache === '') {

        $erreurs[] = 'Le type de tâche est obligatoire.';

    } elseif (mb_strlen($typeTache, 'UTF-8') > 150) {

        $erreurs[] = 'Le type de tâche ne doit pas dépasser 150 caractères.';
    }

    // --------------------------------------------------
    // 3. VALIDATION DE LA FREQUENCE
    // --------------------------------------------------

    if (!in_array($frequence, $frequencesAutorisees, true)) {
        $erreurs[] = 'La fréquence sélectionnée est invalide.';
    }

    // --------------------------------------------------
    // 4. VALIDATION DES DATES
    // --------------------------------------------------

    if (!dateValide($prochaineDate, true)) {
        $erreurs[] = 'Veuillez saisir une prochaine date valide.';
    }

    if (!dateValide($dateDerniere)) {
        $erreurs[] = 'La date de dernière intervention est invalide.';
    }

    // --------------------------------------------------
    // 5. VALIDATION DES OBSERVATIONS
    // --------------------------------------------------

    if (mb_strlen($observations, 'UTF-8') > 65535) {
        $erreurs[] = 'Les observations sont trop longues.';
    }

    // --------------------------------------------------
    // 6. VALIDATION DU SERVICE
    // --------------------------------------------------

    $idServiceInt = filter_var(
        $idService,
        FILTER_VALIDATE_INT
    );

    if (!$idServiceInt || $idServiceInt < 1) {

        $erreurs[] = 'Veuillez sélectionner un service.';

    } else {

        $stmt = $pdo->prepare("
            SELECT id_service
            FROM service
            WHERE id_service = :id
        ");

        $stmt->execute([':id' => $idServiceInt]);

        if (!$stmt->fetch()) {
            $erreurs[] = 'Le service sélectionné n’existe plus.';
        }
    }

    // --------------------------------------------------
    // 7. VALIDATION DU MATERIEL
    // --------------------------------------------------

    $idMaterielInt = null;

    if ($idMateriel !== '') {

        $idMaterielInt = filter_var(
            $idMateriel,
            FILTER_VALIDATE_INT
        );

        if (!$idMaterielInt || $idMaterielInt < 1) {

            $erreurs[] = 'Le matériel sélectionné est invalide.';

        } else {

            $stmt = $pdo->prepare("
                SELECT id_materiel, id_service
                FROM materiel
                WHERE id_materiel = :id
            ");

            $stmt->execute([':id' => $idMaterielInt]);

            $materielExiste = $stmt->fetch();

            if (!$materielExiste) {

                $erreurs[] = 'Le matériel sélectionné n’existe plus.';

            } elseif (
                $materielExiste['id_service'] !== null
                && (int)$materielExiste['id_service'] !== (int)$idServiceInt
            ) {

                $erreurs[] = 'Le matériel ne correspond pas au service sélectionné.';
            }
        }
    }

    // --------------------------------------------------
    // 8. VALIDATION DU RESPONSABLE
    // --------------------------------------------------

    $idUtilisateurInt = null;

    if ($idUtilisateur !== '') {

        $idUtilisateurInt = filter_var(
            $idUtilisateur,
            FILTER_VALIDATE_INT
        );

        if (!$idUtilisateurInt || $idUtilisateurInt < 1) {

            $erreurs[] = 'Le responsable sélectionné est invalide.';

        } else {

            $stmt = $pdo->prepare("
                SELECT id_utilisateur
                FROM utilisateur
                WHERE id_utilisateur = :id
                AND role IN ('Admin', 'Technicien')
            ");

            $stmt->execute([':id' => $idUtilisateurInt]);

            if (!$stmt->fetch()) {
                $erreurs[] = 'Le responsable sélectionné est invalide.';
            }
        }
    }

    // --------------------------------------------------
    // 9. INSERTION
    // --------------------------------------------------

    if (empty($erreurs)) {

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO planning_maintenance (
                    id_service,
                    id_materiel,
                    id_utilisateur,
                    type_tache,
                    frequence,
                    prochaine_date,
                    date_derniere,
                    statut,
                    observations
                ) VALUES (
                    :id_service,
                    :id_materiel,
                    :id_utilisateur,
                    :type_tache,
                    :frequence,
                    :prochaine_date,
                    :date_derniere,
                    'Planifie',
                    :observations
                )
            ");

            $stmt->execute([
                ':id_service' => $idServiceInt,
                ':id_materiel' => $idMaterielInt,
                ':id_utilisateur' => $idUtilisateurInt,
                ':type_tache' => $typeTache,
                ':frequence' => $frequence,
                ':prochaine_date' => $prochaineDate,
                ':date_derniere' => $dateDerniere !== ''
                    ? $dateDerniere
                    : null,
                ':observations' => $observations !== ''
                    ? $observations
                    : null
            ]);

            $pdo->commit();

            // Renouvellement du token CSRF

            $_SESSION['csrf_planning_ajout'] = bin2hex(random_bytes(32));

            header('Location: liste.php?success=ajoute');
            exit;

        } catch (PDOException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Erreur ajout planning : ' . $ex->getMessage());

            $erreurs[] = 'Une erreur est survenue lors de l’enregistrement.';
        }
    }
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Ajouter une tâche de maintenance - DSIC</title>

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

        .form-label {
            font-weight: 600;
            color: #344054;
        }

        .required {
            color: #dc3545;
        }

        .section-title {
            font-size: 16px;
            font-weight: 700;
            color: #344767;
            border-bottom: 1px solid #e9ecef;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
    </style>

</head>

<body>

<div class="container py-4" style="max-width: 900px;">

    <!-- EN-TETE -->

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h3 class="fw-bold mb-1">
                Nouvelle tâche de maintenance
            </h3>

            <p class="text-muted mb-0">
                Planifier une opération de maintenance préventive ou corrective.
            </p>
        </div>

        <a href="liste.php" class="btn btn-outline-secondary">
            ← Retour à la liste
        </a>

    </div>

    <!-- ERREURS -->

    <?php if (!empty($erreurs)): ?>

        <div class="alert alert-danger alert-dismissible fade show">

            <strong>Veuillez corriger les erreurs :</strong>

            <ul class="mb-0 mt-2">

                <?php foreach ($erreurs as $err): ?>

                    <li><?= e($err) ?></li>

                <?php endforeach; ?>

            </ul>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Fermer"
            ></button>

        </div>

    <?php endif; ?>

    <!-- FORMULAIRE -->

    <div class="card">

        <div class="card-body p-4">

            <form method="POST" action="ajouter.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($csrfToken) ?>"
                >

                <!-- INFORMATIONS GENERALES -->

                <h5 class="section-title">
                    Informations générales
                </h5>

                <div class="row g-3">

                    <div class="col-12">

                        <label class="form-label">
                            Type de tâche <span class="required">*</span>
                        </label>

                        <input
                            type="text"
                            name="type_tache"
                            class="form-control"
                            value="<?= e($typeTache) ?>"
                            maxlength="150"
                            placeholder="Ex : Contrôle antivirus et mises à jour..."
                            required
                        >

                        <small class="text-muted">
                            Exemples : dépoussiérage, contrôle antivirus,
                            vérification du câblage...
                        </small>

                    </div>

                    <div class="col-md-6">

                        <label class="form-label">
                            Fréquence <span class="required">*</span>
                        </label>

                        <select
                            name="frequence"
                            class="form-select"
                            required
                        >

                            <?php foreach ($frequencesAutorisees as $f): ?>

                                <option
                                    value="<?= e($f) ?>"
                                    <?= $frequence === $f ? 'selected' : '' ?>
                                >
                                    <?= e($f) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-6">

                        <label class="form-label">
                            Prochaine date prévue <span class="required">*</span>
                        </label>

                        <input
                            type="date"
                            name="prochaine_date"
                            class="form-control"
                            value="<?= e($prochaineDate) ?>"
                            required
                        >

                    </div>

                    <div class="col-md-6">

                        <label class="form-label">
                            Date de dernière intervention
                        </label>

                        <input
                            type="date"
                            name="date_derniere"
                            class="form-control"
                            value="<?= e($dateDerniere) ?>"
                        >

                        <small class="text-muted">
                            Facultatif si aucune maintenance précédente n'est connue.
                        </small>

                    </div>

                </div>

                <!-- AFFECTATION -->

                <h5 class="section-title mt-4">
                    Affectation
                </h5>

                <div class="row g-3">

                    <div class="col-md-6">

                        <label class="form-label">
                            Service concerné <span class="required">*</span>
                        </label>

                        <select
                            name="id_service"
                            id="id_service"
                            class="form-select"
                            required
                        >

                            <option value="">
                                -- Sélectionner un service --
                            </option>

                            <?php foreach ($services as $s): ?>

                                <option
                                    value="<?= (int)$s['id_service'] ?>"
                                    <?= (string)$idService === (string)$s['id_service'] ? 'selected' : '' ?>
                                >
                                    <?= e($s['nom_service']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-6">

                        <label class="form-label">
                            Matériel concerné
                        </label>

                        <select
                            name="id_materiel"
                            id="id_materiel"
                            class="form-select"
                        >

                            <option value="">
                                -- Maintenance générale --
                            </option>

                            <?php foreach ($materiels as $m): ?>

                                <option
                                    value="<?= (int)$m['id_materiel'] ?>"
                                    data-service="<?= e($m['id_service'] ?? '') ?>"
                                    <?= (string)$idMateriel === (string)$m['id_materiel'] ? 'selected' : '' ?>
                                >
                                    <?= e($m['numero_inventaire'] ?: 'Sans numéro') ?>
                                    -
                                    <?= e($m['type_materiel']) ?>
                                    <?= e($m['marque']) ?>
                                    <?= e($m['modele']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                        <small class="text-muted">
                            Facultatif si la maintenance concerne tout un service.
                        </small>

                    </div>

                    <div class="col-md-6">

                        <label class="form-label">
                            Technicien responsable
                        </label>

                        <select
                            name="id_utilisateur"
                            class="form-select"
                        >

                            <option value="">
                                -- Non attribué --
                            </option>

                            <?php foreach ($utilisateurs as $u): ?>

                                <option
                                    value="<?= (int)$u['id_utilisateur'] ?>"
                                    <?= (string)$idUtilisateur === (string)$u['id_utilisateur'] ? 'selected' : '' ?>
                                >
                                    <?= e($u['prenom_utilisateur']) ?>
                                    <?= e($u['nom_utilisateur']) ?>
                                    (<?= e($u['role']) ?>)
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                </div>

                <!-- OBSERVATIONS -->

                <h5 class="section-title mt-4">
                    Observations
                </h5>

                <div class="mb-3">

                    <label class="form-label">
                        Description complémentaire
                    </label>

                    <textarea
                        name="observations"
                        class="form-control"
                        rows="4"
                        placeholder="Précisions sur la tâche à effectuer..."
                    ><?= e($observations) ?></textarea>

                </div>

                <!-- STATUT INITIAL -->

                <div class="alert alert-info">

                    <strong>Statut initial : Planifié</strong>

                    <br>

                    La tâche sera créée avec le statut Planifié.
                    Son statut pourra évoluer pendant le suivi de maintenance.

                </div>

                <!-- BOUTONS -->

                <hr class="my-4">

                <div class="d-flex justify-content-end gap-2">

                    <a href="liste.php" class="btn btn-light border">
                        Annuler
                    </a>

                    <button type="submit" class="btn btn-primary">
                        Enregistrer la tâche
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const serviceSelect = document.getElementById('id_service');
    const materielSelect = document.getElementById('id_materiel');

    function filtrerMateriels() {

        const serviceId = serviceSelect.value;
        const options = materielSelect.querySelectorAll('option');

        options.forEach(function (option) {

            if (option.value === '') {
                option.hidden = false;
                return;
            }

            const serviceMateriel = option.dataset.service;

            const compatible =
                serviceMateriel === ''
                || serviceMateriel === serviceId;

            option.hidden = !compatible;

            if (!compatible && option.selected) {
                materielSelect.value = '';
            }

        });
    }

    serviceSelect.addEventListener('change', filtrerMateriels);

    filtrerMateriels();

});
</script>

</body>
</html>