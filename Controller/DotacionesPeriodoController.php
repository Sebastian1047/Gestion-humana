<?php
declare(strict_types=1);
require_once __DIR__ . '/../Config/demo.php';
require_once __DIR__ . '/../Config/gestionhumana.php';
require_once __DIR__ . '/DotacionesPruebaRepository.php';
require_once __DIR__ . '/InduccionRepository.php';
demoSession();
if (GESTION_HUMANA_API_BASE_URL !== '') demoJson(['error' => 'Este controlador solo está disponible en la copia local de pruebas.'], 403);
$_SESSION['dotaciones_csrf'] ??= bin2hex(random_bytes(32));
try {
    $repo = new DotacionesPruebaRepository();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $state = $repo->state(); $state['induccion'] = (object)(new InduccionRepository())->defaults(); $state['records'] = (object)$state['records']; $state['preparadas'] = (object)$state['preparadas']; $state['vigentes'] = (object)$state['vigentes']; $state['csrf'] = $_SESSION['dotaciones_csrf']; demoJson($state);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') demoJson(['error' => 'Método no permitido.'], 405);
    if (!hash_equals($_SESSION['dotaciones_csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) demoJson(['error' => 'La sesión venció. Actualiza la página.'], 403);
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 1200000) demoJson(['error' => 'Solicitud demasiado grande.'], 413);
    $body = json_decode(file_get_contents('php://input'), true, 64, JSON_THROW_ON_ERROR);
    if (!is_array($body) || !is_int($body['revision'] ?? null)) throw new DomainException('Solicitud inválida.');
    $user=(string)($_SESSION['user']['nombre'] ?? 'Usuario local');
    if (($body['action'] ?? '') === 'commit' && is_array($body['move'] ?? null)) {
        $state=$repo->commit($body['move'],$body['revision'],$user);
    } elseif (($body['action'] ?? '') === 'prepare_next') {
        $state=$repo->prepareNext($body,$body['revision'],$user);
    } else throw new DomainException('Las entregas registradas no se pueden editar, reemplazar ni eliminar. Las tallas de la próxima entrega se guardan por separado.');
    $state['records'] = (object)$state['records']; $state['preparadas'] = (object)$state['preparadas']; $state['vigentes'] = (object)$state['vigentes']; demoJson($state);
} catch (UnexpectedValueException $e) { demoJson(['error' => $e->getMessage(), 'conflict' => true], 409); }
catch (DomainException | JsonException $e) { demoJson(['error' => $e->getMessage()], 422); }
catch (Throwable $e) { error_log('Dotaciones BD local: ' . $e->getMessage()); demoJson(['error' => $e instanceof RuntimeException && !$e instanceof PDOException ? $e->getMessage() : 'No fue posible guardar el registro en la base local.'], 500); }
