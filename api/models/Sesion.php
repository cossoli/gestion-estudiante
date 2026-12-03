<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;
use yii\db\Expression;
use yii\web\IdentityInterface;

/**
 * Sesión de un usuario logueado (tabla `sesiones`).
 *
 * Los tokens los crea AuthController al iniciar sesión (Sesion::crear) y acá se validan:
 * la sesión es la identidad del usuario en Yii.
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

    /** Abre una sesión de 8 horas y devuelve el token */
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

    /**
     * Texto para registrar quién hizo una carga: el docente con su nombre,
     * o el panel (Secretaría, TIC, Directivos). Null si no hay sesión (p. ej. consola).
     */
    public static function quienEsActual(): ?string
    {
        if (!Yii::$app->has('user') || Yii::$app->user->isGuest) {
            return null;
        }
        /** @var self $sesion */
        $sesion = Yii::$app->user->identity;
        if ($sesion->rol === 'docente') {
            $docente = Docente::deSesion($sesion);
            return $docente ? $docente->getNombreCompleto() : 'Docente';
        }
        return ['secretaria' => 'Secretaría', 'tic' => 'TIC', 'directivos' => 'Directivos'][$sesion->rol] ?? $sesion->rol;
    }

    public function tieneRol(string ...$roles): bool
    {
        return in_array($this->rol, $roles, true);
    }
}
