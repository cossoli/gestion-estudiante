<?php

namespace app\models;

use yii\db\ActiveRecord;
use yii\db\Expression;

/**
 * Inscripción de un estudiante a cursar una materia en un año (tabla `inscripciones_materias`).
 *
 * En la base el estado es pendiente | habilitado | observado | rechazado.
 * En pantalla, Secretaría lo ve como "verificación": pendiente | apto | no_apto.
 *
 * @property int $id_inscripcion_materia
 * @property int $id_estudiante
 * @property int $id_materia
 * @property int $anio_lectivo
 * @property string $estado_secretaria
 * @property bool $habilitada
 * @property string|null $observaciones
 *
 * @property Estudiante $estudiante
 * @property Materia $materia
 */
class InscripcionMateria extends ActiveRecord
{
    private const VERIFICACION_A_ESTADO = ['apto' => 'habilitado', 'no_apto' => 'rechazado', 'pendiente' => 'pendiente'];

    public static function tableName(): string
    {
        return 'inscripciones_materias';
    }

    public function getEstudiante()
    {
        return $this->hasOne(Estudiante::class, ['id_estudiante' => 'id_estudiante']);
    }

    public function getMateria()
    {
        return $this->hasOne(Materia::class, ['id_materia' => 'id_materia']);
    }

    /** Estado tal como lo ve Secretaría (corrige el desfasaje de la versión anterior) */
    public function getVerificacion(): string
    {
        return match ($this->estado_secretaria) {
            'habilitado' => 'apto',
            'rechazado' => 'no_apto',
            default => 'pendiente',
        };
    }

    public function verificar(string $verificacion, ?string $observaciones): void
    {
        if (!isset(self::VERIFICACION_A_ESTADO[$verificacion])) {
            throw new \InvalidArgumentException('Estado inválido.');
        }
        $this->updateAttributes([
            'estado_secretaria' => self::VERIFICACION_A_ESTADO[$verificacion],
            'habilitada' => $verificacion === 'apto',
            'observaciones' => $observaciones ?: null,
        ]);
    }

    /**
     * Carga el resultado de la cursada de ese año (misma lógica que el panel docente:
     * se usa la fila sin cuatrimestre; si no existe, se crea).
     */
    public function cargarResultado(string $resultado): Cursada
    {
        if (!in_array($resultado, Cursada::RESULTADOS, true)) {
            throw new \InvalidArgumentException('Resultado inválido.');
        }
        $cursada = Cursada::findOne([
            'id_estudiante' => $this->id_estudiante,
            'id_materia' => $this->id_materia,
            'anio_cursada' => $this->anio_lectivo,
            'cuatrimestre_cursada' => null,
        ]) ?? new Cursada([
            'id_estudiante' => $this->id_estudiante,
            'id_materia' => $this->id_materia,
            'anio_cursada' => $this->anio_lectivo,
        ]);
        $cursada->resultado = $resultado;
        $cursada->fecha_resultado = new Expression('CURRENT_DATE');
        $cursada->save(false);
        return $cursada;
    }
}
