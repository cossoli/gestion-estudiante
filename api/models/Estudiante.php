<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;
use yii\db\Expression;

/**
 * @property int $id_estudiante
 * @property string $apellido
 * @property string $nombre
 * @property string $dni
 * @property string|null $correo
 * @property string|null $telefono
 * @property string|null $fecha_nacimiento
 * @property string|null $domicilio
 * @property string|null $localidad
 * @property int $id_carrera
 * @property int $anio_actual
 * @property int|null $anio_cohorte
 * @property string $estado_general
 *
 * @property Carrera $carrera
 * @property EstudianteCarrera[] $carrerasCursadas
 * @property RevisionSecretaria|null $revision
 * @property DocumentoEstudiante|null $documentos
 */
class Estudiante extends ActiveRecord
{
    /** Estados de la inscripción que quedan en manos de Secretaría */
    public const ESTADOS_PENDIENTES = ['pendiente_secretaria', 'observado_secretaria'];

    /** Estudiantes ya aceptados (aparecen en cursadas) */
    public const ESTADOS_ACEPTADOS = ['aprobado_secretaria', 'cargado_plataforma'];

    /** Acción de Secretaría → [estado del estudiante, estado de la revisión, documentación/datos OK] */
    private const ACCIONES = [
        'aprobar' => ['aprobado_secretaria', 'aprobado', true],
        'observar' => ['observado_secretaria', 'observado', false],
        'rechazar' => ['rechazado_secretaria', 'rechazado', false],
    ];

    public const ESCENARIO_ABM = 'abm';

    public static function tableName(): string
    {
        return 'estudiantes';
    }

    /** Validaciones del alta/edición que hace TIC */
    public function rules(): array
    {
        return [
            [['apellido', 'nombre', 'dni', 'correo', 'telefono', 'domicilio', 'localidad'], 'trim'],
            [['apellido', 'nombre', 'dni', 'id_carrera'], 'required', 'on' => self::ESCENARIO_ABM, 'message' => 'Completá {attribute}.'],
            [['apellido', 'nombre'], 'string', 'max' => 100],
            ['dni', 'string', 'max' => 20],
            ['dni', 'unique', 'message' => 'Ya existe un estudiante con ese DNI.'],
            [['correo', 'telefono', 'fecha_nacimiento', 'domicilio', 'localidad', 'anio_cohorte'], 'default', 'value' => null],
            ['correo', 'email', 'message' => 'El correo no es válido.'],
            ['correo', 'unique', 'message' => 'Ese correo ya está registrado con otro estudiante.'],
            ['fecha_nacimiento', 'date', 'format' => 'php:Y-m-d', 'message' => 'La fecha de nacimiento no es válida.'],
            ['id_carrera', 'exist', 'targetClass' => Carrera::class, 'message' => 'La carrera no existe.'],
            ['anio_actual', 'default', 'value' => 1],
            ['anio_actual', 'integer', 'min' => 1, 'max' => 6],
            ['anio_cohorte', 'integer', 'min' => 1990, 'max' => 2100],
        ];
    }

    public function scenarios(): array
    {
        $campos = ['apellido', 'nombre', 'dni', 'correo', 'telefono', 'fecha_nacimiento', 'domicilio', 'localidad',
                   'id_carrera', 'anio_actual', 'anio_cohorte'];
        return [self::SCENARIO_DEFAULT => $campos, self::ESCENARIO_ABM => $campos];
    }

    public function attributeLabels(): array
    {
        return ['apellido' => 'el apellido', 'nombre' => 'el nombre', 'dni' => 'el DNI', 'id_carrera' => 'la carrera'];
    }

    public function fields(): array
    {
        return ['id_estudiante', 'apellido', 'nombre', 'dni', 'correo'];
    }

    public function getCarrera()
    {
        return $this->hasOne(Carrera::class, ['id_carrera' => 'id_carrera']);
    }

    public function getCarrerasCursadas()
    {
        return $this->hasMany(EstudianteCarrera::class, ['id_estudiante' => 'id_estudiante']);
    }

    public function getRevision()
    {
        return $this->hasOne(RevisionSecretaria::class, ['id_estudiante' => 'id_estudiante']);
    }

    public function getUsuario()
    {
        return $this->hasOne(Usuario::class, ['id_usuario' => 'id_usuario']);
    }

    public function getCargaTic()
    {
        return $this->hasOne(CargaTic::class, ['id_estudiante' => 'id_estudiante']);
    }

    /**
     * Alta hecha por TIC: crea la cuenta (contraseña inicial = DNI), el estudiante ya cargado en plataforma,
     * su carrera y su registro de carga. Todo o nada.
     */
    public function crearPorTic(): bool
    {
        $this->scenario = self::ESCENARIO_ABM;
        if (!$this->validate()) {
            return false;
        }
        $email = $this->correo ?: $this->dni . '@ifdc.local';
        if (Usuario::find()->where(['email' => $email])->exists()) {
            $this->addError($this->correo ? 'correo' : 'dni', 'Ya hay una cuenta con ' . ($this->correo ? 'ese correo.' : 'ese DNI.'));
            return false;
        }
        $tx = Yii::$app->db->beginTransaction();
        try {
            $usuario = new Usuario([
                'email' => $email,
                'email_validado' => true,
                'token_validacion' => bin2hex(random_bytes(16)),
            ]);
            $usuario->ponerPassword($this->dni);
            $usuario->save(false);

            $this->id_usuario = $usuario->id_usuario;
            $this->estado_general = 'cargado_plataforma';
            $this->save(false);
            $this->guardarCarreraPrincipal();

            $carga = new CargaTic([
                'id_estudiante' => $this->id_estudiante, 'estado_tic' => 'cargado',
                'fecha_carga_plataforma' => new Expression('CURRENT_TIMESTAMP'), 'usuario_tic' => 'Área TIC',
            ]);
            $carga->save(false);
            $tx->commit();
            return true;
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
    }

    public function actualizarPorTic(array $datos): bool
    {
        $this->scenario = self::ESCENARIO_ABM;
        $this->load($datos, '');
        if (!$this->validate()) {
            return false;
        }
        $tx = Yii::$app->db->beginTransaction();
        try {
            $this->save(false);
            $this->guardarCarreraPrincipal();
            $tx->commit();
            return true;
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
    }

    /**
     * Anota al alumno en otro profesorado (lo hace Secretaría o el propio alumno ya aprobado).
     * Devuelve null si salió bien, o el mensaje de error.
     */
    public function agregarCarrera(int $idCarrera, int $anioActual = 1, ?int $anioCohorte = null): ?string
    {
        $anioCohorte ??= (int) date('Y');
        if (!Carrera::find()->where(['id_carrera' => $idCarrera, 'activa' => true])->exists()) {
            return 'Elegí un profesorado.';
        }
        if ($anioActual < 1 || $anioActual > 5) {
            return 'El año tiene que estar entre 1 y 5.';
        }
        if ($anioCohorte < 2000 || $anioCohorte > (int) date('Y') + 1) {
            return 'El año de cohorte no es válido.';
        }
        $db = Yii::$app->db;
        $existe = fn(int $c) => EstudianteCarrera::find()->where(['id_estudiante' => $this->id_estudiante, 'id_carrera' => $c])->exists();
        if ($existe($idCarrera) || $idCarrera === (int) $this->id_carrera) {
            return 'Ya estás en ese profesorado.';
        }
        $tx = $db->beginTransaction();
        try {
            // Alumnos viejos pueden no tener la carrera principal en estudiante_carreras: se agrega primero
            // para que no deje de aparecer al sumarle la nueva
            if (!$existe((int) $this->id_carrera)) {
                $this->guardarCarreraPrincipal();
            }
            $db->createCommand()->insert('estudiante_carreras', [
                'id_estudiante' => $this->id_estudiante, 'id_carrera' => $idCarrera,
                'anio_actual' => $anioActual, 'anio_cohorte' => $anioCohorte,
            ])->execute();
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
        return null;
    }

    /** La carrera principal también queda en estudiante_carreras */
    private function guardarCarreraPrincipal(): void
    {
        Yii::$app->db->createCommand()->upsert('estudiante_carreras', [
            'id_estudiante' => $this->id_estudiante, 'id_carrera' => $this->id_carrera,
            'anio_actual' => $this->anio_actual, 'anio_cohorte' => $this->anio_cohorte,
        ], ['anio_actual' => $this->anio_actual, 'anio_cohorte' => $this->anio_cohorte])->execute();
    }

    /** TIC lo dio de alta en la plataforma institucional */
    public function marcarCargado(?string $observaciones): void
    {
        $tx = Yii::$app->db->beginTransaction();
        try {
            $this->updateAttributes(['estado_general' => 'cargado_plataforma']);
            $carga = $this->cargaTic ?? new CargaTic(['id_estudiante' => $this->id_estudiante]);
            $carga->setAttributes([
                'estado_tic' => 'cargado', 'fecha_carga_plataforma' => new Expression('CURRENT_TIMESTAMP'),
                'observaciones_tic' => $observaciones ?: null, 'usuario_tic' => 'Área TIC',
            ], false);
            $carga->save(false);
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
    }

    public function getDocumentos()
    {
        return $this->hasOne(DocumentoEstudiante::class, ['id_estudiante' => 'id_estudiante']);
    }

    public function estaPendienteDeRevision(): bool
    {
        return in_array($this->estado_general, self::ESTADOS_PENDIENTES, true);
    }

    /**
     * Secretaría aprueba, observa o rechaza la inscripción.
     * Al aprobar, el estudiante entra (o vuelve) a la cola de carga de TIC.
     */
    public function revisar(string $accion, ?string $observaciones): void
    {
        if (!isset(self::ACCIONES[$accion])) {
            throw new \InvalidArgumentException('Acción inválida.');
        }
        [$estadoGeneral, $estadoRevision, $ok] = self::ACCIONES[$accion];

        $tx = Yii::$app->db->beginTransaction();
        try {
            $this->updateAttributes(['estado_general' => $estadoGeneral]);

            // Antes, si no había fila de revisión, el UPDATE no hacía nada: ahora se crea
            $rev = $this->revision ?? new RevisionSecretaria(['id_estudiante' => $this->id_estudiante]);
            $rev->setAttributes([
                'documentacion_completa' => $ok,
                'datos_correctos' => $ok,
                'estado_secretaria' => $estadoRevision,
                'observaciones_secretaria' => $observaciones ?: null,
                'fecha_revision' => new Expression('CURRENT_TIMESTAMP'),
                'usuario_secretaria' => 'Secretaría',
            ], false);
            $rev->save(false);

            if ($accion === 'aprobar') {
                $carga = CargaTic::findOne(['id_estudiante' => $this->id_estudiante])
                    ?? new CargaTic(['id_estudiante' => $this->id_estudiante]);
                $carga->setAttributes([
                    'estado_tic' => 'pendiente',
                    'observaciones_tic' => null,
                    'fecha_carga_plataforma' => null,
                    'usuario_tic' => null,
                ], false);
                $carga->save(false);
            }
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
    }
}
