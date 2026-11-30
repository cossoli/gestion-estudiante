<?php

namespace app\controllers;

use app\components\Comportamientos;
use app\models\InscripcionMateria;
use Yii;
use yii\db\Query;
use yii\rest\Controller;

/**
 * Inscriptos habilitados por materia.
 *
 * GET /inscriptos-por-materia?anio=2026&id_carrera=3   totales por materia (incluye las que tienen 0)
 * GET /inscriptos-por-materia/{id}?anio=2026           alumnos de una materia
 */
class InscriptosMateriaController extends Controller
{
    public function behaviors(): array
    {
        return Comportamientos::api(['secretaria', 'tic']);
    }

    public function actionIndex(): array
    {
        $req = Yii::$app->request;
        $anio = (int) $req->get('anio', date('Y'));

        $query = (new Query())
            ->select([
                'm.id_materia', 'm.nombre_materia', 'm.anio_plan', 'c.id_carrera', 'c.nombre_carrera',
                'inscriptos' => 'COUNT(im.id_inscripcion_materia)',
            ])
            ->from(['m' => 'materias'])
            ->innerJoin(['c' => 'carreras'], 'c.id_carrera = m.id_carrera')
            // La condición del año va en el JOIN para que las materias sin inscriptos sigan apareciendo con 0
            ->leftJoin(['im' => InscripcionMateria::tableName()],
                "im.id_materia = m.id_materia AND im.estado_secretaria = 'habilitado' AND im.anio_lectivo = :anio",
                [':anio' => $anio])
            ->where(['m.activa' => true])
            ->groupBy(['m.id_materia', 'c.id_carrera'])
            ->orderBy(['c.nombre_carrera' => SORT_ASC, 'm.anio_plan' => SORT_ASC, 'm.nombre_materia' => SORT_ASC]);

        if ($idCarrera = (int) $req->get('id_carrera')) {
            $query->andWhere(['c.id_carrera' => $idCarrera]);
        }

        $anios = (new Query())->select('anio_lectivo')->distinct()->from(InscripcionMateria::tableName())
            ->orderBy(['anio_lectivo' => SORT_DESC])->column();

        return [
            'anio' => $anio,
            'anios' => array_map('intval', $anios),
            'materias' => array_map(fn($r) => ['inscriptos' => (int) $r['inscriptos']] + $r, $query->all()),
        ];
    }

    public function actionView(int $id): array
    {
        $anio = (int) Yii::$app->request->get('anio', date('Y'));
        return (new Query())
            ->select(['e.apellido', 'e.nombre', 'e.dni', 'e.correo'])
            ->from(['im' => InscripcionMateria::tableName()])
            ->innerJoin(['e' => 'estudiantes'], 'e.id_estudiante = im.id_estudiante')
            ->where(['im.id_materia' => $id, 'im.estado_secretaria' => 'habilitado', 'im.anio_lectivo' => $anio])
            ->orderBy(['e.apellido' => SORT_ASC, 'e.nombre' => SORT_ASC])
            ->all();
    }
}
