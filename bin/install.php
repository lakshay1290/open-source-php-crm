<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

if (PHP_SAPI !== 'cli') exit('Run this installer in a terminal.');
if (PHP_VERSION_ID < 80100 || !extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "PHP 8.1+ and pdo_sqlite are required.\n");
    exit(1);
}
umask(0077);
try {
    $pdo = db(true);
    $pdo->exec(file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
    if ($pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
        echo "An administrator already exists. No changes made to accounts.\n";
        exit;
    }
    echo "Administrator username: ";
    $user = trim((string)fgets(STDIN));
    if (!preg_match('/^[a-zA-Z0-9_.-]{3,40}$/', $user)) {
        throw new RuntimeException('Use 3–40 letters, numbers, dots, hyphens or underscores.');
    }
    echo "Password (12–72 bytes; input may be visible if hidden input is unavailable): ";
    $hidden = false;
    if (function_exists('exec') && function_exists('stream_isatty') && stream_isatty(STDIN) && PHP_OS_FAMILY !== 'Windows') {
        exec('stty -echo 2>/dev/null', $out, $code);
        $hidden = $code === 0;
    }
    try {
        $password = rtrim((string)fgets(STDIN), "\r\n");
    } finally {
        if ($hidden) exec('stty echo 2>/dev/null');
        echo PHP_EOL;
    }
    if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new RuntimeException('Password must be 12–72 bytes and may not contain NUL.');
    }
    query($pdo, 'INSERT INTO users (username, password_hash) VALUES (?, ?)', [$user, password_hash($password, PASSWORD_DEFAULT)]);
    unset($password);
    echo "Installation complete. Start the local server with: php -S 127.0.0.1:8000 -t public\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Installation failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
