<?php
declare(strict_types=1);
require_once __DIR__.'/../Config/almacen.php';require_once __DIR__.'/AlmacenRepository.php';
demoSession();
try{
    $store=new AlmacenRepository();
    if($_SERVER['REQUEST_METHOD']==='GET')demoJson(['filas'=>$store->all(true),'revision'=>$store->revision(),'csrf'=>almacenCsrf()]);
    if($_SERVER['REQUEST_METHOD']!=='POST')demoJson(['error'=>'Método no permitido.'],405);
    almacenCheckCsrf();$body=json_decode(file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR);
    if(!is_array($body)||!is_int($body['revision']??null)||!in_array($body['action']??'',['guardar','desactivar'],true))throw new DomainException('Solicitud inválida.');
    $store->save($body,$body['revision'],almacenUser(),$body['action']==='desactivar');demoJson(['success'=>true,'message'=>'Equivalencia guardada. Los informes anteriores conservan sus datos.','filas'=>$store->all(true),'revision'=>$store->revision()]);
}catch(UnexpectedValueException $e){demoJson(['error'=>$e->getMessage()],409);}catch(DomainException|JsonException $e){demoJson(['error'=>$e->getMessage()],422);}catch(Throwable $e){error_log('Equivalencias local: '.$e->getMessage());demoJson(['error'=>'No se pudo guardar la equivalencia.'],500);}
