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

    public static function reservables()
    {
        return static::find()->where(['activo' => true, 'estado' => 'disponible'])->orderBy('nombre');
    }

    public function fields(): array
    {
        return ['id_recurso', 'nombre', 'cantidad', 'estado'];
    }
}
