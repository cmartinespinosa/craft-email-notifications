# Craft Email Notifications

Send templated or custom emails to your Craft users and Commerce order customers — in bulk or one at a time — with full per-language content, an audit log, and a Dashboard widget for quick one-off sends.

## Features

- **Reusable, per-language templates.** Each template has a Subject and a rich-text (CKEditor) body for every language actually in use on your sites — no need to duplicate content for sites that share a language. Recipients automatically get the version that matches their own language, with the same fallback chain Craft uses for its own System Messages (recipient's language → primary site's language → first available).
- **Send to Craft users and/or Commerce customers.** Target any selection of `craft\elements\User` and, if Craft Commerce is installed, any selection of `craft\commerce\elements\Order` — including guest checkouts with no user account. A single send can mix users and orders together.
- **Four ways to start a send:**
  - A **bulk action** ("Send email…") on the Users index (this also covers the Commerce Customers index, since a Commerce 5 customer is just a `User`).
  - A **bulk action** on the Commerce Orders index.
  - A **"Send email…" item** in the "…" action menu on a single user's edit screen.
  - A **"Send email…" button** next to "Update order" on a single order's edit screen.
  - The **"Send Email" Dashboard widget** — pick any mix of users and orders directly from your Dashboard, without starting from an index at all.
- **Two ways to compose a message:**
  - **Use a template** — each recipient gets their own language's version automatically. An optional "Language override" lets you force everyone to receive one specific language (handy for internal tests or announcements).
  - **Custom message** — write a one-off Subject/Body. Tabs are generated automatically for every language present in the current recipient selection.
- **Queued, not synchronous.** Every send is pushed to Craft's queue, so sending to hundreds of recipients doesn't hold up the Control Panel.
- **Internal send log.** An admin-only audit trail of every email attempted — recipient, language, subject, status (queued / sent / failed, with the error message if it failed), who sent it, and when. Never shown to recipients, and can be turned off entirely in Settings.
- **Granular permissions.** Grant "Send emails" and/or "Manage templates" to non-admin users individually, instead of requiring full admin access.

## Requirements

- Craft CMS 5.0.0-beta.1 or later
- PHP 8.2 or later
- [`craftcms/ckeditor`](https://github.com/craftcms/ckeditor) 4.0.0 or later (used for the template body editor)
- [Craft Commerce](https://craftcms.com/commerce) 5.0.0 or later — **optional**, only needed if you want to send emails to Commerce order customers. Without it, the plugin works with Craft users only.

## Installation

### From the Plugin Store

In your project's Control Panel, go to the Plugin Store, search for **Craft Email Notifications**, and click **Install**.

### With Composer

```bash
composer require furbo/craft-email-notifications
php craft plugin/install craft-email-notifications
```

## Usage

### 1. Create a template

Go to **Craft Email Notifications → Templates → New template**. Give it a Name (the Handle fills in automatically and must be unique, just like an entry's slug); fill in a Subject and Body for each language you want to support. You only need to fill in the languages you actually want to support — anything missing falls back automatically at send time.

### 2. Send to a bulk selection

From the **Users** index, or the **Commerce → Orders** index, select one or more rows and choose **Send email…** from the bulk actions menu. Pick a template (or write a custom message) and hit Send.

### 3. Send to a single user or order

- On a single user's edit screen, open the **"…"** menu and choose **Send email…**.
- On a single order's edit screen, click the **Send email…** button next to Update order.

### 4. Send directly from the Dashboard

Add the **Send Email** widget to your Dashboard (**+ New widget → Send Email**). Pick any combination of users and/or orders using the two native element-select fields, then click **Send email…** — it opens the exact same modal as every other entry point above.

### 5. Review what was sent

**Craft Email Notifications → Log** lists the last 200 send attempts, with status and any error message. This is an internal audit trail only — it is never shown to recipients.

### 6. Configure settings

**Craft Email Notifications → Settings** (admin only):

| Setting | Description |
|---|---|
| From Name | Overrides Craft's Sender Name for emails sent by this plugin. Leave blank to use the system setting. |
| From Email | Overrides Craft's System Email Address for emails sent by this plugin. Leave blank to use the system setting. |
| Enable send log | Keeps the internal audit trail described above. Turn off if you don't want a record kept. |

## Available Twig variables

Both template content and custom messages are rendered as Twig, with variables depending on the type of recipient:

| Variable | Available when… | Example |
|---|---|---|
| `siteName` | Always | `{{ siteName }}` |
| `language` | Always — the language being rendered for this recipient | `{{ language }}` |
| `user` | Sending to a Craft user | `{{ user.friendlyName }}`, `{{ user.email }}` |
| `order` | Sending to a Commerce order | `{{ order.reference }}`, `{{ order.email }}` |
| `customer` | Sending to a Commerce order with a registered customer (`null` for guest checkouts) | `{{ customer.friendlyName }}` |

## Permissions

The plugin registers two permissions, in addition to Craft's automatic "Access Craft Email Notifications" permission (which controls whether a user can reach the plugin's Control Panel section at all):

| Permission | Controls |
|---|---|
| **Send emails** | The bulk action on Users/Orders, the single-user menu item, the single-order button, and the Dashboard widget. |
| **Manage templates** | The Templates screen — listing, creating, editing, and deleting templates. |

The **Log** screen has no permission of its own — anyone who can access the plugin's Control Panel section can view it. **Settings** is always admin-only, regardless of these permissions.

## Support

Questions or issues? Email [support@furbo.ch](mailto:support@furbo.ch) or visit [furbo.ch](https://furbo.ch/).

## License

This plugin is commercially licensed. See [LICENSE.md](LICENSE.md) for details.
