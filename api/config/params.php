<?php
return [
    'turnos' => ['feb_mar', 'julio', 'septiembre', 'nov_dic'],
    // Último día (exclusive) para que los alumnos pidan inscripción a materias; vacío = siempre abierta.
    // Se configura con INSCRIPCION_MATERIAS_HASTA=AAAA-MM-DD en el .env.
    'inscripcionMateriasHasta' => getenv('INSCRIPCION_MATERIAS_HASTA') ?: '2026-12-22',
    // PDF viejos de los ingresantes (montados desde backend/uploads, solo lectura)
    'uploadsDir' => getenv('UPLOADS_DIR') ?: '/data/uploads',
];
