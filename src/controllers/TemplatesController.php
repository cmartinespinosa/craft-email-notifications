<?php

namespace furbo\craftemailnotifications\controllers;

use Craft;
use craft\helpers\ArrayHelper;
use craft\web\Controller;
use furbo\craftemailnotifications\CraftEmailNotifications;
use furbo\craftemailnotifications\records\TemplateRecord;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class TemplatesController extends Controller
{
    public function beforeAction($action): bool
    {
        $this->requireCpRequest();
        $this->requireLogin();
        // Covers actionIndex()/actionEdit() (page loads, already covered by
        // Craft's automatic "Access {plugin}" check) and actionSave()/
        // actionDelete() (action requests, which that automatic check does
        // NOT cover) with one consistent permission.
        $this->requirePermission(CraftEmailNotifications::PERMISSION_MANAGE_TEMPLATES);
        return parent::beforeAction($action);
    }

    public function actionIndex(): Response
    {
        return $this->renderTemplate('craft-email-notifications/templates/_index', [
            'templates' => CraftEmailNotifications::$plugin->templatesService->getAllTemplates(),
        ]);
    }

    public function actionEdit(?int $templateId = null): Response
    {
        $templatesService = CraftEmailNotifications::$plugin->templatesService;

        // If we got here after a failed actionSave() (invalid model), reuse the
        // posted-but-unsaved record instead of reloading a fresh/empty one, so
        // validation errors and whatever the admin typed are still shown.
        $template = Craft::$app->getUrlManager()->getRouteParams()['template'] ?? null;

        if (!$template) {
            if ($templateId) {
                $template = $templatesService->getTemplateById($templateId);
                if (!$template) {
                    throw new NotFoundHttpException('Template not found');
                }
            } else {
                $template = new TemplateRecord();
            }
        }

        $contentByLanguage = $template->id
            ? ArrayHelper::map($template->getContent()->all(), 'language', fn($c) => $c)
            : [];

        return $this->renderTemplate('craft-email-notifications/templates/_edit', [
            'template' => $template,
            'contentByLanguage' => $contentByLanguage,
            'siteLanguages' => $templatesService->getSiteLanguages(),
        ]);
    }

    public function actionSave(): ?Response
    {
        $this->requirePostRequest();
        $request = $this->request;

        $templatesService = CraftEmailNotifications::$plugin->templatesService;
        $templateId = $request->getBodyParam('templateId');

        $template = $templateId
            ? $templatesService->getTemplateById((int)$templateId)
            : new TemplateRecord();

        if (!$template) {
            throw new NotFoundHttpException('Template not found');
        }

        $template->name = $request->getBodyParam('name');
        $template->handle = $request->getBodyParam('handle');

        $contentByLanguage = [];
        foreach ((array)$request->getBodyParam('content', []) as $language => $content) {
            $contentByLanguage[$language] = [
                'subject' => $content['subject'] ?? '',
                'body' => $content['body'] ?? '',
            ];
        }

        if (!$templatesService->saveTemplate($template, $contentByLanguage)) {
            Craft::$app->getSession()->setError(Craft::t('craft-email-notifications', 'Couldn’t save template.'));
            Craft::$app->getUrlManager()->setRouteParams(['template' => $template]);
            return null;
        }

        Craft::$app->getSession()->setNotice(Craft::t('craft-email-notifications', 'Template saved.'));
        return $this->redirectToPostedUrl($template);
    }

    public function actionDelete(): Response
    {
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        $id = (int)$this->request->getRequiredBodyParam('id');
        $success = CraftEmailNotifications::$plugin->templatesService->deleteTemplateById($id);

        return $this->asJson(['success' => $success]);
    }
}
