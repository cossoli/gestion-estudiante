<?php

use yii\db\Migration;

/**
 * Cuando un alumno ya aprobado se anota solo en otro profesorado, Secretaría tiene que enterarse:
 * la fila queda "sin revisar" hasta que Secretaría la marca como vista.
 * Las filas que ya existían quedan como revisadas y sin fecha.
 */
class m261209_000006_profesorado_nuevo extends Migration
{
    public function safeUp()
    {
        $this->addColumn('estudiante_carreras', 'fecha_alta', $this->timestamp()->null());
        $this->execute('ALTER TABLE estudiante_carreras ALTER COLUMN fecha_alta SET DEFAULT CURRENT_TIMESTAMP');
        $this->addColumn('estudiante_carreras', 'revisada', $this->boolean()->notNull()->defaultValue(true));
    }

    public function safeDown()
    {
        $this->dropColumn('estudiante_carreras', 'revisada');
        $this->dropColumn('estudiante_carreras', 'fecha_alta');
    }
}
