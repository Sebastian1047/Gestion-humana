<?php
declare(strict_types=1);
$root = dirname(__DIR__, 2);
require_once $root . '/Controller/DotacionesPruebaRepository.php';
$file = __DIR__ . '/verificacion-' . bin2hex(random_bytes(5)) . '.sqlite';
$repo = new DotacionesPruebaRepository($file);
$signature = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jL1sAAAAASUVORK5CYII=';
function article(string $id, string $size, int $qty = 1, int $planned = 1): array { return ['id' => $id, 'cantidad' => $qty, 'prevista' => $planned, 'talla' => $size, 'genero' => 'M']; }
function movement(array $items, string $code = 'DEMO001', string $mode = 'completo'): array {
    global $signature;
    return ['id' => bin2hex(random_bytes(16)), 'codigo' => $code, 'anio' => 2027, 'periodo' => 2, 'tipo' => 'adelanto', 'modalidad' => $mode, 'fecha' => '2027-04-15', 'concepto' => 'Prueba de los tres grupos', 'observaciones' => '', 'genero' => 'M', 'carnet' => false, 'firmaTrabajador' => $signature, 'firmaEncargado' => null, 'articulos' => $items];
}
function check(bool $condition, string $label): void { if (!$condition) throw new RuntimeException($label); echo "OK · $label\n"; }
function save(array $move): array { global $repo; return $repo->commit($move, $repo->state()['revision'], 'Prueba aislada'); }
function reject(array $move, string $label): void {
    global $repo; $before = $repo->state();
    try { save($move); throw new RuntimeException('No se bloqueó ' . $label); }
    catch (DomainException $e) { check($repo->state() === $before, $label . ': sin guardar ni alterar saldos'); }
}
reject(movement([article('camisa', 'M', 2, 2)]), 'Cantidad de dos unidades bloqueada');
reject(movement([article('camisa', 'M', 1, 2)]), 'Previsión de dos unidades bloqueada');
$shirt = article('camisa', 'M'); $pants = article('pantalon', '32'); $boots = article('botas', '39');
reject(movement([$shirt]), 'Adelanto completo solo con camisa bloqueado');
reject(movement([$shirt, $pants]), 'Adelanto completo sin calzado bloqueado');
reject(movement([$shirt, $boots]), 'Adelanto completo sin ropa inferior bloqueado');
reject(movement([$pants, $boots]), 'Adelanto completo sin camisas bloqueado');
reject(movement([article('camisa', 'M', 1, 2), $pants, $boots]), 'Tres grupos con cantidades pendientes bloqueados');
save(movement([$shirt, $pants, $boots]));
check(PeriodoRules::closed($repo->state()['records']['DEMO001|2027|2']), 'Tres grupos cubiertos guardan y cierran el periodo');
save(movement([$shirt], 'DEMO002', 'parcial'));
check(!PeriodoRules::closed($repo->state()['records']['DEMO002|2027|2']), 'Adelanto parcial sigue permitiendo solo un grupo');
// Reproducir el registro antiguo en esta base desechable, nunca en la base del usuario.
$db = new PDO('sqlite:' . $file);
$db->exec("UPDATE movimientos SET modalidad='completo' WHERE principal_id=(SELECT id FROM principales WHERE codigo='DEMO002')");
$before = $repo->state()['records']['DEMO002|2027|2'];
check(!PeriodoRules::closed($before), 'Registro antiguo con un solo grupo ya no bloquea completar');
save(movement([$pants, $boots], 'DEMO002'));
$after = $repo->state()['records']['DEMO002|2027|2'];
check(PeriodoRules::closed($after) && count($after['movimientos']) === 2, 'Completar los dos grupos faltantes cierra el mismo principal');
check($after['movimientos'][0] === $before['movimientos'][0], 'Movimiento y firma anteriores conservados exactamente');
$normal = movement([$shirt], 'DEMO003'); $normal['tipo'] = 'normal'; $normal['periodo'] = 1; $normal['firmaEncargado'] = $signature;
save($normal);
check(PeriodoRules::closed($repo->state()['records']['DEMO003|2027|1']), 'Regla de entrega normal conservada');
check($db->query('PRAGMA integrity_check')->fetchColumn() === 'ok', 'Base aislada íntegra');
