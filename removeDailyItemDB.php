<?php
// Link to MySql DB Management: http://localhost/phpmyadmin/index.php?route=/database/structure&server=1&db=ajax_demo&table=user
// db_daily_items
//   CREATE TABLE `ajax_demo`.`db_daily_items` (`date` DATE NOT NULL , `itemName` VARCHAR(255) NOT NULL , `quantity` INT NOT NULL , `mealTimeSlot` VARCHAR(255) NOT NULL , `time` TIME NOT NULL ) ENGINE = InnoDB;
//   ALTER `db_daily_items` ADD INDEX(`date`);

$itemIndex = (int)$_GET['itemIndex'];

include 'globals.php';
$con = mysqli_connect($_SESSION['host'],$_SESSION['username'],$_SESSION['password']);

if (!$con) {
    die('Could not connect: ' . mysqli_error($con));
}

mysqli_select_db($con,$_SESSION['database']);
require_once __DIR__ . '/api/v1/includes/sync_lib.php';

if (nutrition_sync_migrated($con)) {
    $row = nutrition_sync_fetch_daily_by_uid($con, $itemIndex);
    if (!$row) {
        printf("Error: row not found.\n");
        mysqli_close($con);
        return;
    }
    $alreadyDeleted = ($row['deleted_at'] !== null && $row['deleted_at'] !== '');
    if ($alreadyDeleted) {
        mysqli_close($con);
        return;
    }

    $now = nutrition_sync_now_iso();
    $stmt = $con->prepare(
        'UPDATE table_daily_items SET deleted_at = ?, updated_at = ? WHERE UID = ? AND (deleted_at IS NULL OR deleted_at = \'\')'
    );
    $stmt->bind_param('ssi', $now, $now, $itemIndex);
    $result = $stmt->execute();
    $stmt->close();

    if ($result) {
        $payload = nutrition_sync_daily_payload(
            $itemIndex,
            (string)$row['itmDate'],
            (string)$row['itemName'],
            (int)$row['quantity'],
            (string)$row['mealTimeSlot'],
            (string)$row['itmTime'],
            $now,
            $now
        );
        nutrition_sync_append_log($con, 'daily_item', $itemIndex, 'delete', $payload);
    } else {
        printf("Error updating record.\n");
    }
} else {
    $sql = "DELETE FROM table_daily_items WHERE UID={$itemIndex};";
    printf("SQL query = %s\n",$sql);
    $result = mysqli_query($con, $sql);
    if (!$result) {
        printf("Error removing record.\n");
    }
}

mysqli_close($con);
?>
