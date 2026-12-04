<?php
declare(strict_types=1);

/** Dominio puro del banco de pruebas. No abre conexiones ni escribe archivos. */
final class PeriodoRules
{
    public const CATALOG = [
        'camisa' => ['Camibuso', 1], 'camisa_oxford' => ['Camisa Oxford', 1], 'camisa_polo' => ['Camisa Polo', 1],
        'pantalon' => ['Pantalón', 2], 'sudadera' => ['Sudadera', 2], 'jean' => ['Jean', 2], 'overol' => ['Overol', 2],
        'zapatos_seguridad' => ['Zapatos de seguridad', 3], 'zapatos' => ['Zapatos', 3], 'botas' => ['Botas', 3]
    ];

    public static function date(string $value): array
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m) ||
            !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || (int)$m[1] < 2019 || (int)$m[1] > 2100) {
            throw new DomainException('Fecha inválida (2019–2100).');
        }
        return [(int)$m[1], (int)$m[2], (int)ceil((int)$m[2] / 4)];
    }

    public static function schedule(int $year, int $period): array
    {
        if ($year < 2020 || $year > 2100 || $period < 1 || $period > 3) throw new DomainException('Año o periodo de cobertura inválido.');
        $deliveryYear = $period === 1 ? $year - 1 : $year;
        $month = [1 => 12, 2 => 4, 3 => 8][$period];
        $scheduled = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $deliveryYear, $month, $month === 12 ? 20 : 30));
        return ['anio' => $deliveryYear, 'mes' => $month, 'fecha' => $scheduled->format('Y-m-d')];
    }

    public static function deliveryPeriods(int $year): array
    {
        if ($year < 2020 || $year > 2099) throw new DomainException('Año de entrega inválido (2020–2099).');
        return [
            ['anio' => $year, 'periodo' => 2, 'mesEntrega' => 4],
            ['anio' => $year, 'periodo' => 3, 'mesEntrega' => 8],
            ['anio' => $year + 1, 'periodo' => 1, 'mesEntrega' => 12]
        ];
    }

    public static function nextPeriod(int $year, int $period): array
    {
        self::schedule($year, $period);
        $next = ['anio' => $period === 3 ? $year + 1 : $year, 'periodo' => $period === 3 ? 1 : $period + 1];
        self::schedule($next['anio'], $next['periodo']);
        return $next;
    }

    public static function validateSizes($items): array
    {
        if (!is_array($items) || !array_is_list($items) || count($items) !== 3) throw new DomainException('Selecciona una prenda con talla por cada uno de los tres grupos.');
        $groups = []; $clean = [];
        foreach ($items as $item) {
            $id = $item['id'] ?? null; $size = $item['talla'] ?? null; $gender = $item['genero'] ?? null;
            if (!is_string($id) || !isset(self::CATALOG[$id]) || in_array($id, ['camisa_oxford', 'camisa_polo'], true)) throw new DomainException('Prenda no disponible para la próxima entrega.');
            $group = self::CATALOG[$id][1];
            $sizes = $group === 1 ? ['XS','S','M','L','XL','XXL','XXXL'] : array_map('strval', $group === 2 ? range(4,46,2) : range(34,45));
            if (isset($groups[$group]) || !in_array($size, $sizes, true) || !in_array($gender, ['M','F'], true)) throw new DomainException('Revisa la prenda, la talla y el tallaje de cada grupo.');
            $groups[$group] = true; $clean[] = ['id' => $id, 'talla' => $size, 'genero' => $gender];
        }
        usort($clean, static fn($a,$b) => self::CATALOG[$a['id']][1] <=> self::CATALOG[$b['id']][1]);
        return $clean;
    }

    public static function totals(array $record): array
    {
        $totals = [];
        foreach ($record['movimientos'] ?? [] as $move) foreach ($move['articulos'] as $a) {
            $totals[$a['id']] = ($totals[$a['id']] ?? 0) + $a['cantidad'];
        }
        return $totals;
    }

    public static function completeCoverage(array $record): bool
    {
        $groups = []; $totals = self::totals($record);
        foreach ($record['plan'] ?? [] as $id => $plan) {
            $groups[self::CATALOG[$id][1]] = true;
            if (($totals[$id] ?? 0) !== $plan['cantidad']) return false;
        }
        return count($groups) === 3;
    }

    public const LOCKED_MESSAGE = 'Entrega cerrada con las firmas del trabajador y del encargado. Solo permite consulta e impresión; sus datos y firmas no se pueden modificar.';

    public static function pendingGroups(array $record): array
    {
        $given=self::totals($record);$covered=[];
        foreach($record['plan']??[] as $id=>$p)if(($given[$id]??0)>=$p['cantidad'])$covered[self::CATALOG[$id][1]]=true;
        return array_values(array_diff([1,2,3],array_keys($covered)));
    }

    public static function signed(array $move): bool
    {
        $worker = $move['firmaTrabajador'] ?? $move['firma_trabajador'] ?? null;
        $manager = $move['firmaEncargado'] ?? $move['firma_encargado'] ?? null;
        return is_string($worker) && trim($worker) !== '' && is_string($manager) && trim($manager) !== '';
    }

    public static function locked(array $record): bool
    {
        foreach ($record['movimientos'] ?? [] as $move) if (self::signed($move) && ($move['tipo'] === 'normal' || self::completeCoverage($record))) return true;
        return false;
    }

    public static function closed(array $record): bool
    {
        if (self::locked($record)) return true;
        foreach ($record['movimientos'] ?? [] as $move) {
            if ($move['tipo'] === 'normal' || ($move['modalidad'] === 'completo' && self::completeCoverage($record))) return true;
        }
        return false;
    }

    public static function signature($value): string
    {
        if (!is_string($value) || strlen($value) > 400000 ||
            !preg_match('~^data:image/(png|jpeg);base64,([A-Za-z0-9+/=]+)$~D', $value, $m)) {
            throw new DomainException('Se requiere una firma válida de quien recibe.');
        }
        $bytes = base64_decode($m[2], true);
        $info = $bytes === false ? false : @getimagesizefromstring($bytes);
        if (!$info || !in_array($info['mime'], ['image/png', 'image/jpeg'], true) || $info['mime'] !== 'image/' . $m[1] ||
            $info[0] > 3000 || $info[1] > 1500) throw new DomainException('La firma no es una imagen válida.');
        return $value;
    }

    public static function carnetDetails(array $input, bool $historical = false): array
    {
        $reason = $input['carnetMotivo'] ?? ($historical && ($input['carnet'] ?? false) ? 'deterioro' : '');
        $notes = $input['carnetObservaciones'] ?? '';
        if (!is_string($reason) || !is_string($notes)) throw new DomainException('El motivo y las observaciones del carnet deben ser texto.');
        $notes = trim($notes);
        $length = preg_match_all('/./us', $notes);
        if ($length === false || $length > 500) throw new DomainException('Las observaciones del cambio de carnet admiten hasta 500 caracteres.');
        if ($input['carnet']) {
            if (!in_array($reason, ['deterioro', 'perdida'], true)) throw new DomainException('Selecciona un único motivo del cambio de carnet: Deterioro o Pérdida.');
        } elseif ($reason !== '' || $notes !== '') {
            throw new DomainException('No se puede guardar motivo u observaciones de carnet si no hay cambio.');
        }
        return ['motivo' => $reason, 'observaciones' => $notes];
    }

    public static function add(array $records, array $input, array $codes, bool $historical = false): array
    {
        $code = $input['codigo'] ?? '';
        $year = $input['anio'] ?? null; $period = $input['periodo'] ?? null;
        if (!is_string($code) || !in_array($code, $codes, true)) throw new DomainException('Selecciona un colaborador ficticio del banco de pruebas.');
        if (!is_int($year) || $year < 2020 || $year > 2100 || !is_int($period) || $period < 1 || $period > 3) throw new DomainException('Año o periodo inválido.');
        $key = $code . '|' . $year . '|' . $period;
        $record = $records[$key] ?? ['codigo' => $code, 'anio' => $year, 'periodo' => $period, 'plan' => [], 'movimientos' => []];
        $type = $input['tipo'] ?? '';
        $mode = $input['modalidad'] ?? '';
        if (!in_array($type, ['normal', 'adelanto'], true) || !in_array($mode, ['parcial', 'completo'], true)) throw new DomainException('Tipo o modalidad inválidos.');
        if (!$historical && $type==='adelanto' && $mode!=='parcial') throw new DomainException('Solo se permiten adelantos parciales. Para completar los tres grupos registra una entrega normal.');
        if (!$historical && $type==='adelanto' && count(self::pendingGroups($record))<=1) throw new DomainException('Solo falta un grupo. Registra una entrega normal para completarlo.');
        [$y, $month, $p] = self::date((string)($input['fecha'] ?? ''));
        if (self::locked($record)) throw new DomainException(self::LOCKED_MESSAGE);
        if (self::closed($record)) {
            if (!self::completeCoverage($record)) throw new DomainException('Existe una entrega normal anterior incompleta. Requiere revisión; no se puede crear una segunda entrega normal ni repetir las prendas recibidas.');
            throw new DomainException('El periodo ya está completado; no admite otra entrega.');
        }
        foreach ($records as $existing) foreach ($existing['movimientos'] as $existingMove) {
            if (($existingMove['id'] ?? '') === ($input['id'] ?? '')) throw new DomainException('El movimiento ya fue registrado.');
        }
        foreach ($record['movimientos'] as $move) {
            if ($move['tipo'] === 'normal' && $type === 'normal') throw new DomainException('Ya existe una entrega normal para este periodo.');
            if (($move['id'] ?? '') === ($input['id'] ?? '')) throw new DomainException('El movimiento ya fue registrado.');
        }
        if (!is_string($input['id'] ?? null) || !preg_match('/^[a-zA-Z0-9-]{8,80}$/D', $input['id'])) throw new DomainException('Identificador de movimiento inválido.');
        $reason = trim((string)($input['concepto'] ?? ''));
        if ($type === 'normal' && $reason === '') $reason = 'Entrega normal';
        $notes = trim((string)($input['observaciones'] ?? ''));
        if ($reason === '' || strlen($reason) > 1000 || strlen($notes) > 2000) throw new DomainException('Indica un concepto (máximo 1000 bytes) y observaciones de hasta 2000 bytes.');
        if (!in_array($input['genero'] ?? '', ['M', 'F'], true)) throw new DomainException('Selecciona el género.');
        if (!is_bool($input['carnet'] ?? null)) throw new DomainException('Indica si hay cambio de carnet.');
        $card = self::carnetDetails($input, $historical);
        $items = $input['articulos'] ?? [];
        if (!is_array($items) || !array_is_list($items) || count($items) < 1 || count($items) > 10) throw new DomainException('Selecciona al menos una prenda.');
        $totals = self::totals($record); $seen = []; $groups = [];
        foreach ($record['plan'] as $id => $plan) $groups[self::CATALOG[$id][1]] = $id;
        $clean = [];
        foreach ($items as $a) {
            $id = $a['id'] ?? '';
            if (!is_string($id) || !isset(self::CATALOG[$id]) || isset($seen[$id])) throw new DomainException('Artículo inexistente o duplicado.');
            if (!$historical && in_array($id, ['camisa_oxford', 'camisa_polo'], true)) throw new DomainException('Camisa Oxford y Camisa Polo no están disponibles para nuevas entregas.');
            $seen[$id] = true; $group = self::CATALOG[$id][1];
            if (isset($groups[$group]) && $groups[$group] !== $id) throw new DomainException('Solo se permite una opción por grupo, incluyendo las prendas adelantadas.');
            $groups[$group] = $id;
            $qty = $a['cantidad'] ?? 0; $total = $a['prevista'] ?? 0; $size = $a['talla'] ?? '';
            if ($qty !== 1 || $total !== ($record['plan'][$id]['cantidad'] ?? 1)) throw new DomainException('Solo se permite una unidad por prenda y trabajador.');
            $sizes = $group === 1 ? ['XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL'] : array_map('strval', $group === 2 ? range(4, 46, 2) : range(34, 45));
            if (!is_string($size) || !in_array($size, $sizes, true) || !in_array($a['genero'] ?? '', ['M', 'F'], true)) throw new DomainException('Indica talla y género válidos del catálogo para cada prenda.');
            $previous = $record['plan'][$id] ?? null;
            if ($previous && ($previous['cantidad'] !== $total || $previous['talla'] !== $size || $previous['genero'] !== $a['genero'])) throw new DomainException('La cantidad prevista, talla y género reservados no se pueden cambiar al completar.');
            if (($totals[$id] ?? 0) + $qty > $total) throw new DomainException('La entrega supera la cantidad pendiente.');
            $record['plan'][$id] = ['cantidad' => $total, 'talla' => $size, 'genero' => $a['genero']];
            $totals[$id] = ($totals[$id] ?? 0) + $qty;
            $clean[] = ['id' => $id, 'cantidad' => $qty, 'prevista' => $total, 'talla' => $size, 'genero' => $a['genero']];
        }
        if (($type === 'normal' || $mode === 'completo') && count($groups) !== 3) {
            throw new DomainException($type === 'normal'
                ? 'La entrega normal debe completar los tres grupos: camisas, ropa inferior u overol y calzado. Las prendas ya adelantadas se cuentan y no se entregan otra vez.'
                : 'Para un adelanto completo debes cubrir los tres grupos: camisas, ropa inferior u overol y calzado. Si falta un grupo, registra un adelanto parcial.');
        }
        if ($type === 'normal' || $mode === 'completo') {
            foreach ($record['plan'] as $id => $plan) {
                if (($totals[$id] ?? 0) !== $plan['cantidad']) throw new DomainException('La entrega formal o el adelanto completo deben cubrir todas las cantidades previstas.');
            }
        }
        if ($type === 'adelanto' && $mode === 'parcial' && count($groups) === 3) {
            $pending = false;
            foreach ($record['plan'] as $id => $plan) if (($totals[$id] ?? 0) < $plan['cantidad']) $pending = true;
            if (!$pending) throw new DomainException('La entrega completa los tres grupos. Regístrala como entrega normal.');
        }
        $worker = self::signature($input['firmaTrabajador'] ?? null);
        $manager = null;
        if (!($historical && $type === 'adelanto' && empty($input['firmaEncargado']))) {
            try { $manager = self::signature($input['firmaEncargado'] ?? null); }
            catch (DomainException $e) { throw new DomainException('Se requiere una firma válida del encargado.'); }
        }
        $newMove = ['id' => $input['id'], 'tipo' => $type, 'modalidad' => $type === 'normal' ? 'completo' : $mode,
            'fecha' => $input['fecha'], 'concepto' => $reason, 'observaciones' => $notes, 'genero' => $input['genero'], 'carnet' => $input['carnet'],
            'firmaTrabajador' => $worker, 'firmaEncargado' => $manager, 'articulos' => $clean];
        if (array_key_exists('carnetMotivo', $input) || array_key_exists('carnetObservaciones', $input)) {
            $newMove['carnetMotivo'] = $card['motivo'];
            $newMove['carnetObservaciones'] = $card['observaciones'];
        }
        $record['movimientos'][] = $newMove;
        $records[$key] = $record;
        return $records;
    }

    /** Importaciones: reconstruir el agregado desde los movimientos, nunca confiar en acumulados importados. */
    public static function restore($input, array $codes): array
    {
        if (!is_array($input) || count($input) > 100) throw new DomainException('Respaldo inválido o demasiado grande (máximo 100 periodos).');
        $records = []; $ids = []; $count = 0;
        foreach ($input as $key => $record) {
            if (!is_array($record) || !isset($record['codigo'], $record['anio'], $record['periodo'], $record['plan'], $record['movimientos']) ||
                !is_array($record['movimientos']) || !array_is_list($record['movimientos']) || !$record['movimientos'] ||
                $key !== $record['codigo'] . '|' . $record['anio'] . '|' . $record['periodo']) throw new DomainException('Registro principal inválido.');
            foreach ($record['movimientos'] as $move) {
                if (!is_array($move) || ++$count > 300 || isset($ids[$move['id'] ?? ''])) throw new DomainException('Movimientos duplicados o límite de 300 excedido.');
                $ids[$move['id'] ?? ''] = true;
                $records = self::add($records, array_merge($move, ['codigo' => $record['codigo'], 'anio' => $record['anio'], 'periodo' => $record['periodo']]), $codes, true);
            }
            if ($records[$key] != $record) throw new DomainException('El respaldo tiene planes, campos o acumulados inconsistentes.');
        }
        return $records;
    }
}
