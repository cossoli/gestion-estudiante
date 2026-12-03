<?php

namespace app\models;

use yii\db\ActiveRecord;
use yii\db\Expression;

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
 * @property string|null $cargado_por  docente o panel que cargó el resultado
 * @property string|null $fecha_carga
 */
class Cursada extends ActiveRecord
{
    public const RESULTADOS = ['aprobado', 'desaprobado', 'promocion', 'ausente', 'abandono'];

    public static function tableName(): string
    {
        return 'cursadas';
    }

    public function beforeSave($insert): bool
    {
        if ($this->isAttributeChanged('resultado', false)) {
            $this->cargado_por = $this->resultado === null ? null : Sesion::quienEsActual();
            $this->fecha_carga = $this->resultado === null ? null : new Expression('NOW()');
        }
        return parent::beforeSave($insert);
    }
}
