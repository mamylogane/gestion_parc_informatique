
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
    return isset($_POST[$k]) && is_string($_POST[$k])
        ? trim($_POST[$k])
        : '';
}

// --------------------------------------------------
// CONSOMMABLE PRÉ-SÉLECTIONNÉ
// --------------------------------------------------

$idConsommable = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idConsommable || $idConsommable < 1) {
    $idConsommable = null;
}

// --------------------------------------------------
// CSRF
// --------------------------------------------------

if (empty($_SESSION['csrf_mouvement_sortie'])) {
    $_SESSION['csrf_mouvement_sortie'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_mouvement_sortie'];

// --------------------------------------------------
// DONNÉES DU FORMULAIRE
// --------------------------------------------------

$erreurs = [];
$quantite = '';
$motif = '';
$idIntervention = '';
$idConsommablePost = $idConsommable;

// --------------------------------------------------
// CHARGEMENT DES DONNÉES
// --------------------------------------------------

try {
    $stmt = $pdo->query("
        SELECT
            id_consommable,
            nom_consommable,
            type_consommable,
            stock_actuel
        FROM consommable
        ORDER BY nom_consommable ASC
    ");

    $consommables = $stmt->fetchAll();

    $stmtInt = $pdo->query("
        SELECT id_intervention, description
        FROM intervention
        ORDER BY id_intervention DESC
        LIMIT 100
    ");

    $interventions = $stmtInt->fetchAll();

} catch (PDOException $ex) {
    error_log('Erreur chargement sortie : ' . $ex->getMessage());
    http_response_code(500);
    die('Une erreur technique est survenue.');
}

// --------------------------------------------------
// TRAITEMENT DU FORMULAIRE
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idPost = filter_var(
        $_POST['id_consommable'] ?? null,
        FILTER_VALIDATE_INT
    );

    $quantite = postString('quantite');
    $motif = postString('motif');
    $idIntervention = postString('id_intervention');
    $token = postString('csrf_token');

    // Préserver la sélection après une erreur
    $idConsommablePost = ($idPost && $idPost > 0)
        ? $idPost
        : null;

    // --------------------------------------------------
    // VÉRIFICATION CSRF
    // --------------------------------------------------

    if (!hash_equals($csrfToken, $token)) {
        $erreurs[] = "Jeton de sécurité invalide. Rechargez la page.";
    }

    // --------------------------------------------------
    // VÉRIFICATION DU CONSOMMABLE
    // --------------------------------------------------

    if (!$idPost || $idPost < 1) {
        $erreurs[] = "Veuillez sélectionner un consommable.";
    }

    // --------------------------------------------------
    // VÉRIFICATION DE LA QUANTITÉ
    // --------------------------------------------------

    if (!ctype_digit($quantite) || (int)$quantite <= 0) {
        $erreurs[] = "La quantité doit être un entier strictement positif.";
    } elseif ((int)$quantite > 2147483647) {
        $erreurs[] = "La quantité dépasse la valeur maximale autorisée.";
    }

    // --------------------------------------------------
    // VÉRIFICATION DU MOTIF
    // --------------------------------------------------

    if ($motif === '') {
        $erreurs[] = "Le motif est obligatoire pour une sortie.";
    } elseif (mb_strlen($motif, 'UTF-8') > 255) {
        $erreurs[] = "Le motif ne doit pas dépasser 255 caractères.";
    }

    // --------------------------------------------------
    // VÉRIFICATION DE L'INTERVENTION
    // --------------------------------------------------

    $idInterventionInt = null;

    if ($idIntervention !== '') {

        $idInterventionInt = filter_var(
            $idIntervention,
            FILTER_VALIDATE_INT
        );

        if (!$idInterventionInt || $idInterventionInt < 1) {
            $erreurs[] = "L'intervention sélectionnée est invalide.";
        }
    }

    // --------------------------------------------------
    // ENREGISTREMENT
    // --------------------------------------------------

    if (empty($erreurs)) {

        try {
            $pdo->beginTransaction();

            // Verrouiller le consommable
            $stmtLock = $pdo->prepare("
                SELECT
                    id_consommable,
                    nom_consommable,
                    stock_actuel
                FROM consommable
                WHERE id_consommable = ?
                FOR UPDATE
            ");

            $stmtLock->execute([$idPost]);

            $c = $stmtLock->fetch();

            if (!$c) {
                throw new DomainException(
                    "Le consommable sélectionné n'existe plus."
                );
            }

            $stockActuel = (int)($c['stock_actuel'] ?? 0);
            $quantiteInt = (int)$quantite;

            // Vérifier le stock disponible
            if ($stockActuel < $quantiteInt) {
                throw new DomainException(
                    "Stock insuffisant. Disponible : "
                    . $stockActuel
                    . ", demandé : "
                    . $quantiteInt
                    . "."
                );
            }

            // Vérifier l'intervention si elle est renseignée
            if ($idInterventionInt !== null) {

                $stmtCheck = $pdo->prepare("
                    SELECT id_intervention
                    FROM intervention
                    WHERE id_intervention = ?
                ");

                $stmtCheck->execute([$idInterventionInt]);

                if (!$stmtCheck->fetch()) {
                    throw new DomainException(
                        "L'intervention sélectionnée n'existe plus."
                    );
                }
            }

            // --------------------------------------------------
            // INSERTION DU MOUVEMENT
            // --------------------------------------------------

            $stmtMouv = $pdo->prepare("
                INSERT INTO mouvement_consommable (
                    id_consommable,
                    id_utilisateur,
                    id_intervention,
                    type_mouvement,
                    quantite,
                    motif
                ) VALUES (
                    :id_consommable,
                    :id_utilisateur,
                    :id_intervention,
                    'Sortie',
                    :quantite,
                    :motif
                )
            ");

            $stmtMouv->execute([
                ':id_consommable' => $idPost,
                ':id_utilisateur' => (int)$_SESSION['user_id'],
                ':id_intervention' => $idInterventionInt,
                ':quantite' => $quantiteInt,
                ':motif' => $motif
            ]);

            // --------------------------------------------------
            // MISE À JOUR SÉCURISÉE DU STOCK
            // --------------------------------------------------

            $stmtStock = $pdo->prepare("
                UPDATE consommable
                SET stock_actuel = COALESCE(stock_actuel, 0) - :qte
                WHERE id_consommable = :id
                AND COALESCE(stock_actuel, 0) >= :qte_verification
            ");

            $stmtStock->execute([
                ':qte' => $quantiteInt,
                ':id' => $idPost,
                ':qte_verification' => $quantiteInt
            ]);

            // Vérifier que le stock a bien été mis à jour
            if ($stmtStock->rowCount() !== 1) {
                throw new DomainException(
                    "La sortie n'a pas pu être effectuée. "
                    . "Le stock disponible est insuffisant."
                );
            }

            // --------------------------------------------------
            // VALIDATION DE LA TRANSACTION
            // --------------------------------------------------

            $pdo->commit();

            // Renouveler le jeton CSRF
            $_SESSION['csrf_mouvement_sortie'] = bin2hex(random_bytes(32));

            // Redirection vers l'historique
            header(
                'Location: liste.php?id=' . $idPost . '&success=sortie'
            );
            exit;

        } catch (DomainException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $erreurs[] = $ex->getMessage();

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Erreur sortie mouvement : ' . $ex->getMessage());

            $erreurs[] = "Une erreur technique empêche l'enregistrement.";
        }
    }
}

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sortie de stock - DSIC</title>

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

        .header-sortie {
            background-color: #dc3545;
            color: white;
            padding: 18px 22px;
            border-radius: 12px 12px 0 0 !important;
        }
    </style>
</head>

<body>

<div class="container py-4" style="max-width: 850px;">

    <!-- EN-TÊTE -->

    <div class="d-flex justify-content-between align-items-center mb-4">

        <div>
            <h3 class="fw-bold mb-1">Sortie de stock</h3>
            <p class="text-muted mb-0">
                Enregistrer une consommation de consommable.
            </p>
        </div>

        <a href="liste.php<?= $idConsommable ? '?id=' . (int)$idConsommable : '' ?>"
           class="btn btn-outline-secondary">
            ← Retour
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

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>

    <!-- VÉRIFICATION DES CONSOMMABLES -->

    <?php if (empty($consommables)): ?>

        <div class="alert alert-warning">

            <strong>Aucun consommable disponible.</strong>

            Vous devez d'abord
            <a href="../consommables/ajouter.php">
                ajouter un consommable
            </a>.

        </div>

    <?php else: ?>

        <div class="card">

            <div class="header-sortie">
                <h5 class="mb-0">📤 Nouvelle sortie</h5>
            </div>

            <div class="card-body p-4">

                <form method="POST"
                      action="sortie.php<?= $idConsommable ? '?id=' . (int)$idConsommable : '' ?>">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($csrfToken) ?>">

                    <!-- CONSOMMABLE -->

                    <div class="mb-3">

                        <label class="form-label">
                            Consommable <span class="required">*</span>
                        </label>

                        <select name="id_consommable"
                                class="form-select"
                                required>

                            <option value="">
                                -- Sélectionner un consommable --
                            </option>

                            <?php foreach ($consommables as $c): ?>

                                <?php
                                $stock = (int)($c['stock_actuel'] ?? 0);
                                $stockInsuffisant = ($stock <= 0);
                                ?>

                                <option
                                    value="<?= (int)$c['id_consommable'] ?>"
                                    <?= (string)$idConsommablePost === (string)$c['id_consommable'] ? 'selected' : '' ?>
                                    <?= $stockInsuffisant ? 'disabled' : '' ?>>

                                    <?= e($c['nom_consommable']) ?>

                                    <?= !empty($c['type_consommable'])
                                        ? ' (' . e($c['type_consommable']) . ')'
                                        : '' ?>

                                    — Stock : <?= $stock ?>

                                    <?= $stockInsuffisant ? '⚠️ Rupture' : '' ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                        <small class="text-muted">
                            Les consommables en rupture ne peuvent pas être sélectionnés.
                        </small>

                    </div>

                    <!-- QUANTITÉ ET INTERVENTION -->

                    <div class="row g-3">

                        <div class="col-md-6">

                            <label class="form-label">
                                Quantité <span class="required">*</span>
                            </label>

                            <input type="number"
                                   name="quantite"
                                   class="form-control"
                                   value="<?= e($quantite) ?>"
                                   min="1"
                                   max="2147483647"
                                   required>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Intervention liée (optionnel)
                            </label>

                            <select name="id_intervention"
                                    class="form-select">

                                <option value="">Aucune</option>

                                <?php foreach ($interventions as $i): ?>

                                    <option
                                        value="<?= (int)$i['id_intervention'] ?>"
                                        <?= (string)$idIntervention === (string)$i['id_intervention'] ? 'selected' : '' ?>>

                                        #<?= (int)$i['id_intervention'] ?>
                                        — <?= e(mb_substr($i['description'] ?? '', 0, 50)) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                    </div>

                    <!-- MOTIF -->

                    <div class="mb-4 mt-3">

                        <label class="form-label">
                            Motif <span class="required">*</span>
                        </label>

                        <textarea name="motif"
                                  class="form-control"
                                  rows="3"
                                  maxlength="255"
                                  required
                                  placeholder="Ex : Remplacement sur PC bureau 201, réparation imprimante..."><?= e($motif) ?></textarea>

                        <small class="text-muted">
                            Décrivez la raison de cette sortie.
                        </small>

                    </div>

                    <!-- AVERTISSEMENT -->

                    <div class="alert alert-warning">

                        <strong>⚠️ Attention :</strong>

                        À la validation, le stock actuel sera automatiquement
                        diminué de la quantité saisie.

                        Cette opération est irréversible.

                    </div>

                    <hr class="my-4">

                    <!-- BOUTONS -->

                    <div class="d-flex justify-content-end gap-2">

                        <a href="liste.php<?= $idConsommable ? '?id=' . (int)$idConsommable : '' ?>"
                           class="btn btn-light border">
                            Annuler
                        </a>

                        <button type="submit" class="btn btn-danger">
                            Enregistrer la sortie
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