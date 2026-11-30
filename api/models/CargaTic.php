<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * Cola de carga en la plataforma (tabla `carga_tic`): TIC carga a los estudiantes aprobados.
 *
 * @property int $id_carga
 * @property int $id_estudiante
 * @property string $estado_tic  pendiente | cargado
 */
class CargaTic extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'carga_tic';
    }
}
