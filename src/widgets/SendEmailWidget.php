<?php

namespace furbo\craftemailnotifications\widgets;

use Craft;
use craft\base\Widget;
use craft\commerce\elements\Order;
use craft\helpers\Html;
use furbo\craftemailnotifications\CraftEmailNotifications;
use furbo\craftemailnotifications\web\assets\notifications\NotificationsAsset;

/**
 * Dashboard widget mirroring the "Send email…" modal, but for picking
 * recipients directly via native element-select fields instead of coming
 * from a pre-selected index/bulk-action context. Deliberately thin: it just
 * collects userIds/orderIds and hands off to the same
 * window.CraftEmailNotifications.openSendModal() every other entry point
 * uses (see notifications.js's [data-cen-widget-send-trigger] handler).
 */
class SendEmailWidget extends Widget
{
    public static function displayName(): string
    {
        return Craft::t('craft-email-notifications', 'Send Email');
    }

    public static function icon(): ?string
    {
        return 'envelope';
    }

    public function getTitle(): ?string
    {
        return Craft::t('craft-email-notifications', 'Send Email');
    }

    public function getBodyHtml(): ?string
    {
        // Registering the widget type already keeps this from being *added*
        // without the permission (see CraftEmailNotifications::registerWidget()),
        // but an existing instance on someone's dashboard would otherwise
        // keep rendering fine even after the permission is revoked later —
        // this is what actually stops it in that case.
        if (!Craft::$app->getUser()->checkPermission(CraftEmailNotifications::PERMISSION_SEND_EMAIL)) {
            return Html::tag('p', Craft::t('craft-email-notifications', 'You don’t have permission to send emails.'), [
                'class' => 'light',
            ]);
        }

        Craft::$app->getView()->registerAssetBundle(NotificationsAsset::class);

        return Craft::$app->getView()->renderTemplate('craft-email-notifications/_widget', [
            'commerceInstalled' => class_exists(Order::class),
        ]);
    }
}
