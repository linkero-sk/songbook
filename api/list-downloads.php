<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$downloadsDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'downloads';
// D-SYNC-002W: the sync feed tree (downloads/sync/v1/…) is never part of the
// catalog. Hidden here, an explicit ?folder= for it gets the same response as
// a missing folder.
$skipNames = ['.gitkeep', '.htaccess', 'index.html', 'index.php', 'sync'];

if (!is_dir($downloadsDir)) {
    echo json_encode(['folders' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$folder = array_key_exists('folder', $_GET) ? (string) $_GET['folder'] : null;

if ($folder === null) {
    echo json_encode(
        ['folders' => listTopLevelFolders($downloadsDir)],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

$folder = trim(str_replace('\\', '/', $folder), '/');

if ($folder !== '' && !isSafeRelativeFolder($folder)) {
    http_response_code(400);
    echo json_encode(['error' => 'invalid-folder'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// A skipped name must not be reachable even as an explicit folder.
if (in_array('sync', explode('/', $folder), true)) {
    http_response_code(404);
    echo json_encode(['error' => 'not-found'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$targetDir = $folder === ''
    ? $downloadsDir
    : $downloadsDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $folder);

if (!is_dir($targetDir)) {
    http_response_code(404);
    echo json_encode(['error' => 'not-found'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$realDownloads = realpath($downloadsDir);
$realTarget = realpath($targetDir);
if ($realDownloads === false || $realTarget === false || !isPathInside($realTarget, $realDownloads)) {
    http_response_code(404);
    echo json_encode(['error' => 'not-found'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$urlPrefix = 'downloads/' . ($folder !== '' ? $folder . '/' : '');
$files = listZipFilesInTree($realTarget, $urlPrefix);

echo json_encode($files, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

function listTopLevelFolders($downloadsDir)
{
    global $skipNames;
    $folders = [];

    foreach (scandir($downloadsDir) as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        if ($name[0] === '.' || in_array($name, $skipNames, true)) {
            continue;
        }

        $path = $downloadsDir . DIRECTORY_SEPARATOR . $name;
        if (!is_dir($path)) {
            continue;
        }

        $stats = folderZipStats($path);
        if ($stats['count'] === 0) {
            continue;
        }

        $folders[] = [
            'path' => $name,
            'name' => $name,
            'count' => $stats['count'],
            'updated' => $stats['updated'] ? date('Y-m-d', $stats['updated']) : null,
        ];
    }

    usort($folders, function ($a, $b) {
        return strcmp($a['name'], $b['name']);
    });

    return $folders;
}

function folderZipStats($dir)
{
    global $skipNames;
    $count = 0;
    $latest = 0;

    foreach (scandir($dir) as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        if ($name[0] === '.' || in_array($name, $skipNames, true)) {
            continue;
        }

        $path = $dir . DIRECTORY_SEPARATOR . $name;
        if (is_dir($path)) {
            $sub = folderZipStats($path);
            $count += $sub['count'];
            if ($sub['updated'] > $latest) {
                $latest = $sub['updated'];
            }
            continue;
        }

        if (is_file($path) && preg_match('/\.(zip|json|csv|tsv|xlsx|epub|chordpro|cho|crd|pro|spv)$/i', $name)) {
            $count++;
            $mtime = filemtime($path);
            if ($mtime > $latest) {
                $latest = $mtime;
            }
        }
    }

    return ['count' => $count, 'updated' => $latest];
}

function listZipFilesInTree($dir, $urlPrefix)
{
    global $skipNames;
    $items = [];

    foreach (scandir($dir) as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        if ($name[0] === '.' || in_array($name, $skipNames, true)) {
            continue;
        }

        $path = $dir . DIRECTORY_SEPARATOR . $name;

        if (is_dir($path)) {
            $items = array_merge($items, listZipFilesInTree($path, $urlPrefix . $name . '/'));
            continue;
        }

        if (!is_file($path) || !preg_match('/\.(zip|json|csv|tsv|xlsx|epub|chordpro|cho|crd|pro|spv)$/i', $name)) {
            continue;
        }

        $mtime = filemtime($path);
        $items[] = [
            'file' => str_replace('\\', '/', $urlPrefix . $name),
            'title' => preg_replace('/\.(zip|json|csv|tsv|xlsx|epub|chordpro|cho|crd|pro|spv)$/i', '', $name),
            'updated' => date('Y-m-d', $mtime),
            'mtime' => $mtime,
            'size' => filesize($path),
        ];
    }

    return $items;
}

function isSafeRelativeFolder($folder)
{
    if ($folder === '' || strpos($folder, "\0") !== false || strpos($folder, '..') !== false) {
        return false;
    }

    foreach (explode('/', $folder) as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..') {
            return false;
        }
    }

    return true;
}

function isPathInside($child, $parent)
{
    $childNorm = str_replace('\\', '/', $child);
    $parentNorm = rtrim(str_replace('\\', '/', $parent), '/');

    if ($childNorm === $parentNorm) {
        return true;
    }

    return strpos($childNorm, $parentNorm . '/') === 0;
}
