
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

function postString($k) {
    return isset($_POST[$k]) && is_string($_POST[$k]) ? trim($_POST[$k]) : '';
}

function dateValide($date, $obligatoire = false) {
    if ($date === '') return !$obligatoire;

    $d = DateTime::createFromFormat('!Y-m-d', $date);

    return $d !== false && $d->format('Y-m-d') === $date;
}

// --------------------------------------------------
// IDENTIFIANT
// --------------------------------------------------

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header('Location: liste.php?erreur=id_invalide');
    exit;
}

// --------------------------------------------------
// CONSTANTES
// --------------------------------------------------

$frequencesAutorisees = ['Mensuelle', 'Trimestrielle', 'Annuelle'];
$statutsAutorises = ['Planifie', 'En_cours', 'Termine', 'Suspendu'];

// --------------------------------------------------
// CHARGEMENT DES DONNÉES
// --------------------------------------------------

$planning = null;
$services = [];
$materiels = [];
$utilisateurs = [];

try {
    $stmt = $pdo->prepare("
        SELECT id_planning, id_service, id_materiel, id_utilisateur,
               type_tache, frequence, prochaine_date, date_derniere,
               statut, observations
        FROM planning_maintenance
        WHERE id_planning = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);
    $planning = $stmt->fetch();

    if (!$planning) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

    $services = $pdo->query("
        SELECT id_service, nom_service
        FROM service
        ORDER BY nom_service ASC
    ")->fetchAll();

    $materiels = $pdo->query("
        SELECT id_materiel, id_service, numero_inventaire,
               type_materiel, marque, modele
        FROM materiel
        ORDER BY numero_inventaire ASC
    ")->fetchAll();

    $utilisateurs = $pdo->query("
        SELECT id_utilisateur, prenom_utilisateur,
               nom_utilisateur, role
        FROM utilisateur
        WHERE role IN ('Admin', 'Technicien')
        ORDER BY nom_utilisateur ASC
    ")->fetchAll();

} catch (PDOException $ex) {
    error_log('Erreur chargement modif planning : ' . $ex->getMessage());
    http_response_code(500);
    die('Une erreur technique est survenue.');
}

// --------------------------------------------------
// CSRF
// --------------------------------------------------

if (
    empty($_SESSION['csrf_planning_modif']) ||
    !is_string($_SESSION['csrf_planning_modif'])
) {
    $_SESSION['csrf_planning_modif'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_planning_modif'];

// --------------------------------------------------
// VARIABLES DU FORMULAIRE
// --------------------------------------------------

$erreurs = [];

$idService = $planning['id_service'];
$idMateriel = $planning['id_materiel'] ?? '';
$idUtilisateur = $planning['id_utilisateur'] ?? '';
$typeTache = $planning['type_tache'];
$frequence = $planning['frequence'];
$prochaineDate = $planning['prochaine_date'];
$dateDerniere = $planning['date_derniere'] ?? '';
$statut = $planning['statut'];
$observations = $planning['observations'] ?? '';

// --------------------------------------------------
// TRAITEMENT DU FORMULAIRE
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idPost = filter_var($_POST['id_planning'] ?? null, FILTER_VALIDATE_INT);

    $idService = postString('id_service');
    $idMateriel = postString('id_materiel');
    $idUtilisateur = postString('id_utilisateur');
    $typeTache = postString('type_tache');
    $frequence = postString('frequence');
    $prochaineDate = postString('prochaine_date');
    $dateDerniere = postString('date_derniere');
    $statut = postString('statut');
    $observations = postString('observations');
    $token = postString('csrf_token');

    // Vérifications générales

    if ($idPost !== $id) {
        $erreurs[] = 'Identifiant invalide.';
    }

    if ($token === '' || !hash_equals($csrfToken, $token)) {
        $erreurs[] = 'Jeton de sécurité invalide.';
    }

    if ($typeTache === '') {
        $erreurs[] = 'Le type de tâche est obligatoire.';
    } elseif (mb_strlen($typeTache, 'UTF-8') > 150) {
        $erreurs[] = 'Le type de tâche ne doit pas dépasser 150 caractères.';
    }

    if (!in_array($frequence, $frequencesAutorisees, true)) {
        $erreurs[] = 'La fréquence sélectionnée est invalide.';
    }

    if (!in_array($statut, $statutsAutorises, true)) {
        $erreurs[] = 'Le statut sélectionné est invalide.';
    }

    if (!dateValide($prochaineDate, true)) {
        $erreurs[] = 'Veuillez saisir une prochaine date valide.';
    }

    if (!dateValide($dateDerniere)) {
        $erreurs[] = 'La date de dernière intervention est invalide.';
    }

    // TEXT : limite de 65 535 octets

    if (strlen($observations) > 65535) {
        $erreurs[] = 'Les observations sont trop longues.';
    }

    // Vérification du service

    $idServiceInt = filter_var($idService, FILTER_VALIDATE_INT);

    if (!$idServiceInt || $idServiceInt < 1) {
        $erreurs[] = 'Veuillez sélectionner un service.';
    } else {
        $stmt = $pdo->prepare("
            SELECT id_service
            FROM service
            WHERE id_service = ?
        ");

        $stmt->execute([$idServiceInt]);

        if (!$stmt->fetch()) {
            $erreurs[] = 'Le service sélectionné n’existe plus.';
        }
    }

    // Vérification du matériel

    $idMaterielInt = null;

    if ($idMateriel !== '') {

        $idMaterielInt = filter_var($idMateriel, FILTER_VALIDATE_INT);

        if (!$idMaterielInt || $idMaterielInt < 1) {
            $erreurs[] = 'Le matériel sélectionné est invalide.';
        } else {
            $stmt = $pdo->prepare("
                SELECT id_materiel, id_service
                FROM materiel
                WHERE id_materiel = ?
            ");

            $stmt->execute([$idMaterielInt]);
            $mat = $stmt->fetch();

            if (!$mat) {
                $erreurs[] = 'Le matériel sélectionné n’existe plus.';
            } elseif (
                $idServiceInt &&
                $mat['id_service'] !== null &&
                (int)$mat['id_service'] !== (int)$idServiceInt
            ) {
                $erreurs[] = 'Le matériel ne correspond pas au service sélectionné.';
            }
        }
    }

    // Vérification du responsable

    $idUtilisateurInt = null;

    if ($idUtilisateur !== '') {

        $idUtilisateurInt = filter_var($idUtilisateur, FILTER_VALIDATE_INT);

        if (!$idUtilisateurInt || $idUtilisateurInt < 1) {
            $erreurs[] = 'Le responsable sélectionné est invalide.';
        } else {
            $stmt = $pdo->prepare("
                SELECT id_utilisateur
                FROM utilisateur
                WHERE id_utilisateur = ?
                AND role IN ('Admin', 'Technicien')
            ");

            $stmt->execute([$idUtilisateurInt]);

            if (!$stmt->fetch()) {
                $erreurs[] = 'Le responsable sélectionné est invalide.';
            }
        }
    }

    // --------------------------------------------------
    // ENREGISTREMENT
    // --------------------------------------------------

    if (empty($erreurs)) {

        try {
            $pdo->beginTransaction();

            // Verrouiller la tâche pendant la modification

            $check = $pdo->prepare("
                SELECT id_planning
                FROM planning_maintenance
                WHERE id_planning = ?
                FOR UPDATE
            ");

            $check->execute([$id]);

            if (!$check->fetch()) {
                throw new RuntimeException("La tâche n'existe plus.");
            }

            // Mise à jour

            $stmt = $pdo->prepare("
                UPDATE planning_maintenance SET
                    id_service = :id_service,
                    id_materiel = :id_materiel,
                    id_utilisateur = :id_utilisateur,
                    type_tache = :type_tache,
                    frequence = :frequence,
                    prochaine_date = :prochaine_date,
                    date_derniere = :date_derniere,
                    statut = :statut,
                    observations = :observations
                WHERE id_planning = :id
            ");

            $stmt->execute([
                ':id_service' => $idServiceInt,
                ':id_materiel' => $idMaterielInt,
                ':id_utilisateur' => $idUtilisateurInt,
                ':type_tache' => $typeTache,
                ':frequence' => $frequence,
                ':prochaine_date' => $prochaineDate,
                ':date_derniere' => $dateDerniere !== '' ? $dateDerniere : null,
                ':statut' => $statut,
                ':observations' => $observations !== '' ? $observations : null,
                ':id' => $id
            ]);

            $pdo->commit();

            $_SESSION['csrf_planning_modif'] = bin2hex(random_bytes(32));

            header('Location: details.php?id=' . $id . '&success=modifie');
            exit;

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Erreur modif planning : ' . $ex->getMessage());

            $erreurs[] = 'Une erreur est survenue lors de la modification.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Modifier la tâche de maintenance - DSIC</title>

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

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h3 class="fw-bold mb-1">
                Modifier la tâche #<?= (int)$id ?>
            </h3>

            <p class="text-muted mb-0">
                Mettre à jour les informations de la maintenance.
            </p>
        </div>

        <a href="details.php?id=<?= (int)$id ?>" class="btn btn-outline-secondary">
            ← Retour aux détails
        </a>

    </div>

    <?php if (!empty($erreurs)): ?>

        <div class="alert alert-danger alert-dismissible fade show">

            <strong>Veuillez corriger les erreurs :</strong>

            <ul class="mb-0 mt-2">
                <?php foreach ($erreurs as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>

            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>

        </div>

    <?php endif; ?>

    <div class="card">

        <div class="card-body p-4">

            <form method="POST" action="modifier.php?id=<?= (int)$id ?>">

                <input type="hidden" name="id_planning" value="<?= (int)$id ?>">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                <h5 class="section-title">Informations générales</h5>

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
                            required
                        >
                    </div>

                    <div class="col-md-6">

                        <label class="form-label">
                            Fréquence <span class="required">*</span>
                        </label>

                        <select name="frequence" class="form-select" required>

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
                            Statut <span class="required">*</span>
                        </label>

                        <select name="statut" class="form-select" required>

                            <?php foreach ($statutsAutorises as $s): ?>

                                <option
                                    value="<?= e($s) ?>"
                                    <?= $statut === $s ? 'selected' : '' ?>
                                >
                                    <?= e($s) ?>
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

                    </div>

                </div>

                <h5 class="section-title mt-4">Affectation</h5>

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

                            <option value="">-- Sélectionner un service --</option>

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

                            <option value="">-- Maintenance générale --</option>

                            <?php foreach ($materiels as $m): ?>

                                <option
                                    value="<?= (int)$m['id_materiel'] ?>"
                                    data-service="<?= e($m['id_service'] ?? '') ?>"
                                    <?= (string)$idMateriel === (string)$m['id_materiel'] ? 'selected' : '' ?>
                                >
                                    <?= e($m['numero_inventaire'] ?: 'Sans numéro') ?>
                                    - <?= e($m['type_materiel']) ?>
                                    <?= e($m['marque']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-6">

                        <label class="form-label">
                            Technicien responsable
                        </label>

                        <select name="id_utilisateur" class="form-select">

                            <option value="">-- Non attribué --</option>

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

                <h5 class="section-title mt-4">Observations</h5>

                <div class="mb-3">

                    <label class="form-label">
                        Description complémentaire
                    </label>

                    <textarea
                        name="observations"
                        class="form-control"
                        rows="4"
                    ><?= e($observations) ?></textarea>

                </div>

                <hr class="my-4">

                <div class="d-flex justify-content-end gap-2">

                    <a
                        href="details.php?id=<?= (int)$id ?>"
                        class="btn btn-light border"
                    >
                        Annuler
                    </a>

                    <button type="submit" class="btn btn-primary">
                        Enregistrer les modifications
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
                serviceMateriel === '' ||
                serviceMateriel === serviceId;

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