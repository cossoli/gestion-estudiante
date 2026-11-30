<?php

namespace app\models;

use yii\db\ActiveQuery;

class MesaQuery extends ActiveQuery
{
    /** Agrega total_inscriptos con un solo GROUP BY (evita una consulta por mesa) */
    public function conTotales(): self
    {
        return $this
            ->select(['mesas_finales.*', 'total_inscriptos' => 'COUNT(im.id_inscripcion)'])
            ->leftJoin(['im' => InscripcionMesa::tableName()], 'im.id_mesa = mesas_finales.id_mesa')
            ->groupBy('mesas_finales.id_mesa');
    }

    public function activas(): self
    {
        return $this->andWhere(['mesas_finales.activa' => true]);
    }
}
