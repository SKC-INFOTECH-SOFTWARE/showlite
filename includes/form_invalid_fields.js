/**
 * Shows clearly WHICH field stops a form from being saved (challan and bill entry / details pages).
 *
 * The browser's own check (form.reportValidity()) only shows a small bubble on the first wrong field; it is easy
 * to miss, and on a Select2 dropdown or after the page scrolled it is not seen at all, so the Save button seemed to
 * do nothing. formReportInvalid(form) is used instead:
 *   - every wrong field gets a red border and a short message under it ("Challan Date: cannot be before 06/12/2026");
 *   - a popup lists all of them; on closing it the page scrolls to the first one;
 *   - the red mark goes away as soon as the field is corrected.
 * A filled-in date is also checked as soon as something on the form changes (e.g. a Work Order is chosen after the
 * date was typed), so a date that became wrong is marked straight away, not only on Save.
 *
 * Returns true when the form is valid (same as reportValidity()).
 */
(function () {
    'use strict';

    // one-time styles: red border also on the visible Select2 box, and the message under the field
    var css = '.fif-invalid, .fif-invalid + .select2-container .select2-selection { border-color: #dc3545 !important; box-shadow: 0 0 0 .15rem rgba(220,53,69,.25) !important; }' +
              '.fif-msg { color: #dc3545; font-size: 12px; line-height: 1.3; margin-top: 2px; text-align: left; white-space: normal; }';
    var st = document.createElement('style');
    st.appendChild(document.createTextNode(css));
    document.head.appendChild(st);

    function dmy(v) {
        var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(v || '');
        return m ? m[3] + '/' + m[2] + '/' + m[1] : v;
    }

    // Field name as the user sees it: the label cell left of the input, a <label for>, else placeholder / name.
    function clean(t) { return (t || '').replace(/\*/g, '').replace(/\s+/g, ' ').trim(); }

    function fieldLabel(el) {
        var td = el.closest('td');
        var prev = td && td.previousElementSibling;
        // header form: <td class="label-cell">Challan Date *</td><td><input></td>
        if (prev && /label/.test(prev.className)) return clean(prev.textContent);
        if (el.id) {
            var lab = document.querySelector('label[for="' + el.id + '"]');
            if (lab) return clean(lab.textContent);
        }
        // item rows of a table with a header: "WINDOW NO (row 1)"
        if (td && td.parentNode.parentNode.tagName === 'TBODY') {
            var table = td.closest('table');
            var idx = Array.prototype.indexOf.call(td.parentNode.children, td);
            var hr = table && table.tHead ? table.tHead.rows[table.tHead.rows.length - 1] : null;
            if (hr && hr.cells.length === td.parentNode.children.length && hr.cells[idx]) {
                var h = clean(hr.cells[idx].textContent);
                if (h) return h + ' (row ' + (Array.prototype.indexOf.call(td.parentNode.parentNode.rows, td.parentNode) + 1) + ')';
            }
        }
        // other two-column layouts: the text cell left of the input
        if (prev && prev.tagName === 'TD' && !prev.querySelector('input,select,textarea')) {
            var t = clean(prev.textContent);
            if (t && !/^\d+$/.test(t)) return t;
        }
        return el.getAttribute('placeholder') || (el.name || 'Field').replace(/\[\]$/, '').replace(/_/g, ' ');
    }

    // Short reason; dates in dd/mm/yyyy instead of the browser's own wording.
    function fieldReason(el) {
        var v = el.validity;
        if (v.customError && el.validationMessage) return el.validationMessage;
        if (v.valueMissing) return el.tagName === 'SELECT' ? 'please select a value' : 'please fill this in';
        if (el.type === 'date') {
            if (v.badInput) return 'not a valid date';
            if (v.rangeUnderflow) return 'cannot be before ' + dmy(el.min);
            if (v.rangeOverflow) return 'cannot be after ' + dmy(el.max);
        }
        return el.validationMessage || 'please correct this value';
    }

    function anchorOf(el) {
        // after the Select2 box when the select is replaced by one
        var n = el.nextElementSibling;
        return (n && n.classList && n.classList.contains('select2-container')) ? n : el;
    }

    function clearMark(el) {
        el.classList.remove('fif-invalid');
        var a = anchorOf(el), n = a.nextElementSibling;
        if (n && n.classList && n.classList.contains('fif-msg')) n.parentNode.removeChild(n);
    }

    function mark(el, text) {
        el.classList.add('fif-invalid');
        var a = anchorOf(el), n = a.nextElementSibling;
        if (!(n && n.classList && n.classList.contains('fif-msg'))) {
            n = document.createElement('div');
            n.className = 'fif-msg';
            a.parentNode.insertBefore(n, a.nextSibling);
        }
        n.textContent = text;
    }

    function invalidFields(form) {
        var out = [];
        Array.prototype.forEach.call(form.elements, function (el) {
            if (el.willValidate && !el.checkValidity()) out.push(el);
        });
        return out;
    }

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
    }

    function goTo(el) {
        var a = anchorOf(el);
        a.scrollIntoView({ behavior: 'smooth', block: 'center' });
        setTimeout(function () { try { el.focus({ preventScroll: true }); } catch (e) {} }, 300);
    }

    window.formReportInvalid = function (form) {
        if (!form) return true;
        // let page scripts that set limits on focus / mousedown (challan_date_limit.js) bring them up to date first
        if (typeof window.challanDateLimitApply === 'function') window.challanDateLimitApply();
        var bad = invalidFields(form);
        Array.prototype.forEach.call(form.querySelectorAll('.fif-invalid'), function (el) {
            if (bad.indexOf(el) === -1) clearMark(el);
        });
        if (!bad.length) return true;

        var items = bad.map(function (el) {
            var reason = fieldReason(el), label = fieldLabel(el);
            mark(el, reason);
            return '<li><b>' + esc(label) + '</b>: ' + esc(reason) + '</li>';
        });

        if (window.Swal && typeof window.Swal.fire === 'function') {
            window.Swal.fire({
                icon: 'warning',
                title: bad.length === 1 ? 'Please correct this field' : 'Please correct these ' + bad.length + ' fields',
                html: '<ul style="text-align:left; margin:0; padding-left:20px;">' + items.slice(0, 10).join('') +
                      (items.length > 10 ? '<li>... and ' + (items.length - 10) + ' more (marked in red)</li>' : '') + '</ul>',
                confirmButtonText: 'OK'
            }).then(function () { goTo(bad[0]); });
        } else {
            goTo(bad[0]);
            form.reportValidity();
        }
        return false;
    };

    // Live re-check: clear a mark once fixed; mark a filled-in date that became wrong (e.g. Work Order chosen later).
    function recheck(e) {
        var target = e && e.target;
        setTimeout(function () {   // after the page's own handlers have updated min / max
            if (typeof window.challanDateLimitApply === 'function') window.challanDateLimitApply();
            Array.prototype.forEach.call(document.querySelectorAll('form'), function (form) {
                Array.prototype.forEach.call(form.elements, function (el) {
                    if (!el.willValidate) return;
                    var marked = el.classList.contains('fif-invalid');
                    var liveDate = el.type === 'date' && el.value !== '';
                    if (!marked && !liveDate) return;
                    if (el.checkValidity()) { if (marked) clearMark(el); }
                    else if (marked || liveDate) mark(el, fieldReason(el));
                });
            });
        }, 0);
    }
    if (window.jQuery) {
        // jQuery-triggered changes (Select2, page scripts) do not reach plain addEventListener handlers
        window.jQuery(document).on('change input', 'input, select, textarea', recheck);
    } else {
        ['change', 'input'].forEach(function (ev) { document.addEventListener(ev, recheck, true); });
    }
})();
