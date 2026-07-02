<?php

namespace furbo\craftemailnotifications\jobs;

use Craft;
use craft\commerce\elements\Order;
use craft\elements\User;
use craft\queue\BaseJob;
use furbo\craftemailnotifications\CraftEmailNotifications;
use furbo\craftemailnotifications\records\TemplateRecord;
use furbo\craftemailnotifications\services\MailerService;
use furbo\craftemailnotifications\services\TemplatesService;

class SendBulkEmailJob extends BaseJob
{
    public const MODE_TEMPLATE = 'template';
    public const MODE_CUSTOM = 'custom';

    /** @var int[] */
    public array $userIds = [];

    /** @var int[] */
    public array $orderIds = [];

    /** self::MODE_TEMPLATE|self::MODE_CUSTOM */
    public string $mode = self::MODE_CUSTOM;

    public ?int $templateId = null;

    /** @var array<string, string> language => subject, only used in custom mode */
    public array $subjectByLanguage = [];

    /** @var array<string, string> language => body, only used in custom mode */
    public array $bodyByLanguage = [];

    /** Forces every recipient to receive this language's content, regardless of their own. */
    public ?string $forceLanguage = null;

    public ?int $sentByUserId = null;

    public function execute($queue): void
    {
        $templatesService = CraftEmailNotifications::$plugin->templatesService;
        $mailerService = CraftEmailNotifications::$plugin->mailerService;

        $template = $this->mode === self::MODE_TEMPLATE && $this->templateId
            ? $templatesService->getTemplateById($this->templateId)
            : null;

        $total = count($this->userIds) + count($this->orderIds);
        $i = 0;

        foreach ($this->userIds as $userId) {
            $this->setProgress($queue, $total ? $i / $total : 1);
            $i++;
            $this->sendToUser($userId, $template, $mailerService, $templatesService);
        }

        if (class_exists(Order::class)) {
            foreach ($this->orderIds as $orderId) {
                $this->setProgress($queue, $total ? $i / $total : 1);
                $i++;
                $this->sendToOrder($orderId, $template, $mailerService, $templatesService);
            }
        }
    }

    private function sendToUser(int $userId, ?TemplateRecord $template, MailerService $mailerService, TemplatesService $templatesService): void
    {
        /** @var User|null $user */
        $user = Craft::$app->getElements()->getElementById($userId, User::class);
        if (!$user) {
            return;
        }

        $language = $this->forceLanguage ?: $mailerService->resolveLanguageForUser($user);
        $content = $this->resolveEmailContent($template, $language, $templatesService);
        if (!$content) {
            return;
        }
        [$subjectTemplate, $bodyTemplate, $resolvedLanguage] = $content;

        $mailerService->sendToUser(
            $user,
            $subjectTemplate,
            $bodyTemplate,
            $template?->id,
            $resolvedLanguage,
            $this->sentByUserId,
        );
    }

    private function sendToOrder(int $orderId, ?TemplateRecord $template, MailerService $mailerService, TemplatesService $templatesService): void
    {
        /** @var Order|null $order */
        $order = Craft::$app->getElements()->getElementById($orderId, Order::class);
        if (!$order || !$order->getEmail()) {
            return;
        }

        $language = $this->forceLanguage ?: $mailerService->resolveLanguageForOrder($order);
        $content = $this->resolveEmailContent($template, $language, $templatesService);
        if (!$content) {
            return;
        }
        [$subjectTemplate, $bodyTemplate, $resolvedLanguage] = $content;

        $mailerService->sendToOrder(
            $order,
            $subjectTemplate,
            $bodyTemplate,
            $template?->id,
            $resolvedLanguage,
            $this->sentByUserId,
        );
    }

    /**
     * Shared by sendToUser()/sendToOrder(): resolves the subject/body/language
     * to actually send for one recipient's language, whether that comes from
     * a template (with its own language fallback chain) or from whichever
     * "custom message" tab was filled in.
     *
     * @return array{0: string, 1: string, 2: string}|null
     */
    private function resolveEmailContent(?TemplateRecord $template, string $language, TemplatesService $templatesService): ?array
    {
        if ($this->mode === self::MODE_TEMPLATE) {
            if (!$template) {
                return null;
            }

            $content = $templatesService->resolveContent($template, $language);
            if (!$content) {
                return null;
            }

            return [$content->subject, $content->body ?? '', $content->language];
        }

        [$subject, $body, $resolvedLanguage] = $this->resolveCustomContent($language);
        if ($subject === null) {
            return null;
        }

        return [$subject, $body, $resolvedLanguage];
    }

    /**
     * @return array{0: string|null, 1: string, 2: string}
     */
    private function resolveCustomContent(string $language): array
    {
        if (isset($this->subjectByLanguage[$language])) {
            return [$this->subjectByLanguage[$language], $this->bodyByLanguage[$language] ?? '', $language];
        }

        // No tab was filled in for this recipient's language — fall back to
        // whichever language tab the admin *did* fill in, same fallback logic
        // as template mode.
        foreach ($this->subjectByLanguage as $fallbackLanguage => $subject) {
            return [$subject, $this->bodyByLanguage[$fallbackLanguage] ?? '', $fallbackLanguage];
        }

        return [null, '', $language];
    }

    protected function defaultDescription(): ?string
    {
        return Craft::t('craft-email-notifications', 'Sending email notifications');
    }
}
