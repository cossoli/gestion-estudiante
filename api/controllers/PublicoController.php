<?php

namespace app\controllers;

use app\models\Carrera;
use app\models\Materia;
use app\models\forms\InscripcionForm;
use Yii;
use yii\filters\ContentNegotiator;
use yii\rest\Controller;
use yii\web\Response;

/**
 * Lo que se usa sin iniciar sesión.
 *
 * GET  /publico/carreras     todas las carreras, con `activa` (inscripción abierta o cupo cerrado)
 * GET  /publico/carreras/{id}/materias  materias activas de una carrera (registro de docentes)
 * POST /publico/inscripcion  alta de un ingresante; devuelve el token para entrar a su panel
 */
class PublicoController extends Controller
{
    public function behaviors(): array
    {
        return [
            'contentNegotiator' => [
                'class' => ContentNegotiator::class,
                'formats' => ['application/json' => Response::FORMAT_JSON],
            ],
        ];
    }

    protected function verbs(): array
    {
        return ['carreras' => ['GET'], 'materias' => ['GET'], 'inscripcion' => ['POST']];
    }

    public function actionCarreras(): array
    {
        return Carrera::find()->select(['id_carrera', 'nombre_carrera', 'activa', 'inscripcion_abierta'])->orderBy('nombre_carrera')->asArray()->all();
    }

    public function actionMaterias(int $id): array
    {
        return Materia::find()
            ->select(['id_materia', 'nombre_materia', 'codigo_materia', 'formato', 'cuatrimestre', 'anio_plan'])
            ->where(['id_carrera' => $id, 'activa' => true])
            ->orderBy(['anio_plan' => SORT_ASC, 'nombre_materia' => SORT_ASC])
            ->asArray()->all();
    }

    public function actionInscripcion()
    {
        $form = new InscripcionForm(['scenario' => InscripcionForm::ALTA]);
        $form->load(Yii::$app->request->getBodyParams(), '');
        $token = $form->inscribir();
        if ($token === null) {
            Yii::$app->response->statusCode = 422;
            return $form;
        }
        Yii::$app->response->statusCode = 201;
        return ['dni' => $form->dni, 'token' => $token];
    }
}
