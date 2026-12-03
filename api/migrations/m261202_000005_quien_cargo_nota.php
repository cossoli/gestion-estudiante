<?php

use yii\db\Migration;

/**
 * Una materia puede tener varios docentes y todos pueden cargar notas:
 * se guarda quién cargó cada resultado (cursadas y finales) y cuándo.
 */
class m261202_000005_quien_cargo_nota extends Migration
{
    public function safeUp()
    {
        foreach (['cursadas', 'inscripciones_mesas'] as $tabla) {
            $this->addColumn($tabla, 'cargado_por', $this->string(150)->null());
            $this->addColumn($tabla, 'fecha_carga', $this->timestamp()->null());
        }
    }

    public function safeDown()
    {
        foreach (['cursadas', 'inscripciones_mesas'] as $tabla) {
            $this->dropColumn($tabla, 'fecha_carga');
            $this->dropColumn($tabla, 'cargado_por');
        }
    }
}
