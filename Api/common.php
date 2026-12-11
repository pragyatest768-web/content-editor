<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function reply(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function fail(string $message, int $status = 400): never
{
    reply(['success' => false, 'message' => $message], $status);
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Temporary authentication for local testing only.
if (
    in_array(
        $_SERVER['REMOTE_ADDR'] ?? '',
        ['127.0.0.1', '::1'],
        true
    )
) {
    $_SESSION['user_id'] = 'local_test_user';
}

// Set these session values only after successful portal authentication.
$user = $_SESSION['user_id'] ?? null;
if ((!is_string($user) && !is_int($user)) || (string) $user === '')
    fail('Authentication required', 401);
// Temporary authentication for local testing only.
if (
    in_array(
        $_SERVER['REMOTE_ADDR'] ?? '',
        ['127.0.0.1', '::1'],
        true
    )
) {
    $_SESSION['user_id'] = 'local_test_user';
}
if (empty($_SESSION['editor_csrf']))
    $_SESSION['editor_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['editor_csrf'];
if ($_SERVER['REQUEST_METHOD'] !== 'GET' && !hash_equals($csrf, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))
    fail('Invalid CSRF token', 403);
session_write_close();
// Physical uploads are shared by date; metadata remains private per user.
$base = dirname(__DIR__) . '/uploads';
if (!is_dir($base) && !@mkdir($base, 0750, true) && !is_dir($base))
    fail('Storage unavailable', 503);
$base = realpath($base);
if ($base === false || !is_writable($base)) fail('Storage unavailable', 503);
$userKey = hash('sha256', (string)$user);
$root = $base . DIRECTORY_SEPARATOR . $userKey; // legacy files only; never create this folder
$meta = $base . '/.metadata';
if (!is_dir($meta) && !@mkdir($meta, 0700) && !is_dir($meta)) fail('Storage unavailable', 503);
if (is_link($meta) || realpath($meta) !== $base . DIRECTORY_SEPARATOR . '.metadata') fail('Invalid metadata directory', 503);
// Existing accounts retain their original metadata and download IDs.
$statePath = is_file($root.'/records.json') ? $root.'/records.json' : $meta.'/'.$userKey.'.json';
$lockPath = $statePath === $root.'/records.json' ? $root.'/lock' : $meta.'/'.$userKey.'.lock';
function datedDirectory(string $date): string {
    global $base;
    if (!preg_match('~^[0-9]{4}/[0-9]{2}/[0-9]{2}$~D', $date)) fail('Invalid storage date', 500);
    $dir = $base;
    foreach (explode('/', $date) as $part) {
        $dir .= DIRECTORY_SEPARATOR.$part;
        if (!is_dir($dir) && !@mkdir($dir, 0750) && !is_dir($dir)) fail('Storage unavailable', 500);
        if (is_link($dir) || realpath($dir) !== $dir) fail('Invalid storage directory', 500);
    }
    return $dir;
}
function method(string $m): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $m)
        fail('Method not allowed', 405);
}
function input(): array
{
    $raw = file_get_contents('php://input', false, null, 0, 16385);
    if (strlen($raw) > 16384)
        fail('Request too large', 413);
    $v = json_decode($raw, true);
    if (!is_array($v))
        fail('Invalid JSON');
    return $v;
}
function nameOf($v): string
{
    if (!is_string($v) || strlen($v) > 180 || trim($v) === '' || preg_match('~[\\x00-\\x1f\\x7f/\\\\]~', $v) || in_array($v, ['.', '..'], true))
        fail('Invalid name');
    return trim($v);
}
function idOf($v): string
{
    if (!is_string($v) || !preg_match('/^[a-f0-9]{32}$/D', $v))
        fail('Invalid ID');
    return $v;
}
function urlOf(string $id): string
{
    return rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/download.php?id=' . $id;
}
function transaction(callable $fn, ?callable $afterCommit = null): never
{
    global $statePath, $lockPath;
    $lock = fopen($lockPath, 'c');
    if (!$lock || !flock($lock, LOCK_EX))
        fail('Storage unavailable', 503);
    try {
        $path = $statePath;
        $db = is_file($path) ? json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : ['records' => [], 'uploads' => []];
        $result = $fn($db);
        $tmp = $statePath . '.tmp';
        if (file_put_contents($tmp, json_encode($db, JSON_THROW_ON_ERROR)) === false || !rename($tmp, $path))
            throw new RuntimeException('Write failed');
        if ($afterCommit !== null) $afterCommit();
    } catch (Throwable $e) {
        error_log('Editor storage failure: ' . $e->getMessage());
        fail('Storage operation failed', 500);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    reply(['success' => true] + $result);
}
function parentOf(array $records, $id): ?string
{
    if ($id === null || $id === '')
        return null;
    $id = idOf($id);
    if (!isset($records[$id]) || $records[$id]['type'] !== 'folder' || $records[$id]['trashed'])
        fail('Folder unavailable', 404);
    return $id;
}
function recordOf(array $records, $id): array
{
    $id = idOf($id);
    if (!isset($records[$id]))
        fail('Record not found', 404);
    return $records[$id];
}

// Resolve only server-owned metadata paths; never accept a client filesystem path.
function deletionPath(array $r): string {
    global $base, $root;
    $id = idOf($r['id'] ?? null);
    $ext = $r['ext'] ?? '';
    if (!is_string($ext) || !preg_match('/^[a-z0-9]+$/D', $ext)) fail('Invalid stored file', 409);
    $stored = $r['stored'] ?? ($id.'.'.$ext);
    if (!is_string($stored) || !preg_match('/^[a-zA-Z0-9_-]+\.[a-z0-9]+$/D', $stored) || pathinfo($stored, PATHINFO_EXTENSION) !== $ext) fail('Invalid stored file', 409);
    if (isset($r['datePath'])) {
        $date = $r['datePath'];
        if (!is_string($date) || !preg_match('~^[0-9]{4}/[0-9]{2}/[0-9]{2}$~D', $date)) fail('Invalid storage date', 409);
        $path = $base.'/'.$date.'/'.$stored;
    } else {
        if (!in_array($r['category'] ?? '', ['images','files','documents'], true)) fail('Invalid storage category', 409);
        $path = $root.'/'.$r['category'].'/'.$stored;
    }
    $path = str_replace('/', DIRECTORY_SEPARATOR, $path);
    $dir = dirname($path);
    clearstatcache(true);
    if (realpath($dir) !== $dir || is_link($path) || realpath($path) !== $path || !is_file($path)) fail('Stored file missing or unsafe', 409);
    if (!is_writable($dir)) fail('Storage is not writable', 503);
    return $path;
}
