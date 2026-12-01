<?php

namespace app\controllers;

use app\components\Comportamientos;
use app\models\Carrera;
use app\models\Docente;
use app\models\Materia;
use yii\rest\Controller;

/**
 * Listas para los formularios: carreras, materias de una carrera y docentes.
 */
class CatalogoController extends Controller
{
    public function behaviors(): array
    {
        // docente: para "Agregar materia" en su panel
        return Comportamientos::api(['secretaria', 'tic', 'directivos', 'docente']);
    }

    public function actionCarreras(): array
    {
        return Carrera::find()->where(['activa' => true])->orderBy('nombre_carrera')->all();
    }

    public function actionMaterias(int $id): array
    {
        return Materia::find()
            ->where(['id_carrera' => $id, 'activa' => true])
            ->orderBy(['anio_plan' => SORT_ASC, 'nombre_materia' => SORT_ASC])
            ->all();
    }

    public function actionDocentes(): array
    {
        return Docente::find()->where(['activo' => true])->orderBy(['apellido' => SORT_ASC, 'nombre' => SORT_ASC])->all();
    }
}
