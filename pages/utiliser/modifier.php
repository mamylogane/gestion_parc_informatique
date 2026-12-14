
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

// --------------------------------------------------
// IDENTIFIANTS
// --------------------------------------------------

$idMat = filter_input(INPUT_GET, 'mat', FILTER_VALIDATE_INT);
$idCons = filter_input(INPUT_GET, 'cons', FILTER_VALIDATE_INT);

if (!$idMat || $idMat < 1 || !$idCons || $idCons < 1) {
    header('Location: liste.php?erreur=id_invalide');
    exit;
}

// --------------------------------------------------
// CSRF
// --------------------------------------------------

if (empty($_SESSION['csrf_utiliser_modif'])) {
    $_SESSION['csrf_utiliser_modif'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_utiliser_modif'];

// --------------------------------------------------
// CHARGEMENT DE L'ASSOCIATION
// --------------------------------------------------

$asso = null;
$erreurChargement = false;

try {
    $stmt = $pdo->prepare("
        SELECT
            u.quantite_utilisee,
            m.numero_inventaire,
            m.type_materiel,
            m.marque,
            m.modele,
            c.nom_consommable,
            c.type_consommable,
            c.stock_actuel,
            c.stock_minimum
        FROM utiliser u
        INNER JOIN materiel m
            ON u.id_materiel = m.id_materiel
        INNER JOIN consommable c
            ON u.id_consommable = c.id_consommable
        WHERE u.id_materiel = ?
          AND u.id_consommable = ?
        LIMIT 1
    ");

    $stmt->execute([$idMat, $idCons]);
    $asso = $stmt->fetch();

    if (!$asso) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

} catch (PDOException $ex) {
    error_log('Erreur chargement modifier utiliser : ' . $ex->getMessage());
    $erreurChargement = true;
}

// --------------------------------------------------
// VARIABLES
// --------------------------------------------------

$erreurs = [];
$quantite = (string)($asso['quantite_utilisee'] ?? '1');
$motifAjustement = '';

// --------------------------------------------------
// TRAITEMENT DU FORMULAIRE
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$erreurChargement) {

    $quantite = postString('quantite_utilisee');
    $token = postString('csrf_token');
    $motifAjustement = postString('motif_ajustement');

    $idMatPost = filter_var(
        $_POST['id_materiel'] ?? null,
        FILTER_VALIDATE_INT
    );

    $idConsPost = filter_var(
        $_POST['id_consommable'] ?? null,
        FILTER_VALIDATE_INT
    );

    // 1. Vérification CSRF
    if ($token === '' || !hash_equals($csrfToken, $token)) {
        $erreurs[] = "Jeton de sécurité invalide. Rechargez la page.";
    }

    // 2. Vérification des identifiants
    if ($idMatPost !== $idMat || $idConsPost !== $idCons) {
        $erreurs[] = "Identifiants invalides.";
    }

    // 3. Validation de la quantité
    $qteInt = null;

    if (
        $quantite === ''
        || !ctype_digit($quantite)
        || (int)$quantite < 1
    ) {
        $erreurs[] = "La quantité doit être un entier supérieur à 0.";
    } elseif ((int)$quantite > 2147483647) {
        $erreurs[] = "La quantité dépasse la valeur maximale autorisée.";
    } else {
        $qteInt = (int)$quantite;
    }

    // 4. Validation du motif
    $motifsAutorises = [
        'augmentation_consommation',
        'augmentation_correction',
        'diminution_non_consomme',
        'diminution_restitution'
    ];

    if (
        $motifAjustement !== ''
        && !in_array($motifAjustement, $motifsAutorises, true)
    ) {
        $erreurs[] = "Le motif d'ajustement sélectionné est invalide.";
    }

    // --------------------------------------------------
    // MISE À JOUR
    // --------------------------------------------------

    if (empty($erreurs) && $qteInt !== null) {

        $idUtilisateur = (int)($_SESSION['user_id'] ?? 0);

        if ($idUtilisateur < 1) {
            $erreurs[] = "Utilisateur non identifié.";
        } else {

            try {
                $pdo->beginTransaction();

                /*
                 * Ordre des verrouillages :
                 * 1. Matériel
                 * 2. Consommable
                 * 3. Association utiliser
                 *
                 * On conserve cet ordre pour limiter
                 * les risques d'interblocage.
                 */

                // 1. Verrouillage du matériel
                $stmtMat = $pdo->prepare("
                    SELECT id_materiel
                    FROM materiel
                    WHERE id_materiel = ?
                    FOR UPDATE
                ");

                $stmtMat->execute([$idMat]);

                if (!$stmtMat->fetch()) {
                    throw new RuntimeException(
                        "Le matériel n'existe plus."
                    );
                }

                // 2. Verrouillage du consommable
                $stmtStock = $pdo->prepare("
                    SELECT stock_actuel
                    FROM consommable
                    WHERE id_consommable = ?
                    FOR UPDATE
                ");

                $stmtStock->execute([$idCons]);
                $stockData = $stmtStock->fetch();

                if (!$stockData) {
                    throw new RuntimeException(
                        "Le consommable n'existe plus."
                    );
                }

                $stockActuel = (int)$stockData['stock_actuel'];

                // 3. Verrouillage de l'association
                $stmtLock = $pdo->prepare("
                    SELECT quantite_utilisee
                    FROM utiliser
                    WHERE id_materiel = ?
                      AND id_consommable = ?
                    FOR UPDATE
                ");

                $stmtLock->execute([$idMat, $idCons]);
                $verif = $stmtLock->fetch();

                if (!$verif) {
                    throw new RuntimeException(
                        "Cette association n'existe plus."
                    );
                }

                $ancienneQte = (int)$verif['quantite_utilisee'];
                $diff = $qteInt - $ancienneQte;

                // 4. Vérification du motif selon la différence
                if ($diff > 0) {

                    if (!in_array($motifAjustement, [
                        'augmentation_consommation',
                        'augmentation_correction'
                    ], true)) {
                        throw new RuntimeException(
                            "Veuillez préciser la raison de l'augmentation."
                        );
                    }

                } elseif ($diff < 0) {

                    if (!in_array($motifAjustement, [
                        'diminution_non_consomme',
                        'diminution_restitution'
                    ], true)) {
                        throw new RuntimeException(
                            "Veuillez préciser la raison de la diminution."
                        );
                    }
                }

                // 5. Ajustement du stock et création du mouvement
                if ($diff !== 0) {

                    if ($diff > 0) {

                        // Augmentation : sortie de stock
                        if ($stockActuel < $diff) {
                            throw new RuntimeException(
                                "Stock insuffisant. Disponible : "
                                . $stockActuel
                                . ", nécessaire : "
                                . $diff
                                . "."
                            );
                        }

                        if ($motifAjustement === 'augmentation_consommation') {
                            $motif = "Consommation supplémentaire réelle - matériel #" . $idMat;
                        } else {
                            $motif = "Correction d'une consommation sous-déclarée - matériel #" . $idMat;
                        }

                        $stmtUpdateStock = $pdo->prepare("
                            UPDATE consommable
                            SET stock_actuel = stock_actuel - :diff
                            WHERE id_consommable = :id
                              AND stock_actuel >= :verification
                        ");

                        $stmtUpdateStock->execute([
                            ':diff' => $diff,
                            ':id' => $idCons,
                            ':verification' => $diff
                        ]);

                        if ($stmtUpdateStock->rowCount() !== 1) {
                            throw new RuntimeException(
                                "La mise à jour du stock a échoué."
                            );
                        }

                        $typeMouvement = 'Sortie';
                        $quantiteMouvement = $diff;

                    } else {

                        // Diminution : entrée de stock
                        $diffAbs = abs($diff);

                        if ($stockActuel > 2147483647 - $diffAbs) {
                            throw new RuntimeException(
                                "Le stock dépasserait la capacité maximale autorisée."
                            );
                        }

                        if ($motifAjustement === 'diminution_non_consomme') {
                            $motif = "Correction : unités non consommées restées en stock - matériel #" . $idMat;
                        } else {
                            $motif = "Restitution physique de consommables - matériel #" . $idMat;
                        }

                        $stmtUpdateStock = $pdo->prepare("
                            UPDATE consommable
                            SET stock_actuel = stock_actuel + :diff
                            WHERE id_consommable = :id
                        ");

                        $stmtUpdateStock->execute([
                            ':diff' => $diffAbs,
                            ':id' => $idCons
                        ]);

                        if ($stmtUpdateStock->rowCount() !== 1) {
                            throw new RuntimeException(
                                "La mise à jour du stock a échoué."
                            );
                        }

                        $typeMouvement = 'Entree';
                        $quantiteMouvement = $diffAbs;
                    }

                    // 6. Enregistrement du mouvement
                    $stmtMouv = $pdo->prepare("
                        INSERT INTO mouvement_consommable (
                            id_consommable,
                            id_utilisateur,
                            id_intervention,
                            type_mouvement,
                            quantite,
                            motif
                        ) VALUES (
                            :id_cons,
                            :id_user,
                            NULL,
                            :type_mouvement,
                            :quantite,
                            :motif
                        )
                    ");

                    $stmtMouv->execute([
                        ':id_cons' => $idCons,
                        ':id_user' => $idUtilisateur,
                        ':type_mouvement' => $typeMouvement,
                        ':quantite' => $quantiteMouvement,
                        ':motif' => $motif
                    ]);

                    // 7. Mise à jour de l'association
                    $stmtUpdate = $pdo->prepare("
                        UPDATE utiliser
                        SET quantite_utilisee = :qte
                        WHERE id_materiel = :mat
                          AND id_consommable = :cons
                    ");

                    $stmtUpdate->execute([
                        ':qte' => $qteInt,
                        ':mat' => $idMat,
                        ':cons' => $idCons
                    ]);

                    if ($stmtUpdate->rowCount() !== 1) {
                        throw new RuntimeException(
                            "La mise à jour de l'association a échoué."
                        );
                    }
                }

                /*
                 * Si la quantité est identique :
                 * aucune modification du stock,
                 * aucun mouvement,
                 * aucune mise à jour inutile.
                 */

                $pdo->commit();

                $_SESSION['csrf_utiliser_modif'] = bin2hex(random_bytes(32));

                header(
                    'Location: details.php?mat=' . $idMat
                    . '&cons=' . $idCons
                    . '&success=modifie'
                );
                exit;

            } catch (PDOException $ex) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    'Erreur SQL modification utiliser : '
                    . $ex->getMessage()
                );

                $erreurs[] =
                    "Une erreur de base de données est survenue.";

            } catch (RuntimeException $ex) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    'Erreur modification utiliser : '
                    . $ex->getMessage()
                );

                $erreurs[] = $ex->getMessage();

            } catch (Throwable $ex) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    'Erreur inattendue modification utiliser : '
                    . $ex->getMessage()
                );

                $erreurs[] =
                    "Une erreur inattendue est survenue.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Modifier l'association - DSIC</title>

    <link
        rel="stylesheet"
        href="../../assets/bootstrap/css/bootstrap.min.css"
    >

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

        .info-box {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            border: 1px solid #e9ecef;
        }

        .info-label {
            color: #6c757d;
            font-size: 0.85rem;
            margin-bottom: 4px;
        }

        .info-value {
            font-weight: 600;
            color: #212529;
        }

        .motif-box {
            display: none;
        }
    </style>
</head>

<body>

<div class="container py-4" style="max-width: 800px;">

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">

        <div>
            <h3 class="fw-bold mb-1">Modifier l'association</h3>
            <p class="text-muted mb-0">
                Corriger la quantité utilisée et ajuster le stock.
            </p>
        </div>

        <a
            href="details.php?mat=<?= (int)$idMat ?>&cons=<?= (int)$idCons ?>"
            class="btn btn-outline-secondary"
        >
            ← Retour aux détails
        </a>

    </div>

    <?php if ($erreurChargement): ?>

        <div class="alert alert-danger">
            Impossible de charger les données de l'association.
        </div>

    <?php else: ?>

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
                ></button>

            </div>

        <?php endif; ?>

        <!-- INFORMATIONS ACTUELLES -->

        <div class="card mb-4">

            <div class="card-body">

                <h5 class="fw-bold mb-3">
                    Informations actuelles
                </h5>

                <div class="row g-3">

                    <div class="col-md-6">

                        <div class="info-box">

                            <div class="info-label">
                                Matériel
                            </div>

                            <div class="info-value">
                                <?= e($asso['numero_inventaire'] ?: 'Sans numéro') ?>
                            </div>

                            <small class="text-muted">
                                <?= e($asso['type_materiel']) ?>
                                <?= e($asso['marque']) ?>
                                <?= e($asso['modele']) ?>
                            </small>

                        </div>

                    </div>

                    <div class="col-md-6">

                        <div class="info-box">

                            <div class="info-label">
                                Consommable
                            </div>

                            <div class="info-value">
                                <?= e($asso['nom_consommable']) ?>
                            </div>

                            <small class="text-muted">
                                Stock actuel :
                                <?= (int)$asso['stock_actuel'] ?>
                                |
                                Minimum :
                                <?= (int)$asso['stock_minimum'] ?>
                            </small>

                        </div>

                    </div>

                </div>

            </div>

        </div>

        <!-- FORMULAIRE -->

        <div class="card">

            <div class="card-body p-4">

                <form
                    method="POST"
                    action="modifier.php?mat=<?= (int)$idMat ?>&cons=<?= (int)$idCons ?>"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($csrfToken) ?>"
                    >

                    <input
                        type="hidden"
                        name="id_materiel"
                        value="<?= (int)$idMat ?>"
                    >

                    <input
                        type="hidden"
                        name="id_consommable"
                        value="<?= (int)$idCons ?>"
                    >

                    <div class="row g-3">

                        <div class="col-md-6">

                            <label class="form-label">
                                Quantité actuelle
                            </label>

                            <input
                                type="number"
                                class="form-control"
                                value="<?= (int)$asso['quantite_utilisee'] ?>"
                                readonly
                            >

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Nouvelle quantité
                                <span class="required">*</span>
                            </label>

                            <input
                                type="number"
                                name="quantite_utilisee"
                                id="quantite_utilisee"
                                class="form-control"
                                value="<?= e($quantite) ?>"
                                min="1"
                                max="2147483647"
                                required
                            >

                            <small class="text-muted">
                                Saisissez la quantité totale réellement utilisée.
                            </small>

                        </div>

                    </div>

                    <!-- MOTIF D'AJUSTEMENT -->

                    <div class="mt-4 motif-box" id="motifBox">

                        <label class="form-label">
                            Raison de la modification
                            <span class="required">*</span>
                        </label>

                        <select
                            name="motif_ajustement"
                            id="motif_ajustement"
                            class="form-select"
                        >

                            <option value="">
                                -- Sélectionner une raison --
                            </option>

                            <option
                                value="augmentation_consommation"
                                <?= $motifAjustement === 'augmentation_consommation' ? 'selected' : '' ?>
                            >
                                Consommation supplémentaire réelle
                            </option>

                            <option
                                value="augmentation_correction"
                                <?= $motifAjustement === 'augmentation_correction' ? 'selected' : '' ?>
                            >
                                Correction d'une consommation sous-déclarée
                            </option>

                            <option
                                value="diminution_non_consomme"
                                <?= $motifAjustement === 'diminution_non_consomme' ? 'selected' : '' ?>
                            >
                                Correction : unités non consommées restées en stock
                            </option>

                            <option
                                value="diminution_restitution"
                                <?= $motifAjustement === 'diminution_restitution' ? 'selected' : '' ?>
                            >
                                Restitution physique de consommables
                            </option>

                        </select>

                        <small
                            class="text-muted d-block mt-2"
                            id="motifAide"
                        ></small>

                    </div>

                    <!-- INFORMATION -->

                    <div class="alert alert-info mt-4 mb-0">

                        <strong>Information sur l'ajustement :</strong>

                        <ul class="mb-0 mt-2">

                            <li>
                                Une augmentation entraîne une sortie du stock.
                            </li>

                            <li>
                                Une diminution entraîne une entrée uniquement
                                pour les unités réellement disponibles ou restituées.
                            </li>

                            <li>
                                Une quantité inchangée ne génère aucun mouvement.
                            </li>

                        </ul>

                    </div>

                    <hr class="my-4">

                    <div class="d-flex justify-content-end gap-2 flex-wrap">

                        <a
                            href="details.php?mat=<?= (int)$idMat ?>&cons=<?= (int)$idCons ?>"
                            class="btn btn-light border"
                        >
                            Annuler
                        </a>

                        <button
                            type="submit"
                            class="btn btn-primary"
                        >
                            Enregistrer les modifications
                        </button>

                    </div>

                </form>

            </div>

        </div>

    <?php endif; ?>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const quantiteInput = document.getElementById('quantite_utilisee');
    const motifBox = document.getElementById('motifBox');
    const motifSelect = document.getElementById('motif_ajustement');
    const motifAide = document.getElementById('motifAide');

    const quantiteActuelle = <?= (int)($asso['quantite_utilisee'] ?? 1) ?>;

    function actualiserMotif() {

        const nouvelleQuantite = parseInt(quantiteInput.value, 10);

        motifSelect.required = false;

        if (
            isNaN(nouvelleQuantite)
            || nouvelleQuantite === quantiteActuelle
        ) {
            motifBox.style.display = 'none';
            motifSelect.value = '';
            return;
        }

        motifBox.style.display = 'block';
        motifSelect.required = true;

        if (nouvelleQuantite > quantiteActuelle) {

            motifAide.textContent =
                "La différence sera déduite du stock. Choisissez si elle correspond à une consommation réelle ou à une correction.";

            document.querySelector(
                'option[value="augmentation_consommation"]'
            ).hidden = false;

            document.querySelector(
                'option[value="augmentation_correction"]'
            ).hidden = false;

            document.querySelector(
                'option[value="diminution_non_consomme"]'
            ).hidden = true;

            document.querySelector(
                'option[value="diminution_restitution"]'
            ).hidden = true;

            if (
                ![
                    'augmentation_consommation',
                    'augmentation_correction'
                ].includes(motifSelect.value)
            ) {
                motifSelect.value = '';
            }

        } else {

            motifAide.textContent =
                "La différence sera ajoutée au stock. Choisissez si les unités n'ont pas été consommées ou si elles ont été réellement restituées.";

            document.querySelector(
                'option[value="augmentation_consommation"]'
            ).hidden = true;

            document.querySelector(
                'option[value="augmentation_correction"]'
            ).hidden = true;

            document.querySelector(
                'option[value="diminution_non_consomme"]'
            ).hidden = false;

            document.querySelector(
                'option[value="diminution_restitution"]'
            ).hidden = false;

            if (
                ![
                    'diminution_non_consomme',
                    'diminution_restitution'
                ].includes(motifSelect.value)
            ) {
                motifSelect.value = '';
            }
        }
    }

    quantiteInput.addEventListener('input', actualiserMotif);

    actualiserMotif();

});
</script>

</body>
</html>