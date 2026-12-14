
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien']);

date_default_timezone_set('Indian/Antananarivo');

// --------------------------------------------------
// FONCTIONS
// --------------------------------------------------

function e($valeur)
{
    return htmlspecialchars(
        (string)($valeur ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function compterDependances(PDO $pdo, int $id): array
{
    $tables = [
        'incidents' => [
            'table' => 'incident',
            'label' => 'Incidents',
        ],
        'interventions' => [
            'table' => 'intervention',
            'label' => 'Interventions',
        ],
        'composants' => [
            'table' => 'composant',
            'label' => 'Composants',
        ],
        'consommations' => [
            'table' => 'utiliser',
            'label' => 'Utilisations de consommables',
        ],
        'maintenances' => [
            'table' => 'planning_maintenance',
            'label' => 'Planifications de maintenance',
        ],
    ];

    $resultat = [];

    foreach ($tables as $cle => $info) {
        $sql = "SELECT COUNT(*) FROM `{$info['table']}`
                WHERE id_materiel = ?";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$id]);

        $resultat[$cle] = [
            'label' => $info['label'],
            'nombre' => (int)$stmt->fetchColumn(),
        ];
    }

    return $resultat;
}

// --------------------------------------------------
// IDENTIFIANT DU MATERIEL
// --------------------------------------------------

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header('Location: liste.php');
    exit;
}

// --------------------------------------------------
// SECURITE CSRF
// --------------------------------------------------

if (empty($_SESSION['csrf_materiel_suppr'])) {
    $_SESSION['csrf_materiel_suppr'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_materiel_suppr'];

$erreur = '';
$succes = '';

// --------------------------------------------------
// TRAITEMENT DE LA SUPPRESSION
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idPost = filter_input(INPUT_POST, 'id_materiel', FILTER_VALIDATE_INT);
    $token = $_POST['csrf_token'] ?? '';
    $confirmation = $_POST['confirmation'] ?? '';

    if (!$idPost || $idPost !== $id) {
        $erreur = "Identifiant du matériel invalide.";

    } elseif (!is_string($token) ||
        !hash_equals($csrfToken, $token)) {

        $erreur = "Jeton de sécurité invalide. Rechargez la page.";

    } elseif ($confirmation !== 'oui') {

        $erreur = "Veuillez confirmer la suppression.";

    } else {

        try {
            $pdo->beginTransaction();

            // Verrouillage du matériel
            $stmt = $pdo->prepare("
                SELECT id_materiel
                FROM materiel
                WHERE id_materiel = ?
                FOR UPDATE
            ");

            $stmt->execute([$id]);

            if (!$stmt->fetch()) {
                throw new DomainException(
                    "Ce matériel n'existe plus."
                );
            }

            // Vérification de toutes les dépendances
            $dependances = compterDependances($pdo, $id);

            $totalDependances = 0;

            foreach ($dependances as $dependance) {
                $totalDependances += $dependance['nombre'];
            }

            if ($totalDependances > 0) {

                $pdo->rollBack();

                $erreur = "Suppression impossible : ce matériel possède "
                    . "des enregistrements associés. "
                    . "Aucune donnée liée n'a été supprimée.";

            } else {

                // Suppression uniquement du matériel
                $stmt = $pdo->prepare("
                    DELETE FROM materiel
                    WHERE id_materiel = ?
                ");

                $stmt->execute([$id]);

                if ($stmt->rowCount() !== 1) {
                    throw new DomainException(
                        "La suppression du matériel n'a pas pu être effectuée."
                    );
                }

                $pdo->commit();

                unset($_SESSION['csrf_materiel_suppr']);

                header('Location: liste.php?success=supprime');
                exit;
            }

        } catch (DomainException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $erreur = $e->getMessage();

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erreur suppression matériel ID ' . $id . ' : '
                . $e->getMessage()
            );

            $erreur = "Une erreur technique empêche la suppression. "
                . "Aucune modification n'a été confirmée.";

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erreur inattendue suppression matériel ID ' . $id
                . ' : ' . $e->getMessage()
            );

            $erreur = "Une erreur inattendue est survenue.";
        }
    }
}

// --------------------------------------------------
// CHARGEMENT DU MATERIEL
// --------------------------------------------------

try {
    $stmt = $pdo->prepare("
        SELECT
            m.id_materiel,
            m.type_materiel,
            m.marque,
            m.modele,
            m.numero_inventaire,
            m.numero_serie,
            m.etat,
            m.date_acquisition,
            s.nom_service,
            s.numero_bureau,
            f.nom_fournisseur,
            u.nom_utilisateur,
            u.prenom_utilisateur

        FROM materiel m

        LEFT JOIN service s
            ON m.id_service = s.id_service

        INNER JOIN fournisseur f
            ON m.id_fournisseur = f.id_fournisseur

        LEFT JOIN utilisateur u
            ON m.id_utilisateur = u.id_utilisateur

        WHERE m.id_materiel = ?
    ");

    $stmt->execute([$id]);

    $materiel = $stmt->fetch();

    if (!$materiel) {
        header('Location: liste.php?error=introuvable');
        exit;
    }

    // Dépendances actuelles
    $dependances = compterDependances($pdo, $id);

    $totalDependances = 0;

    foreach ($dependances as $dependance) {
        $totalDependances += $dependance['nombre'];
    }

} catch (PDOException $e) {

    error_log(
        'Erreur chargement suppression matériel ID ' . $id
        . ' : ' . $e->getMessage()
    );

    http_response_code(500);

    die("Impossible de charger les informations du matériel.");
}

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Supprimer un matériel</title>

    <link rel="stylesheet"
          href="../../assets/bootstrap/css/bootstrap.min.css">
</head>

<body class="bg-light">

<div class="container py-5">

    <div class="row justify-content-center">
        <div class="col-lg-8">

            <div class="card shadow-sm border-0">

                <div class="card-header bg-danger text-white">
                    <h4 class="mb-0">
                        Suppression d'un matériel
                    </h4>
                </div>

                <div class="card-body">

                    <?php if ($erreur !== ''): ?>
                        <div class="alert alert-danger">
                            <?= e($erreur) ?>
                        </div>
                    <?php endif; ?>

                    <p class="text-muted">
                        Vérifiez les informations avant de confirmer
                        cette opération.
                    </p>

                    <div class="border rounded p-3 mb-4 bg-white">

                        <h5 class="mb-3">
                            Informations du matériel
                        </h5>

                        <div class="row mb-2">
                            <div class="col-sm-5 fw-bold">
                                Numéro d'inventaire
                            </div>
                            <div class="col-sm-7">
                                <?= e($materiel['numero_inventaire']) ?>
                            </div>
                        </div>

                        <div class="row mb-2">
                            <div class="col-sm-5 fw-bold">
                                Type
                            </div>
                            <div class="col-sm-7">
                                <?= e($materiel['type_materiel']) ?>
                            </div>
                        </div>

                        <div class="row mb-2">
                            <div class="col-sm-5 fw-bold">
                                Marque / Modèle
                            </div>
                            <div class="col-sm-7">
                                <?= e($materiel['marque']) ?>
                                <?= e($materiel['modele']) ?>
                            </div>
                        </div>

                        <div class="row mb-2">
                            <div class="col-sm-5 fw-bold">
                                Numéro de série
                            </div>
                            <div class="col-sm-7">
                                <?= e($materiel['numero_serie']) ?>
                            </div>
                        </div>

                        <div class="row mb-2">
                            <div class="col-sm-5 fw-bold">
                                État
                            </div>
                            <div class="col-sm-7">
                                <?= e($materiel['etat']) ?>
                            </div>
                        </div>

                        <div class="row mb-2">
                            <div class="col-sm-5 fw-bold">
                                Service
                            </div>
                            <div class="col-sm-7">
                                <?= e($materiel['nom_service'] ?? 'Non affecté') ?>
                            </div>
                        </div>

                        <div class="row mb-2">
                            <div class="col-sm-5 fw-bold">
                                Fournisseur
                            </div>
                            <div class="col-sm-7">
                                <?= e($materiel['nom_fournisseur']) ?>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-sm-5 fw-bold">
                                Utilisateur
                            </div>
                            <div class="col-sm-7">
                                <?php
                                $utilisateur = trim(
                                    ($materiel['prenom_utilisateur'] ?? '')
                                    . ' '
                                    . ($materiel['nom_utilisateur'] ?? '')
                                );
                                ?>
                                <?= e($utilisateur !== '' ? $utilisateur : 'Non affecté') ?>
                            </div>
                        </div>

                    </div>

                    <h5 class="mb-3">
                        Vérification des données associées
                    </h5>

                    <div class="border rounded p-3 mb-4 bg-white">

                        <?php foreach ($dependances as $dependance): ?>

                            <div class="d-flex justify-content-between
                                        align-items-center mb-2">

                                <span>
                                    <?= e($dependance['label']) ?>
                                </span>

                                <span class="badge
                                    <?= $dependance['nombre'] > 0
                                        ? 'bg-danger'
                                        : 'bg-success' ?>">

                                    <?= $dependance['nombre'] ?>

                                </span>

                            </div>

                        <?php endforeach; ?>

                        <hr>

                        <?php if ($totalDependances > 0): ?>

                            <div class="alert alert-warning mb-0">
                                <strong>Suppression bloquée.</strong>
                                Ce matériel possède des données associées.
                                Pour préserver l'historique et les relations
                                de la base, sa suppression est interdite.
                            </div>

                        <?php else: ?>

                            <div class="alert alert-success mb-0">
                                Aucune donnée associée n'a été trouvée.
                                La suppression peut être effectuée.
                            </div>

                        <?php endif; ?>

                    </div>

                    <form method="POST"
                          action="supprimer.php?id=<?= (int)$id ?>">

                        <input type="hidden"
                               name="id_materiel"
                               value="<?= (int)$id ?>">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e($csrfToken) ?>">

                        <?php if ($totalDependances === 0): ?>

                            <div class="form-check mb-3">

                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    name="confirmation"
                                    value="oui"
                                    id="confirmation"
                                    required
                                >

                                <label class="form-check-label"
                                       for="confirmation">

                                    Je confirme vouloir supprimer
                                    définitivement ce matériel.

                                </label>

                            </div>

                        <?php endif; ?>

                        <div class="d-flex justify-content-between">

                            <a href="liste.php"
                               class="btn btn-secondary">

                                Annuler

                            </a>

                            <?php if ($totalDependances === 0): ?>

                                <button type="submit"
                                        class="btn btn-danger">

                                    Confirmer la suppression

                                </button>

                            <?php else: ?>

                                <button type="button"
                                        class="btn btn-danger"
                                        disabled>

                                    Suppression impossible

                                </button>

                            <?php endif; ?>

                        </div>

                    </form>

                </div>
            </div>

        </div>
    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>