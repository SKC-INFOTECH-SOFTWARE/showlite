<?php
include "./config/db.php";
include "./config/session.php";

header('Content-Type: application/json');

if (isset($_POST['site_id'], $_POST['client_id'])) {
    $site_id = (int)$_POST['site_id'];
    $client_id = (int)$_POST['client_id'];

    $stmt = $conn->prepare("SELECT work_order_id, work_order_no, work_order_date, bill_header_id FROM work_orders WHERE site_id = ? AND client_id = ?");
    $stmt->bind_param("ii", $site_id, $client_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $work_orders = [];
    while ($row = $result->fetch_assoc()) {
        $work_orders[] = [
            'work_order_id' => $row['work_order_id'],
            'work_order_no' => $row['work_order_no'],
            'work_order_date' => $row['work_order_date'],
            'bill_header_id' => $row['bill_header_id']
        ];
    }

    $stmt->close();
    $conn->close();
    echo json_encode($work_orders);
    exit;
}

if (isset($_GET['work_order_id'])) {
    $work_order_id = (int)$_GET['work_order_id'];
    $stmt = $conn->prepare("SELECT bh.bill_header_id, bh.bill_header FROM work_orders wo LEFT JOIN bill_header_master bh ON wo.bill_header_id = bh.bill_header_id WHERE wo.work_order_id = ?");
    $stmt->bind_param("i", $work_order_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc() ?: ['bill_header_id' => null, 'bill_header' => null];

    $stmt->close();
    $conn->close();
    echo json_encode([
        'bill_header_id' => $row['bill_header_id'],
        'bill_header' => $row['bill_header']
    ]);
    exit;
}

echo json_encode([]);