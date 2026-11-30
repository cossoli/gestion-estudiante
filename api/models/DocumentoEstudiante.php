<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * PDFs que sube el estudiante al inscribirse (tabla `documentos_estudiante`).
 *
 * @property int $id_estudiante
 * @property string|null $pdf_dni                ruta relativa, p. ej. uploads/dni_....pdf
 * @property string|null $pdf_titulo_secundario
 */
class DocumentoEstudiante extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'documentos_estudiante';
    }
}
