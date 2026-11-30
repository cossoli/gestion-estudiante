<?php
// Misma base que el backend viejo (variables del .env de docker-compose)
$host = getenv('DB_HOST') ?: 'db';
$name = getenv('DB_NAME') ?: 'ifdc';

return [
    'class' => 'yii\db\Connection',
    'dsn' => "pgsql:host={$host};dbname={$name}" . (getenv('DB_PORT') ? ';port=' . getenv('DB_PORT') : ''),
    'username' => getenv('DB_USER') ?: 'ifdc_user',
    'password' => getenv('DB_PASS') ?: '',
    'charset' => 'utf8',
    'enableSchemaCache' => !YII_DEBUG,
    'schemaCacheDuration' => 3600,
];
