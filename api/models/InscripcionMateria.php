<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * Inscripción de un estudiante a cursar una materia en un año (tabla `inscripciones_materias`).
 *
 * @property int $id_inscripcion_materia
 * @property int $id_estudiante
 * @property int $id_materia
 * @property int $anio_lectivo
 * @property string $estado_secretaria  pendiente | habilitado | observado | rechazado
 *
 * @property Estudiante $estudiante
 * @property Materia $materia
 * @property Cursada|null $cursada  la cursada de ese año (la que tiene resultado más reciente)
 */
class InscripcionMateria extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'inscripciones_materias';
    }

    public function getEstudiante()
    {
        return $this->hasOne(Estudiante::class, ['id_estudiante' => 'id_estudiante']);
    }

    public function getMateria()
    {
        return $this->hasOne(Materia::class, ['id_materia' => 'id_materia']);
    }
}
