/**
 * Kaupang Attribute Suite — opens the sheet about an origin.
 *
 * The only part of the sheet that loads with the page (deferred). It imports origin-modal.js, an ES module, the first time
 * somebody clicks a link that opens the sheet; pointing at one, or tabbing to it, starts that early.
 *
 * A link has data-open-origin-modal. Inside a variations form it opens on the form's choice; anywhere else it names its
 * origin in data-origin-slug. Without a card for it, the link is an ordinary link to the origin's page.
 *
 * Printed before this script: window.wcRasOriginModal = { modal: url }.
 *
 * @package Kaupang\AttributeSuite
 */
(function () {
    'use strict';

    var loading = null;

    function load() {
        if (!loading) {
            loading = import(window.wcRasOriginModal.modal);
            loading.catch(function () {
                loading = null; // the next click tries again
            });
        }
        return loading;
    }

    function linkFrom(target) {
        return target && target.closest ? target.closest('[data-open-origin-modal]') : null;
    }

    document.addEventListener('click', function (e) {
        var link = linkFrom(e.target);
        if (!link) {
            return;
        }
        var form = link.closest('form.variations_form');
        var slug = link.getAttribute('data-origin-slug') || '';
        var card = '[data-wc-ras-origin-modal] template[data-origin-card' + (form ? '' : '="' + CSS.escape(slug) + '"') + ']';
        if (!document.querySelector(card)) {
            return;
        }
        e.preventDefault();
        load().then(function (sheet) {
            if (form) {
                sheet.toggle(form);
            } else {
                sheet.openOrigin(slug);
            }
        });
    });

    function warm(e) {
        if (linkFrom(e.target)) {
            load();
        }
    }
    document.addEventListener('pointerover', warm, { passive: true });
    document.addEventListener('focusin', warm);
})();
