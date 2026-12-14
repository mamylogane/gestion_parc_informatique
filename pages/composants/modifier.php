
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien']);

date_default_timezone_set('Indian/Antananarivo');

// --------------------------------------------------
// FONCTIONS
// --------------------------------------------------

function e($valeur) {
    return htmlspecialchars(
        (string)($valeur ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function postString($key) {
    return isset($_POST[$key]) && is_string($_POST[$key])
        ? trim($_POST[$key])
        : '';
}

function dateValide($date) {
    if ($date === '') {
        return true;
    }

    $d = DateTime::createFromFormat('Y-m-d', $date);

    return $d && $d->format('Y-m-d') === $date;
}

// --------------------------------------------------
// VALEURS AUTORISÉES
// --------------------------------------------------

$typesAutorises = [
    'RAM',
    'Disque_dur',
    'Alimentation',
    'Carte_son',
    'Pile_BIOS',
    'Carte_graphique'
];

$etatsAutorises = [
    'Fonctionnel',
    'Defectueux',
    'Absent'
];

$libellesTypes = [
    'RAM' => 'RAM',
    'Disque_dur' => 'Disque dur',
    'Alimentation' => 'Alimentation',
    'Carte_son' => 'Carte son',
    'Pile_BIOS' => 'Pile BIOS',
    'Carte_graphique' => 'Carte graphique'
];

$libellesEtats = [
    'Fonctionnel' => 'Fonctionnel',
    'Defectueux' => 'Défectueux',
    'Absent' => 'Absent'
];

// --------------------------------------------------
// RÉCUPÉRATION DE L'ID
// --------------------------------------------------

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header('Location: liste.php?erreur=id_invalide');
    exit;
}

// --------------------------------------------------
// RÉCUPÉRATION DU COMPOSANT
// --------------------------------------------------

try {
    $stmt = $pdo->prepare(
        "SELECT *
         FROM composant
         WHERE id_composant = :id"
    );

    $stmt->execute(['id' => $id]);

    $composant = $stmt->fetch();

    if (!$composant) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

} catch (PDOException $e) {
    error_log('Erreur chargement composant : ' . $e->getMessage());
    http_response_code(500);
    die('Une erreur est survenue lors du chargement du composant.');
}

// --------------------------------------------------
// RÉCUPÉRATION DES MATÉRIELS
// --------------------------------------------------

try {
    $stmtMateriels = $pdo->query(
        "SELECT id_materiel, numero_inventaire, type_materiel,
                marque, modele
         FROM materiel
         ORDER BY numero_inventaire ASC"
    );

    $materiels = $stmtMateriels->fetchAll();

} catch (PDOException $e) {
    error_log('Erreur chargement matériels : ' . $e->getMessage());
    http_response_code(500);
    die('Impossible de charger la liste des matériels.');
}

// --------------------------------------------------
// TOKEN CSRF
// --------------------------------------------------

if (
    empty($_SESSION['csrf_composant_modif']) ||
    !is_string($_SESSION['csrf_composant_modif'])
) {
    $_SESSION['csrf_composant_modif'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_composant_modif'];

$erreurs = [];

// --------------------------------------------------
// TRAITEMENT DU FORMULAIRE
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idPost = filter_var(
        $_POST['id_composant'] ?? null,
        FILTER_VALIDATE_INT
    );

    $tokenPost = postString('csrf_token');

    $idMateriel = filter_var(
        $_POST['id_materiel'] ?? null,
        FILTER_VALIDATE_INT
    );

    $type = postString('type_composant');
    $etat = postString('etat');
    $dateVerification = postString('date_verification');

    // Vérification de l'identifiant
    if (!$idPost || $idPost !== $id) {
        $erreurs[] = "Identifiant du composant invalide.";
    }

    // Vérification CSRF
    if (
        !hash_equals($csrfToken, $tokenPost)
    ) {
        $erreurs[] = "Votre session a expiré. Veuillez réessayer.";
    }

    // Vérification du matériel
    if (!$idMateriel || $idMateriel <= 0) {
        $erreurs[] = "Veuillez sélectionner un matériel valide.";
    }

    // Vérification du type
    if (!in_array($type, $typesAutorises, true)) {
        $erreurs[] = "Le type de composant sélectionné est invalide.";
    }

    // Vérification de l'état
    if (!in_array($etat, $etatsAutorises, true)) {
        $erreurs[] = "L'état sélectionné est invalide.";
    }

    // Vérification de la date
    if (!dateValide($dateVerification)) {
        $erreurs[] = "La date de vérification est invalide.";
    }

    // Vérification de l'existence du matériel
    if (!$erreurs) {
        try {
            $checkMateriel = $pdo->prepare(
                "SELECT id_materiel
                 FROM materiel
                 WHERE id_materiel = :id"
            );

            $checkMateriel->execute(['id' => $idMateriel]);

            if (!$checkMateriel->fetch()) {
                $erreurs[] = "Le matériel sélectionné n'existe pas.";
            }

        } catch (PDOException $e) {
            error_log('Erreur vérification matériel : ' . $e->getMessage());
            $erreurs[] = "Impossible de vérifier le matériel sélectionné.";
        }
    }

    // --------------------------------------------------
    // MISE À JOUR
    // --------------------------------------------------

    if (!$erreurs) {
        try {
            $stmtUpdate = $pdo->prepare(
                "UPDATE composant
                 SET id_materiel = :id_materiel,
                     type_composant = :type,
                     etat = :etat,
                     date_verification = :date_verification
                 WHERE id_composant = :id"
            );

            $stmtUpdate->execute([
                'id_materiel' => $idMateriel,
                'type' => $type,
                'etat' => $etat,
                'date_verification' => $dateVerification !== ''
                    ? $dateVerification
                    : null,
                'id' => $id
            ]);

            // rowCount() peut retourner 0 si aucune valeur
            // n'a changé. On vérifie donc que le composant existe.
            if ($stmtUpdate->rowCount() === 0) {
                $checkComposant = $pdo->prepare(
                    "SELECT id_composant
                     FROM composant
                     WHERE id_composant = :id"
                );

                $checkComposant->execute(['id' => $id]);

                if (!$checkComposant->fetch()) {
                    throw new RuntimeException(
                        "Le composant n'existe plus."
                    );
                }
            }

            // Renouvellement du token
            $_SESSION['csrf_composant_modif'] =
                bin2hex(random_bytes(32));

            header(
                'Location: details.php?id=' . $id . '&success=modifie'
            );
            exit;

        } catch (Throwable $e) {
            error_log('Erreur modification composant : ' . $e->getMessage());
            $erreurs[] = "Une erreur est survenue lors de la modification.";
        }
    }
}

// --------------------------------------------------
// VALEURS À AFFICHER
// --------------------------------------------------

$idMaterielActuel = $_POST['id_materiel'] ?? $composant['id_materiel'];
$typeActuel = $_POST['type_composant'] ?? $composant['type_composant'];
$etatActuel = $_POST['etat'] ?? $composant['etat'];
$dateActuelle = $_POST['date_verification'] ?? $composant['date_verification'];

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier un composant</title>

    <link rel="stylesheet" href="../../assets/bootstrap/css/bootstrap.min.css">
</head>

<body class="bg-light">

<div class="container py-4">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="mb-1">Modifier un composant</h3>
            <p class="text-muted mb-0">
                Modification du composant #<?= e($id) ?>
            </p>
        </div>

        <a href="details.php?id=<?= e($id) ?>"
           class="btn btn-outline-secondary">
            Retour
        </a>
    </div>

    <?php if ($erreurs): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <strong>Attention :</strong>

            <ul class="mb-0 mt-2">
                <?php foreach ($erreurs as $erreur): ?>
                    <li><?= e($erreur) ?></li>
                <?php endforeach; ?>
            </ul>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Fermer"></button>
        </div>
    <?php endif; ?>

    <?php if (empty($materiels)): ?>
        <div class="alert alert-warning">
            Aucun matériel disponible. Vous devez d'abord
            <a href="../materiels/ajouter.php">ajouter un matériel</a>.
        </div>
    <?php else: ?>

        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">

                <form method="POST">

                    <input type="hidden"
                           name="id_composant"
                           value="<?= e($id) ?>">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($csrfToken) ?>">

                    <div class="mb-3">
                        <label for="id_materiel" class="form-label">
                            Matériel associé
                        </label>

                        <select name="id_materiel"
                                id="id_materiel"
                                class="form-select"
                                required>

                            <option value="">-- Sélectionner un matériel --</option>

                            <?php foreach ($materiels as $materiel): ?>
                                <option
                                    value="<?= e($materiel['id_materiel']) ?>"
                                    <?= (string)$idMaterielActuel ===
                                        (string)$materiel['id_materiel']
                                        ? 'selected'
                                        : '' ?>>

                                    <?= e($materiel['numero_inventaire']) ?>
                                    -
                                    <?= e($materiel['type_materiel']) ?>
                                    -
                                    <?= e($materiel['marque']) ?>
                                    <?= e($materiel['modele']) ?>

                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="type_composant" class="form-label">
                            Type de composant
                        </label>

                        <select name="type_composant"
                                id="type_composant"
                                class="form-select"
                                required>

                            <option value="">-- Sélectionner un type --</option>

                            <?php foreach ($typesAutorises as $typeOption): ?>
                                <option
                                    value="<?= e($typeOption) ?>"
                                    <?= $typeActuel === $typeOption
                                        ? 'selected'
                                        : '' ?>>

                                    <?= e($libellesTypes[$typeOption]) ?>

                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="etat" class="form-label">
                            État du composant
                        </label>

                        <select name="etat"
                                id="etat"
                                class="form-select"
                                required>

                            <?php foreach ($etatsAutorises as $etatOption): ?>
                                <option
                                    value="<?= e($etatOption) ?>"
                                    <?= $etatActuel === $etatOption
                                        ? 'selected'
                                        : '' ?>>

                                    <?= e($libellesEtats[$etatOption]) ?>

                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="mb-4">
                        <label for="date_verification" class="form-label">
                            Date de vérification
                        </label>

                        <input type="date"
                               name="date_verification"
                               id="date_verification"
                               class="form-control"
                               value="<?= e($dateActuelle) ?>">
                    </div>

                    <div class="d-flex justify-content-end gap-2">

                        <a href="details.php?id=<?= e($id) ?>"
                           class="btn btn-secondary">
                            Annuler
                        </a>

                        <button type="submit" class="btn btn-primary">
                            Enregistrer les modifications
                        </button>

                    </div>

                </form>

            </div>
        </div>

    <?php endif; ?>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>