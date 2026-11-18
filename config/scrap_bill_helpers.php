<?php
/**
 * Shared helpers for the scrap bill pages (scrap_bill_entry.php, scrap_bill_details.php,
 * scrap_bill_print.php, get_scrap_challans.php, the register, and the billed lock on scrap challans).
 *
 * A scrap bill merges the Kg of one or more SCRAP challans into ONE line: HSN, quantity, rate, value.
 * Customer = client_master, Ship-To = site_master, Bank = bank_master -- all read live, nothing copied.
 * Needs config/direct_bill_helpers.php for the GST rates and the client state codes.
 */
require_once __DIR__ . '/direct_bill_helpers.php';

/** Financial year text for a date, April to March: 2026-11-18 => "26-27". */
function scrap_bill_fy_range($bill_date) {
    $ts = strtotime((string)$bill_date);
    if ($ts === false) $ts = time();
    $m = (int)date('n', $ts);
    $y = (int)date('Y', $ts);
    $start = $m >= 4 ? $y : $y - 1;
    return substr((string)$start, -2) . '-' . substr((string)($start + 1), -2);
}

/**
 * Next bill number "SCP/G/yy-yy/nnn" for the bill date's financial year. Its own series: counted from
 * scrap_bills only (never from challans). Call it INSIDE the Save transaction: it locks the year's
 * existing numbers first, and the unique key on bill_no is the final guard against a duplicate.
 */
function scrap_bill_next_no($conn, $bill_date) {
    $prefix = 'SCP/G/' . scrap_bill_fy_range($bill_date) . '/';
    $like = $prefix . '%';
    $stmt = $conn->prepare("SELECT bill_no FROM scrap_bills WHERE bill_no LIKE ? FOR UPDATE");
    $stmt->bind_param("s", $like);
    $stmt->execute();
    $max = 0;
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $parts = explode('/', $r['bill_no']);
        $max = max($max, (int)end($parts));
    }
    $stmt->close();
    return $prefix . str_pad((string)($max + 1), 3, '0', STR_PAD_LEFT);
}

/**
 * Value and tax of a scrap bill from the quantity and rate typed on the page. Always recalculated on the
 * server. Each amount is rounded to whole rupees, like the paper sheet (94.90 Kg x 176 = 16,702;
 * CGST 9% = 1,503; SGST 9% = 1,503; total 19,708). $inter_state true => IGST only.
 * Returns ['taxable','cgst','sgst','igst','total','rates'=>[...]].
 */
function scrap_bill_amounts($conn, $quantity, $unit_rate, $inter_state) {
    $taxable = round((float)$quantity * (float)$unit_rate, 0, PHP_ROUND_HALF_UP);
    $rates = direct_bill_gst_rates($conn, $inter_state);
    $cgst = round($taxable * $rates['cgst'] / 100, 0, PHP_ROUND_HALF_UP);
    $sgst = round($taxable * $rates['sgst'] / 100, 0, PHP_ROUND_HALF_UP);
    $igst = round($taxable * $rates['igst'] / 100, 0, PHP_ROUND_HALF_UP);
    return [
        'taxable' => $taxable,
        'cgst' => $cgst,
        'sgst' => $sgst,
        'igst' => $igst,
        'total' => $taxable + $cgst + $sgst + $igst,
        'rates' => $rates,
    ];
}

/** True when a bill to this client is inter-state (IGST). State code 19 (West Bengal) is intra-state. */
function scrap_bill_is_inter_state($conn, $client_id) {
    $codes = direct_bill_client_state_codes($conn);
    return ($codes[(int)$client_id] ?? '') !== '19';
}

/** The scrap bill a challan is on, or null: ['scrap_bill_id','bill_no']. Used for the billed lock. */
function scrap_bill_for_challan($conn, $challan_id) {
    $stmt = $conn->prepare("
        SELECT sb.scrap_bill_id, sb.bill_no
        FROM scrap_bill_challans sbc
        JOIN scrap_bills sb ON sb.scrap_bill_id = sbc.scrap_bill_id
        WHERE sbc.challan_id = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $challan_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/**
 * Checks the challans submitted with a scrap bill and returns the rows to save.
 *
 * Everything comes from the database, not the browser: each challan must exist, be a SCRAP challan,
 * belong to the bill's client (a challan with no client is allowed), and not be on any OTHER bill. The
 * challan rows are locked first (inside the caller's transaction) so two people saving at the same
 * moment cannot take the same challan. A challan already on this bill keeps the Kg it was billed with;
 * a newly added one takes the challan's current Kg (sum of its rows, else its total).
 * Throws Exception with a message for the user.
 * Returns [['challan_id','challan_no','challan_date','kg'], ...] in the order given.
 */
function scrap_bill_validate_challans($conn, $client_id, array $challan_ids, $scrap_bill_id) {
    $ids = array_values(array_unique(array_filter(array_map('intval', $challan_ids))));
    if (empty($ids)) {
        throw new Exception("Select at least one scrap challan.");
    }
    $order = $ids;
    sort($ids);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));

    $stmt = $conn->prepare("SELECT challan_id FROM challans WHERE challan_id IN ($ph) ORDER BY challan_id FOR UPDATE");
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $stmt->get_result();
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT c.challan_id, c.challan_no, c.challan_date, c.client_id, c.total_this_challan,
               cfm.challan_related_to, cfm.short_form,
               (SELECT SUM(cd.this_challan) FROM challan_details cd WHERE cd.challan_id = c.challan_id) AS rows_kg
        FROM challans c
        LEFT JOIN challan_for_master cfm ON cfm.challan_for_id = c.challan_for_id
        WHERE c.challan_id IN ($ph)
    ");
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $found = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) $found[(int)$r['challan_id']] = $r;
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT sbc.challan_id, sb.bill_no
        FROM scrap_bill_challans sbc
        JOIN scrap_bills sb ON sb.scrap_bill_id = sbc.scrap_bill_id
        WHERE sbc.challan_id IN ($ph) AND sbc.scrap_bill_id <> ?
    ");
    $stmt->bind_param($types . 'i', ...array_merge($ids, [(int)$scrap_bill_id]));
    $stmt->execute();
    $elsewhere = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) $elsewhere[(int)$r['challan_id']] = $r['bill_no'];
    $stmt->close();

    $own = [];
    if ($scrap_bill_id) {
        $stmt = $conn->prepare("SELECT challan_id, challan_kg FROM scrap_bill_challans WHERE scrap_bill_id = ?");
        $stmt->bind_param("i", $scrap_bill_id);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) $own[(int)$r['challan_id']] = (float)$r['challan_kg'];
        $stmt->close();
    }

    $rows = [];
    foreach ($order as $cid) {
        $c = $found[$cid] ?? null;
        if (!$c) {
            throw new Exception("A selected challan no longer exists. Remove it from the bill and try again.");
        }
        $no = $c['challan_no'];
        if ($c['challan_related_to'] !== 'OTHERS' || $c['short_form'] !== 'SC') {
            throw new Exception("Challan {$no} is not a scrap challan.");
        }
        if (!empty($c['client_id']) && (int)$c['client_id'] !== (int)$client_id) {
            throw new Exception("Challan {$no} belongs to a different client than this bill. Remove it from the bill, or change the customer.");
        }
        if (isset($elsewhere[$cid])) {
            throw new Exception("Challan {$no} is already billed on scrap bill {$elsewhere[$cid]}.");
        }
        if (array_key_exists($cid, $own)) {
            $kg = $own[$cid];
        } else {
            $kg = round($c['rows_kg'] !== null ? (float)$c['rows_kg'] : (float)$c['total_this_challan'], 3);
        }
        $rows[] = [
            'challan_id' => $cid,
            'challan_no' => $no,
            'challan_date' => $c['challan_date'],
            'kg' => $kg,
        ];
    }
    return $rows;
}
