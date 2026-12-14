
<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';

verifierRole(['Admin', 'Technicien']);

date_default_timezone_set('Indian/Antananarivo');

// --------------------------------------------------
// FONCTIONS
// --------------------------------------------------

function e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function postString($key) {
    return isset($_POST[$key]) && is_string($_POST[$key])
        ? trim($_POST[$key])
        : '';
}

function longueurTexte($value) {
    return function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : strlen($value);
}

function dateValide($value) {
    if ($value === '') {
        return false;
    }

    $date = DateTime::createFromFormat('!Y-m-d', $value);
    $errors = DateTime::getLastErrors();

    return $date !== false
        && ($errors === false || (
            $errors['warning_count'] === 0
            && $errors['error_count'] === 0
        ))
        && $date->format('Y-m-d') === $value;
}

function referenceExiste($pdo, $table, $id) {
    $tablesAutorisees = [
        'service' => 'id_service',
        'fournisseur' => 'id_fournisseur',
        'utilisateur' => 'id_utilisateur'
    ];

    if (!isset($tablesAutorisees[$table])) {
        return false;
    }

    $colonne = $tablesAutorisees[$table];

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `$table`
        WHERE `$colonne` = ?
    ");

    $stmt->execute([$id]);

    return (int)$stmt->fetchColumn() > 0;
}

// --------------------------------------------------
// CONFIGURATION
// --------------------------------------------------

$etats = [
    'Fonctionnel',
    'A_reparer',
    'Hors_service'
];

$erreurs = [];

// --------------------------------------------------
// SECURITE CSRF
// --------------------------------------------------

if (empty($_SESSION['csrf_materiel_ajout'])) {
    $_SESSION['csrf_materiel_ajout'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_materiel_ajout'];

// --------------------------------------------------
// VALEURS PAR DEFAUT
// --------------------------------------------------

$donnees = [
    'type_materiel' => '',
    'marque' => '',
    'modele' => '',
    'numero_inventaire' => '',
    'numero_serie' => '',
    'qr_code' => '',
    'systeme_exploitation' => '',
    'antivirus' => '',
    'date_maj_os' => '',
    'date_maj_antivirus' => '',
    'etat' => 'Fonctionnel',
    'date_acquisition' => date('Y-m-d'),
    'date_fin_garantie' => '',
    'id_service' => '',
    'id_fournisseur' => '',
    'id_utilisateur' => '',
    'observations' => ''
];

// --------------------------------------------------
// CHARGEMENT DES LISTES
// --------------------------------------------------

try {
    $services = $pdo->query("
        SELECT id_service, nom_service, numero_bureau
        FROM service
        ORDER BY numero_bureau ASC, nom_service ASC
    ")->fetchAll();

    $fournisseurs = $pdo->query("
        SELECT id_fournisseur, nom_fournisseur
        FROM fournisseur
        ORDER BY nom_fournisseur ASC
    ")->fetchAll();

    $utilisateurs = $pdo->query("
        SELECT id_utilisateur, nom_utilisateur, prenom_utilisateur
        FROM utilisateur
        ORDER BY nom_utilisateur ASC, prenom_utilisateur ASC
    ")->fetchAll();

} catch (PDOException $e) {
    error_log('Erreur chargement formulaire matériel : ' . $e->getMessage());
    http_response_code(500);
    die("Impossible de charger les données du formulaire.");
}

// --------------------------------------------------
// TRAITEMENT DU FORMULAIRE
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Récupération des données
    foreach ($donnees as $champ => $valeur) {
        $donnees[$champ] = postString($champ);
    }

    // Vérification CSRF
    $token = postString('csrf_token');

    if ($token === '' || !hash_equals($csrfToken, $token)) {
        $erreurs[] = "Jeton de sécurité invalide. Rechargez la page.";
    }

    // --------------------------------------------------
    // CHAMPS OBLIGATOIRES
    // --------------------------------------------------

    if ($donnees['type_materiel'] === '') {
        $erreurs[] = "Le type de matériel est obligatoire.";
    }

    if ($donnees['numero_inventaire'] === '') {
        $erreurs[] = "Le numéro d'inventaire est obligatoire.";
    }

    if ($donnees['id_fournisseur'] === '') {
        $erreurs[] = "Le fournisseur est obligatoire.";
    }

    // --------------------------------------------------
    // LONGUEURS DES CHAMPS
    // --------------------------------------------------

    $longueursMax = [
        'type_materiel' => 100,
        'marque' => 100,
        'modele' => 100,
        'numero_inventaire' => 100,
        'numero_serie' => 150,
        'qr_code' => 255,
        'systeme_exploitation' => 100,
        'antivirus' => 100
    ];

    foreach ($longueursMax as $champ => $maximum) {
        if (longueurTexte($donnees[$champ]) > $maximum) {
            $erreurs[] = "Le champ $champ dépasse la longueur autorisée de $maximum caractères.";
        }
    }

    // Limite de longueur des observations
    if (longueurTexte($donnees['observations']) > 10000) {
        $erreurs[] = "Les observations ne doivent pas dépasser 10 000 caractères.";
    }

    // --------------------------------------------------
    // VERIFICATION DE L'ETAT
    // --------------------------------------------------

    if (!in_array($donnees['etat'], $etats, true)) {
        $erreurs[] = "L'état sélectionné est invalide.";
    }

    // --------------------------------------------------
    // VERIFICATION DES DATES
    // --------------------------------------------------

    $champsDates = [
        'date_acquisition' => "Date d'acquisition",
        'date_fin_garantie' => "Date de fin de garantie",
        'date_maj_os' => "Date de mise à jour du système",
        'date_maj_antivirus' => "Date de mise à jour de l'antivirus"
    ];

    foreach ($champsDates as $champ => $libelle) {
        if ($donnees[$champ] !== '' && !dateValide($donnees[$champ])) {
            $erreurs[] = "$libelle invalide.";
        }
    }

    if ($donnees['date_acquisition'] === '') {
        $erreurs[] = "La date d'acquisition est obligatoire.";
    }

    // La garantie ne doit pas finir avant l'acquisition
    if (
        dateValide($donnees['date_acquisition'])
        && dateValide($donnees['date_fin_garantie'])
        && $donnees['date_fin_garantie'] < $donnees['date_acquisition']
    ) {
        $erreurs[] = "La date de fin de garantie ne peut pas précéder la date d'acquisition.";
    }

    // --------------------------------------------------
    // VERIFICATION DES IDENTIFIANTS
    // --------------------------------------------------

    $ids = [
        'id_service' => 'Service',
        'id_fournisseur' => 'Fournisseur',
        'id_utilisateur' => 'Utilisateur'
    ];

    $idsValides = [];

    foreach ($ids as $champ => $libelle) {
        if ($donnees[$champ] === '') {
            if ($champ === 'id_fournisseur') {
                $erreurs[] = "Le fournisseur est obligatoire.";
            } else {
                $idsValides[$champ] = null;
            }
            continue;
        }

        $id = filter_var($donnees[$champ], FILTER_VALIDATE_INT);

        if ($id === false || $id < 1) {
            $erreurs[] = "La référence $libelle est invalide.";
        } else {
            $idsValides[$champ] = $id;
        }
    }

    // --------------------------------------------------
    // VERIFICATION DES REFERENCES EN BASE
    // --------------------------------------------------

    if (empty($erreurs)) {
        try {
            foreach ($ids as $champ => $libelle) {
                $id = $idsValides[$champ] ?? null;

                if ($id === null) {
                    continue;
                }

                $table = [
                    'id_service' => 'service',
                    'id_fournisseur' => 'fournisseur',
                    'id_utilisateur' => 'utilisateur'
                ][$champ];

                if (!referenceExiste($pdo, $table, $id)) {
                    $erreurs[] = "$libelle sélectionné introuvable.";
                }
            }
        } catch (PDOException $e) {
            error_log('Erreur vérification références matériel : ' . $e->getMessage());
            $erreurs[] = "Impossible de vérifier les références sélectionnées.";
        }
    }

    // --------------------------------------------------
    // VERIFICATION DES DOUBLONS
    // --------------------------------------------------

    if (empty($erreurs)) {
        $champsUniques = [
            'numero_inventaire' => "Numéro d'inventaire",
            'numero_serie' => "Numéro de série",
            'qr_code' => "QR code"
        ];

        try {
            foreach ($champsUniques as $champ => $libelle) {
                if ($donnees[$champ] === '') {
                    continue;
                }

                $stmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM materiel
                    WHERE `$champ` = ?
                ");

                $stmt->execute([$donnees[$champ]]);

                if ((int)$stmt->fetchColumn() > 0) {
                    $erreurs[] = "$libelle déjà utilisé.";
                }
            }
        } catch (PDOException $e) {
            error_log('Erreur vérification doublons matériel : ' . $e->getMessage());
            $erreurs[] = "Impossible de vérifier les numéros du matériel.";
        }
    }

    // --------------------------------------------------
    // INSERTION EN BASE
    // --------------------------------------------------

    if (empty($erreurs)) {
        try {
            $sql = "
                INSERT INTO materiel (
                    id_service, id_fournisseur, type_materiel, marque, modele,
                    numero_serie, qr_code, systeme_exploitation, antivirus,
                    date_maj_os, date_maj_antivirus, etat, date_acquisition,
                    date_fin_garantie, numero_inventaire, observations, id_utilisateur
                ) VALUES (
                    :id_service, :id_fournisseur, :type_materiel, :marque, :modele,
                    :numero_serie, :qr_code, :systeme_exploitation, :antivirus,
                    :date_maj_os, :date_maj_antivirus, :etat, :date_acquisition,
                    :date_fin_garantie, :numero_inventaire, :observations, :id_utilisateur
                )
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                ':id_service' => $idsValides['id_service'],
                ':id_fournisseur' => $idsValides['id_fournisseur'],
                ':type_materiel' => $donnees['type_materiel'],
                ':marque' => $donnees['marque'] !== '' ? $donnees['marque'] : null,
                ':modele' => $donnees['modele'] !== '' ? $donnees['modele'] : null,
                ':numero_serie' => $donnees['numero_serie'] !== '' ? $donnees['numero_serie'] : null,
                ':qr_code' => $donnees['qr_code'] !== '' ? $donnees['qr_code'] : null,
                ':systeme_exploitation' => $donnees['systeme_exploitation'] !== '' ? $donnees['systeme_exploitation'] : null,
                ':antivirus' => $donnees['antivirus'] !== '' ? $donnees['antivirus'] : null,
                ':date_maj_os' => $donnees['date_maj_os'] !== '' ? $donnees['date_maj_os'] : null,
                ':date_maj_antivirus' => $donnees['date_maj_antivirus'] !== '' ? $donnees['date_maj_antivirus'] : null,
                ':etat' => $donnees['etat'],
                ':date_acquisition' => $donnees['date_acquisition'],
                ':date_fin_garantie' => $donnees['date_fin_garantie'] !== '' ? $donnees['date_fin_garantie'] : null,
                ':numero_inventaire' => $donnees['numero_inventaire'],
                ':observations' => $donnees['observations'] !== '' ? $donnees['observations'] : null,
                ':id_utilisateur' => $idsValides['id_utilisateur']
            ]);

            // Renouvellement du jeton CSRF
            $_SESSION['csrf_materiel_ajout'] = bin2hex(random_bytes(32));

            header('Location: liste.php?success=ajoute');
            exit;

        } catch (PDOException $e) {
            error_log('Erreur insertion matériel : ' . $e->getMessage());

            if ($e->getCode() === '23000') {
                $erreurs[] = "Un numéro unique existe déjà ou une référence est invalide.";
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
    <title>Ajouter un matériel - DSIC</title>
    <link rel="stylesheet" href="../../assets/bootstrap/css/bootstrap.min.css">
</head>
<body class="bg-light">

<div class="container py-4">

    <!-- EN-TETE -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <div>
            <h3 class="mb-1">Ajouter un matériel</h3>
            <p class="text-muted mb-0">Enregistrer un nouvel équipement dans l'inventaire.</p>
        </div>
        <a href="liste.php" class="btn btn-outline-secondary">← Retour à la liste</a>
    </div>

    <!-- ERREURS -->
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

    <form method="POST" action="ajouter.php">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

        <!-- 1. IDENTIFICATION -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white py-3"><strong>1. Identification du matériel</strong></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Type de matériel <span class="text-danger">*</span></label>
                        <input type="text" name="type_materiel" class="form-control" maxlength="100" value="<?= e($donnees['type_materiel']) ?>" placeholder="Ex : Ordinateur portable, Imprimante..." required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Numéro d'inventaire <span class="text-danger">*</span></label>
                        <input type="text" name="numero_inventaire" class="form-control" maxlength="100" value="<?= e($donnees['numero_inventaire']) ?>" placeholder="Ex : INV-2026-001" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Marque</label>
                        <input type="text" name="marque" class="form-control" maxlength="100" value="<?= e($donnees['marque']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Modèle</label>
                        <input type="text" name="modele" class="form-control" maxlength="100" value="<?= e($donnees['modele']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Numéro de série</label>
                        <input type="text" name="numero_serie" class="form-control" maxlength="150" value="<?= e($donnees['numero_serie']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Code QR</label>
                        <input type="text" name="qr_code" class="form-control" maxlength="255" value="<?= e($donnees['qr_code']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">État du matériel</label>
                        <select name="etat" class="form-select" required>
                            <option value="Fonctionnel" <?= $donnees['etat'] === 'Fonctionnel' ? 'selected' : '' ?>>Fonctionnel</option>
                            <option value="A_reparer" <?= $donnees['etat'] === 'A_reparer' ? 'selected' : '' ?>>À réparer</option>
                            <option value="Hors_service" <?= $donnees['etat'] === 'Hors_service' ? 'selected' : '' ?>>Hors service</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. AFFECTATION -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white py-3"><strong>2. Affectation et fournisseur</strong></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Service d'affectation</label>
                        <select name="id_service" class="form-select">
                            <option value="">Non affecté</option>
                            <?php foreach ($services as $service): ?>
                                <option value="<?= e($service['id_service']) ?>" <?= (string)$donnees['id_service'] === (string)$service['id_service'] ? 'selected' : '' ?>>
                                    <?= e($service['numero_bureau'] ?? '-') ?> - <?= e($service['nom_service']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Fournisseur <span class="text-danger">*</span></label>
                        <select name="id_fournisseur" class="form-select" required>
                            <option value="">Sélectionner un fournisseur</option>
                            <?php foreach ($fournisseurs as $fournisseur): ?>
                                <option value="<?= e($fournisseur['id_fournisseur']) ?>" <?= (string)$donnees['id_fournisseur'] === (string)$fournisseur['id_fournisseur'] ? 'selected' : '' ?>>
                                    <?= e($fournisseur['nom_fournisseur']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (empty($fournisseurs)): ?>
                            <small class="text-danger">Aucun fournisseur enregistré. Ajoutez-en un avant de continuer.</small>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Utilisateur affecté</label>
                        <select name="id_utilisateur" class="form-select">
                            <option value="">Non affecté</option>
                            <?php foreach ($utilisateurs as $utilisateur): ?>
                                <option value="<?= e($utilisateur['id_utilisateur']) ?>" <?= (string)$donnees['id_utilisateur'] === (string)$utilisateur['id_utilisateur'] ? 'selected' : '' ?>>
                                    <?= e($utilisateur['prenom_utilisateur'] . ' ' . $utilisateur['nom_utilisateur']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. SYSTEME ET SECURITE -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white py-3"><strong>3. Système et sécurité</strong></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Système d'exploitation</label>
                        <input type="text" name="systeme_exploitation" class="form-control" maxlength="100" value="<?= e($donnees['systeme_exploitation']) ?>" placeholder="Ex : Windows 11, Ubuntu...">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Antivirus</label>
                        <input type="text" name="antivirus" class="form-control" maxlength="100" value="<?= e($donnees['antivirus']) ?>" placeholder="Ex : Windows Defender...">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Date de mise à jour du système</label>
                        <input type="date" name="date_maj_os" class="form-control" value="<?= e($donnees['date_maj_os']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Date de mise à jour de l'antivirus</label>
                        <input type="date" name="date_maj_antivirus" class="form-control" value="<?= e($donnees['date_maj_antivirus']) ?>">
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. ACQUISITION ET GARANTIE -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white py-3"><strong>4. Acquisition et garantie</strong></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Date d'acquisition <span class="text-danger">*</span></label>
                        <input type="date" name="date_acquisition" class="form-control" value="<?= e($donnees['date_acquisition']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Date de fin de garantie</label>
                        <input type="date" name="date_fin_garantie" class="form-control" value="<?= e($donnees['date_fin_garantie']) ?>">
                    </div>
                </div>
            </div>
        </div>

        <!-- 5. OBSERVATIONS -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white py-3"><strong>5. Observations</strong></div>
            <div class="card-body">
                <label class="form-label">Remarques complémentaires</label>
                <textarea name="observations" class="form-control" rows="4" maxlength="10000" placeholder="Informations complémentaires sur le matériel..."><?= e($donnees['observations']) ?></textarea>
                <small class="text-muted">Maximum 10 000 caractères.</small>
            </div>
        </div>

        <!-- BOUTONS -->
        <div class="d-flex justify-content-end gap-2 mb-4">
            <a href="liste.php" class="btn btn-outline-secondary">Annuler</a>
            <button type="submit" class="btn btn-primary" <?= empty($fournisseurs) ? 'disabled' : '' ?>>Enregistrer le matériel</button>
        </div>
    </form>
</div>

<script src="../../assets/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
