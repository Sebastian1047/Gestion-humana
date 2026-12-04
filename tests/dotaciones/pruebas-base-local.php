<?php
declare(strict_types=1);
$root = $argv[1] ?? dirname(__DIR__, 2);
require_once $root . '/Controller/DotacionesPruebaRepository.php';
$file = __DIR__ . '/verificacion-' . bin2hex(random_bytes(5)) . '.sqlite';
$repo = new DotacionesPruebaRepository($file);
$checks = [];
function verify(bool $condition, string $label): void { global $checks; if (!$condition) throw new RuntimeException($label); $checks[] = $label; echo "OK · $label\n"; }
function item(string $id, int $qty = 1, int $total = 1, string $size = 'M'): array { return ['id' => $id, 'cantidad' => $qty, 'prevista' => $total, 'talla' => $size, 'genero' => 'M']; }
function move(int $period, string $date, string $type = 'normal', ?array $items = null, array $extra = []): array {
    $signature = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jL1sAAAAASUVORK5CYII=';
    return array_merge(['id' => bin2hex(random_bytes(16)), 'codigo' => 'DEMO001', 'anio' => 2027, 'periodo' => $period, 'fecha' => $date, 'tipo' => $type, 'modalidad' => $type === 'normal' ? 'completo' : 'parcial', 'concepto' => 'Prueba automatizada aislada', 'observaciones' => 'Datos ficticios', 'genero' => 'M', 'carnet' => true, 'firmaTrabajador' => $signature, 'firmaEncargado' => $type === 'normal' ? $signature : null, 'articulos' => $items ?? [item('camisa')]], $extra);
}
function commit(array $m): array { global $repo; return $repo->commit($m, $repo->state()['revision'], 'Usuario de prueba'); }
function blocked(array $m, string $label): void {
    global $repo; $before = $repo->state();
    try { commit($m); throw new RuntimeException('No se bloqueó: ' . $label); } catch (DomainException $e) { verify($repo->state() === $before, $label . ' y rollback sin cambios'); }
}
verify(count($repo->employees()) === 3, 'Colaboradores ficticios disponibles desde SQLite');
verify(count($repo->listing()) === 3, 'Históricos de ejemplo conservados en la base');
$m = move(1, '2027-04-15'); commit($m); $expected = $m; unset($expected['codigo'], $expected['anio'], $expected['periodo']);
verify($repo->state()['records']['DEMO001|2027|1']['movimientos'][0] == $expected, 'Entrega normal guardada con sus dos firmas y carnet');
$second = new DotacionesPruebaRepository($file);
verify($second->state() === $repo->state(), 'Persistencia al crear una conexión independiente, sin sesión ni navegador');
blocked(move(1, '2027-04-16'), 'Duplicado de entrega formal bloqueado');
commit(move(2, '2027-04-20', 'adelanto', [item('botas', 1, 2, '39')]));
verify(PeriodoRules::totals($repo->state()['records']['DEMO001|2027|2'])['botas'] === 1, 'Adelanto parcial mantiene una unidad pendiente');
blocked(move(2, '2027-08-15', 'normal', [item('zapatos', 1, 1, '39')]), 'Reserva de grupo de calzado');
blocked(move(2, '2027-08-15', 'normal', [item('botas', 2, 2, '39')]), 'Exceso de cantidad');
blocked(move(2, '2027-08-15', 'normal', [item('camisa')]), 'Formal no puede omitir pendientes');
commit(move(2, '2027-08-15', 'normal', [item('botas', 1, 2, '39'), item('camisa'), item('pantalon', 1, 1, '32')]));
$p2 = $repo->state()['records']['DEMO001|2027|2'];
verify(count($p2['movimientos']) === 2 && PeriodoRules::totals($p2)['botas'] === 2 && PeriodoRules::closed($p2), 'Agosto completa el mismo principal sin duplicar unidades');
commit(move(1, '2027-12-15', 'adelanto', [item('camisa_oxford'), item('pantalon', 1, 1, '32'), item('botas', 1, 1, '39')], ['anio' => 2028, 'modalidad' => 'completo']));
blocked(move(1, '2028-04-15', 'normal', [item('camisa_oxford')], ['anio' => 2028]), 'Adelanto completo del siguiente año cierra el periodo');
foreach ([['camisa', 'camisa_polo', 'M'], ['pantalon', 'overol', '32'], ['botas', 'zapatos', '39']] as [$a, $b, $size]) blocked(move(1, '2029-04-15', 'normal', [item($a, 1, 1, $size), item($b, 1, 1, $size)], ['anio' => 2029]), 'Exclusión de grupo ' . PeriodoRules::CATALOG[$a][1]);
$stale = $second->state()['revision']; commit(move(3, '2027-08-20', 'adelanto', [item('pantalon', 1, 2, '32')]));
try { $second->commit(move(3, '2027-12-15', 'normal', [item('pantalon', 1, 2, '32')]), $stale, 'Otro usuario'); throw new RuntimeException('No se detectó concurrencia.'); }
catch (UnexpectedValueException $e) { verify(true, 'Concurrencia entre conexiones detectada'); }
$rows = $repo->history('DEMO001');
verify(count(array_filter($rows, fn($r) => !empty($r['es_periodo']))) === 4, 'Los principales aparecen en el listado normal por trabajador');
verify($repo->listing('DEMO001', '2027-04-01', '2027-04-30')[0]['total_registros'] === 2, 'Filtro de fechas contempla entregas y adelantos sin duplicar el principal');
$source = json_decode(file_get_contents($root . '/data/demo.json'), true);
verify($repo->historic(1) === $source['dotaciones'][0], 'Registro histórico original intacto');
$pdo = new PDO('sqlite:' . $file); $pdo->exec('PRAGMA foreign_keys=ON');
verify($pdo->query('PRAGMA integrity_check')->fetchColumn() === 'ok', 'Integridad física de la base SQLite');
verify(count($pdo->query('PRAGMA foreign_key_check')->fetchAll()) === 0, 'Integridad referencial sin incidencias');
try { $pdo->exec("INSERT INTO principales(codigo,anio,periodo) VALUES('DEMO001',2027,1)"); throw new RuntimeException('Falta restricción única.'); }
catch (PDOException $e) { verify(true, 'Restricción única de trabajador/año/periodo en la base'); }
file_put_contents(__DIR__ . '/resultados-base-local.json', json_encode(['fecha' => '2026-11-19', 'comprobaciones' => $checks, 'total' => count($checks)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo count($checks) . " comprobaciones correctas. Base de prueba de verificación: $file\n";
