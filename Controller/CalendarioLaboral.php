<?php
 declare(strict_types=1);
/** Lunes a sábado. Festivos nacionales: Ley 51/1983 y Ley 2578/2026, art. 6.
 * Fuentes: https://www.funcionpublica.gov.co/eva/gestornormativo/norma_pdf.php?i=4954
 * https://www.alcaldiabogota.gov.co/sisjur/normas/Norma1.jsp?i=193309
 * No consulta servicios externos ni modifica bases de datos.
 */
final class CalendarioLaboral
{
    public static function holidays(int $year): array
    {
        static $cache=[];
        if(isset($cache[$year]))return $cache[$year];
        $dates=[];$make=static fn(int $m,int $d)=>new DateTimeImmutable(sprintf('%04d-%02d-%02d',$year,$m,$d),new DateTimeZone('UTC'));
        foreach([[1,1],[5,1],[7,20],[8,7],[12,8],[12,25]] as [$m,$d])$dates[]=$make($m,$d)->format('Y-m-d');
        $monday=static fn(DateTimeImmutable $d)=>$d->modify('+'.((8-(int)$d->format('N'))%7).' days');
        foreach([[1,6],[3,19],[6,29],[8,15],[10,12],[11,1],[11,11]] as [$m,$d])$dates[]=$monday($make($m,$d))->format('Y-m-d');
        // Pascua gregoriana (Meeus/Jones/Butcher); no depende del huso horario del servidor.
        $a=$year%19;$b=intdiv($year,100);$c=$year%100;$d=intdiv($b,4);$e=$b%4;$f=intdiv($b+8,25);$g=intdiv($b-$f+1,3);
        $h=(19*$a+$b-$d-$g+15)%30;$i=intdiv($c,4);$k=$c%4;$l=(32+2*$e+2*$i-$h-$k)%7;$n=intdiv($a+11*$h+22*$l,451);
        $month=intdiv($h+$l-7*$n+114,31);$day=($h+$l-7*$n+114)%31+1;$easter=$make($month,$day);
        foreach([-3,-2,43,64,71] as $offset)$dates[]=$easter->modify(($offset>=0?'+':'').$offset.' days')->format('Y-m-d');
        if($year>=2026)$dates[]=$monday($make(7,9))->format('Y-m-d');
        $dates=array_values(array_unique($dates));sort($dates);return $cache[$year]=$dates;
    }
    public static function isBusinessDay(DateTimeImmutable $date): bool
    {
        return $date->format('N')!=='7'&&!in_array($date->format('Y-m-d'),self::holidays((int)$date->format('Y')),true);
    }
    public static function adjust(DateTimeImmutable $date,int $direction): DateTimeImmutable
    {
        if(!in_array($direction,[-1,1],true))throw new InvalidArgumentException('Dirección inválida.');
        while(!self::isBusinessDay($date))$date=$date->modify($direction===1?'+1 day':'-1 day');return $date;
    }
}
