<?php

namespace app\controllers;

use app\components\Comportamientos;
use app\models\Docente;
use app\models\Estudiante;
use app\models\InscripcionMateria;
use app\models\Recurso;
use app\models\Reserva;
use app\models\Usuario;
use Yii;
use yii\db\Query;
use yii\rest\Controller;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\ServerErrorHttpException;

/**
 * Área TIC.
 *
 * GET    /tic/ingresantes                     aprobados por Secretaría (para cargar en plataforma) y ya cargados
 * POST   /tic/ingresantes/{id}/cargado        {observaciones}
 * PATCH  /tic/estudiantes/{id}/cuenta         {activo}   habilitar / deshabilitar la cuenta
 * GET    /tic/estudiantes?q=&id_carrera=      ABM: búsqueda
 * POST   /tic/estudiantes                     ABM: alta (contraseña inicial = DNI)
 * PUT    /tic/estudiantes/{id}                ABM: edición
 * GET    /tic/materias-pendientes             inscripciones manuales habilitadas sin cargar en plataforma
 * POST   /tic/materias-pendientes/{id}/cargada
 * GET    /tic/recursos  · POST /tic/recursos · PATCH /tic/recursos/{id} {estado}
 * GET    /tic/reservas  · DELETE /tic/reservas/{id}
 * POST   /tic/passwords                       {tipo: docente|alumno, dni, nueva, clave_tic}
 * POST   /tic/backup                          {clave_tic}  descarga un .sql
 */
class TicController extends Controller
{
    public function behaviors(): array
    {
        return Comportamientos::api(['tic']);
    }

    protected function verbs(): array
    {
        return [
            'ingresantes' => ['GET'], 'cargado' => ['POST'], 'cuenta' => ['PATCH'],
            'estudiantes' => ['GET'], 'crear-estudiante' => ['POST'], 'editar-estudiante' => ['PUT'],
            'materias-pendientes' => ['GET'], 'materia-cargada' => ['POST'],
            'recursos' => ['GET'], 'crear-recurso' => ['POST'], 'estado-recurso' => ['PATCH'],
            'reservas' => ['GET'], 'cancelar-reserva' => ['DELETE'], 'password' => ['POST'], 'backup' => ['POST'],
        ];
    }

    private function estudiante(int $id): Estudiante
    {
        $e = Estudiante::findOne($id);
        if ($e === null) {
            throw new NotFoundHttpException('Estudiante no encontrado.');
        }
        return $e;
    }

    /** Las acciones delicadas piden de nuevo la clave de TIC (igual que antes) */
    private function exigirClaveTic(): void
    {
        $clave = (string) Yii::$app->request->getBodyParam('clave_tic', '');
        if ($clave === '' || !hash_equals((string) getenv('TIC_PASSWORD'), $clave)) {
            throw new ForbiddenHttpException('Clave de TIC incorrecta.');
        }
    }

    // ── Carga en plataforma ───────────────────────────────────

    public function actionIngresantes(): array
    {
        $anio = (int) date('Y');
        $estudiantes = Estudiante::find()
            ->with(['carrera', 'carrerasCursadas.carrera', 'cargaTic', 'usuario'])
            ->where(['estado_general' => Estudiante::ESTADOS_ACEPTADOS])
            ->orderBy(['apellido' => SORT_ASC, 'nombre' => SORT_ASC])
            ->indexBy('id_estudiante')->all();

        $materias = [];
        if ($estudiantes) {
            foreach ((new Query())->select(['im.id_estudiante', 'm.nombre_materia'])
                         ->from(['im' => InscripcionMateria::tableName()])->innerJoin(['m' => 'materias'], 'm.id_materia = im.id_materia')
                         ->where(['im.id_estudiante' => array_keys($estudiantes), 'im.anio_lectivo' => $anio])
                         ->orderBy('m.nombre_materia')->all() as $f) {
                $materias[$f['id_estudiante']][] = $f['nombre_materia'];
            }
        }

        return array_values(array_map(fn(Estudiante $e) => [
            'id_estudiante' => $e->id_estudiante,
            'apellido' => $e->apellido, 'nombre' => $e->nombre, 'dni' => $e->dni, 'correo' => $e->correo,
            'estado_general' => $e->estado_general,
            'carreras' => $e->carrerasCursadas
                ? array_map(fn($c) => $c->carrera->nombre_carrera ?? '—', $e->carrerasCursadas)
                : [$e->carrera->nombre_carrera ?? '—'],
            'materias' => $materias[$e->id_estudiante] ?? [],
            'fecha_carga' => $e->cargaTic->fecha_carga_plataforma ?? null,
            'observaciones_tic' => $e->cargaTic->observaciones_tic ?? null,
            'cuenta_activa' => $e->usuario ? (bool) $e->usuario->activo : null,
        ], $estudiantes));
    }

    public function actionCargado(int $id): array
    {
        $e = $this->estudiante($id);
        if (!in_array($e->estado_general, Estudiante::ESTADOS_ACEPTADOS, true)) {
            throw new BadRequestHttpException('Secretaría todavía no aprobó a este estudiante.');
        }
        $e->marcarCargado(trim((string) Yii::$app->request->getBodyParam('observaciones', '')));
        return ['ok' => true];
    }

    public function actionCuenta(int $id): array
    {
        $e = $this->estudiante($id);
        $usuario = Usuario::findOne($e->id_usuario);
        if ($usuario === null) {
            throw new NotFoundHttpException('El estudiante no tiene cuenta de usuario.');
        }
        $usuario->updateAttributes(['activo' => (bool) Yii::$app->request->getBodyParam('activo')]);
        return ['cuenta_activa' => (bool) $usuario->activo];
    }

    // ── ABM de estudiantes ────────────────────────────────────

    public function actionEstudiantes(): array
    {
        $req = Yii::$app->request;
        $q = trim((string) $req->get('q', ''));
        $query = Estudiante::find()->with(['carrera', 'usuario'])->orderBy(['apellido' => SORT_ASC, 'nombre' => SORT_ASC])->limit(300);
        if ($q !== '') {
            $query->andWhere(['or', ['ilike', 'apellido', $q], ['ilike', 'nombre', $q], ['ilike', 'dni', $q]]);
        }
        if ($id = (int) $req->get('id_carrera')) {
            $query->andWhere(['id_carrera' => $id]);
        }
        return array_map([$this, 'fichaAbm'], $query->all());
    }

    public function actionCrearEstudiante()
    {
        $e = new Estudiante();
        $e->load(Yii::$app->request->getBodyParams(), '');
        if (!$e->crearPorTic()) {
            Yii::$app->response->statusCode = 422;
            return $e;
        }
        Yii::$app->response->statusCode = 201;
        return $this->fichaAbm(Estudiante::find()->with(['carrera', 'usuario'])->where(['id_estudiante' => $e->id_estudiante])->one());
    }

    public function actionEditarEstudiante(int $id)
    {
        $e = $this->estudiante($id);
        if (!$e->actualizarPorTic(Yii::$app->request->getBodyParams())) {
            Yii::$app->response->statusCode = 422;
            return $e;
        }
        return $this->fichaAbm(Estudiante::find()->with(['carrera', 'usuario'])->where(['id_estudiante' => $id])->one());
    }

    private function fichaAbm(Estudiante $e): array
    {
        return $e->getAttributes(['id_estudiante', 'apellido', 'nombre', 'dni', 'correo', 'telefono', 'fecha_nacimiento',
                'domicilio', 'localidad', 'id_carrera', 'anio_actual', 'anio_cohorte', 'estado_general'])
            + ['nombre_carrera' => $e->carrera->nombre_carrera ?? null, 'cuenta_activa' => $e->usuario ? (bool) $e->usuario->activo : null];
    }

    // ── Materias pendientes de carga ──────────────────────────

    public function actionMateriasPendientes(): array
    {
        return (new Query())
            ->select(['im.id_inscripcion_materia', 'e.apellido', 'e.nombre', 'e.dni', 'm.nombre_materia', 'c.nombre_carrera'])
            ->from(['im' => InscripcionMateria::tableName()])
            ->innerJoin(['e' => 'estudiantes'], 'e.id_estudiante = im.id_estudiante')
            ->innerJoin(['m' => 'materias'], 'm.id_materia = im.id_materia')
            ->innerJoin(['c' => 'carreras'], 'c.id_carrera = m.id_carrera')
            ->where(['im.tipo_inscripcion' => 'manual', 'im.habilitada' => true, 'im.ingresado_plataforma' => false,
                     'e.estado_general' => Estudiante::ESTADOS_ACEPTADOS])
            ->orderBy(['e.apellido' => SORT_ASC, 'e.nombre' => SORT_ASC, 'm.nombre_materia' => SORT_ASC])
            ->all();
    }

    public function actionMateriaCargada(int $id): array
    {
        $insc = InscripcionMateria::findOne($id);
        if ($insc === null) {
            throw new NotFoundHttpException('Inscripción no encontrada.');
        }
        $insc->updateAttributes(['ingresado_plataforma' => true]);
        return ['ok' => true];
    }

    // ── Recursos y reservas ───────────────────────────────────

    public function actionRecursos(): array
    {
        return Recurso::find()->orderBy('nombre')->all();
    }

    public function actionCrearRecurso()
    {
        $r = new Recurso();
        $r->load(Yii::$app->request->getBodyParams(), '');
        if (!$r->save()) {
            Yii::$app->response->statusCode = 422;
            return $r;
        }
        Yii::$app->response->statusCode = 201;
        $r->refresh();
        return $r;
    }

    public function actionEstadoRecurso(int $id)
    {
        $r = Recurso::findOne($id);
        if ($r === null) {
            throw new NotFoundHttpException('Recurso no encontrado.');
        }
        $r->estado = Yii::$app->request->getBodyParam('estado');
        if (!$r->save(true, ['estado'])) {
            Yii::$app->response->statusCode = 422;
            return $r;
        }
        return $r;
    }

    public function actionReservas(): array
    {
        return array_map(fn(Reserva $r) => $r->toArray() + ['docente' => $r->docente ? $r->docente->getNombreCompleto() : null],
            Reserva::find()->with(['recurso', 'materia', 'docente'])->where(['estado' => 'activa'])
                ->orderBy(['fecha' => SORT_ASC, 'hora_inicio' => SORT_ASC])->all());
    }

    public function actionCancelarReserva(int $id): void
    {
        $r = Reserva::findOne(['id_reserva' => $id, 'estado' => 'activa']);
        if ($r === null) {
            throw new NotFoundHttpException('Reserva no encontrada.');
        }
        $r->updateAttributes(['estado' => 'cancelada']);
        Yii::$app->response->statusCode = 204;
    }

    // ── Contraseñas y backup ──────────────────────────────────

    public function actionPassword(): array
    {
        $this->exigirClaveTic();
        $req = Yii::$app->request;
        $tipo = $req->getBodyParam('tipo');
        $dni = trim((string) $req->getBodyParam('dni', ''));
        $nueva = (string) $req->getBodyParam('nueva', '');
        if (mb_strlen($nueva) < 6) {
            throw new BadRequestHttpException('La contraseña nueva debe tener al menos 6 caracteres.');
        }
        if ($tipo === 'docente') {
            $d = Docente::findOne(['dni' => $dni]);
            if ($d === null) {
                throw new NotFoundHttpException('No existe un docente con ese DNI.');
            }
            $d->updateAttributes(['password_hash' => password_hash($nueva, PASSWORD_DEFAULT)]);
            return ['mensaje' => "Contraseña de {$d->getNombreCompleto()} actualizada."];
        }
        if ($tipo === 'alumno') {
            $e = Estudiante::findOne(['dni' => $dni]);
            $u = $e ? Usuario::findOne($e->id_usuario) : null;
            if ($u === null) {
                throw new NotFoundHttpException('No existe un alumno con cuenta para ese DNI.');
            }
            $u->ponerPassword($nueva);
            $u->save(false, ['password_hash']);
            return ['mensaje' => "Contraseña de {$e->apellido}, {$e->nombre} actualizada."];
        }
        throw new BadRequestHttpException('Tipo de usuario inválido.');
    }

    public function actionBackup()
    {
        $this->exigirClaveTic();
        $db = Yii::$app->db;
        $archivo = tempnam(sys_get_temp_dir(), 'backup_');
        $comando = sprintf('pg_dump -h %s -U %s -d %s -f %s 2>&1',
            escapeshellarg((string) getenv('DB_HOST')), escapeshellarg($db->username),
            escapeshellarg((string) getenv('DB_NAME')), escapeshellarg($archivo));
        exec('PGPASSWORD=' . escapeshellarg($db->password) . ' ' . $comando, $salida, $codigo);
        if ($codigo !== 0 || !filesize($archivo)) {
            @unlink($archivo);
            Yii::error('pg_dump falló: ' . implode("\n", $salida));
            throw new ServerErrorHttpException('No se pudo generar el backup.');
        }
        $nombre = 'sysifdc_db_' . date('Ymd_His') . '.sql';
        return Yii::$app->response->sendFile($archivo, $nombre, ['mimeType' => 'application/sql'])
            ->on(\yii\web\Response::EVENT_AFTER_SEND, fn() => @unlink($archivo));
    }
}
