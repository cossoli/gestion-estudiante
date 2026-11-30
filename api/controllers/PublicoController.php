<?php

namespace app\controllers;

use app\models\Carrera;
use app\models\forms\InscripcionForm;
use Yii;
use yii\filters\ContentNegotiator;
use yii\rest\Controller;
use yii\web\Response;

/**
 * Lo que se usa sin iniciar sesión.
 *
 * GET  /publico/carreras     todas las carreras, con `activa` (inscripción abierta o cupo cerrado)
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
        return ['carreras' => ['GET'], 'inscripcion' => ['POST']];
    }

    public function actionCarreras(): array
    {
        return Carrera::find()->select(['id_carrera', 'nombre_carrera', 'activa'])->orderBy('nombre_carrera')->asArray()->all();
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
