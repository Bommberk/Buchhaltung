<?php

declare(strict_types=1);

date_default_timezone_set('Europe/Berlin');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_start();

const SCHEMA = <<<'SQL'
CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS categories (
    id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE, unimportant INTEGER NOT NULL DEFAULT 0 CHECK(unimportant IN (0,1))
);
CREATE TABLE IF NOT EXISTS recurring (
    id INTEGER PRIMARY KEY, description TEXT NOT NULL, type TEXT NOT NULL CHECK(type IN ('income','expense')),
    amount INTEGER NOT NULL CHECK(amount > 0), category_id INTEGER REFERENCES categories(id),
    start_date TEXT NOT NULL, end_date TEXT, active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1))
);
CREATE TABLE IF NOT EXISTS entries (
    id INTEGER PRIMARY KEY, description TEXT NOT NULL, type TEXT NOT NULL CHECK(type IN ('income','expense')),
    amount INTEGER NOT NULL CHECK(amount > 0), category_id INTEGER REFERENCES categories(id),
    due_date TEXT NOT NULL, paid_date TEXT, recurring_id INTEGER REFERENCES recurring(id),
    UNIQUE(recurring_id, due_date)
);
CREATE TABLE IF NOT EXISTS loans (
    id INTEGER PRIMARY KEY, person TEXT NOT NULL, description TEXT NOT NULL, amount INTEGER NOT NULL CHECK(amount > 0),
    lent_date TEXT NOT NULL, repaid_date TEXT
);
SQL;

function db(): PDO
{
    static $db;
    if ($db) return $db;
    $dir = getenv('BUCHHALTUNG_DATA_DIR') ?: dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'buchhaltung-data';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Das Datenverzeichnis konnte nicht erstellt werden.');
    $db = new PDO('sqlite:' . $dir . DIRECTORY_SEPARATOR . 'buchhaltung.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('PRAGMA foreign_keys = ON');
    $db->exec(SCHEMA);
    return $db;
}
function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function eur(int $cents): string
{
    return number_format($cents / 100, 2, ',', '.') . ' €';
}
function setting(string $key): ?string
{
    $s = db()->prepare('SELECT value FROM settings WHERE key = ?');
    $s->execute([$key]);
    $value = $s->fetchColumn();
    return $value === false ? null : (string)$value;
}
function set_setting(string $key, string $value): void
{
    $s = db()->prepare('INSERT INTO settings (key,value) VALUES (?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value');
    $s->execute([$key, $value]);
}
function csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}
function text(string $key, int $max = 100): string
{
    $value = trim((string)($_POST[$key] ?? ''));
    if ($value === '' || mb_strlen($value) > $max) throw new InvalidArgumentException('Bitte alle Pflichtfelder korrekt ausfüllen.');
    return $value;
}
function date_value(string $value): string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$d || $d->format('Y-m-d') !== $value || $value < '1900-01-01' || $value > '2100-12-31') throw new InvalidArgumentException('Bitte ein gültiges Datum zwischen 1900 und 2100 eingeben.');
    return $value;
}
function money(string $value, bool $signed = false): int
{
    $value = trim($value);
    if (!preg_match($signed ? '/^-?\d{1,9}(?:[,.]\d{1,2})?$/' : '/^\d{1,9}(?:[,.]\d{1,2})?$/', $value)) throw new InvalidArgumentException('Bitte einen gültigen Betrag eingeben, z. B. 12,50.');
    $negative = str_starts_with($value, '-');
    $parts = explode('.', str_replace(',', '.', ltrim($value, '-')));
    $amount = (int)$parts[0] * 100 + (int)str_pad($parts[1] ?? '', 2, '0');
    if (!$signed && $amount <= 0) throw new InvalidArgumentException('Der Betrag muss größer als null sein.');
    return $negative ? -$amount : $amount;
}
function category_id(): ?int
{
    $value = (string)($_POST['category_id'] ?? '');
    if ($value === '') return null;
    if (!ctype_digit($value)) throw new InvalidArgumentException('Ungültige Kategorie.');
    $s = db()->prepare('SELECT id FROM categories WHERE id=?');
    $s->execute([(int)$value]);
    if (!$s->fetchColumn()) throw new InvalidArgumentException('Die Kategorie existiert nicht.');
    return (int)$value;
}
function id_value(): int
{
    $v = (string)($_POST['id'] ?? '');
    if (!ctype_digit($v) || (int)$v < 1) throw new InvalidArgumentException('Ungültiger Eintrag.');
    return (int)$v;
}
function occurrence(string $start, int $offset): string
{
    $first = new DateTimeImmutable(substr($start, 0, 7) . '-01');
    $month = $first->modify('+' . $offset . ' months');
    return $month->format('Y-m-') . str_pad((string)min((int)substr($start, 8, 2), (int)$month->format('t')), 2, '0', STR_PAD_LEFT);
}
function occurrences(array $rule, string $until): array
{
    $start = $rule['start_date'];
    if ($start > $until) return [];
    $limit = min($until, $rule['end_date'] ?: $until);
    $out = [];
    for ($i = 0;; $i++) {
        $date = occurrence($start, $i);
        if ($date > $limit) break;
        $out[] = $date;
    }
    return $out;
}
function sync_recurring(): void
{
    $pdo = db();
    $today = date('Y-m-d');
    $rules = $pdo->query('SELECT * FROM recurring WHERE active=1')->fetchAll(PDO::FETCH_ASSOC);
    $insert = $pdo->prepare('INSERT OR IGNORE INTO entries (description,type,amount,category_id,due_date,paid_date,recurring_id) VALUES (?,?,?,?,?,?,?)');
    $pdo->beginTransaction();
    try {
        foreach ($rules as $rule) foreach (occurrences($rule, $today) as $date) {
            $insert->execute([$rule['description'], $rule['type'], $rule['amount'], $rule['category_id'], $date, $date, $rule['id']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
function redirect(string $page = 'dashboard'): void
{
    header('Location: index.php?page=' . rawurlencode($page));
    exit;
}
function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = [$message, $type];
}
function remove_row(string $table, int $id): void
{
    $s = db()->prepare("DELETE FROM $table WHERE id=?");
    $s->execute([$id]);
    if (!$s->rowCount()) throw new InvalidArgumentException('Der Eintrag wurde nicht gefunden.');
}
function export_data(): array
{
    $data = ['format' => 'buchhaltung-backup', 'version' => 1, 'opening_balance' => (int)(setting('opening_balance') ?? 0)];
    foreach (['categories', 'recurring', 'entries', 'loans'] as $table) $data[$table] = db()->query("SELECT * FROM $table ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    return $data;
}
function import_data(array $data): void
{
    if (($data['format'] ?? null) !== 'buchhaltung-backup' || ($data['version'] ?? null) !== 1 || !isset($data['opening_balance']) || !is_int($data['opening_balance']) || abs($data['opening_balance']) > 99999999999) throw new InvalidArgumentException('Ungültiges Backupformat.');
    $spec = [
        'categories' => ['id', 'name', 'unimportant'],
        'recurring' => ['id', 'description', 'type', 'amount', 'category_id', 'start_date', 'end_date', 'active'],
        'entries' => ['id', 'description', 'type', 'amount', 'category_id', 'due_date', 'paid_date', 'recurring_id'],
        'loans' => ['id', 'person', 'description', 'amount', 'lent_date', 'repaid_date']
    ];
    $test = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $test->exec('PRAGMA foreign_keys=ON');
    $test->exec(SCHEMA);
    foreach ($spec as $table => $columns) {
        if (!isset($data[$table]) || !is_array($data[$table]) || !array_is_list($data[$table]) || count($data[$table]) > 100000) throw new InvalidArgumentException('Ungültige Backupdaten.');
        $stmt = $test->prepare("INSERT INTO $table (" . implode(',', $columns) . ') VALUES (' . implode(',', array_fill(0, count($columns), '?')) . ')');
        foreach ($data[$table] as $row) {
            if (!is_array($row) || count($row) !== count($columns) || array_diff($columns, array_keys($row))) throw new InvalidArgumentException('Ungültiger Datensatz im Backup.');
            foreach ($columns as $col) {
                $v = $row[$col];
                if (in_array($col, ['id', 'amount', 'unimportant', 'active', 'category_id', 'recurring_id'], true)) {
                    if ($v !== null && (!is_int($v) || $v < 0 || $v > 99999999999)) throw new InvalidArgumentException('Ungültige Zahl im Backup.');
                    if ($v === null && !in_array($col, ['category_id', 'recurring_id'], true)) throw new InvalidArgumentException('Fehlende Zahl im Backup.');
                } elseif (in_array($col, ['start_date', 'end_date', 'due_date', 'paid_date', 'lent_date', 'repaid_date'], true)) {
                    if ($v !== null && is_string($v)) date_value($v);
                    elseif ($v !== null || in_array($col, ['start_date', 'due_date', 'lent_date'], true)) throw new InvalidArgumentException('Ungültiges Datum im Backup.');
                } elseif (!is_string($v) || $v === '' || mb_strlen($v) > 100) throw new InvalidArgumentException('Ungültiger Text im Backup.');
            }
            if (isset($row['end_date']) && $row['end_date'] < $row['start_date']) throw new InvalidArgumentException('Ungültiger Zeitraum im Backup.');
            if (isset($row['repaid_date']) && $row['repaid_date'] < $row['lent_date']) throw new InvalidArgumentException('Ungültige Rückzahlung im Backup.');
            $stmt->execute(array_values(array_replace(array_flip($columns), $row)));
        }
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        foreach (array_reverse(array_keys($spec)) as $table) $pdo->exec("DELETE FROM $table");
        foreach ($spec as $table => $columns) {
            $stmt = $pdo->prepare("INSERT INTO $table (" . implode(',', $columns) . ') VALUES (' . implode(',', array_fill(0, count($columns), '?')) . ')');
            foreach ($test->query("SELECT * FROM $table")->fetchAll(PDO::FETCH_ASSOC) as $row) $stmt->execute(array_values($row));
        }
        set_setting('opening_balance', (string)$data['opening_balance']);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

$pdo = db();
$loggedIn = !empty($_SESSION['logged_in']) && setting('password_hash') !== null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $page = (string)($_POST['page'] ?? 'dashboard');
    if (!in_array($page, ['dashboard', 'entries', 'recurring', 'categories', 'loans', 'settings'], true)) $page = 'dashboard';
    try {
        if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) throw new InvalidArgumentException('Die Sitzung ist abgelaufen. Bitte erneut versuchen.');
        if ($action === 'setup' && setting('password_hash') === null) {
            $username = text('username', 50);
            $password = (string)($_POST['password'] ?? '');
            if (strlen($password) < 12 || strlen($password) > 4096) throw new InvalidArgumentException('Das Passwort muss mindestens 12 Zeichen lang sein.');
            $pdo->beginTransaction();
            try {
                set_setting('username', $username);
                set_setting('password_hash', password_hash($password, PASSWORD_DEFAULT));
                set_setting('opening_balance', '0');
                $s = $pdo->prepare('INSERT INTO categories (name,unimportant) VALUES (?,?)');
                foreach ([['Wohnen', 0], ['Lebensmittel', 0], ['Mobilität', 0], ['Freizeit', 1], ['Abos', 1], ['Sonstiges', 0]] as $cat) $s->execute($cat);
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
            session_regenerate_id(true);
            $_SESSION['logged_in'] = true;
            flash('Dein Konto wurde eingerichtet.');
            redirect();
        }
        if ($action === 'login' && !$loggedIn) {
            $hash = setting('password_hash');
            if (!$hash || !hash_equals((string)setting('username'), trim((string)($_POST['username'] ?? ''))) || !password_verify((string)($_POST['password'] ?? ''), $hash)) throw new InvalidArgumentException('Benutzername oder Passwort ist falsch.');
            session_regenerate_id(true);
            $_SESSION['logged_in'] = true;
            flash('Willkommen zurück.');
            redirect();
        }
        if (!$loggedIn) throw new InvalidArgumentException('Bitte melde dich an.');
        if ($action === 'logout') {
            $_SESSION = [];
            session_destroy();
            redirect();
        }
        if ($action === 'entry' || $action === 'recurring') {
            $description = text('description');
            $type = (string)($_POST['type'] ?? '');
            if (!in_array($type, ['income', 'expense'], true)) throw new InvalidArgumentException('Ungültige Art.');
            $amount = money((string)($_POST['amount'] ?? ''));
            $category = category_id();
            $date = date_value((string)($_POST['date'] ?? ''));
            if ($action === 'entry') {
                $paid = !empty($_POST['paid']) ? date_value((string)($_POST['paid_date'] ?? '')) : null;
                if ($paid !== null && $paid > date('Y-m-d')) throw new InvalidArgumentException('Das Zahlungsdatum darf nicht in der Zukunft liegen.');
                if (!empty($_POST['id'])) {
                    $s = $pdo->prepare('UPDATE entries SET description=?,type=?,amount=?,category_id=?,due_date=?,paid_date=? WHERE id=? AND recurring_id IS NULL');
                    $s->execute([$description, $type, $amount, $category, $date, $paid, id_value()]);
                    if (!$s->rowCount()) throw new InvalidArgumentException('Eintrag nicht gefunden oder automatisch erzeugt.');
                } else {
                    $s = $pdo->prepare('INSERT INTO entries (description,type,amount,category_id,due_date,paid_date) VALUES (?,?,?,?,?,?)');
                    $s->execute([$description, $type, $amount, $category, $date, $paid]);
                }
            } else {
                $end = trim((string)($_POST['end_date'] ?? ''));
                $end = $end === '' ? null : date_value($end);
                if ($end !== null && $end < $date) throw new InvalidArgumentException('Das Enddatum liegt vor dem Startdatum.');
                $s = $pdo->prepare('INSERT INTO recurring (description,type,amount,category_id,start_date,end_date) VALUES (?,?,?,?,?,?)');
                $s->execute([$description, $type, $amount, $category, $date, $end]);
                sync_recurring();
            }
            flash('Eintrag gespeichert.');
        } elseif ($action === 'mark_paid') {
            $paid = date_value((string)($_POST['paid_date'] ?? ''));
            if ($paid > date('Y-m-d')) throw new InvalidArgumentException('Das Zahlungsdatum darf nicht in der Zukunft liegen.');
            $s = $pdo->prepare('UPDATE entries SET paid_date=? WHERE id=? AND paid_date IS NULL');
            $s->execute([$paid, id_value()]);
            if (!$s->rowCount()) throw new InvalidArgumentException('Offener Eintrag nicht gefunden.');
            flash('Zahlung gespeichert.');
        } elseif ($action === 'delete_entry') {
            $s = $pdo->prepare('DELETE FROM entries WHERE id=? AND recurring_id IS NULL');
            $s->execute([id_value()]);
            if (!$s->rowCount()) throw new InvalidArgumentException('Automatische Buchungen können nicht einzeln gelöscht werden.');
            flash('Eintrag gelöscht.');
        } elseif ($action === 'stop_recurring') {
            $s = $pdo->prepare('UPDATE recurring SET active=0 WHERE id=? AND active=1');
            $s->execute([id_value()]);
            if (!$s->rowCount()) throw new InvalidArgumentException('Wiederholung nicht gefunden.');
            flash('Wiederholung beendet. Vergangene Buchungen bleiben erhalten.');
        } elseif ($action === 'category') {
            $name = text('name');
            $unimportant = empty($_POST['unimportant']) ? 0 : 1;
            if (!empty($_POST['id'])) {
                $s = $pdo->prepare('UPDATE categories SET name=?, unimportant=? WHERE id=?');
                $s->execute([$name, $unimportant, id_value()]);
            } else {
                $s = $pdo->prepare('INSERT INTO categories (name,unimportant) VALUES (?,?)');
                $s->execute([$name, $unimportant]);
            }
            flash('Kategorie gespeichert.');
        } elseif ($action === 'delete_category') {
            $id = id_value();
            $s = $pdo->prepare('SELECT (SELECT COUNT(*) FROM entries WHERE category_id=?) + (SELECT COUNT(*) FROM recurring WHERE category_id=?)');
            $s->execute([$id, $id]);
            if ((int)$s->fetchColumn() > 0) throw new InvalidArgumentException('Diese Kategorie wird noch von Buchungen oder Wiederholungen verwendet.');
            remove_row('categories', $id);
            flash('Kategorie gelöscht.');
        } elseif ($action === 'loan') {
            $date = date_value((string)($_POST['date'] ?? ''));
            if ($date > date('Y-m-d')) throw new InvalidArgumentException('Das Verleihdatum darf nicht in der Zukunft liegen.');
            $s = $pdo->prepare('INSERT INTO loans (person,description,amount,lent_date) VALUES (?,?,?,?)');
            $s->execute([text('person'), text('description'), money((string)($_POST['amount'] ?? '')), $date]);
            flash('Verliehener Betrag gespeichert.');
        } elseif ($action === 'repay') {
            $date = date_value((string)($_POST['date'] ?? ''));
            if ($date > date('Y-m-d')) throw new InvalidArgumentException('Das Rückzahlungsdatum darf nicht in der Zukunft liegen.');
            $s = $pdo->prepare('UPDATE loans SET repaid_date=? WHERE id=? AND repaid_date IS NULL AND lent_date<=?');
            $s->execute([$date, id_value(), $date]);
            if (!$s->rowCount()) throw new InvalidArgumentException('Rückzahlung nicht möglich. Prüfe das Datum.');
            flash('Rückzahlung gespeichert.');
        } elseif ($action === 'delete_loan') {
            remove_row('loans', id_value());
            flash('Schuld gelöscht.');
        } elseif ($action === 'balance') {
            set_setting('opening_balance', (string)money((string)($_POST['balance'] ?? ''), true));
            flash('Startguthaben gespeichert.');
        } elseif ($action === 'restore') {
            if (!isset($_FILES['backup']) || $_FILES['backup']['error'] !== UPLOAD_ERR_OK || $_FILES['backup']['size'] > 10485760) throw new InvalidArgumentException('Bitte eine Backup-Datei bis 10 MB auswählen.');
            $data = json_decode((string)file_get_contents($_FILES['backup']['tmp_name']), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($data)) throw new InvalidArgumentException('Ungültiges Backup.');
            import_data($data);
            flash('Backup wiederhergestellt.');
        } else {
            throw new InvalidArgumentException('Unbekannte Aktion.');
        }
        redirect($page);
    } catch (InvalidArgumentException | JsonException $e) {
        flash($e->getMessage(), 'error');
        redirect($loggedIn ? $page : 'dashboard');
    } catch (PDOException $e) {
        error_log((string)$e);
        flash('Die Daten konnten nicht gespeichert werden. Prüfe auf doppelte Kategorien oder ungültige Backupdaten.', 'error');
        redirect($loggedIn ? $page : 'dashboard');
    }
}
if ($loggedIn) sync_recurring();
