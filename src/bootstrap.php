<?php
declare(strict_types=1);

function db(bool $initialize = false): PDO
{
    $path = getenv('CRM_DB_PATH') ?: dirname(__DIR__) . '/storage/crm.sqlite';
    $parent = realpath(dirname($path));
    $public = realpath(dirname(__DIR__) . '/public');
    $existing = realpath($path);
    if ($parent === false || $public === false) {
        throw new RuntimeException('Invalid database directory.');
    }
    $resolved = $existing !== false ? $existing : $parent . DIRECTORY_SEPARATOR . basename($path);
    if ($parent === $public || str_starts_with($parent, $public . DIRECTORY_SEPARATOR)
        || $resolved === $public || str_starts_with($resolved, $public . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('The database must be outside the public directory.');
    }
    $path = $resolved;
    if (!$initialize && !is_file($path)) {
        throw new RuntimeException('Database has not been initialized.');
    }
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function query(PDO $db, string $sql, array $params = []): PDOStatement
{
    $s = $db->prepare($sql);
    $s->execute($params);
    return $s;
}

function redirect(string $target = '?'): never
{
    // An empty query-only redirect can retain the original query in some HTTP clients.
    // Use an explicit dashboard query to clear the preceding module/action.
    header('Location: ' . ($target === '?' ? '?view=dashboard' : $target), true, 303);
    exit;
}

function startSession(): void
{
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('stepcrm_session');
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'secure' => $secure,
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
    if ((isset($_SESSION['seen']) && time() - (int)$_SESSION['seen'] > 3600)
        || (isset($_SESSION['uid']) && time() - (int)($_SESSION['authenticated_at'] ?? 0) > 28800)) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['seen'] = time();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function requireCsrf(): void
{
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        http_response_code(403);
        exit('Invalid request. Return to the previous page and try again.');
    }
}

function stringInput(string $key, int $max = 255): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        throw new InvalidArgumentException('Invalid input.');
    }
    $value = trim($value);
    if (!preg_match('//u', $value) || str_contains($value, "\0")) {
        throw new InvalidArgumentException('Invalid text encoding.');
    }
    if (strlen($value) > $max) {
        throw new InvalidArgumentException('Input exceeds the allowed length.');
    }
    return $value;
}

function positiveId(mixed $value): int
{
    if (!is_string($value) && !is_int($value)) return 0;
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? 0 : $id;
}

function crmTimeZone(): DateTimeZone
{
    return new DateTimeZone(getenv('CRM_TIMEZONE') ?: 'Asia/Kolkata');
}

function nowLocal(): string
{
    return (new DateTimeImmutable('now', crmTimeZone()))->format('Y-m-d H:i:s');
}

function flash(string $message, bool $error = false): void
{
    $_SESSION['flash'] = [$message, $error];
}

function authenticate(PDO $db, string $username, string $password): bool
{
    $row = query($db, 'SELECT * FROM users WHERE username = ?', [$username])->fetch();
    if (!$row) {
        // Run a password verification even for an unknown username.
        password_verify($password, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
        return false;
    }
    if ((int)$row['locked_until'] > time()) return false;
    if (!password_verify($password, $row['password_hash'])) {
        // Increment in SQL to avoid losing failures from simultaneous requests.
        $now = time();
        query($db, 'UPDATE users SET
            locked_until=CASE WHEN failed_attempts+1>=5 THEN ? ELSE locked_until END,
            failed_attempts=CASE WHEN failed_attempts+1>=5 THEN 0 ELSE failed_attempts+1 END
            WHERE id=? AND locked_until<=?', [$now + 300, $row['id'], $now]);
        return false;
    }
    $hash = password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT) ? password_hash($password, PASSWORD_DEFAULT) : $row['password_hash'];
    $updated = query($db, 'UPDATE users SET failed_attempts=0, locked_until=0, password_hash=? WHERE id=? AND locked_until<=? AND password_hash=?',
        [$hash, $row['id'], time(), $row['password_hash']]);
    if ($updated->rowCount() !== 1) return false;
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int)$row['id'], 'username' => $row['username'],
        'seen' => time(), 'authenticated_at' => time(), 'csrf' => bin2hex(random_bytes(32))];
    return true;
}
