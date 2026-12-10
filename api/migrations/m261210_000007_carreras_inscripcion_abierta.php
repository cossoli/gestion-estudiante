<?php

use yii\db\Migration;

/**
 * Separa "la carrera se dicta" (activa: materias, cursadas, mesas, actas) de
 * "la carrera recibe inscripciones nuevas" (inscripcion_abierta).
 * Profesorado de Educación Primaria: se termina, no abre cohorte nueva -> inscripción cerrada.
 * Los alumnos que ya la cursan siguen igual.
 */
class m261210_000007_carreras_inscripcion_abierta extends Migration
{
    public function safeUp()
    {
        $this->execute("ALTER TABLE carreras ADD COLUMN IF NOT EXISTS inscripcion_abierta BOOLEAN NOT NULL DEFAULT TRUE");
        $this->execute("UPDATE carreras SET inscripcion_abierta = FALSE WHERE activa IS NOT TRUE");
        $this->execute("UPDATE carreras SET inscripcion_abierta = FALSE WHERE nombre_carrera ILIKE '%primaria%'");
    }

    public function safeDown()
    {
        $this->dropColumn('carreras', 'inscripcion_abierta');
    }
}
