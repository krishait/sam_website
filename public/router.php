<?php
// Only for the built-in dev server:  php -S localhost:8080 -t public public/router.php
// Real files (css, js, images) are served as-is, everything else goes to index.php.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
// Videos with HTTP range requests (the built-in server has none, so browsers could not seek). nginx does this itself.
if (preg_match('/\.(mp4|webm)$/i', (string) $path) && is_file(__DIR__ . $path) && !str_contains((string) $path, '..')) {
    $file = __DIR__ . $path;
    $size = filesize($file);
    $start = 0;
    $end = $size - 1;
    header('Accept-Ranges: bytes');
    header('Content-Type: ' . (str_ends_with(strtolower($path), '.webm') ? 'video/webm' : 'video/mp4'));
    if (preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'] ?? '', $m)) {
        $start = $m[1] === '' ? max(0, $size - (int) $m[2]) : (int) $m[1];
        $end = $m[1] !== '' && $m[2] !== '' ? min((int) $m[2], $size - 1) : $end;
        if ($start > $end) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            return true;
        }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Length: ' . ($end - $start + 1));
    $fh = fopen($file, 'rb');
    fseek($fh, $start);
    $left = $end - $start + 1;
    while ($left > 0 && !feof($fh)) {
        $chunk = fread($fh, (int) min(1 << 20, $left));
        echo $chunk;
        $left -= strlen($chunk);
    }
    fclose($fh);
    return true;
}
if ($path !== '/' && is_file(__DIR__ . $path) && !str_ends_with($path, '.php')) {
    return false;
}
require __DIR__ . '/index.php';
