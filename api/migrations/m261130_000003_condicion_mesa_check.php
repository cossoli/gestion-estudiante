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
        // En algunas bases la regla ya existía (se agregó a mano el 24/11/2026): se recrea para que quede igual en todas
        $this->execute("ALTER TABLE mesas_finales DROP CONSTRAINT IF EXISTS mesas_finales_condicion_check");
        $this->addCheck('mesas_finales_condicion_check', 'mesas_finales', "condicion IN ('regular', 'libre')");
    }

    public function safeDown()
    {
        $this->dropCheck('mesas_finales_condicion_check', 'mesas_finales');
    }
}
