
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
// CSRF
// --------------------------------------------------

if (empty($_SESSION['csrf_utiliser_ajout'])) {
    $_SESSION['csrf_utiliser_ajout'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_utiliser_ajout'];

// --------------------------------------------------
// CHARGEMENT DES LISTES
// --------------------------------------------------

$materiels = [];
$consommables = [];

try {
    $materiels = $pdo->query("
        SELECT
            id_materiel,
            numero_inventaire,
            type_materiel,
            marque
        FROM materiel
        ORDER BY numero_inventaire ASC
    ")->fetchAll();

    $consommables = $pdo->query("
        SELECT
            id_consommable,
            nom_consommable,
            type_consommable,
            stock_actuel
        FROM consommable
        ORDER BY nom_consommable ASC
    ")->fetchAll();

} catch (PDOException $ex) {
    error_log('Erreur chargement utiliser : ' . $ex->getMessage());
    http_response_code(500);
    die('Impossible de charger les données.');
}

// --------------------------------------------------
// VARIABLES
// --------------------------------------------------

$erreurs = [];

$idMateriel = '';
$idConsommable = '';
$quantite = '1';

// --------------------------------------------------
// TRAITEMENT DU FORMULAIRE
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idMateriel = postString('id_materiel');
    $idConsommable = postString('id_consommable');
    $quantite = postString('quantite_utilisee');
    $token = postString('csrf_token');

    // 1. Vérification CSRF

    if (
        $token === '' ||
        !hash_equals($csrfToken, $token)
    ) {
        $erreurs[] = "Jeton de sécurité invalide. Rechargez la page.";
    }

    // 2. Validation des identifiants

    $idMatInt = filter_var($idMateriel, FILTER_VALIDATE_INT);
    $idConsInt = filter_var($idConsommable, FILTER_VALIDATE_INT);

    if ($idMatInt === false || $idMatInt < 1) {
        $erreurs[] = "Veuillez sélectionner un matériel valide.";
    }

    if ($idConsInt === false || $idConsInt < 1) {
        $erreurs[] = "Veuillez sélectionner un consommable valide.";
    }

    // 3. Validation de la quantité

    if (
        $quantite === '' ||
        !ctype_digit($quantite) ||
        (int)$quantite < 1
    ) {
        $erreurs[] = "La quantité doit être un nombre entier supérieur à 0.";

    } elseif ((int)$quantite > 2147483647) {
        $erreurs[] = "La quantité dépasse la valeur maximale autorisée.";
    }

    // 4. Vérification de l'utilisateur connecté

    $idUtilisateur = filter_var(
        $_SESSION['user_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if ($idUtilisateur === false || $idUtilisateur < 1) {
        $erreurs[] = "Utilisateur connecté invalide.";
    }

    // --------------------------------------------------
    // ENREGISTREMENT AVEC TRANSACTION
    // --------------------------------------------------

    if (empty($erreurs)) {

        $qte = (int)$quantite;

        try {

            $pdo->beginTransaction();

            // 1. Vérifier que le matériel existe

            $stmtMat = $pdo->prepare("
                SELECT id_materiel
                FROM materiel
                WHERE id_materiel = :id
                FOR UPDATE
            ");

            $stmtMat->execute([
                ':id' => $idMatInt
            ]);

            if (!$stmtMat->fetch()) {
                throw new RuntimeException(
                    "Le matériel sélectionné n'existe plus."
                );
            }

            // 2. Vérifier et verrouiller le stock

            $stmtStock = $pdo->prepare("
                SELECT stock_actuel
                FROM consommable
                WHERE id_consommable = :id
                FOR UPDATE
            ");

            $stmtStock->execute([
                ':id' => $idConsInt
            ]);

            $consommable = $stmtStock->fetch();

            if (!$consommable) {
                throw new RuntimeException(
                    "Le consommable sélectionné n'existe plus."
                );
            }

            $stockActuel = (int)$consommable['stock_actuel'];

            if ($stockActuel < $qte) {
                throw new RuntimeException(
                    "Stock insuffisant. Stock disponible : "
                    . $stockActuel . " unité(s)."
                );
            }

            // 3. Mettre à jour le stock

            $stmtUpdateStock = $pdo->prepare("
                UPDATE consommable
                SET stock_actuel = stock_actuel - :qte
                WHERE id_consommable = :id
                  AND stock_actuel >= :qte_verification
            ");

            $stmtUpdateStock->execute([
                ':qte' => $qte,
                ':id' => $idConsInt,
                ':qte_verification' => $qte
            ]);

            if ($stmtUpdateStock->rowCount() !== 1) {
                throw new RuntimeException(
                    "Impossible de mettre à jour le stock."
                );
            }

            // 4. Enregistrer ou cumuler l'association matériel-consommable

            $stmtUtiliser = $pdo->prepare("
                INSERT INTO utiliser (
                    id_materiel,
                    id_consommable,
                    quantite_utilisee
                )
                VALUES (
                    :id_mat,
                    :id_cons,
                    :qte
                )
                ON DUPLICATE KEY UPDATE
                    quantite_utilisee =
                    quantite_utilisee + VALUES(quantite_utilisee)
            ");

            $stmtUtiliser->execute([
                ':id_mat' => $idMatInt,
                ':id_cons' => $idConsInt,
                ':qte' => $qte
            ]);

            // 5. Enregistrer le mouvement de sortie

            $stmtMouvement = $pdo->prepare("
                INSERT INTO mouvement_consommable (
                    id_consommable,
                    id_utilisateur,
                    id_intervention,
                    type_mouvement,
                    quantite,
                    motif
                )
                VALUES (
                    :id_cons,
                    :id_user,
                    NULL,
                    'Sortie',
                    :qte,
                    NULL
                )
            ");

            $stmtMouvement->execute([
                ':id_cons' => $idConsInt,
                ':id_user' => $idUtilisateur,
                ':qte' => $qte
            ]);

            // 6. Valider toutes les opérations

            $pdo->commit();

            // Renouveler le jeton CSRF

            $_SESSION['csrf_utiliser_ajout'] =
                bin2hex(random_bytes(32));

            header('Location: liste.php?success=ajoute');
            exit;

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erreur ajout utiliser : ' . $ex->getMessage()
            );

            if ($ex instanceof RuntimeException) {
                $erreurs[] = $ex->getMessage();
            } elseif ($ex instanceof PDOException && $ex->getCode() === '23000') {
                $erreurs[] = "Une contrainte de la base de données empêche cet enregistrement.";
            } else {
                $erreurs[] = "Une erreur est survenue lors de l'enregistrement.";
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

    <title>Nouvelle association - DSIC</title>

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
    </style>
</head>

<body>

<div class="container py-4" style="max-width: 800px;">

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">

        <div>
            <h3 class="fw-bold mb-1">Nouvelle association</h3>
            <p class="text-muted mb-0">
                Enregistrer l'utilisation d'un consommable sur un matériel.
            </p>
        </div>

        <a href="liste.php" class="btn btn-outline-secondary">
            ← Retour à la liste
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

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
            ></button>

        </div>

    <?php endif; ?>

    <div class="card">

        <div class="card-body p-4">

            <form method="POST" action="ajouter.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($csrfToken) ?>"
                >

                <div class="row g-3">

                    <div class="col-md-6">

                        <label class="form-label">
                            Matériel <span class="required">*</span>
                        </label>

                        <select
                            name="id_materiel"
                            class="form-select"
                            required
                        >

                            <option value="">
                                -- Sélectionner un matériel --
                            </option>

                            <?php foreach ($materiels as $m): ?>

                                <option
                                    value="<?= (int)$m['id_materiel'] ?>"
                                    <?= (string)$idMateriel === (string)$m['id_materiel'] ? 'selected' : '' ?>
                                >
                                    <?= e($m['numero_inventaire'] ?: 'Sans numéro') ?>
                                    -
                                    <?= e($m['type_materiel']) ?>
                                    <?= e($m['marque']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-6">

                        <label class="form-label">
                            Consommable <span class="required">*</span>
                        </label>

                        <select
                            name="id_consommable"
                            class="form-select"
                            required
                        >

                            <option value="">
                                -- Sélectionner un consommable --
                            </option>

                            <?php foreach ($consommables as $c): ?>

                                <option
                                    value="<?= (int)$c['id_consommable'] ?>"
                                    <?= (string)$idConsommable === (string)$c['id_consommable'] ? 'selected' : '' ?>
                                >
                                    <?= e($c['nom_consommable']) ?>
                                    (Stock : <?= (int)$c['stock_actuel'] ?>)
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-4">

                        <label class="form-label">
                            Quantité utilisée <span class="required">*</span>
                        </label>

                        <input
                            type="number"
                            name="quantite_utilisee"
                            class="form-control"
                            value="<?= e($quantite) ?>"
                            min="1"
                            max="2147483647"
                            required
                        >

                        <small class="text-muted">
                            Nombre d'unités consommées.
                        </small>

                    </div>

                </div>

                <hr class="my-4">

                <div class="d-flex justify-content-end gap-2">

                    <a href="liste.php" class="btn btn-light border">
                        Annuler
                    </a>

                    <button type="submit" class="btn btn-primary">
                        Enregistrer l'utilisation
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>