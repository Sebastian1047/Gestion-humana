<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
ini_set('display_errors','stderr');
$root=dirname(__DIR__);$private=dirname($root).'/GestorDocumentosJN_DATOS_PRUEBA';
$log=$private.'/conexion_sqlserver_'.date('Ymd_His').'.log';
$config=__DIR__.'/storage.local.php';$before=is_file($config)?file_get_contents($config):null;
$wasSql=$before!==null&&str_contains($before,"'sqlserver'");$stopped=false;$started=false;
$ip=gethostbyname(gethostname());if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4))$ip='127.0.0.1';$binding=$ip.':8097';
function bootLog(string $text): void {global $log;echo $text.PHP_EOL;file_put_contents($log,$text.PHP_EOL,FILE_APPEND);}
function bootArguments(): array {
    $args=['-d','memory_limit=256M','-d','upload_max_filesize=8M','-d','post_max_size=18M'];
    foreach(['pdo_sqlite','mbstring','zip','gd','fileinfo'] as $extension)$args=array_merge($args,['-d','extension='.dirname(PHP_BINARY).'/ext/php_'.$extension.'.dll']);
    require_once __DIR__.'/../Controller/SqlServerLocal.php';
    return array_merge($args,['-d','extension='.SqlServerLocal::driverPath()]);
}
function bootSetup(string $phase): array {
    global $root;
    $command=array_merge([PHP_BINARY],bootArguments(),[__DIR__.'/sqlserver_setup.php',$phase]);
    $process=proc_open($command,[1=>['pipe','w'],2=>['pipe','w']],$pipes,$root,null,['bypass_shell'=>true]);
    if(!is_resource($process))throw new RuntimeException('No se pudo iniciar la comprobacion PHP.');
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$status=proc_close($process);
    if($out!=='')bootLog(trim($out));if($err!=='')bootLog(trim($err));
    if($status!==0)throw new RuntimeException('Se detuvo la etapa '.$phase.'. Revise el mensaje anterior.');
    $result=json_decode($out,true,512,JSON_THROW_ON_ERROR);if(empty($result['ok']))throw new RuntimeException('La comprobacion no fue correcta.');return $result;
}
function bootListeners(): array {
    exec('netstat -ano -p TCP',$lines,$status);if($status!==0)throw new RuntimeException('No se pudo comprobar el puerto local.');$pids=[];
    foreach($lines as $line)if(preg_match('/^\s*TCP\s+(\S+):8097\s+\S+\s+(?:LISTENING|ESCUCHANDO)\s+(\d+)\s*$/i',$line,$m))$pids[(int)$m[2]]=$m[1];return $pids;
}
function bootStop(): bool {
    global $binding,$ip;
    $listeners=bootListeners();if(!$listeners)return false;
    if(!class_exists('COM'))throw new RuntimeException('No se pudo comprobar la identidad del servidor PHP.');
    $wmi=new COM('winmgmts:{impersonationLevel=impersonate}!\\\\.\\root\\cimv2');$targets=[];
    foreach($listeners as $pid=>$address){
        foreach($wmi->ExecQuery('SELECT * FROM Win32_Process WHERE ProcessId='.$pid) as $process){
            if(strtolower((string)$process->Name)!=='php.exe'||!str_contains((string)$process->CommandLine,'router-red-local.php')||!str_contains((string)$process->CommandLine,'8097'))throw new RuntimeException('El puerto 8097 pertenece a otro proceso; no se detuvo.');
            $targets[]=$process;
        }
        if(filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)&&!in_array($address,['0.0.0.0','127.0.0.1'],true)){$ip=$address;$binding=$ip.':8097';}
    }
    if(count($targets)!==count($listeners))throw new RuntimeException('No se pudo identificar el servidor local.');
    foreach($targets as $process)if((int)$process->Terminate()!==0)throw new RuntimeException('No se pudo detener el servidor PHP anterior.');
    for($i=0;$i<20&&bootListeners();$i++)usleep(150000);
    if(bootListeners())throw new RuntimeException('El puerto 8097 sigue ocupado.');return true;
}
function bootStart(bool $sqlite): void {
    global $root,$private,$binding;
    if($sqlite)putenv('GH_STORAGE=sqlite');else putenv('GH_STORAGE');
    $args=array_merge([PHP_BINARY],bootArguments(),['-S',$binding,'-t',$root,$root.'/router-red-local.php']);
    $stamp=date('Ymd_His').'_'.bin2hex(random_bytes(2));
    $command='start "" /b '.implode(' ',array_map('escapeshellarg',$args)).' >'.escapeshellarg($private.'/servidor_'.$stamp.'.out.log').' 2>'.escapeshellarg($private.'/servidor_'.$stamp.'.error.log');
    $handle=popen($command,'r');if(!is_resource($handle))throw new RuntimeException('No se pudo iniciar PHP.');pclose($handle);putenv('GH_STORAGE');
}
function bootHttp(string $path,?array $body=null,string $cookie=''): array {
    global $ip;
    $headers="Connection: close\r\n";if($cookie!=='')$headers.='Cookie: '.$cookie."\r\n";
    $options=['method'=>$body===null?'GET':'POST','timeout'=>30,'ignore_errors'=>true,'follow_location'=>0,'header'=>$headers];
    if($body!==null){$options['header'].="Content-Type: application/x-www-form-urlencoded\r\n";$options['content']=http_build_query($body);}
    $result=@file_get_contents('http://'.$ip.':8097'.$path,false,stream_context_create(['http'=>$options]));
    if($result===false)throw new RuntimeException('El servidor no responde: '.$path);return [$result,$http_response_header??[]];
}
try{
    bootLog('Paso 1: comprobar la conexion a SQL Server LocalDB.');bootSetup('check');
    bootLog('Paso 2: detener solo el PHP de esta copia si esta abierto.');$stopped=bootStop();
    bootLog('Paso 3: respaldar, migrar y comprobar los datos locales.');bootSetup('prepare');
    bootLog('Paso 4: activar SQL Server despues de las pruebas.');$result=bootSetup('activate');
    bootStart(false);$started=true;$available=false;
    for($attempt=0;$attempt<20;$attempt++){try{bootHttp('/View/login.php');$available=true;break;}catch(Throwable $e){usleep(300000);}}
    if(!$available)throw new RuntimeException('No respondio PHP despues del inicio.');
    [$login,$headers]=bootHttp('/Controller/logincontroller.php',['username'=>'DEMO','password'=>'DEMO']);$cookie='';
    foreach($headers as $header)if(preg_match('/^Set-Cookie:\s*(PHPSESSID=[^;]+)/i',$header,$m))$cookie=$m[1];
    if($cookie==='')throw new RuntimeException('No se pudo comprobar el acceso de prueba.');
    foreach(['/Controller/DotacionesPeriodoController.php'=>'records','/Controller/InduccionController.php'=>'rows','/Controller/EquivalenciasController.php'=>'filas'] as $path=>$field){[$json]=bootHttp($path,null,$cookie);$data=json_decode($json,true,512,JSON_THROW_ON_ERROR);if(!array_key_exists($field,$data))throw new RuntimeException('Fallo la comprobacion web de '.$field);}
    [$json]=bootHttp('/Controller/BuscarReporteDotaciones.php',['anio'=>'2026'],$cookie);$report=json_decode($json,true,512,JSON_THROW_ON_ERROR);
    if(empty($report['success']))throw new RuntimeException('No se pudo consultar el informe anual.');
    if(!empty($report['data'])){[$pdf]=bootHttp('/Controller/GenerarReporteDotaciones.php',['anio'=>'2026','codigos'=>json_encode(array_column($report['data'],'codigo'),JSON_THROW_ON_ERROR)],$cookie);if(!str_starts_with($pdf,'%PDF-'))throw new RuntimeException('No se pudo generar el PDF anual.');file_put_contents($private.'/verificacion_pdf_sqlserver_2026.pdf',$pdf);}
    bootLog('');bootLog('APLICACION CONECTADA A SQL SERVER. MIGRACION Y PRUEBAS CORRECTAS.');
    bootLog('Servidor: (localdb)\\GH_Dotaciones_Local / GH_Dotaciones_Desarrollo');bootLog('Respaldo: '.$result['respaldo']);
    $url='http://'.$ip.':8097/View/Dotacion.php';bootLog('Direccion: '.$url);bootLog('Usuario y clave de prueba: DEMO / DEMO');bootLog('Puede cerrar esta ventana; PHP queda funcionando.');exec('start "" '.escapeshellarg($url));
}catch(Throwable $e){
    bootLog('ERROR: '.$e->getMessage());
    if($started){try{bootStop();}catch(Throwable $ignored){bootLog('No se pudo detener el inicio fallido.');}}
    file_put_contents($config,$before??"<?php\nreturn ['driver'=>'sqlite'];\n");
    if($stopped||$started){try{bootStart(!$wasSql);bootLog('Se restauro el modo anterior de la aplicacion.');}catch(Throwable $ignored){bootLog('Puede iniciar la aplicacion con su archivo habitual.');}}
    bootLog('Envieme una captura. Se conservan los archivos SQLite y el respaldo.');bootLog('Registro: '.$log);exit(1);
}
bootLog('Registro: '.$log);
