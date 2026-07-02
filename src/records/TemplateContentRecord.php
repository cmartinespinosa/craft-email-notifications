<?php

namespace furbo\craftemailnotifications\records;

use craft\db\ActiveRecord;
use yii\db\ActiveQuery;

/**
 * One row per [templateId, language]. Deliberately keyed by *language*, not
 * siteId — see plugins/craft-email-notifications/DESIGN.md, section 1.
 *
 * @property int $id
 * @property int $templateId
 * @property string $language
 * @property string $subject
 * @property string|null $body
 */
class TemplateContentRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%craftemailnotifications_template_content}}';
    }

    public function getTemplate(): ActiveQuery
    {
        return $this->hasOne(TemplateRecord::class, ['id' => 'templateId']);
    }

    public function rules(): array
    {
        return [
            [['templateId', 'language', 'subject'], 'required'],
            [['templateId'], 'integer'],
            [['language'], 'string', 'max' => 12],
            [['subject'], 'string', 'max' => 255],
        ];
    }
}
