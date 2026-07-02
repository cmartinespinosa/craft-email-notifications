/**
 * Opens the "Send email" modal, from any of: the bulk action on the Users or
 * Orders index (SendEmailNotificationAction registers Craft.ElementActionTrigger
 * and calls CraftEmailNotifications.openSendModal directly), the "..."
 * action-menu item on a single user's edit screen or the button on a single
 * order's edit screen (both handled here via a delegated click listener,
 * since neither has inline JS of its own), or the "Send Email" dashboard
 * widget. openSendModal(userIds, orderIds) always takes two independent id
 * arrays — either can be empty, and both can be non-empty at once to send to
 * a mix of users and orders in the same batch.
 *
 * The server renders the modal body with Controller::asCpModal(), whose JSON
 * contract is: { content, action, submitButtonLabel, formAttributes,
 * headHtml, bodyHtml, namespace }. This module builds the actual on-screen
 * modal from that payload using Garnish.Modal (the same primitive Craft's
 * own HUDs/selectors use), rather than assuming a specific built-in consumer
 * for the "cp-modal" response format exists in this Craft version — worth a
 * quick visual sanity check after installing against your running instance.
 */
(function ($) {
  window.CraftEmailNotifications = window.CraftEmailNotifications || {};

  /**
   * Turns a jQuery serializeArray() result (bracket-style names, e.g.
   * `abc123[content][en-US][subject]` or `abc123[userIds][]`) into a real
   * nested JS object. Craft.expandPostArray() turned out NOT to do this
   * (verified against the actual request body in storage/logs/web.log —
   * it left the array of {name, value} pairs untouched), so this is a
   * small hand-rolled replacement instead of relying on it.
   */
  function fieldsToObject(fields) {
    var result = {};

    fields.forEach(function (field) {
      var name = field.name;
      var isArrayPush = name.slice(-2) === '[]';
      if (isArrayPush) {
        name = name.slice(0, -2);
      }

      var keys = name.split('[').map(function (k) {
        return k.slice(-1) === ']' ? k.slice(0, -1) : k;
      });

      var cur = result;
      for (var i = 0; i < keys.length; i++) {
        var key = keys[i];
        var isLast = i === keys.length - 1;

        if (isLast) {
          if (isArrayPush) {
            if (!Array.isArray(cur[key])) {
              cur[key] = [];
            }
            cur[key].push(field.value);
          } else {
            cur[key] = field.value;
          }
        } else {
          if (typeof cur[key] !== 'object' || cur[key] === null) {
            cur[key] = {};
          }
          cur = cur[key];
        }
      }
    });

    return result;
  }

  function buildModal(data) {
    var $form = $('<form/>').attr($.extend({method: 'post'}, data.formAttributes || {}));
    $form.addClass('modal fitted cen-modal').append(data.content);

    var $footer = $('<div class="cen-modal-footer"/>').appendTo($form);
    var $footerLeft = $('<div class="cen-modal-footer-left"/>').appendTo($footer);
    var $footerRight = $('<div class="cen-modal-footer-right"/>').appendTo($footer);
    var $cancel = $('<button/>', {type: 'button', class: 'btn', text: Craft.t('app', 'Cancel')}).appendTo($footerRight);
    var $submit = $('<button/>', {type: 'submit', class: 'btn submit', text: data.submitButtonLabel || Craft.t('app', 'Submit')}).appendTo($footerRight);

    // The "available variables" hint is rendered inline in the content (see
    // _modal.twig) so it stays in document order for accessibility, then
    // gets moved into the footer's left slot here to sit next to Cancel/Send.
    $form.find('[data-cen-footer-info]').appendTo($footerLeft);

    // Garnish.Modal binds its own click handler directly on this element
    // (to stop clicks inside the modal from bubbling to the document, where
    // it listens for "click outside" to close HUDs/menus). That means a
    // click on anything inside the modal never reaches our $(document)
    // delegated handlers below — confirmed live: a document-level bubble
    // listener never saw the event, even though a capture-phase one did.
    // So the tab/mode/template handlers have to be bound a second time,
    // directly on this $form, for the modal to be interactive at all.
    bindInteractions($form);

    var modal = new Garnish.Modal($form);

    $cancel.on('click', function () {
      modal.hide();
      modal.destroy();
    });

    $form.on('submit', function (e) {
      e.preventDefault();
      $submit.addClass('loading').prop('disabled', true);

      // asCpModal() namespaces every id/name in `data.content` under a random
      // string (data.namespace) so multiple modals/forms never collide. That
      // means the serialized form is `{ [namespace]: { mode, templateId, ... } }`
      // — unwrap it back to the flat shape SendController::actionQueue() expects.
      var expanded = fieldsToObject($form.serializeArray());
      var payload = (data.namespace && expanded[data.namespace]) || expanded;

      Craft.sendActionRequest('POST', data.action, {
        data: payload,
      })
        .then(function (response) {
          Craft.cp.displaySuccess((response.data && response.data.message) || Craft.t('app', 'Done.'));
          modal.hide();
          modal.destroy();
        })
        .catch(function (error) {
          var message = error && error.response && error.response.data && error.response.data.message;
          Craft.cp.displayError(message || Craft.t('app', 'Couldn’t send email.'));
        })
        .finally(function () {
          $submit.removeClass('loading').prop('disabled', false);
        });
    });

    return modal;
  }

  /**
   * Tab/mode/template interactions, factored out so they can be bound onto
   * two different roots: `document` (for the Templates settings edit screen,
   * a plain page load with no modal involved) and the modal's own `$form`
   * (required because Garnish.Modal stops click propagation at the modal
   * boundary, so document-level delegation never sees clicks made inside it).
   * Binding on the same root twice within one page is harmless — jQuery just
   * uses the same underlying elements — so this is safe to call once for
   * `document` at load time and again per-modal in buildModal().
   */
  /**
   * Garnish.Modal measures and fixes the modal's height/position once, when
   * it's constructed — it doesn't know our JS is about to reveal a taller
   * panel (e.g. switching to "Custom message", which adds a CKEditor field).
   * Without this, the newly-revealed content silently clips at the modal's
   * original height (confirmed live: clientHeight stayed short of
   * scrollHeight after a mode switch). A window resize event is what
   * Garnish.Modal already listens for to reposition itself, so firing one
   * after any layout change is a cheap way to make it re-measure. No-op
   * outside a modal (e.g. the Templates settings page).
   */
  function refreshModalSize() {
    Garnish.$win.trigger('resize');
  }

  /**
   * The recipient chip row only prints the first 3 recipients (see
   * _modal.twig); this opens a second, stacked Garnish.Modal with a full
   * table of everyone selected, built from the JSON blob the server embedded
   * rather than a fresh request. Garnish.Modal instances stack fine on their
   * own — no z-index wrangling needed here.
   */
  function showAllRecipientsModal($trigger) {
    var $dataEl = $trigger.closest('.cen-recipients').find('[data-cen-all-recipients]');
    var recipients = [];
    try {
      recipients = JSON.parse($dataEl.text() || '[]');
    } catch (e) {
      return;
    }

    var $content = $('<div class="modal fitted cen-recipients-modal"/>');
    $('<h2/>').text(Craft.t('app', 'Recipients')).appendTo($content);

    var $table = $('<table class="data fullwidth"/>').appendTo($content);
    var $tbody = $('<tbody/>').appendTo($table);
    recipients.forEach(function (recipient) {
      $('<tr/>')
        .append($('<td/>').text(recipient.name))
        .append($('<td/>').text(recipient.email))
        .appendTo($tbody);
    });

    var $footer = $('<div class="cen-modal-footer flex flex-end"/>').appendTo($content);
    var $close = $('<button/>', {type: 'button', class: 'btn', text: Craft.t('app', 'Close')}).appendTo($footer);

    var recipientsModal = new Garnish.Modal($content);
    $close.on('click', function () {
      recipientsModal.hide();
      recipientsModal.destroy();
    });
  }

  /**
   * Activates one tab within a group: flips the `.sel` class on its trigger
   * and shows its panel, hiding the rest of the group's panels. Shared by
   * the click handler below and by the language-override select, which
   * needs to jump the preview to a specific language tab programmatically.
   */
  function selectTab(group, target) {
    $('[data-cen-tab-trigger][data-cen-tab-group="' + group + '"]').removeClass('sel');
    $('[data-cen-tab-trigger="' + target + '"][data-cen-tab-group="' + group + '"]').addClass('sel');

    $('[data-cen-tab-panel][data-cen-tab-group="' + group + '"]').addClass('hidden');
    $('[data-cen-tab-panel="' + target + '"][data-cen-tab-group="' + group + '"]').removeClass('hidden');
  }

  /**
   * When "Language override" is set to a specific language, the preview
   * only makes sense for that one language — every recipient is getting
   * that exact version, so showing EN/ES/DE tabs side by side is misleading.
   * This hides every preview tab except the matching one and jumps the
   * preview to it. Back on "Auto", every recipient can get a different
   * language, so all tabs come back.
   */
  function applyLanguageOverride(value) {
    var $pills = $('[data-cen-tab-trigger][data-cen-tab-group="cen-preview"]');

    if (!value) {
      $pills.removeClass('hidden');
      var $sel = $pills.filter('.sel');
      if (!$sel.length) {
        selectTab('cen-preview', $pills.first().data('cenTabTrigger'));
      }
    } else {
      var target = 'cen-preview-' + value;
      $pills.each(function () {
        $(this).toggleClass('hidden', $(this).data('cenTabTrigger') !== target);
      });
      selectTab('cen-preview', target);
    }

    updatePreview();
    refreshModalSize();
  }

  function bindInteractions($root) {
    $root
      .off('click.cen', '[data-cen-tab-trigger]')
      .on('click.cen', '[data-cen-tab-trigger]', function (e) {
        e.preventDefault();
        var $trigger = $(this);
        var group = $trigger.data('cenTabGroup');
        var target = $trigger.data('cenTabTrigger');

        selectTab(group, target);

        if (group === 'cen-preview') {
          updatePreview();
        }

        // The "Use a template" / "Custom message" switch is just another
        // tab group (see _modal.twig) — this is what actually sets the real
        // `mode` form field the controller reads, since there's no radio
        // input backing it anymore.
        if (group === 'cen-mode') {
          $('[data-cen-mode-value]').val(target);
        }

        refreshModalSize();
      })
      .off('change.cen-template', '[data-cen-template-select]')
      .on('change.cen-template', '[data-cen-template-select]', updatePreview)
      .off('change.cen-force-language', '[data-cen-force-language]')
      .on('change.cen-force-language', '[data-cen-force-language]', function () {
        applyLanguageOverride($(this).val());
      })
      .off('click.cen', '[data-cen-show-all-recipients]')
      .on('click.cen', '[data-cen-show-all-recipients]', function (e) {
        e.preventDefault();
        showAllRecipientsModal($(this));
      });
  }

  // Handles the Templates settings edit screen, which renders the same
  // tab markup outside of any modal, so plain document delegation is enough.
  bindInteractions($(document));

  /**
   * Fills the read-only preview panels in "use a template" mode from the
   * `#cen-template-data` JSON blob the server embedded, applying the same
   * fallback chain as TemplatesService::resolveContent() (exact language ->
   * first available) so what's shown matches what will actually be sent.
   */
  function updatePreview() {
    var $dataEl = $('[data-cen-template-data]');
    if (!$dataEl.length) {
      return;
    }

    var templateContent = {};
    try {
      templateContent = JSON.parse($dataEl.text() || '{}');
    } catch (e) {
      return;
    }

    var templateId = $('[data-cen-template-select]').val();
    var byLanguage = templateContent[templateId] || {};
    var languages = Object.keys(byLanguage);

    $('[data-cen-preview-language]').each(function () {
      var $panel = $(this);
      var language = $panel.data('cenPreviewLanguage');
      var content = byLanguage[language] || (languages.length ? byLanguage[languages[0]] : null);

      $panel.find('[data-cen-preview-subject]').text(content ? content.subject : '—');
      $panel.find('[data-cen-preview-body]').html(content ? content.body : '—');
    });
  }

  window.CraftEmailNotifications.openSendModal = function (userIds, orderIds) {
    Craft.sendActionRequest('POST', 'craft-email-notifications/send/modal', {
      data: {userIds: userIds || [], orderIds: orderIds || []},
    }).then(function (response) {
      var data = response.data;

      if (data.headHtml) {
        Craft.appendHeadHtml(data.headHtml);
      }

      buildModal(data);

      if (data.bodyHtml) {
        Craft.appendBodyHtml(data.bodyHtml);
      }

      // Delegated handlers are already bound (see top-level $(document).on(...)
      // above); just populate the preview panel for whatever's selected by default.
      updatePreview();

      // CKEditor initializes asynchronously and can grow the modal after
      // Garnish.Modal already measured it — re-check a moment later.
      setTimeout(refreshModalSize, 150);
    }).catch(function () {
      Craft.cp.displayError(Craft.t('app', 'Couldn’t load the modal.'));
    });
  };

  // Single-element triggers (the action-menu item on a user's edit screen,
  // the button on an order's edit screen) only ever know about one element
  // at a time, tagged with which kind it is — route it into the matching
  // array so it goes through the same mixed userIds/orderIds contract.
  $(document).on('click', '[data-cen-send-trigger]', function () {
    var $trigger = $(this);
    var ids = ($trigger.data('cenElementIds') || '').toString().split(',').filter(Boolean);
    var elementType = $trigger.data('cenElementType') || 'user';

    if (elementType === 'order') {
      window.CraftEmailNotifications.openSendModal([], ids);
    } else {
      window.CraftEmailNotifications.openSendModal(ids, []);
    }
  });

  // The "Send Email" dashboard widget picks recipients directly via two
  // element-select fields (Users, Orders) that can both have selections at
  // once, so this reads both and sends them straight through as-is.
  $(document).on('click', '[data-cen-widget-send-trigger]', function () {
    var $widget = $(this).closest('.cen-widget');
    var userIds = $widget
      .find('[name="userIds[]"]')
      .map(function () {
        return this.value;
      })
      .get()
      .filter(Boolean);
    var orderIds = $widget
      .find('[name="orderIds[]"]')
      .map(function () {
        return this.value;
      })
      .get()
      .filter(Boolean);

    if (!userIds.length && !orderIds.length) {
      Craft.cp.displayError(Craft.t('app', 'Choose at least one recipient.'));
      return;
    }

    window.CraftEmailNotifications.openSendModal(userIds, orderIds);
  });
})(jQuery);
