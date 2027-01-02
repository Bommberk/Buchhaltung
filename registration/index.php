<?php
$pageTitle = 'Registrierung';
$pageStylesheet = 'registration.css';
require_once __DIR__ . '/../autoload.php';
?>

<main class="auth-page registration-page">
    <div class="auth-shell">
        <a class="auth-brand" href="<?= escape($base) ?>">
            <span class="auth-brand-mark" aria-hidden="true">B</span>
            <span>Buchhaltung</span>
        </a>

        <section class="auth-card" aria-labelledby="auth-title">
            <p class="auth-kicker">In wenigen Schritten startklar</p>
            <h1 id="auth-title">Konto erstellen</h1>
            <p class="auth-description">Lege dein Konto an und behalte deine Finanzen im Blick.</p>

            <form class="auth-form" method="POST">
                <label class="auth-field" for="username">
                    <span>Benutzername</span>
                    <input type="text" id="username" name="username" autocomplete="username" required>
                </label>

                <label class="auth-field" for="password">
                    <span>Passwort</span>
                    <input type="password" id="password" name="password" autocomplete="new-password" required>
                </label>

                <button class="auth-submit" type="submit">
                    <span>Registrieren</span>
                    <span aria-hidden="true">&rarr;</span>
                </button>
            </form>

            <p class="auth-switch">
                Bereits registriert?
                <a href="<?= escape($base . 'login/') ?>">Zum Login</a>
            </p>
        </section>

        <p class="auth-note">Starte jetzt mit deiner Buchhaltung.</p>
    </div>
</main>

<?php require_once __DIR__ . '/../view/footer.php'; ?>