<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    nutrition_api_json_exit(405, ['error' => 'method_not_allowed']);
}

$raw = file_get_contents('php://input');
$input = json_decode($raw ?? '', true);
$date = '';
if (is_array($input) && isset($input['date'])) {
    $date = (string) $input['date'];
}
if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    nutrition_api_json_exit(400, ['error' => 'invalid_date', 'hint' => 'Send JSON {"date":"YYYY-MM-DD"}']);
}

require_once __DIR__ . '/includes/sync_lib.php';

// Same nutrient columns as updateDailyNutValues.php (fields starting with _).
$resultCol = mysqli_query($con, 'SHOW COLUMNS FROM table_items_data');
if (!$resultCol) {
    nutrition_api_json_exit(500, ['error' => 'schema_error']);
}
$arrColsNames = [];
while ($row = mysqli_fetch_array($resultCol)) {
    if (str_starts_with($row['Field'], '_')) {
        $nutrition_name = substr($row['Field'], 1);
        $arrColsNames[] = $nutrition_name;
    }
}

$arrNutValues = [];
foreach ($arrColsNames as $name) {
    $arrNutValues[$name] = 0.0;
}

if (nutrition_sync_migrated($con)) {
    $stmtDaily = $con->prepare(
        'SELECT itemName, quantity FROM `table_daily_items` WHERE itmDate = ? AND (deleted_at IS NULL OR deleted_at = \'\')'
    );
    if (!$stmtDaily) {
        nutrition_api_json_exit(500, ['error' => 'prepare_failed']);
    }
    $stmtDaily->bind_param('s', $date);
    $stmtDaily->execute();
    $resultDailyItems = $stmtDaily->get_result();
} else {
    $stmtDaily = null;
    $esc = mysqli_real_escape_string($con, $date);
    $resultDailyItems = mysqli_query(
        $con,
        "SELECT itemName, quantity FROM `table_daily_items` WHERE itmDate='{$esc}'"
    );
}

if (!$resultDailyItems) {
    nutrition_api_json_exit(500, ['error' => 'daily_query_failed']);
}

$stmtItem = $con->prepare('SELECT * FROM `table_items_data` WHERE itemName = ? LIMIT 1');
if (!$stmtItem) {
    nutrition_api_json_exit(500, ['error' => 'prepare_item_failed']);
}

while ($row = mysqli_fetch_array($resultDailyItems)) {
    $itemName = (string) $row[0];
    $quantity = (int) $row[1];
    $stmtItem->bind_param('s', $itemName);
    $stmtItem->execute();
    $resItem = $stmtItem->get_result();
    $list = $resItem ? $resItem->fetch_assoc() : null;
    if (!is_array($list)) {
        continue;
    }
    for ($ii = 0; $ii < count($arrColsNames); $ii++) {
        $nutrition_name_tag = '_' . $arrColsNames[$ii];
        $cell = $list[$nutrition_name_tag] ?? 0;
        $v = is_numeric($cell) ? (float) $cell : 0.0;
        if ($v > 0) {
            $arrNutValues[$arrColsNames[$ii]] += $v * $quantity / 100.0;
        }
    }
}
$stmtItem->close();
if ($stmtDaily !== null) {
    $stmtDaily->close();
}

// Subset for mobile: calories + macros + fiber + sodium (keys must exist in DB).
$mainKeys = ['energy', 'protein', 'carbohydrate', 'total_lipid_fat', 'dietary_fiber', 'sodium'];
$labelsHe = [
    'energy' => 'קלוריות',
    'protein' => 'חלבונים',
    'carbohydrate' => 'פחמימות',
    'total_lipid_fat' => 'שומנים',
    'dietary_fiber' => 'סיבים תזונתיים',
    'sodium' => 'נתרן',
];

$totals = [];
foreach ($mainKeys as $k) {
    if (!array_key_exists($k, $arrNutValues)) {
        continue;
    }
    $totals[$k] = round($arrNutValues[$k], 1);
}
if (!isset($totals['dietary_fiber']) && array_key_exists('fiber', $arrNutValues)) {
    $totals['dietary_fiber'] = round($arrNutValues['fiber'], 1);
}

echo json_encode(
    [
        'date' => $date,
        'totals' => $totals,
        'labels_he' => $labelsHe,
    ],
    JSON_UNESCAPED_UNICODE
);
