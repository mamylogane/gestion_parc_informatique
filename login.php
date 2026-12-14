
<?php
session_start();
require_once __DIR__ . '/config/connexion.php';

$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $mdp = $_POST['mot_de_passe'] ?? '';

    if ($email !== '' && $mdp !== '') {
        $sql = "SELECT id_utilisateur, id_service,
                       nom_utilisateur, prenom_utilisateur,
                       role, email_utilisateur, mot_de_passe
                FROM UTILISATEUR
                WHERE email_utilisateur = ?
                LIMIT 1";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($mdp, $user['mot_de_passe'])) {
            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id_utilisateur'];
            $_SESSION['user_nom'] = $user['nom_utilisateur'];
            $_SESSION['user_prenom'] = $user['prenom_utilisateur'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['user_service'] = $user['id_service'];

            header('Location: pages/dashboard.php');
            exit;
        } else {
            $erreur = "Email ou mot de passe incorrect.";
        }
    } else {
        $erreur = "Veuillez remplir tous les champs.";
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion - Gestion Parc Informatique</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f4f6f9;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
        }
        .card-login {
            max-width: 400px;
            width: 100%;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>
    <div class="card card-login p-4">
        <div class="card-body">
            <h3 class="text-center mb-4 text-primary">DSIC - Connexion</h3>
            <p class="text-center text-muted mb-4">
                Ministère du Tourisme et de l'Artisanat
            </p>

            <?php if ($erreur): ?>
                <div class="alert alert-danger text-center">
                    <?= htmlspecialchars($erreur) ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-3">
                    <label for="email" class="form-label">Adresse e-mail</label>
                    <input type="email" class="form-control"
                           id="email" name="email" required autofocus>
                </div>

                <div class="mb-3">
                    <label for="mot_de_passe" class="form-label">Mot de passe</label>
                    <input type="password" class="form-control"
                           id="mot_de_passe" name="mot_de_passe" required>
                </div>

                <button type="submit" class="btn btn-primary w-100">
                    Se connecter
                </button>
            </form>
        </div>
    </div>
</body>
</html>
