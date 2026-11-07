<?php
/**
 * Dashboard (home.php) data layer.
 *
 * Two kinds of figure:
 *   - Open book (as of today): built on wo_portfolio() / wo_portfolio_totals(), so every
 *     number equals the W.O. Analysis page for the same client filter.
 *   - Flow (in the chosen period): new work orders, sets dispatched and billed value,
 *     by work_order_date / challan_date / bill_date.
 *
 * All rupee figures are basic (pre-GST). Billed flow is bill taxable value (it includes
 * charges/discounts and DIRECT bills), matching the Bill Register's "WC Basic Value".
 */

require_once __DIR__ . '/wo_analysis_functions.php';

/** Period keys => labels, in the order the filter bar shows them. */
function dash_period_options()
{
    return [
        'this_month' => 'This Month',
        'last_month' => 'Last Month',
        'this_fy'    => 'This FY',
        'last_fy'    => 'Last FY',
        'custom'     => 'Custom',
    ];
}

/** Financial year (Apr-Mar) containing $date: ['from' => Y-04-01, 'to' => Y+1-03-31, 'label' => 'FY 2026-27']. */
function dash_fy($date)
{
    $ts = strtotime($date);
    $start_year = (int)date('n', $ts) >= 4 ? (int)date('Y', $ts) : (int)date('Y', $ts) - 1;
    return [
        'from'  => "{$start_year}-04-01",
        'to'    => ($start_year + 1) . '-03-31',
        'label' => 'FY ' . $start_year . '-' . substr((string)($start_year + 1), 2),
    ];
}

/**
 * Resolves the period filter from GET into from/to dates. Defaults to This FY.
 * A custom range with bad dates falls back to This FY; reversed dates are swapped.
 */
function dash_period(array $get)
{
    $today = date('Y-m-d');
    $key = isset($get['period'], dash_period_options()[$get['period']]) ? $get['period'] : 'this_fy';
    $valid = fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;

    switch ($key) {
        case 'this_month':
            $from = date('Y-m-01');
            $to = date('Y-m-t');
            break;
        case 'last_month':
            $from = date('Y-m-01', strtotime('first day of last month'));
            $to = date('Y-m-t', strtotime('last day of last month'));
            break;
        case 'last_fy':
            $fy = dash_fy(date('Y-m-d', strtotime(dash_fy($today)['from'] . ' -1 day')));
            $from = $fy['from'];
            $to = $fy['to'];
            break;
        case 'custom':
            if ($valid($get['from_date'] ?? null) && $valid($get['to_date'] ?? null)) {
                $from = $get['from_date'];
                $to = $get['to_date'];
                if ($from > $to) {
                    [$from, $to] = [$to, $from];
                }
                break;
            }
            $key = 'this_fy'; // bad/missing custom dates
            // no break
        default:
            $fy = dash_fy($today);
            $from = $fy['from'];
            $to = $fy['to'];
    }

    return [
        'key'   => $key,
        'from'  => $from,
        'to'    => $to,
        'label' => dash_period_options()[$key],
        'range' => wo_date($from) . ' – ' . wo_date($to),
    ];
}

/**
 * Open book as of today: the W.O. Analysis portfolio for this client, plus the
 * figures the dashboard tiles need. Cost: wo_portfolio() runs ~6 queries per work
 * order (see wo_detail light mode) - fine for hundreds of work orders.
 */
function dash_open_book($conn, $client_id)
{
    $rows = wo_portfolio($conn, ['client_id' => $client_id]);
    $totals = wo_portfolio_totals($rows);
    $open = array_values(array_filter($rows, fn($r) => $r['status'] !== 'fully_billed'));
    return [
        'rows'         => $rows,
        'open'         => $open,
        'open_count'   => count($open),
        'open_value'   => array_sum(array_column($open, 'value')),
        'pending'      => $totals['pending'],
        'ready'        => array_sum(array_column($rows, 'ready')),
        'dispatch_pct' => $totals['dispatch_pct'],
        'site_pct'     => $totals['site_pct'],
    ];
}

/** Binds and runs a prepared statement, returning all rows. */
function dash_query($conn, $sql, $types = '', array $params = [])
{
    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/**
 * Flow in the period: new work orders (count + item value), sets dispatched per
 * challan group, and billed taxable value split WORK ORDER vs DIRECT (+ GST).
 */
function dash_flow($conn, array $period, $client_id)
{
    $client_sql = $client_id ? ' AND %s.client_id = ?' : '';
    $types = 'ss' . ($client_id ? 'i' : '');
    $params = array_merge([$period['from'], $period['to']], $client_id ? [(int)$client_id] : []);

    // New work orders
    $wo = dash_query($conn, "SELECT COUNT(*) AS cnt, COALESCE(SUM(d.value), 0) AS value
        FROM work_orders wo
        LEFT JOIN (SELECT work_order_id, SUM(quantity * unit_rate) AS value
                   FROM work_order_details WHERE is_active = 1 AND row_type = 'ITEM'
                   GROUP BY work_order_id) d ON d.work_order_id = wo.work_order_id
        WHERE wo.work_order_date BETWEEN ? AND ?" . sprintf($client_sql, 'wo'), $types, $params)[0];

    // Sets dispatched, per challan group. OTHERS (direct/scrap challans) aren't window sets, and Site Work
    // (erection, glazing, completion) is work done on site, not dispatch - so the dispatched total is
    // Materials + Glass (the same three things as the Dispatch tile) and Site Work is reported beside it.
    $dispatch = ['MATERIALS' => 0.0, 'GLASS' => 0.0, 'SITE WORK' => 0.0];
    $challan_count = 0;       // challans behind the dispatched total (Materials + Glass)
    $site_challan_count = 0;
    foreach (dash_query($conn, "SELECT COALESCE(cfm.challan_related_to, 'OTHERS') AS grp,
                SUM(c.total_this_challan) AS sets, COUNT(*) AS cnt
            FROM challans c
            LEFT JOIN challan_for_master cfm ON cfm.challan_for_id = c.challan_for_id
            WHERE c.challan_date BETWEEN ? AND ?" . sprintf($client_sql, 'c') . "
            GROUP BY grp", $types, $params) as $r) {
        if ($r['grp'] === 'SITE WORK') {
            $site_challan_count += (int)$r['cnt'];
        } elseif ($r['grp'] === 'MATERIALS' || $r['grp'] === 'GLASS') {
            $challan_count += (int)$r['cnt'];
        }
        if (isset($dispatch[$r['grp']])) {
            $dispatch[$r['grp']] = (float)$r['sets'];
        }
    }

    // Billed taxable value (pre-GST), WORK ORDER vs DIRECT, plus the GST on it. A bill is charged either IGST or
    // CGST + SGST, never both - some bills have all three stored, so IGST wins when it is there.
    $billed = ['WORK ORDER' => 0.0, 'DIRECT' => 0.0];
    $bill_count = 0;
    $gst = 0.0;
    foreach (dash_query($conn, "SELECT bill_through, COUNT(*) AS cnt, SUM(taxable_value_for_gst) AS taxable,
                SUM(IF(igst_value > 0, igst_value, cgst_value + sgst_value + utgst_value)) AS gst
            FROM bill_entries be
            WHERE be.bill_date BETWEEN ? AND ?" . sprintf($client_sql, 'be') . "
            GROUP BY bill_through", $types, $params) as $r) {
        $through = $r['bill_through'] === 'DIRECT' ? 'DIRECT' : 'WORK ORDER';
        $billed[$through] += (float)$r['taxable'];
        $bill_count += (int)$r['cnt'];
        $gst += (float)$r['gst'];
    }

    return [
        'new_wo_count'  => (int)$wo['cnt'],
        'new_wo_value'  => (float)$wo['value'],
        'dispatch'      => $dispatch,
        'dispatch_sets' => $dispatch['MATERIALS'] + $dispatch['GLASS'],
        'challan_count' => $challan_count,
        'site_challan_count' => $site_challan_count,
        'billed'        => $billed,
        'billed_total'  => array_sum($billed),
        'bill_count'    => $bill_count,
        'gst'           => $gst,
    ];
}

/**
 * Billed taxable value per month across the period, WORK ORDER vs DIRECT. Every month
 * in range is present (0 when nothing was billed). A current period stops at this month
 * rather than drawing empty future months.
 */
function dash_monthly_billing($conn, array $period, $client_id)
{
    $end = min($period['to'], date('Y-m-t'));
    $start = substr($period['from'], 0, 7) . '-01';
    if ($end < $start) {
        $end = $period['to']; // a wholly past/future range: keep it as asked
    }

    $months = [];
    for ($m = strtotime($start); $m <= strtotime($end); $m = strtotime('+1 month', $m)) {
        $months[date('Y-m', $m)] = ['WORK ORDER' => 0.0, 'DIRECT' => 0.0];
    }

    $types = 'ss' . ($client_id ? 'i' : '');
    $params = array_merge([$period['from'], $period['to']], $client_id ? [(int)$client_id] : []);
    foreach (dash_query($conn, "SELECT DATE_FORMAT(bill_date, '%Y-%m') AS ym, bill_through, SUM(taxable_value_for_gst) AS taxable
            FROM bill_entries
            WHERE bill_date BETWEEN ? AND ?" . ($client_id ? ' AND client_id = ?' : '') . "
            GROUP BY ym, bill_through", $types, $params) as $r) {
        if (isset($months[$r['ym']])) {
            $months[$r['ym']][$r['bill_through'] === 'DIRECT' ? 'DIRECT' : 'WORK ORDER'] += round((float)$r['taxable']);
        }
    }

    return [
        'labels' => array_map(fn($ym) => date('M y', strtotime($ym . '-01')), array_keys($months)),
        'wo'     => array_column(array_values($months), 'WORK ORDER'),
        'direct' => array_column(array_values($months), 'DIRECT'),
    ];
}

/**
 * Needs-attention lists over the open work orders (top $limit each, plus full counts):
 *   ready    - most value ready to bill now (done on challans, not yet billed)
 *   stalled  - no challan for $stall_days+ days (or none since the W.O. date)
 *   close    - site work complete but not fully billed
 */
function dash_attention($conn, array $open, $limit = 5, $stall_days = 30)
{
    $ready = array_values(array_filter($open, fn($r) => $r['ready'] >= 1));
    usort($ready, fn($a, $b) => $b['ready'] <=> $a['ready']);

    $last_challan = [];
    foreach (dash_query($conn, "SELECT work_order_id, MAX(challan_date) AS last_date FROM challans
            WHERE work_order_id IS NOT NULL GROUP BY work_order_id") as $r) {
        $last_challan[(int)$r['work_order_id']] = $r['last_date'];
    }
    $today = strtotime(date('Y-m-d'));
    $stalled = [];
    foreach ($open as $r) {
        $since = $last_challan[$r['work_order_id']] ?? $r['work_order_date'];
        $days = $since ? (int)floor(($today - strtotime($since)) / 86400) : null;
        if ($days !== null && $days >= $stall_days) {
            $r['idle_days'] = $days;
            $r['idle_basis'] = isset($last_challan[$r['work_order_id']]) ? 'last challan' : 'W.O. date, no challans';
            $stalled[] = $r;
        }
    }
    usort($stalled, fn($a, $b) => $b['idle_days'] <=> $a['idle_days']);

    $close = array_values(array_filter($open, fn($r) => $r['status'] === 'site_complete'));
    usort($close, fn($a, $b) => $b['pending'] <=> $a['pending']);

    return [
        'ready'   => ['count' => count($ready),   'rows' => array_slice($ready, 0, $limit)],
        'stalled' => ['count' => count($stalled), 'rows' => array_slice($stalled, 0, $limit)],
        'close'   => ['count' => count($close),   'rows' => array_slice($close, 0, $limit)],
    ];
}

/**
 * Latest challans, bills and work orders (newest first). Bills have no created_at, so
 * bill_date stands in. Each item carries its detail-page link.
 */
function dash_recent($conn, $client_id, $limit = 8)
{
    $w = fn($alias) => $client_id ? " WHERE {$alias}.client_id = ?" : '';
    $sql = "(SELECT 'challan' AS kind, c.challan_id AS id, c.challan_no AS label, c.created_at AS ts,
                    cm.name AS client_name, cfm.challan_related_to, cfm.challan_for, NULL AS bill_through
             FROM challans c
             LEFT JOIN client_master cm ON cm.client_id = c.client_id
             LEFT JOIN challan_for_master cfm ON cfm.challan_for_id = c.challan_for_id" . $w('c') . "
             ORDER BY c.created_at DESC LIMIT {$limit})
            UNION ALL
            (SELECT 'bill', be.bill_entry_id, COALESCE(be.bill_no, be.direct_order_no), CAST(be.bill_date AS DATETIME),
                    cm.name, NULL, NULL, be.bill_through
             FROM bill_entries be
             LEFT JOIN client_master cm ON cm.client_id = be.client_id" . $w('be') . "
             ORDER BY be.bill_date DESC, be.bill_entry_id DESC LIMIT {$limit})
            UNION ALL
            (SELECT 'work_order', wo.work_order_id, wo.work_order_no, wo.created_at, cm.name, NULL, NULL, NULL
             FROM work_orders wo
             LEFT JOIN client_master cm ON cm.client_id = wo.client_id" . $w('wo') . "
             ORDER BY wo.created_at DESC LIMIT {$limit})
            ORDER BY ts DESC
            LIMIT {$limit}";
    $rows = $client_id
        ? dash_query($conn, $sql, 'iii', [(int)$client_id, (int)$client_id, (int)$client_id])
        : dash_query($conn, $sql);

    foreach ($rows as &$r) {
        switch ($r['kind']) {
            case 'challan':
                $r['link'] = wo_challan_link(['challan_id' => $r['id'], 'challan_related_to' => $r['challan_related_to'], 'challan_for' => $r['challan_for']]);
                $r['type_label'] = 'Challan';
                $r['detail'] = $r['challan_for'] ?? '';
                break;
            case 'bill':
                $direct = $r['bill_through'] === 'DIRECT';
                $r['link'] = ($direct ? 'direct_bill_details.php' : 'wo_bill_details.php') . '?id=' . (int)$r['id'];
                $r['type_label'] = $direct ? 'Direct Bill' : 'Bill';
                $r['detail'] = $direct ? 'Direct bill' : 'Work order bill';
                break;
            default:
                $r['link'] = 'work_order_analysis.php?work_order_id=' . (int)$r['id'];
                $r['type_label'] = 'Work Order';
                $r['detail'] = 'New work order';
        }
    }
    unset($r);
    return $rows;
}
