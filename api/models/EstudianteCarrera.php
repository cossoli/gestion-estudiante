<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * Carreras de un estudiante (tabla `estudiante_carreras`): un alumno puede cursar más de un profesorado.
 *
 * @property int $id_estudiante
 * @property int $id_carrera
 * @property int $anio_actual
 * @property int|null $anio_cohorte
 * @property string|null $fecha_alta
 * @property bool $revisada  false = el alumno se anotó solo y Secretaría todavía no lo vio
 * @property Carrera $carrera
 */
class EstudianteCarrera extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'estudiante_carreras';
    }

    public function getCarrera()
    {
        return $this->hasOne(Carrera::class, ['id_carrera' => 'id_carrera']);
    }
}
