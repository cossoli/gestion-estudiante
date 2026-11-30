<?php

namespace app\models;

use yii\db\ActiveRecord;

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
    public const ESCENARIO_CONDICION = 'condicion';
    public const ESCENARIO_RESULTADO = 'resultado';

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

            ['resultado', 'required', 'on' => self::ESCENARIO_RESULTADO, 'message' => 'Elegí un resultado.'],
            ['resultado', 'in', 'range' => ['aprobado', 'reprobado', 'ausente']],
            ['nota_obtenida', 'default', 'value' => null],
            ['nota_obtenida', 'number', 'min' => 1, 'max' => 10,
                'message' => 'La nota debe ser un número.',
                'tooSmall' => 'La nota debe estar entre 1 y 10.', 'tooBig' => 'La nota debe estar entre 1 y 10.'],
            ['obs_mesa', 'trim'],
            ['obs_mesa', 'default', 'value' => null],
            ['obs_mesa', 'string', 'max' => 1000],
        ];
    }

    public function beforeSave($insert): bool
    {
        if ($this->isAttributeChanged('estado_condicion')) {
            $this->condicion_verificada = $this->estado_condicion !== 'pendiente';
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
