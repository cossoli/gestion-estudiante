<?php

namespace app\components;

use Yii;
use yii\base\ActionFilter;
use yii\web\ForbiddenHttpException;

/**
 * Filtro que deja pasar solo a los roles indicados.
 * Va después de la autenticación por token (HttpBearerAuth).
 */
class AccesoPorRol extends ActionFilter
{
    /** @var string[] roles permitidos */
    public array $roles = [];

    public function beforeAction($action): bool
    {
        /** @var \app\models\Sesion|null $sesion */
        $sesion = Yii::$app->user->identity;
        if ($sesion === null || !$sesion->tieneRol(...$this->roles)) {
            throw new ForbiddenHttpException('No tenés permiso para esta operación.');
        }
        return parent::beforeAction($action);
    }
}
