<?php

function booking_open_store()
{
    $directory = __DIR__ . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the booking data directory.');
    }

    $handle = @fopen($directory . DIRECTORY_SEPARATOR . 'bookings.txt', 'c+');
    if ($handle === false) {
        throw new RuntimeException('Could not open the booking data file.');
    }

    return $handle;
}

function booking_read_all($handle): array
{
    if (!rewind($handle)) {
        throw new RuntimeException('Could not read the booking data file.');
    }

    $contents = stream_get_contents($handle);
    if ($contents === false) {
        throw new RuntimeException('Could not read the booking data file.');
    }
    if ($contents === '') {
        return [];
    }

    $lines = preg_split('/\r\n|\n|\r/', rtrim($contents, "\r\n"));
    if ($lines === false) {
        throw new RuntimeException('Could not parse the booking data file.');
    }

    $bookings = [];
    foreach ($lines as $line) {
        try {
            $booking = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('The booking data file contains invalid JSON.', 0, $exception);
        }

        if (
            !is_array($booking)
            || !isset(
                $booking['id'],
                $booking['user_email'],
                $booking['field'],
                $booking['date'],
                $booking['time'],
                $booking['duration']
            )
            || !is_string($booking['id'])
            || !is_string($booking['user_email'])
            || !is_string($booking['field'])
            || !is_string($booking['date'])
            || !is_string($booking['time'])
            || !is_int($booking['duration'])
            || preg_match('/^[a-f0-9]{32}$/D', $booking['id']) !== 1
            || filter_var($booking['user_email'], FILTER_VALIDATE_EMAIL) === false
            || !in_array($booking['field'], ['field-a', 'field-b'], true)
            || !in_array($booking['duration'], [1, 2], true)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $booking['date'])
            || !preg_match('/^\d{2}:\d{2}$/D', $booking['time'])
            || !checkdate(
                (int) substr($booking['date'], 5, 2),
                (int) substr($booking['date'], 8, 2),
                (int) substr($booking['date'], 0, 4)
            )
        ) {
            throw new RuntimeException('The booking data file contains an invalid booking record.');
        }

        booking_start_timestamp($booking);
        $bookings[] = $booking;
    }

    return $bookings;
}

function booking_with_store_lock(callable $operation)
{
    $handle = booking_open_store();
    try {
        if (!@flock($handle, LOCK_EX)) {
            throw new RuntimeException('Could not lock the booking data file.');
        }

        return $operation($handle);
    } finally {
        if (is_resource($handle)) {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }
}

function booking_write_all($handle, array $bookings): void
{
    $contents = '';
    foreach ($bookings as $booking) {
        try {
            $contents .= json_encode($booking, JSON_THROW_ON_ERROR) . PHP_EOL;
        } catch (JsonException $exception) {
            throw new RuntimeException('Could not encode a booking record.', 0, $exception);
        }
    }

    if (!rewind($handle) || !@ftruncate($handle, 0)) {
        throw new RuntimeException('Could not update the booking data file.');
    }

    $bytesWritten = 0;
    while ($bytesWritten < strlen($contents)) {
        $written = @fwrite($handle, substr($contents, $bytesWritten));
        if ($written === false || $written === 0) {
            throw new RuntimeException('Could not save the booking data.');
        }
        $bytesWritten += $written;
    }

    if (!@fflush($handle)) {
        throw new RuntimeException('Could not save the booking data.');
    }
}

function booking_start_timestamp(array $booking): int
{
    $start = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i',
        $booking['date'] . ' ' . $booking['time']
    );
    if ($start === false || $start->format('Y-m-d H:i') !== $booking['date'] . ' ' . $booking['time']) {
        throw new RuntimeException('The booking data file contains an invalid date or time.');
    }

    return $start->getTimestamp();
}

function booking_list_for_user(string $email): array
{
    return booking_with_store_lock(static function ($handle) use ($email): array {
        $bookings = array_values(array_filter(
            booking_read_all($handle),
            static fn (array $booking): bool => $booking['user_email'] === $email
        ));

        foreach ($bookings as &$booking) {
            unset($booking['user_email']);
        }
        unset($booking);

        return $bookings;
    });
}

function booking_create(array $details, string $email): ?array
{
    if (
        !in_array($details['field'], ['field-a', 'field-b'], true)
        || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $details['date'])
        || !preg_match('/^\d{2}:\d{2}$/D', $details['time'])
        || !checkdate(
            (int) substr($details['date'], 5, 2),
            (int) substr($details['date'], 8, 2),
            (int) substr($details['date'], 0, 4)
        )
        || !in_array($details['duration'], [1, 2], true)
    ) {
        throw new InvalidArgumentException('Choose a valid field, date, time, and duration.');
    }

    $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $details['date'] . ' ' . $details['time']);
    if ($start === false || $start->format('Y-m-d H:i') !== $details['date'] . ' ' . $details['time']) {
        throw new InvalidArgumentException('Choose a valid field, date, time, and duration.');
    }

    if ($start->getTimestamp() <= time()) {
        throw new InvalidArgumentException('Choose a future date and time for your booking.');
    }

    return booking_with_store_lock(static function ($handle) use ($details, $email, $start): ?array {
        $bookings = booking_read_all($handle);
        $requestedStart = $start->getTimestamp();
        $requestedEnd = $requestedStart + $details['duration'] * 3600;

        foreach ($bookings as $booking) {
            if ($booking['field'] !== $details['field']) {
                continue;
            }

            $existingStart = booking_start_timestamp($booking);
            $existingEnd = $existingStart + $booking['duration'] * 3600;
            if ($requestedStart < $existingEnd && $requestedEnd > $existingStart) {
                return null;
            }
        }

        $booking = [
            'id' => bin2hex(random_bytes(16)),
            'user_email' => $email,
            'field' => $details['field'],
            'date' => $details['date'],
            'time' => $details['time'],
            'duration' => $details['duration'],
        ];
        $bookings[] = $booking;
        booking_write_all($handle, $bookings);

        unset($booking['user_email']);
        return $booking;
    });
}

function booking_cancel(string $id, string $email): bool
{
    return booking_with_store_lock(static function ($handle) use ($id, $email): bool {
        $bookings = booking_read_all($handle);
        $remaining = [];
        $removed = false;

        foreach ($bookings as $booking) {
            if ($booking['id'] === $id && $booking['user_email'] === $email) {
                $removed = true;
                continue;
            }
            $remaining[] = $booking;
        }

        if ($removed) {
            booking_write_all($handle, $remaining);
        }

        return $removed;
    });
}
