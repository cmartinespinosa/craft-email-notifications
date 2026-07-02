<?php

namespace furbo\craftemailnotifications\migrations;

use craft\db\Migration;

/**
 * Adds `orderId` to the log table so sends triggered from a Craft Commerce
 * order (Orders index bulk action, or the "..." menu on a single order) can
 * be traced back to that order, the same way `userId` already traces a send
 * back to a Craft user. No DB-level foreign key to `commerce_orders` here,
 * since Commerce is an optional dependency and that table won't exist on
 * installs that don't have it.
 */
class m260702_120000_add_order_support extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->columnExists('{{%craftemailnotifications_log}}', 'orderId')) {
            $this->addColumn('{{%craftemailnotifications_log}}', 'orderId', $this->integer()->after('userId'));
            $this->createIndex(null, '{{%craftemailnotifications_log}}', 'orderId');
        }

        return true;
    }

    public function safeDown(): bool
    {
        if ($this->db->columnExists('{{%craftemailnotifications_log}}', 'orderId')) {
            $this->dropColumn('{{%craftemailnotifications_log}}', 'orderId');
        }

        return true;
    }
}
