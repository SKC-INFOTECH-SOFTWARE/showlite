<?php
/**
 * Challan Billing Register filters (challan_billing_register_report.php, _print.php, _excel.php and the AJAX
 * endpoint get_challan_register_filters.php), in one place so the page, the print and the Excel always agree.
 *
 * Client -> Site -> Work Order No / Direct Order No narrow each other in that order. Challan For, Challan No and
 * Bill No then narrow each other (and are narrowed by everything before them), so choosing a bill offers only
 * the challans on that bill and the other way round. Date/Period and Status narrow every list.
 */

/** Cleans the request into the filter set used everywhere below. */
function challan_register_filters_from_request(array $src) {
    $date = function ($v) {
        $v = trim((string)$v);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
    };
    // work_order_id: a work order id, 'direct' (challans that have no work order), or ''.
    $wo = trim((string)($src['work_order_id'] ?? ''));
    if ($wo !== 'direct' && !ctype_digit($wo)) $wo = '';
    $status = (string)($src['status'] ?? 'all');
    if (!in_array($status, ['done', 'pending'], true)) $status = 'all';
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
        'challan_for_id' => (int)($src['challan_for_id'] ?? 0),
        'challan_no' => trim((string)($src['challan_no'] ?? '')),
        'bill_no' => trim((string)($src['bill_no'] ?? '')),
        'status' => $status,
    ];
}

/** The challan -> bill join every query below runs on (a challan is billed through a work order bill, a direct bill or, for SCRAP challans, a scrap bill). */
function challan_register_from_sql() {
    return "FROM challans c
            LEFT JOIN client_master cm ON c.client_id = cm.client_id
            LEFT JOIN site_master sm ON c.site_id = sm.site_id
            LEFT JOIN work_orders w ON c.work_order_id = w.work_order_id
            LEFT JOIN challan_for_master cfm ON c.challan_for_id = cfm.challan_for_id
            LEFT JOIN bill_summary_challan bsc ON c.challan_id = bsc.challan_id
            LEFT JOIN bill_summary bswoc ON bswoc.bill_summary_id = bsc.bill_summary_id
            LEFT JOIN bill_entry_direct_challan bedc ON c.challan_no = bedc.challan_no
            LEFT JOIN bill_entries be ON (bswoc.bill_entry_id = be.bill_entry_id OR bedc.bill_entry_id = be.bill_entry_id)
            LEFT JOIN scrap_bill_challans sbl ON sbl.challan_id = c.challan_id
            LEFT JOIN scrap_bills sb ON sb.scrap_bill_id = sbl.scrap_bill_id";
}

/**
 * " AND ..." conditions for the filter set against the join above. $skip names the filters to leave out
 * (used when listing the options of a dropdown). Returns [sql, types, params].
 * @return array{0: string, 1: string, 2: array}
 */
function challan_register_where(array $f, array $skip = []) {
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
    $use = function ($key) use ($skip) { return !in_array($key, $skip, true); };

    if ($use('from_date') && $f['from_date'] !== '') $add('c.challan_date >= ?', 's', $f['from_date']);
    if ($use('to_date') && $f['to_date'] !== '') $add('c.challan_date <= ?', 's', $f['to_date']);
    if ($use('client_id') && $f['client_id'] > 0) $add('c.client_id = ?', 'i', $f['client_id']);
    if ($use('site_id') && $f['site_id'] > 0) $add('c.site_id = ?', 'i', $f['site_id']);
    if ($use('work_order_id') && $f['work_order_id'] !== '') {
        if ($f['work_order_id'] === 'direct') $add('c.work_order_id IS NULL');
        else $add('c.work_order_id = ?', 'i', (int)$f['work_order_id']);
    }
    if ($use('direct_order_no') && $f['direct_order_no'] !== '') {
        $add("be.bill_through = 'DIRECT' AND be.direct_order_no = ?", 's', $f['direct_order_no']);
    }
    if ($use('challan_for_id') && $f['challan_for_id'] > 0) $add('c.challan_for_id = ?', 'i', $f['challan_for_id']);
    if ($use('challan_no') && $f['challan_no'] !== '') $add('c.challan_no = ?', 's', $f['challan_no']);
    if ($use('bill_no') && $f['bill_no'] !== '') {
        $sql .= " AND (be.bill_no = ? OR sb.bill_no = ?)";
        $types .= 'ss';
        $params[] = $f['bill_no'];
        $params[] = $f['bill_no'];
    }
    if ($use('status')) {
        if ($f['status'] === 'done') $add('(be.bill_entry_id IS NOT NULL OR sb.scrap_bill_id IS NOT NULL)');
        elseif ($f['status'] === 'pending') $add('be.bill_entry_id IS NULL AND bedc.challan_no IS NULL AND sb.scrap_bill_id IS NULL');
    }
    return [$sql, $types, $params];
}

/**
 * The report rows: [sql, types, params]. A challan billed twice on one bill (two sheets) is listed once.
 * @return array{0: string, 1: string, 2: array}
 */
function challan_register_report_query(array $f, $sort_dir = 'DESC') {
    $sort_dir = strtoupper($sort_dir) === 'ASC' ? 'ASC' : 'DESC';
    [$w, $t, $p] = challan_register_where($f);
    $sql = "SELECT DISTINCT
                c.challan_id,
                c.challan_no,
                c.challan_date,
                c.manual_wo_reference,
                cfm.challan_related_to,
                cfm.short_form,
                CASE
                    WHEN cfm.challan_related_to = 'OTHERS' AND cfm.short_form = 'SC' THEN 'OTHERS/SCRAP'
                    ELSE cfm.challan_related_to
                END AS type,
                COALESCE(be.bill_through, CASE WHEN sb.scrap_bill_id IS NOT NULL THEN 'SCRAP' END) AS bill_through,
                be.bill_entry_id,
                sb.scrap_bill_id,
                COALESCE(be.bill_no, sb.bill_no) AS bill_no,
                be.direct_order_no,
                COALESCE(be.bill_date, sb.bill_date) AS bill_date,
                COALESCE(w.work_order_no, 'Direct') AS work_order_no,
                cm.name AS client_name,
                sm.site_name,
                w.work_order_id,
                bedc.challan_no AS direct_challan_no
            " . challan_register_from_sql() . "
            WHERE 1=1 $w
            ORDER BY c.challan_date $sort_dir, c.challan_no $sort_dir, be.bill_entry_id, sb.scrap_bill_id";
    return [$sql, $t, $p];
}

/** Has this row a bill? */
function challan_register_has_bill(array $row) {
    return !empty($row['bill_entry_id']) || !empty($row['scrap_bill_id']);
}

/**
 * What the Bill No and WO No columns show for a row (page, print and Excel all use this).
 * Bill No is always the bill number. WO No is the challan's work order, or for a challan without one the
 * direct order number of the direct bill it was billed on, else "DIRECT".
 */
function challan_register_bill_text(array $row) {
    return challan_register_has_bill($row) ? (string)$row['bill_no'] : 'Pending';
}
function challan_register_wo_text(array $row) {
    if (!empty($row['work_order_id'])) return (string)$row['work_order_no'];
    if (challan_register_has_bill($row) && $row['bill_through'] === 'DIRECT' && trim((string)$row['direct_order_no']) !== '') {
        return 'DIRECT - ' . $row['direct_order_no'];
    }
    return 'DIRECT';
}

function challan_register_rows($conn, $sql, $types, array $params) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return [];
    if (!empty($params)) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function challan_register_date($d) {
    return $d ? date('d/m/Y', strtotime($d)) : 'N/A';
}

/**
 * The options of every dropdown for the given filter set, plus the filter set with any choice that no longer fits
 * dropped (e.g. a site that is not under the chosen client).
 * $keep names the Challan For / Challan No / Bill No dropdown the user just changed: when two of those three choices
 * cannot go together, the other ones are dropped and that one is kept.
 * Returns ['clients','sites','work_orders','direct_orders','has_direct','challan_fors','challans','bills','resolved'].
 */
function challan_register_resolve($conn, array $f, $keep = '') {
    $from = challan_register_from_sql();

    // ---- clients (narrowed only by dates and status) ----
    [$w, $t, $p] = challan_register_where($f, ['client_id', 'site_id', 'work_order_id', 'direct_order_no', 'challan_for_id', 'challan_no', 'bill_no']);
    $clients = challan_register_rows($conn,
        "SELECT DISTINCT cm.client_id AS id, cm.name $from WHERE cm.client_id IS NOT NULL $w ORDER BY cm.name", $t, $p);
    if (!in_array($f['client_id'], array_map('intval', array_column($clients, 'id')), true)) $f['client_id'] = 0;

    // ---- sites of the client ----
    [$w, $t, $p] = challan_register_where($f, ['site_id', 'work_order_id', 'direct_order_no', 'challan_for_id', 'challan_no', 'bill_no']);
    $sites = challan_register_rows($conn,
        "SELECT DISTINCT sm.site_id AS id, sm.site_name AS name $from WHERE sm.site_id IS NOT NULL $w ORDER BY sm.site_name", $t, $p);
    if (!in_array($f['site_id'], array_map('intval', array_column($sites, 'id')), true)) $f['site_id'] = 0;

    // ---- work orders / direct orders of the client + site ----
    [$w, $t, $p] = challan_register_where($f, ['work_order_id', 'direct_order_no', 'challan_for_id', 'challan_no', 'bill_no']);
    $work_orders = challan_register_rows($conn,
        "SELECT w.work_order_id AS id, w.work_order_no AS no, w.work_order_date AS wdate, COUNT(DISTINCT c.challan_id) AS n
         $from WHERE w.work_order_id IS NOT NULL $w
         GROUP BY w.work_order_id, w.work_order_no, w.work_order_date ORDER BY w.work_order_id DESC", $t, $p);
    $direct_orders = challan_register_rows($conn,
        "SELECT be.direct_order_no AS no, COUNT(DISTINCT c.challan_id) AS n
         $from WHERE be.bill_through = 'DIRECT' AND be.direct_order_no IS NOT NULL AND be.direct_order_no <> '' $w
         GROUP BY be.direct_order_no ORDER BY MAX(be.bill_date) DESC, be.direct_order_no", $t, $p);
    $direct_rows = challan_register_rows($conn,
        "SELECT COUNT(DISTINCT c.challan_id) AS n $from WHERE c.work_order_id IS NULL $w", $t, $p);
    $direct_count = (int)($direct_rows[0]['n'] ?? 0);

    if ($f['work_order_id'] === 'direct' && $direct_count === 0) $f['work_order_id'] = '';
    if ($f['work_order_id'] !== '' && $f['work_order_id'] !== 'direct'
        && !in_array((int)$f['work_order_id'], array_map('intval', array_column($work_orders, 'id')), true)) {
        $f['work_order_id'] = '';
    }
    if ($f['direct_order_no'] !== '' && !in_array($f['direct_order_no'], array_column($direct_orders, 'no'), true)) $f['direct_order_no'] = '';
    if ($f['work_order_id'] !== '' && $f['direct_order_no'] !== '') $f['direct_order_no'] = ''; // one order at a time

    // ---- Challan For / Challan No / Bill No: each narrowed by everything else, including the other two ----
    $challan_fors = $challans = $bills = [];
    for ($pass = 0; $pass < 3; $pass++) {
        [$w, $t, $p] = challan_register_where($f, ['challan_for_id']);
        $rows = challan_register_rows($conn,
            "SELECT cfm.challan_for_id AS id, cfm.short_form, cfm.challan_for AS name, cfm.challan_related_to AS rel,
                    COUNT(DISTINCT c.challan_id) AS n
             $from WHERE cfm.challan_for_id IS NOT NULL $w
             GROUP BY cfm.challan_for_id, cfm.short_form, cfm.challan_for, cfm.challan_related_to
             ORDER BY cfm.short_form, cfm.challan_for_id", $t, $p);
        $challan_fors = [];
        foreach ($rows as $r) {
            $label = $r['short_form'] . ' — ' . ($r['name'] !== null && $r['name'] !== '' ? $r['name'] : $r['rel'])
                   . ' (' . $r['rel'] . ') — ' . (int)$r['n'] . ' challan' . ((int)$r['n'] === 1 ? '' : 's');
            $challan_fors[] = ['id' => (int)$r['id'], 'label' => $label];
        }

        [$w, $t, $p] = challan_register_where($f, ['challan_no']);
        $rows = challan_register_rows($conn,
            "SELECT c.challan_id, c.challan_no, c.challan_date, cfm.short_form, w.work_order_no, c.work_order_id,
                    GROUP_CONCAT(DISTINCT COALESCE(be.bill_no, sb.bill_no) ORDER BY COALESCE(be.bill_no, sb.bill_no) SEPARATOR ', ') AS bills
             $from WHERE c.challan_no IS NOT NULL $w
             GROUP BY c.challan_id, c.challan_no, c.challan_date, cfm.short_form, w.work_order_no, c.work_order_id
             ORDER BY c.challan_date DESC, c.challan_id DESC", $t, $p);
        $challans = [];
        foreach ($rows as $r) {
            $label = $r['challan_no'] . ' — ' . challan_register_date($r['challan_date']) . ' — ' . ($r['short_form'] ?? '?')
                   . ' — ' . ($r['work_order_id'] ? 'W.O. ' . $r['work_order_no'] : 'Direct')
                   . ' — ' . ($r['bills'] !== null && $r['bills'] !== '' ? 'Billed ' . $r['bills'] : 'Pending');
            $challans[] = ['no' => $r['challan_no'], 'label' => $label];
        }

        [$w, $t, $p] = challan_register_where($f, ['bill_no']);
        $rows = challan_register_rows($conn,
            "SELECT be.bill_no, be.bill_date, be.bill_through, be.direct_order_no, be.work_order_id, bw.work_order_no,
                    COUNT(DISTINCT c.challan_id) AS n
             $from LEFT JOIN work_orders bw ON bw.work_order_id = be.work_order_id
             WHERE be.bill_no IS NOT NULL AND be.bill_no <> '' $w
             GROUP BY be.bill_entry_id, be.bill_no, be.bill_date, be.bill_through, be.direct_order_no, be.work_order_id, bw.work_order_no
             ORDER BY be.bill_date DESC, be.bill_entry_id DESC", $t, $p);
        $bills = [];
        foreach ($rows as $r) {
            if ($r['work_order_id']) $ref = 'W.O. ' . $r['work_order_no'];
            elseif ($r['direct_order_no'] !== null && $r['direct_order_no'] !== '') $ref = 'Direct Order ' . $r['direct_order_no'];
            else $ref = 'Direct';
            $bills[] = ['bill_no' => $r['bill_no'], 'sort' => (string)$r['bill_date'],
                'label' => $r['bill_no'] . ' — ' . challan_register_date($r['bill_date']) . ' — ' . $ref
                         . ' — ' . (int)$r['n'] . ' challan' . ((int)$r['n'] === 1 ? '' : 's')];
        }
        // scrap bills are offered too, newest first together with the others
        $scrap_rows = challan_register_rows($conn,
            "SELECT sb.bill_no, sb.bill_date, COUNT(DISTINCT c.challan_id) AS n
             $from
             WHERE sb.bill_no IS NOT NULL AND sb.bill_no <> '' $w
             GROUP BY sb.scrap_bill_id, sb.bill_no, sb.bill_date
             ORDER BY sb.bill_date DESC, sb.scrap_bill_id DESC", $t, $p);
        foreach ($scrap_rows as $r) {
            $bills[] = ['bill_no' => $r['bill_no'], 'sort' => (string)$r['bill_date'],
                'label' => $r['bill_no'] . ' — ' . challan_register_date($r['bill_date']) . ' — Scrap bill'
                         . ' — ' . (int)$r['n'] . ' challan' . ((int)$r['n'] === 1 ? '' : 's')];
        }
        usort($bills, fn($a, $b) => strcmp($b['sort'], $a['sort']));
        foreach ($bills as &$bl) unset($bl['sort']);
        unset($bl);

        // drop a choice that the others have made impossible, then look again (the others may widen once it is gone)
        $invalid = [];
        if ($f['challan_for_id'] > 0 && !in_array($f['challan_for_id'], array_column($challan_fors, 'id'), true)) $invalid[] = 'challan_for_id';
        if ($f['challan_no'] !== '' && !in_array($f['challan_no'], array_column($challans, 'no'), true)) $invalid[] = 'challan_no';
        if ($f['bill_no'] !== '' && !in_array($f['bill_no'], array_column($bills, 'bill_no'), true)) $invalid[] = 'bill_no';
        if (!$invalid) break;
        // the one just changed stays while any other choice is still in its way
        $drop = array_values(array_diff($invalid, [$keep]));
        if (!$drop) $drop = $invalid;
        foreach ($drop as $k) $f[$k] = ($k === 'challan_for_id') ? 0 : '';
    }

    return [
        'clients' => array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name']], $clients),
        'sites' => array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name']], $sites),
        'work_orders' => array_map(fn($r) => [
            'id' => (int)$r['id'],
            'label' => $r['no'] . ($r['wdate'] ? ' (' . date('d/m/Y', strtotime($r['wdate'])) . ')' : '')
                     . ' — ' . (int)$r['n'] . ' challan' . ((int)$r['n'] === 1 ? '' : 's'),
        ], $work_orders),
        'direct_orders' => array_map(fn($r) => [
            'no' => $r['no'],
            'label' => $r['no'] . ' — ' . (int)$r['n'] . ' challan' . ((int)$r['n'] === 1 ? '' : 's'),
        ], $direct_orders),
        'direct_count' => $direct_count,
        'challan_fors' => $challan_fors,
        'challans' => $challans,
        'bills' => $bills,
        'resolved' => [
            'client_id' => $f['client_id'],
            'site_id' => $f['site_id'],
            'work_order_id' => $f['work_order_id'],
            'direct_order_no' => $f['direct_order_no'],
            'challan_for_id' => $f['challan_for_id'],
            'challan_no' => $f['challan_no'],
            'bill_no' => $f['bill_no'],
        ],
    ];
}
