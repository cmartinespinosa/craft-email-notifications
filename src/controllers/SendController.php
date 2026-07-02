<?php

namespace furbo\craftemailnotifications\controllers;

use Craft;
use craft\commerce\elements\Order;
use craft\elements\User;
use craft\helpers\Json;
use craft\web\Controller;
use furbo\craftemailnotifications\CraftEmailNotifications;
use furbo\craftemailnotifications\jobs\SendBulkEmailJob;
use yii\web\Response;

/**
 * Backs the "Send email…" modal, opened from the Users/Orders index bulk
 * actions (SendEmailNotificationAction), from the "..." action-menu item on
 * a single user's edit screen, from the "Send email…" button on a single
 * order's edit screen, and from the "Send Email" dashboard widget. `userIds`
 * and `orderIds` are independent and both may be non-empty at once — a
 * single send can target a mix of users and orders together.
 */
class SendController extends Controller
{
    public function beforeAction($action): bool
    {
        $this->requireCpRequest();
        $this->requireLogin();
        // Action requests (this controller's only kind) aren't covered by
        // Craft's automatic "Access {plugin}" check, which only applies to
        // plain page loads — so this is the actual enforcement point, not
        // just a UI nicety. The bulk action/menu item/button/widget already
        // hide themselves for users without this permission, but that's
        // just to avoid a dead end; this is what actually blocks it.
        $this->requirePermission(CraftEmailNotifications::PERMISSION_SEND_EMAIL);
        return parent::beforeAction($action);
    }

    /**
     * Renders the modal body via Controller::asCpModal(), Craft's native
     * "form modal" response (since 5.0.0).
     */
    public function actionModal(): Response
    {
        $userIds = $this->parseIds($this->request->getParam('userIds', []));
        $orderIds = class_exists(Order::class)
            ? $this->parseIds($this->request->getParam('orderIds', []))
            : [];

        $mailerService = CraftEmailNotifications::$plugin->mailerService;
        $templatesService = CraftEmailNotifications::$plugin->templatesService;

        // Recipient display data (name + email) is normalized here so
        // _modal.twig doesn't need to know whether it's dealing with users
        // or orders — it just prints `recipient.name` / `recipient.email`.
        // `type` is kept alongside so the template can tailor the "available
        // variables" hint to whatever mix of recipients was actually picked.
        $recipients = [];
        $languagesInSelection = [];

        foreach (User::find()->id($userIds)->status(null)->all() as $user) {
            $recipients[] = [
                'type' => 'user',
                'name' => $user->friendlyName,
                'email' => $user->email,
            ];
            $languagesInSelection[$mailerService->resolveLanguageForUser($user)] = true;
        }

        if ($orderIds) {
            foreach (Order::find()->id($orderIds)->site('*')->status(null)->all() as $order) {
                $email = $order->getEmail();
                if (!$email) {
                    continue;
                }

                $customer = $order->getCustomer();
                $recipients[] = [
                    'type' => 'order',
                    'name' => $customer?->friendlyName ?: ($order->reference ?: $order->getShortNumber()),
                    'email' => $email,
                ];
                $languagesInSelection[$mailerService->resolveLanguageForOrder($order)] = true;
            }
        }

        // Make sure there's always at least one tab in "custom message" mode,
        // even for the single-element entry point before we've resolved anything.
        if (empty($languagesInSelection)) {
            $languagesInSelection[Craft::$app->getSites()->getPrimarySite()->language] = true;
        }

        $templates = $templatesService->getAllTemplates();

        // Client-side preview data for "use a template" mode: templateId -> language -> {subject, body}.
        // Avoids a round-trip every time the admin switches the template or language tab.
        $templateContent = [];
        foreach ($templates as $template) {
            $templateContent[$template->id] = [];
            foreach ($template->getContent()->all() as $content) {
                $templateContent[$template->id][$content->language] = [
                    'subject' => $content->subject,
                    'body' => $content->body,
                ];
            }
        }

        return $this->asCpModal()
            ->action('craft-email-notifications/send/queue')
            ->submitButtonLabel(Craft::t('craft-email-notifications', 'Send'))
            ->contentTemplate('craft-email-notifications/_modal', [
                'recipients' => $recipients,
                'userIds' => $userIds,
                'orderIds' => $orderIds,
                'templates' => $templates,
                'siteLanguages' => $templatesService->getSiteLanguages(),
                'languagesInSelection' => array_keys($languagesInSelection),
                'templateContentJson' => Json::encode($templateContent),
            ]);
    }

    public function actionQueue(): ?Response
    {
        $this->requirePostRequest();

        $userIds = $this->parseIds($this->request->getBodyParam('userIds', []));
        $orderIds = class_exists(Order::class)
            ? $this->parseIds($this->request->getBodyParam('orderIds', []))
            : [];

        if (empty($userIds) && empty($orderIds)) {
            return $this->asFailure(Craft::t('craft-email-notifications', 'No recipients selected.'));
        }

        $mode = $this->request->getRequiredBodyParam('mode');
        $forceLanguage = $this->request->getBodyParam('forceLanguage') ?: null;

        $job = new SendBulkEmailJob([
            'userIds' => $userIds,
            'orderIds' => $orderIds,
            'mode' => $mode,
            'forceLanguage' => $forceLanguage,
            'sentByUserId' => Craft::$app->getUser()->getId(),
        ]);

        if ($mode === SendBulkEmailJob::MODE_TEMPLATE) {
            $job->templateId = (int)$this->request->getRequiredBodyParam('templateId');
        } else {
            // Same `content[language][subject|body]` shape the Templates settings
            // screen uses (see TemplatesController::actionSave()).
            foreach ((array)$this->request->getBodyParam('content', []) as $language => $content) {
                $subject = trim((string)($content['subject'] ?? ''));
                if ($subject === '') {
                    continue;
                }
                $job->subjectByLanguage[$language] = $subject;
                $job->bodyByLanguage[$language] = (string)($content['body'] ?? '');
            }

            if (empty($job->subjectByLanguage)) {
                return $this->asFailure(Craft::t('craft-email-notifications', 'Write a subject for at least one language.'));
            }
        }

        Craft::$app->getQueue()->push($job);

        return $this->asSuccess(Craft::t('craft-email-notifications', 'Email queued for {count} recipient(s).', [
            'count' => count($userIds) + count($orderIds),
        ]));
    }

    /**
     * Normalizes an id list param that may arrive as a comma-separated string
     * (from the bulk-action/action-menu JS triggers, which build a plain
     * query param) or as a real array (from the modal's own form submission,
     * or the element-select fields in the dashboard widget).
     *
     * @return int[]
     */
    private function parseIds(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = array_filter(explode(',', $raw));
        }

        return array_values(array_unique(array_filter(array_map('intval', (array)$raw))));
    }
}
