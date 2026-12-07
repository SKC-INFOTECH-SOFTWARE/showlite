/**
 * Limits the Challan Date input on the challan entry and details pages:
 *   - min = the date of the linked work order (the selected Work Order No), or - on the Scrap pages, which have
 *     no work order row - the typed WO date;
 *   - no upper limit: a future date is allowed (owner's rule, 2026-12-07).
 * The minimum follows the Work Order selection, so it is worked out again before the date is used. The same rule is
 * enforced on the server when the challan is saved (config/challan_date_rules.php).
 *
 * Loaded after plugins/footer_links.php; does nothing on pages without a challan_date input.
 */
(function () {
    'use strict';

    var dateInput = document.querySelector('input[type="date"][name="challan_date"]');
    if (!dateInput) return;

    function dmy(v) {
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v || '');
        return m ? m[3] + '/' + m[2] + '/' + m[1] : '';
    }

    // The work order date that applies right now ('' when there is none).
    function lowerLimit() {
        var wo = document.getElementById('work_order_id');
        if (wo) {
            var opt = wo.options[wo.selectedIndex];
            var d = opt ? (opt.getAttribute('data-date') || '') : '';
            return /^\d{4}-\d{2}-\d{2}$/.test(d) ? d : '';
        }
        var manual = document.getElementById('manual_wo_date'); // Scrap: typed WO date
        return manual && /^\d{4}-\d{2}-\d{2}$/.test(manual.value) ? manual.value : '';
    }

    function apply() {
        var min = lowerLimit();
        if (min) dateInput.setAttribute('min', min); else dateInput.removeAttribute('min');

        // a clear message instead of the browser's own wording (which follows the device date format)
        var v = dateInput.value;
        var msg = '';
        if (v && min && v < min) msg = 'Challan date cannot be before the work order date (' + dmy(min) + ').';
        dateInput.setCustomValidity(msg);
    }
    // used by includes/form_invalid_fields.js to bring the limit up to date before it checks the form
    window.challanDateLimitApply = apply;

    // Work Order No / typed WO date / the date itself changing
    ['work_order_id', 'manual_wo_date'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) ['change', 'input'].forEach(function (ev) { el.addEventListener(ev, apply); });
    });
    ['change', 'input'].forEach(function (ev) { dateInput.addEventListener(ev, apply); });
    // Select2 / page scripts fire jQuery change events, which plain listeners above do not receive
    if (window.jQuery) window.jQuery(document).on('change', '#work_order_id, #manual_wo_date', apply);

    // The page fills the Work Order list by script after Client / Site change, sometimes without a change event:
    // work the limit out again whenever the user is about to use the date or submit the form.
    ['mousedown', 'keydown', 'focusin', 'touchstart'].forEach(function (ev) {
        document.addEventListener(ev, apply, true);
    });
    if (dateInput.form) dateInput.form.addEventListener('submit', apply, true);

    apply();
})();
