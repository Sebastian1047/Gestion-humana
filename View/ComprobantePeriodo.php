<?php
declare(strict_types=1);
require_once __DIR__ . '/../Config/demo.php';
demoSession();
require_once __DIR__ . '/../Controller/DotacionesPruebaRepository.php';
$repo = new DotacionesPruebaRepository();
$state = $repo->state();
$key = ($_GET['codigo'] ?? '') . '|' . intval($_GET['anio'] ?? 0) . '|' . intval($_GET['periodo'] ?? 0);
$record = $state['records'][$key] ?? null;
$move = null;
foreach ($record['movimientos'] ?? [] as $candidate) if ($candidate['id'] === ($_GET['movimiento'] ?? '')) $move = $candidate;
if (!$move) { http_response_code(404); exit('Movimiento no encontrado.'); }
require_once __DIR__ . '/../Controller/PeriodoRules.php';
$person = null;
foreach ($repo->employees() as $p) if ($p['codigo'] === $record['codigo']) $person = $p;
$coverageLabel = [1 => 'Enero–abril', 2 => 'Mayo–agosto', 3 => 'Septiembre–diciembre'][$record['periodo']] . ' de ' . $record['anio'];
$scheduledDelivery = PeriodoRules::schedule($record['anio'], $record['periodo']);
$scheduledLabel = [12 => 'Diciembre', 4 => 'Abril', 8 => 'Agosto'][$scheduledDelivery['mes']] . ' de ' . $scheduledDelivery['anio'];
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html><html lang="es"><head><meta charset="UTF-8"><title>Comprobante individual de dotación</title>
<style>
@page{size:A4;margin:7mm}*{box-sizing:border-box}body{font:10pt Arial,sans-serif;color:#1e293b;background:#fff;margin:0}main{max-width:196mm;margin:auto;padding:6px 12px}header{text-align:center;border-bottom:2px solid #1e293b;padding-bottom:9px;margin-bottom:12px}header img{height:44px}h1{font-size:13pt;margin:5px 0}h2{font-size:10pt;text-transform:uppercase;border-bottom:1px solid #dce2ea;padding-bottom:5px;margin:12px 0 7px}table{border-collapse:collapse;width:100%;font-size:9pt}td,th{padding:6px 8px;text-align:left;overflow-wrap:anywhere}table.items td,table.items th{border:1px solid #ccc}th{background:#f4f6f8}.legal{font-size:9pt;line-height:1.28;break-inside:avoid;margin-top:12px}.legal p{margin:0 0 5px}.legal h3{font-size:9pt;margin:7px 0 5px}.signatures{display:flex;gap:24px;break-inside:avoid}.signature{flex:1;text-align:center}.box{height:88px;border:1px solid #ccc;border-radius:5px;display:flex;align-items:center;justify-content:center}.box img{max-height:80px;max-width:95%;object-fit:contain}.label{font-size:9pt;border-top:1px solid #888;margin-top:6px;padding-top:4px}.notes{white-space:pre-wrap;overflow-wrap:anywhere;border:1px solid #dce2ea;border-radius:4px;padding:8px;min-height:24px;font-size:9pt}nav{padding:12px;background:#fff7df;font:14px Arial}nav button{margin-left:20px;padding:8px 20px}footer{font-size:8pt;text-align:center;border-top:1px solid #ccc;margin-top:14px;padding-top:7px}@media print{nav{display:none}}
</style></head><body>
<nav>Comprobante de dotación <button onclick="window.print()">Imprimir / Guardar PDF</button></nav>
<main><header><img src="../IMG/LOGO.png" alt="Jardines de San Nicolás"><h1>ENTREGA DE DOTACIÓN</h1><div>Gestor de Dotaciones</div></header>
<h2>Datos del trabajador</h2><table><tr><td><strong>Código:</strong> <?=e($record['codigo'])?></td><td><strong>Nombre:</strong> <?=e($person['nombre_empleado'] ?? $person['nombre'] ?? '')?></td></tr><tr><td><strong>Área:</strong> <?=e($person['nombre_centro_costo'] ?? $person['cargo'] ?? '')?></td><td><strong>Fecha de ingreso:</strong> <?=e($person['fecha_ingreso'] ?? $person['fechaIngreso'] ?? 'No disponible')?></td></tr><tr><td><strong>Documento:</strong> <?=e($person['docId'] ?? 'No disponible')?></td><td><strong>Periodo:</strong> <?=$record['periodo']?> / <?=$record['anio']?></td></tr></table>
<p style="font-size:9pt"><strong>Cobertura:</strong> <?=e($coverageLabel)?> · <strong>Entrega programada:</strong> <?=e($scheduledLabel)?></p>
<p style="font-size:9pt"><strong>Movimiento:</strong> <?=e($move['tipo'] === 'normal' ? 'Entrega formal' : 'Adelanto ' . $move['modalidad'])?> · <strong>Concepto:</strong> <?=e($move['concepto'])?><br><strong>Cambio de carnet:</strong> <?=$move['carnet'] ? 'Sí' : 'No'?><?php if ($move['carnet']): ?> · <strong>Motivo:</strong> <?=e(($move['carnetMotivo'] ?? 'deterioro') === 'perdida' ? 'Pérdida' : 'Deterioro')?><?php endif; ?></p>
<?php if ($move['carnet'] && !empty($move['carnetObservaciones'])): ?><p style="font-size:9pt;white-space:pre-wrap"><strong>Observaciones del cambio de carnet:</strong> <?=e($move['carnetObservaciones'])?></p><?php endif; ?>
<h2>Prendas entregadas en este movimiento</h2><table class="items"><thead><tr><th>Artículo</th><th>Talla</th><th>Cantidad entregada</th><th>Total previsto del periodo</th></tr></thead><tbody>
<?php foreach ($move['articulos'] as $a): ?><tr><td><?=e(PeriodoRules::CATALOG[$a['id']][0])?></td><td><?=e($a['talla'])?></td><td><?=$a['cantidad']?></td><td><?=$a['prevista']?></td></tr><?php endforeach; ?>
</tbody></table><h2>Observaciones</h2><div class="notes"><?=e($move['observaciones'] ?: 'Sin observaciones')?></div>
<section class="legal"><h3>JARDINES DE SAN NICOLÁS S.A.S.</h3>
<p>JARDINES DE SAN NICOLÁS S.A.S. hace entrega de dotación de conformidad con la normativa laboral vigente.</p>
<p>La dotación entregada es de uso exclusivo del trabajador que la recibe y deberá utilizarse para el desempeño de sus labores dentro de la empresa.</p>
<p>Queda prohibido regalar, vender, prestar o destinar la dotación a fines diferentes de aquellos para los cuales fue suministrada.</p>
<p>El trabajador declara haber recibido la dotación y se compromete a cumplir las condiciones de uso aquí establecidas.</p>
<h3>CONSTANCIA DE RECIBO Y COMPROMISO</h3><p>Acuso recibo de la dotación entregada y manifiesto mi compromiso de cumplir las condiciones aquí establecidas.</p></section>
<p style="font-size:9pt"><strong>Fecha de entrega:</strong> <?=e($move['fecha'])?></p><h2>Firmas</h2><div class="signatures">
<div class="signature"><div class="box"><img src="<?=e($move['firmaTrabajador'])?>" alt="Firma de quien recibe"></div><div class="label">Firma del Trabajador / Quien recibe</div></div>
<?php if ($move['tipo'] === 'normal'): ?><div class="signature"><div class="box"><img src="<?=e($move['firmaEncargado'])?>" alt="Firma del encargado"></div><div class="label">Firma del Encargado</div></div><?php endif; ?>
</div><footer>Generado por el Sistema de Dotaciones · P<?=$record['periodo']?> / <?=$record['anio']?> · <?=e($move['fecha'])?></footer></main></body></html>
