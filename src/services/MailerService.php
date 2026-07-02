<?php

namespace furbo\craftemailnotifications\services;

use Craft;
use craft\base\Component;
use craft\commerce\elements\Order;
use craft\elements\User;
use furbo\craftemailnotifications\CraftEmailNotifications;
use furbo\craftemailnotifications\records\LogRecord;
use RuntimeException;
use Throwable;

class MailerService extends Component
{
    /**
     * Resolves which language a given recipient should receive content in:
     * their explicit CP language preference, then their affiliated site's
     * language, then the primary site's language.
     */
    public function resolveLanguageForUser(User $user): string
    {
        if ($preferred = $user->getPreferredLanguage()) {
            return $preferred;
        }

        if ($affiliatedSite = $user->getAffiliatedSite()) {
            return $affiliatedSite->language;
        }

        return Craft::$app->getSites()->getPrimarySite()->language;
    }

    /**
     * Same idea as resolveLanguageForUser(), but for an order: there's no CP
     * language preference or affiliated site to check, just the language the
     * cart was created in.
     */
    public function resolveLanguageForOrder(Order $order): string
    {
        return $order->orderLanguage ?: Craft::$app->getSites()->getPrimarySite()->language;
    }

    /**
     * Renders a subject/body pair (Twig, same variables System Messages get)
     * and sends it to a single user, logging the attempt.
     *
     * @param array<string, mixed> $extraVariables
     */
    public function sendToUser(
        User $user,
        string $subjectTemplate,
        string $bodyTemplate,
        ?int $templateId,
        string $language,
        ?int $sentByUserId,
        array $extraVariables = [],
    ): bool {
        $settings = CraftEmailNotifications::$plugin->getSettings();
        $log = new LogRecord([
            'userId' => $user->id,
            'templateId' => $templateId,
            'language' => $language,
            'sentByUserId' => $sentByUserId,
            'status' => LogRecord::STATUS_QUEUED,
        ]);

        try {
            $variables = array_merge([
                'user' => $user,
                'siteName' => Craft::$app->getSystemName(),
                'language' => $language,
            ], $extraVariables);

            $view = Craft::$app->getView();
            $subject = $view->renderString($subjectTemplate, $variables);
            $body = $view->renderString($bodyTemplate, $variables);

            $log->subject = $subject;
            $log->body = $body;

            $mailer = Craft::$app->getMailer();
            $message = $mailer->compose()
                ->setTo($user)
                ->setSubject($subject)
                ->setHtmlBody($body);

            if (!empty($settings->fromEmail)) {
                $message->setFrom([$settings->fromEmail => $settings->fromName ?: $settings->fromEmail]);
            }

            $sent = $message->send();

            $log->status = $sent ? LogRecord::STATUS_SENT : LogRecord::STATUS_FAILED;
            if (!$sent) {
                $log->error = 'Mailer reported failure.';
            }
        } catch (Throwable $e) {
            $log->status = LogRecord::STATUS_FAILED;
            $log->error = $e->getMessage();
            $sent = false;
        }

        if ($settings->enableLog) {
            try {
                $log->save();
            } catch (Throwable) {
                // A logging failure (e.g. a subject longer than the column
                // allows) shouldn't take down the rest of the batch.
            }
        }

        return $sent;
    }

    /**
     * Same as sendToUser(), but for a Commerce order. Templates get an
     * `order` variable instead of `user`, plus `customer` (the order's
     * registered craft\elements\User, or null for a guest checkout). The
     * order is still logged against `userId` when there's a registered
     * customer, so it shows up consistently in the Log screen either way.
     *
     * @param array<string, mixed> $extraVariables
     */
    public function sendToOrder(
        Order $order,
        string $subjectTemplate,
        string $bodyTemplate,
        ?int $templateId,
        string $language,
        ?int $sentByUserId,
        array $extraVariables = [],
    ): bool {
        $settings = CraftEmailNotifications::$plugin->getSettings();
        $customer = $order->getCustomer();

        $log = new LogRecord([
            'userId' => $customer?->id,
            'orderId' => $order->id,
            'templateId' => $templateId,
            'language' => $language,
            'sentByUserId' => $sentByUserId,
            'status' => LogRecord::STATUS_QUEUED,
        ]);

        try {
            $email = $order->getEmail();
            if (!$email) {
                throw new RuntimeException('Order has no email address on file.');
            }

            $variables = array_merge([
                'order' => $order,
                'customer' => $customer,
                'siteName' => Craft::$app->getSystemName(),
                'language' => $language,
            ], $extraVariables);

            $view = Craft::$app->getView();
            $subject = $view->renderString($subjectTemplate, $variables);
            $body = $view->renderString($bodyTemplate, $variables);

            $log->subject = $subject;
            $log->body = $body;

            $mailer = Craft::$app->getMailer();
            // Prefer the registered customer (Craft's mailer accepts any
            // object with an `email` property) so a display name comes along
            // for the ride; a guest order just gets the raw address.
            $message = $mailer->compose()
                ->setTo($customer ?? $email)
                ->setSubject($subject)
                ->setHtmlBody($body);

            if (!empty($settings->fromEmail)) {
                $message->setFrom([$settings->fromEmail => $settings->fromName ?: $settings->fromEmail]);
            }

            $sent = $message->send();

            $log->status = $sent ? LogRecord::STATUS_SENT : LogRecord::STATUS_FAILED;
            if (!$sent) {
                $log->error = 'Mailer reported failure.';
            }
        } catch (Throwable $e) {
            $log->status = LogRecord::STATUS_FAILED;
            $log->error = $e->getMessage();
            $sent = false;
        }

        if ($settings->enableLog) {
            try {
                $log->save();
            } catch (Throwable) {
                // Same as sendToUser() — a logging hiccup shouldn't sink the send.
            }
        }

        return $sent;
    }
}
