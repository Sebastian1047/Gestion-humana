<?php
declare(strict_types=1);
require_once __DIR__.'/../Config/almacen.php';
require_once __DIR__.'/PeriodoRules.php';
final class AlmacenRepository {
    private PDO $db;
    public function __construct(?string $file=null) {
        $usingDefault = $file === null;
        $file??=getenv('GH_ALMACEN_TEST_DB')?:almacenDir().'/almacen.sqlite';
        if(!is_dir(dirname($file)))mkdir(dirname($file),0700,true);
        $this->db=new PDO('sqlite:'.$file,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $this->db->exec("PRAGMA busy_timeout=10000; CREATE TABLE IF NOT EXISTS meta(id INTEGER PRIMARY KEY CHECK(id=1),revision INTEGER NOT NULL); INSERT OR IGNORE INTO meta VALUES(1,0);
CREATE TABLE IF NOT EXISTS equivalencias(id INTEGER PRIMARY KEY AUTOINCREMENT,codigo_bodega TEXT NOT NULL COLLATE NOCASE UNIQUE,prenda TEXT NOT NULL,talla TEXT NOT NULL,genero TEXT NOT NULL,descripcion TEXT NOT NULL,validada INTEGER NOT NULL DEFAULT 0,activa INTEGER NOT NULL DEFAULT 1,origen TEXT NOT NULL,actualizado_por TEXT NOT NULL,actualizado_en TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS auditoria(id INTEGER PRIMARY KEY,fecha TEXT DEFAULT CURRENT_TIMESTAMP,usuario TEXT NOT NULL,accion TEXT NOT NULL,datos TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS informes(token TEXT PRIMARY KEY,usuario TEXT NOT NULL,fecha TEXT DEFAULT CURRENT_TIMESTAMP,datos TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS importacion(id INTEGER PRIMARY KEY CHECK(id=1));");
        // Catálogo de referencia de Codex: se importa una sola vez, sin alterar registros existentes.
        $reference = __DIR__ . "/../data/equivalencias_js_referencia.json";
        if ($usingDefault && is_file($reference)) $this->importReference($reference, "CATALOGO_DEMO");
    }
    public function revision(): int {return (int)$this->db->query('SELECT revision FROM meta WHERE id=1')->fetchColumn();}
    public function all(bool $includeInactive=false): array {return $this->db->query('SELECT * FROM equivalencias '.($includeInactive?'':'WHERE activa=1 ').'ORDER BY codigo_bodega')->fetchAll();}
    public function importReference(string $path,string $user): int {
        if($this->db->query('SELECT COUNT(*) FROM importacion')->fetchColumn())return 0;
        $rows=json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);if(!is_array($rows))throw new DomainException('Catálogo de referencia inválido.');
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            if($this->db->query('SELECT COUNT(*) FROM importacion')->fetchColumn()){$this->db->exec('COMMIT');return 0;}
            $n=0;$q=$this->db->prepare('INSERT OR IGNORE INTO equivalencias(codigo_bodega,prenda,talla,genero,descripcion,validada,origen,actualizado_por) VALUES(?,?,?,?,?,0,?,?)');
            foreach($rows as $r){$code=trim((string)($r['codigo_bodega']??''));if($code==='')continue;$q->execute([$code,(string)($r['prenda']??''),(string)($r['talla']??''),(string)($r['genero']??''),(string)($r['descripcion']??''),'Referencia JS pendiente de revisión',$user]);$n+=$q->rowCount();}
            $this->db->exec('INSERT INTO importacion VALUES(1); UPDATE meta SET revision=revision+1 WHERE id=1');$this->audit($user,'importar_referencia',['cantidad'=>$n]);$this->db->exec('COMMIT');return $n;
        }catch(Throwable $e){$this->db->exec('ROLLBACK');throw $e;}
    }
    private function audit(string $user,string $action,array $data): void {$q=$this->db->prepare('INSERT INTO auditoria(usuario,accion,datos) VALUES(?,?,?)');$q->execute([$user,$action,json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);}
    public function save(array $input,int $revision,string $user,bool $deactivate=false): void {
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            if($revision!==$this->revision())throw new UnexpectedValueException('Las equivalencias cambiaron. Actualiza la lista antes de guardar.');
            $id=(int)($input['id']??0);$old=null;
            if($id){$q=$this->db->prepare('SELECT * FROM equivalencias WHERE id=?');$q->execute([$id]);$old=$q->fetch();if(!$old)throw new DomainException('Equivalencia no encontrada.');}
            if($deactivate){if(!$id)throw new DomainException('Selecciona una equivalencia.');$q=$this->db->prepare('UPDATE equivalencias SET activa=0,actualizado_por=?,actualizado_en=CURRENT_TIMESTAMP WHERE id=?');$q->execute([$user,$id]);}
            else {
                $code=trim((string)($input['codigo_bodega']??''));$item=(string)($input['prenda']??'');$size=trim((string)($input['talla']??''));$gender=(string)($input['genero']??'');$desc=trim((string)($input['descripcion']??''));$verified=($input['validada']??false)===true;
                if($code===''||strlen($code)>80||preg_match('/[\x00-\x1f]/',$code)||strlen($desc)>500)throw new DomainException('Revisa el código y la descripción de almacén.');
                if(!isset(PeriodoRules::CATALOG[$item])||in_array($item,['camisa_oxford','camisa_polo'],true))throw new DomainException('Selecciona una prenda del catálogo activo.');
                $group=PeriodoRules::CATALOG[$item][1];$sizes=$group===1?['XS','S','M','L','XL','XXL','XXXL']:array_map('strval',$group===2?range(4,46,2):range(34,45));
                if(!in_array($size,$sizes,true)||!in_array($gender,['','M','F'],true))throw new DomainException('Revisa la talla y el tallaje.');
                $q=$this->db->prepare('SELECT id FROM equivalencias WHERE codigo_bodega=? AND id<>?');$q->execute([$code,$id]);if($q->fetch())throw new DomainException('Ese código ya existe, incluso si está desactivado. Revisa la equivalencia original.');
                if($id){$q=$this->db->prepare('UPDATE equivalencias SET codigo_bodega=?,prenda=?,talla=?,genero=?,descripcion=?,validada=?,activa=1,actualizado_por=?,actualizado_en=CURRENT_TIMESTAMP WHERE id=?');$q->execute([$code,$item,$size,$gender,$desc,(int)$verified,$user,$id]);}
                else {$q=$this->db->prepare('INSERT INTO equivalencias(codigo_bodega,prenda,talla,genero,descripcion,validada,origen,actualizado_por) VALUES(?,?,?,?,?,?,?,?)');$q->execute([$code,$item,$size,$gender,$desc,(int)$verified,'Registro local',$user]);$id=(int)$this->db->lastInsertId();}
            }
            $q=$this->db->prepare('SELECT * FROM equivalencias WHERE id=?');$q->execute([$id]);$this->audit($user,$deactivate?'desactivar':'guardar',['antes'=>$old,'despues'=>$q->fetch()]);$this->db->exec('UPDATE meta SET revision=revision+1 WHERE id=1; COMMIT');
        }catch(Throwable $e){$this->db->exec('ROLLBACK');throw $e;}
    }
    public function snapshot(array $data,string $user): string {$token=bin2hex(random_bytes(20));$q=$this->db->prepare('INSERT INTO informes(token,usuario,datos) VALUES(?,?,?)');$q->execute([$token,$user,json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);return $token;}
    public function report(string $token,string $user): array {if(!preg_match('/^[a-f0-9]{40}$/D',$token))throw new DomainException('Informe inválido.');$q=$this->db->prepare('SELECT datos FROM informes WHERE token=? AND usuario=?');$q->execute([$token,$user]);$json=$q->fetchColumn();if($json===false)throw new DomainException('Informe no encontrado.');return json_decode($json,true,64,JSON_THROW_ON_ERROR);}
}
