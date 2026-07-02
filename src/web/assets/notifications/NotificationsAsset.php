<?php

namespace furbo\craftemailnotifications\web\assets\notifications;

use craft\ckeditor\web\assets\ckeditor\CkeditorAsset;
use craft\web\AssetBundle;
use craft\web\assets\cp\CpAsset;

/**
 * Depends on craftcms/ckeditor's own asset bundle instead of shipping a
 * separate CKEditor build, so the modal's rich text field matches every
 * other CKEditor field in the control panel (see DESIGN.md, section 2.c).
 */
class NotificationsAsset extends AssetBundle
{
    public function init(): void
    {
        $this->sourcePath = __DIR__ . '/dist';

        $this->depends = [
            CpAsset::class,
            CkeditorAsset::class,
        ];

        $this->js = [
            'notifications.js',
        ];

        $this->css = [
            'notifications.css',
        ];

        parent::init();
    }
}
