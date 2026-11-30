<?php

namespace app\controllers;

use app\components\Comportamientos;
use app\models\DocumentoEstudiante;
use app\models\Estudiante;
use Yii;
use yii\rest\Controller;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;

/**
 * Ingresantes: inscripciones de estudiantes nuevos que revisa Secretaría.
 *
 * GET  /ingresantes               todos, del más nuevo al más viejo
 * POST /ingresantes/{id}/revision { "accion": "aprobar|observar|rechazar", "observaciones": "..." }
 */
class IngresanteController extends Controller
{
    public function behaviors(): array
    {
        return Comportamientos::api(['secretaria']);
    }

    protected function verbs(): array
    {
        return ['index' => ['GET'], 'revision' => ['POST'], 'documento' => ['GET']];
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
        return $this->ficha(Estudiante::find()->with(['carrera', 'carrerasCursadas.carrera', 'revision', 'documentos'])
            ->where(['id_estudiante' => $id])->one());
    }

    private function ficha(Estudiante $e): array
    {
        $carreras = array_map(fn($ec) => [
            'id_carrera' => $ec->id_carrera,
            'nombre_carrera' => $ec->carrera->nombre_carrera ?? '—',
            'anio_actual' => $ec->anio_actual,
        ], $e->carrerasCursadas);
        if ($carreras === []) {
            $carreras = [[
                'id_carrera' => $e->id_carrera,
                'nombre_carrera' => $e->carrera->nombre_carrera ?? '—',
                'anio_actual' => $e->anio_actual,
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
