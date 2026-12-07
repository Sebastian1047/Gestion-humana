<?php
declare(strict_types=1);
require_once __DIR__.'/../Config/demo.php';
demoSession();
require_once __DIR__.'/../Config/almacen.php';
require_once __DIR__.'/DotacionesPruebaRepository.php';
require_once __DIR__.'/InformeAnualDotaciones.php';
try{
    if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Utiliza Generar PDF desde el Informe de Dotaciones.');}
    $year=InformeAnualDotaciones::year($_POST['anio']??null);
    $codes=json_decode((string)($_POST['codigos']??''),true,32,JSON_THROW_ON_ERROR);
    $repo=new DotacionesPruebaRepository();$state=$repo->state();
    $documents=InformeAnualDotaciones::selected(InformeAnualDotaciones::documents($repo->employees(),$state['records'],$year),$codes);
    almacenLibraries();
    $bytes=InformeAnualDotaciones::pdf($documents,$year,almacenDir().'/temp_pdf');
    header('Content-Type: application/pdf');header('Content-Disposition: inline; filename="Entregas_dotacion_'.$year.'.pdf"');header('Content-Length: '.strlen($bytes));echo $bytes;
}catch(DomainException|JsonException $e){http_response_code(422);header('Content-Type: text/plain; charset=utf-8');echo $e instanceof JsonException?'Selección de colaboradores inválida.':$e->getMessage();}catch(Throwable $e){error_log('PDF anual de dotaciones: '.$e->getMessage());http_response_code(500);header('Content-Type: text/plain; charset=utf-8');echo 'No se pudo generar el PDF. Revisa las extensiones del iniciador local e inténtalo de nuevo.';}
