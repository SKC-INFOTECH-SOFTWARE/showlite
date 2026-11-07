<?php
include "./config/db.php";
include "./config/session.php";

header('Content-Type: application/json');

if (isset($_GET['billing_terms_id'], $_GET['workorder_id'])) {
    $billing_terms_id = (int)$_GET['billing_terms_id'];
    $workorder_id = (int)$_GET['workorder_id'];

    if ($billing_terms_id <= 0 || $workorder_id <= 0) {
        echo json_encode(['error' => 'Invalid input']);
        exit;
    }

    $stmt = $conn->prepare("SELECT billing_term, description FROM billing_terms_master WHERE billing_terms_id = ?");
    $stmt->bind_param("i", $billing_terms_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc() ?: ['billing_term' => null, 'description' => null];
    $stmt->close();

    $stmt1 = $conn->prepare("SELECT wo_value_percentage FROM work_order_billing_terms WHERE work_order_id = ? AND billing_terms_id = ?");
    $stmt1->bind_param("ii", $workorder_id, $billing_terms_id);
    $stmt1->execute();
    $result1 = $stmt1->get_result();
    $row1 = $result1->fetch_assoc() ?: ['wo_value_percentage' => null];
    $stmt1->close();

    $conn->close();

    echo json_encode([
        'billing_term' => $row['billing_term'],
        'billing_term_description' => $row['description'] ?: $row['billing_term'],
        'wo_value_percentage' => $row1['wo_value_percentage']
    ]);
    exit;
}

echo json_encode(['']);