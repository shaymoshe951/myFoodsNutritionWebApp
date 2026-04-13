<?php

declare(strict_types=1);

/**
 * DRI goals + Hebrew labels for offline nutrition tables (iOS GRDB mirror).
 * Auth: same Bearer token as catalog-items / sync.
 */
require_once __DIR__ . '/includes/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    nutrition_api_json_exit(405, ['error' => 'method_not_allowed']);
}

$resultCol = mysqli_query($con, 'SHOW COLUMNS FROM table_items_data');
if (!$resultCol) {
    nutrition_api_json_exit(500, ['error' => 'schema_error']);
}
$nutrient_column_order = [];
while ($row = mysqli_fetch_assoc($resultCol)) {
    $field = (string) ($row['Field'] ?? '');
    if (str_starts_with($field, '_')) {
        $nutrition_name = substr($field, 1);
        if ($nutrition_name !== '') {
            $nutrient_column_order[] = $nutrition_name;
        }
    }
}

$resultAttr = mysqli_query(
    $con,
    'SELECT nutritionName, nutritionDGoal, nutritionDisplayUnits, hebrewDisplayName FROM table_nutrition_attribute'
);
if (!$resultAttr) {
    nutrition_api_json_exit(500, ['error' => 'nutrition_attribute_query_failed']);
}

$attributes = [];
while ($row = mysqli_fetch_assoc($resultAttr)) {
    $name = (string) ($row['nutritionName'] ?? '');
    if ($name === '') {
        continue;
    }
    $attributes[$name] = [
        'dri_goal' => (float) ($row['nutritionDGoal'] ?? 0),
        'display_unit' => (string) ($row['nutritionDisplayUnits'] ?? 'gram'),
        'label_he' => (string) ($row['hebrewDisplayName'] ?? $name),
    ];
}

echo json_encode(
    [
        'generated_at' => gmdate('c'),
        'nutrient_column_order' => $nutrient_column_order,
        'attributes' => $attributes,
    ],
    JSON_UNESCAPED_UNICODE
);
