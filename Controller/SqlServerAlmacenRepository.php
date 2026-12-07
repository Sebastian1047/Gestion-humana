<?php
declare(strict_types=1);
require_once __DIR__.'/SqlServerLocal.php';
class SqlServerAlmacenRepository extends AlmacenSqliteRepository
{
    private PDO $sql;
    public function __construct(?string $file=null){if($file!==null)throw new RuntimeException('Usa GH_STORAGE=sqlite para pruebas aisladas.');$this->sql=SqlServerLocal::connect();}
    public function revision(): int {return (int)SqlServerLocal::meta($this->sql,'revision_almacen');}
    public function all(bool $includeInactive=false): array
    {
        $out=[];foreach(SqlServerLocal::rows($this->sql,'SELECT * FROM gh.SkuAlmacen '.($includeInactive?'':'WHERE Activa=1 ').'ORDER BY CodigoAlmacen') as $r)$out[]=['id'=>(int)$r['SkuId'],'codigo_bodega'=>$r['CodigoAlmacen'],'prenda'=>$r['PrendaCodigo'],'talla'=>$r['Talla'],'genero'=>$r['Tallaje']==='A'?'':$r['Tallaje'],'descripcion'=>$r['Descripcion']??'','validada'=>(int)$r['Verificada'],'activa'=>(int)$r['Activa'],'origen'=>$r['Origen']??'','actualizado_por'=>$r['ActualizadoPor']??'','actualizado_en'=>$r['ActualizadoEn']];return $out;
    }
    public function importReference(string $path,string $user): int
    {
        if(SqlServerLocal::meta($this->sql,'almacen_importado')==='1')return 0;
        $rows=json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);$db=$this->sql;$count=0;SqlServerLocal::begin($db);
        try{if(SqlServerLocal::meta($db,'almacen_importado')!=='1'){foreach($rows as $r){$code=trim((string)($r['codigo_bodega']??''));if($code===''||SqlServerLocal::scalar($db,'SELECT COUNT(*) FROM gh.SkuAlmacen WHERE CodigoAlmacen=?',[$code]))continue;SqlServerLocal::run($db,'INSERT gh.SkuAlmacen(CodigoAlmacen,PrendaCodigo,Talla,Tallaje,Descripcion,Origen,ActualizadoPor) VALUES(?,?,?,?,?,?,?)',[$code,$r['prenda'],$r['talla'],$r['genero']?:'A',$r['descripcion'],'Referencia pendiente de revisión',$user]);$count++;}SqlServerLocal::setMeta($db,'almacen_importado',1);SqlServerLocal::setMeta($db,'revision_almacen',$this->revision()+1);SqlServerLocal::audit($db,'almacen','importar_referencia',$user,['cantidad'=>$count]);}SqlServerLocal::commit($db);return $count;}catch(Throwable $e){SqlServerLocal::rollback($db);throw $e;}
    }
    public function save(array $input,int $revision,string $user,bool $deactivate=false): void
    {
        $db=$this->sql;SqlServerLocal::begin($db);
        try{
            if($revision!==$this->revision())throw new UnexpectedValueException('Las equivalencias cambiaron. Actualiza la lista.');$id=(int)($input['id']??0);$old=null;foreach($this->all(true) as $r)if($r['id']===$id)$old=$r;if($id&&!$old)throw new DomainException('Equivalencia no encontrada.');
            if($deactivate){if(!$id)throw new DomainException('Selecciona una equivalencia.');SqlServerLocal::run($db,'UPDATE gh.SkuAlmacen SET Activa=0,ActualizadoPor=?,ActualizadoEn=SYSUTCDATETIME() WHERE SkuId=?',[$user,$id]);}
            else{
                $code=trim((string)($input['codigo_bodega']??''));$item=(string)($input['prenda']??'');$size=trim((string)($input['talla']??''));$gender=(string)($input['genero']??'');$description=trim((string)($input['descripcion']??''));$verified=($input['validada']??false)===true;
                if($code===''||strlen($code)>80||preg_match('/[\x00-\x1f]/',$code)||strlen($description)>500)throw new DomainException('Revisa el código y descripción de almacén.');
                if(!isset(PeriodoRules::CATALOG[$item])||in_array($item,['camisa_oxford','camisa_polo'],true))throw new DomainException('Selecciona una prenda del catálogo activo.');$g=PeriodoRules::CATALOG[$item][1];$sizes=$g===1?['XS','S','M','L','XL','XXL','XXXL']:array_map('strval',$g===2?range(4,46,2):range(34,45));if(!in_array($size,$sizes,true)||!in_array($gender,['','M','F'],true))throw new DomainException('Revisa la talla y tallaje.');
                if(SqlServerLocal::scalar($db,'SELECT COUNT(*) FROM gh.SkuAlmacen WHERE CodigoAlmacen=? AND SkuId<>?',[$code,$id]))throw new DomainException('Ese código ya existe, incluso si está desactivado.');
                if($id)SqlServerLocal::run($db,'UPDATE gh.SkuAlmacen SET CodigoAlmacen=?,PrendaCodigo=?,Talla=?,Tallaje=?,Descripcion=?,Verificada=?,Activa=1,ActualizadoPor=?,ActualizadoEn=SYSUTCDATETIME() WHERE SkuId=?',[$code,$item,$size,$gender?:'A',$description,(int)$verified,$user,$id]);
                else $id=SqlServerLocal::id($db,'INSERT gh.SkuAlmacen(CodigoAlmacen,PrendaCodigo,Talla,Tallaje,Descripcion,Verificada,Origen,ActualizadoPor) OUTPUT INSERTED.SkuId VALUES(?,?,?,?,?,?,?,?)',[$code,$item,$size,$gender?:'A',$description,(int)$verified,'Registro local',$user]);
            }
            SqlServerLocal::audit($db,'almacen',$deactivate?'desactivar':'guardar',$user,['antes'=>$old,'id'=>$id]);SqlServerLocal::setMeta($db,'revision_almacen',$revision+1);SqlServerLocal::commit($db);
        }catch(Throwable $e){SqlServerLocal::rollback($db);throw $e;}
    }
    public function snapshot(array $data,string $user): string {$token=bin2hex(random_bytes(20));SqlServerLocal::run($this->sql,'INSERT gh.InformeSnapshot(AnioEntrega,MesEntrega,Tipo,Usuario,Datos,Token) VALUES(?,?,?,?,?,?)',[$data['anio'],$data['mes'],'cruce',$user,SqlServerLocal::json($data),$token]);return $token;}
    public function report(string $token,string $user): array {if(!preg_match('/^[a-f0-9]{40}$/D',$token))throw new DomainException('Informe inválido.');$value=SqlServerLocal::scalar($this->sql,'SELECT Datos FROM gh.InformeSnapshot WHERE Token=? AND Usuario=?',[$token,$user]);if($value===false)throw new DomainException('Informe no encontrado.');return json_decode($value,true,64,JSON_THROW_ON_ERROR);}
}
