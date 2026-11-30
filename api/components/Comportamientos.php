<?php

namespace app\components;

use yii\filters\auth\HttpBearerAuth;
use yii\filters\ContentNegotiator;
use yii\filters\Cors;
use yii\web\Response;

/**
 * Comportamientos comunes de todos los controladores de la API:
 * respuesta JSON, CORS, autenticación con token Bearer y control por rol.
 */
class Comportamientos
{
    public static function api(array $roles): array
    {
        return [
            'contentNegotiator' => [
                'class' => ContentNegotiator::class,
                'formats' => ['application/json' => Response::FORMAT_JSON],
            ],
            'cors' => [
                'class' => Cors::class,
                'cors' => [
                    'Origin' => ['*'],
                    'Access-Control-Request-Method' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
                    'Access-Control-Request-Headers' => ['Content-Type', 'Authorization'],
                ],
            ],
            'authenticator' => [
                'class' => HttpBearerAuth::class,
                'except' => ['options'],
            ],
            'acceso' => [
                'class' => AccesoPorRol::class,
                'roles' => $roles,
                'except' => ['options'],
            ],
        ];
    }
}
