<?php
declare(strict_types=1);
require_once __DIR__.'/../Config/almacen.php';require_once __DIR__.'/AlmacenRepository.php';require_once __DIR__.'/AlmacenNecesidades.php';require_once __DIR__.'/AlmacenExcel.php';require_once __DIR__.'/DotacionesPruebaRepository.php';require_once __DIR__.'/InduccionRepository.php';
demoSession();
try {
    $store=new AlmacenRepository();$action=$_GET['action']??'necesidades';
    if($_SERVER['REQUEST_METHOD']==='GET'&&in_array($action,['excel','pdf'],true)&&isset($_GET['token'])){$data=$store->report((string)$_GET['token'],almacenUser());if($action==='excel')AlmacenExcel::download($data);else AlmacenExcel::pdf($data);exit;}
    $year=filter_var($_POST['anio']??$_GET['anio']??null,FILTER_VALIDATE_INT);$month=filter_var($_POST['mes']??$_GET['mes']??null,FILTER_VALIDATE_INT);
    if($year===false||$year===null||$month===false||$month===null)throw new DomainException('Selecciona año y entrega.');
    $repo=new DotacionesPruebaRepository();$state=$repo->state();$eqRevision=$store->revision();$data=AlmacenNecesidades::build($repo->employees(),$state,(new InduccionRepository())->defaults(),$store->all(),$year,$month);$data['revision_equivalencias']=$eqRevision;
    if($_SERVER['REQUEST_METHOD']==='GET'){
        if($action==='excel'){
            if((string)($_GET['revision_dotaciones']??'')!==(string)$state['revision']||(string)($_GET['revision_equivalencias']??'')!==(string)$eqRevision)throw new UnexpectedValueException('Los datos cambiaron. Consulta las necesidades antes de descargar.');
            AlmacenExcel::download($data);exit;
        }
        if($action!=='necesidades')demoJson(['error'=>'Acción no disponible.'],400);
        $data['csrf']=almacenCsrf();demoJson($data);
    }
    if($_SERVER['REQUEST_METHOD']!=='POST'||$action!=='comparar')demoJson(['error'=>'Método no permitido.'],405);
    almacenCheckCsrf();
    if((string)($_POST['revision_dotaciones']??'')!==(string)$state['revision']||(string)($_POST['revision_equivalencias']??'')!==(string)$eqRevision)throw new UnexpectedValueException('Las tallas, entregas o equivalencias cambiaron. Consulta las necesidades de nuevo.');
    $date=(string)($_POST['fecha_inventario']??'');if($date!=='')PeriodoRules::date($date);$file=$_FILES['archivo_existencias']??null;
    if(!$file||$file['error']!==UPLOAD_ERR_OK||$file['size']>8*1024*1024||!in_array(strtolower(pathinfo($file['name'],PATHINFO_EXTENSION)),['xlsx','xls','xlsm'],true))throw new DomainException('Selecciona un archivo Excel de inventario válido, de hasta 8 MB.');
    $sizes=$_FILES['archivo_tallas']??null;
    if(!$sizes||$sizes['error']!==UPLOAD_ERR_OK||$sizes['size']>8*1024*1024||!in_array(strtolower(pathinfo($sizes['name'],PATHINFO_EXTENSION)),['xlsx','xls','xlsm'],true))throw new DomainException('Selecciona el Excel de tallas descargado en el Paso 1, de hasta 8 MB.');
    AlmacenExcel::validateDemand($sizes['tmp_name'],$data);
    $inventory=AlmacenExcel::inventory($file['tmp_name'],trim((string)($_POST['hoja_inventario']??'')));$data=AlmacenNecesidades::compare($data,$inventory,$date);$data['hoja_inventario']=$inventory['hoja'];$data['archivo_inventario']=substr(basename($file['name']),0,150);
    $fresh=$repo->state();if($fresh['revision']!==$state['revision']||$store->revision()!==$eqRevision)throw new UnexpectedValueException('Los datos cambiaron durante el cálculo. Vuelve a consultar.');
    $data['token']=$store->snapshot($data,almacenUser());demoJson($data);
}catch(UnexpectedValueException $e){demoJson(['error'=>$e->getMessage()],409);}catch(DomainException $e){demoJson(['error'=>$e->getMessage()],422);}catch(Throwable $e){error_log('Almacén local: '.$e->getMessage());demoJson(['error'=>'No se pudo procesar el informe. Verifica el archivo y las extensiones del iniciador local.'],500);}
