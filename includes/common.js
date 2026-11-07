// function convert_data_to_upper(x) {
//     x.value = x.value.toUpperCase();
// }
function convert_data_to_lower(x) {
    x.value = x.value.toLowerCase();
}

function check_numeric(x) {
    var str = "0123456789";
    i = 0;
    number_of_decimal_point = 0;
    while (i < x.value.length) {
        //alert(x.value);
        if (str.indexOf(x.value.charAt(i)) == -1) {
            x.value = x.value.substring(0, i);
            return false;
        }
        if (".".indexOf(x.value.charAt(i)) != -1) {
            number_of_decimal_point++;
            if (number_of_decimal_point > 1) {
                x.value = x.value.substring(0, i);
                return false;
            }
        }
        i++;
    }
}

function multi_ph_no(x) {
    var str = "0123456789";
    var i = 0;
    var number_of_decimal_point = 0;
    while (i < x.value.length) {
        //alert(x.value);
        if (str.indexOf(x.value.charAt(i)) == -1) {
            x.value = x.value.substring(0, i);
            return false;
        }
        if (".".indexOf(x.value.charAt(i)) != -1) {
            number_of_decimal_point++;
            if (number_of_decimal_point > 1) {
                x.value = x.value.substring(0, i);
                return false;
            }
        }
        i++;
    }
}

function check_decimal(x) {
    var str = "0123456789.";
    i = 0;
    number_of_decimal_point = 0;
    while (i < x.value.length) {
        //alert(x.value);
        if (str.indexOf(x.value.charAt(i)) == -1) {
            x.value = x.value.substring(0, i);
            return false;
        }
        if (".".indexOf(x.value.charAt(i)) != -1) {
            number_of_decimal_point++;
            if (number_of_decimal_point > 1) {
                x.value = x.value.substring(0, i);
                return false;
            }
        }
        i++;
    }

}

function save_update_confirm(x){
    if (confirm("Are you sure you want to save/update this record?")) {
        return true;
    }
    return false;
}

function convert_data_to_upper(el) {
    const start = el.selectionStart;
    const end = el.selectionEnd;
    el.value = el.value.toUpperCase();
    el.setSelectionRange(start, end);
}

// Auto-flip dropdown menus upward when there isn't enough room below
document.addEventListener('show.bs.dropdown', function (e) {
    const toggle = e.target;
    const menu = toggle.nextElementSibling || toggle.parentElement.querySelector('.dropdown-menu');
    if (!menu) return;

    const dropdownParent = toggle.closest('.dropdown');
    const toggleRect = toggle.getBoundingClientRect();
    const menuHeight = menu.offsetHeight || 150; // fallback estimate before it's visible
    const spaceBelow = window.innerHeight - toggleRect.bottom;
    const spaceAbove = toggleRect.top;

    if (spaceBelow < menuHeight && spaceAbove > menuHeight) {
        dropdownParent.classList.add('dropup');
    } else {
        dropdownParent.classList.remove('dropup');
    }
});

// Tab-order skip for readonly/disabled fields inside dynamic entry tables (challan/work
// order details, etc.). Attach with: enableTabSkipReadonly('#challanDetailsTable') --
// pass any container selector whose inputs/selects/textareas should skip read-only or
// disabled fields when the user presses Tab / Shift+Tab, landing on the next writable one.
function enableTabSkipReadonly(containerSelector) {
    function isSkippable(el) {
        if (!el) return true;
        if (el.disabled || el.readOnly) return true;
        if (el.type === 'hidden') return true;
        if (el.tabIndex === -1) return true;
        return false;
    }

    document.addEventListener('keydown', function(e) {
        if (e.key !== 'Tab') return;

        var container = e.target.closest(containerSelector);
        if (!container) return;

        var focusable = Array.prototype.slice.call(
            container.querySelectorAll('input, select, textarea, button')
        ).filter(function(el) {
            return el.offsetParent !== null; // visible
        });

        var currentIndex = focusable.indexOf(e.target);
        if (currentIndex === -1) return;

        var step = e.shiftKey ? -1 : 1;
        var nextIndex = currentIndex + step;

        while (nextIndex >= 0 && nextIndex < focusable.length && isSkippable(focusable[nextIndex])) {
            nextIndex += step;
        }

        if (nextIndex >= 0 && nextIndex < focusable.length) {
            e.preventDefault();
            focusable[nextIndex].focus();
        }
        // If nextIndex runs off either end, let the browser handle default Tab
        // behavior (moves focus outside the container as normal).
    });
}

// Drag-to-reorder rows via a "#" row-number column, for any dynamic entry table (challan
// details, work order details, etc.). Native HTML5 drag events; dragging only starts from
// the row-number cell (mousedown gating below) but the whole row is the drop target.
//
// Usage: enableRowDragReorder({
//     tbodySelector: '#dynamicRows',
//     rowSelector: '.dynamic-row',
//     rowNumberSelector: '.row-number',
//     onReorder: function() { updateRowNumbers(); updateTotals(); }
// });
//
// Existing rows must already have draggable="true" on the <tr> (or call
// makeRowsDraggable() from onReorder / after adding a row, see below).
function enableRowDragReorder(options) {
    var tbodySelector = options.tbodySelector;
    var rowSelector = options.rowSelector;
    var rowNumberSelector = options.rowNumberSelector || '.row-number';
    var onReorder = options.onReorder || function() {};
    var draggedRow = null;

    var $tbody = $(tbodySelector);

    $tbody.on('mousedown', rowNumberSelector, function() {
        $(this).closest(rowSelector).attr('draggable', 'true');
    }).on('mousedown', 'td:not(' + rowNumberSelector + ')', function() {
        // Prevent starting a drag when the user is just interacting with a field
        $(this).closest(rowSelector).attr('draggable', 'false');
    });

    $(document).on('dragstart', tbodySelector + ' ' + rowSelector, function(e) {
        draggedRow = this;
        $(this).addClass('dragging');
        e.originalEvent.dataTransfer.effectAllowed = 'move';
        e.originalEvent.dataTransfer.setData('text/plain', '');
    });

    $(document).on('dragend', tbodySelector + ' ' + rowSelector, function() {
        $(this).removeClass('dragging');
        $(tbodySelector + ' ' + rowSelector).removeClass('drag-over-top drag-over-bottom').attr('draggable', 'true');
        draggedRow = null;
    });

    $(document).on('dragover', tbodySelector + ' ' + rowSelector, function(e) {
        if (!draggedRow || this === draggedRow) return;
        e.preventDefault();
        e.originalEvent.dataTransfer.dropEffect = 'move';

        var rect = this.getBoundingClientRect();
        var isAfter = (e.originalEvent.clientY - rect.top) > (rect.height / 2);
        $(this).removeClass('drag-over-top drag-over-bottom');
        $(this).addClass(isAfter ? 'drag-over-bottom' : 'drag-over-top');
    });

    $(document).on('dragleave', tbodySelector + ' ' + rowSelector, function() {
        $(this).removeClass('drag-over-top drag-over-bottom');
    });

    $(document).on('drop', tbodySelector + ' ' + rowSelector, function(e) {
        if (!draggedRow || this === draggedRow) return;
        e.preventDefault();

        var rect = this.getBoundingClientRect();
        var isAfter = (e.originalEvent.clientY - rect.top) > (rect.height / 2);
        $(this).removeClass('drag-over-top drag-over-bottom');

        if (isAfter) {
            $(draggedRow).insertAfter(this);
        } else {
            $(draggedRow).insertBefore(this);
        }

        onReorder();
    });

    // Newly added rows (via "Add Row" etc.) need draggable="true" set explicitly, since
    // they're usually cloned/built without it. Call this after appending a new row.
    window.makeRowDraggable = function(row) {
        $(row).attr('draggable', 'true');
    };
}