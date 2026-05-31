<?php
include "connect.php";
header('Content-Type: application/json');

$date       = $_GET['date']       ?? '';
$department = $_GET['department'] ?? '';
$service    = $_GET['service']    ?? '';

if (!$date || !$department) { echo json_encode([]); exit(); }


$max = 4; // default
if ($service) {
    $sql_max = "SELECT max_patients, off_day FROM services WHERE service_name = ?";
    $s = mysqli_prepare($conn, $sql_max);
    mysqli_stmt_bind_param($s, "s", $service);
    mysqli_stmt_execute($s);
    $svc_data = mysqli_fetch_assoc(mysqli_stmt_get_result($s));
    if ($svc_data) {
        $max = $svc_data['max_patients'];

        $day_name = date('l', strtotime($date));
        if ($svc_data['off_day'] && $day_name == $svc_data['off_day']) {
         
            $all_slots = [];
            $current = 8 * 60;
            $end = 20 * 60;
            $break_start = 12 * 60;
            $break_end = 12 * 60 + 30;
            while ($current + 45 <= $end) {
                if ($current < $break_end && $current + 45 > $break_start) {
                    $current = $break_end; continue;
                }
                $h = str_pad(floor($current/60), 2, '0', STR_PAD_LEFT);
                $m = str_pad($current%60, 2, '0', STR_PAD_LEFT);
                $all_slots[] = "$h:$m:00";
                $current += 45;
            }
            echo json_encode($all_slots);
            exit();
        }
    }
}


$sql = "SELECT start_time, COUNT(*) as count
        FROM appointments
        WHERE appointment_date = ?
        AND department_id = ?
        AND status != 'cancelled'
        GROUP BY start_time
        HAVING count >= ?";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "ssi", $date, $department, $max);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$full = [];
while ($row = mysqli_fetch_assoc($result)) {
    $full[] = $row['start_time'];
}

echo json_encode($full);
?>