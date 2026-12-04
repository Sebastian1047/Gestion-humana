<?php
declare(strict_types=1);
require_once __DIR__ . '/PeriodoRules.php';

/** Vista de impresión: no cambia movimientos, cantidades, fechas ni firmas guardadas. */
final class ComprobanteAnualData
{
    public static function formalEntries(array $periods, int $deliveryYear): array
    {
        $entries = [];
        foreach ($periods as $entry) {
            $record = $entry['registro'];
            if (!$record) continue;
            $due = PeriodoRules::schedule($record['anio'], $record['periodo']);
            if ($due['anio'] !== $deliveryYear || $due['mes'] !== $entry['mesEntrega']) continue;
            $moves = $record['movimientos'] ?? [];
            foreach ($moves as $formalIndex => $formal) {
                // Diciembre puede formalizarse en enero siguiente; el año se define por la programación.
                if ($formal['tipo'] !== 'normal') continue;
                $items = []; $notes = []; $seen = []; $included = []; $carnet = false;
                foreach ($moves as $index => $source) {
                    if ($index > $formalIndex) continue;
                    if (isset($seen[$source['id']])) continue;
                    $seen[$source['id']] = true; $included[] = $source;
                    $carnet = $carnet || $source['carnet'];
                    if (trim($source['observaciones']) !== '' && !in_array($source['observaciones'], $notes, true)) $notes[] = $source['observaciones'];
                    foreach ($source['articulos'] as $a) {
                        $id = $a['id'];
                        $items[$id] ??= ['id' => $id, 'tallas' => [], 'cantidad' => 0, 'fechas' => []];
                        $items[$id]['cantidad'] += $a['cantidad'];
                        if (!in_array($a['talla'], $items[$id]['tallas'], true)) $items[$id]['tallas'][] = $a['talla'];
                        if (!in_array($source['fecha'], $items[$id]['fechas'], true)) $items[$id]['fechas'][] = $source['fecha'];
                    }
                }
                $order = array_flip(array_keys(PeriodoRules::CATALOG));
                $items = array_values($items);
                usort($items, static fn($a, $b) => $order[$a['id']] <=> $order[$b['id']]);
                $consolidated = $record; $consolidated['movimientos'] = $included;
                // La fecha fija solo se imprime cuando la base respalda el cierre completo.
                if (!PeriodoRules::completeCoverage($consolidated)
                    || empty($formal['firmaTrabajador']) || empty($formal['firmaEncargado'])) continue;
                $entries[] = $entry + [
                    'formal' => $formal,
                    'fechaImpresion' => [4 => 'abril/30', 8 => 'agosto/30', 12 => 'diciembre/20'][$due['mes']],
                    'articulos' => $items,
                    'observaciones' => implode("\n", $notes),
                    'carnet' => $carnet,
                    'requiereRevision' => false
                ];
            }
        }
        return $entries;
    }
}
