<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * @property int $id_carrera
 * @property string $nombre_carrera
 * @property bool $activa
 * @property Materia[] $materias
 */
class Carrera extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'carreras';
    }

    public function fields(): array
    {
        return ['id_carrera', 'nombre_carrera'];
    }

    public function getMaterias()
    {
        return $this->hasMany(Materia::class, ['id_carrera' => 'id_carrera']);
    }
}
