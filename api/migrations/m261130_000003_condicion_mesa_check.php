<?php

use yii\db\Migration;

/**
 * Primera migración "nueva": la columna condicion de mesas_finales solo admite 'regular' o 'libre'.
 * Antes se controlaba únicamente desde el código.
 */
class m261130_000003_condicion_mesa_check extends Migration
{
    public function safeUp()
    {
        $this->execute("UPDATE mesas_finales SET condicion = 'regular' WHERE condicion NOT IN ('regular', 'libre')");
        $this->addCheck('mesas_finales_condicion_check', 'mesas_finales', "condicion IN ('regular', 'libre')");
    }

    public function safeDown()
    {
        $this->dropCheck('mesas_finales_condicion_check', 'mesas_finales');
    }
}
