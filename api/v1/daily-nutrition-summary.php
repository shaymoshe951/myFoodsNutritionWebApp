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

// Same values as `index.php` / `updateDailyNutValues.php` (`butBrief` / `butFull`).
$displayType = 'butFull';
if (is_array($input) && isset($input['display_type'])) {
    $ds = (string) $input['display_type'];
    if ($ds === 'butBrief' || $ds === 'butFull') {
        $displayType = $ds;
    }
}

require_once __DIR__ . '/includes/sync_lib.php';

/**
 * Same percentage as `calc_perc()` in `updateDailyNutValues.php` (rounded integer).
 */
function nutrition_calc_perc(array $arrNutValues, string $nut_name, float $cur_dri_goal): int
{
    if ($cur_dri_goal <= 0) {
        return 0;
    }
    return (int) round($arrNutValues[$nut_name] / $cur_dri_goal * 100.0, 0);
}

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

// --- Attribute metadata (same as updateDailyNutValues.php) ---
$dailyNutritionGoalsDict = [];
$nutUnitsToDisplayDict = [];
$engNameToHebDict = [];
$resultAttr = mysqli_query(
    $con,
    'SELECT nutritionName, nutritionDGoal, nutritionDisplayUnits, hebrewDisplayName FROM table_nutrition_attribute'
);
if (!$resultAttr) {
    nutrition_api_json_exit(500, ['error' => 'nutrition_attribute_query_failed']);
}
while ($row = mysqli_fetch_array($resultAttr)) {
    $dailyNutritionGoalsDict[$row[0]] = $row[1];
    $nutUnitsToDisplayDict[$row[0]] = $row[2];
    $engNameToHebDict[$row[0]] = $row[3];
}
$engNameToHebDict['gram'] = 'גרם';
$engNameToHebDict['miliGram'] = 'מ"ג';
$engNameToHebDict['microGram'] = 'מק"ג';
$engNameToHebDict['tspn'] = 'כפיות סוכר';
$engNameToHebDict['calories'] = 'קלוריות';

$nutWeightUnitsToStandardDict = [
    'gram' => 1,
    'miliGram' => 0.001,
    'microGram' => 1e-06,
    'tspn' => 4.2,
];

$arrColsNamesToDisplay = [];
$arrNutValuesToDisplay = [];
$arrNutUnitsToDisplay = [];
foreach ($arrColsNames as $engNutName) {
    $arrColsNamesToDisplay[] = $engNameToHebDict[$engNutName] ?? $engNutName;

    $nutValue = $arrNutValues[$engNutName];
    $unitToDisp = $nutUnitsToDisplayDict[$engNutName] ?? 'gram';
    if (array_key_exists($unitToDisp, $nutWeightUnitsToStandardDict)) {
        $nutValueUnitConv = $nutValue / (1e-9 + floatval($nutWeightUnitsToStandardDict[$unitToDisp]));
        $nutValueUnitConv = round($nutValueUnitConv, 1);
    } else {
        $nutValueUnitConv = $nutValue;
    }
    $arrNutValuesToDisplay[] = $nutValueUnitConv;
    $arrNutUnitsToDisplay[] = $engNameToHebDict[$unitToDisp] ?? $unitToDisp;
}

$nutrition_rows = [];
for ($ii = 0; $ii < count($arrColsNames); $ii++) {
    $nutKey = $arrColsNames[$ii];
    $curDRIGoal = floatval($dailyNutritionGoalsDict[$nutKey] ?? -1);
    $percOfDRI = nutrition_calc_perc($arrNutValues, $nutKey, $curDRIGoal);

    $include = ($displayType === 'butFull') || (($percOfDRI < 90) && ($curDRIGoal >= 0));
    if (!$include) {
        continue;
    }

    $amountText = $arrNutValuesToDisplay[$ii] . ' ' . $arrNutUnitsToDisplay[$ii];
    $percentOut = null;
    if ($curDRIGoal >= 0) {
        $percentOut = $percOfDRI;
    }

    $nutrition_rows[] = [
        'nutrient_key' => $nutKey,
        'label_he' => $arrColsNamesToDisplay[$ii],
        'amount_text' => $amountText,
        'percent' => $percentOut,
    ];
}

// Subset for mobile: calories + macros + fiber (keys must exist in DB).
$mainKeys = ['energy', 'protein', 'carbohydrate', 'total_lipid_fat', 'dietary_fiber'];
$labelsHe = [
    'energy' => 'קלוריות',
    'protein' => 'חלבונים',
    'carbohydrate' => 'פחמימות',
    'total_lipid_fat' => 'שומנים',
    'dietary_fiber' => 'סיבים תזונתיים',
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
        'nutrition_rows' => $nutrition_rows,
    ],
    JSON_UNESCAPED_UNICODE
);
