<?php
include "./config/db.php";
include "./config/session.php";
include "./config/challan_functions.php";

if (isset($_POST['work_order_id'])) {
    $work_order_id  = (int)$_POST['work_order_id'];
    $challan_for_id = isset($_POST['challan_for_id']) ? (int)$_POST['challan_for_id'] : 0;

    $stmt = $conn->prepare("
        SELECT
            wod.work_order_detail_id,
            wod.window_no,
            wod.width,
            wod.height,
            wod.location,
            wod.description,
            wod.quantity AS order_qty,
            wod.area_sft,
            wod.unit_rate,
            wod.frame,
            wod.shutter,
            wod.frame_shutter,
            wod.total_frame_shutter_qty,
            wod.is_active,
            wod.frame_pending,
            wod.shutter_pending,
            wod.glass_pending,
            wod.erection_pending,
            wod.glassfixing_pending,
            wod.completion_pending,
            wod.frame_dispatched,
            wod.shutter_dispatched,
            wod.glass_dispatched,
            wod.erection_dispatched,
            wod.glassfixing_dispatched,
            wod.completion_dispatched
        FROM work_order_details wod
        WHERE wod.work_order_id = ?
        AND wod.is_active = 1
        AND wod.row_type = 'ITEM'
        ORDER BY wod.display_order, wod.work_order_detail_id
    ");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $result = $stmt->get_result();

    // Only apply the upstream-dispatch dependency caps (erection/glass-fixing gating
    // Completion, etc.) for stages this work order actually has a billing term for --
    // see get_pending_for_challan() in config/challan_functions.php.
    $active_stages = $work_order_id ? get_active_challan_stages($conn, $work_order_id) : [];

    $details = [];
    while ($row = $result->fetch_assoc()) {
        $pending_qty = $challan_for_id ? get_pending_for_challan($row, $challan_for_id, $active_stages) : (float)$row['order_qty'];

        // Display-only: for Completion (33), show the raw "ordered - completed so far"
        // (work_order_details.completion_pending) rather than the upstream-dependency-capped
        // value get_pending_for_challan() returns. Validation (pending_qty above) is untouched --
        // This Challan qty still can't exceed the real capped amount.
        $display_pending_qty = $challan_for_id === 33 ? (float)$row['completion_pending'] : $pending_qty;

        $details[] = [
            'work_order_detail_id'   => $row['work_order_detail_id'],
            'window_no'               => $row['window_no'],
            'width'                   => $row['width'],
            'height'                  => $row['height'],
            'location'                => $row['location'],
            'description'             => $row['description'],
            'order_qty'               => $row['order_qty'],
            'pending_qty'             => $pending_qty,
            'display_pending_qty'     => $display_pending_qty,
            'frame_pending'           => (float)$row['frame_pending'],
            'shutter_pending'         => (float)$row['shutter_pending'],
            'area_sft'                => $row['area_sft'],
            'unit_rate'               => $row['unit_rate'],
            'frame'                   => $row['frame'],
            'shutter'                 => $row['shutter'],
            'frame_shutter'           => $row['frame_shutter'],
            'total_frame_shutter_qty' => $row['total_frame_shutter_qty'],
            'is_active'               => $row['is_active'],
        ];
    }
    $stmt->close();

    header('Content-Type: application/json');
    echo json_encode($details);
} else {
    header('Content-Type: application/json');
    echo json_encode([]);
}