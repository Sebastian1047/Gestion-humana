<?php
// Recibe $person, $deliveryYear y $periods del repositorio, con sesión autenticada.
require_once __DIR__ . '/../Controller/ComprobanteAnualData.php';
$formalEntries = ComprobanteAnualData::formalEntries($periods, $deliveryYear);
if (!function_exists('annualE')) { function annualE($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); } }
$joinDate = $person['fecha_ingreso'] ?? $person['fechaIngreso'] ?? null;
$joinDate = $joinDate ? substr((string)$joinDate, 0, 10) : 'No disponible';
?>
<!doctype html><html lang="es"><head><meta charset="UTF-8"><title>Dotación anual <?=annualE($deliveryYear)?> · <?=annualE($person['codigo'])?></title>
<style>
@page{size:A4;margin:7mm}*{box-sizing:border-box}body{margin:0;background:#fff;color:#1e293b;font:9pt Arial,sans-serif}main{max-width:196mm;margin:auto;padding:4px 8px}nav{padding:12px;background:#f3f5f7;font:14px Arial,sans-serif}nav button,nav a{margin-right:16px}header{text-align:center;border-bottom:2px solid #1e293b;padding:0 0 7px;margin-bottom:8px}header img{height:32px}h1{font-size:12pt;margin:3px 0}header p{margin:2px 0}.worker{width:100%;border-collapse:collapse;margin-bottom:8px}.worker td{padding:3px 5px;vertical-align:top;width:50%}.delivery{border:1px solid #cbd5e1;border-radius:4px;margin:4px 0;padding:6px 9px;break-inside:avoid;page-break-inside:avoid}.delivery h2{font-size:10pt;margin:0 0 3px}.coverage{margin:0 0 6px;font-size:8.5pt}.state{font-weight:400;color:#536477}.movement{border-top:1px solid #dde3eb;padding-top:3px;margin-top:3px;break-inside:avoid}.movement-title{margin:0 0 4px;font-size:8.5pt}.items{width:100%;border-collapse:collapse;font-size:8.5pt}.items th,.items td{border:1px solid #d5dce3;padding:2px 5px;text-align:left}.items th{background:#f4f6f8}.items td:nth-child(2){width:18%}.notes{margin:2px 0;font-size:8pt;white-space:pre-wrap;overflow-wrap:anywhere}.signatures{display:flex;gap:16px;margin-top:3px}.signature{flex:1;min-width:0;text-align:center}.signature img{display:block;margin:auto;max-width:100%;height:32px;object-fit:contain}.signature span{display:block;font-size:7.5pt;border-top:1px solid #9ba6b3;padding-top:2px}.pending{padding:7px 0;color:#64748b;font-style:italic}.warning{color:#9b3523;font-size:8pt;margin:4px 0}.legal{font-size:8pt;line-height:1.2;margin:9px 0 10px;break-inside:avoid}.legal h3{font-size:8pt;margin:5px 0 3px}.legal p{margin:0 0 3px}footer{font-size:7.5pt;text-align:center;border-top:1px solid #cbd5e1;margin-top:8px;padding-top:5px}@media print{nav{display:none}main{max-width:none}}
</style></head><body>
<nav><button onclick="window.print()">Imprimir / Guardar PDF</button><a href="Dotacion.php">Volver a Dotaciones</a>Comprobante individual · Entregas de <?=annualE($deliveryYear)?></nav>
<main><header><img src="../IMG/LOGO.png" alt="Jardines de San Nicolás"><h1>ENTREGA DE DOTACIÓN</h1><p>Año: <?=annualE($deliveryYear)?></p></header>


<table class="worker"><tr><td><strong>Código:</strong> <?=annualE($person['codigo'])?></td><td><strong>Nombre:</strong> <?=annualE($person['nombre_empleado'] ?? $person['nombre'] ?? '')?></td></tr><tr><td><strong>Área:</strong> <?=annualE($person['nombre_centro_costo'] ?? $person['cargo'] ?? '')?></td><td><strong>Fecha de ingreso:</strong> <?=annualE($joinDate)?></td></tr><tr><td><strong>Documento:</strong> <?=annualE($person['docId'] ?? 'No disponible')?></td><td></td></tr></table>
<?php if ($formalEntries): ?><section class="legal"><h3>JARDINES DE SAN NICOLÁS S.A.S.</h3>
<p>JARDINES DE SAN NICOLÁS S.A.S. hace entrega de dotación de conformidad con la normativa laboral vigente.</p>
<p>La dotación entregada es de uso exclusivo del trabajador que la recibe y deberá utilizarse para el desempeño de sus labores dentro de la empresa.</p>
<p>Queda prohibido regalar, vender, prestar o destinar la dotación a fines diferentes de aquellos para los cuales fue suministrada.</p>
<p>El trabajador declara haber recibido la dotación y se compromete a cumplir las condiciones de uso aquí establecidas.</p>
<h3>CONSTANCIA DE RECIBO Y COMPROMISO</h3><p>Acuso recibo de la dotación entregada y manifiesto mi compromiso de cumplir las condiciones aquí establecidas.</p></section><?php endif; ?>

<?php if (!$formalEntries): ?><p class="pending">No hay entregas formales completas para este año.</p><?php endif; ?>
<?php foreach ($formalEntries as $entry):
    $move = $entry['formal'];
?>
<section class="delivery" data-delivery-month="<?=$entry['mesEntrega']?>">
<?php if ($entry['requiereRevision']): ?><p class="warning">Registro anterior fuera del calendario o incompleto. Se conservan su fecha real y sus firmas.</p><?php endif; ?>
<article class="movement" data-movement="<?=annualE($move['id'])?>">
<h2>Fecha de entrega: <?=annualE($entry['fechaImpresion'])?></h2>
<table class="items"><thead><tr><th>Prenda recibida</th><th>Talla</th><th>Cantidad</th></tr></thead><tbody>
<?php foreach ($entry['articulos'] as $a): ?><tr><td><?=annualE(PeriodoRules::CATALOG[$a['id']][0])?></td><td><?=annualE(implode(', ', $a['tallas']))?></td><td><?=$a['cantidad']?></td></tr><?php endforeach; ?>
</tbody></table>

<div class="signatures"><div class="signature"><img src="<?=annualE($move['firmaTrabajador'])?>" alt="Firma del trabajador / receptor"><span>Firma del Trabajador / Quien recibe</span></div>
<?php if ($move['firmaEncargado']): ?><div class="signature"><img src="<?=annualE($move['firmaEncargado'])?>" alt="Firma del encargado"><span>Firma del Encargado</span></div><?php endif; ?>
</div></article></section><?php endforeach; ?>

<footer>Generado por el Sistema de Dotaciones · Entregas de <?=$deliveryYear?> · <?=annualE($person['codigo'])?></footer>
</main></body></html>
