<?php
// ============================================
// POST /api/publish-categories.php
// ============================================
// STEP-07 / Balik D - autorizovane publikovanie vybranych kategorii.
// Vstup: JSON manifest (app "spevnik-sync", iba inline kategorie).
// Autorizacia: Authorization: Bearer <feedId>.<secret>.
// Vystup: JSON { ok: true, feedId, name, revision, generatedAt, categories,
//                songs } alebo { ok: false, error: "<kod>" }.
// Token sa nikdy nezapisuje do logu ani do odpovede.

require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR .
    'choirmaster-publish.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

function choirmaster_http_respond($status, $payload, $extraHeaders)
{
    http_response_code($status);
    if (is_array($extraHeaders)) {
        foreach ($extraHeaders as $header) {
            header($header);
        }
    }
    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

function choirmaster_http_authorization_header()
{
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        return (string) $_SERVER['HTTP_AUTHORIZATION'];
    }
    if (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        return (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    if (function_exists('getallheaders')) {
        $headers = getallheaders();
        if (is_array($headers)) {
            foreach ($headers as $name => $value) {
                if (strcasecmp((string) $name, 'Authorization') === 0) {
                    return (string) $value;
                }
            }
        }
    }
    return '';
}

$method = isset($_SERVER['REQUEST_METHOD'])
    ? strtoupper((string) $_SERVER['REQUEST_METHOD'])
    : '';

if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($method !== 'POST') {
    choirmaster_http_respond(
        405,
        array('ok' => false, 'error' => 'method-not-allowed'),
        array('Allow: POST, OPTIONS')
    );
}

$declaredLength = isset($_SERVER['CONTENT_LENGTH'])
    ? (int) $_SERVER['CONTENT_LENGTH']
    : 0;
if ($declaredLength > CHOIRMASTER_MAX_BODY_BYTES) {
    choirmaster_http_respond(
        413,
        array('ok' => false, 'error' => 'payload-too-large'),
        null
    );
}

$rawBody = file_get_contents(
    'php://input',
    false,
    null,
    0,
    CHOIRMASTER_MAX_BODY_BYTES + 1
);
if ($rawBody === false) {
    choirmaster_http_respond(
        400,
        array('ok' => false, 'error' => 'invalid-body'),
        null
    );
}
if (strlen($rawBody) > CHOIRMASTER_MAX_BODY_BYTES) {
    choirmaster_http_respond(
        413,
        array('ok' => false, 'error' => 'payload-too-large'),
        null
    );
}

$manifest = json_decode($rawBody, true);
if (!is_array($manifest) || json_last_error() !== JSON_ERROR_NONE) {
    choirmaster_http_respond(
        400,
        array('ok' => false, 'error' => 'invalid-json'),
        null
    );
}

$authDir = choirmaster_auth_dir();
$authenticated = choirmaster_authenticate(
    choirmaster_http_authorization_header(),
    $authDir
);
$record = $authenticated[0];
$authError = $authenticated[1];
if ($record === null) {
    choirmaster_http_respond(
        401,
        array('ok' => false, 'error' => $authError ? $authError : 'invalid-token'),
        array('WWW-Authenticate: Bearer')
    );
}

// 1.77 – overenie tokenu bez publikovania. Staršie verzie aplikácie tento
// kľúč neposielajú, takže ich publikačný tok zostáva bez zmeny.
if (isset($manifest['action']) && $manifest['action'] === 'verify') {
    $verifyName = isset($record['feedName']) &&
        is_string($record['feedName']) &&
        trim($record['feedName']) !== ''
        ? (string) $record['feedName']
        : (string) $record['feedId'];
    choirmaster_http_respond(
        200,
        array(
            'ok' => true,
            'verified' => true,
            'feedId' => (string) $record['feedId'],
            'name' => $verifyName,
        ),
        null
    );
}

$validation = choirmaster_validate_manifest($manifest, $record);
$errors = $validation[0];
$validationCode = $validation[1];
if (is_string($validationCode) && $validationCode !== '') {
    $status = $validationCode === 'kind-forbidden' ||
        $validationCode === 'feed-mismatch'
        ? 403
        : 400;
    choirmaster_http_respond(
        $status,
        array(
            'ok' => false,
            'error' => $validationCode,
            'details' => $errors,
        ),
        null
    );
}

$published = choirmaster_publish(
    $record,
    $manifest,
    choirmaster_downloads_dir()
);
if (empty($published['ok'])) {
    $code = isset($published['code']) ? (string) $published['code'] : 'write-failed';
    $status = 500;
    if ($code === 'feed-owned' || $code === 'feed-mismatch') {
        $status = 403;
    } elseif ($code === 'invalid-feed') {
        $status = 400;
    }
    error_log('[choirmaster-publish] ' . $code);
    choirmaster_http_respond(
        $status,
        array('ok' => false, 'error' => $code),
        null
    );
}

choirmaster_http_respond(
    200,
    array(
        'ok' => true,
        'feedId' => $published['feedId'],
        'name' => $published['name'],
        'revision' => $published['revision'],
        'generatedAt' => $published['generatedAt'],
        'categories' => $published['categories'],
        'songs' => $published['songs'],
    ),
    null
);
