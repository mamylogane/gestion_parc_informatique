
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin']);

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

function dateFr($date) {
    if (empty($date)) {
        return '—';
    }

    try {
        return (new DateTime($date))->format('d/m/Y à H:i');
    } catch (Throwable $e) {
        return '—';
    }
}

// --------------------------------------------------
// IDENTIFIANT
// --------------------------------------------------

$idUtilisateur = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idUtilisateur || $idUtilisateur <= 0) {
    http_response_code(400);
    exit('Identifiant utilisateur invalide.');
}

// --------------------------------------------------
// PROTECTION : COMPTE CONNECTÉ
// --------------------------------------------------

$idConnecte = filter_var(
    $_SESSION['user_id'] ?? null,
    FILTER_VALIDATE_INT
);

if ($idConnecte && (int)$idConnecte === (int)$idUtilisateur) {
    http_response_code(403);
    exit('Vous ne pouvez pas supprimer votre propre compte.');
}

// --------------------------------------------------
// TOKEN CSRF
// --------------------------------------------------

if (
    !isset($_SESSION['csrf_utilisateur_suppr']) ||
    !is_string($_SESSION['csrf_utilisateur_suppr']) ||
    $_SESSION['csrf_utilisateur_suppr'] === ''
) {
    $_SESSION['csrf_utilisateur_suppr'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_utilisateur_suppr'];

// --------------------------------------------------
// VARIABLES
// --------------------------------------------------

$utilisateur = null;
$erreur = '';
$succes = '';
$references = [
    'interventions' => 0,
    'materiels' => 0,
    'incidents' => 0,
    'mouvements' => 0,
    'plannings' => 0
];

$peutSupprimer = false;

// --------------------------------------------------
// CHARGEMENT UTILISATEUR ET REFERENCES
// --------------------------------------------------

try {
    $requete = $pdo->prepare("
        SELECT
            u.id_utilisateur,
            u.nom_utilisateur,
            u.prenom_utilisateur,
            u.role,
            u.email_utilisateur,
            u.date_creation,
            s.nom_service
        FROM utilisateur u
        INNER JOIN service s
            ON s.id_service = u.id_service
        WHERE u.id_utilisateur = :id
        LIMIT 1
    ");

    $requete->execute([
        ':id' => $idUtilisateur
    ]);

    $utilisateur = $requete->fetch();

    if (!$utilisateur) {
        http_response_code(404);
        exit('Utilisateur introuvable.');
    }

    // Nombre d'interventions attribuées à cet utilisateur.
    $requete = $pdo->prepare("
        SELECT COUNT(*)
        FROM intervention
        WHERE id_utilisateur = :id
    ");
    $requete->execute([':id' => $idUtilisateur]);
    $references['interventions'] = (int)$requete->fetchColumn();

    // Matériels associés à cet utilisateur.
    $requete = $pdo->prepare("
        SELECT COUNT(*)
        FROM materiel
        WHERE id_utilisateur = :id
    ");
    $requete->execute([':id' => $idUtilisateur]);
    $references['materiels'] = (int)$requete->fetchColumn();

    // Incidents signalés par cet utilisateur.
    $requete = $pdo->prepare("
        SELECT COUNT(*)
        FROM incident
        WHERE id_utilisateur = :id
    ");
    $requete->execute([':id' => $idUtilisateur]);
    $references['incidents'] = (int)$requete->fetchColumn();

    // Mouvements de consommables effectués par cet utilisateur.
    $requete = $pdo->prepare("
        SELECT COUNT(*)
        FROM mouvement_consommable
        WHERE id_utilisateur = :id
    ");
    $requete->execute([':id' => $idUtilisateur]);
    $references['mouvements'] = (int)$requete->fetchColumn();

    // Plannings de maintenance attribués à cet utilisateur.
    $requete = $pdo->prepare("
        SELECT COUNT(*)
        FROM planning_maintenance
        WHERE id_utilisateur = :id
    ");
    $requete->execute([':id' => $idUtilisateur]);
    $references['plannings'] = (int)$requete->fetchColumn();

    // L'intervention possède une référence obligatoire vers l'utilisateur.
    $peutSupprimer = ($references['interventions'] === 0);

} catch (PDOException $ex) {
    error_log(
        'Erreur chargement suppression utilisateur : ' .
        $ex->getMessage()
    );

    http_response_code(500);
    exit('Impossible de charger les informations de cet utilisateur.');
}

// --------------------------------------------------
// SUPPRESSION
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $tokenPost = $_POST['csrf_token'] ?? '';
    $idPost = filter_input(INPUT_POST, 'id_utilisateur', FILTER_VALIDATE_INT);
    $confirmation = $_POST['confirmation'] ?? '';

    if (!is_string($tokenPost) || !hash_equals($csrfToken, $tokenPost)) {

        $erreur = 'La session de sécurité a expiré. Rechargez la page.';

    } elseif (!$idPost || (int)$idPost !== (int)$idUtilisateur) {

        $erreur = 'Identifiant utilisateur invalide.';

    } elseif (
        !is_string($confirmation) ||
        $confirmation !== 'oui'
    ) {

        $erreur = 'Veuillez confirmer la suppression avant de continuer.';

    } elseif (
        $idConnecte &&
        (int)$idConnecte === (int)$idUtilisateur
    ) {

        $erreur = 'Vous ne pouvez pas supprimer votre propre compte.';

    } else {

        try {
            $pdo->beginTransaction();

            // Verrouillage de l'utilisateur pendant l'opération.
            $requete = $pdo->prepare("
                SELECT id_utilisateur
                FROM utilisateur
                WHERE id_utilisateur = :id
                FOR UPDATE
            ");

            $requete->execute([
                ':id' => $idUtilisateur
            ]);

            $utilisateurVerrouille = $requete->fetch();

            if (!$utilisateurVerrouille) {
                throw new RuntimeException(
                    'Cet utilisateur n’existe plus.'
                );
            }

            // Vérification définitive des interventions.
            $requete = $pdo->prepare("
                SELECT COUNT(*)
                FROM intervention
                WHERE id_utilisateur = :id
            ");

            $requete->execute([
                ':id' => $idUtilisateur
            ]);

            $nombreInterventions = (int)$requete->fetchColumn();

            if ($nombreInterventions > 0) {
                throw new DomainException(
                    'Suppression impossible : cet utilisateur est associé à ' .
                    $nombreInterventions .
                    ' intervention(s). Pour préserver leur historique, ' .
                    'son compte doit être conservé.'
                );
            }

            // Suppression du compte.
            // Les références facultatives seront mises à NULL
            // automatiquement par les clés étrangères du SQL.
            $requete = $pdo->prepare("
                DELETE FROM utilisateur
                WHERE id_utilisateur = :id
            ");

            $requete->execute([
                ':id' => $idUtilisateur
            ]);

            if ($requete->rowCount() !== 1) {
                throw new RuntimeException(
                    'La suppression du compte a échoué.'
                );
            }

            $pdo->commit();

            unset($_SESSION['csrf_utilisateur_suppr']);

            header('Location: liste.php?success=supprime');
            exit;

        } catch (DomainException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $erreur = $ex->getMessage();

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erreur suppression utilisateur : ' .
                $ex->getMessage()
            );

            $erreur = 'Une erreur est survenue pendant la suppression. ' .
                      'Aucune modification n’a été validée.';
        }
    }
}

// --------------------------------------------------
// ETAT FINAL DE SUPPRESSION
// --------------------------------------------------

$peutSupprimer = ($references['interventions'] === 0);

$initiales = '';

if (function_exists('mb_substr')) {
    $initiales =
        mb_strtoupper(mb_substr($utilisateur['prenom_utilisateur'], 0, 1)) .
        mb_strtoupper(mb_substr($utilisateur['nom_utilisateur'], 0, 1));
} else {
    $initiales =
        strtoupper(substr($utilisateur['prenom_utilisateur'], 0, 1)) .
        strtoupper(substr($utilisateur['nom_utilisateur'], 0, 1));
}

$roleLabels = [
    'Admin' => 'Administrateur',
    'Technicien' => 'Technicien',
    'Agent' => 'Agent'
];

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Supprimer un utilisateur</title>

    <link rel="stylesheet" href="../../assets/bootstrap/css/bootstrap.min.css">

    <style>
        body {
            background: #f5f7fb;
        }

        .page-container {
            max-width: 850px;
            margin: 35px auto;
        }

        .main-card {
            border: none;
            border-radius: 14px;
            overflow: hidden;
        }

        .card-header-custom {
            background: #dc3545;
            color: white;
            padding: 20px 24px;
        }

        .avatar {
            width: 65px;
            height: 65px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #e9ecef;
            color: #343a40;
            font-size: 21px;
            font-weight: 700;
            flex-shrink: 0;
        }

        .info-label {
            color: #6c757d;
            font-size: 13px;
            margin-bottom: 4px;
        }

        .info-value {
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .reference-box {
            border: 1px solid #dee2e6;
            border-radius: 10px;
            padding: 16px;
            height: 100%;
        }

        .reference-number {
            font-size: 23px;
            font-weight: 700;
        }

        .warning-box {
            background: #fff3cd;
            border: 1px solid #ffecb5;
            border-radius: 10px;
            padding: 15px;
        }

        .danger-box {
            background: #f8d7da;
            border: 1px solid #f5c2c7;
            border-radius: 10px;
            padding: 15px;
        }

        .action-buttons {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
    </style>
</head>

<body>

<div class="container page-container">

    <div class="card shadow-sm main-card">

        <div class="card-header-custom">
            <h4 class="mb-1">
                <i class="me-2">⚠</i>
                Suppression d'un utilisateur
            </h4>

            <small>
                Vérifiez les informations avant de confirmer cette opération.
            </small>
        </div>

        <div class="card-body p-4">

            <?php if ($erreur): ?>
                <div class="alert alert-danger" role="alert">
                    <?= e($erreur) ?>
                </div>
            <?php endif; ?>

            <div class="d-flex align-items-center gap-3 mb-4">

                <div class="avatar">
                    <?= e($initiales) ?>
                </div>

                <div>
                    <h5 class="mb-1">
                        <?= e($utilisateur['prenom_utilisateur']) ?>
                        <?= e($utilisateur['nom_utilisateur']) ?>
                    </h5>

                    <div class="text-muted">
                        <?= e($utilisateur['email_utilisateur']) ?>
                    </div>

                    <span class="badge bg-primary mt-2">
                        <?= e($roleLabels[$utilisateur['role']] ?? $utilisateur['role']) ?>
                    </span>
                </div>

            </div>

            <hr>

            <h6 class="fw-bold mb-3">
                Informations du compte
            </h6>

            <div class="row g-3 mb-4">

                <div class="col-md-6">
                    <div class="info-label">Identifiant</div>
                    <div class="info-value">
                        #<?= e($utilisateur['id_utilisateur']) ?>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="info-label">Service</div>
                    <div class="info-value">
                        <?= e($utilisateur['nom_service']) ?>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="info-label">Date de création</div>
                    <div class="info-value">
                        <?= e(dateFr($utilisateur['date_creation'])) ?>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="info-label">Rôle</div>
                    <div class="info-value">
                        <?= e($roleLabels[$utilisateur['role']] ?? $utilisateur['role']) ?>
                    </div>
                </div>

            </div>

            <hr>

            <h6 class="fw-bold mb-3">
                Enregistrements associés
            </h6>

            <div class="row g-3 mb-4">

                <div class="col-6 col-md-4">
                    <div class="reference-box">
                        <div class="info-label">Interventions</div>
                        <div class="reference-number text-danger">
                            <?= e($references['interventions']) ?>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-md-4">
                    <div class="reference-box">
                        <div class="info-label">Matériels</div>
                        <div class="reference-number">
                            <?= e($references['materiels']) ?>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-md-4">
                    <div class="reference-box">
                        <div class="info-label">Incidents</div>
                        <div class="reference-number">
                            <?= e($references['incidents']) ?>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-md-6">
                    <div class="reference-box">
                        <div class="info-label">Mouvements de consommables</div>
                        <div class="reference-number">
                            <?= e($references['mouvements']) ?>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-md-6">
                    <div class="reference-box">
                        <div class="info-label">Plannings de maintenance</div>
                        <div class="reference-number">
                            <?= e($references['plannings']) ?>
                        </div>
                    </div>
                </div>

            </div>

            <?php if (!$peutSupprimer): ?>

                <div class="danger-box mb-4">
                    <h6 class="fw-bold text-danger">
                        Suppression impossible
                    </h6>

                    <p class="mb-0">
                        Cet utilisateur est associé à
                        <strong><?= e($references['interventions']) ?></strong>
                        intervention(s).

                        Le système conserve ces interventions et leur
                        attribution pour préserver l'historique technique.
                        Vous devez conserver ce compte.
                    </p>
                </div>

            <?php else: ?>

                <?php
                $totalReferencesOptionnelles =
                    $references['materiels'] +
                    $references['incidents'] +
                    $references['mouvements'] +
                    $references['plannings'];
                ?>

                <?php if ($totalReferencesOptionnelles > 0): ?>

                    <div class="warning-box mb-4">
                        <h6 class="fw-bold">
                            Attention : références associées
                        </h6>

                        <p class="mb-0">
                            Après suppression du compte, les matériels,
                            incidents, mouvements de consommables et
                            plannings existants seront conservés.

                            Leur référence à cet utilisateur sera
                            automatiquement mise à NULL par la base
                            de données.
                        </p>
                    </div>

                <?php endif; ?>

                <div class="danger-box mb-4">
                    <strong>Confirmer la suppression ?</strong>

                    <p class="mb-0 mt-2">
                        Cette opération supprimera définitivement le compte
                        utilisateur. Elle ne pourra pas être annulée.
                    </p>
                </div>

                <form method="POST" action="supprimer.php?id=<?= (int)$idUtilisateur ?>">

                    <input
                        type="hidden"
                        name="id_utilisateur"
                        value="<?= (int)$idUtilisateur ?>"
                    >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($csrfToken) ?>"
                    >

                    <div class="form-check mb-4">
                        <input
                            class="form-check-input"
                            type="checkbox"
                            name="confirmation"
                            value="oui"
                            id="confirmation"
                            required
                        >

                        <label class="form-check-label" for="confirmation">
                            Je confirme vouloir supprimer définitivement
                            ce compte utilisateur.
                        </label>
                    </div>

                    <div class="action-buttons">

                        <a href="liste.php" class="btn btn-outline-secondary">
                            ← Annuler
                        </a>

                        <button
                            type="submit"
                            class="btn btn-danger"
                        >
                            Supprimer le compte
                        </button>

                    </div>

                </form>

            <?php endif; ?>

            <?php if (!$peutSupprimer): ?>
                <div class="action-buttons">
                    <a href="liste.php" class="btn btn-outline-secondary">
                        ← Retour à la liste
                    </a>
                </div>
            <?php endif; ?>

        </div>
    </div>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>
