<?php
require __DIR__.'/common.php';
method('POST');
$v = input();
$permanent = $v['permanent'] ?? false;
if (!is_bool($permanent)) fail('Invalid deletion mode');
$path = null;
transaction(function (&$db) use ($v, $permanent, &$path) {
    $r = recordOf($db['records'], $v['id'] ?? null);
    if (!$permanent) {
        foreach ($db['records'] as $child) {
            if ($child['parent'] === $r['id'] && !$child['trashed']) fail('Folder is not empty');
        }
        $r['trashed'] = true;
        $db['records'][$r['id']] = $r;
        return ['record'=>$r];
    }
    if (($r['trashed'] ?? false) !== true) fail('Move item to Trash first', 409);
    if ($r['type'] === 'file') {
        $path = deletionPath($r);
    } elseif ($r['type'] !== 'folder') {
        fail('Invalid record type', 409);
    }
    foreach ($db['records'] as &$child) {
        if ($child['parent'] === $r['id']) $child['parent'] = null;
    }
    unset($child);
    unset($db['records'][$r['id']]);
    return ['id'=>$r['id'], 'permanent'=>true];
}, function () use (&$path) {
    // Commit metadata first so a failed write cannot leave a stale record
    // pointing at a filename that a different user might later upload.
    if ($path !== null && !@unlink($path)) {
        error_log('Editor permanent deletion: orphaned file '.$path);
        fail('Record removed, but physical file cleanup failed; contact administrator', 500);
    }
});
