<?php
$conn = mysqli_connect("localhost", "root", "", "royal-care");
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}
?>