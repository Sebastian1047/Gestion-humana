<?php
declare(strict_types=1);
final class MigracionFirmasAdelantos
{
    public static function apply(PDO $db): void
    {
        $sql = $db->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='movimientos'")->fetchColumn();
        if (!$sql || !str_contains($sql, "tipo='adelanto' AND firma_encargado IS NULL")) return;
        $db->exec('PRAGMA foreign_keys=OFF; BEGIN IMMEDIATE');
        try {
            $sql = $db->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='movimientos'")->fetchColumn();
            if (!str_contains($sql, "tipo='adelanto' AND firma_encargado IS NULL")) { $db->exec('COMMIT'); return; }
            $triggers = $db->query("SELECT name,sql FROM sqlite_master WHERE type='trigger' AND sql IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
            $indexes = $db->query("SELECT sql FROM sqlite_master WHERE type='index' AND tbl_name='movimientos' AND sql IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($triggers as $t) $db->exec('DROP TRIGGER "'.str_replace('"','""',$t['name']).'"');
            $replacement = preg_replace('/^CREATE TABLE(?: IF NOT EXISTS)? movimientos/i', 'CREATE TABLE movimientos_firmas_nuevo', $sql);
            if ($replacement === $sql) throw new RuntimeException('No se pudo preparar la migración de firmas.');
            $replacement = str_replace("tipo='adelanto' AND firma_encargado IS NULL", "tipo='adelanto'", $replacement);
            $db->exec($replacement);
            $db->exec('INSERT INTO movimientos_firmas_nuevo SELECT * FROM movimientos');
            $db->exec('DROP TABLE movimientos; ALTER TABLE movimientos_firmas_nuevo RENAME TO movimientos');
            foreach ($indexes as $index) $db->exec($index);
            foreach ($triggers as $t) $db->exec($t['sql']);
            if ($db->query('PRAGMA foreign_key_check')->fetch()) throw new RuntimeException('La migración no conserva las relaciones.');
            $db->exec('COMMIT');
        } catch (Throwable $e) { $db->exec('ROLLBACK'); throw $e; }
        finally { $db->exec('PRAGMA foreign_keys=ON'); }
    }
}
