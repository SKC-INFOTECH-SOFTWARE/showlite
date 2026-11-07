<?php
include "./config/db.php";
include "./config/session.php";
include "./config/globals.php";

header('Content-Type: application/json');

if (!isset($_POST['action'])) {
    echo json_encode(['status' => 'error', 'message' => 'No action specified']);
    exit();
}

// Insert or Update
if ($_POST['action'] == 'submit') {
    $bill_header_id = isset($_POST['bill_header_id']) ? (int)$_POST['bill_header_id'] : 0;
    $bill_header = htmlspecialchars(trim($_POST['bill_header']));
    $description = htmlspecialchars(trim($_POST['description']));

    // Duplicate bill header check
    if ($bill_header !== '') {
        $dupSql = "SELECT bill_header_id FROM bill_header_master WHERE bill_header = ? AND bill_header_id != ?";
        $dupStmt = $conn->prepare($dupSql);
        $dupStmt->bind_param("si", $bill_header, $bill_header_id);
        $dupStmt->execute();
        $dupResult = $dupStmt->get_result();
        if ($dupResult->num_rows > 0) {
            echo json_encode(['status' => 'error', 'message' => 'This bill header already exists']);
            exit();
        }
    }

    if ($bill_header_id > 0) {
        $sql = "UPDATE bill_header_master SET bill_header=?, description=? WHERE bill_header_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssi", $bill_header, $description, $bill_header_id);
    } else {
        $sql = "INSERT INTO bill_header_master (bill_header, description) VALUES (?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $bill_header, $description);
    }

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => $bill_header_id > 0 ? 'Bill header updated successfully' : 'Bill header added successfully']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Error: ' . $stmt->error]);
    }
    exit();
}

// Fetch bill header data
if ($_POST['action'] == 'fetch') {
    $bill_header_id = (int)$_POST['bill_header_id'];
    $sql = "SELECT * FROM bill_header_master WHERE bill_header_id=?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $bill_header_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        echo json_encode(['status' => 'success', 'data' => $row]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Bill header not found']);
    }
    exit();
}

// Delete bill header
if ($_POST['action'] == 'delete') {
    $bill_header_id = (int)$_POST['bill_header_id'];

    // Referential integrity check - block delete if bill header is used elsewhere
    $dependent_tables = [
        'bill_entries' => 'bill entries',
        'work_orders'  => 'work orders',
    ];

    foreach ($dependent_tables as $table => $label) {
        $checkSql = "SELECT COUNT(*) AS cnt FROM {$table} WHERE bill_header_id = ?";
        $checkStmt = $conn->prepare($checkSql);
        $checkStmt->bind_param("i", $bill_header_id);
        $checkStmt->execute();
        $checkRow = $checkStmt->get_result()->fetch_assoc();
        if ($checkRow['cnt'] > 0) {
            echo json_encode([
                'status' => 'error',
                'message' => "This bill header cannot be deleted because it is linked to existing {$label}. Remove or reassign those records first."
            ]);
            exit();
        }
    }

    $sql = "DELETE FROM bill_header_master WHERE bill_header_id=?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $bill_header_id);

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Bill header deleted successfully']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Error deleting bill header: ' . $stmt->error]);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action']);