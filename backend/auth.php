<?php

function auth_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $isHttps,
        'samesite' => 'Lax',
        'path' => '/',
    ]);

    if (!session_start()) {
        throw new RuntimeException('Could not start the authentication session.');
    }
}

function auth_csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function auth_valid_csrf_token(mixed $token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function auth_open_user_store()
{
    $directory = __DIR__ . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the user data directory.');
    }

    $handle = @fopen($directory . DIRECTORY_SEPARATOR . 'users.txt', 'c+');
    if ($handle === false) {
        throw new RuntimeException('Could not open the user data file.');
    }

    return $handle;
}

function auth_read_users($handle): array
{
    if (!rewind($handle)) {
        throw new RuntimeException('Could not read the user data file.');
    }

    $contents = stream_get_contents($handle);
    if ($contents === false) {
        throw new RuntimeException('Could not read the user data file.');
    }
    if ($contents === '') {
        return [];
    }

    $lines = preg_split('/\r\n|\n|\r/', rtrim($contents, "\r\n"));
    if ($lines === false) {
        throw new RuntimeException('Could not parse the user data file.');
    }

    $users = [];
    foreach ($lines as $line) {
        try {
            $user = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('The user data file contains invalid JSON.', 0, $exception);
        }

        if (
            !is_array($user)
            || !isset($user['name'], $user['phone'], $user['email'], $user['password_hash'])
            || !is_string($user['name'])
            || !is_string($user['phone'])
            || !is_string($user['email'])
            || !is_string($user['password_hash'])
        ) {
            throw new RuntimeException('The user data file contains an invalid user record.');
        }

        $users[] = $user;
    }

    return $users;
}

function auth_register_user(array $newUser): bool
{
    $handle = auth_open_user_store();
    try {
        if (!@flock($handle, LOCK_EX)) {
            throw new RuntimeException('Could not lock the user data file.');
        }

        foreach (auth_read_users($handle) as $user) {
            if ($user['email'] === $newUser['email']) {
                return false;
            }
        }

        if (@fseek($handle, 0, SEEK_END) !== 0) {
            throw new RuntimeException('Could not append to the user data file.');
        }
        $originalSize = ftell($handle);
        if ($originalSize === false) {
            throw new RuntimeException('Could not determine the user data file size.');
        }

        try {
            $record = json_encode($newUser, JSON_THROW_ON_ERROR) . PHP_EOL;
        } catch (JsonException $exception) {
            throw new RuntimeException('Could not encode the new user record.', 0, $exception);
        }

        $bytesWritten = 0;
        while ($bytesWritten < strlen($record)) {
            $written = @fwrite($handle, substr($record, $bytesWritten));
            if ($written === false || $written === 0) {
                @ftruncate($handle, $originalSize);
                throw new RuntimeException('Could not save the new user record.');
            }
            $bytesWritten += $written;
        }

        if (!@fflush($handle)) {
            @ftruncate($handle, $originalSize);
            throw new RuntimeException('Could not save the new user record.');
        }

        return true;
    } finally {
        if (is_resource($handle)) {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }
}

function auth_find_user(string $email): ?array
{
    $handle = auth_open_user_store();
    try {
        if (!@flock($handle, LOCK_SH)) {
            throw new RuntimeException('Could not lock the user data file.');
        }

        foreach (auth_read_users($handle) as $user) {
            if ($user['email'] === $email) {
                return $user;
            }
        }

        return null;
    } finally {
        if (is_resource($handle)) {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }
}

function auth_logout(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $cookie['path'],
            'domain' => $cookie['domain'],
            'secure' => $cookie['secure'],
            'httponly' => $cookie['httponly'],
            'samesite' => $cookie['samesite'] ?? 'Lax',
        ]);
    }

    session_destroy();
}
