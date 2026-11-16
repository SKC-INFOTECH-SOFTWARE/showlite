<?php
include "./config/db.php";
include "./config/session.php";
include "./config/bill_draft.php";

header('Content-Type: application/json');

// Only these header fields are ever staged; anything else is rejected so this endpoint
// can't be used to write arbitrary session keys.
$allowed_fields = [
    'bill_no', 'bill_date', 'client_id', 'site_id', 'work_order_id', 'bill_header_id',
    'note_line_1', 'note_line_2', 'note_line_3',
    'advance_description', 'advance_amount',
];

$field = $_POST['field'] ?? '';
$value = $_POST['value'] ?? '';

if (!in_array($field, $allowed_fields, true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid field.']);
    exit;
}

// A brand-new draft is started the moment a work_order_id first arrives (that's what the
// previous-qty / already-used-challan lookups are scoped by). Changing work_order_id later
// resets the draft, since summary rows staged against the old work order no longer apply.
if ($field === 'work_order_id') {
    bill_draft_get_or_start((int)$value);
}

if (!bill_draft_get()) {
    // No work order selected yet: nothing to stage against. Not an error, just a no-op.
    echo json_encode(['success' => true, 'staged' => false]);
    exit;
}

bill_draft_set_header_field($field, $value);

echo json_encode(['success' => true, 'staged' => true]);
