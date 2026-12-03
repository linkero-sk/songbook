<?php
// ============================================
// CLI nastroj - sprava tokenov zbormajstrov (STEP-07 / Balik D)
// ============================================
// Spusta sa LEN na serveri (napr. docker exec). Nikdy nie je dostupny
// cez web: nginx blokuje /api/tools/ a skript sam odmietne ine SAPI.
//
// Priklady:
//   php api/tools/choirmaster-token.php create --feed daniela --name "Daniela"
//   php api/tools/choirmaster-token.php list
//   php api/tools/choirmaster-token.php revoke --feed daniela
//   php api/tools/choirmaster-token.php create --feed daniela --name "Daniela" --force
//
// Token sa zobrazi IBA raz pri create/rotate. Do zaznamu sa uklada iba
// SHA-256 hash. Token nie je sucastou repozitara ani manifestu.

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lib' .
    DIRECTORY_SEPARATOR . 'choirmaster-publish.php';

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

function choirmaster_cli_fail($message)
{
    fwrite(STDERR, 'CHYBA: ' . $message . PHP_EOL);
    exit(1);
}

function choirmaster_cli_arg($args, $name, $default)
{
    for ($i = 0; $i < count($args); $i++) {
        if ($args[$i] === '--' . $name && isset($args[$i + 1])) {
            return $args[$i + 1];
        }
        if (strpos($args[$i], '--' . $name . '=') === 0) {
            return substr($args[$i], strlen($name) + 3);
        }
    }
    return $default;
}

function choirmaster_cli_has_flag($args, $name)
{
    for ($i = 0; $i < count($args); $i++) {
        if ($args[$i] === '--' . $name) {
            return true;
        }
    }
    return false;
}

$args = array_slice($argv, 1);
$command = isset($args[0]) ? $args[0] : '';
$authDir = choirmaster_cli_arg($args, 'auth-dir', choirmaster_auth_dir());

if ($command === '' || $command === '--help' || $command === 'help') {
    echo "Pouzitie:" . PHP_EOL;
    echo "  create --feed <slug> --name \"<meno>\" [--force]" . PHP_EOL;
    echo "  list" . PHP_EOL;
    echo "  revoke --feed <slug>" . PHP_EOL;
    echo "  Volitelne: --auth-dir <cesta>" . PHP_EOL;
    exit(0);
}

if ($command === 'create') {
    $feedId = choirmaster_cli_arg($args, 'feed', '');
    $feedName = choirmaster_cli_arg($args, 'name', $feedId);
    $force = choirmaster_cli_has_flag($args, 'force');
    if (!choirmaster_is_feed_id($feedId)) {
        choirmaster_cli_fail('--feed musi byt ASCII slug (a-z, 0-9, -).');
    }
    $feedName = trim(preg_replace('/\s+/', ' ', (string) $feedName));
    if ($feedName === '' || choirmaster_text_length($feedName) > 120) {
        choirmaster_cli_fail('--name musi mat 1 az 120 znakov.');
    }
    $path = choirmaster_record_path($authDir, $feedId);
    if (is_file($path) && !$force) {
        choirmaster_cli_fail(
            'Zaznam pre feed "' . $feedId . '" uz existuje. ' .
            'Pouzi --force na rotaciu tokenu.'
        );
    }
    $secret = bin2hex(random_bytes(32));
    $record = array(
        'app' => 'spevnik-choirmaster',
        'feedId' => $feedId,
        'feedName' => $feedName,
        'tokenSha256' => choirmaster_token_hash($secret),
        'active' => true,
        'createdAt' => gmdate('c'),
        'revokedAt' => null,
    );
    if (!choirmaster_save_record($authDir, $record)) {
        choirmaster_cli_fail('Zaznam sa nepodarilo zapisat do ' . $authDir . '.');
    }
    echo 'feedId: ' . $feedId . PHP_EOL;
    echo 'name:   ' . $feedName . PHP_EOL;
    echo 'token:  ' . $feedId . '.' . $secret . PHP_EOL;
    echo PHP_EOL . 'Token sa zobrazuje iba teraz. Odovzdaj ho zbormajstrovi' .
        ' a nikam ho neukladaj.' . PHP_EOL;
    exit(0);
}

if ($command === 'list') {
    if (!is_dir($authDir)) {
        echo 'Ziadne tokeny (' . $authDir . ' neexistuje).' . PHP_EOL;
        exit(0);
    }
    $files = glob($authDir . DIRECTORY_SEPARATOR . '*.json');
    if (!is_array($files) || !count($files)) {
        echo 'Ziadne tokeny.' . PHP_EOL;
        exit(0);
    }
    sort($files, SORT_STRING);
    foreach ($files as $file) {
        $raw = @file_get_contents($file);
        $record = $raw === false ? null : json_decode($raw, true);
        if (!is_array($record)) {
            echo basename($file) . ": POSKODENY ZAZNAM" . PHP_EOL;
            continue;
        }
        $feedId = isset($record['feedId']) ? $record['feedId'] : '?';
        $name = isset($record['feedName']) ? $record['feedName'] : '';
        $active = !empty($record['active']) ? 'AKTIVNY' : 'ZRUSENY';
        $created = isset($record['createdAt']) ? $record['createdAt'] : '';
        echo $feedId . "\t" . $active . "\t" . $name . "\t" . $created . PHP_EOL;
    }
    exit(0);
}

if ($command === 'revoke') {
    $feedId = choirmaster_cli_arg($args, 'feed', '');
    if (!choirmaster_is_feed_id($feedId)) {
        choirmaster_cli_fail('--feed musi byt ASCII slug (a-z, 0-9, -).');
    }
    $record = choirmaster_load_record($authDir, $feedId);
    if ($record === null) {
        choirmaster_cli_fail('Zaznam pre feed "' . $feedId . '" neexistuje.');
    }
    $record['active'] = false;
    $record['revokedAt'] = gmdate('c');
    if (!choirmaster_save_record($authDir, $record)) {
        choirmaster_cli_fail('Zaznam sa nepodarilo zapisat.');
    }
    echo 'Token pre feed "' . $feedId . '" bol zruseny.' . PHP_EOL;
    exit(0);
}

choirmaster_cli_fail('Neznamy prikaz: ' . $command);
