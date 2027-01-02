<?php
$pageTitle = "Registrierung";
require_once __DIR__ . '/../autoload.php';
?>

<form method="POST">
    <label for="username">Benutzername:</label>
    <input type="text" id="username" name="username" required>

    <label for="password">Passwort:</label>
    <input type="password" id="password" name="password" required>

    <button type="submit">Registrieren</button>
</form>


<?php require_once __DIR__ . '/../view/footer.php'; ?>