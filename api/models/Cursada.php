<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * Cursada de una materia por un estudiante (tabla `cursadas`).
 *
 * @property int $id_cursada
 * @property int $id_estudiante
 * @property int $id_materia
 * @property int $anio_cursada
 * @property int|null $cuatrimestre_cursada
 * @property string|null $resultado  aprobado | desaprobado | promocion | ausente | abandono
 * @property string|null $fecha_resultado
 * @property string|null $obs_cursada
 */
class Cursada extends ActiveRecord
{
    public const RESULTADOS = ['aprobado', 'desaprobado', 'promocion', 'ausente', 'abandono'];

    public static function tableName(): string
    {
        return 'cursadas';
    }
}
