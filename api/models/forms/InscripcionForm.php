<?php

namespace app\models\forms;

use app\models\Carrera;
use app\models\Estudiante;
use app\models\RevisionSecretaria;
use app\models\Sesion;
use app\models\Usuario;
use Yii;
use yii\base\Model;

/**
 * Formulario de inscripción del ingresante.
 *
 * - Escenario `alta` (público): crea la cuenta (contraseña inicial = DNI), el estudiante, sus carreras
 *   y la revisión de Secretaría. Si el DNI ya existe NO toca nada: el alumno tiene que ingresar
 *   con su cuenta (antes, cualquiera que supiera un DNI podía pisar los datos de otro alumno).
 * - Escenario `edicion` (alumno logueado): solo mientras Secretaría no lo aprobó; vuelve a revisión.
 */
class InscripcionForm extends Model
{
    public const ALTA = 'alta';
    public const EDICION = 'edicion';

    public $apellido;
    public $nombre;
    public $dni;
    public $correo;
    public $telefono;
    public $fecha_nacimiento;
    public $domicilio;
    public $localidad;
    public $anio_cohorte;
    /** @var int[] ids de carrera */
    public $carreras = [];

    private ?Estudiante $estudiante = null;

    public static function paraEditar(Estudiante $e): self
    {
        $f = new self(['scenario' => self::EDICION]);
        $f->estudiante = $e;
        $f->setAttributes($e->getAttributes(['apellido', 'nombre', 'dni', 'correo', 'telefono', 'fecha_nacimiento',
            'domicilio', 'localidad', 'anio_cohorte']), false);
        $f->carreras = array_map(fn($c) => (int) $c->id_carrera, $e->carrerasCursadas) ?: [(int) $e->id_carrera];
        return $f;
    }

    public function scenarios(): array
    {
        $comunes = ['apellido', 'nombre', 'correo', 'telefono', 'fecha_nacimiento', 'domicilio', 'localidad', 'anio_cohorte', 'carreras'];
        return [
            self::ALTA => array_merge($comunes, ['dni']),
            self::EDICION => $comunes, // el DNI es el usuario: no se cambia desde acá
        ];
    }

    public function rules(): array
    {
        return [
            [['apellido', 'nombre', 'dni', 'correo', 'telefono', 'domicilio', 'localidad'], 'trim'],
            [['apellido', 'nombre', 'dni', 'correo', 'telefono', 'fecha_nacimiento', 'domicilio', 'localidad', 'anio_cohorte'],
                'required', 'message' => 'Completá {attribute}.'],
            [['apellido', 'nombre', 'localidad'], 'string', 'max' => 100],
            ['domicilio', 'string', 'max' => 200],
            ['telefono', 'string', 'max' => 30],
            ['dni', 'match', 'pattern' => '/^\d{7,8}$/', 'message' => 'El DNI debe tener 7 u 8 números, sin puntos.'],
            ['dni', 'unique', 'targetClass' => Estudiante::class, 'on' => self::ALTA,
                'message' => 'Ya hay una inscripción con ese DNI. Ingresá con tu DNI y contraseña para ver o corregir tus datos.'],
            ['correo', 'email', 'message' => 'El correo no es válido.'],
            ['correo', 'unique', 'targetClass' => Estudiante::class, 'filter' => fn($q) => $this->estudiante
                ? $q->andWhere(['<>', 'id_estudiante', $this->estudiante->id_estudiante]) : null,
                'message' => 'Ese correo ya está registrado con otro estudiante.'],
            ['correo', 'correoSinCuenta', 'on' => self::ALTA],
            ['fecha_nacimiento', 'date', 'format' => 'php:Y-m-d', 'message' => 'La fecha de nacimiento no es válida.'],
            ['anio_cohorte', 'integer', 'min' => 2000, 'max' => (int) date('Y') + 1, 'message' => 'El año de ingreso no es válido.',
                'tooSmall' => 'El año de ingreso no es válido.', 'tooBig' => 'El año de ingreso no es válido.'],
            ['carreras', 'carrerasValidas'],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'apellido' => 'el apellido', 'nombre' => 'el nombre', 'dni' => 'el DNI', 'correo' => 'el correo',
            'telefono' => 'el teléfono', 'fecha_nacimiento' => 'la fecha de nacimiento', 'domicilio' => 'el domicilio',
            'localidad' => 'la localidad', 'anio_cohorte' => 'el año de ingreso',
        ];
    }

    public function correoSinCuenta(string $attr): void
    {
        if (!$this->hasErrors($attr) && Usuario::find()->where(['email' => $this->$attr])->exists()) {
            $this->addError($attr, 'Ya hay una cuenta con ese correo.');
        }
    }

    /** Al menos una, y solo carreras con inscripción abierta (las que ya tenía el alumno se pueden conservar) */
    public function carrerasValidas(string $attr): void
    {
        $ids = array_values(array_unique(array_map('intval', (array) $this->carreras)));
        if (!$ids) {
            $this->addError($attr, 'Elegí al menos un profesorado.');
            return;
        }
        $previas = $this->estudiante ? array_map(fn($c) => (int) $c->id_carrera, $this->estudiante->carrerasCursadas) : [];
        $abiertas = Carrera::find()->select('id_carrera')->where(['id_carrera' => $ids, 'activa' => true, 'inscripcion_abierta' => true])->column();
        foreach ($ids as $id) {
            if (!in_array($id, array_map('intval', $abiertas), true) && !in_array($id, $previas, true)) {
                $this->addError($attr, 'Uno de los profesorados elegidos no tiene la inscripción abierta.');
                return;
            }
        }
        $this->carreras = $ids;
    }

    /** Alta pública. Devuelve el token de la sesión para que entre directo a su panel. */
    public function inscribir(): ?string
    {
        if (!$this->validate()) {
            return null;
        }
        $tx = Yii::$app->db->beginTransaction();
        try {
            $usuario = new Usuario(['email' => $this->correo, 'email_validado' => true, 'token_validacion' => bin2hex(random_bytes(16))]);
            $usuario->ponerPassword($this->dni);
            $usuario->save(false);

            $e = new Estudiante(['id_usuario' => $usuario->id_usuario, 'dni' => $this->dni, 'anio_actual' => 1]);
            $this->volcarEn($e);
            $e->save(false);
            $this->estudiante = $e;
            $this->guardarCarrerasYRevision();
            $tx->commit();
        } catch (\Throwable $ex) {
            $tx->rollBack();
            throw $ex;
        }
        return Sesion::crear('estudiante', $this->dni);
    }

    /** Corrección de datos del propio alumno: vuelve a la cola de Secretaría */
    public function actualizar(): bool
    {
        if (!$this->validate()) {
            return false;
        }
        $tx = Yii::$app->db->beginTransaction();
        try {
            $this->volcarEn($this->estudiante);
            $this->estudiante->save(false);
            Yii::$app->db->createCommand()->delete('estudiante_carreras', ['and',
                ['id_estudiante' => $this->estudiante->id_estudiante], ['not in', 'id_carrera', $this->carreras]])->execute();
            $this->guardarCarrerasYRevision();
            $tx->commit();
            return true;
        } catch (\Throwable $ex) {
            $tx->rollBack();
            throw $ex;
        }
    }

    private function volcarEn(Estudiante $e): void
    {
        $e->setAttributes([
            'apellido' => $this->apellido, 'nombre' => $this->nombre, 'correo' => $this->correo, 'telefono' => $this->telefono,
            'fecha_nacimiento' => $this->fecha_nacimiento, 'domicilio' => $this->domicilio, 'localidad' => $this->localidad,
            'anio_cohorte' => (int) $this->anio_cohorte, 'id_carrera' => $this->carreras[0],
            'estado_general' => 'pendiente_secretaria',
        ], false);
    }

    private function guardarCarrerasYRevision(): void
    {
        $id = $this->estudiante->id_estudiante;
        foreach ($this->carreras as $idCarrera) {
            Yii::$app->db->createCommand()->upsert('estudiante_carreras',
                ['id_estudiante' => $id, 'id_carrera' => $idCarrera, 'anio_actual' => 1, 'anio_cohorte' => (int) $this->anio_cohorte],
                ['anio_cohorte' => (int) $this->anio_cohorte])->execute();
        }
        $rev = RevisionSecretaria::findOne(['id_estudiante' => $id]) ?? new RevisionSecretaria(['id_estudiante' => $id]);
        $rev->setAttributes(['documentacion_completa' => false, 'datos_correctos' => false, 'estado_secretaria' => 'pendiente',
            'observaciones_secretaria' => null, 'fecha_revision' => null], false);
        $rev->save(false);
    }

    public function getEstudiante(): ?Estudiante
    {
        return $this->estudiante;
    }
}
