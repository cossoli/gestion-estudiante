<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * Revisión de la inscripción de un estudiante por Secretaría (tabla `revision_secretaria`).
 *
 * @property int $id_revision
 * @property int $id_estudiante
 * @property bool $documentacion_completa
 * @property bool $datos_correctos
 * @property string $estado_secretaria  pendiente | observado | aprobado | rechazado
 * @property string|null $observaciones_secretaria
 * @property string|null $fecha_revision
 * @property string|null $usuario_secretaria
 */
class RevisionSecretaria extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'revision_secretaria';
    }
}
