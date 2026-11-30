<?php

namespace app\controllers;

use app\components\Comportamientos;
use app\models\InscripcionMesa;
use app\models\Mesa;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\Expression;
use yii\rest\ActiveController;
use yii\web\BadRequestHttpException;
use yii\web\ConflictHttpException;
use yii\web\NotFoundHttpException;

/**
 * Mesas de examen final — panel de Secretaría.
 *
 * GET    /mesas                 listado (filtros: anio, turno, id_carrera, condicion, solo_con_inscriptos)
 * GET    /mesas/{id}            una mesa
 * POST   /mesas                 crear
 * PUT    /mesas/{id}            editar (PATCH para cambios parciales, p. ej. solo "activa")
 * DELETE /mesas/{id}            eliminar (409 si tiene inscriptos)
 * GET    /mesas/{id}/inscriptos inscriptos de la mesa
 * PUT    /mesas/{id}/notas      guarda las notas del acta de examen (todas juntas)
 */
class MesaController extends ActiveController
{
    public $modelClass = Mesa::class;

    public function behaviors(): array
    {
        return Comportamientos::api(['secretaria']);
    }

    public function actions(): array
    {
        $actions = parent::actions();
        $actions['index']['prepareDataProvider'] = [$this, 'listado'];
        unset($actions['delete']);
        return $actions;
    }

    public function listado(): ActiveDataProvider
    {
        $req = Yii::$app->request;
        $query = Mesa::find()->conTotales()->with(['materia.carrera', 'docente']);

        if ($anio = (int) $req->get('anio')) {
            $query->andWhere(['mesas_finales.anio' => $anio]);
        }
        if ($idMateria = (int) $req->get('id_materia')) {
            $query->andWhere(['mesas_finales.id_materia' => $idMateria]);
        }
        if ($turno = $req->get('turno')) {
            $query->andWhere(['mesas_finales.turno' => $turno]);
        }
        if (in_array($req->get('condicion'), ['regular', 'libre'], true)) {
            $query->andWhere(['mesas_finales.condicion' => $req->get('condicion')]);
        }
        if ($idCarrera = (int) $req->get('id_carrera')) {
            $query->innerJoin('materias ma', 'ma.id_materia = mesas_finales.id_materia')
                  ->andWhere(['ma.id_carrera' => $idCarrera]);
        }
        if ($req->get('solo_con_inscriptos') === '1') {
            $query->having('COUNT(im.id_inscripcion) > 0')
                  ->orderBy(new Expression('mesas_finales.fecha_mesa ASC NULLS LAST'));
        } else {
            // Igual que la versión anterior: las mesas sin fecha van al final de cada año
            $query->orderBy(new Expression('mesas_finales.anio DESC, mesas_finales.fecha_mesa DESC NULLS LAST'));
        }

        return new ActiveDataProvider(['query' => $query, 'pagination' => false, 'sort' => false]);
    }

    public function actionDelete(int $id): void
    {
        $mesa = $this->buscar($id);
        if (!$mesa->puedeEliminarse()) {
            throw new ConflictHttpException('No se puede eliminar: la mesa tiene estudiantes inscriptos.');
        }
        $mesa->delete();
        Yii::$app->response->statusCode = 204;
    }

    /** @return InscripcionMesa[] */
    public function actionInscriptos(int $id): array
    {
        $this->buscar($id);
        return InscripcionMesa::find()
            ->alias('im')
            ->innerJoinWith('estudiante e')
            ->where(['im.id_mesa' => $id])
            ->orderBy(['e.apellido' => SORT_ASC, 'e.nombre' => SORT_ASC])
            ->all();
    }

    /**
     * Acta de examen: { "notas": [ { "id_inscripcion": 5, "nota": 7, "ausente": false }, ... ] }
     * Se guarda todo o nada (transacción). El resultado sale de la nota (ver InscripcionMesa::NOTA_APROBACION).
     */
    public function actionNotas(int $id)
    {
        $this->buscar($id);
        $notas = Yii::$app->request->getBodyParam('notas');
        if (!is_array($notas)) {
            throw new BadRequestHttpException('Falta la lista "notas".');
        }

        $inscripciones = InscripcionMesa::find()
            ->where(['id_mesa' => $id])
            ->indexBy('id_inscripcion')
            ->all();

        $errores = [];
        $tx = Yii::$app->db->beginTransaction();
        try {
            foreach ($notas as $fila) {
                $insc = $inscripciones[(int) ($fila['id_inscripcion'] ?? 0)] ?? null;
                if ($insc === null) {
                    throw new BadRequestHttpException('Una de las inscripciones no es de esta mesa.');
                }
                $nota = isset($fila['nota']) && $fila['nota'] !== '' ? (float) $fila['nota'] : null;
                $insc->cargarNotaDeActa($nota, !empty($fila['ausente']));
                if (!$insc->save()) {
                    $errores[] = ['id_inscripcion' => $insc->id_inscripcion, 'errores' => $insc->getFirstErrors()];
                }
            }
            if ($errores) {
                $tx->rollBack();
                Yii::$app->response->statusCode = 422;
                return ['message' => 'Hay notas inválidas: no se guardó ninguna.', 'errores' => $errores];
            }
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->isActive && $tx->rollBack();
            throw $e;
        }
        return $this->actionInscriptos($id);
    }

    protected function verbs(): array
    {
        return parent::verbs() + ['inscriptos' => ['GET', 'HEAD'], 'notas' => ['PUT']];
    }

    private function buscar(int $id): Mesa
    {
        $mesa = Mesa::findOne($id);
        if ($mesa === null) {
            throw new NotFoundHttpException('Mesa no encontrada.');
        }
        return $mesa;
    }
}
