<?php
declare(strict_types=1);
require_once __DIR__.'/demo.php';
require_once __DIR__.'/gestionhumana.php';
if (GESTION_HUMANA_API_BASE_URL !== '') throw new RuntimeException('Este módulo solo está habilitado en la copia local de pruebas.');
function almacenDir(): string { return dirname(__DIR__,2).'/GestorDocumentosJN_DATOS_PRUEBA'; }
function almacenLibraries(): void {
    $path=almacenDir().'/librerias/vendor/autoload.php';
    if(!is_file($path))throw new RuntimeException('No se encuentran las bibliotecas locales de Excel y PDF.');
    require_once $path;
}
function almacenUser(): string { return (string)($_SESSION['user']['nombre']??'Usuario local'); }
function almacenCsrf(): string { return $_SESSION['almacen_csrf']??=bin2hex(random_bytes(32)); }
function almacenCheckCsrf(): void {
    if(!hash_equals(almacenCsrf(),(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'')))throw new DomainException('La sesión venció. Actualiza la página.');
}
