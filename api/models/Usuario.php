<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * Cuenta de acceso de un estudiante (tabla `usuarios`).
 *
 * @property int $id_usuario
 * @property string $email
 * @property string $password_hash
 * @property bool $activo
 * @property bool $email_validado
 */
class Usuario extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'usuarios';
    }

    public function fields(): array
    {
        return ['id_usuario', 'email', 'activo'];
    }

    public function ponerPassword(string $password): void
    {
        $this->password_hash = password_hash($password, PASSWORD_DEFAULT);
    }
}
