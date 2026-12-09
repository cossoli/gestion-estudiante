<?php

namespace app\controllers;

use app\components\Comportamientos;
use app\models\Correlativa;
use app\models\Cursada;
use app\models\Estudiante;
use app\models\InscripcionMateria;
use Yii;
use yii\rest\Controller;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;

/**
 * Verificación de cursadas por Secretaría.
 *
 * GET   /cursadas?anio=2026                         alumnos aceptados con sus materias del año y correlativas
 * PATCH /inscripciones-materia/{id}                 { "estado": "apto|no_apto|pendiente", "observaciones": "" }
 * PUT   /inscripciones-materia/{id}/resultado       { "resultado": "aprobado|desaprobado|promocion|ausente|abandono" }
 */
class VerificacionCursadaController extends Controller
{
    public function behaviors(): array
    {
        return Comportamientos::api(['secretaria']);
    }

    protected function verbs(): array
    {
        return ['index' => ['GET'], 'verificar' => ['PATCH'], 'resultado' => ['PUT']];
    }

    public function actionIndex(): array
    {
        $anio = (int) Yii::$app->request->get('anio', date('Y'));

        $alumnos = Estudiante::find()
            ->with('carrera')
            ->where(['estado_general' => Estudiante::ESTADOS_ACEPTADOS])
            ->orderBy(['apellido' => SORT_ASC, 'nombre' => SORT_ASC])
            ->indexBy('id_estudiante')
            ->all();
        if (!$alumnos) {
            return [];
        }
        $ids = array_keys($alumnos);

        $inscripciones = InscripcionMateria::find()
            ->with('materia.carrera')
            ->where(['id_estudiante' => $ids, 'anio_lectivo' => $anio])
            ->all();

        $idsMaterias = array_unique(array_map(fn($i) => $i->id_materia, $inscripciones));
        $correlativas = [];
        foreach (Correlativa::find()->with('requerida')->where(['id_materia' => $idsMaterias])->all() as $c) {
            $correlativas[$c->id_materia][] = $c;
        }

        // Resultados de cursada de estos alumnos: [alumno][materia] => [resultados...]
        $historial = [];
        $resultadoDelAnio = [];
        foreach (Cursada::find()->where(['id_estudiante' => $ids])->andWhere(['not', ['resultado' => null]])
                     ->orderBy(['fecha_resultado' => SORT_ASC])->asArray()->all() as $c) {
            $historial[$c['id_estudiante']][$c['id_materia']][] = $c['resultado'];
            if ((int) $c['anio_cursada'] === $anio) {
                $resultadoDelAnio[$c['id_estudiante']][$c['id_materia']] = $c;
            }
        }

        $materiasPorAlumno = [];
        foreach ($inscripciones as $i) {
            $ok = $fail = [];
            foreach ($correlativas[$i->id_materia] ?? [] as $c) {
                $resultados = $historial[$i->id_estudiante][$c->id_materia_requerida] ?? [];
                if ($c->laCumple($resultados)) {
                    $ok[] = $c->getEtiqueta();
                } else {
                    $fail[] = $c->getEtiqueta();
                }
            }
            $materiasPorAlumno[$i->id_estudiante][] = [
                'id_inscripcion_materia' => $i->id_inscripcion_materia,
                'id_materia' => $i->id_materia,
                'nombre_materia' => $i->materia->nombre_materia,
                'codigo_materia' => $i->materia->codigo_materia,
                'formato' => $i->materia->formato,
                'carrera_materia' => $i->materia->carrera->nombre_carrera ?? null,
                'verificacion' => $i->getVerificacion(),
                'observaciones' => $i->observaciones,
                'resultado' => $resultadoDelAnio[$i->id_estudiante][$i->id_materia]['resultado'] ?? null,
                'cargado_por' => $resultadoDelAnio[$i->id_estudiante][$i->id_materia]['cargado_por'] ?? null,
                'fecha_carga' => $resultadoDelAnio[$i->id_estudiante][$i->id_materia]['fecha_carga'] ?? null,
                'correlativas_ok' => $ok,
                'correlativas_fail' => $fail,
            ];
        }

        $respuesta = [];
        foreach ($alumnos as $id => $a) {
            $respuesta[] = [
                'id_estudiante' => $id,
                'apellido' => $a->apellido,
                'nombre' => $a->nombre,
                'dni' => $a->dni,
                'correo' => $a->correo,
                'anio_actual' => $a->anio_actual,
                'nombre_carrera' => $a->carrera->nombre_carrera ?? '—',
                'materias' => $materiasPorAlumno[$id] ?? [],
            ];
        }
        return $respuesta;
    }

    public function actionVerificar(int $id): array
    {
        $insc = $this->buscar($id);
        $estado = Yii::$app->request->getBodyParam('estado');
        if (!in_array($estado, ['apto', 'no_apto', 'pendiente'], true)) {
            throw new BadRequestHttpException('Estado inválido.');
        }
        $insc->verificar($estado, trim((string) Yii::$app->request->getBodyParam('observaciones', '')));
        return ['id_inscripcion_materia' => $id, 'verificacion' => $insc->getVerificacion()];
    }

    public function actionResultado(int $id): array
    {
        $insc = $this->buscar($id);
        $resultado = Yii::$app->request->getBodyParam('resultado');
        if (!in_array($resultado, Cursada::RESULTADOS, true)) {
            throw new BadRequestHttpException('Resultado inválido.');
        }
        $cursada = $insc->cargarResultado($resultado);
        $cursada->refresh();
        return ['id_inscripcion_materia' => $id, 'resultado' => $resultado,
            'cargado_por' => $cursada->cargado_por, 'fecha_carga' => $cursada->fecha_carga];
    }

    private function buscar(int $id): InscripcionMateria
    {
        $insc = InscripcionMateria::findOne($id);
        if ($insc === null) {
            throw new NotFoundHttpException('Inscripción no encontrada.');
        }
        return $insc;
    }
}
