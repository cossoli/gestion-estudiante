<?php

use yii\db\Migration;

/**
 * Cambios de esquema hechos a mano durante 2026 (scripts agregar_*.php y db/2026-11-26_sesiones.sql).
 * Todos son idempotentes (IF NOT EXISTS): se pueden correr sobre la base de producción sin romper nada.
 */
class m261130_000002_ajustes_2026 extends Migration
{
    public function safeUp()
    {
        // Mesas: hora del examen, tribunal, condición regular/libre y turno de septiembre
        $this->execute("ALTER TABLE mesas_finales ADD COLUMN IF NOT EXISTS hora_mesa TIME");
        $this->execute("ALTER TABLE mesas_finales ADD COLUMN IF NOT EXISTS tribunal TEXT");
        $this->execute("ALTER TABLE mesas_finales ADD COLUMN IF NOT EXISTS condicion VARCHAR(10) NOT NULL DEFAULT 'regular'");
        $this->execute("ALTER TABLE mesas_finales DROP CONSTRAINT IF EXISTS mesas_finales_turno_check");
        $this->execute("ALTER TABLE mesas_finales ADD CONSTRAINT mesas_finales_turno_check
                        CHECK (turno IN ('feb_mar', 'julio', 'septiembre', 'nov_dic'))");

        // Sesiones con token (autenticación)
        $this->execute("CREATE TABLE IF NOT EXISTS sesiones (
                          token   CHAR(64) PRIMARY KEY,
                          rol     VARCHAR(20) NOT NULL,
                          dni     VARCHAR(20),
                          creada  TIMESTAMP NOT NULL DEFAULT NOW(),
                          expira  TIMESTAMP NOT NULL)");
        $this->execute("CREATE INDEX IF NOT EXISTS idx_sesiones_expira ON sesiones(expira)");
    }

    public function safeDown()
    {
        echo "Estos ajustes no se revierten: los usa el sistema en producción.\n";
        return false;
    }
}
