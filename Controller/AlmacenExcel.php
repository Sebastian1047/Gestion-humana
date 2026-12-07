<?php
declare(strict_types=1);
require_once __DIR__.'/../Config/almacen.php';
final class AlmacenExcel {
    private static function normalized(string $text): string {return trim(preg_replace('/[^a-z0-9]+/',' ',strtr(mb_strtolower($text,'UTF-8'),['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n'])));}
    public static function inventory(string $file,string $sheetName=''): array {
        almacenLibraries();$book=\PhpOffice\PhpSpreadsheet\IOFactory::load($file);
        try {
            $sheet=$sheetName!==''?$book->getSheetByName($sheetName):$book->getActiveSheet();if(!$sheet)throw new DomainException('No se encontró la hoja de inventario indicada.');
            $max=$sheet->getHighestDataRow();$cols=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
            if($max>20000||$cols>100)throw new DomainException('El archivo admite hasta 20.000 filas y 100 columnas.');
            $header=null;$codeCol=null;$qtyCol=null;
            for($r=1;$r<=min(40,$max);$r++){
                $code=null;$qty=null;$available=null;
                for($c=1;$c<=$cols;$c++){$name=self::normalized((string)$sheet->getCell([$c,$r])->getValue());
                    if(in_array($name,['codigo','cod','codigo articulo','codigo de articulo','codigo bodega','codigo de bodega','referencia'],true))$code??=$c;
                    if(in_array($name,['disponible','cantidad disponible','existencia disponible','disponibilidad'],true))$available??=$c;
                    if(in_array($name,['existencia','existencias','cantidad','saldo'],true))$qty??=$c;
                }
                if($code!==null&&($available??$qty)!==null){$header=$r;$codeCol=$code;$qtyCol=$available??$qty;break;}
            }
            if($header===null)throw new DomainException('No se encontraron encabezados de Código y Existencia/Disponible en las primeras 40 filas.');
            $result=[];$issues=[];
            for($r=$header+1;$r<=$max;$r++){
                $cell=$sheet->getCell([$codeCol,$r]);$value=$cell->getValue();if($value===null||trim((string)$value)==='')continue;
                if($cell->getDataType()==='f'){$issues[]='Fila '.$r.': código con fórmula; no se evaluó.';continue;}
                $code=trim(\PhpOffice\PhpSpreadsheet\Style\NumberFormat::toFormattedString($value,$cell->getStyle()->getNumberFormat()->getFormatCode()));
                if(strlen($code)>80){$issues[]='Fila '.$r.': código demasiado largo.';continue;}
                $q=$sheet->getCell([$qtyCol,$r]);$v=$q->getValue();$error=null;
                if($q->getDataType()==='f'||!is_numeric($v)||(is_string($v)&&!preg_match('/^\d+$/D',trim($v)))||(float)$v<0||(float)$v>1000000||floor((float)$v)!==(float)$v)$error='Cantidad no válida';
                $key=strtoupper($code);
                if(isset($result[$key])){$result[$key]['error']='Inventario duplicado';$result[$key]['filas'][]=$r;$issues[]='Código '.$code.' repetido en inventario; requiere revisión.';continue;}
                $result[$key]=['codigo'=>$code,'cantidad'=>$error===null?(int)$v:null,'error'=>$error,'filas'=>[$r]];
                if($error)$issues[]='Fila '.$r.' / '.$code.': '.$error.'.';
            }
            if(!$result)throw new DomainException('El inventario no contiene códigos utilizables.');
            return ['codigos'=>$result,'incidencias'=>$issues,'hoja'=>$sheet->getTitle()];
        }finally{$book->disconnectWorksheets();}
    }
    public static function validateDemand(string $file,array $report): void {
        almacenLibraries();$book=\PhpOffice\PhpSpreadsheet\IOFactory::load($file);
        try {
            $control=$book->getSheetByName('Entrega');$detail=$book->getSheetByName('Detalle por persona');
            if(!$control||!$detail||(string)$control->getCell('B1')->getValue()!=='TALLAS_ENTREGA_V1')throw new DomainException('Sube el Excel de tallas generado en el Paso 1.');
            if((string)$control->getCell('B2')->getValue()!==(string)$report['anio']||(string)$control->getCell('B3')->getValue()!==(string)$report['mes'])throw new DomainException('El Excel de tallas no corresponde al año y mes seleccionados.');
            if($detail->getHighestDataRow()>20000)throw new DomainException('El archivo de tallas es demasiado grande.');
            $expected=[];foreach($report['detalle'] as $r)$expected[]=array_map('strval',[$r['codigo'],$r['nombre'],$r['area'],PeriodoRules::CATALOG[$r['prenda']][0],$r['talla'],$r['genero'],1,$r['codigo_bodega']??'',$r['origen'],$r['estado']]);
            $actual=[];
            for($row=2;$row<=$detail->getHighestDataRow();$row++){
                $values=[];for($col=1;$col<=10;$col++){$cell=$detail->getCell([$col,$row]);if($cell->getDataType()==='f')throw new DomainException('El Excel de tallas contiene fórmulas o cambios. Descárgalo nuevamente.');$values[]=(string)($cell->getValue()??'');}
                if(count(array_filter($values,fn($v)=>$v!=='')))$actual[]=$values;
            }
            sort($expected);sort($actual);
            if($actual!==$expected)throw new DomainException('Las tallas del archivo cambiaron o ya no coinciden con el sistema. Descarga nuevamente el Excel del Paso 1.');
            $summary=$book->getSheetByName('Consolidado');
            if(!$summary||$summary->getHighestDataRow()!==5+count($report['resumen']))throw new DomainException('El consolidado del archivo fue modificado. Descárgalo nuevamente.');
            foreach($report['resumen'] as $i=>$r){$expectedRow=[$r['codigo_bodega']??'',$r['descripcion'],PeriodoRules::CATALOG[$r['prenda']][0],$r['talla'],$r['genero']===''?'Ambos':$r['genero'],$r['necesaria']];foreach($expectedRow as $j=>$value){$cell=$summary->getCell([$j+1,$i+6]);if($cell->getDataType()==='f'||(string)($cell->getValue()??'')!==(string)$value)throw new DomainException('El consolidado del archivo fue modificado. Descárgalo nuevamente.');}}
        } finally {$book->disconnectWorksheets();}
    }
    public static function download(array $report): void {
        almacenLibraries();$book=new \PhpOffice\PhpSpreadsheet\Spreadsheet();$sheet=$book->getActiveSheet();$sheet->setTitle('Consolidado');
        $sheet->setCellValue('A1','Necesidades de dotación - Jardines de San Nicolás');$sheet->setCellValue('A2','Año: '.$report['anio'].' / Entrega: '.$report['mes']);$sheet->setCellValue('A3','Inventario: '.($report['fecha_inventario']??'Sin cruce').' / Personas: '.$report['personas']);
        $matrix=[['Código almacén','Descripción','Prenda','Talla','Tallaje','Necesarias','Disponibles','A pedir','Estado']];
        foreach($report['resumen'] as $r)$matrix[]=[$r['codigo_bodega']??'',$r['descripcion'],PeriodoRules::CATALOG[$r['prenda']][0],$r['talla'],$r['genero']===''?'Ambos':$r['genero'],$r['necesaria'],$r['existencia'],$r['faltante'],$r['estado']];self::write($sheet,$matrix,5);
        $detail=$book->createSheet();$detail->setTitle('Detalle por persona');$matrix=[['Código persona','Nombre','Área','Prenda','Talla','Tallaje','Cantidad pendiente','Código almacén','Origen de tallas','Estado']];
        foreach($report['detalle'] as $r)$matrix[]=[$r['codigo'],$r['nombre'],$r['area'],PeriodoRules::CATALOG[$r['prenda']][0],$r['talla'],$r['genero'],1,$r['codigo_bodega']??'',$r['origen'],$r['estado']];self::write($detail,$matrix);
        $warnings=$book->createSheet();$warnings->setTitle('Revisión');$matrix=[['Código persona o referencia','Nombre','Incidencia']];foreach($report['advertencias'] as $r)$matrix[]=[$r['codigo'],$r['nombre'],$r['mensaje']];foreach($report['incidencias_inventario']??[] as $issue)$matrix[]=['','',$issue];foreach($report['resumen'] as $r)if($r['faltante']===null)$matrix[]=[$r['codigo_bodega']??implode(', ',$r['referencias_revision']),PeriodoRules::CATALOG[$r['prenda']][0].' '.$r['talla'],$r['estado']];self::write($warnings,$matrix);
        $control=$book->createSheet();$control->setTitle('Entrega');self::write($control,[['Campo','Valor'],['Año',$report['anio']],['Mes',$report['mes']]]);$control->setCellValue('B1','TALLAS_ENTREGA_V1');
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');header('Content-Disposition: attachment; filename="Necesidades_dotacion_'.$report['anio'].'_'.$report['mes'].'.xlsx"');(new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');$book->disconnectWorksheets();
    }
    private static function write($sheet,array $matrix,int $start=1): void {
        foreach($matrix as $i=>$row)foreach($row as $j=>$value){if($value===null)continue;$sheet->getCell([$j+1,$start+$i])->setValueExplicit($value,is_int($value)?'n':'s');}
        $end=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($matrix[0]));$sheet->getStyle('A'.$start.':'.$end.$start)->getFont()->setBold(true);$sheet->freezePane('A'.($start+1));$sheet->setAutoFilter('A'.$start.':'.$end.($start+count($matrix)-1));for($i=1;$i<=count($matrix[0]);$i++)$sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
    }
    public static function pdf(array $report): void {
        almacenLibraries();$dir=almacenDir().'/temp_pdf';if(!is_dir($dir))mkdir($dir,0700,true);$e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
        $html='<style>body{font:10pt sans-serif;color:#233448}h1{font-size:17pt;color:#780606}table{border-collapse:collapse;width:100%;font-size:8pt}td,th{border:1px solid #cbd5e1;padding:6px}th{background:#f1f5f9}</style><h1>Necesidades y cruce con almacén</h1><p>JARDINES DE SAN NICOLÁS S.A.S.</p><p>Año: '.$report['anio'].' / Entrega: '.$report['mes'].' / Personas: '.$report['personas'].'</p><p>Fecha del inventario: '.$e($report['fecha_inventario']??'Sin cruce').'</p><table><thead><tr><th>Código</th><th>Prenda / talla / tallaje</th><th>Necesarias</th><th>Disponibles</th><th>A pedir</th><th>Estado</th></tr></thead><tbody>';
        foreach($report['resumen'] as $r)$html.='<tr><td>'.$e($r['codigo_bodega']??'Por revisar').'</td><td>'.$e(PeriodoRules::CATALOG[$r['prenda']][0].' / '.$r['talla'].' / '.($r['genero']?:'Ambos')).'</td><td>'.$r['necesaria'].'</td><td>'.$e($r['existencia']??'Pendiente').'</td><td>'.$e($r['faltante']??'Pendiente').'</td><td>'.$e($r['estado']).'</td></tr>';
        $html.='</tbody></table><p>Los valores pendientes requieren revisión; no se consideran existencia cero ni un pedido confirmado.</p><p>Revisiones de personas sin tallas o con registros incompletos: '.count($report['advertencias']).'.</p>';
        foreach($report['advertencias'] as $r)$html.='<p>'.$e($r['codigo'].' / '.$r['nombre'].' / '.$r['mensaje']).'</p>';foreach($report['incidencias_inventario']??[] as $issue)$html.='<p>'.$e($issue).'</p>';
        $pdf=new \Mpdf\Mpdf(['mode'=>'utf-8','format'=>'A4','tempDir'=>$dir]);$pdf->SetTitle('Necesidades de dotación');$pdf->SetHTMLFooter('<div style="text-align:right;font-size:8pt">Página {PAGENO}</div>');$pdf->WriteHTML($html);header('Content-Type: application/pdf');header('Content-Disposition: inline; filename="Necesidades_dotacion.pdf"');echo $pdf->Output('','S');
    }
}
