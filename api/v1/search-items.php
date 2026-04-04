<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    nutrition_api_json_exit(405, ['error' => 'method_not_allowed']);
}

$raw = file_get_contents('php://input');
$input = json_decode($raw ?? '', true);
$q = '';
if (is_array($input) && isset($input['query'])) {
    $q = (string)$input['query'];
}

require_once __DIR__ . '/includes/item_search.php';

$res = nutrition_item_search($q, $con);
echo json_encode($res, JSON_UNESCAPED_UNICODE);
