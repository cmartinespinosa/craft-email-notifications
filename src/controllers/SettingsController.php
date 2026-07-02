<?php

namespace furbo\craftemailnotifications\controllers;

use Craft;
use craft\web\Controller;
use furbo\craftemailnotifications\CraftEmailNotifications;
use furbo\craftemailnotifications\models\Settings;
use yii\web\Response;

class SettingsController extends Controller
{
    public function beforeAction($action): bool
    {
        $this->requireCpRequest();
        $this->requireAdmin();
        return parent::beforeAction($action);
    }

    public function actionIndex(): Response
    {
        return $this->renderTemplate('craft-email-notifications/settings/_index', [
            'settings' => CraftEmailNotifications::$plugin->getSettings(),
        ]);
    }

    public function actionSave(): ?Response
    {
        $this->requirePostRequest();

        $settings = new Settings($this->request->getBodyParam('settings', []));

        if (!$settings->validate()) {
            Craft::$app->getSession()->setError(Craft::t('craft-email-notifications', 'Couldn’t save settings.'));
            Craft::$app->getUrlManager()->setRouteParams(['settings' => $settings]);
            return null;
        }

        Craft::$app->getPlugins()->savePluginSettings(CraftEmailNotifications::$plugin, $settings->toArray());
        Craft::$app->getSession()->setNotice(Craft::t('craft-email-notifications', 'Settings saved.'));

        return $this->redirectToPostedUrl();
    }
}
