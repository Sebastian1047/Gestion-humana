<?php
declare(strict_types=1);
// Solo CLI. Construye ejemplos exclusivamente en una base NUEVA de Codespaces.
// No cambia, importa ni elimina datos de una base que ya exista.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/Controller/DotacionesPruebaRepository.php';

$dest = getenv('GH_DOTACIONES_TEST_DB');
if (!$dest || basename(dirname($dest)) !== 'codex-codespaces-v2' || basename($dest) !== 'gestion_humana.sqlite') {
    fwrite(STDERR, "Usa bash INICIAR_CODESPACES.sh para preparar la DEMO aislada.\n");
    exit(1);
}
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "Se necesita PDO SQLite para iniciar la DEMO.\n");
    exit(1);
}
$lock = fopen($dest . '.init.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('No se pudo bloquear la inicialización.');
$tmp = null;
try {
    clearstatcache(true, $dest);
    if (is_file($dest)) {
        echo "DEMO Codex: se conservan las pruebas ya guardadas.\n";
    } else {
        $tmp = tempnam(dirname($dest), 'seed-');
        if ($tmp === false) throw new RuntimeException('No se pudo crear el archivo temporal.');
        $repo = new DotacionesPruebaRepository($tmp);
        // El JSON original conserva fixtures históricos para las pruebas de
        // compatibilidad. En esta base temporal recién creada no los necesitamos.
        $db = new PDO('sqlite:' . $tmp, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('DELETE FROM historicos');
        $db = null;
        $year = (int)date('Y');
        // Imagen sintética mínima para ejercitar las firmas, NO una firma real.
        $signature = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jL1sAAAAASUVORK5CYII=';
        $items = [
            ['id'=>'camisa','talla'=>'M','genero'=>'M','cantidad'=>1,'prevista'=>1],
            ['id'=>'pantalon','talla'=>'32','genero'=>'M','cantidad'=>1,'prevista'=>1],
            ['id'=>'botas','talla'=>'39','genero'=>'M','cantidad'=>1,'prevista'=>1]
        ];
        // DEMO001 queda libre para probar desde cero. DEMO002 tiene abril
        // y agosto cerrados; DEMO003 tiene un adelanto parcial para diciembre.
        $examples = [
            ['DEMO002',$year,2,'normal',PeriodoRules::schedule($year,2)['fecha'],$items],
            ['DEMO002',$year,3,'adelanto',"$year-06-15",[$items[2]]],
            ['DEMO002',$year,3,'normal',PeriodoRules::schedule($year,3)['fecha'],[$items[0],$items[1]]],
            ['DEMO003',$year+1,1,'adelanto',"$year-10-15",[$items[0]]]
        ];
        foreach ($examples as [$code,$y,$p,$type,$date,$articles]) {
            if ($type === 'normal') {
                $repo->prepareNext(['codigo'=>$code,'anio'=>$y,'periodo'=>$p,'prendas'=>$items],
                    $repo->state()['revision'], 'DEMO');
            }
            $move = ['id'=>bin2hex(random_bytes(16)),'codigo'=>$code,'anio'=>$y,'periodo'=>$p,
                'fecha'=>$date,'tipo'=>$type,'modalidad'=>$type==='normal'?'completo':'parcial',
                'concepto'=>$type==='normal'?'Entrega de ejemplo':'Adelanto parcial de ejemplo',
                'observaciones'=>'Registro ficticio. Las imágenes de firma son sintéticas, sin valor documental.',
                'genero'=>'M','carnet'=>false,'firmaTrabajador'=>$signature,'firmaEncargado'=>$signature,
                'articulos'=>$articles];
            $repo->commit($move, $repo->state()['revision'], 'DEMO');
        }
        if (count($repo->state()['records']) !== 3) throw new RuntimeException('Inicialización incompleta.');
        unset($repo);
        if (!rename($tmp, $dest)) throw new RuntimeException('No se pudo guardar la nueva base DEMO.');
        $tmp = null;
        echo "DEMO Codex: base cuatrimestral creada sin registros antiguos. DEMO001 libre; DEMO002 completado; DEMO003 parcial.\n";
    }
} finally {
    if (is_string($tmp) && is_file($tmp)) unlink($tmp);
    flock($lock, LOCK_UN);
    fclose($lock);
}
