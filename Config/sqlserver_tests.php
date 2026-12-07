<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
function ghSqlTest(bool $ok,string $message): void {if(!$ok)throw new RuntimeException('Prueba SQL Server: '.$message);}
function ghUseConnection(object $repository,PDO $db): void {(new ReflectionProperty($repository,'sql'))->setValue($repository,$db);}
function ghRunSqlServerTests(PDO $db): void
{
    $repo=new SqlServerDotacionesRepository();ghUseConnection($repo,$db);$original=$repo->state();
    $repo->deliveryYears();$repo->listing('',null,null,2026,null);
    ghSqlTest(SqlServerLocal::scalar($db,"SELECT N'Área, inducción, Nicolás'")==='Área, inducción, Nicolás','el controlador no conserva Unicode.');
    $code='SQLTEST-'.bin2hex(random_bytes(4));$document=InduccionSqliteRepository::document('DOC-'.bin2hex(random_bytes(4)));
    $items=[['id'=>'camisa','talla'=>'M','genero'=>'M'],['id'=>'pantalon','talla'=>'32','genero'=>'M'],['id'=>'botas','talla'=>'39','genero'=>'M']];
    $signature='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jwZkAAAAASUVORK5CYII=';
    $payload=fn($type,$ids)=>['id'=>'prueba-'.bin2hex(random_bytes(12)),'codigo'=>$code,'anio'=>2029,'periodo'=>2,'tipo'=>$type,'modalidad'=>$type==='normal'?'completo':'parcial','fecha'=>'2029-05-05','concepto'=>$type==='normal'?'Entrega normal':'Prueba de adelanto','observaciones'=>'Prueba transaccional: se revierte','genero'=>'M','carnet'=>false,'firmaTrabajador'=>$signature,'firmaEncargado'=>$signature,'articulos'=>array_map(fn($i)=>$items[$i]+['cantidad'=>1,'prevista'=>1],$ids)];
    SqlServerLocal::begin($db);
    try{
        SqlServerLocal::run($db,'INSERT gh.Persona(Sede,CodigoOrigen,TipoDocumento,Documento,Nombre,Area,Genero,ActivoMaestro) VALUES(?,?,?,?,?,?,?,1)',['JN',$code,'CC',$document,'Persona ficticia SQL','Área de prueba','M']);
        $partial=$repo->commit($payload('adelanto',[0]),$repo->state()['revision'],'Prueba SQL');
        ghSqlTest(DotacionesSqliteRepository::periodState($partial['records'][$code.'|2029|2'])==='Adelantado parcialmente','estado del adelanto parcial.');
        $partial=$repo->commit($payload('adelanto',[1]),$partial['revision'],'Prueba SQL');
        $future=$repo->prepareNext(['codigo'=>$code,'anio'=>2029,'periodo'=>2,'prendas'=>$items],$partial['revision'],'Prueba SQL');
        $complete=$repo->commit($payload('normal',[2]),$future['revision'],'Prueba SQL');
        $signed=$complete['records'][$code.'|2029|2'];ghSqlTest(DotacionesSqliteRepository::periodState($signed)==='Completado','la normal no completó tres grupos.');
        foreach($signed['movimientos'] as $m)ghSqlTest($m['firmaTrabajador']===$signature&&$m['firmaEncargado']===$signature,'se alteró alguna firma.');
        $changed=$items;$changed[0]['talla']='L';$after=$repo->prepareNext(['codigo'=>$code,'anio'=>2029,'periodo'=>2,'prendas'=>$changed,'editar'=>true],$complete['revision'],'Prueba SQL');same($signed,$after['records'][$code.'|2029|2'],'la talla futura no debe editar la entrega actual');
        $induction=new SqlServerInduccionRepository();ghUseConnection($induction,$db);$induction->save(['tipo'=>'CC','documento'=>$document,'nombre'=>'Persona ficticia SQL','fecha'=>'2029-01-01','genero'=>'M','prendas'=>$items],'Prueba SQL',$after['records']);
        $matches=array_values(array_filter($induction->all(),fn($r)=>$r['documento']===$document));
        ghSqlTest(count($matches)===1,'no se encontró una inducción única con el documento normalizado.');
        $row=$matches[0];ghSqlTest($row['estado']==='pendiente','se vinculó automáticamente sin acción.');
        ghSqlTest($induction->reconcile($repo->employees(),'Prueba SQL',$row['id'],$row['revision'])===1,'no vinculó por tipo y documento.');
        $store=new SqlServerAlmacenRepository();ghUseConnection($store,$db);$store->save(['codigo_bodega'=>$code,'prenda'=>'camisa','talla'=>'M','genero'=>'M','descripcion'=>'Código ficticio transaccional','validada'=>true],$store->revision(),'Prueba SQL');
        $report=['anio'=>2029,'mes'=>4,'resumen'=>[],'detalle'=>[]];$token=$store->snapshot($report,'Prueba SQL');same($report,$store->report($token,'Prueba SQL'),'snapshot de informe');
        // Una entrega posterior impide editar la preparación desde la anterior.
        $nextMove=$payload('adelanto',[0]);$nextMove['anio']=2029;$nextMove['periodo']=3;$nextMove['articulos'][0]['talla']='L';$next=$repo->commit($nextMove,$repo->state()['revision'],'Prueba SQL');
        $rejected=false;try{$repo->prepareNext(['codigo'=>$code,'anio'=>2029,'periodo'=>2,'prendas'=>$items,'editar'=>true],$next['revision'],'Prueba SQL');}catch(DomainException $e){$rejected=true;}
        ghSqlTest($rejected,'se permitió editar tallas futuras desde una entrega anterior.');
    }finally{SqlServerLocal::rollback($db);}
    same($original,$repo->state(),'las pruebas deben revertir todos los datos ficticios');
    // El trigger debe rechazar incluso una actualización sin cambio de valor.
    $sealed=SqlServerLocal::scalar($db,'SELECT TOP(1) MovimientoId FROM gh.Movimiento WHERE CerradoEn IS NOT NULL');
    if($sealed!==false){$blocked=false;SqlServerLocal::begin($db);try{SqlServerLocal::run($db,'UPDATE gh.Movimiento SET Concepto=Concepto WHERE MovimientoId=?',[$sealed]);}catch(PDOException $e){$blocked=str_contains($e->getMessage(),'51002')||str_contains($e->getMessage(),'solo consulta');}finally{SqlServerLocal::rollback($db);}ghSqlTest($blocked,'el servidor no bloqueó el registro firmado.');}
    same($original,$repo->state(),'estado después del bloqueo de firmas');
}
