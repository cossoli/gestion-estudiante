<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * @property int $id_docente
 * @property string $apellido
 * @property string $nombre
 * @property string|null $email
 * @property bool $activo
 */
class Docente extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'docentes';
    }

    /** Nunca se expone password_hash ni el DNI */
    public function fields(): array
    {
        return [
            'id_docente',
            'apellido',
            'nombre',
            'nombre_completo' => fn() => $this->getNombreCompleto(),
        ];
    }

    public function getNombreCompleto(): string
    {
        return $this->apellido . ', ' . $this->nombre;
    }
}
