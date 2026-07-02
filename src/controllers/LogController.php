<?php

namespace furbo\craftemailnotifications\controllers;

use craft\commerce\elements\Order;
use craft\helpers\ArrayHelper;
use craft\web\Controller;
use furbo\craftemailnotifications\records\LogRecord;
use yii\web\Response;

/**
 * Internal-only send log. Never exposed to end users.
 */
class LogController extends Controller
{
    public function beforeAction($action): bool
    {
        $this->requireCpRequest();
        $this->requireLogin();
        return parent::beforeAction($action);
    }

    public function actionIndex(): Response
    {
        $entries = LogRecord::find()
            ->orderBy(['dateCreated' => SORT_DESC])
            ->limit(200)
            ->all();

        // Resolved here (not in the template) because craft.commerce.orders
        // implicitly scopes to the CP's *current* site — which has nothing to
        // do with whatever site each order actually belongs to, and silently
        // returns nothing for any order outside that one site. `site('*')`
        // sidesteps that entirely.
        $orderIds = array_filter(array_unique(array_map(fn($entry) => $entry->orderId, $entries)));
        $ordersById = [];
        if ($orderIds && class_exists(Order::class)) {
            $orders = Order::find()->id($orderIds)->site('*')->status(null)->all();
            $ordersById = ArrayHelper::index($orders, 'id');
        }

        return $this->renderTemplate('craft-email-notifications/log/_index', [
            'entries' => $entries,
            'ordersById' => $ordersById,
        ]);
    }
}
