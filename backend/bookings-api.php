<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/booking_store.php';

function bookings_api_respond(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    try {
        echo json_encode($body, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        error_log('Could not encode booking API response: ' . $exception->getMessage());
        http_response_code(500);
        echo '{"message":"An unexpected server error occurred."}';
    }

    exit;
}

try {
    auth_start_session();
    if (
        !isset($_SESSION['user']['email'])
        || !is_string($_SESSION['user']['email'])
    ) {
        bookings_api_respond(401, ['message' => 'Log in to manage your bookings.']);
    }

    $email = $_SESSION['user']['email'];
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        bookings_api_respond(200, [
            'bookings' => booking_list_for_user($email),
            'csrfToken' => auth_csrf_token(),
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: GET, POST');
        bookings_api_respond(405, ['message' => 'This request method is not supported.']);
    }

    if (!auth_valid_csrf_token($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        bookings_api_respond(403, ['message' => 'Your session expired. Refresh the page and try again.']);
    }

    $requestBody = file_get_contents('php://input');
    if ($requestBody === false || strlen($requestBody) > 16384) {
        bookings_api_respond(400, ['message' => 'The request could not be read.']);
    }

    try {
        $payload = json_decode($requestBody, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        bookings_api_respond(400, ['message' => 'The request must contain valid JSON.']);
    }

    if (!is_array($payload)) {
        bookings_api_respond(400, ['message' => 'The request must contain a JSON object.']);
    }

    $action = $payload['action'] ?? '';
    if ($action === 'create') {
        $date = is_string($payload['date'] ?? null) ? $payload['date'] : '';
        $time = is_string($payload['time'] ?? null) ? $payload['time'] : '';
        $details = [
            'field' => is_string($payload['field'] ?? null) ? $payload['field'] : '',
            'date' => $date,
            'time' => $time,
            'duration' => is_int($payload['duration'] ?? null) ? $payload['duration'] : 0,
        ];
        $booking = booking_create($details, $email);
        if ($booking === null) {
            bookings_api_respond(409, ['message' => 'That field is already booked for part of this time. Choose another time.']);
        }

        bookings_api_respond(201, [
            'message' => 'Your booking is confirmed.',
            'booking' => $booking,
        ]);
    }

    if ($action === 'cancel') {
        $id = is_string($payload['id'] ?? null) ? $payload['id'] : '';
        if (preg_match('/^[a-f0-9]{32}$/D', $id) !== 1) {
            bookings_api_respond(422, ['message' => 'Choose a valid booking to cancel.']);
        }
        if (!booking_cancel($id, $email)) {
            bookings_api_respond(404, ['message' => 'That booking could not be found. Refresh your bookings and try again.']);
        }

        bookings_api_respond(200, ['message' => 'Your booking was cancelled.']);
    }

    bookings_api_respond(400, ['message' => 'Choose a valid booking action.']);
} catch (InvalidArgumentException $exception) {
    bookings_api_respond(422, ['message' => $exception->getMessage()]);
} catch (RuntimeException $exception) {
    error_log('Booking API error: ' . $exception->getMessage());
    bookings_api_respond(500, ['message' => 'Bookings are temporarily unavailable. Please try again later.']);
}
