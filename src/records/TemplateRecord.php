<?php

namespace furbo\craftemailnotifications\records;

use craft\db\ActiveRecord;
use craft\validators\HandleValidator;
use yii\db\ActiveQuery;

/**
 * @property int $id
 * @property string $handle
 * @property string $name
 */
class TemplateRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%craftemailnotifications_templates}}';
    }

    public function getContent(): ActiveQuery
    {
        return $this->hasMany(TemplateContentRecord::class, ['templateId' => 'id']);
    }

    public function rules(): array
    {
        return [
            [['handle', 'name'], 'required'],
            [['handle'], 'string', 'max' => 255],
            [['handle'], HandleValidator::class],
            [['handle'], 'unique'],
            [['name'], 'string', 'max' => 255],
        ];
    }
}
