/**
 * Kaupang Attribute Suite — the sheet about an origin.
 *
 * One native <dialog> with one card. The server has drawn what each origin says, in a <template data-origin-card> of its
 * own; show() puts the chosen one in the card. With a variations form the card follows the form's choice: the strip, the
 * arrow keys and a swipe all make a choice in the form, as a click on an attribute does, and the form's event brings the
 * card. Without one (a package's links) they show the origin directly.
 *
 * An ES module, imported the first time somebody opens the sheet (origin-modal-opener.js). jQuery only for WooCommerce's
 * variation events and for telling its form that a choice changed.
 *
 * @package Kaupang\AttributeSuite
 */
    var DESKTOP_MQ = '(min-width: 1024px)';
    var SWIPE_THRESHOLD = 50;

    var contexts = new WeakMap();
    var listCtx = null;

    /**
     * Open or close the sheet for a variations form, on the origin the form has now.
     *
     * @param {HTMLFormElement} form
     */
    export function toggle(form) {
        var ctx = contexts.get(form);
        if (!ctx) {
            ctx = setup(form);
            if (!ctx) {
                return;
            }
            contexts.set(form, ctx);
        }
        if (ctx.dialog.open) {
            ctx.dialog.close();
            return;
        }
        if (show(ctx, chosenOrigin(form)) || ctx.slug) {
            openDialog(ctx);
        }
    }

    /**
     * Open the sheet on one origin, with no form behind it. The link of the origin on show closes it.
     *
     * @param {string} slug
     */
    export function openOrigin(slug) {
        listCtx = listCtx || setup(null);
        if (!listCtx) {
            return;
        }
        if (listCtx.dialog.open && listCtx.slug === slug) {
            listCtx.dialog.close();
            return;
        }
        if (show(listCtx, slug) && !listCtx.dialog.open) {
            openDialog(listCtx);
        }
    }

    function setup(form) {
        var dialog = document.querySelector('[data-wc-ras-origin-modal]');
        var card = dialog && dialog.querySelector('[data-origin-modal-card]');
        if (!card) {
            return null;
        }

        // PHP can only print the dialog inside .woocommerce-product-gallery__wrapper
        // (the one in-gallery filter). FlexSlider turns that wrapper into a
        // translated, overflow-hidden slide track and the main image paints over
        // it, so hoist the dialog to the gallery root (position:relative in WC
        // core) before first use. Closed dialogs are display:none — no layout shift.
        var gallery = dialog.closest('.woocommerce-product-gallery');
        if (gallery && dialog.parentNode !== gallery) {
            gallery.appendChild(dialog);
        }

        var ctx = {
            form: form,
            dialog: dialog,
            card: card,
            body: card.querySelector('.wc-ras-origin-modal__body'),
            slug: '', // the origin on show
            origins: originsOf(dialog, form),
            gallery: gallery,
            lastMode: null
        };

        buildStrip(ctx);

        if (form && window.jQuery) {
            window.jQuery(form).on('found_variation show_variation', function (_event, variation) {
                var origin = variation && variation.wc_ras_origin;
                if (!show(ctx, origin ? origin.slug : '') && dialog.open) {
                    dialog.close(); // the chosen origin has no page: nothing to say about it
                }
            });
            // A choice with no variation behind it (this origin, but not in that size): the sheet is about the origin.
            window.jQuery(form).on('reset_data hide_variation', function () {
                show(ctx, chosenOrigin(form));
            });
        }

        // Close semantics
        dialog.addEventListener('click', function (e) {
            // Backdrop: clicking the dialog element itself (outside the card).
            if (e.target === dialog) {
                dialog.close();
                return;
            }
            var closer = e.target.closest && e.target.closest('[data-origin-modal-close]');
            if (closer) {
                e.preventDefault();
                dialog.close();
            }
        });

        // Strip tiles → selection
        dialog.addEventListener('click', function (e) {
            var tile = e.target.closest && e.target.closest('[data-origin-modal-select]');
            if (!tile) {
                return;
            }
            e.preventDefault();
            selectOrigin(ctx, tile.getAttribute('data-origin-modal-select'));
        });

        // Arrow keys while dialog is open. Escape is native only for
        // showModal(); the desktop show() path needs it wired by hand.
        dialog.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowRight') {
                e.preventDefault();
                stepSelection(ctx, 1);
            } else if (e.key === 'ArrowLeft') {
                e.preventDefault();
                stepSelection(ctx, -1);
            } else if (e.key === 'Escape') {
                dialog.close();
            }
        });

        // Swipe gesture on the card
        wireSwipe(ctx);

        // Phone: drag the sheet down to close (bottom-sheet gesture)
        wireDragToClose(ctx);

        // Closing on the phone lands the user on the page's own origin
        // tiles, which mirror what was just chosen in the sheet.
        dialog.addEventListener('close', function () {
            dialog.style.transform = '';
            if (ctx.lastMode !== 'mobile') {
                return;
            }
            if (!form) {
                // No form: back to the link of the origin last shown.
                var link = linkOf(ctx.slug);
                if (link) {
                    link.scrollIntoView({ block: 'center', behavior: 'smooth' });
                }
                return;
            }
            var ctrl = findOriginControl(form);
            var target = null;
            for (var i = 0; i < ctrl.radios.length; i++) {
                if (ctrl.radios[i].checked) {
                    target = ctrl.radios[i].closest('label') || ctrl.radios[i];
                    break;
                }
            }
            target = target || ctrl.select;
            if (target) {
                target.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
        });

        // Window resize → re-evaluate desktop/mobile mode and the desktop size
        var resizeTimer = null;
        window.addEventListener('resize', function () {
            if (resizeTimer) {
                window.clearTimeout(resizeTimer);
            }
            resizeTimer = window.setTimeout(function () {
                if (!dialog.open) {
                    return;
                }
                if (currentMode() !== ctx.lastMode) {
                    dialog.close();
                    openDialog(ctx);
                } else {
                    sizeToImage(ctx);
                }
            }, 200);
        });

        return ctx;
    }

    // ── The origins ─────────────────────────────────────────────

    function templates(dialog) {
        return Array.prototype.slice.call(dialog.querySelectorAll('template[data-origin-card]'));
    }

    /**
     * The origins the strip steps through: those with a card, in the order the server gave them. With a form, only those
     * it can choose and has a variation for. A variation can carry an origin the product doesn't list; WooCommerce leaves
     * it out of the select, and choosing it there would blank the choice.
     *
     * @return {Array<{slug: string, name: string}>}
     */
    function originsOf(dialog, form) {
        var offered = form ? offeredOrigins(form) : null;
        return templates(dialog).map(function (template) {
            return { slug: template.dataset.originCard, name: template.dataset.originName };
        }).filter(function (origin) {
            return !offered || offered.has(origin.slug);
        });
    }

    /** @return {Set<string>} */
    function offeredOrigins(form) {
        var variations = [];
        try {
            variations = JSON.parse(form.dataset.product_variations || '[]') || [];
        } catch (_err) {
            // WooCommerce writes it: nothing offered
        }
        var sold = new Set(variations.map(function (variation) {
            return variation.wc_ras_origin ? variation.wc_ras_origin.slug : '';
        }));
        var ctrl = findOriginControl(form);
        var listed = Array.prototype.map.call(ctrl.select ? ctrl.select.options : [], function (option) {
            return option.value;
        }).concat(ctrl.radios.map(function (radio) {
            return radio.value;
        }));
        return new Set(listed.filter(function (slug) {
            return sold.has(slug);
        }));
    }

    /** The link that opens the sheet on an origin. */
    function linkOf(slug) {
        return slug ? document.querySelector('[data-open-origin-modal][data-origin-slug="' + CSS.escape(slug) + '"]') : null;
    }

    /**
     * Resolve the origin attribute control(s) in the form.
     *
     * Woo's standard rendering is a single <select>, but themes and
     * plugins (e.g. Variation Swatches) often swap that for radio inputs
     * with the same name. Return both shapes so callers can branch.
     *
     * @return {{ select: HTMLSelectElement|null, radios: HTMLInputElement[] }}
     */
    function findOriginControl(form) {
        var select = form.querySelector('select[name="attribute_pa_opprinnelse"]');
        var radios = Array.prototype.slice.call(
            form.querySelectorAll('input[type="radio"][name="attribute_pa_opprinnelse"]')
        );
        return { select: select, radios: radios };
    }

    /** The origin the form has chosen, '' when it has none. */
    function chosenOrigin(form) {
        var ctrl = findOriginControl(form);
        var checked = ctrl.radios.filter(function (radio) {
            return radio.checked;
        })[0];
        return (ctrl.select && ctrl.select.value) || (checked ? checked.value : '');
    }

    /**
     * Choose another origin: in the form, whose events bring the card, or straight on the card without one.
     */
    function selectOrigin(ctx, slug) {
        if (!ctx.form) {
            show(ctx, slug);
            return;
        }
        if (slug === chosenOrigin(ctx.form)) {
            return;
        }
        var ctrl = findOriginControl(ctx.form);
        var control = ctrl.select;
        if (ctrl.radios.length) {
            control = ctrl.radios.filter(function (radio) {
                return radio.value === slug;
            })[0];
            if (control) {
                control.checked = true;
            }
        } else if (control) {
            control.value = slug;
        }
        if (control) {
            window.jQuery(control).trigger('change');
        }
    }

    function stepSelection(ctx, dir) {
        var count = ctx.origins.length;
        if (count < 2) {
            return;
        }
        var now = ctx.origins.findIndex(function (origin) {
            return origin.slug === ctx.slug;
        });
        selectOrigin(ctx, ctx.origins[(Math.max(now, 0) + dir + count) % count].slug);
    }

    // ── Open / close ────────────────────────────────────────────

    function currentMode() {
        return window.matchMedia(DESKTOP_MQ).matches ? 'desktop' : 'mobile';
    }

    function openDialog(ctx) {
        var mode = currentMode();
        ctx.lastMode = mode;
        // show() focuses the close button, and the browser scrolls it into view at
        // the sheet's old top before sizeToImage() places it: keep the page where it was.
        var scrollX = window.scrollX;
        var scrollY = window.scrollY;
        try {
            if (mode === 'desktop') {
                ctx.dialog.show();
            } else {
                ctx.dialog.showModal();
            }
        } catch (_err) {
            // Fallback: if showModal() throws (already open, etc.), force open attribute.
            ctx.dialog.setAttribute('open', '');
        }
        if (mode === 'desktop') {
            window.scrollTo(scrollX, scrollY);
        }
        sizeToImage(ctx);
        markTile(ctx);
    }

    /**
     * Desktop (show): the dialog is absolutely positioned over the whole
     * gallery, thumbnails included, which can run well past the viewport.
     * The sheet sizes to its content but never past the main image box
     * (FlexSlider's .flex-viewport, or the wrapper when there is no slider)
     * or the viewport below the page's sticky header.
     *
     * Its top lines up with the origin row the visitor is looking at (the
     * attribute row holding the origin control; the CTA for a fixed list),
     * then is pulled up as far as needed to keep the whole sheet in view and
     * inside the gallery, and never under the sticky header. The header's
     * height is read from the page's `scroll-padding-top`, the standard
     * place a theme declares it. Modal mode is full-viewport by CSS; clear
     * the inline size and position there.
     */
    function sizeToImage(ctx) {
        var dialog = ctx.dialog;
        var box = ctx.gallery && (ctx.gallery.querySelector('.flex-viewport') ||
            ctx.gallery.querySelector('.woocommerce-product-gallery__wrapper'));
        if (ctx.lastMode !== 'desktop' || !box) {
            dialog.style.maxHeight = '';
            dialog.style.top = '';
            return;
        }
        var margin = 8;
        var clearance = (parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop) || 0) + margin;
        var rect = box.getBoundingClientRect();
        var room = window.innerHeight - clearance - margin;
        dialog.style.maxHeight = Math.max(320, Math.min(rect.height, room)) + 'px';

        var galleryRect = ctx.gallery.getBoundingClientRect();
        var height = dialog.offsetHeight;
        var anchor = originAnchor(ctx);
        var top = anchor ? anchor.getBoundingClientRect().top : clearance;
        top = Math.min(top, window.innerHeight - margin - height); // whole sheet in view
        top = Math.max(top, clearance); // never under the sticky header
        var offset = Math.min(top - galleryRect.top, galleryRect.height - height); // inside the gallery
        dialog.style.top = Math.max(0, offset) + 'px';
    }

    /**
     * The element the desktop sheet lines up with: the row of the form's
     * origin control (a table row in WC's markup), else the CTA of the
     * origin shown, else the first CTA.
     *
     * @return {Element|null}
     */
    function originAnchor(ctx) {
        if (ctx.form) {
            var ctrl = findOriginControl(ctx.form);
            var control = ctrl.select || ctrl.radios[0];
            if (control) {
                return control.closest('tr') || control;
            }
        }
        return linkOf(ctx.slug) || document.querySelector('[data-open-origin-modal]');
    }

    // ── The card and the strip ──────────────────────────────────

    /**
     * Put an origin's card in the sheet.
     *
     * @return {boolean} false when the origin has none; the card stays as it was
     */
    function show(ctx, slug) {
        var template = templates(ctx.dialog).filter(function (candidate) {
            return candidate.dataset.originCard === slug;
        })[0];
        if (!template) {
            return false;
        }
        if (ctx.slug !== slug) {
            ctx.slug = slug;
            ctx.body.replaceChildren(template.content.cloneNode(true));
            ctx.body.scrollTop = 0;
            markTile(ctx);
            if (ctx.dialog.open) {
                sizeToImage(ctx); // another origin, another height
            }
        }
        return true;
    }

    /** One tile per origin. Hidden when there is nothing to switch to. */
    function buildStrip(ctx) {
        var strip = ctx.dialog.querySelector('[data-origin-modal-strip]');
        if (!strip) {
            return;
        }
        strip.replaceChildren.apply(strip, ctx.origins.map(function (origin) {
            var tile = document.createElement('button');
            tile.type = 'button';
            tile.className = 'wc-ras-origin-modal__tile';
            tile.setAttribute('data-origin-modal-select', origin.slug);
            tile.textContent = origin.name || origin.slug;
            return tile;
        }));
        strip.hidden = ctx.origins.length < 2;
    }

    /** The tile of the origin on show, kept in view on a strip that scrolls sideways. */
    function markTile(ctx) {
        ctx.dialog.querySelectorAll('[data-origin-modal-select]').forEach(function (tile) {
            if (tile.getAttribute('data-origin-modal-select') !== ctx.slug) {
                tile.removeAttribute('aria-current');
                return;
            }
            tile.setAttribute('aria-current', 'true');
            if (ctx.dialog.open) {
                tile.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            }
        });
    }

    // ── Swipe ───────────────────────────────────────────────────

    function wireSwipe(ctx) {
        var startX = null;
        var startY = null;

        ctx.card.addEventListener('touchstart', function (e) {
            if (!e.touches || e.touches.length !== 1) {
                startX = null;
                return;
            }
            startX = e.touches[0].clientX;
            startY = e.touches[0].clientY;
        }, { passive: true });

        ctx.card.addEventListener('touchend', function (e) {
            if (startX === null) {
                return;
            }
            var touch = (e.changedTouches && e.changedTouches[0]) || null;
            if (!touch) {
                startX = null;
                return;
            }
            var dx = touch.clientX - startX;
            var dy = touch.clientY - startY;
            startX = null;
            startY = null;
            if (Math.abs(dx) < SWIPE_THRESHOLD) {
                return;
            }
            // Require mostly-horizontal gesture so vertical scroll wins
            // when the intent is scrolling the card.
            if (Math.abs(dx) < Math.abs(dy)) {
                return;
            }
            stepSelection(ctx, dx < 0 ? 1 : -1);
        }, { passive: true });
    }

    // ── Drag to close (phone) ───────────────────────────────────

    var DRAG_CLOSE_THRESHOLD = 90;

    /**
     * A downward drag anywhere on the sheet (handle or card) pulls it down
     * and closes it past the threshold. Only while the card body is at its
     * scroll top, and only for gestures that are more vertical than
     * horizontal, so scrolling and the origin swipe keep working.
     */
    function wireDragToClose(ctx) {
        var startX = null;
        var startY = null;
        var dy = 0;

        function start(e) {
            if (!e.touches || e.touches.length !== 1 || !ctx.dialog.matches(':modal') || ctx.body.scrollTop > 0) {
                startY = null;
                return;
            }
            startX = e.touches[0].clientX;
            startY = e.touches[0].clientY;
            dy = 0;
        }

        function move(e) {
            if (startY === null) {
                return;
            }
            var dx = e.touches[0].clientX - startX;
            var y = e.touches[0].clientY - startY;
            if (y <= 0 || Math.abs(dx) > y) {
                // Upward or sideways: not a pull-down.
                if (dy === 0) {
                    return;
                }
            }
            dy = Math.max(0, y);
            ctx.dialog.style.transition = 'none';
            ctx.dialog.style.transform = 'translateY(' + dy + 'px)';
        }

        function end() {
            if (startY === null) {
                return;
            }
            startY = null;
            ctx.dialog.style.transition = '';
            if (dy > DRAG_CLOSE_THRESHOLD) {
                ctx.dialog.close();
            } else {
                ctx.dialog.style.transform = '';
            }
            dy = 0;
        }

        [ctx.dialog.querySelector('[data-origin-modal-handle]'), ctx.card].forEach(function (el) {
            if (!el) {
                return;
            }
            el.addEventListener('touchstart', start, { passive: true });
            el.addEventListener('touchmove', move, { passive: true });
            el.addEventListener('touchend', end, { passive: true });
            el.addEventListener('touchcancel', end, { passive: true });
        });
    }
