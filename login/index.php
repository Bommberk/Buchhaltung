<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8" http-equiv="refresh" content="">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../assets/style/style.css">
    <title>Login</title>
</head>
<body>
    <?php
        require_once __DIR__ . '/../Controller/LoginController.php';
        use Accounting\Controller\LoginController;
        $loginController = new LoginController();
        $loginController->loginAction();
    ?>

    <form method="POST">
        <label for="username">Benutzername:</label>
        <input type="text" id="username" name="username" required>

        <label for="password">Passwort:</label>
        <input type="password" id="password" name="password" required>

        <button type="submit">Einloggen</button>
    </form>

</body>
</html>