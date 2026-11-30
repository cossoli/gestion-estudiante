<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * Para cursar id_materia hace falta haber cursado o aprobado id_materia_requerida (tabla `correlativas`).
 *
 * @property int $id_materia
 * @property int $id_materia_requerida
 * @property string $tipo  aprobada | cursada
 * @property Materia $requerida
 */
class Correlativa extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'correlativas';
    }

    public function getRequerida()
    {
        return $this->hasOne(Materia::class, ['id_materia' => 'id_materia_requerida']);
    }

    /** @param string[] $resultados resultados de cursada del alumno en la materia requerida */
    public function laCumple(array $resultados): bool
    {
        return $this->tipo === 'aprobada'
            ? (bool) array_intersect($resultados, ['aprobado', 'promocion'])
            : $resultados !== [];
    }

    public function getEtiqueta(): string
    {
        return ($this->requerida->nombre_materia ?? '?') . ($this->tipo === 'cursada' ? ' (cursada)' : ' (aprobada)');
    }
}
