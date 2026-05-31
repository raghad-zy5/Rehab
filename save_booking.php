<?php
session_start();
include "connect.php";

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);

$patient_id = $_SESSION['user_id'];
$service    = $data['appointment']['serviceTitle'];
$department = $data['appointment']['departmentId'];
$date       = $data['appointment']['date'];
$time_value = $data['appointment']['timeValue'];
$duration   = $data['appointment']['durationMinutes'];
$price      = $data['appointment']['totalPrice'];
$notes      = $data['customer']['notes'];
$insurance  = $data['customer']['insuranceStatus'];

$sql = "INSERT INTO appointments 
        (patient_id, service_name, department_id, appointment_date, 
         start_time, duration_minutes, price, notes, insurance_status, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "issssidss",
    $patient_id, $service, $department, $date,
    $time_value, $duration, $price, $notes, $insurance);

if (mysqli_stmt_execute($stmt)) {
    
    $appt_id = mysqli_insert_id($conn);
    $reminder_msg = "Your appointment for " . $service . " has been booked for " . $date . " at " . $time_value . ".";
    
    $sql_rem = "INSERT INTO reminders (appointment_id, patient_id, reminder_type, message) 
                VALUES (?, ?, 'confirmation', ?)";
    $stmt_rem = mysqli_prepare($conn, $sql_rem);
    mysqli_stmt_bind_param($stmt_rem, "iis", $appt_id, $patient_id, $reminder_msg);
    mysqli_stmt_execute($stmt_rem);
    
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . mysqli_stmt_error($stmt)]);
}
?>