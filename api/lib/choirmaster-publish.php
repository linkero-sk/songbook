<?php
// ============================================
// CHOIRMASTER PUBLISH - serverova cast Balika D (STEP-07)
// ============================================
// Autorizovane publikovanie VYBRANYCH kategorii zbormajstrom.
// - Kazdy zbormajster ma vlastny feed (feedId = identita tokenu).
// - Endpoint zapisuje iba do svojho feedu; cudzie feedy nikdy nemeni.
// - Prijima iba manifest s inline kategoriemi; strany, anotacie ani
//   nahravky neprijme.
// - Bez databazy: tokeny su JSON subory v adresari mimo web rootu,
//   ulozene iba ako SHA-256 hash.
// - PHP 7.2 kompatibilne (produkcny image webdevops/php-nginx).

if (!defined('CHOIRMASTER_LIB_LOADED')) {
    define('CHOIRMASTER_LIB_LOADED', true);
}

if (!defined('CHOIRMASTER_TOKEN_SCHEME')) {
    define('CHOIRMASTER_TOKEN_SCHEME', 'spevnik-choirmaster:');
}
if (!defined('CHOIRMASTER_MAX_BODY_BYTES')) {
    define('CHOIRMASTER_MAX_BODY_BYTES', 1048576);
}
if (!defined('CHOIRMASTER_MAX_CATEGORIES')) {
    define('CHOIRMASTER_MAX_CATEGORIES', 100);
}
if (!defined('CHOIRMASTER_MAX_SONGS')) {
    define('CHOIRMASTER_MAX_SONGS', 1000);
}
if (!defined('CHOIRMASTER_FEED_PATTERN')) {
    define('CHOIRMASTER_FEED_PATTERN', '/^[a-z0-9]+(?:-[a-z0-9]+)*$/');
}
if (!defined('CHOIRMASTER_HEX256_PATTERN')) {
    define('CHOIRMASTER_HEX256_PATTERN', '/^[a-f0-9]{64}$/');
}
if (!defined('CHOIRMASTER_GROUP_KEY_PATTERN')) {
    define('CHOIRMASTER_GROUP_KEY_PATTERN', '/^[A-Za-z0-9._:-]{1,200}$/');
}
if (!defined('CHOIRMASTER_SAFE_ID_PATTERN')) {
    define('CHOIRMASTER_SAFE_ID_PATTERN', '/^[A-Za-z0-9_-]{0,32}$/');
}

/** Dlzka textu v znakoch (mbstring nemusi byt vzdy dostupny). */
function choirmaster_text_length($value)
{
    $text = (string) $value;
    if (function_exists('mb_strlen')) {
        return mb_strlen($text, 'UTF-8');
    }
    return strlen($text);
}

/** Korenovy adresar aplikacie (v kontajneri /app). */
function choirmaster_root_dir()
{
    // .../api/lib/choirmaster-publish.php -> .../
    return dirname(dirname(dirname(__FILE__)));
}

/** Adresar s tokenmi zbormajstrov; mimo web rootu a bez statickeho servovania. */
function choirmaster_auth_dir()
{
    $env = getenv('CHOIRMASTER_AUTH_DIR');
    if (is_string($env) && $env !== '') {
        return rtrim($env, DIRECTORY_SEPARATOR);
    }
    // Produkcny obraz vytvara tento adresar (Dockerfile); je mimo /app.
    // Fallback pre lokalne testy a obraz bez pripraveneho adresara.
    $systemDir = DIRECTORY_SEPARATOR . 'var' . DIRECTORY_SEPARATOR . 'lib' .
        DIRECTORY_SEPARATOR . 'spevnik' . DIRECTORY_SEPARATOR .
        'choirmaster-auth';
    if (is_dir($systemDir)) {
        return $systemDir;
    }
    return choirmaster_root_dir() . DIRECTORY_SEPARATOR . 'choirmaster-auth';
}

/** Adresar downloadov (rovnaky ako v list-downloads.php). */
function choirmaster_downloads_dir()
{
    return choirmaster_root_dir() . DIRECTORY_SEPARATOR . 'downloads';
}

/** Hash tajnej casti tokenu; v recorde nikdy nie je samotny token. */
function choirmaster_token_hash($secret)
{
    return hash('sha256', CHOIRMASTER_TOKEN_SCHEME . (string) $secret);
}

/** Je feedId platny ASCII slug? */
function choirmaster_is_feed_id($value)
{
    return is_string($value) && preg_match(CHOIRMASTER_FEED_PATTERN, $value) === 1;
}

/** Cesta k zaznamu jedneho zbormajstra. */
function choirmaster_record_path($authDir, $feedId)
{
    return rtrim($authDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $feedId . '.json';
}

/**
 * Nacita zaznam zbormajstra. Chybajuci alebo poskodeny subor = null.
 * @return array|null
 */
function choirmaster_load_record($authDir, $feedId)
{
    if (!choirmaster_is_feed_id($feedId)) {
        return null;
    }
    $path = choirmaster_record_path($authDir, $feedId);
    if (!is_file($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    if ($raw === false) {
        return null;
    }
    $record = json_decode($raw, true);
    if (!is_array($record)) {
        return null;
    }
    if (!isset($record['feedId']) || (string) $record['feedId'] !== $feedId) {
        return null;
    }
    if (!isset($record['tokenSha256']) || !is_string($record['tokenSha256'])) {
        return null;
    }
    return $record;
}

/**
 * Vlastnik, ktoremu sa maju prisposobit subory v auth adresari.
 * PHP-FPM bezi ako `application`; CLI sa casto spusta ako root, preto
 * root prepne vlastnictvo na `application`, ak existuje. Inak sa pouzije
 * vlastnik adresara (lokalne testy, ine obrazy).
 * @return array [uid|false, gid|false]
 */
function choirmaster_target_owner($authDir)
{
    if (function_exists('posix_geteuid') &&
        function_exists('posix_getpwnam') &&
        posix_geteuid() === 0) {
        $user = posix_getpwnam('application');
        if (is_array($user)) {
            return array($user['uid'], $user['gid']);
        }
    }
    return array(@fileowner($authDir), @filegroup($authDir));
}

/**
 * Zapise zaznam zbormajstra (pouziva CLI nastroj a testy).
 * @return bool
 */
function choirmaster_save_record($authDir, $record)
{
    if (!is_array($record) || !isset($record['feedId'])) {
        return false;
    }
    $feedId = (string) $record['feedId'];
    if (!choirmaster_is_feed_id($feedId)) {
        return false;
    }
    if (!is_dir($authDir)) {
        if (!@mkdir($authDir, 0750, true) && !is_dir($authDir)) {
            return false;
        }
        // CLI sa casto spusta ako root; adresar aj zaznam musia patrit
        // pouzivatelovi PHP-FPM, inak ich endpoint neprecita.
        $target = choirmaster_target_owner(dirname($authDir));
        if ($target[0] !== false) {
            @chown($authDir, $target[0]);
        }
        if ($target[1] !== false) {
            @chgrp($authDir, $target[1]);
        }
    }
    $json = choirmaster_canonical_json($record);
    $path = choirmaster_record_path($authDir, $feedId);
    $tmp = $path . '.tmp-' . getmypid();
    if (@file_put_contents($tmp, $json) === false) {
        return false;
    }
    // Vlastnik adresara (PHP-FPM) musi vediet zaznam precitat; samotny
    // adresar je mimo web rootu a ma 0750.
    $target = choirmaster_target_owner($authDir);
    if ($target[0] !== false) {
        @chown($tmp, $target[0]);
    }
    if ($target[1] !== false) {
        @chgrp($tmp, $target[1]);
    }
    @chmod($tmp, 0640);
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/**
 * Overi Authorization: Bearer <feedId>.<secret>.
 * @return array [record|null, errorCode|null]
 */
function choirmaster_authenticate($authorizationHeader, $authDir)
{
    $header = trim((string) $authorizationHeader);
    if ($header === '' || !preg_match('/^Bearer\s+(\S+)$/i', $header, $match)) {
        return array(null, 'invalid-token');
    }
    $token = $match[1];
    if (!preg_match('/^([a-z0-9]+(?:-[a-z0-9]+)*)\.([a-f0-9]{64})$/', $token, $parts)) {
        return array(null, 'invalid-token');
    }
    $feedId = $parts[1];
    $secret = $parts[2];
    $record = choirmaster_load_record($authDir, $feedId);
    if ($record === null) {
        return array(null, 'invalid-token');
    }
    if (empty($record['active'])) {
        return array(null, 'invalid-token');
    }
    $expected = isset($record['tokenSha256']) ? (string) $record['tokenSha256'] : '';
    if ($expected === '' || !hash_equals($expected, choirmaster_token_hash($secret))) {
        return array(null, 'invalid-token');
    }
    return array($record, null);
}

// ------------------------------------------------------------------
// Kanonicky JSON (rovnaky vystup ako src/modules/sync-format.js)
// ------------------------------------------------------------------

function choirmaster_is_list($value)
{
    if (!is_array($value)) {
        return false;
    }
    $index = 0;
    foreach ($value as $key => $unused) {
        if ($key !== $index) {
            return false;
        }
        $index += 1;
    }
    return true;
}

function choirmaster_canonical_json($value)
{
    if ($value === null) {
        return 'null';
    }
    if (is_bool($value)) {
        return $value ? 'true' : 'false';
    }
    if (is_int($value)) {
        return (string) $value;
    }
    if (is_float($value)) {
        if (!is_finite($value)) {
            return 'null';
        }
        $encoded = json_encode($value);
        return $encoded === false ? 'null' : $encoded;
    }
    if (is_string($value)) {
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $encoded === false ? 'null' : $encoded;
    }
    if (is_array($value)) {
        if (choirmaster_is_list($value)) {
            $parts = array();
            foreach ($value as $item) {
                $parts[] = choirmaster_canonical_json($item);
            }
            return '[' . implode(',', $parts) . ']';
        }
        $keys = array_keys($value);
        sort($keys, SORT_STRING);
        $parts = array();
        foreach ($keys as $key) {
            $parts[] = choirmaster_canonical_json((string) $key) . ':' .
                choirmaster_canonical_json($value[$key]);
        }
        return '{' . implode(',', $parts) . '}';
    }
    return 'null';
}

// ------------------------------------------------------------------
// Validacia manifestu - iba kategorie
// ------------------------------------------------------------------

function choirmaster_validate_author($author, &$errors)
{
    if ($author === null || $author === false) {
        return null;
    }
    if (!is_array($author) || choirmaster_is_list($author)) {
        $errors[] = 'author: nie je objekt';
        return null;
    }
    $name = isset($author['name']) && is_string($author['name'])
        ? trim(preg_replace('/\s+/', ' ', $author['name']))
        : '';
    if ($name === '' || choirmaster_text_length($name) > 40) {
        $errors[] = 'author.name: neplatne meno';
        return null;
    }
    $out = array('name' => $name, 'avatarId' => '', 'colorId' => '');
    foreach (array('avatarId', 'colorId') as $field) {
        if (isset($author[$field]) && $author[$field] !== '') {
            if (!is_string($author[$field]) ||
                preg_match(CHOIRMASTER_SAFE_ID_PATTERN, $author[$field]) !== 1) {
                $errors[] = 'author.' . $field . ': neplatna hodnota';
                return null;
            }
            $out[$field] = $author[$field];
        }
    }
    return $out;
}

/**
 * Overi manifest od zbormajstra.
 * @return array [errors[], errorCode|null]
 */
function choirmaster_validate_manifest($manifest, $record)
{
    $errors = array();
    if (!is_array($manifest) || choirmaster_is_list($manifest)) {
        return array(array('manifest: nie je objekt'), 'invalid-manifest');
    }
    if (!isset($manifest['app']) || $manifest['app'] !== 'spevnik-sync') {
        $errors[] = 'manifest.app: neznamy';
    }
    if (!isset($manifest['type']) || $manifest['type'] !== 'manifest') {
        $errors[] = 'manifest.type: neznamy';
    }
    if (!isset($manifest['schemaVersion']) || $manifest['schemaVersion'] !== 1) {
        $errors[] = 'manifest.schemaVersion: neznamy';
    }
    $recordFeedId = (string) $record['feedId'];
    if (!isset($manifest['feedId']) || !is_string($manifest['feedId']) ||
        $manifest['feedId'] !== $recordFeedId) {
        return array(array('manifest.feedId: cudzi feed'), 'feed-mismatch');
    }
    if (!isset($manifest['name']) || !is_string($manifest['name']) ||
        trim($manifest['name']) === '' || choirmaster_text_length($manifest['name']) > 120) {
        $errors[] = 'manifest.name: neplatny nazov';
    }
    if (!isset($manifest['revision']) || !is_numeric($manifest['revision'])) {
        $errors[] = 'manifest.revision: neplatne cislo';
    }
    if (!isset($manifest['generatedAt']) || !is_string($manifest['generatedAt']) ||
        strtotime($manifest['generatedAt']) === false) {
        $errors[] = 'manifest.generatedAt: neplatny datum';
    }

    if (!isset($manifest['songs']) || !is_array($manifest['songs']) ||
        !choirmaster_is_list($manifest['songs'])) {
        $errors[] = 'manifest.songs: chyba pole';
        $songs = array();
    } else {
        $songs = $manifest['songs'];
    }
    if (count($songs) > CHOIRMASTER_MAX_SONGS) {
        $errors[] = 'manifest.songs: prilis vela polozek';
    }
    $songKeys = array();
    foreach ($songs as $index => $song) {
        $prefix = 'songs[' . $index . ']';
        if (!is_array($song) || choirmaster_is_list($song)) {
            $errors[] = $prefix . ': nie je objekt';
            continue;
        }
        $key = isset($song['groupKey']) ? $song['groupKey'] : null;
        if (!is_string($key) || preg_match(CHOIRMASTER_GROUP_KEY_PATTERN, $key) !== 1) {
            $errors[] = $prefix . '.groupKey: neplatny kluc';
            continue;
        }
        if (isset($songKeys[$key])) {
            $errors[] = $prefix . '.groupKey: duplicitny kluc';
        }
        $songKeys[$key] = true;
        if (!isset($song['number']) || !is_string($song['number'])) {
            $errors[] = $prefix . '.number: chyba cislo';
        }
        if (!isset($song['title']) || !is_string($song['title'])) {
            $errors[] = $prefix . '.title: chyba nazov';
        }
        if (!isset($song['pageCount']) || !is_int($song['pageCount']) ||
            $song['pageCount'] < 1) {
            $errors[] = $prefix . '.pageCount: neplatny pocet';
        }
    }

    $author = array_key_exists('author', $manifest)
        ? choirmaster_validate_author($manifest['author'], $errors)
        : null;

    if (!isset($manifest['kinds']) || !is_array($manifest['kinds']) ||
        choirmaster_is_list($manifest['kinds'])) {
        $errors[] = 'manifest.kinds: chyba objekt';
        return array($errors, 'invalid-manifest');
    }
    $kinds = $manifest['kinds'];
    $allowedKinds = array('pages', 'categories', 'annotations', 'audio');
    foreach ($kinds as $kindName => $unused) {
        if (!in_array($kindName, $allowedKinds, true)) {
            return array(array('kinds: nepovoleny typ'), 'kind-forbidden');
        }
    }
    foreach (array('pages', 'annotations', 'audio') as $kindName) {
        if (!array_key_exists($kindName, $kinds)) {
            $errors[] = 'kinds.' . $kindName . ': chyba sekcia';
            continue;
        }
        $section = $kinds[$kindName];
        if (!is_array($section) || choirmaster_is_list($section)) {
            $errors[] = 'kinds.' . $kindName . ': nie je objekt';
            continue;
        }
        if (!isset($section['items']) || !is_array($section['items'])) {
            $errors[] = 'kinds.' . $kindName . '.items: chyba pole';
            continue;
        }
        if (count($section['items']) > 0) {
            return array(
                array('kinds.' . $kindName . ': zbormajster nemoze publikovat tento typ'),
                'kind-forbidden',
            );
        }
    }
    if (!array_key_exists('categories', $kinds)) {
        $errors[] = 'kinds.categories: chyba sekcia';
        return array($errors, 'invalid-manifest');
    }
    $categoriesSection = $kinds['categories'];
    if (!is_array($categoriesSection) || choirmaster_is_list($categoriesSection)) {
        $errors[] = 'kinds.categories: nie je objekt';
        return array($errors, 'invalid-manifest');
    }
    if (!isset($categoriesSection['schemaVersion']) ||
        $categoriesSection['schemaVersion'] !== 1) {
        $errors[] = 'kinds.categories.schemaVersion: neznama verzia';
    }
    if (!isset($categoriesSection['items']) || !is_array($categoriesSection['items'])) {
        $errors[] = 'kinds.categories.items: chyba pole';
        return array($errors, 'invalid-manifest');
    }
    $items = $categoriesSection['items'];
    if (count($items) > CHOIRMASTER_MAX_CATEGORIES) {
        $errors[] = 'kinds.categories.items: prilis vela polozek';
    }
    $referencedSongs = array();
    $itemKeys = array();
    foreach ($items as $index => $item) {
        $prefix = 'categories.items[' . $index . ']';
        if (!is_array($item) || choirmaster_is_list($item)) {
            $errors[] = $prefix . ': nie je objekt';
            continue;
        }
        foreach ($item as $itemKey => $unused) {
            if (!in_array($itemKey, array('key', 'sha256', 'rev', 'inline'), true)) {
                return array(
                    array($prefix . ': nepovolene pole ' . $itemKey),
                    'kind-forbidden',
                );
            }
        }
        $key = isset($item['key']) ? $item['key'] : null;
        if (!is_string($key) || $key === '' || choirmaster_text_length($key) > 200) {
            $errors[] = $prefix . '.key: neplatny kluc';
        } elseif (isset($itemKeys[$key])) {
            $errors[] = $prefix . '.key: duplicitny kluc';
        } else {
            $itemKeys[$key] = true;
        }
        $sha = isset($item['sha256']) ? $item['sha256'] : null;
        $rev = isset($item['rev']) ? $item['rev'] : null;
        if (!is_string($sha) || preg_match(CHOIRMASTER_HEX256_PATTERN, $sha) !== 1) {
            $errors[] = $prefix . '.sha256: neplatny hash';
        }
        if (!is_string($rev) || preg_match(CHOIRMASTER_HEX256_PATTERN, $rev) !== 1) {
            $errors[] = $prefix . '.rev: neplatny hash';
        }
        if (is_string($sha) && is_string($rev) && $sha !== $rev) {
            $errors[] = $prefix . ': sha256 a rev sa lisia';
        }
        if (!isset($item['inline']) || !is_array($item['inline']) ||
            choirmaster_is_list($item['inline'])) {
            $errors[] = $prefix . '.inline: chyba objekt';
            continue;
        }
        $inline = $item['inline'];
        foreach ($inline as $inlineKey => $unused) {
            if (!in_array($inlineKey, array('name', 'songs'), true)) {
                $errors[] = $prefix . '.inline: nepovolene pole ' . $inlineKey;
                continue 2;
            }
        }
        $name = isset($inline['name']) ? $inline['name'] : null;
        if (!is_string($name) || trim($name) === '' || choirmaster_text_length($name) > 120) {
            $errors[] = $prefix . '.inline.name: neplatny nazov';
        }
        if (!isset($inline['songs']) || !is_array($inline['songs']) ||
            !choirmaster_is_list($inline['songs'])) {
            $errors[] = $prefix . '.inline.songs: chyba pole';
            continue;
        }
        if (count($inline['songs']) > CHOIRMASTER_MAX_SONGS) {
            $errors[] = $prefix . '.inline.songs: prilis vela polozek';
        }
        $seenInline = array();
        foreach ($inline['songs'] as $songIndex => $groupKey) {
            if (!is_string($groupKey) ||
                preg_match(CHOIRMASTER_GROUP_KEY_PATTERN, $groupKey) !== 1) {
                $errors[] = $prefix . '.inline.songs[' . $songIndex . ']: neplatny kluc';
                continue;
            }
            if (isset($seenInline[$groupKey])) {
                $errors[] = $prefix . '.inline.songs[' . $songIndex . ']: duplicitny kluc';
            }
            $seenInline[$groupKey] = true;
            $referencedSongs[$groupKey] = true;
        }
        $expected = hash('sha256', choirmaster_canonical_json($inline));
        if (is_string($sha) && $sha !== $expected) {
            $errors[] = $prefix . '.sha256: nesedi s obsahom';
        }
    }
    // Zbormajster nesmie posielat metadata piesni, ktore nie su v jeho
    // vybranych kategoriach (ochrana pred publikovanim zoznamu piesni).
    foreach ($songKeys as $songKey => $unused) {
        if (!isset($referencedSongs[$songKey])) {
            $errors[] = 'songs: pieseň nie je v ziadnej kategorii';
            break;
        }
    }
    foreach ($referencedSongs as $songKey => $unused) {
        if (!isset($songKeys[$songKey])) {
            $errors[] = 'songs: chyba pieseň z kategorie';
            break;
        }
    }
    if (count($errors)) {
        return array($errors, 'invalid-manifest');
    }
    return array(array(), null);
}

// ------------------------------------------------------------------
// Zapis feedu a katalogu
// ------------------------------------------------------------------

/**
 * Zapise manifest do vlastneho feedu a doplni katalog feeds.json.
 * @return array {ok:bool, code?:string, revision?:int, generatedAt?:string,
 *                categories?:int, songs?:int, name?:string}
 */
function choirmaster_publish($record, $manifest, $downloadsDir)
{
    $feedId = (string) $record['feedId'];
    if (!choirmaster_is_feed_id($feedId)) {
        return array('ok' => false, 'code' => 'invalid-feed');
    }
    // Obrana v hlbke: kniznica nikdy nezapise manifest s cudzim feedId,
    // aj keby ju volal iny kod ako endpoint.
    if (!isset($manifest['feedId']) || (string) $manifest['feedId'] !== $feedId) {
        return array('ok' => false, 'code' => 'feed-mismatch');
    }
    $syncRoot = rtrim($downloadsDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR .
        'sync' . DIRECTORY_SEPARATOR . 'v1';
    $feedDir = $syncRoot . DIRECTORY_SEPARATOR . $feedId;
    if (!is_dir($syncRoot)) {
        if (!@mkdir($syncRoot, 0755, true) && !is_dir($syncRoot)) {
            return array('ok' => false, 'code' => 'write-failed');
        }
    }
    $markerPath = $feedDir . DIRECTORY_SEPARATOR . '.choirmaster.json';
    if (is_dir($feedDir)) {
        if (!is_file($markerPath)) {
            // Feed vytvoril administrátor (SFTP) alebo iny vydavatel.
            return array('ok' => false, 'code' => 'feed-owned');
        }
        $markerRaw = @file_get_contents($markerPath);
        $marker = $markerRaw === false ? null : json_decode($markerRaw, true);
        if (!is_array($marker) ||
            !isset($marker['publisherId']) ||
            (string) $marker['publisherId'] !== $feedId) {
            return array('ok' => false, 'code' => 'feed-owned');
        }
    } else {
        if (!@mkdir($feedDir, 0755, true) && !is_dir($feedDir)) {
            return array('ok' => false, 'code' => 'write-failed');
        }
        $marker = array(
            'app' => 'spevnik-choirmaster',
            'feedId' => $feedId,
            'publisherId' => $feedId,
            'createdAt' => gmdate('c'),
        );
        $markerJson = choirmaster_canonical_json($marker);
        if (@file_put_contents($markerPath, $markerJson) === false) {
            return array('ok' => false, 'code' => 'write-failed');
        }
        @chmod($markerPath, 0644);
    }

    $lockPath = $feedDir . DIRECTORY_SEPARATOR . '.publish.lock';
    $lock = @fopen($lockPath, 'c');
    if ($lock === false) {
        return array('ok' => false, 'code' => 'write-failed');
    }
    if (!flock($lock, LOCK_EX)) {
        fclose($lock);
        return array('ok' => false, 'code' => 'write-failed');
    }

    $result = choirmaster_write_locked($record, $manifest, $feedDir, $syncRoot);

    flock($lock, LOCK_UN);
    fclose($lock);
    return $result;
}

function choirmaster_write_locked($record, $manifest, $feedDir, $syncRoot)
{
    $feedId = (string) $record['feedId'];
    $manifestPath = $feedDir . DIRECTORY_SEPARATOR . 'manifest.json';
    $previousRevision = 0;
    if (is_file($manifestPath)) {
        $previousRaw = @file_get_contents($manifestPath);
        $previous = $previousRaw === false ? null : json_decode($previousRaw, true);
        if (is_array($previous) &&
            isset($previous['revision']) &&
            is_numeric($previous['revision']) &&
            (int) $previous['revision'] > 0) {
            $previousRevision = (int) $previous['revision'];
        }
    }
    $nowMs = (int) floor(microtime(true) * 1000);
    $revision = $previousRevision + 1;
    if ($revision < $nowMs) {
        $revision = $nowMs;
    }
    $generatedAt = gmdate('c');
    $feedName = isset($record['feedName']) && is_string($record['feedName']) &&
        trim($record['feedName']) !== ''
        ? trim($record['feedName'])
        : $feedId;

    $categoriesSection = $manifest['kinds']['categories'];
    $final = array(
        'app' => 'spevnik-sync',
        'type' => 'manifest',
        'schemaVersion' => 1,
        'feedId' => $feedId,
        'name' => $feedName,
        'revision' => $revision,
        'generatedAt' => $generatedAt,
        'songs' => $manifest['songs'],
        'kinds' => array(
            'pages' => array(
                'schemaVersion' => 1,
                'items' => array(),
            ),
            'categories' => array(
                'schemaVersion' => 1,
                'items' => $categoriesSection['items'],
            ),
            'annotations' => array(
                'schemaVersion' => 1,
                'items' => array(),
            ),
            'audio' => array(
                'schemaVersion' => 2,
                'items' => array(),
            ),
        ),
    );
    if (isset($manifest['author']) && is_array($manifest['author'])) {
        $final['author'] = $manifest['author'];
    }
    $manifestJson = choirmaster_canonical_json($final);

    // Katalog sa overi PRED zapisom manifestu, aby neplatny feeds.json
    // nezanechal osirely feed bez katalogoveho zaznamu.
    $catalogPath = $syncRoot . DIRECTORY_SEPARATOR . 'feeds.json';
    $catalogLockPath = $syncRoot . DIRECTORY_SEPARATOR . '.feeds.lock';
    $catalogLock = @fopen($catalogLockPath, 'c');
    if ($catalogLock === false) {
        return array('ok' => false, 'code' => 'write-failed');
    }
    if (!flock($catalogLock, LOCK_EX)) {
        fclose($catalogLock);
        return array('ok' => false, 'code' => 'write-failed');
    }
    $catalog = array(
        'app' => 'spevnik-sync',
        'type' => 'feeds',
        'schemaVersion' => 1,
        'feeds' => array(),
    );
    if (is_file($catalogPath)) {
        $catalogRaw = @file_get_contents($catalogPath);
        $existing = $catalogRaw === false ? null : json_decode($catalogRaw, true);
        if (!is_array($existing) ||
            !isset($existing['feeds']) ||
            !is_array($existing['feeds']) ||
            !choirmaster_is_list($existing['feeds'])) {
            flock($catalogLock, LOCK_UN);
            fclose($catalogLock);
            return array('ok' => false, 'code' => 'catalog-invalid');
        }
        $catalog = $existing;
    }
    $updated = false;
    foreach ($catalog['feeds'] as $index => $feedRow) {
        if (is_array($feedRow) &&
            isset($feedRow['feedId']) &&
            (string) $feedRow['feedId'] === $feedId) {
            $catalog['feeds'][$index] = array(
                'feedId' => $feedId,
                'name' => $feedName,
                'revision' => $revision,
            );
            $updated = true;
            break;
        }
    }
    if (!$updated) {
        $catalog['feeds'][] = array(
            'feedId' => $feedId,
            'name' => $feedName,
            'revision' => $revision,
        );
    }
    $catalogJson = choirmaster_canonical_json($catalog);

    if (!choirmaster_atomic_write($manifestPath, $manifestJson)) {
        flock($catalogLock, LOCK_UN);
        fclose($catalogLock);
        return array('ok' => false, 'code' => 'write-failed');
    }
    if (!choirmaster_atomic_write($catalogPath, $catalogJson)) {
        flock($catalogLock, LOCK_UN);
        fclose($catalogLock);
        return array('ok' => false, 'code' => 'write-failed');
    }
    flock($catalogLock, LOCK_UN);
    fclose($catalogLock);

    return array(
        'ok' => true,
        'feedId' => $feedId,
        'name' => $feedName,
        'revision' => $revision,
        'generatedAt' => $generatedAt,
        'categories' => count($categoriesSection['items']),
        'songs' => count($manifest['songs']),
    );
}

/** Atomicky zapis suboru v ramci adresara (temp + rename). */
function choirmaster_atomic_write($path, $contents)
{
    $dir = dirname($path);
    $tmp = @tempnam($dir, 'tmp-');
    if ($tmp === false) {
        return false;
    }
    if (@file_put_contents($tmp, $contents) === false) {
        @unlink($tmp);
        return false;
    }
    @chmod($tmp, 0644);
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}
