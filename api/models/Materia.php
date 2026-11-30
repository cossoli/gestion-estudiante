<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * @property int $id_materia
 * @property int $id_carrera
 * @property string $nombre_materia
 * @property string|null $codigo_materia
 * @property int $anio_plan
 * @property string $formato
 * @property int|null $cuatrimestre
 * @property bool $activa
 * @property Carrera $carrera
 */
class Materia extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'materias';
    }

    public function fields(): array
    {
        return ['id_materia', 'id_carrera', 'nombre_materia', 'codigo_materia', 'anio_plan', 'formato', 'cuatrimestre'];
    }

    public function getCarrera()
    {
        return $this->hasOne(Carrera::class, ['id_carrera' => 'id_carrera']);
    }
}
