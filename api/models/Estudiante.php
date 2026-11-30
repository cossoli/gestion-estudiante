<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;
use yii\db\Expression;

/**
 * @property int $id_estudiante
 * @property string $apellido
 * @property string $nombre
 * @property string $dni
 * @property string|null $correo
 * @property string|null $telefono
 * @property string|null $fecha_nacimiento
 * @property string|null $domicilio
 * @property string|null $localidad
 * @property int $id_carrera
 * @property int $anio_actual
 * @property int|null $anio_cohorte
 * @property string $estado_general
 *
 * @property Carrera $carrera
 * @property EstudianteCarrera[] $carrerasCursadas
 * @property RevisionSecretaria|null $revision
 * @property DocumentoEstudiante|null $documentos
 */
class Estudiante extends ActiveRecord
{
    /** Estados de la inscripción que quedan en manos de Secretaría */
    public const ESTADOS_PENDIENTES = ['pendiente_secretaria', 'observado_secretaria'];

    /** Estudiantes ya aceptados (aparecen en cursadas) */
    public const ESTADOS_ACEPTADOS = ['aprobado_secretaria', 'cargado_plataforma'];

    /** Acción de Secretaría → [estado del estudiante, estado de la revisión, documentación/datos OK] */
    private const ACCIONES = [
        'aprobar' => ['aprobado_secretaria', 'aprobado', true],
        'observar' => ['observado_secretaria', 'observado', false],
        'rechazar' => ['rechazado_secretaria', 'rechazado', false],
    ];

    public static function tableName(): string
    {
        return 'estudiantes';
    }

    public function fields(): array
    {
        return ['id_estudiante', 'apellido', 'nombre', 'dni', 'correo'];
    }

    public function getCarrera()
    {
        return $this->hasOne(Carrera::class, ['id_carrera' => 'id_carrera']);
    }

    public function getCarrerasCursadas()
    {
        return $this->hasMany(EstudianteCarrera::class, ['id_estudiante' => 'id_estudiante']);
    }

    public function getRevision()
    {
        return $this->hasOne(RevisionSecretaria::class, ['id_estudiante' => 'id_estudiante']);
    }

    public function getDocumentos()
    {
        return $this->hasOne(DocumentoEstudiante::class, ['id_estudiante' => 'id_estudiante']);
    }

    public function estaPendienteDeRevision(): bool
    {
        return in_array($this->estado_general, self::ESTADOS_PENDIENTES, true);
    }

    /**
     * Secretaría aprueba, observa o rechaza la inscripción.
     * Al aprobar, el estudiante entra (o vuelve) a la cola de carga de TIC.
     */
    public function revisar(string $accion, ?string $observaciones): void
    {
        if (!isset(self::ACCIONES[$accion])) {
            throw new \InvalidArgumentException('Acción inválida.');
        }
        [$estadoGeneral, $estadoRevision, $ok] = self::ACCIONES[$accion];

        $tx = Yii::$app->db->beginTransaction();
        try {
            $this->updateAttributes(['estado_general' => $estadoGeneral]);

            // Antes, si no había fila de revisión, el UPDATE no hacía nada: ahora se crea
            $rev = $this->revision ?? new RevisionSecretaria(['id_estudiante' => $this->id_estudiante]);
            $rev->setAttributes([
                'documentacion_completa' => $ok,
                'datos_correctos' => $ok,
                'estado_secretaria' => $estadoRevision,
                'observaciones_secretaria' => $observaciones ?: null,
                'fecha_revision' => new Expression('CURRENT_TIMESTAMP'),
                'usuario_secretaria' => 'Secretaría',
            ], false);
            $rev->save(false);

            if ($accion === 'aprobar') {
                $carga = CargaTic::findOne(['id_estudiante' => $this->id_estudiante])
                    ?? new CargaTic(['id_estudiante' => $this->id_estudiante]);
                $carga->setAttributes([
                    'estado_tic' => 'pendiente',
                    'observaciones_tic' => null,
                    'fecha_carga_plataforma' => null,
                    'usuario_tic' => null,
                ], false);
                $carga->save(false);
            }
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
    }
}
