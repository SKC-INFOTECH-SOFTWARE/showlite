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
 * All rupee figures are basic (pre-GST). Billed flow is bill taxable value: work order (with
 * charges/discounts), DIRECT and SCRAP bills. It reads the Bill Register's own source and rounding
 * (config/bill_register_filters.php), so it always equals the register's "WC Basic Value".
 */

require_once __DIR__ . '/wo_analysis_functions.php';
require_once __DIR__ . '/bill_register_filters.php';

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

/** Every bill in the period (work order, direct and scrap) with the Bill Register's column names. */
function dash_bills($conn, array $period, $client_id)
{
    return dash_query($conn, "SELECT be.* FROM " . bill_register_source_sql() . " be
        WHERE be.bill_date BETWEEN ? AND ?" . ($client_id ? ' AND be.client_id = ?' : ''),
        'ss' . ($client_id ? 'i' : ''),
        array_merge([$period['from'], $period['to']], $client_id ? [(int)$client_id] : []));
}

/** 'WORK ORDER' | 'DIRECT' | 'SCRAP' for a bill row. */
function dash_bill_kind(array $bill)
{
    return in_array($bill['bill_through'], ['DIRECT', 'SCRAP'], true) ? $bill['bill_through'] : 'WORK ORDER';
}

/**
 * Flow in the period: new work orders (count + item value), sets dispatched (frames/shutters,
 * glass, site work), and billed taxable value split WORK ORDER / DIRECT / SCRAP (+ GST).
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

    // Sets dispatched, by what the challan carries. Glass goes out on two kinds of challan (GLASS on the Materials
    // page and GLASS DETAILS on the Glass page), so the track decides, not the page. OTHERS (direct/scrap challans)
    // aren't window sets, and Site Work (erection, glazing, completion) is work done on site, not dispatch - so the
    // dispatched total is Frames/Shutters + Glass (the same as the Dispatch tile), with Site Work beside it.
    $dispatch = ['FRAMES/SHUTTERS' => 0.0, 'GLASS' => 0.0, 'SITE WORK' => 0.0];
    $challan_count = 0;       // challans behind the dispatched total (Frames/Shutters + Glass)
    $site_challan_count = 0;
    foreach (dash_query($conn, "SELECT c.challan_for_id, COALESCE(cfm.challan_related_to, 'OTHERS') AS grp,
                SUM(c.total_this_challan) AS sets, COUNT(*) AS cnt
            FROM challans c
            LEFT JOIN challan_for_master cfm ON cfm.challan_for_id = c.challan_for_id
            WHERE c.challan_date BETWEEN ? AND ?" . sprintf($client_sql, 'c') . "
            GROUP BY c.challan_for_id, grp", $types, $params) as $r) {
        if ($r['grp'] === 'SITE WORK') {
            $site_challan_count += (int)$r['cnt'];
            $dispatch['SITE WORK'] += (float)$r['sets'];
        } elseif ($r['grp'] === 'MATERIALS' || $r['grp'] === 'GLASS') {
            $is_glass = $r['grp'] === 'GLASS' || in_array('glass', get_track_column((int)$r['challan_for_id']), true);
            $challan_count += (int)$r['cnt'];
            $dispatch[$is_glass ? 'GLASS' : 'FRAMES/SHUTTERS'] += (float)$r['sets'];
        }
    }

    // Billed taxable value (pre-GST) per kind of bill, plus the GST on it, in the register's whole rupees.
    $billed = ['WORK ORDER' => 0.0, 'DIRECT' => 0.0, 'SCRAP' => 0.0];
    $bill_count = 0;
    $gst = 0.0;
    foreach (dash_bills($conn, $period, $client_id) as $bill) {
        [$basic, $tax] = bill_register_row_amounts($bill);
        $billed[dash_bill_kind($bill)] += $basic;
        $bill_count++;
        $gst += $tax;
    }

    return [
        'new_wo_count'  => (int)$wo['cnt'],
        'new_wo_value'  => (float)$wo['value'],
        'dispatch'      => $dispatch,
        'dispatch_sets' => $dispatch['FRAMES/SHUTTERS'] + $dispatch['GLASS'],
        'challan_count' => $challan_count,
        'site_challan_count' => $site_challan_count,
        'billed'        => $billed,
        'billed_total'  => array_sum($billed),
        'bill_count'    => $bill_count,
        'gst'           => $gst,
    ];
}

/**
 * Billed taxable value per month across the period, WORK ORDER / DIRECT / SCRAP. Every month
 * in range is present (0 when nothing was billed). A current period stops at this month
 * rather than drawing empty future months - unless a bill is already dated later (allowed), when
 * it runs up to that bill's month so the chart always adds up to the Billed tile.
 */
function dash_monthly_billing($conn, array $period, $client_id)
{
    $bills = dash_bills($conn, $period, $client_id);
    $last_bill = $bills ? max(array_column($bills, 'bill_date')) : '';
    $end = min($period['to'], max(date('Y-m-t'), $last_bill));
    $start = substr($period['from'], 0, 7) . '-01';
    if ($end < $start) {
        $end = $period['to']; // a wholly past/future range: keep it as asked
    }

    $months = [];
    for ($m = strtotime($start); $m <= strtotime($end); $m = strtotime('+1 month', $m)) {
        $months[date('Y-m', $m)] = ['WORK ORDER' => 0.0, 'DIRECT' => 0.0, 'SCRAP' => 0.0];
    }
    foreach ($bills as $bill) {
        $ym = substr($bill['bill_date'], 0, 7);
        if (isset($months[$ym])) {
            $months[$ym][dash_bill_kind($bill)] += bill_register_row_amounts($bill)[0];
        }
    }

    return [
        'labels' => array_map(fn($ym) => date('M y', strtotime($ym . '-01')), array_keys($months)),
        'wo'     => array_column(array_values($months), 'WORK ORDER'),
        'direct' => array_column(array_values($months), 'DIRECT'),
        'scrap'  => array_column(array_values($months), 'SCRAP'),
    ];
}

/**
 * Needs-attention lists over the open work orders (top $limit each, plus full counts):
 *   ready    - most value ready to bill now (wo_view_rows(), same rule as W.O. Analysis ?view=ready)
 *   stalled  - no challan for 30+ days (wo_view_rows(), same rule as W.O. Analysis ?view=stalled)
 *   close    - site work complete but not fully billed
 */
function dash_attention($conn, array $open, $limit = 5)
{
    $ready = wo_view_rows($conn, $open, 'ready');
    usort($ready, fn($a, $b) => $b['ready'] <=> $a['ready']);

    $stalled = wo_view_rows($conn, $open, 'stalled');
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
