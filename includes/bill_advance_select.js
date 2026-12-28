// Advance description box of a W.O. bill: a plain text box (any text, fully editable) with a suggestion list.
// The suggestions are the wordings already used on earlier bills of the same client + site + work order
// (get_previous_bill_advances.php, most recent first), then the Billing Advance Master wordings, each once.
// Markup comes from bill_advance_input_html() in config/bill_advance.php. Needs jQuery.
//
//   scopeFn()        returns { client_id, site_id, work_order_id, exclude_bill_entry_id } for the lookup
//   onChange(value)  called with the text whenever it changes (optional)
//
// Returns a function that reloads the suggestions (call it when the client / site / work order changes).
function initAdvanceInput($input, scopeFn, onChange) {
    var $list = $('#' + $input.attr('list'));
    if (!$input.length || !$list.length) return function () {};

    var master = [];
    try { master = JSON.parse($list.attr('data-master') || '[]') || []; } catch (e) { master = []; }

    var norm = function (s) { return $.trim(String(s == null ? '' : s)).replace(/\s+/g, ' '); };

    function fill(previous) {
        var seen = {}, items = [];
        (previous || []).concat(master).forEach(function (t) {
            t = norm(t);
            if (t !== '' && !seen[t]) { seen[t] = true; items.push(t); }
        });
        $list.empty();
        items.forEach(function (t) { $list.append($('<option>').attr('value', t)); });
    }

    var seq = 0;
    function refresh() {
        var scope = scopeFn ? scopeFn() : {};
        var mine = ++seq;
        if (!scope || !scope.client_id || !scope.site_id || !scope.work_order_id) {
            fill([]);
            return;
        }
        $.getJSON('get_previous_bill_advances.php', scope).done(function (res) {
            if (mine !== seq) return; // a newer lookup already replaced this one
            fill(res && res.success ? res.options : []);
        }).fail(function () {
            if (mine === seq) fill([]);
        });
    }

    if (onChange) {
        $input.on('input', function () { onChange($(this).val() || ''); });
    }
    // Collapse extra spaces when leaving the box (the server does the same on save).
    $input.on('blur', function () {
        var v = norm($(this).val());
        if (v !== $(this).val()) $(this).val(v).trigger('input');
    });

    refresh();
    return refresh;
}
