<?php
// Diagnostico temporal: se borra en cuanto se encuentre el fallo.
header('Content-Type: text/plain; charset=utf-8');
echo 'PHP ' . PHP_VERSION . "\n";
$f = __DIR__ . '/app/videos_nuevo.php';
echo 'size ' . (is_file($f) ? filesize($f) : -1) . "\n";
echo 'md5 ' . (is_file($f) ? md5_file($f) : '-') . "\n";
echo 'opcache ' . (function_exists('opcache_get_status') ? 'si' : 'no') . "\n";
try {
    $d = require $f;
    echo 'OK videos=' . count($d['videos']) . "\n";
} catch (Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage() . ' (linea ' . $e->getLine() . ")\n";
}
echo 'mem ' . memory_get_peak_usage() . ' / ' . ini_get('memory_limit') . "\n";
