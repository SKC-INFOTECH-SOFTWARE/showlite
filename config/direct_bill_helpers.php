<?php
/**
 * Shared helpers for the direct bill pages (direct_bill_entry.php, direct_bill_details.php,
 * direct_bill_print.php, get_direct_challans.php).
 */

/**
 * Width / height of a direct bill line: free text up to 20 characters (numbers, letters, "1200x"),
 * may be blank. Stored as typed -- escape on output.
 */
function direct_bill_clean_dim($value) {
    $value = trim((string)$value);
    $value = preg_replace('/\s+/', ' ', $value);
    return function_exists('mb_substr') ? mb_substr($value, 0, 20, 'UTF-8') : substr($value, 0, 20);
}

/**
 * GST rates for a direct bill from the active tax master. $inter_state false => CGST + SGST (+ UTGST
 * when the master has one); true => IGST only (the master's IGST rate, or CGST% + SGST% when the master
 * has none). Returns ['cgst','sgst','igst','utgst'] in percent.
 */
function direct_bill_gst_rates($conn, $inter_state) {
    $res = mysqli_query($conn, "SELECT cgst, sgst, igst, utgst FROM bill_header_tax_master WHERE is_active=1 LIMIT 1");
    $m = $res ? mysqli_fetch_assoc($res) : null;
    $cgst = (float)($m['cgst'] ?? 0);
    $sgst = (float)($m['sgst'] ?? 0);
    $igst = (float)($m['igst'] ?? 0);
    $utgst = (float)($m['utgst'] ?? 0);
    $igst_rate = $igst > 0 ? $igst : ($cgst + $sgst);
    if ($inter_state) {
        return ['cgst' => 0.0, 'sgst' => 0.0, 'igst' => $igst_rate, 'utgst' => 0.0];
    }
    return ['cgst' => $cgst, 'sgst' => $sgst, 'igst' => 0.0, 'utgst' => $utgst];
}

/** [client_id => state_code] -- state code 19 is intra-state (CGST + SGST), anything else IGST. */
function direct_bill_client_state_codes($conn) {
    $out = [];
    $res = mysqli_query($conn, "SELECT client_id, state_code FROM client_master");
    while ($res && ($r = mysqli_fetch_assoc($res))) {
        $out[(int)$r['client_id']] = trim((string)$r['state_code']);
    }
    return $out;
}

/**
 * What a challan is, read live from the challan itself: its type (Challan For), the party's own
 * reference, and the work order it is linked to (if any). Returns [challan_id => row] with keys
 * challan_id, challan_no, challan_date, challan_for, reference, work_order_no, total_this_challan.
 */
function direct_bill_challan_info($conn, array $challan_ids) {
    $ids = array_values(array_unique(array_filter(array_map('intval', $challan_ids))));
    if (empty($ids)) return [];
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("
        SELECT c.challan_id, c.challan_no, c.challan_date, c.total_this_challan,
               cfm.challan_for, c.manual_wo_reference AS reference, wo.work_order_no
        FROM challans c
        LEFT JOIN challan_for_master cfm ON cfm.challan_for_id = c.challan_for_id
        LEFT JOIN work_orders wo ON wo.work_order_id = c.work_order_id
        WHERE c.challan_id IN ($ph)
    ");
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $out = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $out[(int)$r['challan_id']] = $r;
    }
    $stmt->close();
    return $out;
}

/** "Reference / linked to" text for a challan: its own reference and/or work order number. */
function direct_bill_challan_link_text(array $info) {
    $parts = [];
    if (!empty($info['reference'])) $parts[] = 'Ref: ' . $info['reference'];
    if (!empty($info['work_order_no'])) $parts[] = 'W.O.: ' . $info['work_order_no'];
    return implode(' | ', $parts);
}

/**
 * Checks the challans submitted with a direct bill and returns the rows to save.
 *
 * Everything comes from the database, not from the browser: each challan must exist, belong to the
 * bill's client and site, be a direct-billable ("OTHERS", not SCRAP) challan, and not be on any OTHER
 * bill. The challan rows are locked first (inside the caller's transaction) so two people saving at
 * the same moment cannot both take the same challan. A challan already on this bill keeps the sets
 * it was billed with; a newly added one takes the challan's current total. Throws Exception with a
 * message for the user. Returns [['challan_id','challan_no','challan_date','sets'], ...] in the order given.
 */
function direct_bill_validate_challans($conn, $client_id, $site_id, array $challan_ids, $bill_entry_id) {
    $ids = array_values(array_unique(array_filter(array_map('intval', $challan_ids))));
    if (empty($ids)) return [];
    sort($ids);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));

    // Lock, then read: the checks below see what other bills have saved by now.
    $stmt = $conn->prepare("SELECT challan_id FROM challans WHERE challan_id IN ($ph) ORDER BY challan_id FOR UPDATE");
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $stmt->get_result();
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT c.challan_id, c.challan_no, c.challan_date, c.client_id, c.site_id, c.total_this_challan,
               cfm.challan_related_to, cfm.challan_for
        FROM challans c
        LEFT JOIN challan_for_master cfm ON cfm.challan_for_id = c.challan_for_id
        WHERE c.challan_id IN ($ph)
    ");
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $found = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) $found[(int)$r['challan_id']] = $r;
    $stmt->close();

    // On another bill already?
    $stmt = $conn->prepare("
        SELECT bedc.challan_id, be.bill_no
        FROM bill_entry_direct_challan bedc
        JOIN bill_entries be ON be.bill_entry_id = bedc.bill_entry_id
        WHERE bedc.challan_id IN ($ph) AND bedc.bill_entry_id <> ?
    ");
    $stmt->bind_param($types . 'i', ...array_merge($ids, [(int)$bill_entry_id]));
    $stmt->execute();
    $elsewhere = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) $elsewhere[(int)$r['challan_id']] = $r['bill_no'];
    $stmt->close();

    // Sets this bill already has for its own challans.
    $own = [];
    if ($bill_entry_id) {
        $stmt = $conn->prepare("SELECT challan_id, challan_sets FROM bill_entry_direct_challan WHERE bill_entry_id = ?");
        $stmt->bind_param("i", $bill_entry_id);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) $own[(int)$r['challan_id']] = (float)$r['challan_sets'];
        $stmt->close();
    }

    $rows = [];
    foreach (array_values(array_unique(array_filter(array_map('intval', $challan_ids)))) as $cid) {
        $c = $found[$cid] ?? null;
        if (!$c) {
            throw new Exception("A selected challan no longer exists. Remove it from the bill and try again.");
        }
        $no = $c['challan_no'];
        if ((int)$c['client_id'] !== (int)$client_id || (int)$c['site_id'] !== (int)$site_id) {
            throw new Exception("Challan {$no} belongs to a different client or site than this bill. Remove it from the bill, or set the client and site back.");
        }
        if ($c['challan_related_to'] !== 'OTHERS' || $c['challan_for'] === 'SCRAP') {
            throw new Exception("Challan {$no} cannot be billed on a direct bill.");
        }
        if (isset($elsewhere[$cid])) {
            throw new Exception("Challan {$no} is already billed on bill {$elsewhere[$cid]}.");
        }
        $rows[] = [
            'challan_id' => $cid,
            'challan_no' => $no,
            'challan_date' => $c['challan_date'],
            'sets' => array_key_exists($cid, $own) ? $own[$cid] : (float)$c['total_this_challan'],
        ];
    }
    return $rows;
}
