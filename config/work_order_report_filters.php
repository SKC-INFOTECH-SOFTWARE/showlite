<?php
/**
 * Work Order Report filter options (work_order_report.php and its AJAX endpoint
 * get_work_order_report_filters.php), in one place so the first page load and the AJAX refresh agree.
 *
 * Client -> Site -> Work Order No are linked both ways:
 *   - each list only offers what sits under the choices before it (a client's sites, a site's work orders);
 *   - choosing a lower one fills in the ones above it (a site fills its client, a work order fills its client and
 *     site) when that is unambiguous.
 * Any of them may be left open ("All"): an open Client lists every site, and an open Client + Site lists every
 * work order, so the report can still be run on any one of the filters alone.
 */

/**
 * Options for the Site and Work Order No dropdowns.
 * Returns ['sites' => [[site_id, site_name], ...], 'work_orders' => ['WO-1', ...], 'resolved' => [client_id, site_id, work_order_no]]
 * where `resolved` is the choice with anything that no longer fits the choices before it dropped
 * (a site that is not under the chosen client, a work order number that is not under the chosen site/client).
 */
function wo_report_options($conn, $client_id, $site_id, $work_order_no) {
    $client_id = (int)$client_id;
    $site_id = (int)$site_id;
    $work_order_no = (string)$work_order_no;

    // A chosen site fills in its client (a site belongs to exactly one client).
    if ($site_id > 0 && $client_id === 0) {
        $stmt = $conn->prepare("SELECT client_id FROM site_master WHERE site_id = ?");
        $stmt->bind_param("i", $site_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) $client_id = (int)$row['client_id'];
    }

    // A chosen work order fills in its client and site when every work order with that number is under the same one.
    if ($work_order_no !== '') {
        $sql = "SELECT DISTINCT client_id, site_id FROM work_orders WHERE work_order_no = ?";
        $types = 's';
        $params = [$work_order_no];
        if ($client_id > 0) { $sql .= " AND client_id = ?"; $types .= 'i'; $params[] = $client_id; }
        if ($site_id > 0)   { $sql .= " AND site_id = ?";   $types .= 'i'; $params[] = $site_id; }
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $combos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if ($combos) {
            if (count(array_unique(array_column($combos, 'client_id'))) === 1) $client_id = (int)$combos[0]['client_id'];
            if (count(array_unique(array_column($combos, 'site_id'))) === 1)   $site_id = (int)$combos[0]['site_id'];
        }
    }

    // Sites: of the chosen client, or every site while the client is open.
    $sites = [];
    if ($client_id > 0) {
        $stmt = $conn->prepare("SELECT site_id, site_name FROM site_master WHERE client_id = ? ORDER BY site_name");
        $stmt->bind_param("i", $client_id);
    } else {
        $stmt = $conn->prepare("SELECT site_id, site_name FROM site_master ORDER BY site_name");
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $site_ids = [];
    while ($row = $res->fetch_assoc()) {
        $sites[] = ['site_id' => (int)$row['site_id'], 'site_name' => $row['site_name']];
        $site_ids[(int)$row['site_id']] = true;
    }
    $stmt->close();
    if ($site_id > 0 && !isset($site_ids[$site_id])) {
        $site_id = 0; // the chosen site is not under the chosen client
    }

    // Work order numbers: of the chosen site / client, or all of them while both are open.
    $sql = "SELECT DISTINCT work_order_no FROM work_orders WHERE 1=1";
    $types = '';
    $params = [];
    if ($client_id > 0) { $sql .= " AND client_id = ?"; $types .= 'i'; $params[] = $client_id; }
    if ($site_id > 0)   { $sql .= " AND site_id = ?";   $types .= 'i'; $params[] = $site_id; }
    $sql .= " ORDER BY work_order_no";
    $stmt = $conn->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $work_orders = [];
    while ($row = $res->fetch_assoc()) {
        $work_orders[] = $row['work_order_no'];
    }
    $stmt->close();
    if ($work_order_no !== '' && !in_array($work_order_no, $work_orders, true)) {
        $work_order_no = '';
    }

    return [
        'sites' => $sites,
        'work_orders' => $work_orders,
        'resolved' => ['client_id' => $client_id, 'site_id' => $site_id, 'work_order_no' => $work_order_no],
    ];
}
