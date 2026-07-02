# Release Notes for Craft Email Notifications

## 1.1.0 - 2026-07-02

### Added
- Initial public release.
- Reusable, per-language email templates with a CKEditor-powered body and Craft-style auto-generated, unique, validated handles.
- Automatic per-recipient language resolution for templates, with the same fallback chain Craft uses for its own System Messages (recipient's language → primary site's language → first available).
- Send emails to Craft users and, when Craft Commerce is installed, Commerce orders (including guest checkouts) — with the ability to mix both user and order recipients in a single send.
- Four entry points for starting a send: a bulk action on the Users index, a bulk action on the Commerce Orders index, a "Send email…" item in a single user's action menu, and a "Send email…" button on a single order's edit screen.
- A "Send Email" Dashboard widget for starting a send directly from the Dashboard by picking users and/or orders via native element-select fields.
- "Use a template" and "Custom message" send modes, the latter with per-language tabs generated automatically from the current recipient selection, plus an optional language override to force everyone to one language.
- Queued sending via Craft's queue, so large recipient lists don't block the Control Panel.
- An internal, admin-only send log recording every attempted email's recipient, language, subject, status, and error detail (if any). Never shown to recipients, and can be disabled entirely.
- "Send emails" and "Manage templates" permissions, so non-admin users can be granted access without full admin rights.
- Plugin settings for overriding the From Name / From Email used for outgoing emails, and for toggling the send log.
