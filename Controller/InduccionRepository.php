<?php
declare(strict_types=1);
require_once __DIR__ . '/PeriodoRules.php';

/** Almacén de inducción aislado: no crea empleados ni movimientos de dotación. */
final class InduccionRepository
{
    private PDO $db;
    public function __construct(?string $file = null)
    {
        $file ??= getenv('GH_INDUCCION_TEST_DB') ?: dirname(__DIR__, 2) . '/GestorDocumentosJN_DATOS_PRUEBA/induccion.sqlite';
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) throw new RuntimeException('Inicia con INICIAR_DEMO.bat para habilitar la base local.');
        $this->db = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $this->db->exec('PRAGMA busy_timeout=10000; PRAGMA foreign_keys=ON;');
        $this->db->exec("CREATE TABLE IF NOT EXISTS inducciones(id INTEGER PRIMARY KEY, tipo TEXT NOT NULL, documento TEXT NOT NULL, nombre TEXT NOT NULL, fecha TEXT NOT NULL, genero TEXT NOT NULL, prendas TEXT NOT NULL, estado TEXT NOT NULL DEFAULT 'pendiente', codigo TEXT UNIQUE, revision INTEGER NOT NULL DEFAULT 1, creado_por TEXT NOT NULL, creado_en TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, actualizado_por TEXT NOT NULL, UNIQUE(tipo,documento));
CREATE TABLE IF NOT EXISTS induccion_auditoria(id INTEGER PRIMARY KEY, registro_id INTEGER NOT NULL REFERENCES inducciones(id), accion TEXT NOT NULL, usuario TEXT NOT NULL, fecha TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, datos TEXT NOT NULL);");
    }
    public static function document(string $value): string
    {
        $value = strtoupper(trim($value));
        // No borrar signos: evita confundir documentos distintos al normalizarlos.
        if (!preg_match('/^[A-Z0-9][A-Z0-9.-]{2,39}$/D', $value)) throw new DomainException('Documento inválido: utiliza entre 3 y 40 caracteres, sin espacios.');
        return $value;
    }
    public function all(): array { return $this->db->query('SELECT * FROM inducciones ORDER BY id DESC')->fetchAll(); }
    private function audit(int $id, string $action, string $user, array $data): void
    {
        $q=$this->db->prepare('INSERT INTO induccion_auditoria(registro_id,accion,usuario,datos) VALUES(?,?,?,?)');
        $q->execute([$id,$action,$user,json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    }
    private function get(int $id): array
    {
        $q=$this->db->prepare('SELECT * FROM inducciones WHERE id=?');$q->execute([$id]);
        $r=$q->fetch();if(!$r)throw new DomainException('Registro no encontrado.');return $r;
    }
    public function save(array $input, string $user, array $records): void
    {
        $type=(string)($input['tipo']??'');$doc=self::document((string)($input['documento']??''));
        $name=trim((string)($input['nombre']??''));$gender=$input['genero']??'';$date=(string)($input['fecha']??'');
        if(!in_array($type,['CC','CE','TI','PAS','PEP','PPT'],true)||strlen($name)<3||strlen($name)>180||!in_array($gender,['M','F'],true))throw new DomainException('Revisa tipo de documento, nombre y género.');
        PeriodoRules::date($date);
        $items=$input['prendas']??[];$groups=[];$clean=[];
        if(!is_array($items)||!array_is_list($items)||count($items)!==3)throw new DomainException('Selecciona una prenda y talla de cada uno de los tres grupos.');
        foreach($items as $a){
            $id=$a['id']??'';$size=$a['talla']??'';
            if(!is_string($id)||!isset(PeriodoRules::CATALOG[$id])||in_array($id,['camisa_oxford','camisa_polo'],true))throw new DomainException('Prenda no disponible.');
            $g=PeriodoRules::CATALOG[$id][1];
            $sizes=$g===1?['XS','S','M','L','XL','XXL','XXXL']:array_map('strval',$g===2?range(4,46,2):range(34,45));
            if(isset($groups[$g])||!in_array($size,$sizes,true)||!in_array($a['genero']??'',['M','F'],true))throw new DomainException('Revisa las prendas, tallas y género de cada grupo.');
            $groups[$g]=true;$clean[]=['id'=>$id,'talla'=>$size,'genero'=>$a['genero']];
        }
        $this->db->exec('BEGIN IMMEDIATE');
        try{
            $id=(int)($input['id']??0);
            if($id){
                $r=$this->get($id);
                if((int)$r['revision']!==(int)($input['revision']??0))throw new DomainException('El registro cambió. Actualiza la lista.');
                if($r['estado']==='no_vinculado')throw new DomainException('Este registro fue marcado como no vinculado.');
                if($r['codigo']){
                    if($r['tipo']!==$type||$r['documento']!==$doc)throw new DomainException('No se puede cambiar el documento de una persona ya vinculada.');
                    foreach($records as $record)if($record['codigo']===$r['codigo']&&!empty($record['movimientos']))throw new DomainException('Ya tiene entregas o adelantos. Ajusta las tallas en la próxima entrega.');
                }
                $q=$this->db->prepare('UPDATE inducciones SET tipo=?,documento=?,nombre=?,fecha=?,genero=?,prendas=?,revision=revision+1,actualizado_por=? WHERE id=?');
                $q->execute([$type,$doc,$name,$date,$gender,json_encode($clean),$user,$id]);
            }else{
                $q=$this->db->prepare('INSERT INTO inducciones(tipo,documento,nombre,fecha,genero,prendas,creado_por,actualizado_por) VALUES(?,?,?,?,?,?,?,?)');
                $q->execute([$type,$doc,$name,$date,$gender,json_encode($clean),$user,$user]);$id=(int)$this->db->lastInsertId();
            }
            $this->audit($id,'guardar',$user,$this->get($id));$this->db->exec('COMMIT');
        }catch(Throwable $e){$this->db->exec('ROLLBACK');if($e instanceof PDOException && str_contains($e->getMessage(),'UNIQUE'))throw new DomainException('Ya existe un registro con ese tipo y número de documento.');throw $e;}
    }
    public function candidates(array $r, array $employees): array
    {
        return array_values(array_filter($employees,static function($p)use($r){
            try{return self::document((string)($p['docId']??''))===$r['documento'];}catch(DomainException $e){return false;}
        }));
    }
    public function reconcile(array $employees, string $user, ?int $manualId=null, int $revision=0): int
    {
        $count=0;$this->db->exec('BEGIN IMMEDIATE');
        try{
            foreach($this->all() as $r){
                if($r['estado']!=='pendiente'||($manualId!==null&&(int)$r['id']!==$manualId))continue;
                if($manualId!==null&&(int)$r['revision']!==$revision)throw new DomainException('El registro cambió. Actualiza la lista.');
                $matches=$this->candidates($r,$employees);
                // Incluso con confirmación manual, no decidir ante documentos duplicados.
                if(count($matches)!==1){if($manualId!==null)throw new DomainException('No existe una coincidencia única por documento.');continue;}
                $p=$matches[0];$type=strtoupper(trim((string)($p['tipo_documento']??$p['tipoDocumento']??'')));
                if($type!==$r['tipo'] && !($type===''&&$manualId!==null))continue;
                $q=$this->db->prepare('SELECT id FROM inducciones WHERE codigo=?');$q->execute([$p['codigo']]);
                if($q->fetchColumn()){if($manualId!==null)throw new DomainException('El colaborador ya tiene otro registro vinculado.');continue;}
                $q=$this->db->prepare("UPDATE inducciones SET estado='vinculado',codigo=?,revision=revision+1,actualizado_por=? WHERE id=?");$q->execute([$p['codigo'],$user,$r['id']]);
                $this->audit((int)$r['id'],$manualId===null?'vincular_automatico':'vincular_confirmado',$user,['codigo'=>$p['codigo'],'tipo_fuente'=>$type]);$count++;
            }
            if($manualId!==null&&$count===0)throw new DomainException('No se pudo vincular: revisa el estado y el tipo de documento.');
            $this->db->exec('COMMIT');return $count;
        }catch(Throwable $e){$this->db->exec('ROLLBACK');throw $e;}
    }
    public function dismiss(int $id,int $revision,string $user): void
    {
        $this->db->exec('BEGIN IMMEDIATE');try{
            $r=$this->get($id);if($r['estado']!=='pendiente'||(int)$r['revision']!==$revision)throw new DomainException('Solo se pueden marcar registros pendientes sin cambios.');
            $q=$this->db->prepare("UPDATE inducciones SET estado='no_vinculado',revision=revision+1,actualizado_por=? WHERE id=?");$q->execute([$user,$id]);
            $this->audit($id,'no_se_vinculo',$user,[]);$this->db->exec('COMMIT');
        }catch(Throwable $e){$this->db->exec('ROLLBACK');throw $e;}
    }
    public function defaults(): array
    {
        $result=[];foreach($this->all() as $r)if($r['estado']==='vinculado')$result[$r['codigo']]=['genero'=>$r['genero'],'fecha'=>$r['fecha'],'prendas'=>json_decode($r['prendas'],true)];return $result;
    }
}
