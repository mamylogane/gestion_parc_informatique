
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
    if (!is_string($date) ||
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    $objetDate = DateTime::createFromFormat('!Y-m-d', $date);

    return $objetDate !== false
        && $objetDate->format('Y-m-d') === $date;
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
    'RAM' => 'Mémoire RAM',
    'Disque_dur' => 'Disque dur',
    'Alimentation' => 'Bloc d’alimentation',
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
// INITIALISATION
// --------------------------------------------------

$erreurs = [];
$succes = '';

$idMateriel = '';
$typeComposant = '';
$etat = 'Fonctionnel';
$dateVerification = date('Y-m-d');

$materiels = [];
$materielsDisponibles = false;

// --------------------------------------------------
// PROTECTION CSRF
// --------------------------------------------------

if (empty($_SESSION['csrf_composant_ajout']) ||
    !is_string($_SESSION['csrf_composant_ajout'])) {

    $_SESSION['csrf_composant_ajout'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_composant_ajout'];

// --------------------------------------------------
// RÉCUPÉRATION DES MATÉRIELS
// --------------------------------------------------

try {
    $sqlMateriels = "
        SELECT
            id_materiel,
            numero_inventaire,
            type_materiel,
            marque,
            modele
        FROM materiel
        ORDER BY numero_inventaire ASC, id_materiel DESC
    ";

    $stmtMateriels = $pdo->query($sqlMateriels);
    $materiels = $stmtMateriels->fetchAll();

    $materielsDisponibles = count($materiels) > 0;

} catch (PDOException $e) {
    error_log(
        '[COMPOSANTS AJOUT] Erreur récupération matériels : '
        . $e->getMessage()
    );

    $erreurs[] = "Impossible de charger la liste des matériels. Veuillez réessayer.";
}

// --------------------------------------------------
// TRAITEMENT DU FORMULAIRE
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idMateriel = postString('id_materiel');
    $typeComposant = postString('type_composant');
    $etat = postString('etat');
    $dateVerification = postString('date_verification');
    $tokenRecu = postString('csrf_token');

    // Vérification CSRF
    if (
        $tokenRecu === '' ||
        !hash_equals($csrfToken, $tokenRecu)
    ) {
        $erreurs[] = "Votre session a expiré ou le formulaire est invalide. Veuillez réessayer.";
    }

    // Vérification du matériel
    if (
        $idMateriel === '' ||
        !ctype_digit($idMateriel) ||
        (int)$idMateriel <= 0
    ) {
        $erreurs[] = "Veuillez sélectionner un matériel valide.";
    }

    // Vérification du type
    if (!in_array($typeComposant, $typesAutorises, true)) {
        $erreurs[] = "Le type de composant sélectionné est invalide.";
    }

    // Vérification de l'état
    if (!in_array($etat, $etatsAutorises, true)) {
        $erreurs[] = "L'état du composant sélectionné est invalide.";
    }

    // Vérification de la date
    if (!dateValide($dateVerification)) {
        $erreurs[] = "Veuillez saisir une date de vérification valide.";
    }

    // --------------------------------------------------
    // VÉRIFICATION ET INSERTION
    // --------------------------------------------------

    if (empty($erreurs)) {

        try {
            // Vérifier que le matériel existe réellement
            $stmtVerification = $pdo->prepare("
                SELECT id_materiel
                FROM materiel
                WHERE id_materiel = :id_materiel
                LIMIT 1
            ");

            $stmtVerification->execute([
                ':id_materiel' => (int)$idMateriel
            ]);

            if (!$stmtVerification->fetch()) {

                $erreurs[] = "Le matériel sélectionné n'existe plus. Veuillez actualiser la page.";

            } else {

                // Insertion du composant
                $sql = "
                    INSERT INTO composant (
                        id_materiel,
                        type_composant,
                        etat,
                        date_verification
                    ) VALUES (
                        :id_materiel,
                        :type_composant,
                        :etat,
                        :date_verification
                    )
                ";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    ':id_materiel' => (int)$idMateriel,
                    ':type_composant' => $typeComposant,
                    ':etat' => $etat,
                    ':date_verification' => $dateVerification
                ]);

                // Renouvellement du jeton CSRF
                $_SESSION['csrf_composant_ajout'] =
                    bin2hex(random_bytes(32));

                // Redirection pour éviter la double soumission
                header('Location: liste.php?success=ajoute');
                exit;
            }

        } catch (PDOException $e) {

            error_log(
                '[COMPOSANTS AJOUT] Erreur insertion : '
                . $e->getMessage()
            );

            $erreurs[] = "Une erreur est survenue lors de l'enregistrement du composant. Vérifiez les informations et réessayez.";
        }
    }
}

// --------------------------------------------------
// RECRÉATION DU TOKEN POUR LE FORMULAIRE
// --------------------------------------------------

$csrfToken = $_SESSION['csrf_composant_ajout'];

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Ajouter un composant</title>

    <link rel="stylesheet"
          href="../../assets/bootstrap/css/bootstrap.min.css">

    <style>
        body {
            background: #f5f7fa;
        }

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.06);
        }

        .form-label {
            font-weight: 600;
        }

        .form-control,
        .form-select {
            min-height: 42px;
        }

        .btn {
            border-radius: 7px;
        }
    </style>
</head>

<body>

<div class="container py-4">

    <div class="d-flex justify-content-between
                align-items-center flex-wrap gap-2 mb-4">

        <div>
            <h3 class="mb-1">Ajouter un composant</h3>
            <p class="text-muted mb-0">
                Enregistrer un composant associé à un matériel.
            </p>
        </div>

        <a href="liste.php" class="btn btn-outline-secondary">
            Retour à la liste
        </a>

    </div>

    <?php if (!empty($erreurs)): ?>

        <div class="alert alert-danger" role="alert">
            <strong>Impossible d'enregistrer le composant :</strong>

            <ul class="mb-0 mt-2">
                <?php foreach ($erreurs as $erreur): ?>
                    <li><?= e($erreur) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>

    <?php endif; ?>

    <div class="card">
        <div class="card-body p-4">

            <?php if (!$materielsDisponibles): ?>

                <div class="alert alert-warning mb-3">
                    <strong>Aucun matériel disponible.</strong>
                    Vous devez d'abord enregistrer un matériel avant
                    de pouvoir lui associer un composant.
                </div>

                <a href="../materiels/ajouter.php"
                   class="btn btn-primary">
                    Ajouter un matériel
                </a>

            <?php else: ?>

                <form method="POST"
                      action=""
                      autocomplete="off">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($csrfToken) ?>">

                    <div class="mb-3">

                        <label for="id_materiel"
                               class="form-label">
                            Matériel associé
                            <span class="text-danger">*</span>
                        </label>

                        <select name="id_materiel"
                                id="id_materiel"
                                class="form-select"
                                required>

                            <option value="">
                                -- Sélectionner un matériel --
                            </option>

                            <?php foreach ($materiels as $materiel): ?>

                                <?php
                                $description = trim(
                                    ($materiel['numero_inventaire'] ?? '')
                                    . ' - '
                                    . ($materiel['type_materiel'] ?? '')
                                    . ' '
                                    . ($materiel['marque'] ?? '')
                                    . ' '
                                    . ($materiel['modele'] ?? '')
                                );
                                ?>

                                <option
                                    value="<?= e($materiel['id_materiel']) ?>"
                                    <?= (string)$idMateriel ===
                                        (string)$materiel['id_materiel']
                                        ? 'selected'
                                        : '' ?>>

                                    <?= e($description) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="mb-3">

                        <label for="type_composant"
                               class="form-label">
                            Type de composant
                            <span class="text-danger">*</span>
                        </label>

                        <select name="type_composant"
                                id="type_composant"
                                class="form-select"
                                required>

                            <option value="">
                                -- Sélectionner un type --
                            </option>

                            <?php foreach ($libellesTypes as $valeur => $libelle): ?>

                                <option
                                    value="<?= e($valeur) ?>"
                                    <?= $typeComposant === $valeur
                                        ? 'selected'
                                        : '' ?>>

                                    <?= e($libelle) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="mb-3">

                        <label for="etat"
                               class="form-label">
                            État du composant
                            <span class="text-danger">*</span>
                        </label>

                        <select name="etat"
                                id="etat"
                                class="form-select"
                                required>

                            <?php foreach ($libellesEtats as $valeur => $libelle): ?>

                                <option
                                    value="<?= e($valeur) ?>"
                                    <?= $etat === $valeur
                                        ? 'selected'
                                        : '' ?>>

                                    <?= e($libelle) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="mb-4">

                        <label for="date_verification"
                               class="form-label">
                            Date de vérification
                            <span class="text-danger">*</span>
                        </label>

                        <input
                            type="date"
                            name="date_verification"
                            id="date_verification"
                            class="form-control"
                            value="<?= e($dateVerification) ?>"
                            required>

                    </div>

                    <div class="d-flex gap-2 flex-wrap">

                        <button type="submit"
                                class="btn btn-primary">

                            Enregistrer le composant

                        </button>

                        <a href="liste.php"
                           class="btn btn-outline-secondary">

                            Annuler

                        </a>

                    </div>

                </form>

            <?php endif; ?>

        </div>
    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>