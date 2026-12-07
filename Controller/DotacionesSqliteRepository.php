<?php
declare(strict_types=1);
require_once __DIR__ . '/PeriodoRules.php';
require_once __DIR__ . '/CierreDotacion.php';
require_once __DIR__ . '/MigracionFirmasAdelantos.php';

/** Persistencia local de pruebas. Ninguna conexión empresarial. */
class DotacionesSqliteRepository
{
    private PDO $db;
    public function __construct(?string $file = null)
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) throw new RuntimeException('Inicia la aplicación con INICIAR_DEMO.bat para cargar el motor de la base local.');
        $file ??= getenv('GH_DOTACIONES_TEST_DB') ?: dirname(__DIR__, 2) . '/GestorDocumentosJN_DATOS_PRUEBA/gestion_humana.sqlite';
        if (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0700, true) && !is_dir(dirname($file))) throw new RuntimeException('No se pudo crear la carpeta de la base local.');
        $this->db = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $this->db->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=10000;');
        MigracionFirmasAdelantos::apply($this->db);
        $this->schema();
    }
    private function schema(): void
    {
        $this->db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS db_meta(id INTEGER PRIMARY KEY CHECK(id=1), revision INTEGER NOT NULL DEFAULT 0);
CREATE TABLE IF NOT EXISTS empleados(codigo TEXT PRIMARY KEY, datos TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS historicos(id INTEGER PRIMARY KEY, codigo TEXT NOT NULL REFERENCES empleados(codigo), datos TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS tallas_programadas(codigo TEXT NOT NULL REFERENCES empleados(codigo),anio INTEGER NOT NULL CHECK(anio BETWEEN 2020 AND 2100),periodo INTEGER NOT NULL CHECK(periodo BETWEEN 1 AND 3),prendas TEXT NOT NULL,origen TEXT NOT NULL CHECK(origen IN ('preparada','replicada')),origen_anio INTEGER NOT NULL,origen_periodo INTEGER NOT NULL,actualizado_por TEXT NOT NULL,actualizado_en TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(codigo,anio,periodo));
CREATE TABLE IF NOT EXISTS principales(id INTEGER PRIMARY KEY AUTOINCREMENT,codigo TEXT NOT NULL REFERENCES empleados(codigo),anio INTEGER NOT NULL CHECK(anio BETWEEN 2020 AND 2100),periodo INTEGER NOT NULL CHECK(periodo BETWEEN 1 AND 3),UNIQUE(codigo,anio,periodo));
CREATE TABLE IF NOT EXISTS plan_prendas(principal_id INTEGER NOT NULL REFERENCES principales(id),articulo TEXT NOT NULL,grupo INTEGER NOT NULL CHECK(grupo BETWEEN 1 AND 3),talla TEXT NOT NULL,genero TEXT NOT NULL CHECK(genero IN ('M','F')),prevista INTEGER NOT NULL CHECK(prevista BETWEEN 1 AND 99),PRIMARY KEY(principal_id,articulo),UNIQUE(principal_id,grupo));
CREATE TABLE IF NOT EXISTS movimientos(id INTEGER PRIMARY KEY AUTOINCREMENT,principal_id INTEGER NOT NULL REFERENCES principales(id),uid TEXT NOT NULL UNIQUE,tipo TEXT NOT NULL CHECK(tipo IN ('normal','adelanto')),modalidad TEXT NOT NULL CHECK(modalidad IN ('parcial','completo')),fecha TEXT NOT NULL,concepto TEXT NOT NULL,observaciones TEXT NOT NULL,genero TEXT NOT NULL CHECK(genero IN ('M','F')),carnet INTEGER NOT NULL CHECK(carnet IN (0,1)),firma_trabajador TEXT NOT NULL,firma_encargado TEXT,creado_por TEXT NOT NULL,creado_en TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE(id,principal_id),CHECK((tipo='normal' AND modalidad='completo' AND firma_encargado IS NOT NULL) OR (tipo='adelanto')));
CREATE TABLE IF NOT EXISTS movimientos_carnet(movimiento_id INTEGER PRIMARY KEY REFERENCES movimientos(id),motivo TEXT NOT NULL CHECK(motivo IN ('deterioro','perdida')),observaciones TEXT NOT NULL DEFAULT '' CHECK(length(observaciones)<=500));
CREATE UNIQUE INDEX IF NOT EXISTS entrega_formal_unica ON movimientos(principal_id) WHERE tipo='normal';
CREATE TABLE IF NOT EXISTS entregas(movimiento_id INTEGER NOT NULL,principal_id INTEGER NOT NULL,articulo TEXT NOT NULL,cantidad INTEGER NOT NULL CHECK(cantidad BETWEEN 1 AND 99),PRIMARY KEY(movimiento_id,articulo),FOREIGN KEY(movimiento_id,principal_id) REFERENCES movimientos(id,principal_id),FOREIGN KEY(principal_id,articulo) REFERENCES plan_prendas(principal_id,articulo));
CREATE TRIGGER IF NOT EXISTS no_exceder_previsto BEFORE INSERT ON entregas
BEGIN
 SELECT CASE WHEN NEW.cantidad+COALESCE((SELECT SUM(cantidad) FROM entregas WHERE principal_id=NEW.principal_id AND articulo=NEW.articulo),0)>(SELECT prevista FROM plan_prendas WHERE principal_id=NEW.principal_id AND articulo=NEW.articulo) THEN RAISE(ABORT,'Cantidad superior al saldo pendiente') END;
END;
SQL);
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            if (!$this->db->query('SELECT COUNT(*) FROM db_meta')->fetchColumn()) {
                $source = json_decode(file_get_contents(__DIR__ . '/../data/demo.json'), true, 512, JSON_THROW_ON_ERROR);
                $q = $this->db->prepare('INSERT INTO empleados(codigo,datos) VALUES(?,?)');
                foreach ($source['personas'] as $p) $q->execute([$p['codigo'], json_encode($p, JSON_UNESCAPED_UNICODE)]);
                $q = $this->db->prepare('INSERT INTO historicos(id,codigo,datos) VALUES(?,?,?)');
                foreach ($source['dotaciones'] as $r) $q->execute([$r['id'], $r['codigo'], json_encode($r, JSON_UNESCAPED_UNICODE)]);
                $this->db->exec('INSERT INTO db_meta(id,revision) VALUES(1,0)');
            }
            CierreDotacion::schema($this->db);
            $this->db->exec('COMMIT');
        } catch (Throwable $e) { $this->db->exec('ROLLBACK'); throw $e; }
    }
    public function employees(string $search = ''): array
    {
        $people = array_map(static fn($r) => json_decode($r['datos'], true), $this->db->query('SELECT datos FROM empleados ORDER BY codigo')->fetchAll());
        if ($search === '') return $people;
        return array_values(array_filter($people, static fn($p) => stripos($p['codigo'] . ' ' . ($p['nombre_empleado'] ?? $p['nombre']), $search) !== false));
    }
    public function state(): array
    {
        $this->db->beginTransaction();
        try { $result = $this->readState(); $this->db->commit(); return $result; }
        catch (Throwable $e) { $this->db->rollBack(); throw $e; }
    }
    private function readState(): array
    {
        $records = []; $keys = [];
        foreach ($this->db->query('SELECT * FROM principales ORDER BY id') as $p) {
            $key = $p['codigo'] . '|' . $p['anio'] . '|' . $p['periodo']; $keys[$p['id']] = $key;
            $records[$key] = ['codigo' => $p['codigo'], 'anio' => (int)$p['anio'], 'periodo' => (int)$p['periodo'], 'plan' => [], 'movimientos' => []];
        }
        foreach ($this->db->query('SELECT * FROM plan_prendas') as $p) $records[$keys[$p['principal_id']]]['plan'][$p['articulo']] = ['cantidad' => (int)$p['prevista'], 'talla' => $p['talla'], 'genero' => $p['genero']];
        $items = []; $currentSizes = [];
        foreach ($this->db->query('SELECT e.*,p.prevista,p.talla,p.genero FROM entregas e JOIN plan_prendas p ON p.principal_id=e.principal_id AND p.articulo=e.articulo ORDER BY e.rowid') as $a) $items[$a['movimiento_id']][] = ['id' => $a['articulo'], 'cantidad' => (int)$a['cantidad'], 'prevista' => (int)$a['prevista'], 'talla' => $a['talla'], 'genero' => $a['genero']];
        foreach ($this->db->query('SELECT m.*,c.motivo AS carnet_motivo,c.observaciones AS carnet_observaciones FROM movimientos m LEFT JOIN movimientos_carnet c ON c.movimiento_id=m.id ORDER BY m.id') as $m) {
            $records[$keys[$m['principal_id']]]['movimientos'][] = ['id' => $m['uid'], 'tipo' => $m['tipo'], 'modalidad' => $m['modalidad'], 'fecha' => $m['fecha'], 'concepto' => $m['concepto'], 'observaciones' => $m['observaciones'], 'genero' => $m['genero'], 'carnet' => (bool)$m['carnet'], 'carnetMotivo' => $m['carnet'] ? ($m['carnet_motivo'] ?? 'deterioro') : '', 'carnetObservaciones' => $m['carnet_observaciones'] ?? '', 'firmaTrabajador' => $m['firma_trabajador'], 'firmaEncargado' => $m['firma_encargado'], 'articulos' => $items[$m['id']] ?? []];
            $code = $records[$keys[$m['principal_id']]]['codigo'];
            $currentSizes[$code]['genero'] = $m['genero'];
            foreach ($items[$m['id']] ?? [] as $article) {
                $currentSizes[$code]['prendas'][PeriodoRules::CATALOG[$article['id']][1]] = ['id'=>$article['id'],'talla'=>$article['talla'],'genero'=>$article['genero']];
            }
        }
        $prepared = [];
        foreach ($this->db->query('SELECT * FROM tallas_programadas ORDER BY codigo,anio,periodo') as $row) {
            $key = $row['codigo'] . '|' . $row['anio'] . '|' . $row['periodo'];
            $prepared[$key] = ['codigo' => $row['codigo'], 'anio' => (int)$row['anio'], 'periodo' => (int)$row['periodo'], 'prendas' => json_decode($row['prendas'],true,32,JSON_THROW_ON_ERROR), 'origen' => $row['origen'], 'actualizadoPor' => $row['actualizado_por']];
        }
        foreach ($currentSizes as &$profile) $profile['prendas'] = array_values($profile['prendas'] ?? []);
        unset($profile);
        return ['revision' => (int)$this->db->query('SELECT revision FROM db_meta WHERE id=1')->fetchColumn(), 'records' => $records, 'preparadas' => $prepared, 'vigentes' => $currentSizes];
    }
    public function commit(array $move, int $revision, string $user): array
    {
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $state = $this->readState();
            if ($state['revision'] !== $revision) throw new UnexpectedValueException('Los registros cambiaron. Actualiza la página antes de guardar.');
            $codes = array_column($this->employees(), 'codigo');
            $next = PeriodoRules::add($state['records'], $move, $codes);
            if ($move['tipo']==='normal' && !self::hasNextSizes($state, $move['codigo'], $move['anio'], $move['periodo'])) throw new DomainException('Antes de guardar la entrega normal, registra y guarda las tallas de los tres grupos para la próxima entrega.');
            $key = $move['codigo'] . '|' . $move['anio'] . '|' . $move['periodo'];
            $clean = end($next[$key]['movimientos']);
            $q = $this->db->prepare('INSERT INTO principales(codigo,anio,periodo) VALUES(?,?,?) ON CONFLICT(codigo,anio,periodo) DO NOTHING'); $q->execute([$move['codigo'], $move['anio'], $move['periodo']]);
            $q = $this->db->prepare('SELECT id FROM principales WHERE codigo=? AND anio=? AND periodo=?'); $q->execute([$move['codigo'], $move['anio'], $move['periodo']]); $pid = (int)$q->fetchColumn();
            $q = $this->db->prepare('INSERT INTO plan_prendas(principal_id,articulo,grupo,talla,genero,prevista) VALUES(?,?,?,?,?,?) ON CONFLICT(principal_id,articulo) DO NOTHING');
            foreach ($clean['articulos'] as $a) $q->execute([$pid, $a['id'], PeriodoRules::CATALOG[$a['id']][1], $a['talla'], $a['genero'], $a['prevista']]);
            $q = $this->db->prepare('INSERT INTO movimientos(principal_id,uid,tipo,modalidad,fecha,concepto,observaciones,genero,carnet,firma_trabajador,firma_encargado,creado_por) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
            $q->execute([$pid, $clean['id'], $clean['tipo'], $clean['modalidad'], $clean['fecha'], $clean['concepto'], $clean['observaciones'], $clean['genero'], (int)$clean['carnet'], $clean['firmaTrabajador'], $clean['firmaEncargado'], $user]);
            $mid = (int)$this->db->lastInsertId();
            if ($clean['carnet']) {
                $q = $this->db->prepare('INSERT INTO movimientos_carnet(movimiento_id,motivo,observaciones) VALUES(?,?,?)');
                $q->execute([$mid,$clean['carnetMotivo'],$clean['carnetObservaciones']]);
            }
            $q = $this->db->prepare('INSERT INTO entregas(movimiento_id,principal_id,articulo,cantidad) VALUES(?,?,?,?)');
            foreach ($clean['articulos'] as $a) $q->execute([$mid, $pid, $a['id'], $a['cantidad']]);
            CierreDotacion::sealMovement($this->db, $mid);
            if (PeriodoRules::locked($next[$key])) CierreDotacion::seal($this->db, $pid);
            $this->replicateNext($next[$key], $user);
            $this->db->exec('UPDATE db_meta SET revision=revision+1 WHERE id=1');
            $result = $this->readState(); $this->db->exec('COMMIT'); return $result;
        } catch (Throwable $e) { $this->db->exec('ROLLBACK'); throw $e; }
    }
    public static function hasNextSizes(array $state, string $code, int $year, int $period): bool
    {
        $target=PeriodoRules::nextPeriod($year,$period);$key=$code.'|'.$target['anio'].'|'.$target['periodo'];
        $profile=$state['preparadas'][$key]??null;
        try {
            if (($profile['origen']??'')==='preparada') { PeriodoRules::validateSizes($profile['prendas']); return true; }
            if (!empty($state['records'][$key]['movimientos'])) {
                $items=[];foreach($state['records'][$key]['plan'] as $id=>$p)$items[]=['id'=>$id,'talla'=>$p['talla'],'genero'=>$p['genero']];
                PeriodoRules::validateSizes($items);return true;
            }
        } catch (DomainException $e) { return false; }
        return false;
    }
    private function replicateNext(array $record, string $user): void
    {
        if (!PeriodoRules::closed($record) || !PeriodoRules::completeCoverage($record)) return;
        try {
            $target = PeriodoRules::nextPeriod($record['anio'],$record['periodo']);
            $items = [];
            foreach ($record['plan'] as $id => $plan) $items[] = ['id'=>$id,'talla'=>$plan['talla'],'genero'=>$plan['genero']];
            $items = PeriodoRules::validateSizes($items);
        } catch (DomainException $e) { return; }
        $q=$this->db->prepare('SELECT COUNT(*) FROM movimientos m JOIN principales p ON p.id=m.principal_id WHERE p.codigo=? AND p.anio=? AND p.periodo=?');
        $q->execute([$record['codigo'],$target['anio'],$target['periodo']]);
        if ($q->fetchColumn()) return;
        // No sobrescribir tallas preparadas previamente ni alterar entregas iniciadas.
        $q=$this->db->prepare("INSERT OR IGNORE INTO tallas_programadas(codigo,anio,periodo,prendas,origen,origen_anio,origen_periodo,actualizado_por) VALUES(?,?,?,?,'replicada',?,?,?)");
        $q->execute([$record['codigo'],$target['anio'],$target['periodo'],json_encode($items,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$record['anio'],$record['periodo'],$user]);
    }

    public function prepareNext(array $input, int $revision, string $user): array
    {
        $code=$input['codigo']??null;$year=$input['anio']??null;$period=$input['periodo']??null;
        if (!is_string($code) || !is_int($year) || !is_int($period)) throw new DomainException('Colaborador o periodo inválido.');
        $target=PeriodoRules::nextPeriod($year,$period);$items=PeriodoRules::validateSizes($input['prendas']??null);
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $state=$this->readState();
            if ($state['revision']!==$revision) throw new UnexpectedValueException('Los registros cambiaron. Actualiza la página antes de guardar.');
            $q=$this->db->prepare('SELECT COUNT(*) FROM empleados WHERE codigo=?');$q->execute([$code]);
            if (!$q->fetchColumn()) throw new DomainException('Selecciona un colaborador registrado.');
            $key=$code.'|'.$target['anio'].'|'.$target['periodo'];
            $source=$state['records'][$code.'|'.$year.'|'.$period]??null;
            if ($source && PeriodoRules::closed($source)) {
                if (self::periodState($source)!=='Completado' || ($input['editar']??false)!==true) throw new DomainException('Esta entrega está cerrada. Utiliza «Editar próxima entrega» para modificar únicamente las tallas futuras ya guardadas.');
                $selected=PeriodoRules::schedule($year,$period);
                foreach($state['records'] as $other) {
                    if($other['codigo']!==$code || empty($other['movimientos']))continue;
                    $due=PeriodoRules::schedule($other['anio'],$other['periodo']);
                    if($due['anio']*12+$due['mes']>$selected['anio']*12+$selected['mes'])throw new DomainException('Solo puedes editar las tallas futuras desde la última entrega registrada de esta persona. Las entregas anteriores son de consulta.');
                }
                $profile=$state['preparadas'][$key]??null;
                // Compatibilidad con entregas anteriores a la preparación obligatoria.
                // El perfil futuro se crea aparte; el movimiento firmado no se modifica.
                if ($profile) PeriodoRules::validateSizes($profile['prendas']);
            } elseif (($input['editar']??false)===true) throw new DomainException('La edición posterior solo está disponible desde una entrega completada.');
            if (!empty($state['records'][$key]['movimientos'])) {
                if (PeriodoRules::closed($state['records'][$key])) throw new DomainException('La próxima entrega ya está cerrada. Sus tallas se conservan.');
                $byGroup=[];foreach($items as $a)$byGroup[PeriodoRules::CATALOG[$a['id']][1]]=$a;
                foreach($state['records'][$key]['plan'] as $id=>$plan) {
                    $a=$byGroup[PeriodoRules::CATALOG[$id][1]];
                    if($a['id']!==$id || $a['talla']!==$plan['talla'] || $a['genero']!==$plan['genero']) throw new DomainException('Conserva las prendas y tallas ya reservadas de la próxima entrega; completa solo los grupos faltantes.');
                }
            }
            $q=$this->db->prepare("INSERT INTO tallas_programadas(codigo,anio,periodo,prendas,origen,origen_anio,origen_periodo,actualizado_por) VALUES(?,?,?,?,'preparada',?,?,?) ON CONFLICT(codigo,anio,periodo) DO UPDATE SET prendas=excluded.prendas,origen='preparada',origen_anio=excluded.origen_anio,origen_periodo=excluded.origen_periodo,actualizado_por=excluded.actualizado_por,actualizado_en=CURRENT_TIMESTAMP");
            $q->execute([$code,$target['anio'],$target['periodo'],json_encode($items,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$year,$period,$user]);
            $this->db->exec('UPDATE db_meta SET revision=revision+1 WHERE id=1');
            $result=$this->readState();$this->db->exec('COMMIT');return $result;
        } catch (Throwable $e) { $this->db->exec('ROLLBACK');throw $e; }
    }

    public function annual(string $code, int $deliveryYear): array
    {
        $records = $this->state()['records'];
        return array_map(static function ($target) use ($records, $code) {
            $key = $code . '|' . $target['anio'] . '|' . $target['periodo'];
            return $target + ['registro' => $records[$key] ?? null];
        }, PeriodoRules::deliveryPeriods($deliveryYear));
    }

    public function history(string $code): array
    {
        $q = $this->db->prepare('SELECT datos FROM historicos WHERE codigo=? ORDER BY id DESC'); $q->execute([$code]);
        $rows = array_map(static fn($r) => json_decode($r['datos'], true), $q->fetchAll());
        $q = $this->db->prepare('SELECT p.*,MAX(m.fecha) AS fecha,MAX(m.creado_por) AS usuario FROM principales p JOIN movimientos m ON m.principal_id=p.id WHERE p.codigo=? GROUP BY p.id ORDER BY p.anio DESC,p.periodo DESC'); $q->execute([$code]);
        $principals = $q->fetchAll(); $state = $this->state(); $current = [];
        foreach ($principals as $p) {
            $r = $state['records'][$code . '|' . $p['anio'] . '|' . $p['periodo']]; $last = end($r['movimientos']);
            $row = ['id' => (int)$p['id'], 'es_periodo' => true, 'codigo' => $code, 'anio' => (int)$p['anio'], 'periodo' => (int)$p['periodo'], 'fecha_entrega' => $p['fecha'], 'fechas_movimientos' => array_column($r['movimientos'], 'fecha'), 'creado_por' => $p['usuario'], 'completado' => PeriodoRules::closed($r) && PeriodoRules::completeCoverage($r), 'estado_revision' => 'Entrega anterior incompleta', 'requiere_revision' => (PeriodoRules::closed($r) && !PeriodoRules::completeCoverage($r)), 'firma_trabajador' => $last['firmaTrabajador'], 'firma_encargado' => $last['firmaEncargado']];
            $row['estado'] = self::periodState($r);
            foreach ($r['plan'] as $id => $plan) { $row[$id] = 1; $row[$id . '_talla'] = $plan['talla']; }
            $current[] = $row;
        }
        return array_merge($current, $rows);
    }
    public static function periodState(?array $record): string
    {
        if (empty($record['movimientos'])) return 'Pendiente';
        if (PeriodoRules::closed($record) && PeriodoRules::completeCoverage($record)) return 'Completado';
        return 'Adelantado parcialmente';
    }
    public function deliveryYears(): array
    {
        $years = [(int)date('Y')];
        foreach ($this->db->query('SELECT anio,periodo FROM principales') as $r) $years[] = (int)$r['anio'] - ((int)$r['periodo'] === 1 ? 1 : 0);
        foreach ($this->db->query('SELECT datos FROM historicos') as $r) {
            $data = json_decode($r['datos'], true);
            if (preg_match('/^([0-9]{4})-/', (string)($data['fecha_entrega'] ?? ''), $m)) $years[] = (int)$m[1];
        }
        $years = array_values(array_unique($years)); rsort($years); return $years;
    }
    public function filteredHistory(string $code, ?int $year = null, ?int $month = null, ?string $from = null, ?string $to = null): array
    {
        $rows = array_values(array_filter($this->history($code), static function ($r) use ($year, $month, $from, $to) {
            if (!empty($r['es_periodo'])) {
                $schedule = PeriodoRules::schedule((int)$r['anio'], (int)$r['periodo']);
                $deliveryYear = $schedule['anio']; $deliveryMonth = $schedule['mes'];
            } else {
                $deliveryYear = (int)substr($r['fecha_entrega'] ?? '', 0, 4);
                $deliveryMonth = (int)substr($r['fecha_entrega'] ?? '', 5, 2);
            }
            if ($year !== null && $deliveryYear !== $year) return false;
            if ($month !== null && $deliveryMonth !== $month) return false;
            return $from === null || $to === null || count(array_filter($r['fechas_movimientos'] ?? [$r['fecha_entrega']], static fn($d) => $d >= $from && $d <= $to)) > 0;
        }));
        // Ausencia de registro también es un pendiente. Estas filas son solo
        // resultados de consulta: nunca se guardan como movimientos ni firmas.
        $person = null;
        foreach ($this->employees() as $candidate) if ($candidate['codigo'] === $code) { $person = $candidate; break; }
        $active = $person !== null && (!array_key_exists('activo', $person) || (bool)$person['activo']) && empty($person['retirado']);
        if ($active && $year !== null && $from === null && $to === null) {
            foreach (PeriodoRules::deliveryPeriods($year) as $target) {
                if ($month !== null && $target['mesEntrega'] !== $month) continue;
                $exists = false;
                foreach ($rows as $row) {
                    $rowMonth = !empty($row['es_periodo']) ? PeriodoRules::schedule((int)$row['anio'], (int)$row['periodo'])['mes'] : (int)substr($row['fecha_entrega'] ?? '', 5, 2);
                    if ($rowMonth === $target['mesEntrega']) { $exists = true; break; }
                }
                if (!$exists) $rows[] = ['id'=>0,'es_periodo'=>true,'sin_registro'=>true,'codigo'=>$code,'anio'=>$target['anio'],'periodo'=>$target['periodo'],'fecha_entrega'=>null,'creado_por'=>null,'completado'=>false,'requiere_revision'=>false,'firma_trabajador'=>null,'firma_encargado'=>null];
            }
        }
        foreach ($rows as &$row) {
            if (!isset($row['estado'])) {
                if (!empty($row['sin_registro'])) $row['estado'] = 'Pendiente';
                else {
                    $groups=[];
                    foreach (PeriodoRules::CATALOG as $id=>$catalog) if (!empty($row[$id])) $groups[$catalog[1]]=true;
                    $row['estado'] = count($groups)===3 ? 'Completado' : 'Adelantado parcialmente';
                }
            }
        }
        unset($row);
        return $rows;
    }
    public function listing(string $search = '', ?string $from = null, ?string $to = null, ?int $year = null, ?int $month = null): array
    {
        $people = $this->employees($search); $out = [];
        foreach ($people as $p) {
            $rows = $this->filteredHistory($p['codigo'], $year, $month, $from, $to);
            if (!$rows) continue;
            $p['total_registros'] = count($rows); $p['ultima_entrega'] = max(array_column($rows, 'fecha_entrega'));
            $p['registros_sin_firma'] = count(array_filter($rows, static fn($r) => empty($r['firma_trabajador']) && empty($r['firma_encargado'])));
            $p['registros_sin_firma_trabajador'] = count(array_filter($rows, static fn($r) => empty($r['firma_trabajador'])));
            $p['registros_sin_firma_encargado'] = count(array_filter($rows, static fn($r) => empty($r['firma_encargado'])));
            $p['entregas_sin_registro'] = count(array_filter($rows, static fn($r) => !empty($r['sin_registro'])));
            $p['resumen_entregas'] = array_map(static function ($r) {
                $schedule = !empty($r['es_periodo']) ? PeriodoRules::schedule((int)$r['anio'], (int)$r['periodo']) : ['anio'=>(int)substr($r['fecha_entrega'] ?? '',0,4),'mes'=>(int)substr($r['fecha_entrega'] ?? '',5,2)];
                return ['anio_entrega'=>$schedule['anio'],'mes_entrega'=>$schedule['mes'],'estado'=>$r['estado'],'firma_trabajador'=>!empty($r['firma_trabajador']),'firma_encargado'=>!empty($r['firma_encargado'])];
            }, $rows);
            $out[] = $p;
        }
        return $out;
    }
    public function historic(int $id): ?array
    {
        $q = $this->db->prepare('SELECT datos FROM historicos WHERE id=?'); $q->execute([$id]); $value = $q->fetchColumn(); return $value === false ? null : json_decode($value, true);
    }
}
