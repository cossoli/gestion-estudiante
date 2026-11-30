<?php

namespace app\controllers;

use app\components\Comportamientos;
use Yii;
use yii\db\Query;
use yii\rest\Controller;

/**
 * Panel de Directivos (solo lectura).
 *
 * GET /directivos/resumen                 alumnos activos por carrera y por año, docentes por carrera
 * GET /directivos/alumnos?q=&id_carrera=&anio=
 * GET /directivos/docentes?q=&id_carrera=
 * GET /directivos/estadisticas/finales?anio=&turno=&condicion=&id_carrera=
 * GET /directivos/estadisticas/cursadas?anio=&id_carrera=
 */
class DirectivosController extends Controller
{
    /** No cuentan como alumnos activos (antes se comparaba con 'rechazado', que no existe en la base) */
    private const ESTADOS_NO_ACTIVOS = ['rechazado_secretaria', 'inactivo'];

    public function behaviors(): array
    {
        return Comportamientos::api(['directivos']);
    }

    public function actionResumen(): array
    {
        $db = Yii::$app->db;
        $alumnosPorCarrera = (new Query())
            ->select(['c.nombre_carrera', 'total' => 'COUNT(e.id_estudiante)'])
            ->from(['c' => 'carreras'])
            ->leftJoin(['e' => 'estudiantes'], ['and', 'e.id_carrera = c.id_carrera', ['not in', 'e.estado_general', self::ESTADOS_NO_ACTIVOS]])
            ->where(['c.activa' => true])
            ->groupBy('c.id_carrera')->orderBy('c.nombre_carrera')->all($db);

        $activos = ['not in', 'e.estado_general', self::ESTADOS_NO_ACTIVOS];
        $porAnio = (new Query())
            ->select(['e.anio_actual', 'total' => 'COUNT(*)'])
            ->from(['e' => 'estudiantes'])->where($activos)
            ->groupBy('e.anio_actual')->orderBy('e.anio_actual')->all($db);
        $porCarreraYAnio = (new Query())
            ->select(['c.nombre_carrera', 'e.anio_actual', 'total' => 'COUNT(*)'])
            ->from(['e' => 'estudiantes'])->innerJoin(['c' => 'carreras'], 'c.id_carrera = e.id_carrera')
            ->where($activos)
            ->groupBy(['c.nombre_carrera', 'e.anio_actual'])->orderBy(['c.nombre_carrera' => SORT_ASC, 'e.anio_actual' => SORT_ASC])->all($db);

        $docentesPorCarrera = (new Query())
            ->select(['c.nombre_carrera', 'total' => 'COUNT(DISTINCT dm.id_docente)'])
            ->from(['c' => 'carreras'])
            ->innerJoin(['m' => 'materias'], 'm.id_carrera = c.id_carrera')
            ->innerJoin(['dm' => 'docente_materias'], 'dm.id_materia = m.id_materia')
            ->innerJoin(['d' => 'docentes'], 'd.id_docente = dm.id_docente AND d.activo = TRUE')
            ->groupBy('c.nombre_carrera')->orderBy('c.nombre_carrera')->all($db);

        $entero = fn(array $filas) => array_map(fn($f) => array_map(fn($v) => is_numeric($v) ? (int) $v : $v, $f), $filas);
        return [
            'alumnos_por_carrera' => $entero($alumnosPorCarrera),
            'alumnos_por_anio' => $entero($porAnio),
            'alumnos_por_carrera_y_anio' => $entero($porCarreraYAnio),
            'docentes_por_carrera' => $entero($docentesPorCarrera),
        ];
    }

    public function actionAlumnos(): array
    {
        $req = Yii::$app->request;
        $q = trim((string) $req->get('q', ''));
        $query = (new Query())
            ->select(['e.apellido', 'e.nombre', 'e.dni', 'e.anio_actual', 'e.estado_general', 'c.nombre_carrera'])
            ->from(['e' => 'estudiantes'])
            ->innerJoin(['c' => 'carreras'], 'c.id_carrera = e.id_carrera')
            ->orderBy(['e.apellido' => SORT_ASC, 'e.nombre' => SORT_ASC])
            ->limit(200);
        if ($q !== '') {
            $query->andWhere(['or', ['ilike', 'e.apellido', $q], ['ilike', 'e.nombre', $q], ['ilike', 'e.dni', $q]]);
        }
        if ($id = (int) $req->get('id_carrera')) {
            $query->andWhere(['e.id_carrera' => $id]);
        }
        if ($anio = (int) $req->get('anio')) {
            $query->andWhere(['e.anio_actual' => $anio]);
        }
        return $query->all();
    }

    public function actionDocentes(): array
    {
        $req = Yii::$app->request;
        $q = trim((string) $req->get('q', ''));
        $query = (new Query())
            ->select([
                'd.id_docente', 'd.apellido', 'd.nombre', 'd.email',
                'carreras' => "STRING_AGG(DISTINCT c.nombre_carrera, ', ' ORDER BY c.nombre_carrera)",
            ])
            ->from(['d' => 'docentes'])
            ->innerJoin(['dm' => 'docente_materias'], 'dm.id_docente = d.id_docente')
            ->innerJoin(['m' => 'materias'], 'm.id_materia = dm.id_materia')
            ->innerJoin(['c' => 'carreras'], 'c.id_carrera = m.id_carrera')
            ->where(['d.activo' => true])
            ->groupBy('d.id_docente')
            ->orderBy(['d.apellido' => SORT_ASC, 'd.nombre' => SORT_ASC])
            ->limit(200);
        if ($q !== '') {
            $query->andWhere(['or', ['ilike', 'd.apellido', $q], ['ilike', 'd.nombre', $q]]);
        }
        if ($id = (int) $req->get('id_carrera')) {
            $query->andWhere(['c.id_carrera' => $id]);
        }
        return $query->all();
    }

    public function actionEstadisticasFinales(): array
    {
        $req = Yii::$app->request;
        $idCarrera = (int) $req->get('id_carrera');
        $grupo = $idCarrera
            ? ['id_grupo' => 'ma.id_materia', 'grupo' => 'ma.nombre_materia']
            : ['id_grupo' => 'c.id_carrera', 'grupo' => 'c.nombre_carrera'];

        $query = (new Query())
            ->select(array_merge(['m.anio', 'm.turno'], $grupo, [
                'anotados' => 'COUNT(*)',
                'presentes' => "COUNT(*) FILTER (WHERE im.resultado IN ('aprobado','reprobado'))",
                'aprobados' => "COUNT(*) FILTER (WHERE im.resultado = 'aprobado')",
                'desaprobados' => "COUNT(*) FILTER (WHERE im.resultado = 'reprobado')",
                'ausentes' => "COUNT(*) FILTER (WHERE im.resultado = 'ausente')",
                'sin_cargar' => 'COUNT(*) FILTER (WHERE im.resultado IS NULL)',
                'promedio' => "ROUND(AVG(im.nota_obtenida) FILTER (WHERE im.resultado IN ('aprobado','reprobado')), 2)",
            ]))
            ->from(['im' => 'inscripciones_mesas'])
            ->innerJoin(['m' => 'mesas_finales'], 'm.id_mesa = im.id_mesa')
            ->innerJoin(['ma' => 'materias'], 'ma.id_materia = m.id_materia')
            ->innerJoin(['c' => 'carreras'], 'c.id_carrera = ma.id_carrera')
            ->groupBy(['m.anio', 'm.turno', 'id_grupo', 'grupo'])
            ->orderBy(['m.anio' => SORT_DESC, 'm.turno' => SORT_ASC, 'grupo' => SORT_ASC]);

        if ($anio = (int) $req->get('anio')) {
            $query->andWhere(['m.anio' => $anio]);
        }
        if ($turno = $req->get('turno')) {
            $query->andWhere(['m.turno' => $turno]);
        }
        if (in_array($req->get('condicion'), ['regular', 'libre'], true)) {
            $query->andWhere(['m.condicion' => $req->get('condicion')]);
        }
        if ($idCarrera) {
            $query->andWhere(['ma.id_carrera' => $idCarrera]);
        }

        $filas = array_map(function ($f) {
            foreach (['anio', 'id_grupo', 'anotados', 'presentes', 'aprobados', 'desaprobados', 'ausentes', 'sin_cargar'] as $k) {
                $f[$k] = (int) $f[$k];
            }
            $f['promedio'] = $f['promedio'] === null ? null : (float) $f['promedio'];
            return $f;
        }, $query->all());

        return [
            'anios' => array_map('intval', (new Query())->select('anio')->distinct()->from('mesas_finales')->orderBy(['anio' => SORT_DESC])->column()),
            'turnos' => (new Query())->select('turno')->distinct()->from('mesas_finales')->orderBy('turno')->column(),
            'carrera' => $idCarrera ? (new Query())->select('nombre_carrera')->from('carreras')->where(['id_carrera' => $idCarrera])->scalar() : null,
            'filas' => $filas,
        ];
    }

    public function actionEstadisticasCursadas(): array
    {
        $req = Yii::$app->request;
        $anio = (int) $req->get('anio');
        $idCarrera = (int) $req->get('id_carrera');
        $clave = $idCarrera ? 'ma.id_materia' : 'ma.id_carrera';

        // Base: inscripciones habilitadas con el resultado de su cursada (si hay más de una, la de resultado más reciente)
        $ultima = (new Query())->select('c.resultado')->from(['c' => 'cursadas'])
            ->where('c.id_estudiante = im.id_estudiante AND c.id_materia = im.id_materia AND c.anio_cursada = im.anio_lectivo')
            ->orderBy(new \yii\db\Expression('(c.resultado IS NULL), c.fecha_resultado DESC NULLS LAST, c.id_cursada DESC'))
            ->limit(1);
        $base = (new Query())
            ->select([
                'anio' => 'im.anio_lectivo', 'id_grupo' => $clave,
                'inscriptos' => 'COUNT(*)',
                'aprobados' => "COUNT(*) FILTER (WHERE cu.resultado = 'aprobado')",
                'promocionados' => "COUNT(*) FILTER (WHERE cu.resultado = 'promocion')",
                'desaprobados' => "COUNT(*) FILTER (WHERE cu.resultado = 'desaprobado')",
                'abandonos' => "COUNT(*) FILTER (WHERE cu.resultado = 'abandono')",
                'ausentes' => "COUNT(*) FILTER (WHERE cu.resultado = 'ausente')",
                'sin_resultado' => 'COUNT(*) FILTER (WHERE cu.resultado IS NULL)',
            ])
            ->from(['im' => 'inscripciones_materias'])
            ->innerJoin(['ma' => 'materias'], 'ma.id_materia = im.id_materia')
            ->join('LEFT JOIN LATERAL', ['cu' => $ultima], 'TRUE')
            ->where(['im.estado_secretaria' => 'habilitado'])
            ->groupBy(['anio', 'id_grupo']);

        // Cursadas con resultado sin inscripción habilitada ese año (historial cargado a mano)
        $historial = (new Query())
            ->select(['anio' => 'c.anio_cursada', 'id_grupo' => $clave, 'historial' => 'COUNT(*)'])
            ->from(['c' => 'cursadas'])
            ->innerJoin(['ma' => 'materias'], 'ma.id_materia = c.id_materia')
            ->where(['not', ['c.resultado' => null]])
            ->andWhere(['not exists', (new Query())->from(['im' => 'inscripciones_materias'])
                ->where('im.id_estudiante = c.id_estudiante AND im.id_materia = c.id_materia AND im.anio_lectivo = c.anio_cursada')
                ->andWhere(['im.estado_secretaria' => 'habilitado'])])
            ->groupBy(['anio', 'id_grupo']);

        if ($anio) {
            $base->andWhere(['im.anio_lectivo' => $anio]);
            $historial->andWhere(['c.anio_cursada' => $anio]);
        }
        if ($idCarrera) {
            $base->andWhere(['ma.id_carrera' => $idCarrera]);
            $historial->andWhere(['ma.id_carrera' => $idCarrera]);
        }

        $nombres = $idCarrera
            ? (new Query())->select(['nombre_materia', 'id_materia'])->from('materias')->indexBy('id_materia')->column()
            : (new Query())->select(['nombre_carrera', 'id_carrera'])->from('carreras')->indexBy('id_carrera')->column();

        $vacio = ['inscriptos' => 0, 'aprobados' => 0, 'promocionados' => 0, 'desaprobados' => 0,
                  'abandonos' => 0, 'ausentes' => 0, 'sin_resultado' => 0, 'historial' => 0];
        $filas = [];
        foreach ($base->all() as $r) {
            $filas[$r['anio'] . '-' . $r['id_grupo']] = array_merge($vacio, $r);
        }
        foreach ($historial->all() as $r) {
            $k = $r['anio'] . '-' . $r['id_grupo'];
            $filas[$k] = array_merge($filas[$k] ?? array_merge($vacio, ['anio' => $r['anio'], 'id_grupo' => $r['id_grupo']]),
                ['historial' => $r['historial']]);
        }
        $filas = array_map(function ($f) use ($nombres) {
            $f = array_map('intval', $f);
            $f['grupo'] = $nombres[$f['id_grupo']] ?? '—';
            return $f;
        }, array_values($filas));
        usort($filas, fn($a, $b) => [$b['anio'], $a['grupo']] <=> [$a['anio'], $b['grupo']]);

        $anios = (new Query())->select('anio')
            ->from(['x' => (new Query())->select(['anio' => 'anio_lectivo'])->from('inscripciones_materias')
                ->union((new Query())->select(['anio' => 'anio_cursada'])->from('cursadas'))])
            ->where(['not', ['anio' => null]])->orderBy(['anio' => SORT_DESC])->column();

        return [
            'anios' => array_map('intval', $anios),
            'carrera' => $idCarrera ? (new Query())->select('nombre_carrera')->from('carreras')->where(['id_carrera' => $idCarrera])->scalar() : null,
            'filas' => $filas,
        ];
    }
}
