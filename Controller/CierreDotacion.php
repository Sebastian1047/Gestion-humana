<?php
declare(strict_types=1);

/** Cierre persistente de la entrega y sus movimientos, sin afectar las tallas futuras. */
final class CierreDotacion
{
    public static function schema(PDO $db): void
    {
        $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS cierres_dotacion(
 principal_id INTEGER PRIMARY KEY REFERENCES principales(id),
 cerrado_en TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TRIGGER IF NOT EXISTS cierre_dotacion_validar BEFORE INSERT ON cierres_dotacion
WHEN NOT EXISTS(SELECT 1 FROM movimientos WHERE principal_id=NEW.principal_id
 AND COALESCE(TRIM(firma_trabajador),'')<>'' AND COALESCE(TRIM(firma_encargado),'')<>'')
BEGIN SELECT RAISE(ABORT,'El cierre requiere las firmas del trabajador y del encargado'); END;
CREATE TRIGGER IF NOT EXISTS cierre_dotacion_no_editar BEFORE UPDATE ON cierres_dotacion
BEGIN SELECT RAISE(ABORT,'La entrega firmada esta cerrada: solo consulta e impresion'); END;
CREATE TRIGGER IF NOT EXISTS cierre_dotacion_no_borrar BEFORE DELETE ON cierres_dotacion
BEGIN SELECT RAISE(ABORT,'La entrega firmada esta cerrada: solo consulta e impresion'); END;
SQL);
        // Proteger también las entregas firmadas antes de incorporar este control.
        $db->exec("INSERT OR IGNORE INTO cierres_dotacion(principal_id) SELECT DISTINCT m.principal_id FROM movimientos m WHERE COALESCE(TRIM(m.firma_trabajador),'')<>'' AND COALESCE(TRIM(m.firma_encargado),'')<>'' AND (m.tipo='normal' OR ((SELECT COUNT(DISTINCT grupo) FROM plan_prendas WHERE principal_id=m.principal_id)=3 AND NOT EXISTS(SELECT 1 FROM plan_prendas p WHERE p.principal_id=m.principal_id AND p.prevista<>(SELECT COALESCE(SUM(e.cantidad),0) FROM entregas e WHERE e.principal_id=p.principal_id AND e.articulo=p.articulo))))");
        $checks = [
            'principales' => ['old' => 'OLD.id', 'new' => 'NEW.id'],
            'plan_prendas' => ['old' => 'OLD.principal_id', 'new' => 'NEW.principal_id'],
            'movimientos' => ['old' => 'OLD.principal_id', 'new' => 'NEW.principal_id'],
            'entregas' => ['old' => 'OLD.principal_id', 'new' => 'NEW.principal_id'],
            'movimientos_carnet' => [
                'old' => '(SELECT principal_id FROM movimientos WHERE id=OLD.movimiento_id)',
                'new' => '(SELECT principal_id FROM movimientos WHERE id=NEW.movimiento_id)',
            ],
        ];
        foreach ($checks as $table => $refs) {
            foreach (['INSERT', 'UPDATE', 'DELETE'] as $operation) {
                $parts = [];
                if ($operation !== 'INSERT') $parts[] = 'EXISTS(SELECT 1 FROM cierres_dotacion WHERE principal_id=' . $refs['old'] . ')';
                if ($operation !== 'DELETE') $parts[] = 'EXISTS(SELECT 1 FROM cierres_dotacion WHERE principal_id=' . $refs['new'] . ')';
                if ($table === 'principales' && $operation === 'INSERT') {
                    // INSERT OR REPLACE tampoco puede reemplazar la cabecera por su clave única.
                    $parts[] = 'EXISTS(SELECT 1 FROM principales p JOIN cierres_dotacion c ON c.principal_id=p.id WHERE p.codigo=NEW.codigo AND p.anio=NEW.anio AND p.periodo=NEW.periodo)';
                }
                // Identificadores internos constantes, nunca provenientes de la solicitud.
                $db->exec('CREATE TRIGGER IF NOT EXISTS cierre_' . $table . '_' . strtolower($operation) .
                    ' BEFORE ' . $operation . ' ON ' . $table . ' WHEN ' . implode(' OR ', $parts) .
                    " BEGIN SELECT RAISE(ABORT,'La entrega firmada esta cerrada: solo consulta e impresion'); END;");
            }
        }
        self::movementSchema($db);
    }

    private static function movementSchema(PDO $db): void
    {
        $db->exec("CREATE TABLE IF NOT EXISTS cierres_movimiento(movimiento_id INTEGER PRIMARY KEY REFERENCES movimientos(id)); INSERT OR IGNORE INTO cierres_movimiento SELECT id FROM movimientos WHERE COALESCE(TRIM(firma_trabajador),'')<>'' AND COALESCE(TRIM(firma_encargado),'')<>''");
        foreach (['UPDATE','DELETE'] as $op) {
            $db->exec("CREATE TRIGGER IF NOT EXISTS sello_movimiento_{$op} BEFORE {$op} ON cierres_movimiento BEGIN SELECT RAISE(ABORT,'El movimiento firmado es de solo consulta'); END");
            foreach (['movimientos'=>'OLD.id','entregas'=>'OLD.movimiento_id','movimientos_carnet'=>'OLD.movimiento_id'] as $table=>$id) {
                $condition="EXISTS(SELECT 1 FROM cierres_movimiento WHERE movimiento_id=$id)";
                if($op==='UPDATE')$condition.=" OR EXISTS(SELECT 1 FROM cierres_movimiento WHERE movimiento_id=".($table==='movimientos'?'NEW.id':'NEW.movimiento_id').")";
                $db->exec("CREATE TRIGGER IF NOT EXISTS sello_{$table}_{$op} BEFORE {$op} ON {$table} WHEN {$condition} BEGIN SELECT RAISE(ABORT,'El movimiento firmado es de solo consulta'); END");
            }
            foreach(['principales'=>'OLD.id','plan_prendas'=>'OLD.principal_id'] as $table=>$pid) {
                $db->exec("CREATE TRIGGER IF NOT EXISTS sello_cabecera_{$table}_{$op} BEFORE {$op} ON {$table} WHEN EXISTS(SELECT 1 FROM movimientos m JOIN cierres_movimiento c ON c.movimiento_id=m.id WHERE m.principal_id={$pid}) BEGIN SELECT RAISE(ABORT,'Las prendas y los datos firmados se conservan'); END");
            }
        }
        foreach (['entregas','movimientos_carnet'] as $table) $db->exec("CREATE TRIGGER IF NOT EXISTS sello_{$table}_INSERT BEFORE INSERT ON {$table} WHEN EXISTS(SELECT 1 FROM cierres_movimiento WHERE movimiento_id=NEW.movimiento_id) BEGIN SELECT RAISE(ABORT,'El movimiento firmado es de solo consulta'); END");
    }

    public static function sealMovement(PDO $db, int $id): void
    {
        $q=$db->prepare("INSERT OR IGNORE INTO cierres_movimiento SELECT id FROM movimientos WHERE id=? AND COALESCE(TRIM(firma_trabajador),'')<>'' AND COALESCE(TRIM(firma_encargado),'')<>''");$q->execute([$id]);
    }

    public static function seal(PDO $db, int $principalId): void
    {
        $q = $db->prepare('INSERT INTO cierres_dotacion(principal_id) VALUES(?)');
        $q->execute([$principalId]);
    }
}
