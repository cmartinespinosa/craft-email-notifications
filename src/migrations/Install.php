<?php

namespace furbo\craftemailnotifications\migrations;

use craft\db\Migration;

class Install extends Migration
{
    public function safeUp(): bool
    {
        $this->createTables();
        $this->addForeignKeys();
        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists('{{%craftemailnotifications_log}}');
        $this->dropTableIfExists('{{%craftemailnotifications_template_content}}');
        $this->dropTableIfExists('{{%craftemailnotifications_templates}}');
        return true;
    }

    private function createTables(): void
    {
        if (!$this->db->tableExists('{{%craftemailnotifications_templates}}')) {
            $this->createTable('{{%craftemailnotifications_templates}}', [
                'id' => $this->primaryKey(),
                'handle' => $this->string(255)->notNull(),
                'name' => $this->string(255)->notNull(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);

            $this->createIndex(null, '{{%craftemailnotifications_templates}}', 'handle', true);
        }

        // Per-language content for a template. Mirrors Craft's own `system_messages`
        // table (id, language, key, subject, body) instead of keying content by
        // siteId, so sites sharing the same language automatically share content.
        if (!$this->db->tableExists('{{%craftemailnotifications_template_content}}')) {
            $this->createTable('{{%craftemailnotifications_template_content}}', [
                'id' => $this->primaryKey(),
                'templateId' => $this->integer()->notNull(),
                'language' => $this->string(12)->notNull(),
                'subject' => $this->string(255)->notNull(),
                'body' => $this->mediumText(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);

            $this->createIndex(null, '{{%craftemailnotifications_template_content}}', ['templateId', 'language'], true);
        }

        // Internal audit log of every email attempted, one row per recipient.
        if (!$this->db->tableExists('{{%craftemailnotifications_log}}')) {
            $this->createTable('{{%craftemailnotifications_log}}', [
                'id' => $this->primaryKey(),
                'userId' => $this->integer(),
                'templateId' => $this->integer(),
                'language' => $this->string(12)->notNull(),
                'subject' => $this->string(255)->notNull(),
                'body' => $this->mediumText(),
                'status' => $this->string(20)->notNull()->defaultValue('queued'),
                'error' => $this->text(),
                'sentByUserId' => $this->integer(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);

            $this->createIndex(null, '{{%craftemailnotifications_log}}', 'userId');
            $this->createIndex(null, '{{%craftemailnotifications_log}}', 'templateId');
            $this->createIndex(null, '{{%craftemailnotifications_log}}', 'status');
        }
    }

    private function addForeignKeys(): void
    {
        $this->addForeignKey(
            null,
            '{{%craftemailnotifications_template_content}}',
            'templateId',
            '{{%craftemailnotifications_templates}}',
            'id',
            'CASCADE',
            'CASCADE'
        );

        $this->addForeignKey(
            null,
            '{{%craftemailnotifications_log}}',
            'userId',
            '{{%users}}',
            'id',
            'SET NULL',
            'CASCADE'
        );

        $this->addForeignKey(
            null,
            '{{%craftemailnotifications_log}}',
            'templateId',
            '{{%craftemailnotifications_templates}}',
            'id',
            'SET NULL',
            'CASCADE'
        );

        $this->addForeignKey(
            null,
            '{{%craftemailnotifications_log}}',
            'sentByUserId',
            '{{%users}}',
            'id',
            'SET NULL',
            'CASCADE'
        );
    }
}
