<?php
$params = require __DIR__ . '/params.php';
$db = require __DIR__ . '/db.php';

$config = [
    'id' => 'sysifdc-api-console',
    'basePath' => dirname(__DIR__),
    'controllerNamespace' => 'app\commands',
    'timeZone' => 'America/Argentina/Buenos_Aires',
    'components' => [
        'db' => $db,
        'log' => ['targets' => [['class' => 'yii\log\FileTarget', 'levels' => ['error', 'warning']]]],
    ],
    'params' => $params,
];

if (YII_ENV_DEV && class_exists('yii\gii\Module')) {
    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = ['class' => 'yii\gii\Module'];
}

return $config;
