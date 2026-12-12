<?php

namespace app\models;

use yii\db\ActiveRecord;
use yii\db\Expression;

/**
 * Inscripción de un estudiante a una mesa (tabla `inscripciones_mesas`).
 *
 * @property int $id_inscripcion
 * @property int $id_estudiante
 * @property int $id_mesa
 * @property string $fecha_inscripcion
 * @property bool $condicion_verificada
 * @property string $estado_condicion  pendiente | apto | no_apto
 * @property float|null $nota_obtenida
 * @property string|null $resultado    aprobado | reprobado | ausente
 * @property string|null $obs_mesa
 *
 * @property Estudiante $estudiante
 * @property Mesa $mesa
 */
class InscripcionMesa extends ActiveRecord
{
    /** Nota mínima para aprobar un examen final (regla que usaba el acta de exámenes) */
    public const NOTA_APROBACION = 6;

    public const ESCENARIO_CONDICION = 'condicion';
    public const ESCENARIO_RESULTADO = 'resultado';

    /** true cuando desde el acta se deja una fila sin nota ni ausente (se borra el resultado) */
    public bool $borrandoResultado = false;

    public static function tableName(): string
    {
        return 'inscripciones_mesas';
    }

    public function scenarios(): array
    {
        return [
            self::SCENARIO_DEFAULT => [],
            self::ESCENARIO_CONDICION => ['estado_condicion'],
            self::ESCENARIO_RESULTADO => ['resultado', 'nota_obtenida', 'obs_mesa'],
        ];
    }

    public function rules(): array
    {
        return [
            ['estado_condicion', 'required', 'on' => self::ESCENARIO_CONDICION],
            ['estado_condicion', 'in', 'range' => ['pendiente', 'apto', 'no_apto']],

            ['resultado', 'required', 'on' => self::ESCENARIO_RESULTADO, 'message' => 'Elegí un resultado.',
                'when' => fn($m) => !$m->borrandoResultado],
            ['resultado', 'in', 'range' => ['aprobado', 'reprobado', 'ausente']],
            ['nota_obtenida', 'default', 'value' => null],
            // Acepta coma o punto decimal (8,50 o 8.50)
            ['nota_obtenida', 'filter', 'filter' => fn($v) => is_string($v) ? str_replace(',', '.', trim($v)) : $v],
            // Hasta dos decimales (centésimas): 8, 8,5, 7,35
            ['nota_obtenida', 'number', 'min' => 1, 'max' => 10,
                'message' => 'La nota debe ser un número (por ejemplo 8 o 7,35).',
                'tooSmall' => 'La nota debe estar entre 1 y 10.', 'tooBig' => 'La nota debe estar entre 1 y 10.'],
            ['nota_obtenida', 'match', 'pattern' => '/^\d{1,2}(\.\d{1,2})?$/',
                'message' => 'La nota puede tener hasta dos decimales (por ejemplo 7,35).'],
            ['obs_mesa', 'trim'],
            ['obs_mesa', 'default', 'value' => null],
            ['obs_mesa', 'string', 'max' => 1000],
        ];
    }

    /**
     * Carga la nota del acta: ausente, o una nota de la que sale el resultado (aprobado/reprobado).
     * Con nota null y sin ausente, borra el resultado.
     */
    public function cargarNotaDeActa(?float $nota, bool $ausente): void
    {
        $this->scenario = self::ESCENARIO_RESULTADO;
        if ($ausente) {
            $this->resultado = 'ausente';
            $this->nota_obtenida = null;
        } elseif ($nota !== null) {
            $this->nota_obtenida = $nota;
            $this->resultado = $nota >= self::NOTA_APROBACION ? 'aprobado' : 'reprobado';
        } else {
            $this->resultado = null;
            $this->nota_obtenida = null;
            $this->borrandoResultado = true;
        }
    }

    public function beforeSave($insert): bool
    {
        if ($this->isAttributeChanged('estado_condicion')) {
            $this->condicion_verificada = $this->estado_condicion !== 'pendiente';
        }
        if ($this->isAttributeChanged('resultado', false) || $this->isAttributeChanged('nota_obtenida', false)) {
            $this->cargado_por = $this->resultado === null ? null : Sesion::quienEsActual();
            $this->fecha_carga = $this->resultado === null ? null : new Expression('NOW()');
        }
        return parent::beforeSave($insert);
    }

    public function fields(): array
    {
        return [
            'id_inscripcion',
            'id_mesa',
            'estado_condicion',
            'resultado',
            'nota_obtenida' => fn() => $this->nota_obtenida === null ? null : (float) $this->nota_obtenida,
            'obs_mesa',
            'cargado_por',
            'fecha_carga',
            'apellido' => fn() => $this->estudiante->apellido ?? null,
            'nombre' => fn() => $this->estudiante->nombre ?? null,
            'dni' => fn() => $this->estudiante->dni ?? null,
            'correo' => fn() => $this->estudiante->correo ?? null,
        ];
    }

    public function getEstudiante()
    {
        return $this->hasOne(Estudiante::class, ['id_estudiante' => 'id_estudiante']);
    }

    public function getMesa()
    {
        return $this->hasOne(Mesa::class, ['id_mesa' => 'id_mesa']);
    }
}
