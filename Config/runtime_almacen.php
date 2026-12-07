<?php
// Opciones adicionales solo para el proceso del servidor local.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$options=['-d memory_limit=256M','-d upload_max_filesize=8M','-d post_max_size=10M'];
require_once __DIR__.'/../Controller/SqlServerLocal.php';
$extensions=['mbstring','zip','gd','fileinfo'];
if(SqlServerLocal::enabled())$options[]='-d extension="'.SqlServerLocal::driverPath().'"';
foreach($extensions as $extension){
    if(extension_loaded($extension))continue;
    $path=dirname(PHP_BINARY).'/ext/php_'.$extension.'.dll';
    if(is_file($path))$options[]='-d extension="'.$path.'"';
}
echo implode(' ',$options);
