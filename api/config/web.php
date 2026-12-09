<?php
$params = require __DIR__ . '/params.php';
$db = require __DIR__ . '/db.php';

$config = [
    'id' => 'sysifdc-api',
    'name' => 'API sysifdc',
    'basePath' => dirname(__DIR__),
    'language' => 'es-AR',
    'timeZone' => 'America/Argentina/Buenos_Aires',
    'bootstrap' => ['log'],
    'components' => [
        'request' => [
            'enableCookieValidation' => false,
            'enableCsrfValidation' => false,
            'parsers' => ['application/json' => 'yii\web\JsonParser'],
        ],
        'response' => [
            'format' => yii\web\Response::FORMAT_JSON,
            'charset' => 'UTF-8',
        ],
        'user' => [
            // La identidad es la sesión (token) que crea AuthController al iniciar sesión
            'identityClass' => 'app\models\Sesion',
            'enableSession' => false,
            'loginUrl' => null,
        ],
        'errorHandler' => [
            'class' => 'yii\web\ErrorHandler',
        ],
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                ['class' => 'yii\log\FileTarget', 'levels' => ['error', 'warning']],
            ],
        ],
        'db' => $db,
        'urlManager' => [
            'enablePrettyUrl' => true,
            'enableStrictParsing' => true,
            'showScriptName' => false,
            'rules' => [
                'GET health' => 'site/health',
                [
                    'class' => 'yii\rest\UrlRule',
                    'controller' => ['mesas' => 'mesa'],
                    'extraPatterns' => [
                        'GET {id}/inscriptos' => 'inscriptos',
                        'PUT {id}/notas' => 'notas',
                    ],
                ],
                'PATCH inscripciones-mesa/<id:\d+>' => 'inscripcion-mesa/update',
                'GET carreras' => 'catalogo/carreras',
                'GET carreras/<id:\d+>/materias' => 'catalogo/materias',
                'GET docentes' => 'catalogo/docentes',
                'GET actas-cursado' => 'acta-cursado/index',
                'GET ingresantes' => 'ingresante/index',
                'POST ingresantes/<id:\d+>/revision' => 'ingresante/revision',
                'POST ingresantes/<id:\d+>/carreras' => 'ingresante/agregar-carrera',
                'DELETE ingresantes/<id:\d+>/carreras/<idCarrera:\d+>' => 'ingresante/quitar-carrera',
                'POST ingresantes/<id:\d+>/carreras/<idCarrera:\d+>/visto' => 'ingresante/carrera-vista',
                'GET ingresantes/<id:\d+>/documentos/<tipo:dni|titulo>' => 'ingresante/documento',
                'GET cursadas' => 'verificacion-cursada/index',
                'PATCH inscripciones-materia/<id:\d+>' => 'verificacion-cursada/verificar',
                'PUT inscripciones-materia/<id:\d+>/resultado' => 'verificacion-cursada/resultado',
                'GET inscriptos-por-materia' => 'inscriptos-materia/index',
                'GET inscriptos-por-materia/<id:\d+>' => 'inscriptos-materia/view',
                'GET secretaria/resumen' => 'secretaria/resumen',
                'GET docente/yo' => 'docente/yo',
                'POST docente/materias' => 'docente/agregar-materia',
                'DELETE docente/materias/<id:\d+>' => 'docente/quitar-materia',
                'PUT docente/password' => 'docente/password',
                'GET docente/cursadas' => 'docente/cursadas',
                'PUT docente/cursadas/<id:\d+>' => 'docente/resultado-cursada',
                'GET docente/mesas' => 'docente/mesas',
                'GET docente/mesas/<id:\d+>/inscriptos' => 'docente/inscriptos-mesa',
                'PUT docente/inscripciones-mesa/<id:\d+>' => 'docente/nota-final',
                'GET docente/recursos' => 'docente/recursos',
                'GET docente/reservas' => 'docente/reservas',
                'POST docente/reservas' => 'docente/reservar',
                'DELETE docente/reservas/<id:\d+>' => 'docente/cancelar-reserva',
                'POST auth/estudiante' => 'auth/estudiante',
                'POST auth/docente' => 'auth/docente',
                'POST auth/<rol:secretaria|tic|directivos>' => 'auth/panel',
                'POST auth/salir' => 'auth/salir',
                'POST auth/registro-docente' => 'auth/registro-docente',
                'GET publico/carreras' => 'publico/carreras',
                'GET publico/carreras/<id:\d+>/materias' => 'publico/materias',
                'POST publico/inscripcion' => 'publico/inscripcion',
                'GET alumno/yo' => 'alumno/yo',
                'PUT alumno/datos' => 'alumno/datos',
                'GET alumno/materias' => 'alumno/materias',
                'GET alumno/materias-disponibles' => 'alumno/materias-disponibles',
                'POST alumno/materias' => 'alumno/pedir-materia',
                'GET alumno/mesas' => 'alumno/mesas',
                'POST alumno/mesas/<id:\d+>/inscripcion' => 'alumno/inscribir-mesa',
                'GET alumno/mesas/<id:\d+>/constancia' => 'alumno/constancia',
                'GET alumno/historial' => 'alumno/historial',
                'POST alumno/carreras' => 'alumno/agregar-carrera',
                'GET tic/ingresantes' => 'tic/ingresantes',
                'POST tic/ingresantes/<id:\d+>/cargado' => 'tic/cargado',
                'PATCH tic/estudiantes/<id:\d+>/cuenta' => 'tic/cuenta',
                'GET tic/estudiantes' => 'tic/estudiantes',
                'POST tic/estudiantes' => 'tic/crear-estudiante',
                'PUT tic/estudiantes/<id:\d+>' => 'tic/editar-estudiante',
                'GET tic/materias-pendientes' => 'tic/materias-pendientes',
                'POST tic/materias-pendientes/<id:\d+>/cargada' => 'tic/materia-cargada',
                'GET tic/recursos' => 'tic/recursos',
                'POST tic/recursos' => 'tic/crear-recurso',
                'PATCH tic/recursos/<id:\d+>' => 'tic/estado-recurso',
                'GET tic/reservas' => 'tic/reservas',
                'DELETE tic/reservas/<id:\d+>' => 'tic/cancelar-reserva',
                'POST tic/passwords' => 'tic/password',
                'POST tic/backup' => 'tic/backup',
                'GET directivos/resumen' => 'directivos/resumen',
                'GET directivos/alumnos' => 'directivos/alumnos',
                'GET directivos/docentes' => 'directivos/docentes',
                'GET directivos/estadisticas/finales' => 'directivos/estadisticas-finales',
                'GET directivos/estadisticas/cursadas' => 'directivos/estadisticas-cursadas',
            ],
        ],
    ],
    'params' => $params,
];

if (YII_ENV_DEV) {
    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = [
        'class' => 'yii\gii\Module',
        'allowedIPs' => ['127.0.0.1', '::1', '172.*'],
    ];
}

return $config;
