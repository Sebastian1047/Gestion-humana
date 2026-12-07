<?php
declare(strict_types=1);
/** Conexión exclusivamente al LocalDB autorizado, sin credenciales de producción. */
final class SqlServerLocal
{
    private static array $nested=[];
    public static function enabled(): bool
    {
        if(getenv('GH_STORAGE')==='sqlite')return false;
        if(getenv('GH_STORAGE')==='sqlserver')return true;
        $file=dirname(__DIR__).'/Config/storage.local.php';
        return is_file($file)&&((require $file)['driver']??'')==='sqlserver';
    }
    public static function connect(): PDO
    {
        if(!in_array('sqlsrv',PDO::getAvailableDrivers(),true))throw new RuntimeException('Inicia esta copia con CONECTAR_APLICACION_SQLSERVER para cargar el controlador Microsoft PDO_SQLSRV.');
        $dsn='sqlsrv:Server=(localdb)\\GH_Dotaciones_Local;Database=GH_Dotaciones_Desarrollo;TrustServerCertificate=1';
        $db=new PDO($dsn,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::SQLSRV_ATTR_ENCODING=>PDO::SQLSRV_ENCODING_UTF8]);
        $db->exec('SET NOCOUNT ON; SET XACT_ABORT ON; SET QUOTED_IDENTIFIER ON; SET ANSI_NULLS ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET ARITHABORT ON; SET CONCAT_NULL_YIELDS_NULL ON; SET NUMERIC_ROUNDABORT OFF;');
        if(self::scalar($db,"SELECT COUNT(*) FROM sys.extended_properties WHERE class=0 AND name=N'GH_Entorno' AND CONVERT(nvarchar(100),value)=N'LOCAL_DESARROLLO_DOTACIONES'")!=1)throw new RuntimeException('La conexión no corresponde a la base local autorizada.');
        return $db;
    }
    public static function driverPath(): string {return dirname(__DIR__,2).'/GestorDocumentosJN_DATOS_PRUEBA/driver_sqlserver/php_pdo_sqlsrv-v5.13.3-8.3-nts-vs16-x86_64.dll';}
    public static function rows(PDO $db,string $sql,array $values=[]): array {$s=$db->prepare($sql);$s->execute($values);$r=$s->fetchAll();$s->closeCursor();return $r;}
    public static function scalar(PDO $db,string $sql,array $values=[]){$s=$db->prepare($sql);$s->execute($values);$v=$s->fetchColumn();$s->closeCursor();return $v;}
    public static function run(PDO $db,string $sql,array $values=[]): void {$s=$db->prepare($sql);$s->execute($values);$s->closeCursor();}
    public static function id(PDO $db,string $sql,array $values=[]): int {return (int)self::scalar($db,$sql,$values);}
    public static function begin(PDO $db): void { $id=spl_object_id($db);if($db->inTransaction()){self::$nested[$id]=(self::$nested[$id]??0)+1;return;}$db->beginTransaction();self::$nested[$id]=0;$db->exec("DECLARE @r int; EXEC @r=sys.sp_getapplock @Resource=N'gh.local.app',@LockMode='Exclusive',@LockOwner='Transaction',@LockTimeout=10000; IF @r<0 THROW 51001,N'No se pudo bloquear el registro. Inténtalo de nuevo.',1;");}
    public static function commit(PDO $db): void {$id=spl_object_id($db);if((self::$nested[$id]??0)>0){self::$nested[$id]--;return;}$db->commit();unset(self::$nested[$id]);}
    public static function rollback(PDO $db): void {try{if($db->inTransaction())$db->rollBack();}catch(PDOException $e){/* XACT_ABORT puede haber revertido ya en el servidor. */}unset(self::$nested[spl_object_id($db)]);}
    public static function meta(PDO $db,string $key,$default='0'){ $v=self::scalar($db,'SELECT Valor FROM gh.EstadoAplicacion WHERE Clave=?',[$key]);return $v===false?$default:$v;}
    public static function setMeta(PDO $db,string $key,$value): void {self::run($db,'UPDATE gh.EstadoAplicacion SET Valor=? WHERE Clave=?; IF @@ROWCOUNT=0 INSERT gh.EstadoAplicacion(Clave,Valor) VALUES(?,?);',[(string)$value,$key,$key,(string)$value]);}
    public static function personId(PDO $db,string $code): int {$rows=self::rows($db,"SELECT PersonaId FROM gh.Persona WHERE Sede='JN' AND CodigoOrigen=?",[$code]);if(count($rows)!==1)throw new DomainException('No existe una persona única para este código.');return (int)$rows[0]['PersonaId'];}
    public static function json($v): string {return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
    public static function audit(PDO $db,string $domain,string $action,string $user,$data): void {self::run($db,'INSERT gh.Auditoria(Usuario,Accion,Entidad,Despues) VALUES(?,?,?,?)',[$user,$action,$domain,self::json($data)]);}
    public static function signature(PDO $db,int $mid,string $role,?string $value): void
    {
        if($value===null||$value==='')return;
        if(preg_match('~^data:image/(png|jpeg);base64,(.+)$~s',$value,$m)){
            $bytes=base64_decode($m[2],true);if($bytes===false)throw new DomainException('Firma inválida.');
            self::run($db,'INSERT gh.Firma(MovimientoId,Rol,Contenido,HashSha256,ValorOriginal) VALUES(?,?,CONVERT(varbinary(max),?,2),CONVERT(binary(32),?,2),?)',[$mid,$role,bin2hex($bytes),hash('sha256',$bytes),$value]);
        }else self::run($db,'INSERT gh.Firma(MovimientoId,Rol,Ruta,ValorOriginal) VALUES(?,?,?,?)',[$mid,$role,$value,$value]);
    }
    public static function ensure(PDO $db): void
    {
        foreach([
            "IF OBJECT_ID('gh.EstadoAplicacion','U') IS NULL CREATE TABLE gh.EstadoAplicacion(Clave varchar(60) PRIMARY KEY,Valor nvarchar(max) NOT NULL)",
            "IF COL_LENGTH('gh.Movimiento','UidCliente') IS NULL ALTER TABLE gh.Movimiento ADD UidCliente varchar(80) NULL",
            "IF COL_LENGTH('gh.Movimiento','Genero') IS NULL ALTER TABLE gh.Movimiento ADD Genero char(1) NULL",
            "IF COL_LENGTH('gh.Movimiento','Carnet') IS NULL ALTER TABLE gh.Movimiento ADD Carnet bit NOT NULL CONSTRAINT DF_Movimiento_Carnet DEFAULT 0",
            "IF COL_LENGTH('gh.Movimiento','ModalidadOriginal') IS NULL ALTER TABLE gh.Movimiento ADD ModalidadOriginal varchar(8) NULL",
            "IF COL_LENGTH('gh.Firma','ValorOriginal') IS NULL ALTER TABLE gh.Firma ADD ValorOriginal nvarchar(max) NULL",
            "IF COL_LENGTH('gh.Induccion','RevisionNumero') IS NULL ALTER TABLE gh.Induccion ADD RevisionNumero bigint NOT NULL CONSTRAINT DF_Induccion_Revision DEFAULT 1",
            "IF COL_LENGTH('gh.Induccion','ActualizadoPor') IS NULL ALTER TABLE gh.Induccion ADD ActualizadoPor nvarchar(128) NULL",
            "IF COL_LENGTH('gh.TallaPreparada','OrigenAnio') IS NULL ALTER TABLE gh.TallaPreparada ADD OrigenAnio int NULL,OrigenPeriodo int NULL",
            "IF COL_LENGTH('gh.SkuAlmacen','Origen') IS NULL ALTER TABLE gh.SkuAlmacen ADD Origen nvarchar(200) NULL,ActualizadoPor nvarchar(128) NULL,ActualizadoEn datetime2(3) NOT NULL CONSTRAINT DF_Sku_Actualizado DEFAULT SYSUTCDATETIME()",
            "IF EXISTS(SELECT 1 FROM sys.columns WHERE object_id=OBJECT_ID('gh.SkuAlmacen') AND name='Talla' AND (TYPE_NAME(user_type_id)<>'nvarchar' OR max_length<160)) ALTER TABLE gh.SkuAlmacen ALTER COLUMN Talla nvarchar(80) NOT NULL",
            "IF COL_LENGTH('gh.InformeSnapshot','Token') IS NULL ALTER TABLE gh.InformeSnapshot ADD Token varchar(40) NULL",
            "IF OBJECT_ID('gh.HistoricoCompatible','U') IS NULL CREATE TABLE gh.HistoricoCompatible(Id bigint PRIMARY KEY,Codigo varchar(40) NOT NULL,Datos nvarchar(max) NOT NULL CHECK(ISJSON(Datos)=1))",
            "IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID('gh.Movimiento') AND name='UX_Movimiento_UidCliente') CREATE UNIQUE INDEX UX_Movimiento_UidCliente ON gh.Movimiento(UidCliente) WHERE UidCliente IS NOT NULL",
            "IF NOT EXISTS(SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID('gh.InformeSnapshot') AND name='UX_Informe_Token') CREATE UNIQUE INDEX UX_Informe_Token ON gh.InformeSnapshot(Token) WHERE Token IS NOT NULL",
        ] as $sql)$db->exec($sql);
    }
}
