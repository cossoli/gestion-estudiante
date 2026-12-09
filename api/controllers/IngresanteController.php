<?php

namespace app\controllers;

use app\components\Comportamientos;
use app\models\Carrera;
use app\models\DocumentoEstudiante;
use app\models\EstudianteCarrera;
use app\models\InscripcionMateria;
use app\models\Estudiante;
use Yii;
use yii\rest\Controller;
use yii\web\BadRequestHttpException;
use yii\web\ConflictHttpException;
use yii\web\NotFoundHttpException;

/**
 * Ingresantes: inscripciones de estudiantes nuevos que revisa Secretaría.
 *
 * GET  /ingresantes               todos, del más nuevo al más viejo
 * POST /ingresantes/{id}/revision { "accion": "aprobar|observar|rechazar", "observaciones": "..." }
 * POST   /ingresantes/{id}/carreras              { "id_carrera": 3, "anio_actual": 1, "anio_cohorte": 2027 }
 * DELETE /ingresantes/{id}/carreras/{idCarrera}  quita un profesorado agregado (no el principal)
 */
class IngresanteController extends Controller
{
    public function behaviors(): array
    {
        return Comportamientos::api(['secretaria']);
    }

    protected function verbs(): array
    {
        return ['index' => ['GET'], 'revision' => ['POST'], 'documento' => ['GET'],
            'agregar-carrera' => ['POST'], 'quitar-carrera' => ['DELETE']];
    }

    public function actionIndex(): array
    {
        // Carga ansiosa: 5 consultas en total, sin importar cuántos estudiantes haya
        $estudiantes = Estudiante::find()
            ->with(['carrera', 'carrerasCursadas.carrera', 'revision', 'documentos'])
            ->orderBy(['fecha_registro' => SORT_DESC])
            ->all();

        return array_map([$this, 'ficha'], $estudiantes);
    }

    public function actionRevision(int $id): array
    {
        $estudiante = Estudiante::findOne($id);
        if ($estudiante === null) {
            throw new NotFoundHttpException('Estudiante no encontrado.');
        }
        $accion = Yii::$app->request->getBodyParam('accion');
        if (!in_array($accion, ['aprobar', 'observar', 'rechazar'], true)) {
            throw new BadRequestHttpException('Acción inválida.');
        }
        $obs = trim((string) Yii::$app->request->getBodyParam('observaciones', ''));
        if ($accion !== 'aprobar' && $obs === '') {
            throw new BadRequestHttpException('Escribí el motivo para el estudiante.');
        }

        $estudiante->revisar($accion, $obs);
        return $this->fichaDe($id);
    }

    /** Un alumno ya inscripto se anota en otro profesorado: lo agrega Secretaría */
    public function actionAgregarCarrera(int $id): array
    {
        $e = $this->buscar($id);
        $req = Yii::$app->request;
        $idCarrera = (int) $req->getBodyParam('id_carrera');
        $anio = (int) $req->getBodyParam('anio_actual', 1);
        $cohorte = (int) $req->getBodyParam('anio_cohorte', date('Y'));
        if (!Carrera::find()->where(['id_carrera' => $idCarrera, 'activa' => true])->exists()) {
            throw new BadRequestHttpException('Elegí un profesorado.');
        }
        if ($anio < 1 || $anio > 5) {
            throw new BadRequestHttpException('El año tiene que estar entre 1 y 5.');
        }
        if ($cohorte < 2000 || $cohorte > (int) date('Y') + 1) {
            throw new BadRequestHttpException('El año de cohorte no es válido.');
        }

        $tx = Yii::$app->db->beginTransaction();
        try {
            // Alumnos viejos pueden no tener la carrera principal en estudiante_carreras: se agrega primero
            // para que no deje de aparecer al sumarle la nueva
            if (!EstudianteCarrera::find()->where(['id_estudiante' => $id, 'id_carrera' => $e->id_carrera])->exists()) {
                Yii::$app->db->createCommand()->insert('estudiante_carreras', [
                    'id_estudiante' => $id, 'id_carrera' => $e->id_carrera,
                    'anio_actual' => $e->anio_actual, 'anio_cohorte' => $e->anio_cohorte,
                ])->execute();
            }
            if (EstudianteCarrera::find()->where(['id_estudiante' => $id, 'id_carrera' => $idCarrera])->exists()) {
                throw new ConflictHttpException('El alumno ya está en ese profesorado.');
            }
            Yii::$app->db->createCommand()->insert('estudiante_carreras', [
                'id_estudiante' => $id, 'id_carrera' => $idCarrera, 'anio_actual' => $anio, 'anio_cohorte' => $cohorte,
            ])->execute();
            $tx->commit();
        } catch (\Throwable $ex) {
            $tx->rollBack();
            throw $ex;
        }
        return $this->fichaDe($id);
    }

    public function actionQuitarCarrera(int $id, int $idCarrera): array
    {
        $e = $this->buscar($id);
        if ($idCarrera === (int) $e->id_carrera) {
            throw new BadRequestHttpException('No se puede quitar el profesorado principal del alumno.');
        }
        $tieneMaterias = InscripcionMateria::find()->alias('im')
            ->innerJoin(['m' => 'materias'], 'm.id_materia = im.id_materia')
            ->where(['im.id_estudiante' => $id, 'm.id_carrera' => $idCarrera])->exists();
        if ($tieneMaterias) {
            throw new ConflictHttpException('El alumno ya tiene materias de ese profesorado; no se puede quitar.');
        }
        Yii::$app->db->createCommand()->delete('estudiante_carreras', ['id_estudiante' => $id, 'id_carrera' => $idCarrera])->execute();
        return $this->fichaDe($id);
    }

    private function buscar(int $id): Estudiante
    {
        $e = Estudiante::findOne($id);
        if ($e === null) {
            throw new NotFoundHttpException('Estudiante no encontrado.');
        }
        return $e;
    }

    private function fichaDe(int $id): array
    {
        return $this->ficha(Estudiante::find()->with(['carrera', 'carrerasCursadas.carrera', 'revision', 'documentos'])
            ->where(['id_estudiante' => $id])->one());
    }

    private function ficha(Estudiante $e): array
    {
        $carreras = array_map(fn($ec) => [
            'id_carrera' => $ec->id_carrera,
            'nombre_carrera' => $ec->carrera->nombre_carrera ?? '—',
            'anio_actual' => $ec->anio_actual,
            'principal' => (int) $ec->id_carrera === (int) $e->id_carrera,
        ], $e->carrerasCursadas);
        if ($carreras === []) {
            $carreras = [[
                'id_carrera' => $e->id_carrera,
                'nombre_carrera' => $e->carrera->nombre_carrera ?? '—',
                'anio_actual' => $e->anio_actual,
                'principal' => true,
            ]];
        }

        return [
            'id_estudiante' => $e->id_estudiante,
            'apellido' => $e->apellido,
            'nombre' => $e->nombre,
            'dni' => $e->dni,
            'correo' => $e->correo,
            'telefono' => $e->telefono,
            'fecha_nacimiento' => $e->fecha_nacimiento,
            'domicilio' => $e->domicilio,
            'localidad' => $e->localidad,
            'anio_cohorte' => $e->anio_cohorte,
            'estado_general' => $e->estado_general,
            'pendiente' => $e->estaPendienteDeRevision(),
            'carreras' => $carreras,
            'observaciones' => $e->revision->observaciones_secretaria ?? null,
            // Los PDF ya no son públicos: se piden con GET /ingresantes/{id}/documentos/{dni|titulo}
            'pdf_dni' => !empty($e->documentos->pdf_dni),
            'pdf_titulo' => !empty($e->documentos->pdf_titulo_secundario),
        ];
    }

    /** PDF que subió el ingresante (DNI o título), solo para Secretaría */
    public function actionDocumento(int $id, string $tipo)
    {
        $doc = DocumentoEstudiante::findOne(['id_estudiante' => $id]);
        $ruta = $doc ? ($tipo === 'dni' ? $doc->pdf_dni : ($tipo === 'titulo' ? $doc->pdf_titulo_secundario : null)) : null;
        // La base guarda "uploads/archivo.pdf": solo se usa el nombre, nunca una ruta armada por el pedido
        $archivo = $ruta ? rtrim(Yii::$app->params['uploadsDir'], '/') . '/' . basename($ruta) : null;
        if (!$archivo || !is_file($archivo)) {
            throw new NotFoundHttpException('No se encontró el archivo.');
        }
        return Yii::$app->response->sendFile($archivo, $tipo . '_' . $id . '.pdf', ['mimeType' => 'application/pdf', 'inline' => true]);
    }
}
