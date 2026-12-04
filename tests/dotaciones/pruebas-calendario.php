<?php
declare(strict_types=1);
$root = dirname(__DIR__, 2);
require_once $root . '/Controller/DotacionesPruebaRepository.php';
$cases = json_decode(file_get_contents(__DIR__ . '/casos-calendario.json'), true);
$signature = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jL1sAAAAASUVORK5CYII=';
function items(): array { return [['id'=>'camisa','talla'=>'M','cantidad'=>1,'prevista'=>1,'genero'=>'M'],['id'=>'pantalon','talla'=>'32','cantidad'=>1,'prevista'=>1,'genero'=>'M'],['id'=>'botas','talla'=>'39','cantidad'=>1,'prevista'=>1,'genero'=>'M']]; }
function move(int $year, int $period, string $type, string $date): array {
    global $signature;
    return ['id'=>bin2hex(random_bytes(16)),'codigo'=>'DEMO001','anio'=>$year,'periodo'=>$period,'tipo'=>$type,'modalidad'=>'completo','fecha'=>$date,'concepto'=>$type==='adelanto'?'Adelanto solicitado':'','observaciones'=>'','genero'=>'M','carnet'=>false,'firmaTrabajador'=>$signature,'firmaEncargado'=>$type==='normal'?$signature:null,'articulos'=>items()];
}
foreach ($cases as [$y,$p,$type,$date,$expected]) {
    $accepted=true;
    try { PeriodoRules::add([],move($y,$p,$type,$date),['DEMO001']); } catch (DomainException $e) { $accepted=false; }
    if ($accepted!==$expected) throw new RuntimeException("Caso incorrecto: $y/P$p $type $date");
}
echo count($cases)." casos PHP de calendario correctos.\n";
$repo = new DotacionesPruebaRepository(__DIR__.'/flujo-'.bin2hex(random_bytes(4)).'.sqlite');
$partial=move(2027,1,'adelanto','2026-10-15');$partial['modalidad']='parcial';$partial['articulos']=[items()[0]];
$repo->commit($partial,0,'Prueba');
$normal=move(2027,1,'normal','2026-12-15');$normal['articulos']=[items()[1],items()[2]];
$state=$repo->commit($normal,1,'Prueba');$r=$state['records']['DEMO001|2027|1'];
if(count($r['movimientos'])!==2 || !PeriodoRules::closed($r) || PeriodoRules::totals($r)['camisa']!==1)throw new RuntimeException('Falló completar el mismo principal.');
echo "OK: adelanto en octubre y formal en diciembre cubren enero–abril del siguiente año, sin duplicar prendas.\n";
$before=$repo->state();try{$repo->commit(move(2027,1,'normal','2027-01-15'),2,'Prueba');throw new RuntimeException('Aceptó duplicado');}catch(DomainException $e){if($before!==$repo->state())throw new RuntimeException('Alteró estado al rechazar duplicado');}
echo "OK: segunda entrega bloqueada sin cambiar el historial.\n";
$full=move(2027,2,'adelanto','2027-02-15');$repo->commit($full,2,'Prueba');
try{$repo->commit(move(2027,2,'normal','2027-04-15'),3,'Prueba');throw new RuntimeException('Aceptó formal tras adelanto completo');}catch(DomainException $e){}
echo "OK: adelanto completo de febrero bloquea la entrega de abril para mayo–agosto.\n";
$before=$repo->state();
try{$repo->commit(move(2027,3,'normal','2027-10-15'),3,'Prueba');throw new RuntimeException('Aceptó entrega tardía');}catch(DomainException $e){if($repo->state()!==$before)throw new RuntimeException('Cambió datos al rechazar fecha');}
echo "OK: entrega fuera del mes programado bloqueada sin cambios.\n";
$old=['anio'=>2026,'periodo'=>1,'movimientos'=>[['tipo'=>'normal','fecha'=>'2026-04-01']]];
if(!PeriodoRules::normalOutsideSchedule($old))throw new RuntimeException('No detecta registro anterior fuera de fecha');
echo "OK: registro anterior fuera de fecha identificado sin modificar el historial.\n";
