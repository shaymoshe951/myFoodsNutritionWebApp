<?php

declare(strict_types=1);

/**
 * Same behaviour as legacy findItemDB.php: parse "food + optional grams", partial word REGEXP on table_items_data.
 *
 * @return array JSON-serializable object matching the web client's expectations.
 */
function nutrition_item_row_for_json(array $row): array
{
    $name = $row['itemName'] ?? $row[0] ?? '';
    $energy = $row['_energy'] ?? $row[2] ?? 0;
    $uid = $row['itemUID'] ?? $row[1] ?? 0;

    return [
        'itemName' => (string)$name,
        '_energy' => (float)$energy,
        'itemUID' => (int)$uid,
    ];
}

function nutrition_item_search(string $rawQuery, mysqli $con): array
{
    $MAX_NUMBER_OF_ITEMS = 12;

    $res_obj = [
        'query' => $rawQuery,
        'error' => '',
        'isStarCharInStr' => false,
        'n_items_found' => 0,
        'items' => [],
        'query_txt_only' => '',
        'number_in_result' => 0,
    ];

    $q = $rawQuery;

    if (str_contains($q, '*')) {
        $res_obj['isStarCharInStr'] = true;
        $q = str_replace('*', '', $q);
    }

    $q = str_replace('גרם', '', $q);

    preg_match_all('/\d+\.?\d?/', $q, $numbers_match_arr);
    if (count($numbers_match_arr[0]) > 1) {
        $res_obj['error'] = 'too many numbers!';

        return $res_obj;
    }
    if (count($numbers_match_arr[0]) === 0) {
        $res_obj['number_in_result'] = 0;
    } else {
        $res_obj['number_in_result'] = 1;
        $res_obj['required_quantity'] = floatval($numbers_match_arr[0][0]);
        $q = str_replace($numbers_match_arr[0][0], '', $q);
    }

    $q = preg_replace('/\s+/', ' ', $q);
    $q = trim($q);
    if (strlen($q) === 0) {
        return $res_obj;
    }

    $res_obj['query_txt_only'] = $q;

    if ($res_obj['isStarCharInStr'] === true) {
        $sql = "SELECT itemName,_energy, itemUID FROM `table_items_data` WHERE itemName REGEXP '\\\\b{$q}';";
    } else {
        $sql = "SELECT itemName,_energy, itemUID FROM `table_items_data` WHERE itemName REGEXP '\\\\b{$q}' AND isExtended=0;";
    }
    $result = mysqli_query($con, $sql);
    $num_items = 0;
    if ($result) {
        while ($row = mysqli_fetch_array($result)) {
            if ($num_items < $MAX_NUMBER_OF_ITEMS) {
                $res_obj['items'][] = nutrition_item_row_for_json($row);
            }
            ++$num_items;
        }
    }

    if (($num_items === 0) && ($res_obj['isStarCharInStr'] === false)) {
        $sql = "SELECT itemName,_energy, itemUID FROM `table_items_data` WHERE itemName REGEXP '\\\\b{$q}';";
        $result = mysqli_query($con, $sql);
        $num_items = 0;
        if ($result) {
            while ($row = mysqli_fetch_array($result)) {
                if ($num_items < $MAX_NUMBER_OF_ITEMS) {
                    $res_obj['items'][] = nutrition_item_row_for_json($row);
                }
                ++$num_items;
            }
        }
    }

    $res_obj['n_items_found'] = $num_items;

    return $res_obj;
}
