<?php
// Servidor de demostracion en LAN: excluir archivos internos del acceso HTTP.
$path = str_replace('\\', '/', rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/'));
$blocked = preg_match('~^/(respaldos|database|tests|docs|data|Config)(/|$)|^/View/partials(/|$)|(^|/)\.|\.(sqlite(?:3)?(?:-wal|-shm)?|db|sql|bat|ps1|md|cjs|json)$~i', $path)
    || strcasecmp($path, '/router-red-local.php') === 0;
if ($blocked) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No encontrado';
    return true;
}
return false;