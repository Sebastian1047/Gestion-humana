<?php
declare(strict_types=1);
require_once __DIR__.'/../Config/demo.php';
demoSession();
require_once __DIR__.'/DotacionesPruebaRepository.php';
require_once __DIR__.'/InformeAnualDotaciones.php';
try{
    $year=InformeAnualDotaciones::year($_POST['anio']??$_GET['anio']??null);
    $search=trim((string)($_POST['busqueda']??$_GET['busqueda']??''));
    $repo=new DotacionesPruebaRepository();$state=$repo->state();
    $documents=InformeAnualDotaciones::documents($repo->employees($search),$state['records'],$year);
    $rows=[];
    foreach($documents as $code=>$doc){$p=$doc['person'];$rows[]=['codigo'=>(string)$code,'nombre'=>$p['nombre_empleado']??$p['nombre']??'','centro_costos'=>$p['area']??$p['nombre_centro_costo']??$p['cargo']??'','total_registros'=>count($doc['entries'])];}
    demoJson(['success'=>true,'anio'=>$year,'data'=>$rows]);
}catch(DomainException $e){demoJson(['success'=>false,'message'=>$e->getMessage()],422);}catch(Throwable $e){error_log('Informe anual: '.$e->getMessage());demoJson(['success'=>false,'message'=>'No se pudieron consultar los comprobantes del año.'],500);}
