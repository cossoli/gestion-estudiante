<?php

namespace app\controllers;

use app\components\Comportamientos;
use app\models\InscripcionMesa;
use app\models\Mesa;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\Expression;
use yii\rest\ActiveController;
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

    protected function verbs(): array
    {
        return parent::verbs() + ['inscriptos' => ['GET', 'HEAD']];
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
