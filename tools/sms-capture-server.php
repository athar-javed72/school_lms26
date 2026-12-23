<?php

declare(strict_types=1);

/*
 * Local SMS capture endpoint (DEC-326). Never deploy this file.
 *
 *   php -S 127.0.0.1:8025 tools/sms-capture-server.php
 *
 * Point an organization SMS provider (driver "http") or the platform fallback at it with:
 *
 *   {"method": "POST", "url": "http://127.0.0.1:8025/send", "format": "json",
 *    "fields": {"to": "to", "body": "body", "sender": "sender", "unicode": "unicode"},
 *    "success": {"http_status": [200], "json_path": "status", "equals": ["OK"]},
 *    "message_id_path": "message_id"}
 *
 * Every POST is written to tools/.sms-capture/ (gitignored) as one JSON file.
 * GET / lists the captured messages, newest first; GET /?format=json returns them as JSON.
 * DELETE / clears the capture folder.
 */

$captureDir = __DIR__.'/.sms-capture';
if (! is_dir($captureDir) && ! mkdir($captureDir, 0775, true) && ! is_dir($captureDir)) {
    http_response_code(500);
    echo 'Cannot create capture directory.';

    return true;
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

$respondJson = static function (int $status, array $body): bool {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

    return true;
};

$captured = static function () use ($captureDir): array {
    $files = glob($captureDir.'/*.json') ?: [];
    rsort($files);

    $messages = [];
    foreach ($files as $file) {
        $decoded = json_decode((string) file_get_contents($file), true);
        if (is_array($decoded)) {
            $messages[] = $decoded;
        }
    }

    return $messages;
};

if ($method === 'POST') {
    $raw = (string) file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    $input = is_array($decoded) ? $decoded : [];
    if ($input === []) {
        parse_str($raw, $input);
    }
    $input = array_merge($_GET, $input);

    $headers = [];
    foreach ($_SERVER as $key => $value) {
        if (str_starts_with($key, 'HTTP_')) {
            $name = strtolower(str_replace('_', '-', substr($key, 5)));
            $headers[$name] = in_array($name, ['authorization', 'x-api-key', 'cookie'], true) ? '[redacted]' : (string) $value;
        }
    }

    $id = 'cap-'.date('Ymd-His').'-'.bin2hex(random_bytes(4));
    $record = [
        'message_id' => $id,
        'received_at' => date(DATE_ATOM),
        'path' => parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH),
        'to' => $input['to'] ?? $input['msisdn'] ?? null,
        'sender' => $input['sender'] ?? $input['mask'] ?? null,
        'unicode' => $input['unicode'] ?? null,
        'body' => $input['body'] ?? $input['text'] ?? $input['message'] ?? null,
        'payload' => $input,
        'headers' => $headers,
    ];

    file_put_contents(
        $captureDir.'/'.$id.'.json',
        json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
    );

    return $respondJson(200, ['status' => 'OK', 'message_id' => $id]);
}

if ($method === 'DELETE') {
    foreach (glob($captureDir.'/*.json') ?: [] as $file) {
        unlink($file);
    }

    return $respondJson(200, ['status' => 'OK', 'cleared' => true]);
}

if (($_GET['format'] ?? '') === 'json') {
    return $respondJson(200, ['messages' => $captured()]);
}

header('Content-Type: text/html; charset=utf-8');
$escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>SMS capture</title>';
echo '<meta http-equiv="refresh" content="5"></head><body>';
echo '<h1>Captured SMS</h1>';

$messages = $captured();
if ($messages === []) {
    echo '<p>No messages captured yet.</p>';
}

foreach ($messages as $message) {
    echo '<article><h2>'.$escape($message['to'] ?? '?').' &middot; '.$escape($message['received_at'] ?? '').'</h2>';
    echo '<p><small>'.$escape($message['message_id'] ?? '').' &middot; sender '.$escape($message['sender'] ?? '-').'</small></p>';
    echo '<pre dir="auto">'.$escape($message['body'] ?? '').'</pre></article><hr>';
}

echo '</body></html>';

return true;
