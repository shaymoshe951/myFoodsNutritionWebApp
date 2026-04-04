<?php
// Link to MySql DB Management: http://localhost/phpmyadmin/index.php?route=/database/structure&server=1&db=ajax_demo&table=user
// table_items_data

$q = $_POST['query'] ?? '';

include 'globals.php';
if (!$con) {
    die('Could not connect: ' . mysqli_error($con));
}
mysqli_select_db($con, $_SESSION['database']);

require_once __DIR__ . '/api/v1/includes/item_search.php';

$res_obj = nutrition_item_search((string)$q, $con);

echo json_encode($res_obj);
