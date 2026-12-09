<?php

namespace app\controllers;

use app\components\Comportamientos;
use app\models\Cursada;
use app\models\Docente;
use app\models\InscripcionMateria;
use app\models\InscripcionMesa;
use app\models\Materia;
use app\models\Mesa;
use app\models\Recurso;
use app\models\Reserva;
use Yii;
use yii\db\Query;
use yii\rest\Controller;
use yii\web\BadRequestHttpException;
use yii\web\ConflictHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

/**
 * Panel docente. El docente siempre es el de la sesión (antes se mandaba id_docente y cualquiera
 * podía consultar o modificar datos de otro docente).
 *
 * GET    /docente/yo                              datos y materias asignadas
 * POST   /docente/materias        {id_materia}    sumar una materia
 * DELETE /docente/materias/{id}                   quitar una materia
 * PUT    /docente/password        {actual, nueva}
 * GET    /docente/cursadas?id_materia=&anio=      alumnos habilitados de una de mis materias
 * PUT    /docente/cursadas/{idInscripcion}        {resultado}
 * GET    /docente/mesas                           mis mesas de examen
 * GET    /docente/mesas/{id}/inscriptos
 * PUT    /docente/inscripciones-mesa/{id}         {resultado, nota_obtenida}  (solo alumnos aptos)
 * GET    /docente/recursos                        recursos disponibles para reservar
 * GET    /docente/reservas                        mis reservas activas
 * POST   /docente/reservas                        {id_recurso, fecha, hora_inicio, aula, id_materia}
 * DELETE /docente/reservas/{id}
 */
class DocenteController extends Controller
{
    private ?Docente $docente = null;

    public function behaviors(): array
    {
        return Comportamientos::api(['docente']);
    }

    protected function verbs(): array
    {
        return [
            'yo' => ['GET'], 'agregar-materia' => ['POST'], 'quitar-materia' => ['DELETE'], 'password' => ['PUT'],
            'cursadas' => ['GET'], 'resultado-cursada' => ['PUT'], 'mesas' => ['GET'], 'inscriptos-mesa' => ['GET'],
            'nota-final' => ['PUT'], 'recursos' => ['GET'], 'reservas' => ['GET'], 'reservar' => ['POST'], 'cancelar-reserva' => ['DELETE'],
        ];
    }

    /** Docente de la sesión */
    private function yo(): Docente
    {
        if ($this->docente === null) {
            $this->docente = Docente::deSesion(Yii::$app->user->identity);
            if ($this->docente === null) {
                throw new ForbiddenHttpException('No se encontró el docente de esta sesión.');
            }
        }
        return $this->docente;
    }

    private function exigirMateria(int $idMateria): void
    {
        if (!$this->yo()->tieneMateria($idMateria)) {
            throw new ForbiddenHttpException('Esa materia no está asignada a vos.');
        }
    }

    // ── Datos y materias ──────────────────────────────────────

    public function actionYo(): array
    {
        $d = $this->yo();
        $materias = $d->getMaterias()->with('carrera')->where(['activa' => true])
            ->orderBy(['id_carrera' => SORT_ASC, 'anio_plan' => SORT_ASC, 'nombre_materia' => SORT_ASC])->all();
        return [
            'id_docente' => $d->id_docente,
            'apellido' => $d->apellido,
            'nombre' => $d->nombre,
            'email' => $d->email,
            'materias' => array_map(fn(Materia $m) => $m->toArray() + ['nombre_carrera' => $m->carrera->nombre_carrera ?? null], $materias),
        ];
    }

    public function actionAgregarMateria(): array
    {
        $idMateria = (int) Yii::$app->request->getBodyParam('id_materia');
        if (!Materia::find()->where(['id_materia' => $idMateria, 'activa' => true])->exists()) {
            throw new NotFoundHttpException('La materia no existe.');
        }
        if ($this->yo()->tieneMateria($idMateria)) {
            throw new ConflictHttpException('Ya tenés esa materia asignada.');
        }
        Yii::$app->db->createCommand()->insert('docente_materias', ['id_docente' => $this->yo()->id_docente, 'id_materia' => $idMateria])->execute();
        return $this->actionYo();
    }

    public function actionQuitarMateria(int $id): array
    {
        $this->exigirMateria($id);
        Yii::$app->db->createCommand()->delete('docente_materias', ['id_docente' => $this->yo()->id_docente, 'id_materia' => $id])->execute();
        return $this->actionYo();
    }

    public function actionPassword(): array
    {
        $req = Yii::$app->request;
        $error = $this->yo()->cambiarPassword((string) $req->getBodyParam('actual', ''), trim((string) $req->getBodyParam('nueva', '')));
        if ($error !== null) {
            throw new BadRequestHttpException($error);
        }
        return ['ok' => true];
    }

    // ── Cursadas ──────────────────────────────────────────────

    public function actionCursadas(): array
    {
        $req = Yii::$app->request;
        $idMateria = (int) $req->get('id_materia');
        $anio = (int) $req->get('anio', date('Y'));
        $this->exigirMateria($idMateria);

        $ultima = (new Query())->select(['c.resultado', 'c.cargado_por', 'c.fecha_carga'])->from(['c' => Cursada::tableName()])
            ->where('c.id_estudiante = im.id_estudiante AND c.id_materia = im.id_materia AND c.anio_cursada = im.anio_lectivo')
            ->orderBy(new \yii\db\Expression('(c.resultado IS NULL), c.fecha_resultado DESC NULLS LAST, c.id_cursada DESC'))->limit(1);

        return (new Query())
            ->select(['im.id_inscripcion_materia', 'e.apellido', 'e.nombre', 'e.dni', 'e.correo', 'resultado' => 'cu.resultado', 'cargado_por' => 'cu.cargado_por', 'fecha_carga' => 'cu.fecha_carga'])
            ->from(['im' => InscripcionMateria::tableName()])
            ->innerJoin(['e' => 'estudiantes'], 'e.id_estudiante = im.id_estudiante')
            ->join('LEFT JOIN LATERAL', ['cu' => $ultima], 'TRUE')
            ->where(['im.id_materia' => $idMateria, 'im.anio_lectivo' => $anio, 'im.estado_secretaria' => 'habilitado'])
            ->orderBy(['e.apellido' => SORT_ASC, 'e.nombre' => SORT_ASC])
            ->all();
    }

    public function actionResultadoCursada(int $id): array
    {
        $insc = InscripcionMateria::findOne($id);
        if ($insc === null) {
            throw new NotFoundHttpException('Inscripción no encontrada.');
        }
        $this->exigirMateria($insc->id_materia);
        $yaCargada = Cursada::find()->where([
            'id_estudiante' => $insc->id_estudiante,
            'id_materia' => $insc->id_materia,
            'anio_cursada' => $insc->anio_lectivo,
        ])->andWhere(['not', ['resultado' => null]])->exists();
        if ($yaCargada) {
            throw new ForbiddenHttpException('La cursada ya fue pasada y quedó cerrada. Si hay que corregirla, pedíselo a Secretaría.');
        }
        $resultado = Yii::$app->request->getBodyParam('resultado');
        if (!in_array($resultado, Cursada::RESULTADOS, true)) {
            throw new BadRequestHttpException('Resultado inválido.');
        }
        $cursada = $insc->cargarResultado($resultado);
        $cursada->refresh();
        return ['id_inscripcion_materia' => $id, 'resultado' => $resultado,
            'cargado_por' => $cursada->cargado_por, 'fecha_carga' => $cursada->fecha_carga];
    }

    // ── Finales ───────────────────────────────────────────────

    public function actionMesas(): array
    {
        return Mesa::find()->conTotales()->with(['materia.carrera'])
            ->where($this->condicionMisMesas())
            ->orderBy(new \yii\db\Expression('mesas_finales.anio DESC, mesas_finales.fecha_mesa DESC NULLS LAST'))
            ->all();
    }

    /**
     * Mesas que el docente puede ver y calificar: las que tiene como titular
     * y las de cualquier materia que dicta (una materia puede tener varios docentes).
     */
    private function condicionMisMesas(): array
    {
        $idDocente = $this->yo()->id_docente;
        return ['or',
            ['mesas_finales.id_docente' => $idDocente],
            ['mesas_finales.id_materia' => (new Query())->select('id_materia')
                ->from('docente_materias')->where(['id_docente' => $idDocente])],
        ];
    }

    private function miMesa(int $idMesa): Mesa
    {
        $mesa = Mesa::find()->where(['mesas_finales.id_mesa' => $idMesa])
            ->andWhere($this->condicionMisMesas())->one();
        if ($mesa === null) {
            throw new NotFoundHttpException('Mesa no encontrada entre las tuyas.');
        }
        return $mesa;
    }

    public function actionInscriptosMesa(int $id): array
    {
        $this->miMesa($id);
        return InscripcionMesa::find()->alias('im')->innerJoinWith('estudiante e')
            ->where(['im.id_mesa' => $id])->orderBy(['e.apellido' => SORT_ASC, 'e.nombre' => SORT_ASC])->all();
    }

    public function actionNotaFinal(int $id)
    {
        $insc = InscripcionMesa::findOne($id);
        if ($insc === null) {
            throw new NotFoundHttpException('Inscripción no encontrada.');
        }
        $this->miMesa($insc->id_mesa);
        if ($insc->resultado !== null) {
            throw new ForbiddenHttpException('La nota de este examen ya fue cargada y quedó cerrada. Si hay que corregirla, pedíselo a Secretaría.');
        }
        if ($insc->estado_condicion !== 'apto') {
            throw new ForbiddenHttpException('Secretaría todavía no verificó la condición de este alumno.');
        }
        $insc->scenario = InscripcionMesa::ESCENARIO_RESULTADO;
        $req = Yii::$app->request;
        $insc->resultado = $req->getBodyParam('resultado');
        $nota = $req->getBodyParam('nota_obtenida');
        $insc->nota_obtenida = ($nota === '' || $nota === null || $insc->resultado === 'ausente') ? null : $nota;
        if (!$insc->save()) {
            Yii::$app->response->statusCode = 422;
            return $insc;
        }
        $insc->refresh();
        return $insc;
    }

    // ── Recursos y reservas ───────────────────────────────────

    public function actionRecursos(): array
    {
        return Recurso::reservables()->all();
    }

    public function actionReservas(): array
    {
        return Reserva::find()->with(['recurso', 'materia'])
            ->where(['id_docente' => $this->yo()->id_docente, 'estado' => 'activa'])
            ->orderBy(['fecha' => SORT_ASC, 'hora_inicio' => SORT_ASC])->all();
    }

    public function actionReservar()
    {
        $reserva = new Reserva(['id_docente' => $this->yo()->id_docente, 'estado' => 'activa']);
        $reserva->load(Yii::$app->request->getBodyParams(), '');
        if ($reserva->id_materia) {
            $this->exigirMateria((int) $reserva->id_materia);
        }
        if (!$reserva->save()) {
            Yii::$app->response->statusCode = 422;
            return $reserva;
        }
        Yii::$app->response->statusCode = 201;
        return Reserva::find()->with(['recurso', 'materia'])->where(['id_reserva' => $reserva->id_reserva])->one();
    }

    public function actionCancelarReserva(int $id): void
    {
        $reserva = Reserva::findOne(['id_reserva' => $id, 'id_docente' => $this->yo()->id_docente, 'estado' => 'activa']);
        if ($reserva === null) {
            throw new NotFoundHttpException('Reserva no encontrada.');
        }
        $reserva->updateAttributes(['estado' => 'cancelada']);
        Yii::$app->response->statusCode = 204;
    }
}
