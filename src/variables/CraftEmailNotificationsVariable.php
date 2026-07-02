<?php

namespace furbo\craftemailnotifications\variables;

use Craft;
use craft\ckeditor\Field as CkeditorField;
use craft\elements\User;

/**
 * Exposed in Twig as `craftEmailNotifications`. Its only job is rendering a
 * CKEditor input tied to a namespaced field name (e.g. `content[de-DE][body]`)
 * without a real saved field/element behind it, reusing craftcms/ckeditor's
 * own field type so we get the exact same editor, toolbar and asset bundle as
 * every other CKEditor field in the control panel — see DESIGN.md 2.c.
 */
class CraftEmailNotificationsVariable
{
    public function ckeditorInput(?string $value, string $namespace, ?User $contextUser = null): string
    {
        $field = new CkeditorField([
            'handle' => 'body',
            'name' => 'Body',
        ]);

        return Craft::$app->getView()->namespaceInputs(
            fn() => $field->getInputHtml($value, $contextUser),
            $namespace
        );
    }
}
