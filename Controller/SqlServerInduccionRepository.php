<?php
declare(strict_types=1);
require_once __DIR__.'/SqlServerLocal.php';
class SqlServerInduccionRepository extends InduccionSqliteRepository
{
    private PDO $sql;
    public function __construct(?string $file=null){if($file!==null)throw new RuntimeException('Usa GH_STORAGE=sqlite para pruebas aisladas.');$this->sql=SqlServerLocal::connect();}
    public function all(): array
    {
        $items=[];foreach(SqlServerLocal::rows($this->sql,'SELECT * FROM gh.InduccionPrenda ORDER BY InduccionId,Grupo') as $a)$items[(int)$a['InduccionId']][]=['id'=>$a['PrendaCodigo'],'talla'=>$a['Talla'],'genero'=>$a['Tallaje']];
        $out=[];foreach(SqlServerLocal::rows($this->sql,'SELECT i.*,p.CodigoOrigen FROM gh.Induccion i LEFT JOIN gh.Persona p ON p.PersonaId=i.PersonaId ORDER BY i.InduccionId DESC') as $r)$out[]=['id'=>(int)$r['InduccionId'],'tipo'=>$r['TipoDocumento'],'documento'=>$r['Documento'],'nombre'=>$r['Nombre'],'fecha'=>substr($r['FechaInduccion'],0,10),'genero'=>$r['Genero'],'prendas'=>SqlServerLocal::json($items[(int)$r['InduccionId']]??[]),'estado'=>$r['Estado'],'codigo'=>$r['CodigoOrigen'],'revision'=>(int)$r['RevisionNumero'],'creado_por'=>$r['CreadoPor'],'creado_en'=>$r['CreadoEn'],'actualizado_por'=>$r['ActualizadoPor']??$r['CreadoPor']];return $out;
    }
    private function row(int $id): array {foreach($this->all() as $r)if($r['id']===$id)return $r;throw new DomainException('Registro no encontrado.');}
    public function save(array $input,string $user,array $records): void
    {
        $type=(string)($input['tipo']??'');$doc=self::document((string)($input['documento']??''));$name=trim((string)($input['nombre']??''));$date=(string)($input['fecha']??'');$gender=$input['genero']??'';
        if(!in_array($type,['CC','CE','TI','PAS','PEP','PPT'],true)||strlen($name)<3||strlen($name)>180||!in_array($gender,['M','F'],true))throw new DomainException('Revisa los datos de la persona.');PeriodoRules::date($date);$items=PeriodoRules::validateSizes($input['prendas']??null);$db=$this->sql;SqlServerLocal::begin($db);
        try{
            $id=(int)($input['id']??0);
            if(SqlServerLocal::scalar($db,'SELECT COUNT(*) FROM gh.Induccion WHERE TipoDocumento=? AND Documento=? AND InduccionId<>?',[$type,$doc,$id]))throw new DomainException('Ya existe un registro con ese documento.');
            if($id){$old=$this->row($id);if($old['revision']!==(int)($input['revision']??0))throw new DomainException('El registro cambió. Actualiza la lista.');if($old['estado']==='no_vinculado')throw new DomainException('Este registro fue marcado como no vinculado.');if($old['codigo']){if($old['tipo']!==$type||$old['documento']!==$doc)throw new DomainException('No se puede cambiar el documento ya vinculado.');foreach($records as $r)if($r['codigo']===$old['codigo']&&!empty($r['movimientos']))throw new DomainException('Ya tiene entregas. Ajusta las tallas de la próxima entrega.');}SqlServerLocal::run($db,'UPDATE gh.Induccion SET TipoDocumento=?,Documento=?,Nombre=?,FechaInduccion=?,Genero=?,ActualizadoPor=?,RevisionNumero=RevisionNumero+1 WHERE InduccionId=?',[$type,$doc,$name,$date,$gender,$user,$id]);}
            else $id=SqlServerLocal::id($db,'INSERT gh.Induccion(TipoDocumento,Documento,Nombre,FechaInduccion,Genero,CreadoPor,ActualizadoPor) OUTPUT INSERTED.InduccionId VALUES(?,?,?,?,?,?,?)',[$type,$doc,$name,$date,$gender,$user,$user]);
            SqlServerLocal::run($db,'DELETE gh.InduccionPrenda WHERE InduccionId=?',[$id]);foreach($items as $a)SqlServerLocal::run($db,'INSERT gh.InduccionPrenda(InduccionId,Grupo,PrendaCodigo,Talla,Tallaje) VALUES(?,?,?,?,?)',[$id,PeriodoRules::CATALOG[$a['id']][1],$a['id'],$a['talla'],$a['genero']]);
            SqlServerLocal::audit($db,'induccion','guardar',$user,$this->row($id));SqlServerLocal::commit($db);
        }catch(Throwable $e){SqlServerLocal::rollback($db);throw $e;}
    }
    public function reconcile(array $employees,string $user,?int $manualId=null,int $revision=0): int
    {
        $db=$this->sql;$count=0;SqlServerLocal::begin($db);
        try{
            foreach($this->all() as $r){if($r['estado']!=='pendiente'||($manualId!==null&&$r['id']!==$manualId))continue;if($manualId!==null&&$r['revision']!==$revision)throw new DomainException('El registro cambió.');$matches=$this->candidates($r,$employees);if(count($matches)!==1){if($manualId!==null)throw new DomainException('No existe una coincidencia única por documento.');continue;}$p=$matches[0];$type=strtoupper(trim((string)($p['tipo_documento']??$p['tipoDocumento']??'')));if($type!==$r['tipo']&&!($type===''&&$manualId!==null))continue;$pid=SqlServerLocal::personId($db,$p['codigo']);if(SqlServerLocal::scalar($db,'SELECT COUNT(*) FROM gh.Induccion WHERE PersonaId=?',[$pid])){if($manualId!==null)throw new DomainException('Ya tiene otra inducción vinculada.');continue;}
                SqlServerLocal::run($db,"UPDATE gh.Induccion SET Estado='vinculado',PersonaId=?,RevisionNumero=RevisionNumero+1,ActualizadoPor=? WHERE InduccionId=?",[$pid,$user,$r['id']]);SqlServerLocal::audit($db,'induccion','vincular',$user,['id'=>$r['id'],'codigo'=>$p['codigo']]);$count++;
            }
            if($manualId!==null&&!$count)throw new DomainException('No se pudo vincular: revisa el estado y tipo de documento.');SqlServerLocal::commit($db);return $count;
        }catch(Throwable $e){SqlServerLocal::rollback($db);throw $e;}
    }
    public function dismiss(int $id,int $revision,string $user): void
    {
        $db=$this->sql;SqlServerLocal::begin($db);try{$r=$this->row($id);if($r['estado']!=='pendiente'||$r['revision']!==$revision)throw new DomainException('Solo se pueden marcar registros pendientes sin cambios.');SqlServerLocal::run($db,"UPDATE gh.Induccion SET Estado='no_vinculado',RevisionNumero=RevisionNumero+1,ActualizadoPor=? WHERE InduccionId=?",[$user,$id]);SqlServerLocal::audit($db,'induccion','no_se_vinculo',$user,['id'=>$id]);SqlServerLocal::commit($db);}catch(Throwable $e){SqlServerLocal::rollback($db);throw $e;}
    }
}
