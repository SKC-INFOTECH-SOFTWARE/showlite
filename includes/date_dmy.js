/**
 * Shows every <input type="date"> as dd/mm/yyyy on all devices, whatever the browser / OS locale is.
 *
 * How: the real date input stays in the page (same name, id, classes, required, "yyyy-mm-dd" value, so PHP, SQL,
 * AJAX and $('#x').val() all work as before) but is hidden visually. A text box that looks the same is put in
 * front of it and shows the date as dd/mm/yyyy. Clicking that box opens the browser's own calendar
 * (input.showPicker()); the date can only be picked there, not typed.
 *
 * The visible box is NOT marked readonly while the date can be changed: many pages style every input[readonly]
 * grey (it would look locked). Typing is blocked by the key / beforeinput handlers instead. Only a date that
 * really is read-only / disabled on the page gets the readonly attribute (and so the page's read-only look).
 *
 * Loaded once from plugins/footer_links.php, so every page that has a date input gets it.
 * Browsers without showPicker() are left alone (they keep the normal date input).
 */
(function () {
    'use strict';

    if (!('showPicker' in HTMLInputElement.prototype)) return;

    var DONE = '__dmyDone';
    var valueDesc = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

    // Hide the real input without taking it out of the page (it must stay focusable so the browser can show
    // its "please fill this field" message and so showPicker() has an anchor).
    var style = document.createElement('style');
    style.textContent =
        'input.dmy-native{position:absolute!important;width:1px!important;height:1px!important;margin:0!important;' +
        'padding:0!important;border:0!important;opacity:0!important;pointer-events:none!important;}' +
        'input.dmy-display{cursor:pointer;caret-color:transparent;}' +
        'input.dmy-display.dmy-locked{cursor:default;}';
    document.head.appendChild(style);

    /** "2026-11-13" -> "13/11/2026" ('' for an empty or invalid value). */
    function format(v) {
        var m = /^(\d{4,})-(\d{2})-(\d{2})$/.exec(v || '');
        return m ? m[3] + '/' + m[2] + '/' + m[1] : '';
    }

    function enhance(el) {
        if (el[DONE] || el.type !== 'date') return;
        el[DONE] = true;

        var disp = document.createElement('input');
        disp.type = 'text';
        disp.className = el.className + ' dmy-display';
        disp.setAttribute('style', el.getAttribute('style') || '');
        disp.placeholder = 'dd/mm/yyyy';
        disp.autocomplete = 'off';
        disp.setAttribute('inputmode', 'none'); // no on-screen keyboard on phones
        disp.spellcheck = false;
        if (el.title) disp.title = el.title;
        el.parentNode.insertBefore(disp, el);

        function value() { return valueDesc.get.call(el); }

        function sync() {
            disp.value = format(value());
            // mirror the state the page puts on the real input
            disp.required = el.required;
            disp.disabled = el.disabled;
            var locked = el.readOnly || el.disabled;
            disp.classList.toggle('dmy-locked', locked);
            // readonly only when the page's date is read-only; otherwise the box looks like any other input
            if (locked) disp.setAttribute('readonly', 'readonly'); else disp.removeAttribute('readonly');
            // hidden / shown by the page
            disp.hidden = el.hidden;
            disp.style.display = el.style.display;
            disp.classList.toggle('d-none', el.classList.contains('d-none'));
        }

        // a script doing $('#x').val('2026-01-31') / el.value = ... also refreshes the display
        Object.defineProperty(el, 'value', {
            configurable: true,
            get: function () { return valueDesc.get.call(el); },
            set: function (v) { valueDesc.set.call(el, v); disp.value = format(value()); }
        });

        function open() {
            if (el.readOnly || el.disabled) return;
            try { el.showPicker(); } catch (e) { el.focus(); el.click(); }
        }

        disp.addEventListener('click', open);
        disp.addEventListener('keydown', function (e) {
            if (el.readOnly || el.disabled) return;          // a locked date behaves like any read-only box
            if (e.ctrlKey || e.metaKey || e.altKey) return;  // browser shortcuts (F5, Ctrl+C, Ctrl+P ...) are left alone
            var k = e.key;
            if (k === 'Enter' || k === ' ' || k === 'ArrowDown') {
                e.preventDefault();
                open();
            } else if (k === 'Delete' || k === 'Backspace') {
                e.preventDefault();
                if (!el.required && value() !== '') {
                    el.value = ''; // clear with the keyboard, same as the calendar's Clear button
                    el.dispatchEvent(new Event('change', { bubbles: true }));
                }
            } else if (k.length === 1) {
                e.preventDefault(); // a typed character: the date is picked in the calendar, never typed
            }
        });
        // nothing can change the text except the calendar: typing, paste, drop, IME, autocorrect ...
        ['beforeinput', 'paste', 'cut', 'drop'].forEach(function (n) {
            disp.addEventListener(n, function (e) { e.preventDefault(); });
        });
        // safety net for any input path that cannot be cancelled: put the real date back
        disp.addEventListener('input', function () { disp.value = format(value()); });
        // when a date is picked, and when the form is reset / the page is restored from the back button
        el.addEventListener('change', sync);
        el.addEventListener('input', sync);
        if (el.form) el.form.addEventListener('reset', function () { setTimeout(sync, 0); });
        window.addEventListener('pageshow', sync);

        // <label for="id"> should open the calendar too
        if (el.id) {
            document.querySelectorAll('label[for="' + el.id + '"]').forEach(function (l) {
                l.addEventListener('click', function (e) { e.preventDefault(); open(); });
            });
        }

        // the page switching the input to readonly / disabled / required / hidden later on
        new MutationObserver(sync).observe(el, { attributes: true, attributeFilter: ['readonly', 'disabled', 'required', 'hidden', 'class', 'style'] });

        el.classList.add('dmy-native');
        el.tabIndex = -1;
        el.setAttribute('aria-hidden', 'true');
        sync();
    }

    function scan(root) {
        if (root.nodeType !== 1 && root.nodeType !== 9) return;
        if (root.matches && root.matches('input[type="date"]')) enhance(root);
        if (root.querySelectorAll) root.querySelectorAll('input[type="date"]').forEach(enhance);
    }

    function start() {
        scan(document);
        // date inputs a page adds later (rows added by script, modals, ...)
        new MutationObserver(function (list) {
            list.forEach(function (m) { m.addedNodes.forEach(scan); });
        }).observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
