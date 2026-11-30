<?php

namespace app\controllers;

use app\components\Comportamientos;
use app\models\Estudiante;
use app\models\InscripcionMateria;
use yii\rest\Controller;

/**
 * GET /secretaria/resumen   contadores para las tarjetas del panel de Secretaría
 */
class SecretariaController extends Controller
{
    public function behaviors(): array
    {
        return Comportamientos::api(['secretaria']);
    }

    public function actionResumen(): array
    {
        return [
            // Solo los que esperan a Secretaría (los observados esperan que el estudiante corrija)
            'ingresantes_pendientes' => (int) Estudiante::find()
                ->where(['estado_general' => 'pendiente_secretaria'])->count(),
            'cursadas_pendientes' => (int) InscripcionMateria::find()->alias('im')
                ->innerJoinWith('estudiante e', false)
                ->where(['im.estado_secretaria' => 'pendiente', 'im.anio_lectivo' => (int) date('Y')])
                ->andWhere(['e.estado_general' => Estudiante::ESTADOS_ACEPTADOS])
                ->count(),
        ];
    }
}
