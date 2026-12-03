<?php
// ============================================
// STEP-07 / Balik D - izolovany test serverovej casti
// ============================================
// Spustenie: php tests/choirmaster-publish-test.php
// Testuje IBA kniznicu v docasnom adresari; nemeni produkcne data.
// Pokryva: platny/neplatny/zruseny token, cudzi feed, zakazane typy,
// vlastnictvo feedu, zapis manifestu a katalogu, opakovanu publikaciu.

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR .
    'lib' . DIRECTORY_SEPARATOR . 'choirmaster-publish.php';

$checks = 0;
$failures = 0;

function check($label, $ok, $detail)
{
    global $checks, $failures;
    $checks += 1;
    if ($ok) {
        echo '  PASS  ' . $label . PHP_EOL;
        return;
    }
    $failures += 1;
    echo '  FAIL  ' . $label;
    if ($detail !== null) {
        echo ' -> ' . json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    echo PHP_EOL;
}

function remove_tree($path)
{
    if (!is_dir($path)) {
        if (is_file($path)) {
            @unlink($path);
        }
        return;
    }
    $items = scandir($path);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $child = $path . DIRECTORY_SEPARATOR . $item;
        if (is_dir($child)) {
            remove_tree($child);
        } else {
            @unlink($child);
        }
    }
    @rmdir($path);
}

function category_item($key, $name, $songs)
{
    $inline = array('name' => $name, 'songs' => $songs);
    $sha = hash('sha256', choirmaster_canonical_json($inline));
    return array(
        'key' => $key,
        'sha256' => $sha,
        'rev' => $sha,
        'inline' => $inline,
    );
}

function valid_manifest($feedId, $items)
{
    $songs = array();
    $seen = array();
    foreach ($items as $item) {
        foreach ($item['inline']['songs'] as $groupKey) {
            if (isset($seen[$groupKey])) {
                continue;
            }
            $seen[$groupKey] = true;
            $songs[] = array(
                'groupKey' => $groupKey,
                'number' => (string) (count($songs) + 1),
                'title' => 'Piesen ' . (count($songs) + 1),
                'pageCount' => 1,
            );
        }
    }
    return array(
        'app' => 'spevnik-sync',
        'type' => 'manifest',
        'schemaVersion' => 1,
        'feedId' => $feedId,
        'name' => 'Lokalny nazov',
        'revision' => 123,
        'generatedAt' => '2026-12-03T20:00:00.000Z',
        'songs' => $songs,
        'kinds' => array(
            'pages' => array('schemaVersion' => 1, 'items' => array()),
            'categories' => array('schemaVersion' => 1, 'items' => $items),
            'annotations' => array('schemaVersion' => 1, 'items' => array()),
            'audio' => array('schemaVersion' => 2, 'items' => array()),
        ),
        'author' => array('name' => 'Daniela', 'avatarId' => 'note', 'colorId' => 'green'),
    );
}

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'choirmaster-test-' . getmypid();
remove_tree($root);
$authDir = $root . DIRECTORY_SEPARATOR . 'auth';
$downloads = $root . DIRECTORY_SEPARATOR . 'downloads';
mkdir($root, 0755, true);
mkdir($downloads, 0755, true);

$secret = str_repeat('a', 64);
$token = 'daniela.' . $secret;
$record = array(
    'app' => 'spevnik-choirmaster',
    'feedId' => 'daniela',
    'feedName' => 'Daniela - kategorie',
    'tokenSha256' => choirmaster_token_hash($secret),
    'active' => true,
    'createdAt' => gmdate('c'),
    'revokedAt' => null,
);
check('zaznam sa ulozi', choirmaster_save_record($authDir, $record), null);

echo PHP_EOL . 'A - autorizacia' . PHP_EOL;
$auth = choirmaster_authenticate('Bearer ' . $token, $authDir);
check('platny token vrati zaznam', is_array($auth[0]) && $auth[0]['feedId'] === 'daniela', $auth[1]);
$auth = choirmaster_authenticate('Bearer daniela.' . str_repeat('b', 64), $authDir);
check('neplatny token je odmietnuty', $auth[0] === null && $auth[1] === 'invalid-token', $auth);
$auth = choirmaster_authenticate('', $authDir);
check('chybajuci token je odmietnuty', $auth[0] === null && $auth[1] === 'invalid-token', $auth);
$auth = choirmaster_authenticate('Basic abc', $authDir);
check('iny typ autorizacie je odmietnuty', $auth[0] === null, $auth);

echo PHP_EOL . 'B - validacia manifestu' . PHP_EOL;
$items = array(
    category_item('vianoce', 'Vianoce', array('g-1', 'g-2')),
    category_item('omsa', 'Omsa', array('g-3')),
);
$manifest = valid_manifest('daniela', $items);
$validation = choirmaster_validate_manifest($manifest, $record);
check('platny manifest kategorii', $validation[1] === null && count($validation[0]) === 0, $validation);

$foreign = $manifest;
$foreign['feedId'] = 'cudzi';
$validation = choirmaster_validate_manifest($foreign, $record);
check('cudzi feedId je odmietnuty', $validation[1] === 'feed-mismatch', $validation);

$withPages = $manifest;
$withPages['kinds']['pages']['items'][] = array('key' => 'x');
$validation = choirmaster_validate_manifest($withPages, $record);
check('publikovanie stran je odmietnute', $validation[1] === 'kind-forbidden', $validation);

$withAudio = $manifest;
$withAudio['kinds']['audio']['items'][] = array('key' => 'x');
$validation = choirmaster_validate_manifest($withAudio, $record);
check('publikovanie nahravok je odmietnute', $validation[1] === 'kind-forbidden', $validation);

$extraSong = $manifest;
$extraSong['songs'][] = array('groupKey' => 'g-9', 'number' => '9', 'title' => 'X', 'pageCount' => 1);
$validation = choirmaster_validate_manifest($extraSong, $record);
check('nepriradena pieseň je odmietnuta', $validation[1] === 'invalid-manifest', $validation);

$badSha = $manifest;
$badSha['kinds']['categories']['items'][0]['sha256'] = str_repeat('0', 64);
$badSha['kinds']['categories']['items'][0]['rev'] = str_repeat('0', 64);
$validation = choirmaster_validate_manifest($badSha, $record);
check('nesedi hash obsahu kategorie', $validation[1] === 'invalid-manifest', $validation);

$pathItem = $manifest;
$pathItem['kinds']['categories']['items'][0]['path'] = 'files/x.enc';
$validation = choirmaster_validate_manifest($pathItem, $record);
check('suborova polozka je odmietnuta', $validation[1] === 'kind-forbidden', $validation);

echo PHP_EOL . 'C - zapis feedu a katalogu' . PHP_EOL;
$adminCatalog = array(
    'app' => 'spevnik-sync',
    'type' => 'feeds',
    'schemaVersion' => 1,
    'feeds' => array(
        array('feedId' => 'rodicovsky-zbor', 'name' => 'Rodicovsky zbor', 'revision' => 111),
    ),
);
mkdir($downloads . '/sync/v1', 0755, true);
file_put_contents(
    $downloads . '/sync/v1/feeds.json',
    choirmaster_canonical_json($adminCatalog)
);

$first = choirmaster_publish($record, $manifest, $downloads);
check('prva publikacia je uspesna', !empty($first['ok']), $first);
$manifestPath = $downloads . '/sync/v1/daniela/manifest.json';
check('manifest existuje', is_file($manifestPath), null);
$written = json_decode(file_get_contents($manifestPath), true);
check('nazov feedu je z tokenu', $written['name'] === 'Daniela - kategorie', $written['name']);
check('autor je zachovany', $written['author']['name'] === 'Daniela', $written['author']);
check('kategorie su zapisane', count($written['kinds']['categories']['items']) === 2, null);
check('prazdne typy zostali prazdne',
    count($written['kinds']['pages']['items']) === 0 &&
    count($written['kinds']['annotations']['items']) === 0 &&
    count($written['kinds']['audio']['items']) === 0,
    null);
$catalog = json_decode(file_get_contents($downloads . '/sync/v1/feeds.json'), true);
check('katalog obsahuje oba feedy', count($catalog['feeds']) === 2, $catalog['feeds']);
$adminKept = false;
$ownRevision = 0;
foreach ($catalog['feeds'] as $feedRow) {
    if ($feedRow['feedId'] === 'rodicovsky-zbor' && $feedRow['revision'] === 111) {
        $adminKept = true;
    }
    if ($feedRow['feedId'] === 'daniela') {
        $ownRevision = $feedRow['revision'];
    }
}
check('administratorsky feed je zachovany', $adminKept, $catalog['feeds']);
check('katalog ma revision vlastneho feedu', $ownRevision === $first['revision'], $ownRevision);

$second = choirmaster_publish($record, $manifest, $downloads);
check('opakovana publikacia zvysi revision',
    !empty($second['ok']) && $second['revision'] > $first['revision'],
    array($first['revision'], $second['revision']));
$catalog = json_decode(file_get_contents($downloads . '/sync/v1/feeds.json'), true);
$ownCount = 0;
foreach ($catalog['feeds'] as $feedRow) {
    if ($feedRow['feedId'] === 'daniela') {
        $ownCount += 1;
    }
}
check('katalog nema duplicitny zaznam', $ownCount === 1, $catalog['feeds']);

echo PHP_EOL . 'D - oddelenie vydavatelov' . PHP_EOL;
$cudziDownloads = $root . DIRECTORY_SEPARATOR . 'downloads2';
mkdir($cudziDownloads . '/sync/v1/pripraveny-feed', 0755, true);
file_put_contents(
    $cudziDownloads . '/sync/v1/pripraveny-feed/manifest.json',
    '{"app":"spevnik-sync"}'
);
$cudziRecord = $record;
$cudziRecord['feedId'] = 'pripraveny-feed';
$cudziRecord['feedName'] = 'Cudzi';
$cudziManifest = $manifest;
$cudziManifest['feedId'] = 'pripraveny-feed';
$blocked = choirmaster_publish($cudziRecord, $cudziManifest, $cudziDownloads);
check('existujuci feed bez markera je chraneny',
    empty($blocked['ok']) && $blocked['code'] === 'feed-owned', $blocked);
$untouched = json_decode(
    file_get_contents($cudziDownloads . '/sync/v1/pripraveny-feed/manifest.json'),
    true
);
check('cudzi feed zostal nezmeneny',
    $untouched['app'] === 'spevnik-sync' && !isset($untouched['revision']), $untouched);

$foreignManifest = $manifest;
$foreignManifest['feedId'] = 'rodicovsky-zbor';
$blocked = choirmaster_publish($record, $foreignManifest, $downloads);
check('publikacia do cudzieho feedu je odmietnuta',
    empty($blocked['ok']) &&
    ($blocked['code'] === 'feed-owned' || $blocked['code'] === 'feed-mismatch'),
    $blocked);
$adminManifestPath = $downloads . '/sync/v1/rodicovsky-zbor/manifest.json';
check('administratorsky feed nevznikol', !is_file($adminManifestPath), null);

echo PHP_EOL . 'E - zruseny token' . PHP_EOL;
$revoked = $record;
$revoked['active'] = false;
$revoked['revokedAt'] = gmdate('c');
choirmaster_save_record($authDir, $revoked);
$auth = choirmaster_authenticate('Bearer ' . $token, $authDir);
check('zruseny token je odmietnuty', $auth[0] === null && $auth[1] === 'invalid-token', $auth);

remove_tree($root);
echo PHP_EOL . 'Spolu: ' . $checks . ' kontrol, ' . $failures . ' FAIL' . PHP_EOL;
exit($failures > 0 ? 1 : 0);
