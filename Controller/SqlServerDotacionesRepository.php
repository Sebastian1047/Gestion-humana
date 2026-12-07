<?php
declare(strict_types=1);
require_once __DIR__.'/SqlServerLocal.php';
class SqlServerDotacionesRepository extends DotacionesSqliteRepository
{
    private PDO $sql;
    public function __construct(?string $file=null){if($file!==null)throw new RuntimeException('Usa GH_STORAGE=sqlite para pruebas aisladas con archivo.');$this->sql=SqlServerLocal::connect();}
    public function employees(string $search=''): array
    {
        $people=[];foreach(SqlServerLocal::rows($this->sql,'SELECT CodigoOrigen,Nombre,Area,Documento,TipoDocumento,Genero,FechaIngreso,ActivoMaestro,DatosMaestro FROM gh.Persona ORDER BY CodigoOrigen') as $r){
            $p=$r['DatosMaestro']?json_decode($r['DatosMaestro'],true,512,JSON_THROW_ON_ERROR):[];
            $p['codigo']=$r['CodigoOrigen'];$p['nombre_empleado']=$r['Nombre'];$p['nombre']=$r['Nombre'];$p['area']=$r['Area']??'';$p['nombre_centro_costo']=$r['Area']??'';$p['docId']=$r['Documento']??'';
            if($r['TipoDocumento']!==null)$p['tipo_documento']=$r['TipoDocumento'];if($r['Genero']!==null)$p['genero']=$r['Genero'];if($r['FechaIngreso']!==null)$p['fecha_ingreso']=substr($r['FechaIngreso'],0,10);if($r['ActivoMaestro']!==null)$p['activo']=(bool)$r['ActivoMaestro'];
            if($search===''||stripos($p['codigo'].' '.$p['nombre_empleado'],$search)!==false)$people[]=$p;
        }return $people;
    }
    public function state(): array
    {
        $db=$this->sql;$records=[];$keys=[];$people=[];foreach(SqlServerLocal::rows($db,'SELECT PersonaId,CodigoOrigen FROM gh.Persona') as $p)$people[(int)$p['PersonaId']]=$p['CodigoOrigen'];
        foreach(SqlServerLocal::rows($db,'SELECT * FROM gh.EntregaPeriodo ORDER BY EntregaId') as $e){$code=$people[(int)$e['PersonaId']];$key=$code.'|'.$e['AnioCobertura'].'|'.$e['PeriodoCobertura'];$keys[(int)$e['EntregaId']]=$key;$records[$key]=['codigo'=>$code,'anio'=>(int)$e['AnioCobertura'],'periodo'=>(int)$e['PeriodoCobertura'],'plan'=>[],'movimientos'=>[]];}
        foreach(SqlServerLocal::rows($db,'SELECT * FROM gh.EntregaPrenda ORDER BY EntregaId,Grupo') as $p)$records[$keys[(int)$p['EntregaId']]]['plan'][$p['PrendaCodigo']]=['cantidad'=>(int)$p['CantidadPrevista'],'talla'=>$p['Talla'],'genero'=>$p['Tallaje']];
        $articles=[];foreach(SqlServerLocal::rows($db,'SELECT a.MovimientoId,a.Cantidad,p.* FROM gh.MovimientoArticulo a JOIN gh.EntregaPrenda p ON p.EntregaId=a.EntregaId AND p.Grupo=a.Grupo ORDER BY a.MovimientoId,p.Grupo') as $a)$articles[(int)$a['MovimientoId']][]=['id'=>$a['PrendaCodigo'],'cantidad'=>(int)$a['Cantidad'],'prevista'=>(int)$a['CantidadPrevista'],'talla'=>$a['Talla'],'genero'=>$a['Tallaje']];
        $signatures=[];foreach(SqlServerLocal::rows($db,'SELECT MovimientoId,Rol,ValorOriginal,Ruta FROM gh.Firma') as $s)$signatures[(int)$s['MovimientoId']][$s['Rol']]=$s['ValorOriginal']??$s['Ruta'];
        $current=[];
        foreach(SqlServerLocal::rows($db,'SELECT m.*,c.Motivo,c.Observaciones AS ObservacionesCarnet FROM gh.Movimiento m LEFT JOIN gh.CambioCarnet c ON c.MovimientoId=m.MovimientoId ORDER BY m.MovimientoId') as $m){
            $key=$keys[(int)$m['EntregaId']];$id=(int)$m['MovimientoId'];$a=$articles[$id]??[];
            $records[$key]['movimientos'][]=['id'=>$m['UidCliente']??$m['Uid'],'tipo'=>$m['Tipo'],'modalidad'=>$m['ModalidadOriginal']??($m['Tipo']==='normal'?'completo':($m['Legado']&&count($a)===3?'completo':'parcial')),'fecha'=>substr($m['FechaReal'],0,10),'concepto'=>$m['Concepto']??'','observaciones'=>$m['Observaciones']??'','genero'=>$m['Genero']??'','carnet'=>(bool)$m['Carnet'],'carnetMotivo'=>$m['Motivo']??'','carnetObservaciones'=>$m['ObservacionesCarnet']??'','firmaTrabajador'=>$signatures[$id]['trabajador']??'','firmaEncargado'=>$signatures[$id]['encargado']??null,'articulos'=>$a];
            $code=$records[$key]['codigo'];$current[$code]['genero']=$m['Genero'];foreach($a as $item)$current[$code]['prendas'][PeriodoRules::CATALOG[$item['id']][1]]=['id'=>$item['id'],'talla'=>$item['talla'],'genero'=>$item['genero']];
        }
        $prepared=[];$headers=[];
        foreach(SqlServerLocal::rows($db,'SELECT * FROM gh.TallaPreparada ORDER BY PersonaId,AnioEntrega,MesEntrega') as $p){$code=$people[(int)$p['PersonaId']];$target=self::coverage((int)$p['AnioEntrega'],(int)$p['MesEntrega']);$key=$code.'|'.$target[0].'|'.$target[1];$headers[(int)$p['PreparacionId']]=$key;$prepared[$key]=['codigo'=>$code,'anio'=>$target[0],'periodo'=>$target[1],'prendas'=>[],'origen'=>$p['Origen'],'actualizadoPor'=>$p['ActualizadoPor']];}
        foreach(SqlServerLocal::rows($db,'SELECT * FROM gh.TallaPreparadaDetalle ORDER BY PreparacionId,Grupo') as $p)$prepared[$headers[(int)$p['PreparacionId']]]['prendas'][]=['id'=>$p['PrendaCodigo'],'talla'=>$p['Talla'],'genero'=>$p['Tallaje']];
        foreach($current as &$p)$p['prendas']=array_values($p['prendas']??[]);unset($p);
        return ['revision'=>(int)SqlServerLocal::meta($db,'revision_dotaciones'),'records'=>$records,'preparadas'=>$prepared,'vigentes'=>$current];
    }
    public static function coverage(int $year,int $month): array {return [$year+($month===12?1:0),[4=>2,8=>3,12=>1][$month]];}
    private function period(string $code,int $year,int $period): int { $due=PeriodoRules::schedule($year,$period);return (int)SqlServerLocal::scalar($this->sql,'SELECT EntregaId FROM gh.EntregaPeriodo WHERE PersonaId=? AND AnioEntrega=? AND MesEntrega=?',[SqlServerLocal::personId($this->sql,$code),$due['anio'],$due['mes']]);}
    private function checked(int $revision): array {$state=$this->state();if($state['revision']!==$revision)throw new UnexpectedValueException('Los registros cambiaron. Actualiza la página antes de guardar.');return $state;}
    public function commit(array $move,int $revision,string $user): array
    {
        $db=$this->sql;SqlServerLocal::begin($db);
        try{
            $state=$this->checked($revision);$people=$this->employees();$next=PeriodoRules::add($state['records'],$move,array_column($people,'codigo'));
            if($move['tipo']==='normal'&&!self::hasNextSizes($state,$move['codigo'],$move['anio'],$move['periodo']))throw new DomainException('Antes de guardar la entrega normal, registra las tallas de los tres grupos para la próxima entrega.');
            $key=$move['codigo'].'|'.$move['anio'].'|'.$move['periodo'];$clean=end($next[$key]['movimientos']);$eid=$this->period($move['codigo'],$move['anio'],$move['periodo']);
            if(!$eid){$person=array_values(array_filter($people,fn($p)=>$p['codigo']===$move['codigo']))[0];$due=PeriodoRules::schedule($move['anio'],$move['periodo']);$eid=SqlServerLocal::id($db,'INSERT gh.EntregaPeriodo(PersonaId,AnioEntrega,MesEntrega,CodigoSnapshot,NombreSnapshot,DocumentoSnapshot,AreaSnapshot,FechaIngresoSnapshot,GeneroSnapshot) OUTPUT INSERTED.EntregaId VALUES(?,?,?,?,?,?,?,?,?)',[SqlServerLocal::personId($db,$move['codigo']),$due['anio'],$due['mes'],$move['codigo'],$person['nombre_empleado'],$person['docId']??null,$person['area']??$person['nombre_centro_costo']??null,$person['fecha_ingreso']??null,$clean['genero']]);}
            foreach($clean['articulos'] as $a){$g=PeriodoRules::CATALOG[$a['id']][1];if(!SqlServerLocal::scalar($db,'SELECT COUNT(*) FROM gh.EntregaPrenda WHERE EntregaId=? AND Grupo=?',[$eid,$g]))SqlServerLocal::run($db,'INSERT gh.EntregaPrenda(EntregaId,Grupo,PrendaCodigo,Talla,Tallaje) VALUES(?,?,?,?,?)',[$eid,$g,$a['id'],$a['talla'],$a['genero']]);}
            $mid=SqlServerLocal::id($db,'INSERT gh.Movimiento(EntregaId,UidCliente,Tipo,FechaReal,Concepto,Observaciones,Genero,Carnet,CreadoPor) OUTPUT INSERTED.MovimientoId VALUES(?,?,?,?,?,?,?,?,?)',[$eid,$clean['id'],$clean['tipo'],$clean['fecha'],$clean['concepto'],$clean['observaciones'],$clean['genero'],(int)$clean['carnet'],$user]);
            foreach($clean['articulos'] as $a)SqlServerLocal::run($db,'INSERT gh.MovimientoArticulo(MovimientoId,EntregaId,Grupo) VALUES(?,?,?)',[$mid,$eid,PeriodoRules::CATALOG[$a['id']][1]]);
            SqlServerLocal::signature($db,$mid,'trabajador',$clean['firmaTrabajador']);SqlServerLocal::signature($db,$mid,'encargado',$clean['firmaEncargado']);
            if($clean['carnet'])SqlServerLocal::run($db,'INSERT gh.CambioCarnet(MovimientoId,Motivo,Observaciones) VALUES(?,?,?)',[$mid,$clean['carnetMotivo'],$clean['carnetObservaciones']]);
            SqlServerLocal::run($db,'EXEC gh.uspCerrarMovimiento @MovimientoId=?,@Usuario=?',[$mid,$user]);SqlServerLocal::setMeta($db,'revision_dotaciones',$revision+1);$result=$this->state();SqlServerLocal::commit($db);return $result;
        }catch(Throwable $e){SqlServerLocal::rollback($db);throw $e;}
    }
    public function prepareNext(array $input,int $revision,string $user): array
    {
        $code=$input['codigo']??null;$year=$input['anio']??null;$period=$input['periodo']??null;
        if(!is_string($code)||!is_int($year)||!is_int($period))throw new DomainException('Colaborador o periodo inválido.');
        $target=PeriodoRules::nextPeriod($year,$period);$items=PeriodoRules::validateSizes($input['prendas']??null);$db=$this->sql;SqlServerLocal::begin($db);
        try{
            $state=$this->checked($revision);$pid=SqlServerLocal::personId($db,$code);$key=$code.'|'.$target['anio'].'|'.$target['periodo'];$source=$state['records'][$code.'|'.$year.'|'.$period]??null;
            if($source&&PeriodoRules::closed($source)){
                if(self::periodState($source)!=='Completado'||($input['editar']??false)!==true)throw new DomainException('Utiliza Editar próxima entrega desde una entrega completada.');
                $selected=PeriodoRules::schedule($year,$period);foreach($state['records'] as $other){if($other['codigo']===$code&&!empty($other['movimientos'])&&PeriodoRules::schedule($other['anio'],$other['periodo'])['fecha']>$selected['fecha'])throw new DomainException('Solo puedes editar las tallas futuras desde la última entrega registrada.');}
            }elseif(($input['editar']??false)===true)throw new DomainException('La edición posterior requiere una entrega completada.');
            if(!empty($state['records'][$key]['movimientos'])){
                if(PeriodoRules::closed($state['records'][$key]))throw new DomainException('La próxima entrega ya está cerrada.');
                $groups=[];foreach($items as $a)$groups[PeriodoRules::CATALOG[$a['id']][1]]=$a;
                foreach($state['records'][$key]['plan'] as $id=>$plan){$a=$groups[PeriodoRules::CATALOG[$id][1]];if($a['id']!==$id||$a['talla']!==$plan['talla']||$a['genero']!==$plan['genero'])throw new DomainException('Conserva las prendas y tallas ya reservadas de la próxima entrega.');}
            }
            $due=PeriodoRules::schedule($target['anio'],$target['periodo']);$id=(int)SqlServerLocal::scalar($db,'SELECT PreparacionId FROM gh.TallaPreparada WHERE PersonaId=? AND AnioEntrega=? AND MesEntrega=?',[$pid,$due['anio'],$due['mes']]);
            if($id)SqlServerLocal::run($db,"UPDATE gh.TallaPreparada SET Origen='preparada',OrigenAnio=?,OrigenPeriodo=?,ActualizadoPor=?,ActualizadoEn=SYSUTCDATETIME() WHERE PreparacionId=?",[$year,$period,$user,$id]);
            else $id=SqlServerLocal::id($db,"INSERT gh.TallaPreparada(PersonaId,AnioEntrega,MesEntrega,EntregaOrigenId,Origen,OrigenAnio,OrigenPeriodo,ActualizadoPor) OUTPUT INSERTED.PreparacionId VALUES(?,?,?,?,'preparada',?,?,?)",[$pid,$due['anio'],$due['mes'],$this->period($code,$year,$period)?:null,$year,$period,$user]);
            SqlServerLocal::run($db,'DELETE gh.TallaPreparadaDetalle WHERE PreparacionId=?',[$id]);foreach($items as $a)SqlServerLocal::run($db,'INSERT gh.TallaPreparadaDetalle(PreparacionId,Grupo,PrendaCodigo,Talla,Tallaje) VALUES(?,?,?,?,?)',[$id,PeriodoRules::CATALOG[$a['id']][1],$a['id'],$a['talla'],$a['genero']]);
            SqlServerLocal::audit($db,'tallas_futuras','guardar',$user,$input);SqlServerLocal::setMeta($db,'revision_dotaciones',$revision+1);$result=$this->state();SqlServerLocal::commit($db);return $result;
        }catch(Throwable $e){SqlServerLocal::rollback($db);throw $e;}
    }
    public function history(string $code): array
    {
        $state=$this->state();$out=[];
        foreach(SqlServerLocal::rows($this->sql,'SELECT e.*,MAX(m.FechaReal) Fecha,MAX(m.CreadoPor) Usuario FROM gh.EntregaPeriodo e JOIN gh.Persona p ON p.PersonaId=e.PersonaId JOIN gh.Movimiento m ON m.EntregaId=e.EntregaId WHERE p.CodigoOrigen=? GROUP BY e.EntregaId,e.PersonaId,e.AnioEntrega,e.MesEntrega,e.AnioCobertura,e.PeriodoCobertura,e.CodigoSnapshot,e.NombreSnapshot,e.DocumentoSnapshot,e.AreaSnapshot,e.FechaIngresoSnapshot,e.GeneroSnapshot,e.CreadoEn,e.CerradoEn,e.Version ORDER BY e.AnioEntrega DESC,e.MesEntrega DESC',[$code]) as $p){
            $r=$state['records'][$code.'|'.$p['AnioCobertura'].'|'.$p['PeriodoCobertura']];$last=end($r['movimientos']);$row=['id'=>(int)$p['EntregaId'],'es_periodo'=>true,'codigo'=>$code,'anio'=>(int)$p['AnioCobertura'],'periodo'=>(int)$p['PeriodoCobertura'],'fecha_entrega'=>substr($p['Fecha'],0,10),'fechas_movimientos'=>array_column($r['movimientos'],'fecha'),'creado_por'=>$p['Usuario'],'completado'=>PeriodoRules::closed($r)&&PeriodoRules::completeCoverage($r),'estado_revision'=>'Entrega anterior incompleta','requiere_revision'=>PeriodoRules::closed($r)&&!PeriodoRules::completeCoverage($r),'firma_trabajador'=>$last['firmaTrabajador'],'firma_encargado'=>$last['firmaEncargado'],'estado'=>self::periodState($r)];foreach($r['plan'] as $id=>$plan){$row[$id]=1;$row[$id.'_talla']=$plan['talla'];}$out[]=$row;
        }
        foreach(SqlServerLocal::rows($this->sql,'SELECT Datos FROM gh.HistoricoCompatible WHERE Codigo=? ORDER BY Id DESC',[$code]) as $r)$out[]=json_decode($r['Datos'],true,512,JSON_THROW_ON_ERROR);return $out;
    }
    public function deliveryYears(): array {$years=[(int)date('Y')];foreach(SqlServerLocal::rows($this->sql,'SELECT DISTINCT AnioEntrega FROM gh.EntregaPeriodo') as $r)$years[]=(int)$r['AnioEntrega'];foreach(SqlServerLocal::rows($this->sql,'SELECT Datos FROM gh.HistoricoCompatible') as $r){$v=json_decode($r['Datos'],true);if(preg_match('/^([0-9]{4})-/',(string)($v['fecha_entrega']??''),$m))$years[]=(int)$m[1];}$years=array_values(array_unique($years));rsort($years);return $years;}
    public function historic(int $id): ?array {$v=SqlServerLocal::scalar($this->sql,'SELECT Datos FROM gh.HistoricoCompatible WHERE Id=?',[$id]);return $v===false?null:json_decode($v,true,512,JSON_THROW_ON_ERROR);}
}
