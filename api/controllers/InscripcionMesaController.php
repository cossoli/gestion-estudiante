<?php

namespace app\controllers;

use app\components\Comportamientos;
use app\models\InscripcionMesa;
use Yii;
use yii\rest\Controller;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;

/**
 * PATCH /inscripciones-mesa/{id}
 *   { "estado_condicion": "apto" }                                   → verificar condición
 *   { "resultado": "aprobado", "nota_obtenida": 8, "obs_mesa": "" }  → cargar resultado
 */
class InscripcionMesaController extends Controller
{
    public function behaviors(): array
    {
        return Comportamientos::api(['secretaria']);
    }

    protected function verbs(): array
    {
        return ['update' => ['PATCH']];
    }

    public function actionUpdate(int $id)
    {
        $insc = InscripcionMesa::findOne($id);
        if ($insc === null) {
            throw new NotFoundHttpException('Inscripción no encontrada.');
        }
        $datos = Yii::$app->request->getBodyParams();

        if (array_key_exists('estado_condicion', $datos)) {
            $insc->scenario = InscripcionMesa::ESCENARIO_CONDICION;
        } elseif (array_key_exists('resultado', $datos)) {
            $insc->scenario = InscripcionMesa::ESCENARIO_RESULTADO;
        } else {
            throw new BadRequestHttpException('Mandá "estado_condicion" o "resultado".');
        }

        $insc->load($datos, '');
        if (!$insc->save()) {
            Yii::$app->response->statusCode = 422;
            return $insc;   // Yii serializa los errores de validación
        }
        $insc->refresh();
        return $insc;
    }
}
