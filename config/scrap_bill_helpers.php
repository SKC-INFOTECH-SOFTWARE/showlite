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
    if ($taxable < 1) {
        throw new Exception("Quantity x rate comes to less than Rs. 1. Check the quantity and the rate.");
    }
    if ($taxable > 9999999999) {   // ten digits: keeps value + tax inside the table's DECIMAL(14,2)
        throw new Exception("Quantity x rate is too large (more than Rs. 999 crore). Check the quantity and the rate.");
    }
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

/**
 * Reads and checks what the scrap bill form posted (entry and details/edit use the same rules).
 * Returns the cleaned values: bill_date, client_id, site_db (null when none), bank_db (null when none),
 * description, hsn_code, quantity, unit_rate, way_db, veh_db (null when blank), challan_ids, rcm_applicable (0/1).
 * Customer, Ship-To (must belong to the customer) and bank are looked up here. Throws Exception with a
 * message for the user. $unit is the unit text used in the quantity message (e.g. "KG").
 */
function scrap_bill_read_form($conn, array $post, $unit = 'KG') {
    $bill_date = trim((string)($post['bill_date'] ?? ''));
    $client_id = (int)($post['client_id'] ?? 0);
    $site_id = (int)($post['site_id'] ?? 0);
    $bank_id = (int)($post['bank_master_id'] ?? 0);
    $description = trim(preg_replace('/\s+/', ' ', (string)($post['description'] ?? '')));
    $hsn_code = preg_replace('/\s+/', '', (string)($post['hsn_code'] ?? ''));
    // Numbers must be plain digits with an optional decimal part: "5,000" would otherwise be read as 5 and "1e3" as 1000.
    $qty_raw = trim((string)($post['quantity'] ?? ''));
    $rate_raw = trim((string)($post['unit_rate'] ?? ''));
    if ($qty_raw !== '' && !preg_match('/^\d+(\.\d+)?$/', $qty_raw)) throw new Exception("Quantity must be a plain number (digits and a decimal point only).");
    if ($rate_raw !== '' && !preg_match('/^\d+(\.\d+)?$/', $rate_raw)) throw new Exception("Rate must be a plain number (digits and a decimal point only).");
    $quantity = round((float)$qty_raw, 3);
    $unit_rate = round((float)$rate_raw, 2);
    $way_bill_no = trim(preg_replace('/\s+/', ' ', (string)($post['way_bill_no'] ?? '')));
    $vehicle_text = trim(preg_replace('/\s+/', ' ', (string)($post['vehicle_text'] ?? '')));
    $challan_ids = array_map('intval', (array)($post['challan_ids'] ?? []));
    // Whether the amount is chargeable to RCM: "1" = Yes, "0" = No (the default).
    $rcm_raw = (string)($post['rcm_applicable'] ?? '0');
    if ($rcm_raw !== '0' && $rcm_raw !== '1') throw new Exception("Select Yes or No for Chargeable To RCM.");
    $rcm_applicable = (int)$rcm_raw;

    $d = DateTime::createFromFormat('Y-m-d', $bill_date);
    if (!$d || $d->format('Y-m-d') !== $bill_date) throw new Exception("Enter a valid bill date.");
    if ($bill_date < '2000-01-01') throw new Exception("Bill date cannot be before 2000.");
    // a future bill date is allowed (owner's rule, 2026-12-07)
    if ($client_id <= 0) throw new Exception("Select the customer.");
    if ($description === '') throw new Exception("Enter the item description.");
    if (mb_strlen($description) > 200) throw new Exception("Description is too long (200 characters at most).");
    if (strpbrk($description, '<>') !== false) throw new Exception("Description cannot contain the characters < or >.");
    if (!preg_match('/^[0-9]{4,8}$/', $hsn_code)) throw new Exception("HSN code must be 4 to 8 digits.");
    if ($quantity <= 0 || $quantity > 999999999.999) throw new Exception("Enter the quantity in " . $unit . " (more than 0).");
    if ($unit_rate <= 0 || $unit_rate > 9999999999.99) throw new Exception("Enter the unit rate (more than 0).");
    foreach ([$way_bill_no, $vehicle_text] as $t) {
        if (strpbrk($t, '<>') !== false) throw new Exception("Way bill and vehicle cannot contain the characters < or >.");
    }
    if (mb_strlen($way_bill_no) > 50) throw new Exception("Way bill number is too long (50 characters at most).");
    if (mb_strlen($vehicle_text) > 100) throw new Exception("Vehicle is too long (100 characters at most).");

    $stmt = $conn->prepare("SELECT client_id FROM client_master WHERE client_id = ?");
    $stmt->bind_param("i", $client_id);
    $stmt->execute();
    if (!$stmt->get_result()->fetch_assoc()) throw new Exception("The selected customer was not found.");
    $stmt->close();

    $site_db = null;
    if ($site_id > 0) {
        $stmt = $conn->prepare("SELECT site_id FROM site_master WHERE site_id = ? AND client_id = ?");
        $stmt->bind_param("ii", $site_id, $client_id);
        $stmt->execute();
        if (!$stmt->get_result()->fetch_assoc()) throw new Exception("The selected Ship-To does not belong to this customer.");
        $stmt->close();
        $site_db = $site_id;
    }
    $bank_db = null;
    if ($bank_id > 0) {
        $stmt = $conn->prepare("SELECT bank_master_id FROM bank_master WHERE bank_master_id = ?");
        $stmt->bind_param("i", $bank_id);
        $stmt->execute();
        if (!$stmt->get_result()->fetch_assoc()) throw new Exception("The selected bank was not found.");
        $stmt->close();
        $bank_db = $bank_id;
    }

    return [
        'bill_date' => $bill_date, 'client_id' => $client_id, 'site_db' => $site_db, 'bank_db' => $bank_db,
        'description' => $description, 'hsn_code' => $hsn_code, 'quantity' => $quantity, 'unit_rate' => $unit_rate,
        'way_db' => $way_bill_no === '' ? null : $way_bill_no,
        'veh_db' => $vehicle_text === '' ? null : $vehicle_text,
        'rcm_applicable' => $rcm_applicable,
        'challan_ids' => $challan_ids,
    ];
}

/** Writes the challan rows of a bill (rows come from scrap_bill_validate_challans). */
function scrap_bill_save_challan_links($conn, $scrap_bill_id, array $rows) {
    $stmt = $conn->prepare("INSERT INTO scrap_bill_challans (scrap_bill_id, challan_id, challan_no, challan_date, challan_kg) VALUES (?, ?, ?, ?, ?)");
    foreach ($rows as $row) {
        $stmt->bind_param("iissd", $scrap_bill_id, $row['challan_id'], $row['challan_no'], $row['challan_date'], $row['kg']);
        $stmt->execute();
    }
    $stmt->close();
}

/**
 * Only the latest bill of a number series can be deleted (so the series has no gaps). Returns the bill
 * no. of a LATER bill in the same series, or null when this bill is the latest.
 */
function scrap_bill_latest_blocker($conn, $scrap_bill_id) {
    $stmt = $conn->prepare("SELECT bill_no FROM scrap_bills WHERE scrap_bill_id = ?");
    $stmt->bind_param("i", $scrap_bill_id);
    $stmt->execute();
    $me = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$me) return null;
    $parts = explode('/', $me['bill_no']);
    $my_seq = (int)end($parts);
    $prefix = substr($me['bill_no'], 0, strlen($me['bill_no']) - strlen((string)end($parts)));
    $like = $prefix . '%';
    $stmt = $conn->prepare("SELECT bill_no FROM scrap_bills WHERE bill_no LIKE ? AND scrap_bill_id <> ?");
    $stmt->bind_param("si", $like, $scrap_bill_id);
    $stmt->execute();
    $later = null;
    $later_seq = $my_seq;
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $p = explode('/', $r['bill_no']);
        $seq = (int)end($p);
        if ($seq > $later_seq) { $later_seq = $seq; $later = $r['bill_no']; }
    }
    $stmt->close();
    return $later;
}

/** Wording of the tax rows from the active tax master: ['cgst'=>'CGST @ 9%', 'sgst'=>..., 'igst'=>...]. */
function scrap_bill_tax_labels($conn) {
    $lab = ['cgst' => 'CGST', 'sgst' => 'SGST', 'igst' => 'IGST'];
    $res = mysqli_query($conn, "SELECT cgst_desc, sgst_desc, igst_desc FROM bill_header_tax_master WHERE is_active=1 LIMIT 1");
    if ($res && ($t = mysqli_fetch_assoc($res))) {
        $lab = ['cgst' => $t['cgst_desc'] ?: 'CGST', 'sgst' => $t['sgst_desc'] ?: 'SGST', 'igst' => $t['igst_desc'] ?: 'IGST'];
    }
    return $lab;
}

/**
 * Whole rupees in Indian words for the bill: 1250000 => "Twelve Lakh Fifty Thousand". (Written here
 * because number_to_words_inr.php does not group lakh/crore correctly above 99,999.)
 */
function scrap_bill_amount_words($amount) {
    $n = (int)round((float)$amount);
    if ($n === 0) return 'Zero';
    $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
             'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $two = function ($x) use ($ones, $tens) {
        return $x < 20 ? $ones[$x] : trim($tens[intdiv($x, 10)] . ' ' . $ones[$x % 10]);
    };
    $three = function ($x) use ($ones, $two) {
        $out = '';
        if ($x >= 100) { $out = $ones[intdiv($x, 100)] . ' Hundred'; $x %= 100; }
        return trim($out . ' ' . ($x ? $two($x) : ''));
    };
    $words = [];
    $crore = intdiv($n, 10000000); $n %= 10000000;
    $lakh = intdiv($n, 100000); $n %= 100000;
    $thousand = intdiv($n, 1000); $n %= 1000;
    if ($crore) $words[] = ($crore > 99 ? $three($crore) : $two($crore)) . ' Crore';
    if ($lakh) $words[] = $two($lakh) . ' Lakh';
    if ($thousand) $words[] = $two($thousand) . ' Thousand';
    if ($n) $words[] = $three($n);
    return implode(' ', $words);
}
