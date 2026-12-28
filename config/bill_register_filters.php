<?php
/**
 * Bill Register filters (bill_register_report.php, _print.php, _excel.php and the AJAX endpoint
 * get_bill_register_filters.php), in one place so the page, the print and the Excel always agree.
 *
 * The filters form a chain: Client -> Site -> Work Order No / Direct Order No -> Bill No. Bill Type and the
 * date range narrow every step. Each list only offers what really has bills under the choices before it.
 *
 * The register covers work order bills, direct bills AND scrap bills: every query runs on bill_register_source_sql(),
 * a table of all of them with the bill_entries column names (alias `be`), so one filter set serves all three.
 */

/**
 * A register row's amounts in whole rupees, as the printed bill shows them: [basic, tax, bill value].
 * Each line is rounded as it is printed, and the bill value is their sum, so every row adds up and the
 * total row (the sum of the rows) adds up too. Tax follows the direct bill print's rule: IGST only when the
 * bill has IGST and no CGST / SGST, otherwise CGST + SGST (+ UTGST). That keeps old bill WC/26-27/005, which
 * holds all three, at its printed total.
 */
function bill_register_row_amounts(array $row) {
    $basic = round((float)$row['taxable_value_for_gst']);
    $is_igst = (float)$row['igst_value'] > 0 && (float)$row['cgst_value'] == 0 && (float)$row['sgst_value'] == 0;
    $tax = $is_igst
        ? round((float)$row['igst_value'])
        : round((float)$row['cgst_value']) + round((float)$row['sgst_value']) + round((float)$row['utgst_value']);
    return [$basic, $tax, $basic + $tax];
}

/** All bills in one table: bill_entries plus scrap_bills (as bill_through = 'SCRAP'). Use as: FROM <this> be */
function bill_register_source_sql() {
    return "(SELECT bill_entry_id, bill_no, bill_date, client_id, site_id, work_order_id, bill_through, direct_order_no,
                    taxable_value_for_gst, cgst_value, sgst_value, igst_value, utgst_value, NULL AS scrap_bill_id
             FROM bill_entries
             UNION ALL
             SELECT NULL, bill_no, bill_date, client_id, site_id, NULL, 'SCRAP', NULL,
                    taxable_value, cgst_value, sgst_value, igst_value, 0, scrap_bill_id
             FROM scrap_bills)";
}

/** Cleans the request into the filter set used everywhere below. */
function bill_register_filters_from_request(array $src) {
    $date = function ($v) {
        $v = trim((string)$v);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
    };
    // work_order_id: a work order id, or 'direct' (every direct bill: kept for old links), or ''.
    $wo = trim((string)($src['work_order_id'] ?? ''));
    if ($wo !== 'direct' && !ctype_digit($wo)) $wo = '';
    $through = trim((string)($src['bill_through'] ?? ''));
    if (!in_array($through, ['WORK ORDER', 'DIRECT', 'SCRAP'], true)) $through = '';
    $d_from = $date($src['from_date'] ?? '');
    $d_to = $date($src['to_date'] ?? '');
    if ($d_from !== '' && $d_to !== '' && $d_from > $d_to) {
        [$d_from, $d_to] = [$d_to, $d_from]; // reversed range: swap
    }
    return [
        'from_date' => $d_from,
        'to_date' => $d_to,
        'client_id' => (int)($src['client_id'] ?? 0),
        'site_id' => (int)($src['site_id'] ?? 0),
        'work_order_id' => $wo,
        'direct_order_no' => trim((string)($src['direct_order_no'] ?? '')),
        'bill_no' => trim((string)($src['bill_no'] ?? '')),
        'bill_through' => $through,
    ];
}

/**
 * " AND ..." conditions for the filter set against bill_entries aliased `be`. $skip names the filters to
 * leave out (used when listing the options of a step). Returns [sql, types, params].
 */
function bill_register_where(array $f, array $skip = []) {
    $sql = '';
    $types = '';
    $params = [];
    $add = function ($cond, $type = null, $val = null) use (&$sql, &$types, &$params) {
        $sql .= " AND $cond";
        if ($type !== null) {
            $types .= $type;
            $params[] = $val;
        }
    };
    $use = function ($key) use ($f, $skip) { return !in_array($key, $skip, true); };

    if ($use('from_date') && $f['from_date'] !== '') $add('be.bill_date >= ?', 's', $f['from_date']);
    if ($use('to_date') && $f['to_date'] !== '') $add('be.bill_date <= ?', 's', $f['to_date']);
    if ($use('client_id') && $f['client_id'] > 0) $add('be.client_id = ?', 'i', $f['client_id']);
    if ($use('site_id') && $f['site_id'] > 0) $add('be.site_id = ?', 'i', $f['site_id']);
    if ($use('work_order_id') && $f['work_order_id'] !== '') {
        if ($f['work_order_id'] === 'direct') $add("be.work_order_id IS NULL AND be.bill_through <> 'SCRAP'");
        else $add('be.work_order_id = ?', 'i', (int)$f['work_order_id']);
    }
    if ($use('direct_order_no') && $f['direct_order_no'] !== '') {
        $add("be.bill_through = 'DIRECT' AND be.direct_order_no = ?", 's', $f['direct_order_no']);
    }
    if ($use('bill_no') && $f['bill_no'] !== '') $add('be.bill_no = ?', 's', $f['bill_no']);
    if ($use('bill_through') && $f['bill_through'] !== '') $add('be.bill_through = ?', 's', $f['bill_through']);
    return [$sql, $types, $params];
}

function bill_register_rows($conn, $sql, $types, array $params) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return [];
    if (!empty($params)) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/**
 * The options of every dropdown for the given filter set, plus the filter set with any choice that no longer
 * fits the ones before it dropped (e.g. a site that is not under the chosen client).
 * Returns ['clients','sites','work_orders','direct_orders','bills','resolved'].
 */
function bill_register_resolve($conn, array $f) {
    $src = bill_register_source_sql();
    // ---- clients (narrowed only by bill type and dates) ----
    [$w, $t, $p] = bill_register_where($f, ['client_id', 'site_id', 'work_order_id', 'direct_order_no', 'bill_no']);
    $clients = bill_register_rows($conn,
        "SELECT DISTINCT cm.client_id AS id, cm.name FROM $src be JOIN client_master cm ON cm.client_id = be.client_id WHERE 1=1 $w ORDER BY cm.name", $t, $p);
    if (!in_array($f['client_id'], array_map('intval', array_column($clients, 'id')), true)) $f['client_id'] = 0;

    // ---- sites of the client ----
    [$w, $t, $p] = bill_register_where($f, ['site_id', 'work_order_id', 'direct_order_no', 'bill_no']);
    $sites = bill_register_rows($conn,
        "SELECT DISTINCT sm.site_id AS id, sm.site_name AS name FROM $src be JOIN site_master sm ON sm.site_id = be.site_id WHERE 1=1 $w ORDER BY sm.site_name", $t, $p);
    if (!in_array($f['site_id'], array_map('intval', array_column($sites, 'id')), true)) $f['site_id'] = 0;

    // ---- work orders and direct order numbers of the client + site ----
    [$w, $t, $p] = bill_register_where($f, ['work_order_id', 'direct_order_no', 'bill_no']);
    $work_orders = [];
    if ($f['bill_through'] !== 'DIRECT') {
        $work_orders = bill_register_rows($conn,
            "SELECT w.work_order_id AS id, w.work_order_no AS no, MAX(be.bill_date) AS last_bill
             FROM $src be JOIN work_orders w ON w.work_order_id = be.work_order_id
             WHERE 1=1 $w GROUP BY w.work_order_id, w.work_order_no ORDER BY last_bill DESC, w.work_order_id DESC", $t, $p);
    }
    $direct_orders = [];
    if ($f['bill_through'] !== 'WORK ORDER') {
        $direct_orders = array_column(bill_register_rows($conn,
            "SELECT be.direct_order_no AS no, MAX(be.bill_date) AS last_bill
             FROM $src be
             WHERE be.bill_through = 'DIRECT' AND be.direct_order_no IS NOT NULL AND be.direct_order_no <> '' $w
             GROUP BY be.direct_order_no ORDER BY last_bill DESC, be.direct_order_no", $t, $p), 'no');
    }
    if ($f['work_order_id'] !== '' && $f['work_order_id'] !== 'direct'
        && !in_array((int)$f['work_order_id'], array_map('intval', array_column($work_orders, 'id')), true)) {
        $f['work_order_id'] = '';
    }
    if ($f['direct_order_no'] !== '' && !in_array($f['direct_order_no'], $direct_orders, true)) $f['direct_order_no'] = '';
    if ($f['work_order_id'] !== '' && $f['direct_order_no'] !== '') $f['direct_order_no'] = ''; // one order at a time

    // ---- bills under all of that; each says what it is connected to ----
    [$w, $t, $p] = bill_register_where($f, ['bill_no']);
    $bill_rows = bill_register_rows($conn,
        "SELECT be.bill_no, be.bill_date, be.bill_through, be.direct_order_no, be.work_order_id, w.work_order_no
         FROM $src be LEFT JOIN work_orders w ON w.work_order_id = be.work_order_id
         WHERE be.bill_no IS NOT NULL AND be.bill_no <> '' $w ORDER BY be.bill_date DESC, be.bill_entry_id DESC, be.bill_no DESC", $t, $p);
    $bills = [];
    foreach ($bill_rows as $b) {
        $date = $b['bill_date'] ? date('d/m/Y', strtotime($b['bill_date'])) : 'N/A';
        if ($b['work_order_id']) $ref = 'W.O. ' . $b['work_order_no'];
        elseif ($b['bill_through'] === 'SCRAP') $ref = 'Scrap bill';
        elseif ($b['direct_order_no'] !== null && $b['direct_order_no'] !== '') $ref = 'Direct Order ' . $b['direct_order_no'];
        else $ref = 'Direct';
        $bills[] = ['bill_no' => $b['bill_no'], 'label' => $b['bill_no'] . ' — ' . $date . ' — ' . $ref];
    }
    if ($f['bill_no'] !== '' && !in_array($f['bill_no'], array_column($bills, 'bill_no'), true)) $f['bill_no'] = '';

    return [
        'clients' => array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name']], $clients),
        'sites' => array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name']], $sites),
        'work_orders' => array_map(fn($r) => ['id' => (int)$r['id'], 'no' => $r['no']], $work_orders),
        'direct_orders' => array_values($direct_orders),
        'bills' => $bills,
        'resolved' => [
            'client_id' => $f['client_id'],
            'site_id' => $f['site_id'],
            'work_order_id' => $f['work_order_id'],
            'direct_order_no' => $f['direct_order_no'],
            'bill_no' => $f['bill_no'],
        ],
    ];
}
