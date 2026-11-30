<?php

namespace app\controllers;

use yii\rest\Controller;

class SiteController extends Controller
{
    public function actionHealth(): array
    {
        return ['ok' => true, 'service' => 'api-yii2'];
    }
}
