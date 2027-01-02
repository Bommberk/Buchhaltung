<?php
$pageTitle = 'Anmelden';
$pageStylesheet = 'login.css';
require_once __DIR__ . '/../autoload.php';
?>

<main class="auth-page login-page">
    <div class="auth-shell">
        <a class="auth-brand" href="<?= escape($base) ?>">
            <span class="auth-brand-mark" aria-hidden="true">B</span>
            <span>Buchhaltung</span>
        </a>

        <section class="auth-card" aria-labelledby="auth-title">
            <p class="auth-kicker">Schön, dass du da bist</p>
            <h1 id="auth-title">Willkommen zurück</h1>
            <p class="auth-description">Melde dich mit deinen Zugangsdaten an, um fortzufahren.</p>

            <form class="auth-form" method="POST">
                <label class="auth-field" for="username">
                    <span>Benutzername</span>
                    <input type="text" id="username" name="username" autocomplete="username" required>
                </label>

                <label class="auth-field" for="password">
                    <span>Passwort</span>
                    <input type="password" id="password" name="password" autocomplete="current-password" required>
                </label>

                <button class="auth-submit" type="submit">
                    <span>Einloggen</span>
                    <span aria-hidden="true">&rarr;</span>
                </button>
            </form>

            <p class="auth-switch">
                Noch kein Konto?
                <a href="<?= escape($base . 'registration/') ?>">Jetzt registrieren</a>
            </p>
        </section>

        <p class="auth-note">Deine Buchhaltung. Einfach und übersichtlich.</p>
    </div>
</main>

<?php require_once __DIR__ . '/../view/footer.php'; ?>