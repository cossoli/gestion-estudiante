<?php

use yii\db\Migration;

/**
 * Tablas de recursos y reservas, que en producción se crearon a mano (no estaban en init.sql).
 * IF NOT EXISTS: en la base de producción no cambia nada; en una instalación nueva las crea.
 */
class m261130_000004_recursos_reservas extends Migration
{
    public function safeUp()
    {
        $this->execute("CREATE TABLE IF NOT EXISTS recursos (
            id_recurso SERIAL PRIMARY KEY,
            nombre VARCHAR(150) NOT NULL,
            cantidad INT NOT NULL DEFAULT 1 CHECK (cantidad >= 1),
            estado VARCHAR(20) NOT NULL DEFAULT 'disponible' CHECK (estado IN ('disponible', 'en_reparacion', 'baja')),
            activo BOOLEAN NOT NULL DEFAULT TRUE)");
        $this->execute("CREATE TABLE IF NOT EXISTS reservas_recursos (
            id_reserva SERIAL PRIMARY KEY,
            id_recurso INT NOT NULL REFERENCES recursos(id_recurso),
            id_docente INT NOT NULL REFERENCES docentes(id_docente),
            id_materia INT REFERENCES materias(id_materia),
            fecha DATE NOT NULL,
            hora_inicio TIME NOT NULL,
            hora_fin TIME NOT NULL,
            aula VARCHAR(100),
            estado VARCHAR(20) NOT NULL DEFAULT 'activa',
            fecha_creacion TIMESTAMP NOT NULL DEFAULT NOW())");
    }

    public function safeDown()
    {
        echo "No se revierte: son tablas en uso.\n";
        return false;
    }
}
