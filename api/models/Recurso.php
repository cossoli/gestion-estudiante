<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * Recurso que los docentes pueden reservar (proyector, notebooks, parlante...). Tabla `recursos`.
 *
 * @property int $id_recurso
 * @property string $nombre
 * @property int $cantidad
 * @property string $estado  disponible | en_reparacion | baja
 * @property bool $activo
 */
class Recurso extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'recursos';
    }

    public function rules(): array
    {
        return [
            ['nombre', 'trim'],
            ['nombre', 'required', 'message' => 'Escribí el nombre del recurso.'],
            ['nombre', 'string', 'max' => 150],
            ['cantidad', 'default', 'value' => 1],
            ['cantidad', 'integer', 'min' => 1, 'tooSmall' => 'La cantidad debe ser al menos 1.'],
            ['estado', 'default', 'value' => 'disponible'],
            ['estado', 'in', 'range' => ['disponible', 'en_reparacion', 'baja'], 'message' => 'Estado inválido.'],
        ];
    }

    public static function reservables()
    {
        return static::find()->where(['activo' => true, 'estado' => 'disponible'])->orderBy('nombre');
    }

    public function fields(): array
    {
        return ['id_recurso', 'nombre', 'cantidad', 'estado', 'activo'];
    }
}
