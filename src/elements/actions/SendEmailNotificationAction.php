<?php

namespace furbo\craftemailnotifications\elements\actions;

use Craft;
use craft\base\ElementAction;
use craft\commerce\elements\Order;

/**
 * Bulk action on the Users index (and, since Commerce 5 customers are plain
 * craft\elements\User, on the Customers index too), and, if Commerce is
 * installed, on the Orders index. Unlike most core actions it doesn't run
 * performAction() synchronously — it opens the plugin's own CP modal (see
 * SendController::actionModal()) via Craft.ElementActionTrigger, the same
 * low-level API craft\elements\actions\Edit uses to open the element editor
 * slideout instead of confirming-and-executing inline.
 *
 * The same action class is registered for both element types (see
 * CraftEmailNotifications::registerElementActions()); `$this->elementType`
 * (set by Craft before getTriggerHtml() is called) is what tells it which
 * one it's dealing with, since a bare class-string comparison doesn't need
 * craft\commerce\elements\Order to actually be loaded to be safe here.
 */
class SendEmailNotificationAction extends ElementAction
{
    public function getTriggerLabel(): string
    {
        return Craft::t('craft-email-notifications', 'Send email…');
    }

    public function getTriggerHtml(): ?string
    {
        $isOrder = is_a($this->elementType, Order::class, true);

        Craft::$app->getView()->registerJsWithVars(fn($type, $isOrder) => <<<JS
(() => {
    new Craft.ElementActionTrigger({
        type: $type,
        bulk: true,
        activate: (selectedItems) => {
            const elementIds = [];
            selectedItems.each((i, el) => {
                elementIds.push(\$(el).find('.element').data('id'));
            });
            if (window.CraftEmailNotifications) {
                window.CraftEmailNotifications.openSendModal(
                    $isOrder ? [] : elementIds,
                    $isOrder ? elementIds : []
                );
            }
        },
    });
})();
JS, [static::class, $isOrder]);

        return null;
    }
}
