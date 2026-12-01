<?php

namespace app\controllers;

use app\models\Docente;
use app\models\Sesion;
use Yii;
use yii\filters\ContentNegotiator;
use yii\rest\Controller;
use yii\web\Response;

/**
 * Inicio y cierre de sesión de todos los paneles (reemplaza los logins de backend/index.php).
 * Los tokens son los mismos de siempre (tabla `sesiones`, 8 horas).
 *
 * POST /auth/estudiante                     {dni, password}  → {token, dni}
 * POST /auth/docente                        {dni, password}  → {token, docente}
 * POST /auth/secretaria|tic|directivos      {password}       → {token}
 * POST /auth/salir                          (Bearer token)   → cierra esa sesión
 * POST /auth/registro-docente               {apellido, nombre, dni, email, materias[]}
 */
class AuthController extends Controller
{
    /** Contraseña compartida de cada panel: variable de entorno */
    private const CLAVE_PANEL = [
        'secretaria' => 'SECRETARIA_PASSWORD',
        'tic' => 'TIC_PASSWORD',
        'directivos' => 'DIRECTIVOS_PASSWORD',
    ];

    public function behaviors(): array
    {
        // Público: sin autenticación por token
        return [
            'contentNegotiator' => [
                'class' => ContentNegotiator::class,
                'formats' => ['application/json' => Response::FORMAT_JSON],
            ],
        ];
    }

    protected function verbs(): array
    {
        return [
            'estudiante' => ['POST'], 'docente' => ['POST'], 'panel' => ['POST'],
            'salir' => ['POST'], 'registro-docente' => ['POST'],
        ];
    }

    public function actionEstudiante(): array
    {
        [$dni, $password] = $this->dniYPassword();
        if ($dni === null) {
            return $this->invalido('Ingresá tu DNI y contraseña.');
        }

        $usuario = (new \yii\db\Query())
            ->select(['u.password_hash', 'u.activo'])
            ->from(['u' => 'usuarios'])
            ->innerJoin(['e' => 'estudiantes'], 'e.id_usuario = u.id_usuario')
            ->where(['e.dni' => $dni])
            ->one();

        if (!$usuario || !$usuario['activo'] || !password_verify($password, $usuario['password_hash'])) {
            return $this->rechazado('DNI o contraseña incorrectos.');
        }
        return ['token' => Sesion::crear('estudiante', $dni), 'dni' => $dni];
    }

    public function actionDocente(): array
    {
        [$dni, $password] = $this->dniYPassword();
        if ($dni === null) {
            return $this->invalido('Ingresá tu DNI y contraseña.');
        }

        $docente = Docente::findOne(['dni' => $dni, 'activo' => true]);
        if (!$docente || !password_verify($password, $docente->password_hash)) {
            return $this->rechazado('DNI o contraseña incorrectos.');
        }
        return ['token' => Sesion::crear('docente', $dni), 'docente' => $docente];
    }

    public function actionPanel(string $rol): array
    {
        $esperada = (string) getenv(self::CLAVE_PANEL[$rol]);
        $password = trim((string) Yii::$app->request->getBodyParam('password', ''));
        if ($password === '') {
            return $this->invalido('Ingresá la contraseña.');
        }
        if ($esperada === '') {
            Yii::error('Falta la variable ' . self::CLAVE_PANEL[$rol] . ' en el contenedor de la API.');
            Yii::$app->response->statusCode = 500;
            return ['message' => 'El acceso a este panel no está configurado en el servidor.'];
        }
        if (!hash_equals($esperada, $password)) {
            return $this->rechazado('Contraseña incorrecta.');
        }
        return ['token' => Sesion::crear($rol)];
    }

    /** Borra la sesión del token que llega (si existe). Siempre responde 204. */
    public function actionSalir(): void
    {
        $cabecera = (string) Yii::$app->request->headers->get('Authorization', '');
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/i', $cabecera, $m)) {
            Sesion::deleteAll(['token' => strtolower($m[1])]);
        }
        Yii::$app->response->statusCode = 204;
    }

    public function actionRegistroDocente(): array
    {
        $req = Yii::$app->request;
        $apellido = trim((string) $req->getBodyParam('apellido', ''));
        $nombre = trim((string) $req->getBodyParam('nombre', ''));
        $dni = trim((string) $req->getBodyParam('dni', ''));
        $email = trim((string) $req->getBodyParam('email', '')) ?: null;
        $materias = $req->getBodyParam('materias', []);

        $errores = [];
        if ($apellido === '') $errores['apellido'] = 'Completá el apellido.';
        if ($nombre === '') $errores['nombre'] = 'Completá el nombre.';
        if (!preg_match('/^\d{7,8}$/', $dni)) $errores['dni'] = 'El DNI debe tener 7 u 8 dígitos numéricos.';
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errores['email'] = 'El correo no tiene un formato válido.';
        $materias = is_array($materias) ? array_values(array_unique(array_filter(array_map('intval', $materias)))) : [];
        if (!$materias) $errores['materias'] = 'Seleccioná al menos una materia.';
        if ($errores) {
            Yii::$app->response->statusCode = 422;
            return ['message' => reset($errores), 'errores' => $errores];
        }
        if (Docente::find()->where(['dni' => $dni])->exists()) {
            Yii::$app->response->statusCode = 409;
            return ['message' => 'Ya existe un docente con ese DNI.'];
        }
        if ($email !== null && Docente::find()->where(['lower(email)' => strtolower($email)])->exists()) {
            Yii::$app->response->statusCode = 409;
            return ['message' => 'Ya hay un docente registrado con ese correo.'];
        }

        $db = Yii::$app->db;
        $tx = $db->beginTransaction();
        try {
            // Contraseña inicial = DNI (igual que antes)
            $db->createCommand()->insert('docentes', [
                'apellido' => $apellido, 'nombre' => $nombre, 'dni' => $dni, 'email' => $email,
                'password_hash' => password_hash($dni, PASSWORD_DEFAULT),
            ])->execute();
            $idDocente = (int) $db->getLastInsertID('docentes_id_docente_seq');
            $validas = (new \yii\db\Query())->select('id_materia')->from('materias')
                ->where(['id_materia' => $materias, 'activa' => true])->column();
            foreach ($validas as $idMateria) {
                $db->createCommand()->insert('docente_materias', ['id_docente' => $idDocente, 'id_materia' => $idMateria])->execute();
            }
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }

        Yii::$app->response->statusCode = 201;
        return ['dni' => $dni];
    }

    /** @return array{0: ?string, 1: string} [dni válido o null, password] */
    private function dniYPassword(): array
    {
        $req = Yii::$app->request;
        $dni = trim((string) $req->getBodyParam('dni', ''));
        $password = trim((string) $req->getBodyParam('password', ''));
        return [($dni !== '' && $password !== '') ? $dni : null, $password];
    }

    private function invalido(string $mensaje): array
    {
        Yii::$app->response->statusCode = 422;
        return ['message' => $mensaje];
    }

    /** 401 con `credenciales` para que el front no lo confunda con "sesión vencida" */
    private function rechazado(string $mensaje): array
    {
        Yii::$app->response->statusCode = 401;
        return ['message' => $mensaje, 'credenciales' => true];
    }
}
