<?php

declare(strict_types=1);
require __DIR__ . DIRECTORY_SEPARATOR . 'app.php';

if ($loggedIn && isset($_GET['download'])) {
    $download = (string)$_GET['download'];
    if ($download === 'backup') {
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="buchhaltung-backup-' . date('Y-m-d') . '.json"');
        echo json_encode(export_data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }
    if ($download === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="buchungen-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Art', 'Beschreibung', 'Kategorie', 'Betrag (EUR)', 'Fällig am', 'Bezahlt am'], ';');
        foreach ($pdo->query('SELECT e.*, c.name AS category FROM entries e LEFT JOIN categories c ON c.id=e.category_id ORDER BY e.due_date DESC, e.id DESC') as $row) {
            $safe = static function ($value): string {
                $value = (string)$value;
                return preg_match('/^[\s\x00-\x1f]*[=+\-@]/u', $value) ? "'" . $value : $value;
            };
            fputcsv($out, [$row['type'] === 'income' ? 'Einnahme' : 'Ausgabe', $safe($row['description']), $safe($row['category']), number_format((int)$row['amount'] / 100, 2, ',', ''), $row['due_date'], $row['paid_date']], ';');
        }
        fclose($out);
        exit;
    }
    http_response_code(400);
    exit('Unbekannter Download.');
}

$page = (string)($_GET['page'] ?? 'dashboard');
if (!in_array($page, ['dashboard', 'entries', 'recurring', 'categories', 'loans', 'settings'], true)) $page = 'dashboard';
$today = date('Y-m-d');
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
function token(): void
{
    echo '<input type="hidden" name="csrf" value="' . h(csrf()) . '">';
}
function form_start(string $action, string $page, string $extra = ''): void
{
    echo '<form method="post" ' . $extra . '>';
    token();
    echo '<input type="hidden" name="action" value="' . h($action) . '"><input type="hidden" name="page" value="' . h($page) . '">';
}
function category_options(array $categories, $selected = null): void
{
    echo '<option value="">Ohne Kategorie</option>';
    foreach ($categories as $category) echo '<option value="' . h($category['id']) . '"' . ((string)$selected === (string)$category['id'] ? ' selected' : '') . '>' . h($category['name']) . '</option>';
}
function badge(string $label, string $class = ''): string
{
    return '<span class="badge ' . h($class) . '">' . h($label) . '</span>';
}

$categories = [];
$entries = [];
$rules = [];
$loans = [];
$balance = 0;
$openTotal = 0;
$receivable = 0;
$periodIncome = 0;
$periodExpense = 0;
$categoryTotals = [];
$monthly = [];
$yearly = [];
$from = date('Y-m-01');
$to = date('Y-m-t');
$dateError = null;
if ($loggedIn) {
    $categories = $pdo->query('SELECT * FROM categories ORDER BY name COLLATE NOCASE')->fetchAll(PDO::FETCH_ASSOC);
    $entries = $pdo->query('SELECT e.*, c.name AS category, c.unimportant FROM entries e LEFT JOIN categories c ON c.id=e.category_id ORDER BY e.due_date DESC,e.id DESC')->fetchAll(PDO::FETCH_ASSOC);
    $rules = $pdo->query('SELECT r.*, c.name AS category FROM recurring r LEFT JOIN categories c ON c.id=r.category_id ORDER BY r.active DESC,r.id DESC')->fetchAll(PDO::FETCH_ASSOC);
    $loans = $pdo->query('SELECT * FROM loans ORDER BY repaid_date IS NOT NULL, lent_date DESC,id DESC')->fetchAll(PDO::FETCH_ASSOC);
    try {
        if (isset($_GET['from'])) $from = date_value((string)$_GET['from']);
        if (isset($_GET['to'])) $to = date_value((string)$_GET['to']);
        if ($from > $to) throw new InvalidArgumentException('Das Startdatum muss vor dem Enddatum liegen.');
    } catch (InvalidArgumentException $e) {
        $dateError = $e->getMessage();
        $from = date('Y-m-01');
        $to = date('Y-m-t');
    }
    $balance = (int)(setting('opening_balance') ?? 0);
    foreach ($entries as $entry) {
        $amount = (int)$entry['amount'];
        $sign = $entry['type'] === 'income' ? 1 : -1;
        if ($entry['paid_date'] !== null && $entry['paid_date'] <= $today) $balance += $sign * $amount;
        if ($entry['paid_date'] === null && $entry['type'] === 'expense' && $entry['due_date'] >= $from && $entry['due_date'] <= $to) $openTotal += $amount;
        if ($entry['paid_date'] !== null && $entry['paid_date'] >= $from && $entry['paid_date'] <= $to && $entry['paid_date'] <= $today) {
            if ($entry['type'] === 'income') $periodIncome += $amount;
            else {
                $periodExpense += $amount;
                $key = $entry['category_id'] ?? 'none';
                if (!isset($categoryTotals[$key])) $categoryTotals[$key] = ['name' => $entry['category'] ?? 'Ohne Kategorie', 'amount' => 0, 'unimportant' => (int)($entry['unimportant'] ?? 0)];
                $categoryTotals[$key]['amount'] += $amount;
            }
        }
        if ($entry['paid_date'] !== null && $entry['paid_date'] <= $today) {
            $month = substr($entry['paid_date'], 0, 7);
            $year = substr($entry['paid_date'], 0, 4);
            if (!isset($monthly[$month])) $monthly[$month] = ['income' => 0, 'expense' => 0];
            if (!isset($yearly[$year])) $yearly[$year] = ['income' => 0, 'expense' => 0];
            $monthly[$month][$entry['type']] += $amount;
            $yearly[$year][$entry['type']] += $amount;
        }
    }
    foreach ($loans as $loan) {
        if ($loan['lent_date'] <= $today) $balance -= (int)$loan['amount'];
        if ($loan['repaid_date'] !== null && $loan['repaid_date'] <= $today) $balance += (int)$loan['amount'];
        if ($loan['repaid_date'] === null) $receivable += (int)$loan['amount'];
    }
    foreach ($rules as $rule) {
        if (!(int)$rule['active'] || $rule['type'] !== 'expense') continue;
        foreach (occurrences($rule, $to) as $date) if ($date > $today && $date >= $from) $openTotal += (int)$rule['amount'];
    }
    krsort($monthly);
    $monthly = array_slice($monthly, 0, 12, true);
    krsort($yearly);
    uasort($categoryTotals, static fn($a, $b) => $b['amount'] <=> $a['amount']);
}
?>
<!doctype html>
<html lang="de" data-theme="light">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title><?= $loggedIn ? h(ucfirst($page)) . ' · ' : '' ?>Mein Überblick</title>
    <script src="assets/app.js" defer></script>
    <link rel="stylesheet" href="assets/style.css">
</head>

<body>
    <?php if (!$loggedIn): ?>
        <main class="auth-wrap">
            <div class="auth-brand"><span class="brand-mark">M</span><strong>mein<span>überblick</span></strong></div>
            <section class="auth-card">
                <div class="eyebrow">DEINE FINANZEN. DEIN ÜBERBLICK.</div>
                <h1><?= setting('password_hash') === null ? 'Schön, dass du da bist.' : 'Willkommen zurück.' ?></h1>
                <p><?= setting('password_hash') === null ? 'Richte deinen persönlichen Zugang ein, um zu starten.' : 'Melde dich an, um deine Finanzen zu sehen.' ?></p>
                <?php if ($flash): ?><div class="notice <?= h($flash[1]) ?>" role="alert"><?= h($flash[0]) ?></div><?php endif; ?>
                <?php form_start(setting('password_hash') === null ? 'setup' : 'login', 'dashboard'); ?>
                <label>Benutzername<input name="username" required maxlength="50" autocomplete="username"></label>
                <label>Passwort<input type="password" name="password" required <?= setting('password_hash') === null ? 'minlength="12" autocomplete="new-password"' : 'autocomplete="current-password"' ?>></label>
                <?php if (setting('password_hash') === null): ?><small>Mindestens 12 Zeichen. Bewahre dein Passwort sicher auf.</small><?php endif; ?>
                <button class="button primary wide"><?= setting('password_hash') === null ? 'Zugang erstellen' : 'Anmelden' ?> <span>→</span></button>
                </form>
                <div class="auth-foot">◈ &nbsp; Deine Daten bleiben auf deinem eigenen Rechner.</div>
            </section>
        </main>
    <?php else: ?>
        <div class="app">
            <aside class="sidebar">
                <a class="brand" href="?page=dashboard"><span class="brand-mark">M</span><strong>mein<span>überblick</span></strong></a>
                <div class="nav-label">ARBEITSBEREICH</div>
                <nav class="navigation" aria-label="Hauptnavigation">
                    <?php foreach (['dashboard' => ['◫', 'Übersicht'], 'entries' => ['↕', 'Buchungen'], 'recurring' => ['↻', 'Wiederkehrend'], 'categories' => ['◧', 'Kategorien'], 'loans' => ['◇', 'Verliehen']] as $key => $item): ?>
                        <a class="<?= $page === $key ? 'active' : '' ?>" href="?page=<?= h($key) ?>"><span class="nav-icon"><?= h($item[0]) ?></span><?= h($item[1]) ?></a>
                    <?php endforeach; ?>
                </nav>
                <div class="sidebar-bottom">
                    <a class="settings-link <?= $page === 'settings' ? 'active' : '' ?>" href="?page=settings"><span class="nav-icon">⚙</span> Einstellungen</a>
                    <?php form_start('logout', 'dashboard'); ?><button class="logout" type="submit"><span class="nav-icon">↪</span> Abmelden</button></form>
                </div>
            </aside>
            <main class="main">
                <header class="topbar">
                    <div><span class="top-dot"></span> PERSÖNLICHER FINANZÜBERBLICK</div><button class="theme-toggle" type="button" aria-label="Farbschema umschalten">◐ <span>Darstellung</span></button>
                </header>
                <?php if ($flash): ?><div class="notice <?= h($flash[1]) ?>" role="status"><?= h($flash[0]) ?></div><?php endif; ?>
                <?php if ($dateError): ?><div class="notice error" role="alert"><?= h($dateError) ?></div><?php endif; ?>

                <?php if ($page === 'dashboard'): ?>
                    <div class="page-heading">
                        <div>
                            <div class="eyebrow">DEIN FINANZ-DASHBOARD</div>
                            <h1>Alles im Blick<span class="accent">.</span></h1>
                            <p>Deine Finanzen, klar und einfach an einem Ort.</p>
                        </div><a class="button primary" href="?page=entries#neu"><span>＋</span> Buchung hinzufügen</a>
                    </div>
                    <section class="stats">
                        <article class="stat-card hero">
                            <div class="stat-top"><span>AKTUELLES GUTHABEN</span><span class="stat-icon">◈</span></div><strong><?= h(eur($balance)) ?></strong>
                            <p>Startguthaben inkl. gebuchter Zahlungen</p>
                            <div class="hero-decoration"></div>
                        </article>
                        <article class="stat-card">
                            <div class="stat-top"><span>OFFENE AUSGABEN</span><span class="stat-icon coral">↗</span></div><strong><?= h(eur($openTotal)) ?></strong>
                            <p>Im gewählten Zeitraum inkl. Wiederholungen</p>
                        </article>
                        <article class="stat-card">
                            <div class="stat-top"><span>NACH OFFENEN AUSGABEN</span><span class="stat-icon mint">◷</span></div><strong><?= h(eur($balance - $openTotal)) ?></strong>
                            <p>Guthaben abzüglich offener Ausgaben</p>
                        </article>
                    </section>
                    <section class="panel period">
                        <div>
                            <h2>Dein Zeitraum</h2>
                            <p>Für Auswertungen und offene Ausgaben</p>
                        </div>
                        <form method="get" class="period-form"><input type="hidden" name="page" value="dashboard"><label>Von<input type="date" name="from" value="<?= h($from) ?>" required></label><label>Bis<input type="date" name="to" value="<?= h($to) ?>" required></label><button class="button secondary">Anwenden</button></form>
                    </section>
                    <div class="dashboard-grid">
                        <section class="panel">
                            <div class="panel-heading">
                                <div>
                                    <div class="eyebrow">EINNAHMEN & AUSGABEN</div>
                                    <h2>Deine Bewegung</h2>
                                </div><span class="panel-icon">↗</span>
                            </div>
                            <p class="muted">Tatsächlich bezahlte Buchungen im Zeitraum</p>
                            <div class="flow">
                                <div><span class="flow-icon in">↓</span>
                                    <div><small>Einnahmen</small><strong><?= h(eur($periodIncome)) ?></strong></div>
                                </div>
                                <div><span class="flow-icon out">↑</span>
                                    <div><small>Ausgaben</small><strong><?= h(eur($periodExpense)) ?></strong></div>
                                </div>
                            </div>
                            <div class="net"><span>Saldo im Zeitraum</span><strong><?= h(eur($periodIncome - $periodExpense)) ?></strong></div>
                        </section>
                        <section class="panel">
                            <div class="panel-heading">
                                <div>
                                    <div class="eyebrow">WOHIN GEHT DEIN GELD?</div>
                                    <h2>Ausgaben nach Kategorie</h2>
                                </div><a href="?page=categories" class="text-link">Verwalten →</a>
                            </div>
                            <?php if (!$categoryTotals): ?><div class="empty">Noch keine bezahlten Ausgaben in diesem Zeitraum.</div><?php else: ?>
                                <div class="bars"><?php foreach ($categoryTotals as $category): ?><div class="bar-item">
                                            <div><span><?= h($category['name']) ?><?= $category['unimportant'] ? ' · unwichtig' : '' ?></span><strong><?= h(eur($category['amount'])) ?></strong></div>
                                            <div class="bar-track">
                                                <div style="width:<?= $periodExpense ? h((string)round($category['amount'] / $periodExpense * 100, 2)) : '0' ?>%"></div>
                                            </div>
                                        </div><?php endforeach; ?></div>
                                <?php $unimportant = array_sum(array_map(static fn($c) => $c['unimportant'] ? $c['amount'] : 0, $categoryTotals)); ?><div class="net"><span>Davon unwichtige Kosten</span><strong><?= h(eur($unimportant)) ?> · <?= $periodExpense ? h(number_format($unimportant / $periodExpense * 100, 1, ',', '.')) : '0' ?> %</strong></div><?php endif; ?>
                        </section>
                        <section class="panel">
                            <div class="panel-heading">
                                <div>
                                    <div class="eyebrow">IMMER INFORMIERT</div>
                                    <h2>Offene Rechnungen</h2>
                                </div><a href="?page=entries" class="text-link">Alle anzeigen →</a>
                            </div>
                            <?php $open = array_values(array_filter($entries, static fn($e) => $e['type'] === 'expense' && $e['paid_date'] === null));
                            usort($open, static fn($a, $b) => strcmp($a['due_date'], $b['due_date'])); ?>
                            <?php if (!$open): ?><div class="empty">Alles erledigt – du hast keine offenen Rechnungen.</div><?php else: ?><div class="compact-list"><?php foreach (array_slice($open, 0, 5) as $entry): ?><div><span><strong><?= h($entry['description']) ?></strong><small>Fällig: <?= h($entry['due_date']) ?> <?= $entry['due_date'] < $today ? '· Überfällig' : '' ?></small></span><b><?= h(eur((int)$entry['amount'])) ?></b></div><?php endforeach; ?></div><?php endif; ?>
                        </section>
                        <section class="panel">
                            <div class="panel-heading">
                                <div>
                                    <div class="eyebrow">NOCH AUSSTEHEND</div>
                                    <h2>Verliehenes Geld</h2>
                                </div><a href="?page=loans" class="text-link">Details →</a>
                            </div>
                            <div class="receivable"><?= h(eur($receivable)) ?></div>
                            <p class="muted">Dieser Betrag wird dir aktuell noch zurückgezahlt.</p>
                        </section>
                        <section class="panel full">
                            <div class="panel-heading">
                                <div>
                                    <div class="eyebrow">RÜCKBLICK</div>
                                    <h2>Monatliche Entwicklung</h2>
                                </div>
                            </div>
                            <p class="muted">Bezahlte Buchungen nach Zahlungsmonat, bis zu 12 Monate.</p>
                            <div class="table-wrap">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Monat</th>
                                            <th>Einnahmen</th>
                                            <th>Ausgaben</th>
                                            <th>Saldo</th>
                                        </tr>
                                    </thead>
                                    <tbody><?php foreach ($monthly as $month => $totals): ?><tr>
                                                <td><?= h($month) ?></td>
                                                <td class="positive"><?= h(eur($totals['income'])) ?></td>
                                                <td><?= h(eur($totals['expense'])) ?></td>
                                                <td><?= h(eur($totals['income'] - $totals['expense'])) ?></td>
                                            </tr><?php endforeach; ?><?php if (!$monthly): ?><tr>
                                                <td colspan="4" class="empty">Noch keine bezahlten Buchungen vorhanden.</td>
                                            </tr><?php endif; ?></tbody>
                                </table>
                            </div>
                        </section>
                        <section class="panel full">
                            <div class="panel-heading">
                                <div>
                                    <div class="eyebrow">LANGFRISTIGER ÜBERBLICK</div>
                                    <h2>Jährliche Entwicklung</h2>
                                </div>
                            </div>
                            <p class="muted">Bezahlte Buchungen nach Zahlungsjahr.</p>
                            <div class="table-wrap">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Jahr</th>
                                            <th>Einnahmen</th>
                                            <th>Ausgaben</th>
                                            <th>Saldo</th>
                                        </tr>
                                    </thead>
                                    <tbody><?php foreach ($yearly as $year => $totals): ?><tr>
                                                <td><?= h($year) ?></td>
                                                <td class="positive"><?= h(eur($totals['income'])) ?></td>
                                                <td><?= h(eur($totals['expense'])) ?></td>
                                                <td><?= h(eur($totals['income'] - $totals['expense'])) ?></td>
                                            </tr><?php endforeach; ?><?php if (!$yearly): ?><tr>
                                                <td colspan="4" class="empty">Noch keine bezahlten Buchungen vorhanden.</td>
                                            </tr><?php endif; ?></tbody>
                                </table>
                            </div>
                        </section>
                    </div>

                <?php elseif ($page === 'entries'):
                    $edit = null;
                    if (isset($_GET['edit']) && ctype_digit((string)$_GET['edit'])) foreach ($entries as $entry) if ((int)$entry['id'] === (int)$_GET['edit'] && $entry['recurring_id'] === null) $edit = $entry;
                ?>
                    <div class="page-heading">
                        <div>
                            <div class="eyebrow">EINNAHMEN & AUSGABEN</div>
                            <h1>Deine Buchungen<span class="accent">.</span></h1>
                            <p>Alles, was rein- und rausgeht.</p>
                        </div><a href="#neu" class="button primary">＋ Neue Buchung</a>
                    </div>
                    <section class="panel" id="neu">
                        <div class="panel-heading">
                            <div>
                                <div class="eyebrow">BUCHUNG ERFASSEN</div>
                                <h2><?= $edit ? 'Buchung bearbeiten' : 'Neue Buchung' ?></h2>
                            </div>
                        </div>
                        <?php form_start('entry', 'entries', 'class="form-grid"'); ?><?php if ($edit): ?><input type="hidden" name="id" value="<?= h($edit['id']) ?>"><?php endif; ?>
                    <label>Beschreibung<input name="description" maxlength="100" required placeholder="z. B. Stromrechnung" value="<?= h($edit['description'] ?? '') ?>"></label>
                    <label>Art<select name="type">
                            <option value="expense">Ausgabe</option>
                            <option value="income" <?= ($edit['type'] ?? '') === 'income' ? 'selected' : '' ?>>Einnahme</option>
                        </select></label>
                    <label>Betrag in €<input name="amount" inputmode="decimal" required placeholder="0,00" value="<?= $edit ? h(number_format((int)$edit['amount'] / 100, 2, ',', '')) : '' ?>"></label>
                    <label>Kategorie<select name="category_id"><?php category_options($categories, $edit['category_id'] ?? null); ?></select></label>
                    <label>Fällig am<input type="date" name="date" value="<?= h($edit['due_date'] ?? $today) ?>" required></label>
                    <label>Bezahlt am<input type="date" name="paid_date" max="<?= h($today) ?>" value="<?= h($edit['paid_date'] ?? $today) ?>"></label>
                    <label class="check"><input type="checkbox" name="paid" value="1" <?= $edit && $edit['paid_date'] !== null ? 'checked' : '' ?>> Bereits bezahlt / erhalten</label>
                    <div class="form-actions"><button class="button primary">Speichern</button><?php if ($edit): ?><a href="?page=entries" class="button secondary">Abbrechen</a><?php endif; ?></div>
                    </form>
                    </section>
                    <section class="panel">
                        <div class="panel-heading">
                            <div>
                                <div class="eyebrow">ALLE TRANSAKTIONEN</div>
                                <h2>Buchungen</h2>
                            </div><span class="count"><?= count($entries) ?> Einträge</span>
                        </div>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Beschreibung</th>
                                        <th>Kategorie</th>
                                        <th>Fällig</th>
                                        <th>Status</th>
                                        <th>Betrag</th>
                                        <th>Aktionen</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($entries as $entry): ?><tr>
                                            <td><strong><?= h($entry['description']) ?></strong><small><?= $entry['recurring_id'] !== null ? 'Wiederkehrend · ' : '' ?><?= $entry['type'] === 'income' ? 'Einnahme' : 'Ausgabe' ?></small></td>
                                            <td><?= h($entry['category'] ?? '–') ?></td>
                                            <td><?= h($entry['due_date']) ?></td>
                                            <td><?= $entry['paid_date'] !== null ? badge('Bezahlt ' . $entry['paid_date'], 'green') : badge($entry['due_date'] < $today ? 'Überfällig' : 'Offen', $entry['due_date'] < $today ? 'red' : 'amber') ?></td>
                                            <td class="<?= $entry['type'] === 'income' ? 'positive' : '' ?>"><?= $entry['type'] === 'income' ? '+' : '−' ?><?= h(eur((int)$entry['amount'])) ?></td>
                                            <td>
                                                <div class="row-actions">
                                                    <?php if ($entry['paid_date'] === null): ?><?php form_start('mark_paid', 'entries', 'class="inline-form"'); ?><input type="hidden" name="id" value="<?= h($entry['id']) ?>"><input type="date" name="paid_date" max="<?= h($today) ?>" value="<?= h($today) ?>" aria-label="Zahlungsdatum" required><button class="button small">Bezahlen</button></form><?php endif; ?>
                                                <?php if ($entry['recurring_id'] === null): ?><a class="text-link" href="?page=entries&amp;edit=<?= h($entry['id']) ?>#neu">Bearbeiten</a><?php form_start('delete_entry', 'entries', 'class="inline-form" data-confirm="Buchung wirklich löschen?"'); ?><input type="hidden" name="id" value="<?= h($entry['id']) ?>"><button class="link-button danger">Löschen</button></form><?php endif; ?></div>
                                            </td>
                                        </tr><?php endforeach; ?>
                                    <?php if (!$entries): ?><tr>
                                            <td colspan="6" class="empty">Noch keine Buchungen vorhanden.</td>
                                        </tr><?php endif; ?></tbody>
                            </table>
                        </div>
                    </section>

                <?php elseif ($page === 'recurring'): ?>
                    <div class="page-heading">
                        <div>
                            <div class="eyebrow">AUTOMATISCH & MONATLICH</div>
                            <h1>Wiederkehrend<span class="accent">.</span></h1>
                            <p>Regelmäßiges einmal einrichten und nicht mehr daran denken.</p>
                        </div>
                    </div>
                    <section class="panel">
                        <div class="panel-heading">
                            <div>
                                <div class="eyebrow">NEUE REGEL</div>
                                <h2>Monatliche Buchung anlegen</h2>
                            </div>
                        </div>
                        <p class="muted">Am Fälligkeitstag automatisch bezahlt. Bei ausgeschaltetem Rechner wird die Buchung beim nächsten Aufruf nachgeholt. Fehlt der Tag im Monat, gilt der letzte Monatstag.</p>
                        <?php form_start('recurring', 'recurring', 'class="form-grid"'); ?><label>Beschreibung<input name="description" maxlength="100" required placeholder="z. B. Miete"></label><label>Art<select name="type">
                                <option value="expense">Ausgabe</option>
                                <option value="income">Einnahme</option>
                            </select></label><label>Betrag in €<input name="amount" inputmode="decimal" required placeholder="0,00"></label><label>Kategorie<select name="category_id"><?php category_options($categories); ?></select></label><label>Erste Buchung<input type="date" name="date" value="<?= h($today) ?>" required></label><label>Enddatum <small>optional</small><input type="date" name="end_date"></label>
                        <div class="form-actions"><button class="button primary">Regel erstellen</button></div>
                        </form>
                    </section>
                    <section class="panel">
                        <div class="panel-heading">
                            <div>
                                <div class="eyebrow">DEINE REGELN</div>
                                <h2>Wiederholungen</h2>
                            </div>
                        </div>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Beschreibung</th>
                                        <th>Art</th>
                                        <th>Betrag</th>
                                        <th>Zeitraum</th>
                                        <th>Status</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($rules as $rule): ?><tr>
                                            <td><strong><?= h($rule['description']) ?></strong><small><?= h($rule['category'] ?? 'Ohne Kategorie') ?></small></td>
                                            <td><?= $rule['type'] === 'income' ? 'Einnahme' : 'Ausgabe' ?></td>
                                            <td><?= h(eur((int)$rule['amount'])) ?></td>
                                            <td><?= h($rule['start_date']) ?> bis <?= h($rule['end_date'] ?? 'unbegrenzt') ?></td>
                                            <td><?= badge((int)$rule['active'] ? 'Aktiv' : 'Beendet', (int)$rule['active'] ? 'green' : '') ?></td>
                                            <td><?php if ((int)$rule['active']): ?><?php form_start('stop_recurring', 'recurring', 'class="inline-form" data-confirm="Wiederholung beenden? Vergangene Buchungen bleiben bestehen."'); ?><input type="hidden" name="id" value="<?= h($rule['id']) ?>"><button class="link-button danger">Beenden</button></form><?php endif; ?></td>
                                        </tr><?php endforeach; ?>
                                    <?php if (!$rules): ?><tr>
                                            <td colspan="6" class="empty">Noch keine Wiederholungen eingerichtet.</td>
                                        </tr><?php endif; ?></tbody>
                            </table>
                        </div>
                    </section>

                <?php elseif ($page === 'categories'): ?>
                    <div class="page-heading">
                        <div>
                            <div class="eyebrow">DEINE ORDNUNG</div>
                            <h1>Kategorien<span class="accent">.</span></h1>
                            <p>Organisiere Ausgaben so, wie es für dich passt.</p>
                        </div>
                    </div>
                    <section class="panel">
                        <div class="panel-heading">
                            <div>
                                <div class="eyebrow">NEUE KATEGORIE</div>
                                <h2>Kategorie hinzufügen</h2>
                            </div>
                        </div><?php form_start('category', 'categories', 'class="form-grid"'); ?><label>Name<input name="name" maxlength="100" required placeholder="z. B. Freizeit"></label><label class="check"><input type="checkbox" name="unimportant" value="1"> Als unwichtige Kosten markieren</label>
                        <div class="form-actions"><button class="button primary">Hinzufügen</button></div>
                        </form>
                    </section>
                    <section class="panel">
                        <div class="panel-heading">
                            <div>
                                <div class="eyebrow">ÜBERSICHT</div>
                                <h2>Deine Kategorien</h2>
                            </div>
                        </div>
                        <p class="muted">Die Einstufung gilt auch für bereits zugeordnete Buchungen. Kategorien mit Buchungen oder Regeln können nicht gelöscht werden.</p>
                        <div class="category-list">
                            <?php foreach ($categories as $category): ?><?php form_start('category', 'categories', 'class="category-row"'); ?><input type="hidden" name="id" value="<?= h($category['id']) ?>"><label class="sr-only" for="cat-<?= h($category['id']) ?>">Kategoriename</label><input id="cat-<?= h($category['id']) ?>" name="name" maxlength="100" value="<?= h($category['name']) ?>" required><label class="check"><input type="checkbox" name="unimportant" value="1" <?= (int)$category['unimportant'] ? 'checked' : '' ?>> Unwichtig</label><button class="button small">Speichern</button></form><?php form_start('delete_category', 'categories', 'class="category-delete" data-confirm="Kategorie wirklich löschen?"'); ?><input type="hidden" name="id" value="<?= h($category['id']) ?>"><button class="link-button danger">Löschen</button></form><?php endforeach; ?></div>
                    </section>

                <?php elseif ($page === 'loans'): ?>
                    <div class="page-heading">
                        <div>
                            <div class="eyebrow">BEHALTE DEN ÜBERBLICK</div>
                            <h1>Verliehenes Geld<span class="accent">.</span></h1>
                            <p>Was du verliehen hast und was zurückgekommen ist.</p>
                        </div>
                    </div>
                    <section class="panel">
                        <div class="panel-heading">
                            <div>
                                <div class="eyebrow">NEUER EINTRAG</div>
                                <h2>Geld verleihen</h2>
                            </div>
                        </div>
                        <p class="muted">Der Betrag wird vom Guthaben abgezogen; eine vollständige Rückzahlung wird wieder gutgeschrieben.</p><?php form_start('loan', 'loans', 'class="form-grid"'); ?><label>Person<input name="person" maxlength="100" required></label><label>Beschreibung<input name="description" maxlength="100" required></label><label>Betrag in €<input name="amount" inputmode="decimal" required placeholder="0,00"></label><label>Verliehen am<input type="date" name="date" max="<?= h($today) ?>" value="<?= h($today) ?>" required></label>
                        <div class="form-actions"><button class="button primary">Speichern</button></div>
                        </form>
                    </section>
                    <section class="panel">
                        <div class="panel-heading">
                            <div>
                                <div class="eyebrow">OFFEN & ZURÜCKGEZAHLT</div>
                                <h2>Deine Einträge</h2>
                            </div><span class="count"><?= h(eur($receivable)) ?> offen</span>
                        </div>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Person</th>
                                        <th>Beschreibung</th>
                                        <th>Verliehen</th>
                                        <th>Betrag</th>
                                        <th>Status</th>
                                        <th>Aktionen</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($loans as $loan): ?><tr>
                                            <td><strong><?= h($loan['person']) ?></strong></td>
                                            <td><?= h($loan['description']) ?></td>
                                            <td><?= h($loan['lent_date']) ?></td>
                                            <td><?= h(eur((int)$loan['amount'])) ?></td>
                                            <td><?= $loan['repaid_date'] ? badge('Zurückgezahlt ' . $loan['repaid_date'], 'green') : badge('Offen', 'amber') ?></td>
                                            <td>
                                                <div class="row-actions"><?php if (!$loan['repaid_date']): ?><?php form_start('repay', 'loans', 'class="inline-form"'); ?><input type="hidden" name="id" value="<?= h($loan['id']) ?>"><input type="date" name="date" min="<?= h($loan['lent_date']) ?>" max="<?= h($today) ?>" value="<?= h($today) ?>" aria-label="Rückzahlungsdatum" required><button class="button small">Zurückgezahlt</button></form><?php endif; ?><?php form_start('delete_loan', 'loans', 'class="inline-form" data-confirm="Eintrag löschen? Das Guthaben wird entsprechend angepasst."'); ?><input type="hidden" name="id" value="<?= h($loan['id']) ?>"><button class="link-button danger">Löschen</button></form>
                                                </div>
                                            </td>
                                        </tr><?php endforeach; ?>
                                    <?php if (!$loans): ?><tr>
                                            <td colspan="6" class="empty">Noch kein Geld verliehen.</td>
                                        </tr><?php endif; ?></tbody>
                            </table>
                        </div>
                    </section>

                <?php elseif ($page === 'settings'): ?>
                    <div class="page-heading">
                        <div>
                            <div class="eyebrow">ALLES AN DEINEM PLATZ</div>
                            <h1>Einstellungen<span class="accent">.</span></h1>
                            <p>Startguthaben und deine Datensicherung.</p>
                        </div>
                    </div>
                    <section class="panel">
                        <div class="panel-heading">
                            <div>
                                <div class="eyebrow">DEIN AUSGANGSPUNKT</div>
                                <h2>Startguthaben</h2>
                            </div>
                        </div>
                        <p class="muted">Der Kontostand vor deinen erfassten Buchungen und verliehenen Beträgen. Ein negativer Betrag ist möglich.</p><?php form_start('balance', 'settings', 'class="form-grid"'); ?><label>Startguthaben in €<input name="balance" inputmode="decimal" value="<?= h(number_format((int)(setting('opening_balance') ?? 0) / 100, 2, ',', '')) ?>" required></label>
                        <div class="form-actions"><button class="button primary">Speichern</button></div>
                        </form>
                    </section>
                    <section class="panel">
                        <div class="panel-heading">
                            <div>
                                <div class="eyebrow">DATEN SICHERN</div>
                                <h2>Backup & Export</h2>
                            </div>
                        </div>
                        <p class="muted">Das Backup enthält deine Finanzdaten und Kategorien, aber nicht deinen Login. CSV enthält Buchungen für Tabellenprogramme; es ist kein vollständiges Backup.</p>
                        <div class="button-row"><a class="button secondary" href="?download=backup">↓ Backup herunterladen</a><a class="button secondary" href="?download=csv">↓ Buchungen als CSV</a></div>
                        <hr>
                        <h3>Backup wiederherstellen</h3>
                        <p class="muted">Ersetzt alle aktuellen Finanzdaten. Dein Login bleibt bestehen. Sichere aktuelle Daten vorher.</p><?php form_start('restore', 'settings', 'enctype="multipart/form-data" class="form-grid" data-confirm="Alle aktuellen Finanzdaten durch das Backup ersetzen?"'); ?><label>JSON-Backup<input type="file" name="backup" accept=".json,application/json" required></label>
                        <div class="form-actions"><button class="button secondary">Backup wiederherstellen</button></div>
                        </form>
                    </section>
                <?php endif; ?>
                <footer>MEIN ÜBERBLICK <span>·</span> Mit Bedacht für deine Finanzen.</footer>
            </main>
        </div>
    <?php endif; ?>
</body>

</html>