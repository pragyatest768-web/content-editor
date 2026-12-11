<?php

require_once __DIR__ . '/common.php';

method('GET');

transaction(function (&$db) use ($csrf) {
    return [
        'records' => array_values($db['records']),
        'csrf' => $csrf
    ];
});
