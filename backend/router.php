<?php
require_once __DIR__ . '/auth.php';

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (!is_string($requestPath)) {
    http_response_code(400);
    exit;
}

if ($requestPath === '/api/auth') {
    require __DIR__ . '/api.php';
    exit;
}

if ($requestPath === '/api/bookings') {
    require __DIR__ . '/bookings-api.php';
    exit;
}

$page = $requestPath === '/' ? '/login.html' : $requestPath;
if (str_contains($page, '\\') || preg_match('/(?:^|\/)\.\.(?:\/|$)/', $page) === 1) {
    http_response_code(404);
    exit;
}

$frontendRoot = realpath(__DIR__ . '/../frontend');
$filePath = $frontendRoot === false ? false : realpath($frontendRoot . $page);
if (
    $frontendRoot === false
    || $filePath === false
    || !str_starts_with($filePath, $frontendRoot . DIRECTORY_SEPARATOR)
    || !is_file($filePath)
) {
    http_response_code(404);
    exit;
}

$extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
$contentTypes = [
    'html' => 'text/html; charset=utf-8',
    'css' => 'text/css; charset=utf-8',
    'js' => 'text/javascript; charset=utf-8',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
];
if (!isset($contentTypes[$extension])) {
    http_response_code(404);
    exit;
}

if ($page === '/dashboard.html') {
    auth_start_session();
    if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
        header('Location: /login.html', true, 303);
        exit;
    }
}

header('Content-Type: ' . $contentTypes[$extension]);
if ($extension === 'html') {
    header('Cache-Control: no-store');
}
readfile($filePath);
