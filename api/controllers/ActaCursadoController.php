<?php

namespace app\controllers;

use app\components\Comportamientos;
use app\models\Cursada;
use app\models\Docente;
use app\models\InscripcionMateria;
use app\models\Materia;
use Yii;
use yii\db\Expression;
use yii\db\Query;
use yii\rest\Controller;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;

/**
 * GET /actas-cursado?id_materia=12&anio=2026
 * Alumnos habilitados para cursar la materia ese año, con el resultado de su cursada.
 */
class ActaCursadoController extends Controller
{
    public function behaviors(): array
    {
        return Comportamientos::api(['secretaria']);
    }

    public function actionIndex(): array
    {
        $req = Yii::$app->request;
        $idMateria = (int) $req->get('id_materia');
        $anio = (int) $req->get('anio');
        if (!$idMateria || !$anio) {
            throw new BadRequestHttpException('Faltan id_materia y anio.');
        }

        $materia = Materia::find()->with('carrera')->where(['id_materia' => $idMateria])->one();
        if ($materia === null) {
            throw new NotFoundHttpException('Materia no encontrada.');
        }

        $docentes = Docente::find()
            ->innerJoin('docente_materias dm', 'dm.id_docente = docentes.id_docente')
            ->where(['dm.id_materia' => $idMateria, 'docentes.activo' => true])
            ->orderBy(['apellido' => SORT_ASC, 'nombre' => SORT_ASC])
            ->all();

        // Si el alumno tiene más de una cursada ese año, vale la que tiene resultado más reciente
        $ultimaCursada = (new Query())
            ->select(['c.resultado', 'c.fecha_resultado', 'c.obs_cursada'])
            ->from(['c' => Cursada::tableName()])
            ->where('c.id_estudiante = im.id_estudiante AND c.id_materia = im.id_materia AND c.anio_cursada = im.anio_lectivo')
            ->orderBy(new Expression('(c.resultado IS NULL), c.fecha_resultado DESC NULLS LAST, c.id_cursada DESC'))
            ->limit(1);

        $alumnos = (new Query())
            ->select(['e.apellido', 'e.nombre', 'e.dni', 'cu.resultado', 'cu.fecha_resultado', 'cu.obs_cursada'])
            ->from(['im' => InscripcionMateria::tableName()])
            ->innerJoin('estudiantes e', 'e.id_estudiante = im.id_estudiante')
            ->join('LEFT JOIN LATERAL', ['cu' => $ultimaCursada], 'TRUE')
            ->where(['im.id_materia' => $idMateria, 'im.anio_lectivo' => $anio, 'im.estado_secretaria' => 'habilitado'])
            ->orderBy(['e.apellido' => SORT_ASC, 'e.nombre' => SORT_ASC])
            ->all();

        $resumen = array_fill_keys(Cursada::RESULTADOS, 0) + ['sin_resultado' => 0];
        foreach ($alumnos as $a) {
            $resumen[$a['resultado'] ?? 'sin_resultado']++;
        }

        return [
            'materia' => $materia->toArray() + [
                'nombre_carrera' => $materia->carrera->nombre_carrera ?? null,
                'docentes' => array_map(fn(Docente $d) => $d->getNombreCompleto(), $docentes),
            ],
            'anio' => $anio,
            'alumnos' => $alumnos,
            'resumen' => $resumen,
        ];
    }
}
