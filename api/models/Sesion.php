<?php

namespace app\models;

use yii\db\ActiveRecord;
use yii\db\Expression;
use yii\web\IdentityInterface;

/**
 * Sesión de un usuario logueado (tabla `sesiones`).
 *
 * Los tokens los sigue creando el login del backend actual (backend/index.php).
 * Acá solo se validan: la sesión es la identidad del usuario en Yii.
 *
 * @property string $token
 * @property string $rol   estudiante | docente | secretaria | tic | directivos
 * @property string|null $dni
 * @property string $creada
 * @property string $expira
 */
class Sesion extends ActiveRecord implements IdentityInterface
{
    public static function tableName(): string
    {
        return 'sesiones';
    }

    public static function findIdentity($id)
    {
        return static::findVigente($id);
    }

    public static function findIdentityByAccessToken($token, $type = null)
    {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/i', $token)) {
            return null;
        }
        return static::findVigente(strtolower($token));
    }

    private static function findVigente(string $token): ?self
    {
        return static::find()
            ->where(['token' => $token])
            ->andWhere(['>', 'expira', new Expression('NOW()')])
            ->one();
    }

    /** Abre una sesión de 8 horas (igual que los logins del backend viejo) y devuelve el token */
    public static function crear(string $rol, ?string $dni = null): string
    {
        static::deleteAll(['<', 'expira', new Expression('NOW()')]);
        $s = new static([
            'token' => bin2hex(random_bytes(32)), 'rol' => $rol, 'dni' => $dni,
            'expira' => new Expression("NOW() + INTERVAL '8 hours'"),
        ]);
        $s->save(false);
        return $s->token;
    }

    public function getId()
    {
        return $this->token;
    }

    public function getAuthKey()
    {
        return null;
    }

    public function validateAuthKey($authKey)
    {
        return false;
    }

    public function tieneRol(string ...$roles): bool
    {
        return in_array($this->rol, $roles, true);
    }
}
