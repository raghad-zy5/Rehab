<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'patient') {
    header("Location: ../login.php");
    exit();
}
include "../connect.php";

if (isset($_POST['appointment_id'])) {
    $appt_id = $_POST['appointment_id'];
    $user_id = $_SESSION['user_id'];

    $sql  = "UPDATE appointments SET status = 'cancelled' WHERE id = ? AND patient_id = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "ii", $appt_id, $user_id);
    mysqli_stmt_execute($stmt);
}

header("Location: dashboard.php");
exit();
?>