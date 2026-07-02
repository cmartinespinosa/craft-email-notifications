<?php

namespace furbo\craftemailnotifications\records;

use craft\db\ActiveRecord;

/**
 * One row per recipient per send attempt. Internal audit trail only — never
 * exposed to the end user.
 *
 * @property int $id
 * @property int|null $userId the recipient, or the order's registered customer when sent to an order
 * @property int|null $orderId set when the send was triggered from a Commerce order rather than a user
 * @property int|null $templateId
 * @property string $language
 * @property string $subject
 * @property string|null $body
 * @property string $status queued|sent|failed
 * @property string|null $error
 * @property int|null $sentByUserId
 */
class LogRecord extends ActiveRecord
{
    public const STATUS_QUEUED = 'queued';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';

    public static function tableName(): string
    {
        return '{{%craftemailnotifications_log}}';
    }
}
