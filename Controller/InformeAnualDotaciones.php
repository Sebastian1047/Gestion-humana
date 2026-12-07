<?php
declare(strict_types=1);
require_once __DIR__.'/ComprobanteAnualData.php';

/** Informe de consulta. Utiliza la misma selección anual y plantilla del comprobante individual. */
final class InformeAnualDotaciones
{
    public static function year($value): int
    {
        $year=filter_var($value,FILTER_VALIDATE_INT);
        if($year===false||$year<2020||$year>2099)throw new DomainException('Selecciona un año de entrega válido.');
        return $year;
    }

    public static function documents(array $people,array $records,int $year): array
    {
        self::year($year);$documents=[];
        foreach($people as $person){
            $code=(string)$person['codigo'];
            $periods=array_map(static function($target)use($records,$code){return $target+['registro'=>$records[$code.'|'.$target['anio'].'|'.$target['periodo']]??null];},PeriodoRules::deliveryPeriods($year));
            $entries=ComprobanteAnualData::formalEntries($periods,$year);
            if($entries)$documents[$code]=['person'=>$person,'periods'=>$periods,'entries'=>$entries];
        }
        uasort($documents,static fn($a,$b)=>strcasecmp(($a['person']['nombre_empleado']??$a['person']['nombre']??'').'|'.$a['person']['codigo'],($b['person']['nombre_empleado']??$b['person']['nombre']??'').'|'.$b['person']['codigo']));
        return $documents;
    }

    public static function selected(array $documents,$codes): array
    {
        if(!is_array($codes)||!array_is_list($codes)||!count($codes)||count($codes)>1000)throw new DomainException('Selecciona entre 1 y 1000 colaboradores para el informe.');
        $wanted=[];
        foreach($codes as $code){if(!is_string($code)||!isset($documents[$code]))throw new DomainException('Un colaborador seleccionado no tiene comprobantes firmados para ese año. Vuelve a buscar.');$wanted[$code]=true;}
        return array_intersect_key($documents,$wanted);
    }

    public static function pdf(array $documents,int $deliveryYear,string $tempDir): string
    {
        self::year($deliveryYear);
        if(!$documents)throw new DomainException('No hay comprobantes individuales firmados para este año.');
        if(!is_dir($tempDir)&&!mkdir($tempDir,0700,true)&&!is_dir($tempDir))throw new RuntimeException('No se pudo preparar el PDF.');
        $pdf=new \Mpdf\Mpdf(['mode'=>'utf-8','format'=>'A4','margin_left'=>7,'margin_right'=>7,'margin_top'=>7,'margin_bottom'=>7,'tempDir'=>$tempDir]);
        $pdf->SetTitle('Entrega de dotación - '.$deliveryYear);$pdf->SetAuthor('Jardines de San Nicolás S.A.S.');
        $logo='data:image/png;base64,'.base64_encode(file_get_contents(__DIR__.'/../IMG/LOGO.png'));
        $first=true;
        foreach($documents as $document){
            $html=(static function($person,$periods,$deliveryYear){ob_start();try{include __DIR__.'/../Templates/comprobante_anual_template.php';return ob_get_contents();}finally{ob_end_clean();}})($document['person'],$document['periods'],$deliveryYear);
            if(!preg_match('~<style>(.*?)</style>~s',$html,$css)||!preg_match('~<main>(.*?)</main>~s',$html,$main))throw new RuntimeException('No se pudo leer la plantilla individual.');
            if($first){$pdf->WriteHTML('body{font-family:Arial;font-size:9pt;color:#1e293b} p{margin:0 0 3mm} .annual-header{text-align:center;border-bottom:0.5mm solid #1e293b;margin-bottom:2mm;padding-bottom:1mm} .annual-header img{height:9mm} h1{font-size:12pt;margin:1mm 0} h2{font-size:10pt;margin:0 0 1mm} h3{font-size:8pt;margin:1mm 0} .worker{width:100%;border-collapse:collapse;margin-bottom:2mm}.worker td{padding:1mm;width:50%}.legal{font-size:8pt;line-height:1.2;margin:2mm 0}.legal p{margin:0 0 1mm}.delivery{border:0.2mm solid #cbd5e1;margin:1mm 0;padding:1.5mm 2mm;page-break-inside:avoid}.items{width:100%;border-collapse:collapse;font-size:8.5pt}.items td,.items th{border:0.2mm solid #d5dce3;padding:0.6mm 1.5mm;text-align:left}.items th{background-color:#f4f6f8}.signatures-pdf{width:100%;border:0;margin-top:1mm}.signatures-pdf td{width:50%;text-align:center;border:0;padding:0 2mm}.signatures-pdf img{height:9mm}.signature-caption{text-align:center;font-size:7.5pt;border-top:0.2mm solid #9ba6b3;padding-top:0.5mm}.annual-footer{font-size:7.5pt;text-align:center;border-top:0.2mm solid #cbd5e1;margin-top:2mm;padding-top:1mm}',\Mpdf\HTMLParserMode::HEADER_CSS);}else{$pdf->AddPage();}
            $body=str_replace('../IMG/LOGO.png',$logo,$main[1]);
            // mPDF no admite flex: mantener las dos firmas juntas con una tabla equivalente.
            $body=preg_replace_callback('~<div class="signatures">(.*?)</div>\s*</article>~s',static function($match){preg_match_all('~<div class="signature">(.*?)</div>~s',$match[1],$cells);return '<table class="signatures-pdf"><tr>'.implode('',array_map(static fn($cell)=>'<td>'.str_replace(['<span>','</span>'],['<div class="signature-caption">','</div>'],$cell).'</td>',$cells[1])).'</tr></table></article>';},$body);
            $body=str_replace(['<header>','</header>','<footer>','</footer>'],['<div class="annual-header">','</div>','<div class="annual-footer">','</div>'],$body);
            $pdf->WriteHTML('<div>'.$body.'</div>',\Mpdf\HTMLParserMode::HTML_BODY);$first=false;
        }
        return $pdf->Output('','S');
    }
}
