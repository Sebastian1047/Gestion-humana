<?php
require_once __DIR__ . '/../Config/demo.php';
require_once __DIR__ . '/DotacionesPruebaRepository.php';
demoSession();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') demoJson(['error' => 'Este recurso es de consulta. Las entregas firmadas no se pueden modificar ni eliminar.'], 403);
try {
    $repo = new DotacionesPruebaRepository();
    $year = ($_GET['anio'] ?? '') === '' ? null : filter_var($_GET['anio'], FILTER_VALIDATE_INT);
    $month = ($_GET['entrega'] ?? '') === '' ? null : filter_var($_GET['entrega'], FILTER_VALIDATE_INT);
    if (($year !== null && ($year === false || $year < 2020 || $year > 2099)) || ($month !== null && !in_array($month, [4, 8, 12], true))) demoJson(['error' => 'Selecciona un año y una entrega válidos.'], 400);
    $from = ($_GET['fechaInicio'] ?? '') ?: null; $to = ($_GET['fechaFin'] ?? '') ?: null;
    if ($from !== null || $to !== null) {
        foreach ([$from, $to] as $date) {
            $parsed = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
            if (!$parsed || $parsed->format('Y-m-d') !== $date) demoJson(['error' => 'Selecciona ambas fechas válidas.'], 400);
        }
        if ($from > $to) demoJson(['error' => 'La fecha inicial no puede superar la final.'], 400);
    }
    switch ($_GET['action'] ?? '') {
        case 'anios_entrega': demoJson($repo->deliveryYears());
        case 'buscar_empleado': demoJson($repo->employees(trim($_GET['q'] ?? '')));
        case 'listar_personas': demoJson($repo->listing(trim($_GET['q'] ?? ''), $from, $to, $year, $month));
        case 'listar_por_fecha':
            if ($from === null || $to === null) demoJson(['error' => 'Selecciona ambas fechas.'], 400);
            demoJson($repo->listing('', $from, $to, $year, $month));
        case 'listar_por_persona': demoJson($repo->filteredHistory($_GET['codigo'] ?? '', $year, $month, $from, $to));
        case 'obtener':
            $r = $repo->historic(intval($_GET['id'] ?? 0));
            demoJson($r ?? ['error' => 'Registro no encontrado.'], $r ? 200 : 404);
        default: demoJson(['error' => 'Acción no disponible.'], 400);
    }
} catch (Throwable $e) {
    error_log('Dotaciones local: ' . $e->getMessage());
    demoJson(['error' => $e instanceof RuntimeException && !$e instanceof PDOException ? $e->getMessage() : 'No se pudo consultar la base local.'], 500);
}
