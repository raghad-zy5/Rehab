<?php
session_start();
include "connect.php";

$message = "";
$messageType = "";

if (isset($_POST['register'])) {

    $name     = trim($_POST['name']);
    $email    = trim($_POST['email']);
    $phone    = trim($_POST['phone']);
    $password = $_POST['password'];

    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    $sql  = "INSERT INTO users (full_name, email, phone, password, role) 
             VALUES (?, ?, ?, ?, 'patient')";

    $stmt = mysqli_prepare($conn, $sql);

    if ($stmt) {

        $check = mysqli_fetch_assoc(mysqli_query(
            $conn,
            "SELECT id FROM users 
             WHERE email='" . mysqli_real_escape_string($conn, $email) . "' 
             OR phone='" . mysqli_real_escape_string($conn, $phone) . "' 
             LIMIT 1"
        ));

        if ($check) {

            $message     = "This email or phone number is already registered.";
            $messageType = "error";

        } else {

            mysqli_stmt_bind_param(
                $stmt,
                "ssss",
                $name,
                $email,
                $phone,
                $hashedPassword
            );

            if (!mysqli_stmt_execute($stmt)) {

                $error = mysqli_stmt_error($stmt);

                if (strpos($error, 'phone') !== false) {
                    $message = "This phone number is already registered.";
                } elseif (strpos($error, 'email') !== false) {
                    $message = "This email is already registered.";
                } else {
                    $message = "Registration failed. Please try again.";
                }

                $messageType = "error";

            } else {

                $new_id = mysqli_insert_id($conn);

                $_SESSION['user_id']   = $new_id;
                $_SESSION['user_name'] = $name;
                $_SESSION['role']      = 'patient';

                header("Location: patient/dashboard.php");
                exit();
            }

            mysqli_stmt_close($stmt);
        }

    } else {

        $message     = "Something went wrong. Please try again later.";
        $messageType = "error";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register | Royal Care</title>
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
*{ margin:0; padding:0; box-sizing:border-box; font-family:'Poppins',sans-serif; }
body{ background:#F1F5F9; overflow:auto; }
.auth-container{ display:flex; min-height:100vh; }
.auth-left{
  width:50%; position:relative;
  background: linear-gradient(rgba(115,92,44,0.77), rgba(30,58,95,0.91)), url('images/therapy.jpg');
  background-size:cover; background-position:center;
  display:flex; align-items:flex-end; padding:70px;
  animation: fadeInLeft 0.9s ease forwards; opacity:0; transform:translateX(-40px);
}
.brand-content{ position:relative; z-index:2; color:white; }
.brand-badge{ display:inline-block; padding:10px 20px; border-radius:30px; background:rgba(255,255,255,0.12); margin-bottom:25px; font-size:14px; color:#E2E8F0; }
.brand-content h1{ font-size:54px; margin-bottom:20px; }
.brand-content p{ color:#DCEFF7; line-height:1.9; max-width:520px; }
.auth-right{
  width:50%; display:flex; justify-content:center; align-items:center; padding:40px;
  animation: slideIn 0.9s ease forwards; opacity:0; transform:translateX(40px);
}
.form-box{ width:100%; max-width:430px; background:white; padding:50px; border-radius:28px; box-shadow:0 10px 40px rgba(15,23,42,0.06); }
.form-box h2{ font-size:38px; color:#0F172A; margin-bottom:10px; }
.subtitle{ color:#64748B; margin-bottom:25px; }
.message{ padding:14px; border-radius:12px; margin-bottom:20px; font-size:14px; font-weight:500; }
.message.error{ background:#FEE2E2; color:#B91C1C; }
.message.success{ background:#DCFCE7; color:#166534; }
.input-group{ margin-bottom:18px; }
.input-group label{ display:block; margin-bottom:8px; font-size:14px; font-weight:600; color:#1E293B; }
.input-group input{ width:100%; height:55px; border:1px solid #CBD5E1; border-radius:14px; padding:0 15px; background:#F8FAFC; transition:0.3s; }
.input-group input:focus{ outline:none; border-color:#2D7EA3; background:white; box-shadow:0 0 0 4px rgba(45,126,163,0.15); }
.register-btn{ width:100%; height:55px; border:none; border-radius:14px; background:linear-gradient(135deg,#2D7EA3,#1E3A5F); color:white; font-size:16px; font-weight:700; cursor:pointer; transition:0.3s; }
.register-btn:hover{ transform:translateY(-2px); box-shadow:0 15px 30px rgba(45,126,163,0.28); }
.bottom-text{ margin-top:22px; text-align:center; color:#64748B; font-size:14px; }
.bottom-text a{ color:#2D7EA3; font-weight:700; text-decoration:none; }
@keyframes slideIn{ to{ opacity:1; transform:translateX(0); } }
@keyframes fadeInLeft{ to{ opacity:1; transform:translateX(0); } }
@media(max-width:950px){ .auth-left{ display:none; } .auth-right{ width:100%; } }
</style>
</head>
<body>
<div class="auth-container">

<div class="auth-left">
    <div class="brand-content">
        <div class="brand-badge">
            <i style="color:#FBBF24;" class="fas fa-star"></i> Royal Care Center
        </div>
        <h1>Start<br>Your Journey</h1>
        <p>Join Royal Care to manage your appointments, physiotherapy sessions, and track your health progress easily in one place.</p>
    </div>
</div>

<div class="auth-right">
    <div class="form-box">

        <h2>Create Account</h2>
        <p class="subtitle">Start your rehabilitation journey with Royal Care</p>

        <?php if ($message != "") { ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo $message; ?>
            </div>
        <?php } ?>

        <form action="" method="POST">
            <div class="input-group">
                <label>Full Name</label>
                <input type="text" name="name" required>
            </div>
            <div class="input-group">
                <label>Email Address</label>
                <input type="email" name="email" required>
            </div>
            <div class="input-group">
                <label>Phone Number</label>
                <input type="text" name="phone" required>
            </div>
            <div class="input-group">
                <label>Password</label>
                <input type="password" name="password" required>
            </div>
            <button type="submit" name="register" class="register-btn">Get Started</button>
        </form>

        <div class="bottom-text">
            Already have an account? <a href="login.php">Login</a>
        </div>

    </div>
</div>

</div>
</body>
</html>