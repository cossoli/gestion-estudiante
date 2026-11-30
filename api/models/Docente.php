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

    /** El docente de la sesión actual (el token guarda su DNI) */
    public static function deSesion(Sesion $sesion): ?self
    {
        return $sesion->rol === 'docente' && $sesion->dni
            ? static::findOne(['dni' => $sesion->dni, 'activo' => true])
            : null;
    }

    public function getMaterias()
    {
        return $this->hasMany(Materia::class, ['id_materia' => 'id_materia'])
            ->viaTable('docente_materias', ['id_docente' => 'id_docente']);
    }

    public function tieneMateria(int $idMateria): bool
    {
        return (new \yii\db\Query())->from('docente_materias')
            ->where(['id_docente' => $this->id_docente, 'id_materia' => $idMateria])->exists();
    }

    public function cambiarPassword(string $actual, string $nueva): ?string
    {
        if (!password_verify($actual, $this->password_hash)) {
            return 'La contraseña actual no es correcta.';
        }
        if (mb_strlen($nueva) < 6) {
            return 'La contraseña nueva debe tener al menos 6 caracteres.';
        }
        $this->updateAttributes(['password_hash' => password_hash($nueva, PASSWORD_DEFAULT)]);
        return null;
    }
}
