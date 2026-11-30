<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;

/**
 * Mesa de examen final (tabla `mesas_finales`).
 *
 * @property int $id_mesa
 * @property int $id_materia
 * @property int|null $id_docente
 * @property int $anio
 * @property string $turno       feb_mar | julio | septiembre | nov_dic
 * @property string $condicion   regular | libre
 * @property string|null $fecha_mesa
 * @property string|null $hora_mesa
 * @property string|null $aula
 * @property string|null $tribunal
 * @property bool $activa
 *
 * @property Materia $materia
 * @property Docente|null $docente
 * @property InscripcionMesa[] $inscripciones
 */
class Mesa extends ActiveRecord
{
    /** Cantidad de inscriptos, cuando la consulta la calcula (ver MesaQuery::conTotales) */
    public $total_inscriptos;

    public static function tableName(): string
    {
        return 'mesas_finales';
    }

    public static function find(): MesaQuery
    {
        return new MesaQuery(static::class);
    }

    public function rules(): array
    {
        return [
            [['id_materia', 'turno', 'anio'], 'required', 'message' => 'El campo {attribute} es obligatorio.'],
            [['id_materia', 'id_docente'], 'integer'],
            ['anio', 'integer', 'min' => 2000, 'max' => 2100],
            ['turno', 'in', 'range' => Yii::$app->params['turnos'], 'message' => 'Turno inválido.'],
            ['condicion', 'default', 'value' => 'regular'],
            ['condicion', 'in', 'range' => ['regular', 'libre']],
            ['activa', 'default', 'value' => true],
            ['activa', 'boolean', 'trueValue' => true, 'falseValue' => false, 'strict' => false],
            ['activa', 'filter', 'filter' => 'boolval'],
            [['aula', 'tribunal', 'fecha_mesa', 'hora_mesa'], 'trim'],
            [['aula', 'tribunal', 'fecha_mesa', 'hora_mesa', 'id_docente'], 'default', 'value' => null],
            ['aula', 'string', 'max' => 100],
            ['tribunal', 'string', 'max' => 500],
            ['fecha_mesa', 'date', 'format' => 'php:Y-m-d', 'message' => 'La fecha no es válida.'],
            ['hora_mesa', 'match', 'pattern' => '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', 'message' => 'La hora no es válida.'],
            ['id_materia', 'exist', 'targetClass' => Materia::class, 'message' => 'La materia no existe.'],
            ['id_docente', 'exist', 'targetClass' => Docente::class, 'message' => 'El docente no existe.'],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'id_materia' => 'materia',
            'id_docente' => 'docente',
            'anio' => 'año',
            'turno' => 'turno',
            'fecha_mesa' => 'fecha',
            'hora_mesa' => 'hora',
        ];
    }

    public function fields(): array
    {
        return [
            'id_mesa',
            'id_materia',
            'id_docente',
            'anio',
            'turno',
            'condicion',
            'fecha_mesa',
            // 00:00 es lo que guardaba el formulario viejo cuando no se cargaba hora
            'hora_mesa' => fn() => $this->hora_mesa && substr($this->hora_mesa, 0, 5) !== '00:00'
                ? substr($this->hora_mesa, 0, 5) : null,
            'aula',
            'tribunal',
            'activa',
            'nombre_materia' => fn() => $this->materia->nombre_materia ?? null,
            'id_carrera' => fn() => $this->materia->id_carrera ?? null,
            'nombre_carrera' => fn() => $this->materia->carrera->nombre_carrera ?? null,
            'docente_nombre' => fn() => $this->docente ? $this->docente->getNombreCompleto() : null,
            'total_inscriptos' => fn() => $this->total_inscriptos !== null
                ? (int) $this->total_inscriptos
                : (int) $this->getInscripciones()->count(),
        ];
    }

    public function getMateria()
    {
        return $this->hasOne(Materia::class, ['id_materia' => 'id_materia']);
    }

    public function getDocente()
    {
        return $this->hasOne(Docente::class, ['id_docente' => 'id_docente']);
    }

    public function getInscripciones()
    {
        return $this->hasMany(InscripcionMesa::class, ['id_mesa' => 'id_mesa']);
    }

    /** No se puede borrar una mesa con estudiantes inscriptos */
    public function puedeEliminarse(): bool
    {
        return !$this->getInscripciones()->exists();
    }
}
