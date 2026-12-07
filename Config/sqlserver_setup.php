<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
ini_set('display_errors','stderr');
require_once __DIR__.'/../Controller/SqlServerLocal.php';
require_once __DIR__.'/../Controller/DotacionesSqliteRepository.php';
require_once __DIR__.'/../Controller/SqlServerDotacionesRepository.php';
require_once __DIR__.'/../Controller/InduccionSqliteRepository.php';
require_once __DIR__.'/../Controller/SqlServerInduccionRepository.php';
require_once __DIR__.'/../Controller/AlmacenSqliteRepository.php';
require_once __DIR__.'/../Controller/SqlServerAlmacenRepository.php';
function canonical($v){if(is_array($v)){if(!array_is_list($v))ksort($v);elseif(isset($v[0]['id'])&&!isset($v[0]['tipo']))usort($v,fn($a,$b)=>strcmp((string)$a['id'],(string)$b['id']));foreach($v as &$x)$x=canonical($x);unset($x);}return $v;}
function same($a,$b,string $label): void {if(canonical($a)!==canonical($b))throw new RuntimeException('No coincide la migración: '.$label.'. No se activó SQL Server.');}
function insertLocal(PDO $db,string $table,array $row): void {
    static $metadata=[];$key=spl_object_id($db).'|'.$table;
    if(!isset($metadata[$key])){
        $metadata[$key]=[];foreach(SqlServerLocal::rows($db,"SELECT c.name,c.max_length,t.name AS tipo FROM sys.columns c JOIN sys.types t ON t.user_type_id=c.user_type_id WHERE c.object_id=OBJECT_ID(?)",['gh.'.$table]) as $c)$metadata[$key][$c['name']]=$c;
    }
    foreach($row as $column=>$value){$c=$metadata[$key][$column]??null;if($value===null||!$c||(int)$c['max_length']<0)continue;
        if(in_array($c['tipo'],['nvarchar','nchar','varchar','char'],true)){
            $wide=in_array($c['tipo'],['nvarchar','nchar'],true);$length=$wide?strlen(iconv('UTF-8','UTF-16LE',(string)$value))/2:strlen((string)$value);$limit=(int)$c['max_length']/($wide?2:1);
            if($length>$limit)throw new RuntimeException('Longitud incompatible en gh.'.$table.'.'.$column.': '.$length.' caracteres/bytes, capacidad '.$limit.'. No se truncó el dato.');
        }
    }
    $columns=implode(',',array_map(fn($k)=>'['.$k.']',array_keys($row)));$marks=implode(',',array_fill(0,count($row),'?'));SqlServerLocal::run($db,'INSERT gh.'.$table.'('.$columns.') VALUES('.$marks.')',array_values($row));
}
try{
    $db=SqlServerLocal::connect();$mode=$argv[1]??'check';
    if($mode==='check'){
        $unicode=SqlServerLocal::scalar($db,"SELECT N'Área, inducción, Nicolás'");if($unicode!=='Área, inducción, Nicolás')throw new RuntimeException('El controlador no conserva Unicode; no se iniciará la migración.');
        echo SqlServerLocal::json(['ok'=>true,'servidor'=>SqlServerLocal::scalar($db,'SELECT @@SERVERNAME'),'usuario'=>SqlServerLocal::scalar($db,'SELECT ORIGINAL_LOGIN()'),'unicode'=>$unicode,'driver'=>'Microsoft PDO_SQLSRV']);exit;
    }
    if(!in_array($mode,['prepare','activate'],true))throw new RuntimeException('Acción no disponible.');
    SqlServerLocal::ensure($db);
    // Permitir reservar grupos aún pendientes tras un parcial, sin editar lo firmado.
    $db->exec("CREATE OR ALTER TRIGGER gh.trPlanInmutable ON gh.EntregaPrenda AFTER INSERT,UPDATE,DELETE AS BEGIN SET NOCOUNT ON; IF EXISTS(SELECT 1 FROM gh.Movimiento m JOIN deleted d ON d.EntregaId=m.EntregaId WHERE m.CerradoEn IS NOT NULL) OR EXISTS(SELECT 1 FROM gh.EntregaPeriodo e JOIN inserted i ON i.EntregaId=e.EntregaId WHERE e.CerradoEn IS NOT NULL) THROW 51002,N'Las prendas firmadas se conservan.',1; END;");
    $directory=dirname(__DIR__,2).'/GestorDocumentosJN_DATOS_PRUEBA';
    if(SqlServerLocal::meta($db,'migracion_sqlite')==='0'){
        foreach(['Persona','EntregaPeriodo','Induccion','SkuAlmacen'] as $t)if(SqlServerLocal::scalar($db,'SELECT COUNT(*) FROM gh.'.$t))throw new RuntimeException('La base SQL Server ya contiene datos. No se sobrescribirá.');
        $backup=$directory.'/respaldo_sqlserver_'.date('Ymd_His');if(!mkdir($backup,0700,true))throw new RuntimeException('No se pudo crear el respaldo.');
        $sources=[];$raw=[];
        foreach(['gestion_humana','induccion','almacen'] as $name){$source=new PDO('sqlite:'.$directory.'/'.$name.'.sqlite');$path=$backup.'/'.$name.'.sqlite';$source->exec('VACUUM INTO '.$source->quote($path));$copy=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$sources[$name]=$copy;$raw[$name]=[];foreach($copy->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'") as $table)$raw[$name][$table['name']]=$copy->query('SELECT * FROM "'.$table['name'].'"')->fetchAll();}
        $sqlite=new DotacionesSqliteRepository($backup.'/gestion_humana.sqlite');$expected=$sqlite->state();$persons=$sqlite->employees();$personMap=[];$periodMap=[];
        SqlServerLocal::begin($db);
        try{
            foreach($persons as $p){$id=SqlServerLocal::id($db,'INSERT gh.Persona(Sede,CodigoOrigen,TipoDocumento,Documento,Nombre,Area,Genero,FechaIngreso,FechaRetiro,ActivoMaestro,DatosMaestro) OUTPUT INSERTED.PersonaId VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$p['sede_codigo']??'JN',$p['codigo'],$p['tipo_documento']??$p['tipoDocumento']??null,$p['docId']??null,$p['nombre_empleado']??$p['nombre'],$p['area']??$p['nombre_centro_costo']??$p['cargo']??null,$p['genero']??null,$p['fecha_ingreso']??null,$p['fecha_retiro']??null,array_key_exists('activo',$p)?(int)$p['activo']:null,SqlServerLocal::json($p)]);$personMap[$p['codigo']]=$id;}
            $db->exec('SET IDENTITY_INSERT gh.EntregaPeriodo ON');
            foreach($raw['gestion_humana']['principales'] as $p){$due=PeriodoRules::schedule((int)$p['anio'],(int)$p['periodo']);$person=array_values(array_filter($persons,fn($x)=>$x['codigo']===$p['codigo']))[0];insertLocal($db,'EntregaPeriodo',['EntregaId'=>$p['id'],'PersonaId'=>$personMap[$p['codigo']],'AnioEntrega'=>$due['anio'],'MesEntrega'=>$due['mes'],'CodigoSnapshot'=>$p['codigo'],'NombreSnapshot'=>$person['nombre_empleado']??$person['nombre'],'DocumentoSnapshot'=>$person['docId']??null,'AreaSnapshot'=>$person['area']??$person['nombre_centro_costo']??$person['cargo']??null,'FechaIngresoSnapshot'=>$person['fecha_ingreso']??null,'GeneroSnapshot'=>$person['genero']??null]);$periodMap[$p['codigo'].'|'.$p['anio'].'|'.$p['periodo']]=$p['id'];}
            $db->exec('SET IDENTITY_INSERT gh.EntregaPeriodo OFF');
            foreach($raw['gestion_humana']['plan_prendas'] as $p)insertLocal($db,'EntregaPrenda',['EntregaId'=>$p['principal_id'],'Grupo'=>$p['grupo'],'PrendaCodigo'=>$p['articulo'],'Talla'=>$p['talla'],'Tallaje'=>$p['genero'],'CantidadPrevista'=>$p['prevista']]);
            $db->exec('SET IDENTITY_INSERT gh.Movimiento ON');
            foreach($raw['gestion_humana']['movimientos'] as $m)insertLocal($db,'Movimiento',['MovimientoId'=>$m['id'],'EntregaId'=>$m['principal_id'],'UidCliente'=>$m['uid'],'Tipo'=>$m['tipo'],'ModalidadOriginal'=>$m['modalidad'],'FechaReal'=>$m['fecha'],'Concepto'=>$m['concepto'],'Observaciones'=>$m['observaciones'],'Genero'=>$m['genero'],'Carnet'=>$m['carnet'],'CreadoPor'=>$m['creado_por'],'CreadoEn'=>$m['creado_en'],'Legado'=>1]);
            $db->exec('SET IDENTITY_INSERT gh.Movimiento OFF');
            foreach($raw['gestion_humana']['entregas'] as $a)insertLocal($db,'MovimientoArticulo',['MovimientoId'=>$a['movimiento_id'],'EntregaId'=>$a['principal_id'],'Grupo'=>PeriodoRules::CATALOG[$a['articulo']][1],'Cantidad'=>$a['cantidad']]);
            foreach($raw['gestion_humana']['movimientos'] as $m){SqlServerLocal::signature($db,(int)$m['id'],'trabajador',$m['firma_trabajador']);SqlServerLocal::signature($db,(int)$m['id'],'encargado',$m['firma_encargado']);}
            foreach($raw['gestion_humana']['movimientos_carnet'] as $c)insertLocal($db,'CambioCarnet',['MovimientoId'=>$c['movimiento_id'],'Motivo'=>$c['motivo'],'Observaciones'=>$c['observaciones']]);
            foreach($raw['gestion_humana']['tallas_programadas'] as $p){$due=PeriodoRules::schedule((int)$p['anio'],(int)$p['periodo']);$id=SqlServerLocal::id($db,'INSERT gh.TallaPreparada(PersonaId,AnioEntrega,MesEntrega,EntregaOrigenId,Origen,OrigenAnio,OrigenPeriodo,ActualizadoPor,ActualizadoEn) OUTPUT INSERTED.PreparacionId VALUES(?,?,?,?,?,?,?,?,?)',[$personMap[$p['codigo']],$due['anio'],$due['mes'],$periodMap[$p['codigo'].'|'.$p['origen_anio'].'|'.$p['origen_periodo']]??null,$p['origen'],$p['origen_anio'],$p['origen_periodo'],$p['actualizado_por'],$p['actualizado_en']]);foreach(json_decode($p['prendas'],true,32,JSON_THROW_ON_ERROR) as $a)insertLocal($db,'TallaPreparadaDetalle',['PreparacionId'=>$id,'Grupo'=>PeriodoRules::CATALOG[$a['id']][1],'PrendaCodigo'=>$a['id'],'Talla'=>$a['talla'],'Tallaje'=>$a['genero']]);}
            foreach($raw['gestion_humana']['historicos'] as $r)insertLocal($db,'HistoricoCompatible',['Id'=>$r['id'],'Codigo'=>$r['codigo'],'Datos'=>$r['datos']]);
            $db->exec('SET IDENTITY_INSERT gh.Induccion ON');foreach($raw['induccion']['inducciones'] as $i)insertLocal($db,'Induccion',['InduccionId'=>$i['id'],'TipoDocumento'=>$i['tipo'],'Documento'=>$i['documento'],'Nombre'=>$i['nombre'],'FechaInduccion'=>$i['fecha'],'Genero'=>$i['genero'],'Estado'=>$i['estado'],'PersonaId'=>$i['codigo']?($personMap[$i['codigo']]??throw new RuntimeException('Inducción vinculada sin persona.')):null,'CreadoPor'=>$i['creado_por'],'CreadoEn'=>$i['creado_en'],'RevisionNumero'=>$i['revision'],'ActualizadoPor'=>$i['actualizado_por']]);$db->exec('SET IDENTITY_INSERT gh.Induccion OFF');
            foreach($raw['induccion']['inducciones'] as $i)foreach(json_decode($i['prendas'],true) as $a)insertLocal($db,'InduccionPrenda',['InduccionId'=>$i['id'],'Grupo'=>PeriodoRules::CATALOG[$a['id']][1],'PrendaCodigo'=>$a['id'],'Talla'=>$a['talla'],'Tallaje'=>$a['genero']]);
            // Categorías de referencias antiguas, aún sin equivalencia aprobada.
            // Se conservan tal cual y NO se habilitan como prendas para nuevas entregas.
            foreach($raw['almacen']['equivalencias'] as $a){
                if(SqlServerLocal::scalar($db,'SELECT COUNT(*) FROM gh.Prenda WHERE Codigo=?',[$a['prenda']]))continue;
                if(!in_array($a['prenda'],['tenis','calzado'],true)||(int)$a['validada']!==0)throw new RuntimeException('Referencia de almacén fuera del catálogo: '.$a['prenda'].'. Requiere revisión antes de migrar.');
                insertLocal($db,'Prenda',['Codigo'=>$a['prenda'],'Nombre'=>'Referencia histórica pendiente: '.$a['prenda'],'Grupo'=>3,'Activa'=>0]);
            }
            $db->exec('SET IDENTITY_INSERT gh.SkuAlmacen ON');foreach($raw['almacen']['equivalencias'] as $a)insertLocal($db,'SkuAlmacen',['SkuId'=>$a['id'],'CodigoAlmacen'=>$a['codigo_bodega'],'PrendaCodigo'=>$a['prenda'],'Talla'=>$a['talla'],'Tallaje'=>$a['genero']?:'A','Descripcion'=>$a['descripcion'],'Verificada'=>$a['validada'],'Activa'=>$a['activa'],'Origen'=>$a['origen'],'ActualizadoPor'=>$a['actualizado_por'],'ActualizadoEn'=>$a['actualizado_en']]);$db->exec('SET IDENTITY_INSERT gh.SkuAlmacen OFF');
            foreach($raw['almacen']['informes'] as $r){$v=json_decode($r['datos'],true);insertLocal($db,'InformeSnapshot',['AnioEntrega'=>$v['anio'],'MesEntrega'=>$v['mes'],'Tipo'=>'cruce','Usuario'=>$r['usuario'],'CreadoEn'=>$r['fecha'],'Datos'=>$r['datos'],'Token'=>$r['token']]);}
            foreach($raw as $database=>$tables)foreach($tables as $table=>$rows)foreach($rows as $idx=>$r){$json=SqlServerLocal::json($r);SqlServerLocal::run($db,'INSERT gh.LegadoRegistro(TablaOrigen,IdOrigen,Snapshot,HashSha256,Incidencia) VALUES(?,?,?,CONVERT(binary(32),?,2),?)',['sqlite.'.$database.'.'.$table,$idx+1,$json,hash('sha256',$json),'Copia íntegra de datos locales de prueba. Identificador original dentro del snapshot.']);}
            foreach($raw['gestion_humana']['cierres_movimiento'] as $r)SqlServerLocal::run($db,'UPDATE gh.Movimiento SET CerradoEn=SYSUTCDATETIME() WHERE MovimientoId=?',[$r['movimiento_id']]);
            foreach($raw['gestion_humana']['cierres_dotacion'] as $r)SqlServerLocal::run($db,'UPDATE gh.EntregaPeriodo SET CerradoEn=? WHERE EntregaId=?',[$r['cerrado_en'],$r['principal_id']]);
            SqlServerLocal::setMeta($db,'revision_dotaciones',$expected['revision']);SqlServerLocal::setMeta($db,'revision_almacen',$raw['almacen']['meta'][0]['revision']);SqlServerLocal::setMeta($db,'almacen_importado',count($raw['almacen']['importacion'])?1:0);
            $sqlRepo=new SqlServerDotacionesRepository(); // Validar con la misma conexión transaccional, todavía sin publicar.
            $property=new ReflectionProperty($sqlRepo,'sql');$property->setValue($sqlRepo,$db);same($expected,$sqlRepo->state(),'periodos, movimientos, firmas y tallas futuras');
            $sqlInd=new SqlServerInduccionRepository();(new ReflectionProperty($sqlInd,'sql'))->setValue($sqlInd,$db);
            $oldInd=new InduccionSqliteRepository($backup.'/induccion.sqlite');same($oldInd->defaults(),$sqlInd->defaults(),'tallas de inducción vinculadas');
            $sqlStore=new SqlServerAlmacenRepository();(new ReflectionProperty($sqlStore,'sql'))->setValue($sqlStore,$db);
            foreach($raw['almacen']['equivalencias'] as $a){$found=array_values(array_filter($sqlStore->all(true),fn($x)=>$x['id']===(int)$a['id']))[0]??null;if(!$found)throw new RuntimeException('Falta una equivalencia.');foreach(['codigo_bodega','prenda','talla','genero','descripcion','validada','activa','origen','actualizado_por'] as $field)if($found[$field]!=$a[$field])throw new RuntimeException('No coincide la equivalencia: '.$field);}
            // Rechazar cambios concurrentes en los SQLite originales durante la copia.
            foreach(['gestion_humana','induccion','almacen'] as $name){$live=new PDO('sqlite:'.$directory.'/'.$name.'.sqlite',null,null,[PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);foreach($raw[$name] as $table=>$rows)same($rows,$live->query('SELECT * FROM "'.$table.'"')->fetchAll(),'origen '.$name.'.'.$table);}
            SqlServerLocal::setMeta($db,'respaldo_sqlite',$backup);SqlServerLocal::setMeta($db,'migracion_sqlite',1);$db->commit();
        }catch(Throwable $e){SqlServerLocal::rollback($db);throw $e;}
    }
    $repo=new SqlServerDotacionesRepository();$state=$repo->state();
    if(!SqlServerLocal::enabled()){
        $checkFile=$directory.'/verificacion_previa_sqlserver_'.bin2hex(random_bytes(4)).'.sqlite';
        $live=new PDO('sqlite:'.$directory.'/gestion_humana.sqlite');$live->exec('VACUUM INTO '.$live->quote($checkFile));
        $liveRepo=new DotacionesSqliteRepository($checkFile);same($liveRepo->state(),$state,'origen SQLite antes de activar');
    }
    require_once __DIR__.'/sqlserver_tests.php';ghRunSqlServerTests($db);
    if($mode==='activate'){
        $config=__DIR__.'/storage.local.php';$temp=$config.'.tmp';file_put_contents($temp,"<?php\nreturn ['driver'=>'sqlserver'];\n");if(!rename($temp,$config))throw new RuntimeException('No se pudo activar la conexión.');
    }
    echo SqlServerLocal::json(['ok'=>true,'activado'=>$mode==='activate','personas'=>count($repo->employees()),'periodos'=>count($state['records']),'movimientos'=>array_sum(array_map(fn($r)=>count($r['movimientos']),$state['records'])),'preparaciones'=>count($state['preparadas']),'inducciones'=>count((new SqlServerInduccionRepository())->all()),'equivalencias'=>count((new SqlServerAlmacenRepository())->all(true)),'respaldo'=>SqlServerLocal::meta($db,'respaldo_sqlite')]);
}catch(Throwable $e){fwrite(STDERR,get_class($e).': '.$e->getMessage().PHP_EOL);exit(1);}
