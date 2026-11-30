<?php

use yii\db\Migration;

/**
 * Esquema base del sistema (equivale a db/init.sql: tablas + carreras y materias iniciales).
 *
 * En la base que YA está en producción esta migración NO se ejecuta: se marca como aplicada con
 *     php yii migrate/mark m261130_000001_esquema_base
 * En una instalación nueva (base vacía) se ejecuta normalmente con `php yii migrate`.
 */
class m261130_000001_esquema_base extends Migration
{
    public function safeUp()
    {
        if ($this->db->getTableSchema('mesas_finales', true) !== null) {
            echo "    > Las tablas ya existen: se omite el esquema base.\n";
            echo "      (Usá `php yii migrate/mark m261130_000001_esquema_base` en una base existente.)\n";
            return true;
        }
        // PDO::exec admite varias sentencias SQL en una sola llamada (execute() no)
        $this->db->open();
        $this->db->pdo->exec(file_get_contents(__DIR__ . '/sql/esquema_base.sql'));
    }

    public function safeDown()
    {
        echo "El esquema base no se revierte (borraría todos los datos).\n";
        return false;
    }
}
