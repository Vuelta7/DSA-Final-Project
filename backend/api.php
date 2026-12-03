<?php
require_once __DIR__ . '/auth.php';

function api_respond(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    try {
        echo json_encode($body, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        error_log('Could not encode authentication API response: ' . $exception->getMessage());
        http_response_code(500);
        echo '{"message":"An unexpected server error occurred."}';
    }

    exit;
}

function api_user_payload(): array
{
    return [
        'name' => $_SESSION['user']['name'],
        'email' => $_SESSION['user']['email'],
    ];
}

try {
    auth_start_session();

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $user = isset($_SESSION['user']) && is_array($_SESSION['user'])
            ? api_user_payload()
            : null;

        api_respond(200, [
            'authenticated' => $user !== null,
            'user' => $user,
            'csrfToken' => auth_csrf_token(),
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: GET, POST');
        api_respond(405, ['message' => 'This request method is not supported.']);
    }

    $requestBody = file_get_contents('php://input');
    if ($requestBody === false || strlen($requestBody) > 16384) {
        api_respond(400, ['message' => 'The request could not be read.']);
    }

    try {
        $payload = json_decode($requestBody, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        api_respond(400, ['message' => 'The request must contain valid JSON.']);
    }

    if (!is_array($payload)) {
        api_respond(400, ['message' => 'The request must contain a JSON object.']);
    }

    if (!auth_valid_csrf_token($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        api_respond(403, ['message' => 'Your session expired. Refresh the page and try again.']);
    }

    $action = $payload['action'] ?? '';

    if ($action === 'register') {
        $name = trim(is_string($payload['name'] ?? null) ? $payload['name'] : '');
        $phone = trim(is_string($payload['phone'] ?? null) ? $payload['phone'] : '');
        $email = strtolower(trim(is_string($payload['email'] ?? null) ? $payload['email'] : ''));
        $password = is_string($payload['password'] ?? null) ? $payload['password'] : '';

        if ($name === '' || strlen($name) > 200) {
            api_respond(422, ['message' => 'Enter a name that is no longer than 100 characters.']);
        }
        if (
            strlen($phone) < 6
            || strlen($phone) > 32
            || preg_match('/^[0-9+().\-\s]+$/D', $phone) !== 1
        ) {
            api_respond(422, ['message' => 'Enter a valid phone number.']);
        }
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            api_respond(422, ['message' => 'Enter a valid email address.']);
        }
        if (strlen($password) < 8 || strlen($password) > 72) {
            api_respond(422, ['message' => 'Choose a password between 8 and 72 characters.']);
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if ($passwordHash === false) {
            throw new RuntimeException('Could not hash the new user password.');
        }

        if (!auth_register_user([
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'password_hash' => $passwordHash,
        ])) {
            api_respond(409, ['message' => 'An account with that email already exists.']);
        }

        api_respond(201, ['message' => 'Your account was created. You can now log in.']);
    }

    if ($action === 'login') {
        $email = strtolower(trim(is_string($payload['email'] ?? null) ? $payload['email'] : ''));
        $password = is_string($payload['password'] ?? null) ? $payload['password'] : '';
        $user = filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            ? auth_find_user($email)
            : null;

        if ($user === null || !password_verify($password, $user['password_hash'])) {
            api_respond(401, ['message' => 'Email or password is incorrect.']);
        }

        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Could not refresh the authentication session.');
        }

        $_SESSION['user'] = [
            'name' => $user['name'],
            'email' => $user['email'],
        ];
        unset($_SESSION['csrf_token']);

        api_respond(200, [
            'message' => 'You are now logged in.',
            'authenticated' => true,
            'user' => api_user_payload(),
            'csrfToken' => auth_csrf_token(),
        ]);
    }

    if ($action === 'logout') {
        auth_logout();
        api_respond(200, ['message' => 'You have been logged out.']);
    }

    api_respond(400, ['message' => 'Choose a valid authentication action.']);
} catch (RuntimeException $exception) {
    error_log('Authentication API error: ' . $exception->getMessage());
    api_respond(500, ['message' => 'Authentication is temporarily unavailable. Please try again later.']);
}
