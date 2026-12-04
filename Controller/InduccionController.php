<?php
declare(strict_types=1);
require_once __DIR__.'/../Config/demo.php';
require_once __DIR__.'/../Config/gestionhumana.php';
require_once __DIR__.'/DotacionesPruebaRepository.php';
require_once __DIR__.'/InduccionRepository.php';
demoSession();
if(GESTION_HUMANA_API_BASE_URL!=='')demoJson(['error'=>'Disponible únicamente en la copia local.'],403);
$_SESSION['induccion_csrf']??=bin2hex(random_bytes(32));
try{
    $official=new DotacionesPruebaRepository();$people=$official->employees();$repo=new InduccionRepository();
    if($_SERVER['REQUEST_METHOD']==='GET'){
        if(($_GET['action']??'')==='defaults')demoJson(['defaults'=>(object)$repo->defaults()]);
    }elseif($_SERVER['REQUEST_METHOD']==='POST'){
        if(!hash_equals($_SESSION['induccion_csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']??''))demoJson(['error'=>'La sesión cambió. Actualiza la página.'],403);
        if((int)($_SERVER['CONTENT_LENGTH']??0)>20000)throw new DomainException('Solicitud demasiado grande.');
        $b=json_decode(file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR);if(!is_array($b))throw new DomainException('Solicitud inválida.');
        $user=(string)($_SESSION['user']['nombre']??'Usuario local');
        switch($b['action']??''){
            case 'save':$repo->save($b,$user,$official->state()['records']);$message='Tallas guardadas. No se ha registrado ninguna entrega.';break;
            case 'reconcile':$n=$repo->reconcile($people,$user);$message="$n registro(s) vinculados. Revisa los casos pendientes.";break;
            case 'link':
                if(($b['confirmar_tipo']??false)!==true)throw new DomainException('Confirma el tipo de documento.');
                $repo->reconcile($people,$user,(int)($b['id']??0),(int)($b['revision']??0));$message='Tallas vinculadas al colaborador.';break;
            case 'dismiss':$repo->dismiss((int)($b['id']??0),(int)($b['revision']??0),$user);$message='Registro conservado como no vinculado.';break;
            default:throw new DomainException('Acción inválida.');
        }
    }else demoJson(['error'=>'Método no permitido.'],405);
    $rows=$repo->all();foreach($rows as &$r){
        $r['prendas']=json_decode($r['prendas'],true);$matches=$repo->candidates($r,$people);
        $r['coincidencias']=count($matches);$r['candidato']=null;
        if($r['estado']==='pendiente'&&count($matches)===1){
            $p=$matches[0];$type=strtoupper(trim((string)($p['tipo_documento']??$p['tipoDocumento']??'')));
            $r['candidato']=['codigo'=>$p['codigo'],'nombre'=>$p['nombre_empleado']??$p['nombre'],'tipo'=>$type,'confirmable'=>$type===''];
        }
    }unset($r);
    demoJson(['rows'=>$rows,'csrf'=>$_SESSION['induccion_csrf'],'message'=>$message??'']);
}catch(DomainException|JsonException $e){demoJson(['error'=>$e->getMessage()],422);}
catch(Throwable $e){error_log('Inducción local: '.$e->getMessage());demoJson(['error'=>'No fue posible consultar o guardar las tallas de inducción. Verifica el inicio de la base local.'],500);}
