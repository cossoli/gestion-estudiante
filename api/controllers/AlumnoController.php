<?php

namespace app\controllers;

use app\components\Comportamientos;
use app\models\Estudiante;
use app\models\forms\InscripcionForm;
use app\models\InscripcionMateria;
use app\models\InscripcionMesa;
use app\models\Mesa;
use Yii;
use yii\db\Expression;
use yii\db\Query;
use yii\rest\Controller;
use yii\web\BadRequestHttpException;
use yii\web\ConflictHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

/**
 * Panel del estudiante. El alumno sale siempre del token (antes venía un ?dni= en cada pedido
 * y cualquiera podía ver o anotar a otro alumno cambiándolo).
 *
 * GET  /alumno/yo                         datos, carreras, estado de la inscripción y observaciones
 * PUT  /alumno/datos                      corregir la inscripción (solo pendiente u observada)
 * GET  /alumno/materias                   materias del año lectivo, con resultado de cursada
 * GET  /alumno/materias-disponibles?id_carrera=
 * POST /alumno/materias                   {id_materia}  pedir inscripción a una materia
 * GET  /alumno/mesas                      mesas abiertas de sus carreras + las del turno en que está anotado
 * POST /alumno/mesas/{id}/inscripcion
 * GET  /alumno/mesas/{id}/constancia
 * GET  /alumno/historial                  cursadas con resultado y finales rendidos
 * POST /alumno/carreras                   {id_carrera}  anotarse en otro profesorado (ya aprobado)
 */
class AlumnoController extends Controller
{
    private ?Estudiante $alumno = null;

    public function behaviors(): array
    {
        return Comportamientos::api(['estudiante']);
    }

    protected function verbs(): array
    {
        return [
            'yo' => ['GET'], 'datos' => ['PUT'], 'materias' => ['GET'], 'materias-disponibles' => ['GET'],
            'pedir-materia' => ['POST'], 'mesas' => ['GET'], 'inscribir-mesa' => ['POST'], 'constancia' => ['GET'],
            'historial' => ['GET'], 'agregar-carrera' => ['POST'],
        ];
    }

    private function alumno(): Estudiante
    {
        if ($this->alumno === null) {
            $this->alumno = Estudiante::find()->with(['carrera', 'carrerasCursadas.carrera', 'revision'])
                ->where(['dni' => Yii::$app->user->identity->dni])->one();
            if ($this->alumno === null) {
                throw new NotFoundHttpException('No encontramos tu inscripción.');
            }
        }
        return $this->alumno;
    }

    private function exigirAprobado(): Estudiante
    {
        $a = $this->alumno();
        if (!in_array($a->estado_general, Estudiante::ESTADOS_ACEPTADOS, true)) {
            throw new ForbiddenHttpException('Tu inscripción todavía no fue aprobada por Secretaría.');
        }
        return $a;
    }

    /** Ids de las carreras que cursa (la principal siempre cuenta) */
    private function idsCarreras(Estudiante $a): array
    {
        return array_values(array_unique(array_merge([(int) $a->id_carrera], array_map(fn($c) => (int) $c->id_carrera, $a->carrerasCursadas))));
    }

    public function actionYo(): array
    {
        $a = $this->alumno();
        $carreras = $a->carrerasCursadas
            ? array_map(fn($c) => ['id_carrera' => (int) $c->id_carrera, 'nombre_carrera' => $c->carrera->nombre_carrera ?? '—',
                'anio_actual' => (int) $c->anio_actual, 'anio_cohorte' => $c->anio_cohorte], $a->carrerasCursadas)
            : [['id_carrera' => (int) $a->id_carrera, 'nombre_carrera' => $a->carrera->nombre_carrera ?? '—',
                'anio_actual' => (int) $a->anio_actual, 'anio_cohorte' => $a->anio_cohorte]];

        $hasta = Yii::$app->params['inscripcionMateriasHasta'] ?? null;
        return $a->getAttributes(['apellido', 'nombre', 'dni', 'correo', 'telefono', 'fecha_nacimiento', 'domicilio',
                'localidad', 'anio_cohorte', 'estado_general'])
            + [
                'carreras' => $carreras,
                'observaciones' => $a->revision->observaciones_secretaria ?? null,
                'puede_editar' => $a->estaPendienteDeRevision(),
                'inscripcion_materias_abierta' => !$hasta || date('Y-m-d') < $hasta,
                'anio_lectivo' => (int) date('Y'),
            ];
    }

    /** Un alumno ya aprobado se anota en otro profesorado (1.er año, cohorte de este año) */
    public function actionAgregarCarrera(): array
    {
        $a = $this->exigirAprobado();
        $error = $a->agregarCarrera((int) Yii::$app->request->getBodyParam('id_carrera'), 1, null, true);
        if ($error !== null) {
            throw new BadRequestHttpException($error);
        }
        $this->alumno = null; // volver a leer las carreras
        return $this->actionYo();
    }

    public function actionDatos()
    {
        $a = $this->alumno();
        if (!$a->estaPendienteDeRevision()) {
            throw new ForbiddenHttpException('Secretaría ya revisó tu inscripción. Para cambiar un dato, comunicate con Secretaría.');
        }
        $form = InscripcionForm::paraEditar($a);
        $form->load(Yii::$app->request->getBodyParams(), '');
        if (!$form->actualizar()) {
            Yii::$app->response->statusCode = 422;
            return $form;
        }
        $this->alumno = null;
        return $this->actionYo();
    }

    public function actionMaterias(): array
    {
        return (new Query())
            ->select(['im.id_inscripcion_materia', 'im.estado_secretaria', 'im.observaciones',
                'm.id_materia', 'm.nombre_materia', 'm.codigo_materia', 'm.formato', 'm.cuatrimestre', 'm.anio_plan', 'm.id_carrera',
                'resultado_cursada' => 'cu.resultado'])
            ->from(['im' => InscripcionMateria::tableName()])
            ->innerJoin(['m' => 'materias'], 'm.id_materia = im.id_materia')
            ->leftJoin(['cu' => 'cursadas'], 'cu.id_estudiante = im.id_estudiante AND cu.id_materia = im.id_materia AND cu.anio_cursada = im.anio_lectivo')
            ->where(['im.id_estudiante' => $this->alumno()->id_estudiante, 'im.anio_lectivo' => (int) date('Y')])
            ->orderBy(['m.anio_plan' => SORT_ASC, 'm.cuatrimestre' => SORT_ASC, 'm.nombre_materia' => SORT_ASC])
            ->all();
    }

    public function actionMateriasDisponibles(int $id_carrera): array
    {
        $a = $this->exigirAprobado();
        if (!in_array($id_carrera, $this->idsCarreras($a), true)) {
            throw new ForbiddenHttpException('No cursás esa carrera.');
        }
        return (new Query())
            ->select(['id_materia', 'nombre_materia', 'codigo_materia', 'formato', 'cuatrimestre', 'anio_plan'])
            ->from('materias')
            ->where(['id_carrera' => $id_carrera, 'activa' => true])
            ->andWhere(['not in', 'id_materia', (new Query())->select('id_materia')->from(InscripcionMateria::tableName())
                ->where(['id_estudiante' => $a->id_estudiante, 'anio_lectivo' => (int) date('Y')])])
            ->orderBy(['anio_plan' => SORT_ASC, 'cuatrimestre' => SORT_ASC, 'nombre_materia' => SORT_ASC])
            ->all();
    }

    public function actionPedirMateria(): array
    {
        $a = $this->exigirAprobado();
        $hasta = Yii::$app->params['inscripcionMateriasHasta'] ?? null;
        if ($hasta && date('Y-m-d') >= $hasta) {
            throw new ForbiddenHttpException('La inscripción a materias está cerrada.');
        }
        $idMateria = (int) Yii::$app->request->getBodyParam('id_materia');
        $materia = (new Query())->from('materias')->where(['id_materia' => $idMateria, 'activa' => true])->one();
        if (!$materia || !in_array((int) $materia['id_carrera'], $this->idsCarreras($a), true)) {
            throw new NotFoundHttpException('Esa materia no está disponible para vos.');
        }
        $insc = new InscripcionMateria([
            'id_estudiante' => $a->id_estudiante, 'id_materia' => $idMateria, 'anio_lectivo' => (int) date('Y'),
            'tipo_inscripcion' => 'manual', 'estado_secretaria' => 'pendiente', 'habilitada' => false,
        ]);
        try {
            $insc->save(false);
        } catch (\yii\db\IntegrityException $e) {
            throw new ConflictHttpException('Ya estás anotado/a en esa materia.');
        }
        Yii::$app->response->statusCode = 201;
        return ['ok' => true];
    }

    public function actionMesas(): array
    {
        $a = $this->alumno();
        return array_map(function ($m) {
            $m['inscripto'] = (bool) $m['inscripto'];
            $m['activa'] = (bool) $m['activa'];
            $m['hora_mesa'] = $m['hora_mesa'] && substr($m['hora_mesa'], 0, 5) !== '00:00' ? substr($m['hora_mesa'], 0, 5) : null;
            return $m;
        }, (new Query())
            ->select(['mf.id_mesa', 'mf.turno', 'mf.anio', 'mf.fecha_mesa', 'mf.hora_mesa', 'mf.aula', 'mf.condicion', 'mf.activa',
                'm.nombre_materia', 'c.nombre_carrera',
                'docente' => new Expression("COALESCE(d.apellido || ', ' || d.nombre, '')"),
                'inscripto' => new Expression('im.id_inscripcion IS NOT NULL')])
            ->from(['mf' => Mesa::tableName()])
            ->innerJoin(['m' => 'materias'], 'm.id_materia = mf.id_materia')
            ->innerJoin(['c' => 'carreras'], 'c.id_carrera = m.id_carrera')
            ->leftJoin(['d' => 'docentes'], 'd.id_docente = mf.id_docente')
            ->leftJoin(['im' => InscripcionMesa::tableName()], 'im.id_mesa = mf.id_mesa AND im.id_estudiante = :e', [':e' => $a->id_estudiante])
            // Mesas abiertas, y las cerradas del turno actual en las que está anotado y todavía no tiene nota
            ->where(['or', ['mf.activa' => true], ['and', 'im.id_inscripcion IS NOT NULL', 'im.resultado IS NULL',
                ['or', new Expression('mf.fecha_mesa >= CURRENT_DATE - 45'),
                       ['and', 'mf.fecha_mesa IS NULL', new Expression('mf.anio >= EXTRACT(YEAR FROM CURRENT_DATE)')]]]])
            ->andWhere(['m.id_carrera' => $this->idsCarreras($a)])
            ->orderBy(new Expression('mf.fecha_mesa ASC NULLS LAST, m.nombre_materia'))
            ->all());
    }

    public function actionInscribirMesa(int $id): array
    {
        $a = $this->exigirAprobado();
        $mesa = Mesa::find()->with('materia')->where(['id_mesa' => $id, 'activa' => true])->one();
        if ($mesa === null || !in_array((int) $mesa->materia->id_carrera, $this->idsCarreras($a), true)) {
            throw new NotFoundHttpException('La mesa no está disponible.');
        }
        if (!InscripcionMesa::find()->where(['id_estudiante' => $a->id_estudiante, 'id_mesa' => $id])->exists()) {
            (new InscripcionMesa(['id_estudiante' => $a->id_estudiante, 'id_mesa' => $id]))->save(false);
        }
        Yii::$app->response->statusCode = 201;
        return ['ok' => true];
    }

    public function actionConstancia(int $id): array
    {
        $fila = (new Query())
            ->select(['e.apellido', 'e.nombre', 'e.dni', 'c.nombre_carrera', 'm.nombre_materia',
                'mf.turno', 'mf.anio', 'mf.fecha_mesa', 'mf.hora_mesa', 'mf.aula', 'mf.condicion',
                'docente' => new Expression("NULLIF(COALESCE(d.apellido || ', ' || d.nombre, ''), '')"),
                'im.fecha_inscripcion'])
            ->from(['im' => InscripcionMesa::tableName()])
            ->innerJoin(['e' => 'estudiantes'], 'e.id_estudiante = im.id_estudiante')
            ->innerJoin(['mf' => Mesa::tableName()], 'mf.id_mesa = im.id_mesa')
            ->innerJoin(['m' => 'materias'], 'm.id_materia = mf.id_materia')
            ->innerJoin(['c' => 'carreras'], 'c.id_carrera = m.id_carrera')
            ->leftJoin(['d' => 'docentes'], 'd.id_docente = mf.id_docente')
            ->where(['im.id_estudiante' => $this->alumno()->id_estudiante, 'im.id_mesa' => $id])
            ->one();
        if (!$fila) {
            throw new NotFoundHttpException('No estás inscripto/a en esa mesa.');
        }
        $fila['hora_mesa'] = $fila['hora_mesa'] && substr($fila['hora_mesa'], 0, 5) !== '00:00' ? substr($fila['hora_mesa'], 0, 5) : null;
        return $fila;
    }

    public function actionHistorial(): array
    {
        $id = $this->alumno()->id_estudiante;
        return [
            'cursadas' => (new Query())
                ->select(['cu.resultado', 'cu.anio_cursada', 'm.nombre_materia', 'c.nombre_carrera'])
                ->from(['cu' => 'cursadas'])
                ->innerJoin(['m' => 'materias'], 'm.id_materia = cu.id_materia')
                ->innerJoin(['c' => 'carreras'], 'c.id_carrera = m.id_carrera')
                ->where(['cu.id_estudiante' => $id])->andWhere(['not', ['cu.resultado' => null]])
                ->orderBy(['cu.anio_cursada' => SORT_DESC, 'c.nombre_carrera' => SORT_ASC, 'm.nombre_materia' => SORT_ASC])
                ->all(),
            'finales' => array_map(fn($f) => ['nota_obtenida' => $f['nota_obtenida'] === null ? null : (float) $f['nota_obtenida']] + $f,
                (new Query())
                ->select(['im.resultado', 'im.nota_obtenida', 'mf.turno', 'mf.anio', 'mf.fecha_mesa', 'm.nombre_materia', 'c.nombre_carrera'])
                ->from(['im' => InscripcionMesa::tableName()])
                ->innerJoin(['mf' => Mesa::tableName()], 'mf.id_mesa = im.id_mesa')
                ->innerJoin(['m' => 'materias'], 'm.id_materia = mf.id_materia')
                ->innerJoin(['c' => 'carreras'], 'c.id_carrera = m.id_carrera')
                ->where(['im.id_estudiante' => $id])->andWhere(['not', ['im.resultado' => null]])
                ->orderBy(new Expression('mf.fecha_mesa DESC NULLS LAST'))
                ->all()),
        ];
    }
}
