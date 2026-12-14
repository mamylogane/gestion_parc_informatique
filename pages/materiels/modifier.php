
<?php
require_once '../../includes/auth.php';
verifierRole(['Admin', 'Technicien']);

require_once '../../config/connexion.php';

date_default_timezone_set('Indian/Antananarivo');

/* =========================================================
   FONCTIONS UTILITAIRES
========================================================= */

function e($valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function postString(string $nom): string
{
    return isset($_POST[$nom]) && is_string($_POST[$nom])
        ? trim($_POST[$nom])
        : '';
}

function longueurTexte(string $texte): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($texte, 'UTF-8')
        : strlen($texte);
}

function dateValide(string $date, bool $obligatoire = false): bool
{
    if ($date === '') {
        return !$obligatoire;
    }

    $objetDate = DateTime::createFromFormat('!Y-m-d', $date);

    return $objetDate !== false
        && $objetDate->format('Y-m-d') === $date;
}

function referenceExiste(PDO $pdo, string $table, string $colonne, int $id): bool
{
    $tablesAutorisees = [
        'service' => 'id_service',
        'fournisseur' => 'id_fournisseur',
        'utilisateur' => 'id_utilisateur'
    ];

    if (
        !isset($tablesAutorisees[$table])
        || $tablesAutorisees[$table] !== $colonne
    ) {
        return false;
    }

    $requete = $pdo->prepare(
        "SELECT COUNT(*) FROM `$table` WHERE `$colonne` = ?"
    );
    $requete->execute([$id]);

    return (int)$requete->fetchColumn() > 0;
}

function valeurUniqueExiste(
    PDO $pdo,
    string $colonne,
    string $valeur,
    int $idMateriel
): bool {
    $colonnesAutorisees = [
        'numero_inventaire',
        'numero_serie',
        'qr_code'
    ];

    if (!in_array($colonne, $colonnesAutorisees, true)) {
        return false;
    }

    $requete = $pdo->prepare(
        "SELECT COUNT(*) FROM materiel
         WHERE `$colonne` = ?
         AND id_materiel != ?"
    );

    $requete->execute([$valeur, $idMateriel]);

    return (int)$requete->fetchColumn() > 0;
}

/* =========================================================
   VERIFICATION DE L'IDENTIFIANT
========================================================= */

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header('Location: liste.php');
    exit;
}

/* =========================================================
   CHARGEMENT DU MATERIEL
========================================================= */

try {
    $requete = $pdo->prepare(
        "SELECT * FROM materiel WHERE id_materiel = ?"
    );
    $requete->execute([$id]);

    $materiel = $requete->fetch();

    if (!$materiel) {
        header('Location: liste.php?erreur=introuvable');
        exit;
    }

    /* Chargement des listes de référence */

    $services = $pdo->query(
        "SELECT id_service, nom_service
         FROM service
         ORDER BY nom_service"
    )->fetchAll();

    $fournisseurs = $pdo->query(
        "SELECT id_fournisseur, nom_fournisseur
         FROM fournisseur
         ORDER BY nom_fournisseur"
    )->fetchAll();

    $utilisateurs = $pdo->query(
        "SELECT id_utilisateur, nom_utilisateur, prenom_utilisateur
         FROM utilisateur
         ORDER BY nom_utilisateur, prenom_utilisateur"
    )->fetchAll();

} catch (PDOException $e) {
    error_log('Erreur chargement modification matériel : ' . $e->getMessage());
    http_response_code(500);
    exit('Une erreur est survenue lors du chargement des informations.');
}

/* =========================================================
   INITIALISATION DU FORMULAIRE
========================================================= */

$donnees = $materiel;

$donnees['id_service'] = (string)($materiel['id_service'] ?? '');
$donnees['id_fournisseur'] = (string)($materiel['id_fournisseur'] ?? '');
$donnees['id_utilisateur'] = (string)($materiel['id_utilisateur'] ?? '');

if (empty($_SESSION['csrf_materiel_modif'])) {
    $_SESSION['csrf_materiel_modif'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_materiel_modif'];

$erreurs = [];

/* =========================================================
   TRAITEMENT DU FORMULAIRE
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* Récupération des données */

    $champs = [
        'type_materiel',
        'marque',
        'modele',
        'numero_inventaire',
        'numero_serie',
        'qr_code',
        'systeme_exploitation',
        'antivirus',
        'date_maj_os',
        'date_maj_antivirus',
        'etat',
        'date_acquisition',
        'date_fin_garantie',
        'id_service',
        'id_fournisseur',
        'id_utilisateur',
        'observations'
    ];

    foreach ($champs as $champ) {
        $donnees[$champ] = postString($champ);
    }

    /* Vérification de l'identifiant du formulaire */

    $idPost = filter_input(INPUT_POST, 'id_materiel', FILTER_VALIDATE_INT);

    if (!$idPost || $idPost !== $id) {
        $erreurs[] = "Identifiant du matériel invalide.";
    }

    /* Vérification CSRF */

    $tokenPost = postString('csrf_token');

    if (
        $tokenPost === ''
        || !hash_equals($csrfToken, $tokenPost)
    ) {
        $erreurs[] = "Votre session a expiré. Veuillez réessayer.";
    }

    /* Champs obligatoires */

    if ($donnees['type_materiel'] === '') {
        $erreurs[] = "Le type de matériel est obligatoire.";
    }

    if ($donnees['numero_inventaire'] === '') {
        $erreurs[] = "Le numéro d'inventaire est obligatoire.";
    }

    if ($donnees['id_fournisseur'] === '') {
        $erreurs[] = "Veuillez sélectionner un fournisseur.";
    }

    if ($donnees['date_acquisition'] === '') {
        $erreurs[] = "La date d'acquisition est obligatoire.";
    }

    /* Vérification des longueurs */

    $limites = [
        'type_materiel' => 100,
        'marque' => 100,
        'modele' => 100,
        'numero_inventaire' => 100,
        'numero_serie' => 150,
        'qr_code' => 255,
        'systeme_exploitation' => 100,
        'antivirus' => 100
    ];

    foreach ($limites as $champ => $limite) {
        if (longueurTexte($donnees[$champ]) > $limite) {
            $erreurs[] = "Le champ " . str_replace('_', ' ', $champ)
                . " dépasse la longueur autorisée de $limite caractères.";
        }
    }

    if (longueurTexte($donnees['observations']) > 10000) {
        $erreurs[] = "Les observations ne doivent pas dépasser 10 000 caractères.";
    }

    /* Vérification de l'état */

    $etatsAutorises = [
        'Fonctionnel',
        'A_reparer',
        'Hors_service'
    ];

    if (!in_array($donnees['etat'], $etatsAutorises, true)) {
        $erreurs[] = "L'état du matériel sélectionné est invalide.";
    }

    /* Vérification des dates */

    $dates = [
        'date_acquisition' => true,
        'date_fin_garantie' => false,
        'date_maj_os' => false,
        'date_maj_antivirus' => false
    ];

    foreach ($dates as $champ => $obligatoire) {
        if (!dateValide($donnees[$champ], $obligatoire)) {
            $erreurs[] = "La date " . str_replace('_', ' ', $champ) . " est invalide.";
        }
    }

    if (
        dateValide($donnees['date_acquisition'], true)
        && dateValide($donnees['date_fin_garantie'])
        && $donnees['date_fin_garantie'] !== ''
        && $donnees['date_fin_garantie'] < $donnees['date_acquisition']
    ) {
        $erreurs[] = "La date de fin de garantie ne peut pas être antérieure à la date d'acquisition.";
    }

    /* Vérification des identifiants */

    $idService = null;
    $idFournisseur = null;
    $idUtilisateur = null;

    if ($donnees['id_service'] !== '') {
        $idService = filter_var($donnees['id_service'], FILTER_VALIDATE_INT);

        if (
            !$idService
            || $idService <= 0
            || !referenceExiste($pdo, 'service', 'id_service', (int)$idService)
        ) {
            $erreurs[] = "Le service sélectionné est invalide.";
        }
    }

    if ($donnees['id_fournisseur'] !== '') {
        $idFournisseur = filter_var(
            $donnees['id_fournisseur'],
            FILTER_VALIDATE_INT
        );

        if (
            !$idFournisseur
            || $idFournisseur <= 0
            || !referenceExiste(
                $pdo,
                'fournisseur',
                'id_fournisseur',
                (int)$idFournisseur
            )
        ) {
            $erreurs[] = "Le fournisseur sélectionné est invalide.";
        }
    }

    if ($donnees['id_utilisateur'] !== '') {
        $idUtilisateur = filter_var(
            $donnees['id_utilisateur'],
            FILTER_VALIDATE_INT
        );

        if (
            !$idUtilisateur
            || $idUtilisateur <= 0
            || !referenceExiste(
                $pdo,
                'utilisateur',
                'id_utilisateur',
                (int)$idUtilisateur
            )
        ) {
            $erreurs[] = "L'utilisateur sélectionné est invalide.";
        }
    }

    /* Vérification des valeurs uniques */

    if (
        $donnees['numero_inventaire'] !== ''
        && valeurUniqueExiste(
            $pdo,
            'numero_inventaire',
            $donnees['numero_inventaire'],
            $id
        )
    ) {
        $erreurs[] = "Ce numéro d'inventaire est déjà utilisé.";
    }

    if (
        $donnees['numero_serie'] !== ''
        && valeurUniqueExiste(
            $pdo,
            'numero_serie',
            $donnees['numero_serie'],
            $id
        )
    ) {
        $erreurs[] = "Ce numéro de série est déjà utilisé.";
    }

    if (
        $donnees['qr_code'] !== ''
        && valeurUniqueExiste(
            $pdo,
            'qr_code',
            $donnees['qr_code'],
            $id
        )
    ) {
        $erreurs[] = "Ce code QR est déjà utilisé.";
    }

    /* Vérification finale du fournisseur obligatoire */

    if ($idFournisseur === null && !in_array(
        "Veuillez sélectionner un fournisseur.",
        $erreurs,
        true
    )) {
        $erreurs[] = "Veuillez sélectionner un fournisseur valide.";
    }

    /* =====================================================
       MISE A JOUR EN BASE DE DONNEES
    ===================================================== */

    if (empty($erreurs)) {
        try {
            $sql = "UPDATE materiel SET
                        id_service = :id_service,
                        id_fournisseur = :id_fournisseur,
                        type_materiel = :type_materiel,
                        marque = :marque,
                        modele = :modele,
                        numero_serie = :numero_serie,
                        qr_code = :qr_code,
                        systeme_exploitation = :systeme_exploitation,
                        antivirus = :antivirus,
                        date_maj_os = :date_maj_os,
                        date_maj_antivirus = :date_maj_antivirus,
                        etat = :etat,
                        date_acquisition = :date_acquisition,
                        date_fin_garantie = :date_fin_garantie,
                        numero_inventaire = :numero_inventaire,
                        observations = :observations,
                        id_utilisateur = :id_utilisateur
                    WHERE id_materiel = :id_materiel";

            $requete = $pdo->prepare($sql);

            $requete->execute([
                ':id_service' => $idService,
                ':id_fournisseur' => $idFournisseur,
                ':type_materiel' => $donnees['type_materiel'],
                ':marque' => $donnees['marque'] !== ''
                    ? $donnees['marque'] : null,
                ':modele' => $donnees['modele'] !== ''
                    ? $donnees['modele'] : null,
                ':numero_serie' => $donnees['numero_serie'] !== ''
                    ? $donnees['numero_serie'] : null,
                ':qr_code' => $donnees['qr_code'] !== ''
                    ? $donnees['qr_code'] : null,
                ':systeme_exploitation' => $donnees['systeme_exploitation'] !== ''
                    ? $donnees['systeme_exploitation'] : null,
                ':antivirus' => $donnees['antivirus'] !== ''
                    ? $donnees['antivirus'] : null,
                ':date_maj_os' => $donnees['date_maj_os'] !== ''
                    ? $donnees['date_maj_os'] : null,
                ':date_maj_antivirus' => $donnees['date_maj_antivirus'] !== ''
                    ? $donnees['date_maj_antivirus'] : null,
                ':etat' => $donnees['etat'],
                ':date_acquisition' => $donnees['date_acquisition'],
                ':date_fin_garantie' => $donnees['date_fin_garantie'] !== ''
                    ? $donnees['date_fin_garantie'] : null,
                ':numero_inventaire' => $donnees['numero_inventaire'],
                ':observations' => $donnees['observations'] !== ''
                    ? $donnees['observations'] : null,
                ':id_utilisateur' => $idUtilisateur,
                ':id_materiel' => $id
            ]);

            /* Renouvellement du jeton CSRF */

            $_SESSION['csrf_materiel_modif'] = bin2hex(random_bytes(32));

            header('Location: details.php?id=' . $id . '&success=modifie');
            exit;

        } catch (PDOException $e) {
            error_log('Erreur modification matériel #' . $id . ' : ' . $e->getMessage());

            $erreurs[] = "Une erreur est survenue lors de la modification. Vérifiez les informations puis réessayez.";
        }
    }
}

/* =========================================================
   AFFICHAGE
========================================================= */
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier le matériel #<?= e($id) ?></title>

    <link rel="stylesheet" href="../../assets/bootstrap/css/bootstrap.min.css">

    <style>
        body {
            background: #f4f6f9;
            color: #263238;
        }

        .page-container {
            max-width: 1100px;
            margin: 35px auto;
            padding: 0 15px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        .page-header h2 {
            font-size: 24px;
            font-weight: 600;
            margin-bottom: 5px;
        }

        .page-header p {
            color: #6c757d;
            margin-bottom: 0;
        }

        .form-card {
            background: #fff;
            border: 1px solid #e5e9ef;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,.04);
        }

        .section-title {
            font-size: 17px;
            font-weight: 600;
            padding-bottom: 12px;
            margin-bottom: 20px;
            border-bottom: 1px solid #e9ecef;
            color: #243b53;
        }

        .form-label {
            font-weight: 500;
            margin-bottom: 7px;
        }

        .form-control,
        .form-select {
            min-height: 42px;
        }

        textarea.form-control {
            min-height: 110px;
        }

        .required {
            color: #dc3545;
        }

        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 35px;
        }

        @media (max-width: 576px) {
            .form-card {
                padding: 18px;
            }

            .page-header h2 {
                font-size: 21px;
            }
        }
    </style>
</head>

<body>

<div class="page-container">

    <div class="page-header">
        <div>
            <h2>Modifier le matériel #<?= e($id) ?></h2>
            <p>Modifiez les informations du matériel enregistré.</p>
        </div>

        <a href="details.php?id=<?= e($id) ?>" class="btn btn-outline-secondary">
            ← Retour aux détails
        </a>
    </div>

    <?php if (!empty($erreurs)): ?>
        <div class="alert alert-danger">
            <strong>Veuillez corriger les erreurs suivantes :</strong>
            <ul class="mb-0 mt-2">
                <?php foreach ($erreurs as $erreur): ?>
                    <li><?= e($erreur) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="modifier.php?id=<?= e($id) ?>">

        <input type="hidden" name="id_materiel" value="<?= e($id) ?>">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

        <!-- IDENTIFICATION DU MATERIEL -->

        <div class="form-card">
            <h5 class="section-title">1. Identification du matériel</h5>

            <div class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">
                        Type de matériel <span class="required">*</span>
                    </label>
                    <input type="text" name="type_materiel"
                           class="form-control" maxlength="100"
                           value="<?= e($donnees['type_materiel']) ?>" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Marque</label>
                    <input type="text" name="marque"
                           class="form-control" maxlength="100"
                           value="<?= e($donnees['marque']) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Modèle</label>
                    <input type="text" name="modele"
                           class="form-control" maxlength="100"
                           value="<?= e($donnees['modele']) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Numéro d'inventaire <span class="required">*</span>
                    </label>
                    <input type="text" name="numero_inventaire"
                           class="form-control" maxlength="100"
                           value="<?= e($donnees['numero_inventaire']) ?>" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Numéro de série</label>
                    <input type="text" name="numero_serie"
                           class="form-control" maxlength="150"
                           value="<?= e($donnees['numero_serie']) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Code QR</label>
                    <input type="text" name="qr_code"
                           class="form-control" maxlength="255"
                           value="<?= e($donnees['qr_code']) ?>">
                </div>

            </div>
        </div>

        <!-- SYSTEME ET SECURITE -->

        <div class="form-card">
            <h5 class="section-title">2. Système et sécurité</h5>

            <div class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">Système d'exploitation</label>
                    <input type="text" name="systeme_exploitation"
                           class="form-control" maxlength="100"
                           value="<?= e($donnees['systeme_exploitation']) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Antivirus</label>
                    <input type="text" name="antivirus"
                           class="form-control" maxlength="100"
                           value="<?= e($donnees['antivirus']) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Date de mise à jour du système</label>
                    <input type="date" name="date_maj_os"
                           class="form-control"
                           value="<?= e($donnees['date_maj_os']) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Date de mise à jour de l'antivirus</label>
                    <input type="date" name="date_maj_antivirus"
                           class="form-control"
                           value="<?= e($donnees['date_maj_antivirus']) ?>">
                </div>

            </div>
        </div>

        <!-- ETAT ET DATES -->

        <div class="form-card">
            <h5 class="section-title">3. État et dates</h5>

            <div class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">
                        État du matériel <span class="required">*</span>
                    </label>

                    <select name="etat" class="form-select" required>
                        <option value="Fonctionnel"
                            <?= $donnees['etat'] === 'Fonctionnel' ? 'selected' : '' ?>>
                            Fonctionnel
                        </option>

                        <option value="A_reparer"
                            <?= $donnees['etat'] === 'A_reparer' ? 'selected' : '' ?>>
                            À réparer
                        </option>

                        <option value="Hors_service"
                            <?= $donnees['etat'] === 'Hors_service' ? 'selected' : '' ?>>
                            Hors service
                        </option>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Date d'acquisition <span class="required">*</span>
                    </label>
                    <input type="date" name="date_acquisition"
                           class="form-control"
                           value="<?= e($donnees['date_acquisition']) ?>" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Date de fin de garantie</label>
                    <input type="date" name="date_fin_garantie"
                           class="form-control"
                           value="<?= e($donnees['date_fin_garantie']) ?>">
                </div>

            </div>
        </div>

        <!-- AFFECTATION ET FOURNISSEUR -->

        <div class="form-card">
            <h5 class="section-title">4. Affectation et fournisseur</h5>

            <div class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">Service</label>
                    <select name="id_service" class="form-select">
                        <option value="">Non affecté à un service</option>

                        <?php foreach ($services as $service): ?>
                            <option value="<?= e($service['id_service']) ?>"
                                <?= (string)$donnees['id_service'] === (string)$service['id_service']
                                    ? 'selected' : '' ?>>
                                <?= e($service['nom_service']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">
                        Fournisseur <span class="required">*</span>
                    </label>
                    <select name="id_fournisseur" class="form-select" required>
                        <option value="">Sélectionner un fournisseur</option>

                        <?php foreach ($fournisseurs as $fournisseur): ?>
                            <option value="<?= e($fournisseur['id_fournisseur']) ?>"
                                <?= (string)$donnees['id_fournisseur'] === (string)$fournisseur['id_fournisseur']
                                    ? 'selected' : '' ?>>
                                <?= e($fournisseur['nom_fournisseur']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <?php if (empty($fournisseurs)): ?>
                        <small class="text-danger">
                            Aucun fournisseur disponible. Ajoutez d'abord un fournisseur.
                        </small>
                    <?php endif; ?>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Utilisateur affecté</label>
                    <select name="id_utilisateur" class="form-select">
                        <option value="">Aucun utilisateur affecté</option>

                        <?php foreach ($utilisateurs as $utilisateur): ?>
                            <option value="<?= e($utilisateur['id_utilisateur']) ?>"
                                <?= (string)$donnees['id_utilisateur'] === (string)$utilisateur['id_utilisateur']
                                    ? 'selected' : '' ?>>
                                <?= e($utilisateur['prenom_utilisateur'] . ' ' . $utilisateur['nom_utilisateur']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

            </div>
        </div>

        <!-- OBSERVATIONS -->

        <div class="form-card">
            <h5 class="section-title">5. Observations</h5>

            <div class="mb-3">
                <label class="form-label">Observations complémentaires</label>
                <textarea name="observations" class="form-control"
                          maxlength="10000"
                          rows="4"><?= e($donnees['observations']) ?></textarea>
                <small class="text-muted">
                    Maximum 10 000 caractères.
                </small>
            </div>
        </div>

        <!-- BOUTONS -->

        <div class="form-actions">
            <a href="details.php?id=<?= e($id) ?>"
               class="btn btn-outline-secondary">
                Annuler
            </a>

            <button type="submit" class="btn btn-primary"
                <?= empty($fournisseurs) ? 'disabled' : '' ?>>
                Enregistrer les modifications
            </button>
        </div>

    </form>

</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>

</body>
</html>