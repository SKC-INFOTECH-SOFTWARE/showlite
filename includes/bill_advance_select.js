// Advance description box of a W.O. bill: pick a wording from the Billing Advance Master, or type any text.
// Needs jQuery + Select2 (plugins/footer_links.php). The value is the wording itself, never an id.
// onChange(value) is called with the new text ('' when cleared).
function initAdvanceSelect($select, onChange) {
    if (!$select.length || !$.fn.select2) return;
    $select.select2({
        tags: true,                      // free text: whatever is typed can be used as it is
        width: '100%',
        placeholder: $select.data('placeholder') || '',
        allowClear: true,
        maximumInputLength: 255,         // same limit the server enforces
        createTag: function (params) {
            var term = $.trim(params.term).replace(/\s+/g, ' ');
            if (term === '') return null;
            return { id: term, text: term, newTag: true };
        },
        // the typed text is offered AFTER the master wordings that match it, so Enter picks a matching wording
        insertTag: function (data, tag) { data.push(tag); },
        templateResult: function (item) {
            if (item.loading) return item.text;
            return item.newTag ? $('<span>').text('Use “' + item.text + '”') : item.text;
        },
        language: {
            noResults: function () { return 'Type to enter your own description'; }
        }
    });
    $select.on('change', function () {
        if (onChange) onChange($(this).val() || '');
    });
}
