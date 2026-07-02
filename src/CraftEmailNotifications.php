<?php

namespace furbo\craftemailnotifications;

use Craft;
use craft\base\Element;
use craft\base\Model;
use craft\base\Plugin;
use craft\commerce\elements\Order;
use craft\elements\User;
use craft\events\DefineHtmlEvent;
use craft\events\DefineMenuItemsEvent;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterElementActionsEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\helpers\Html;
use craft\helpers\UrlHelper;
use craft\services\Dashboard;
use craft\services\UserPermissions;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use furbo\craftemailnotifications\elements\actions\SendEmailNotificationAction;
use furbo\craftemailnotifications\models\Settings;
use furbo\craftemailnotifications\services\MailerService;
use furbo\craftemailnotifications\services\TemplatesService;
use furbo\craftemailnotifications\variables\CraftEmailNotificationsVariable;
use furbo\craftemailnotifications\web\assets\notifications\NotificationsAsset;
use furbo\craftemailnotifications\widgets\SendEmailWidget;
use yii\base\Event;

/**
 * @property-read TemplatesService $templatesService
 * @property-read MailerService $mailerService
 */
class CraftEmailNotifications extends Plugin
{
    /**
     * Controls the bulk action on Users/Orders, the single-user "..." menu
     * item, the single-order button, and the dashboard widget. Enforced in
     * SendController::beforeAction() and checked before registering each of
     * those entry points so they don't even appear without it.
     */
    public const PERMISSION_SEND_EMAIL = 'craftEmailNotifications-sendEmail';

    /**
     * Controls the Templates screen (list/create/edit/delete). The Log
     * screen deliberately has no permission of its own — it's covered by
     * Craft's automatic "Access {plugin}" permission, same as Templates'
     * page loads. Settings stays admin-only via requireAdmin(), unrelated
     * to this permission system.
     */
    public const PERMISSION_MANAGE_TEMPLATES = 'craftEmailNotifications-manageTemplates';

    public string $schemaVersion = '1.0.1';
    public bool $hasCpSection = true;

    public static CraftEmailNotifications $plugin;

    public static function config(): array
    {
        return [
            'components' => [
                'templatesService' => TemplatesService::class,
                'mailerService' => MailerService::class,
            ],
        ];
    }

    public function init(): void
    {
        parent::init();
        self::$plugin = $this;

        $this->registerCpRoutes();
        $this->registerPermissions();
        $this->registerElementActions();
        $this->registerActionMenuItems();
        $this->registerOrderAdditionalButton();
        $this->registerWidget();
        $this->registerVariable();

        // The action-menu item on a single user's edit screen has no inline JS of its
        // own (unlike the element action's trigger), so the click-handling script needs
        // to be present on every CP page. It's a tiny bundle, so this is cheap.
        // (Guarded like this because console requests don't have getIsCpRequest().)
        if (Craft::$app instanceof \craft\web\Application && Craft::$app->getRequest()->getIsCpRequest()) {
            Craft::$app->getView()->registerAssetBundle(NotificationsAsset::class);
        }
    }

    protected function createSettingsModel(): ?Model
    {
        return Craft::createObject(Settings::class);
    }

    /**
     * The plugin has its own "Templates" list, "Log" and "Settings" screens under
     * its CP section, so the gear icon on Settings > Plugins redirects there
     * instead of rendering the default settings form.
     */
    public function getSettingsResponse(): mixed
    {
        return Craft::$app->getResponse()->redirect(UrlHelper::cpUrl('craft-email-notifications/settings'));
    }

    /**
     * Subnav items are filtered by permission so a user never sees a link to
     * a screen they'd immediately get a 403 from. Log has no permission of
     * its own (see PERMISSION_MANAGE_TEMPLATES docblock), so it's always
     * shown to anyone who can reach the plugin's CP section at all.
     */
    public function getCpNavItem(): ?array
    {
        $nav = parent::getCpNavItem();
        $nav['label'] = $this->name;

        $userSession = Craft::$app->getUser();
        $subnav = [];

        if ($userSession->checkPermission(self::PERMISSION_MANAGE_TEMPLATES)) {
            $subnav['templates'] = [
                'label' => Craft::t('craft-email-notifications', 'Templates'),
                'url' => 'craft-email-notifications',
            ];
        }

        $subnav['log'] = [
            'label' => Craft::t('craft-email-notifications', 'Log'),
            'url' => 'craft-email-notifications/log',
        ];

        if ($userSession->getIsAdmin()) {
            $subnav['settings'] = [
                'label' => Craft::t('craft-email-notifications', 'Settings'),
                'url' => 'craft-email-notifications/settings',
            ];
        }

        // The nav item's own url (used when the sidebar icon itself is
        // clicked) needs to point at whichever subnav entry is actually
        // first/visible, rather than always assuming Templates.
        $nav['url'] = $subnav['templates']['url'] ?? $subnav['log']['url'];
        $nav['subnav'] = $subnav;

        return $nav;
    }

    private function registerCpRoutes(): void
    {
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, function(RegisterUrlRulesEvent $event) {
            $event->rules = array_merge($event->rules, [
                'craft-email-notifications' => 'craft-email-notifications/templates/index',
                'craft-email-notifications/templates/new' => 'craft-email-notifications/templates/edit',
                'craft-email-notifications/templates/edit/<templateId:\d+>' => 'craft-email-notifications/templates/edit',
                'craft-email-notifications/log' => 'craft-email-notifications/log/index',
                'craft-email-notifications/settings' => 'craft-email-notifications/settings/index',
            ]);
        });
    }

    /**
     * Registers the plugin's two permissions under their own heading in
     * Settings > Users > (group) so they can be assigned independently of
     * Craft's automatic "Access {plugin}" permission. See the
     * PERMISSION_SEND_EMAIL / PERMISSION_MANAGE_TEMPLATES docblocks for what
     * each one covers.
     */
    private function registerPermissions(): void
    {
        Event::on(
            UserPermissions::class,
            UserPermissions::EVENT_REGISTER_PERMISSIONS,
            function(RegisterUserPermissionsEvent $event) {
                $event->permissions[] = [
                    'heading' => $this->name,
                    'permissions' => [
                        self::PERMISSION_SEND_EMAIL => [
                            'label' => Craft::t('craft-email-notifications', 'Send emails'),
                        ],
                        self::PERMISSION_MANAGE_TEMPLATES => [
                            'label' => Craft::t('craft-email-notifications', 'Manage templates'),
                        ],
                    ],
                ];
            }
        );
    }

    /**
     * Adds "Send email…" as a bulk action on the Users index (and therefore on
     * Commerce's Customers index too, since Commerce 5 customers are craft\elements\User),
     * and, if Commerce is installed, on the Orders index too. Gated by
     * PERMISSION_SEND_EMAIL so it doesn't appear at all for users lacking it
     * (SendController::beforeAction() also enforces it server-side, since
     * action requests aren't covered by Craft's automatic plugin-access check).
     */
    private function registerElementActions(): void
    {
        Event::on(
            User::class,
            Element::EVENT_REGISTER_ACTIONS,
            function(RegisterElementActionsEvent $event) {
                if (Craft::$app->getUser()->checkPermission(self::PERMISSION_SEND_EMAIL)) {
                    $event->actions[] = SendEmailNotificationAction::class;
                }
            }
        );

        if (class_exists(Order::class)) {
            Event::on(
                Order::class,
                Element::EVENT_REGISTER_ACTIONS,
                function(RegisterElementActionsEvent $event) {
                    if (Craft::$app->getUser()->checkPermission(self::PERMISSION_SEND_EMAIL)) {
                        $event->actions[] = SendEmailNotificationAction::class;
                    }
                }
            );
        }
    }

    /**
     * Adds "Send email…" to the "..." action menu on a single user's edit screen
     * (also covers the Commerce customer edit screen, same element/screen).
     *
     * Orders don't go through this: Commerce's order edit page is its own
     * Vue app with a hardcoded "..." menu (Share cart/Delete), not Craft's
     * generic extensible action menu, so EVENT_DEFINE_ACTION_MENU_ITEMS never
     * fires for an Order. See registerOrderAdditionalButton() instead, which
     * uses the hook Commerce's order edit page actually supports.
     */
    private function registerActionMenuItems(): void
    {
        Event::on(
            User::class,
            Element::EVENT_DEFINE_ACTION_MENU_ITEMS,
            function(DefineMenuItemsEvent $event) {
                /** @var User $user */
                $user = $event->sender;

                if (!$user->id || !Craft::$app->getUser()->checkPermission(self::PERMISSION_SEND_EMAIL)) {
                    return;
                }

                $event->items[] = [
                    'icon' => 'envelope',
                    'label' => Craft::t('craft-email-notifications', 'Send email…'),
                    'attributes' => [
                        'data-cen-send-trigger' => true,
                        'data-cen-element-ids' => (string)$user->id,
                        'data-cen-element-type' => 'user',
                    ],
                ];
            }
        );
    }

    /**
     * Adds a "Send email…" button next to "Update order" on a single order's
     * edit screen, via the one extension point Commerce's order edit page
     * actually renders plugin content through: Element::getAdditionalButtons(),
     * fired as EVENT_DEFINE_ADDITIONAL_BUTTONS (see commerce/src/templates/
     * orders/_edit.twig, `#order-additional-buttons`).
     */
    private function registerOrderAdditionalButton(): void
    {
        if (!class_exists(Order::class)) {
            return;
        }

        Event::on(
            Order::class,
            Element::EVENT_DEFINE_ADDITIONAL_BUTTONS,
            function(DefineHtmlEvent $event) {
                /** @var Order $order */
                $order = $event->sender;

                // Not saved yet, or no address on file to send to (e.g. an
                // abandoned cart with no contact info at all).
                if (!$order->id || !$order->getEmail() || !Craft::$app->getUser()->checkPermission(self::PERMISSION_SEND_EMAIL)) {
                    return;
                }

                $event->html .= Html::tag('button', Craft::t('craft-email-notifications', 'Send email…'), [
                    'type' => 'button',
                    'class' => 'btn',
                    'data' => [
                        'cen-send-trigger' => true,
                        'cen-element-ids' => (string)$order->id,
                        'cen-element-type' => 'order',
                    ],
                ]);
            }
        );
    }

    /**
     * Adds the "Send Email" dashboard widget, letting an admin pick
     * recipients (users and/or orders) directly via native element-select
     * fields instead of arriving with a pre-selected group from an index.
     */
    private function registerWidget(): void
    {
        Event::on(
            Dashboard::class,
            Dashboard::EVENT_REGISTER_WIDGET_TYPES,
            function(RegisterComponentTypesEvent $event) {
                if (Craft::$app->getUser()->checkPermission(self::PERMISSION_SEND_EMAIL)) {
                    $event->types[] = SendEmailWidget::class;
                }
            }
        );
    }

    private function registerVariable(): void
    {
        Event::on(CraftVariable::class, CraftVariable::EVENT_INIT, function(Event $event) {
            /** @var CraftVariable $variable */
            $variable = $event->sender;
            $variable->set('craftEmailNotifications', CraftEmailNotificationsVariable::class);
        });
    }
}
