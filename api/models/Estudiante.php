<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * @property int $id_estudiante
 * @property string $apellido
 * @property string $nombre
 * @property string $dni
 * @property string|null $correo
 */
class Estudiante extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'estudiantes';
    }

    public function fields(): array
    {
        return ['id_estudiante', 'apellido', 'nombre', 'dni', 'correo'];
    }
}
