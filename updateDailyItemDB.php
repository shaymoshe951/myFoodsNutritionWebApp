<?php
// Link to MySql DB Management: http://localhost/phpmyadmin/index.php?route=/database/structure&server=1&db=ajax_demo&table=user
// db_daily_items
//   CREATE TABLE `ajax_demo`.`db_daily_items` (`date` DATE NOT NULL , `itemName` VARCHAR(255) NOT NULL , `quantity` INT NOT NULL , `mealTimeSlot` VARCHAR(255) NOT NULL , `time` TIME NOT NULL ) ENGINE = InnoDB;
//   ALTER `db_daily_items` ADD INDEX(`date`);

$itemIndex = (int)$_GET['itemIndex'];
$newQuantity = (int)$_GET['newQuantity'];

include 'globals.php';

if (!$con) {
    die('Could not connect: ' . mysqli_error($con));
}

mysqli_select_db($con,$_SESSION['database']);
require_once __DIR__ . '/api/v1/includes/sync_lib.php';

if (nutrition_sync_migrated($con)) {
    $now = nutrition_sync_now_iso();
    $stmt = $con->prepare(
        'UPDATE table_daily_items SET quantity = ?, updated_at = ? WHERE UID = ? AND (deleted_at IS NULL OR deleted_at = \'\')'
    );
    $stmt->bind_param('isi', $newQuantity, $now, $itemIndex);
    printf("SQL prepared update quantity for UID %d\n", $itemIndex);
    $result = $stmt->execute();
    $stmt->close();

    if ($result) {
        $row = nutrition_sync_fetch_daily_by_uid($con, $itemIndex);
        if ($row && ($row['deleted_at'] === null || $row['deleted_at'] === '')) {
            $payload = nutrition_sync_daily_payload(
                $itemIndex,
                (string)$row['itmDate'],
                (string)$row['itemName'],
                (int)$row['quantity'],
                (string)$row['mealTimeSlot'],
                (string)$row['itmTime'],
                (string)$row['updated_at'],
                null
            );
            nutrition_sync_append_log($con, 'daily_item', $itemIndex, 'upsert', $payload);
        }
    } else {
        printf("Error updating record.\n");
    }
} else {
    $sql = "UPDATE table_daily_items SET quantity={$newQuantity} WHERE UID={$itemIndex};";
    printf("SQL query = %s\n",$sql);
    $result = mysqli_query($con, $sql);
    if (!$result) {
        printf("Error updating record.\n");
    }
}

mysqli_close($con);
?>
