<?php

namespace app\models;

use DateTimeImmutable;
use yii\db\ActiveRecord;

/**
 * Reserva de un recurso por un docente (tabla `reservas_recursos`).
 *
 * Reglas (las mismas que tenía el sistema anterior, ahora en el modelo):
 *  - se reserva con hasta 3 días de anticipación (hoy incluido), de lunes a viernes;
 *  - cada reserva dura 2 horas desde la hora de inicio;
 *  - un recurso no puede tener dos reservas activas que se superpongan.
 *
 * @property int $id_reserva
 * @property int $id_recurso
 * @property int $id_docente
 * @property int|null $id_materia
 * @property string $fecha
 * @property string $hora_inicio
 * @property string $hora_fin
 * @property string|null $aula
 * @property string $estado  activa | cancelada
 *
 * @property Recurso $recurso
 * @property Materia|null $materia
 * @property Docente $docente
 */
class Reserva extends ActiveRecord
{
    public const DIAS_ANTICIPACION = 3;
    public const DURACION_HORAS = 2;

    public static function tableName(): string
    {
        return 'reservas_recursos';
    }

    public function rules(): array
    {
        return [
            [['id_recurso', 'fecha', 'hora_inicio'], 'required', 'message' => 'Completá {attribute}.'],
            [['id_recurso', 'id_materia'], 'integer'],
            ['id_materia', 'default', 'value' => null],
            ['aula', 'trim'],
            ['aula', 'default', 'value' => null],
            ['aula', 'string', 'max' => 100],
            ['fecha', 'date', 'format' => 'php:Y-m-d', 'message' => 'La fecha no es válida.'],
            ['fecha', 'validarFecha'],
            ['hora_inicio', 'match', 'pattern' => '/^([01]\d|2[0-3]):[0-5]\d$/', 'message' => 'La hora no es válida.'],
            ['id_recurso', 'exist', 'targetClass' => Recurso::class,
                'filter' => ['activo' => true, 'estado' => 'disponible'], 'message' => 'El recurso no está disponible.'],
            ['id_recurso', 'validarSuperposicion'],
        ];
    }

    public function attributeLabels(): array
    {
        return ['id_recurso' => 'el recurso', 'fecha' => 'la fecha', 'hora_inicio' => 'la hora'];
    }

    public function beforeValidate(): bool
    {
        if ($this->hora_inicio && preg_match('/^\d{2}:\d{2}/', $this->hora_inicio)) {
            $this->hora_inicio = substr($this->hora_inicio, 0, 5);
            $this->hora_fin = (new DateTimeImmutable('2000-01-01 ' . $this->hora_inicio))
                ->modify('+' . self::DURACION_HORAS . ' hours')->format('H:i');
        }
        return parent::beforeValidate();
    }

    public function validarFecha(string $attr): void
    {
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $this->fecha);
        if (!$fecha) {
            return;
        }
        $hoy = new DateTimeImmutable('today');
        if ($fecha < $hoy || $fecha > $hoy->modify('+' . self::DIAS_ANTICIPACION . ' days')) {
            $this->addError($attr, 'Se puede reservar desde hoy hasta ' . self::DIAS_ANTICIPACION . ' días adelante.');
        }
        if ((int) $fecha->format('N') > 5) {
            $this->addError($attr, 'Solo se puede reservar de lunes a viernes.');
        }
    }

    public function validarSuperposicion(string $attr): void
    {
        if ($this->hasErrors() || !$this->hora_fin) {
            return;
        }
        $choca = static::find()
            ->where(['id_recurso' => $this->id_recurso, 'fecha' => $this->fecha, 'estado' => 'activa'])
            ->andWhere(['not', ['or', ['<=', 'hora_fin', $this->hora_inicio], ['>=', 'hora_inicio', $this->hora_fin]]])
            ->andFilterWhere(['<>', 'id_reserva', $this->id_reserva])
            ->exists();
        if ($choca) {
            $this->addError($attr, 'El recurso ya está reservado en ese horario.');
        }
    }

    public function fields(): array
    {
        return [
            'id_reserva', 'fecha',
            'hora_inicio' => fn() => substr((string) $this->hora_inicio, 0, 5),
            'hora_fin' => fn() => substr((string) $this->hora_fin, 0, 5),
            'aula', 'estado',
            'recurso' => fn() => $this->recurso->nombre ?? null,
            'materia' => fn() => $this->materia->nombre_materia ?? null,
        ];
    }

    public function getRecurso()
    {
        return $this->hasOne(Recurso::class, ['id_recurso' => 'id_recurso']);
    }

    public function getMateria()
    {
        return $this->hasOne(Materia::class, ['id_materia' => 'id_materia']);
    }

    public function getDocente()
    {
        return $this->hasOne(Docente::class, ['id_docente' => 'id_docente']);
    }
}
