<?php
include "./config/db.php";
include "./config/session.php";

// Repeatedly decode in case a row was saved double-escaped in the past
// (e.g. literal "&amp;" stored instead of "&").
function fully_decode_entities($text) {
    $text = (string)$text;
    do {
        $decoded = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        if ($decoded === $text) break;
        $text = $decoded;
    } while (true);
    return $text;
}

$query = "SELECT `para_heading` FROM quotation_long_sections WHERE 1";
$result = mysqli_query($conn, $query);
$headings = [];
while ($row = mysqli_fetch_assoc($result)) {
    $headings[] = fully_decode_entities($row['para_heading']);
}

header('Content-Type: application/json');
echo json_encode($headings);
?>