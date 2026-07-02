<?php

namespace furbo\craftemailnotifications\models;

use craft\base\Model;

class Settings extends Model
{
    /**
     * Overrides Craft's System Email Address for messages sent by this plugin.
     * Falls back to the system email settings when empty.
     */
    public ?string $fromEmail = null;

    /**
     * Overrides Craft's Sender Name for messages sent by this plugin.
     */
    public ?string $fromName = null;

    /**
     * Whether sent (and failed) emails should be recorded in the internal log.
     */
    public bool $enableLog = true;

    public function rules(): array
    {
        return [
            [['fromEmail'], 'email'],
            [['fromName'], 'string', 'max' => 255],
            [['enableLog'], 'boolean'],
        ];
    }
}
