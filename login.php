<?php
ini_set('session.gc_maxlifetime', 86400 * 7);
session_set_cookie_params([
    'lifetime' => 86400 * 7,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
include "connect.php";

$message = "";

if (isset($_POST['login'])) {

$email = trim($_POST['email']);
$password = $_POST['password'];

$sql = "SELECT * FROM users WHERE email = ?";
$stmt = mysqli_prepare($conn, $sql);

mysqli_stmt_bind_param($stmt, "s", $email);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

if ($row = mysqli_fetch_assoc($result)) {

if (password_verify($password, $row['password'])) {

$_SESSION['user_id'] = $row['id'];
$_SESSION['user_name'] = $row['full_name'];
$_SESSION['role'] = $row['role'];
$_SESSION['last_activity'] = time();

if ($row['role'] == 'admin') {
    header("Location: admin/dashboard.php");
} elseif ($row['role'] == 'therapist') {
    header("Location: therapist/dashboard.php");
} else {
    $redirect = isset($_GET['redirect']) ? $_GET['redirect'] : 'patient/dashboard.php';
    header("Location: " . $redirect);
}

exit();

} else {
$message = "Incorrect password. Please try again.";
}

} else {
$message = "Email not found. Please check your credentials.";
}
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login | Royal Care</title>
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

<style>
*{
margin:0;
padding:0;
box-sizing:border-box;
font-family:'Poppins',sans-serif;
}

body{
background:#F1F5F9;
overflow:auto;
}

.auth-container{
display:flex;
min-height:100vh;
}

.auth-left{
width:50%;
position:relative;

background:
linear-gradient(rgba(115, 92, 44, 0.77), rgba(30, 58, 95, 0.91)),
url('images/therapy.jpg');

background-size:cover;
background-position:center;

display:flex;
align-items:flex-end;
padding:70px;

animation: fadeInLeft 0.9s ease forwards;
opacity:0;
transform:translateX(-40px);
}

.brand-content{
position:relative;
z-index:2;
color:white;
}

.brand-badge{
display:inline-block;
padding:10px 20px;
border-radius:30px;
background:rgba(255,255,255,0.12);
margin-bottom:25px;
font-size:14px;
color:#E2E8F0;
}

.brand-content h1{
font-size:58px;
margin-bottom:20px;
}

.brand-content p{
max-width:520px;
color:#DCEFF7;
line-height:1.9;
}

.auth-right{
width:50%;
display:flex;
justify-content:center;
align-items:center;
padding:40px;

animation: slideIn 0.9s ease forwards;
opacity:0;
transform:translateX(40px);
}

.form-box{
width:100%;
max-width:430px;
background:white;
padding:50px;
border-radius:28px;
box-shadow:0 10px 40px rgba(15,23,42,0.06);
}

.form-box h2{
font-size:40px;
color:#0F172A;
margin-bottom:10px;
}

.subtitle{
color:#64748B;
margin-bottom:30px;
}

.input-group{
margin-bottom:22px;
}

.input-group label{
display:block;
margin-bottom:8px;
font-weight:600;
font-size:14px;
}

.input-group input{
width:100%;
height:58px;
border-radius:16px;
border:1px solid #CBD5E1;
padding:0 18px;
background:#F8FAFC;
}

.input-group input:focus{
border-color:#2D7EA3;
outline:none;
background:white;
}

.login-btn{
width:100%;
height:58px;
border:none;
border-radius:16px;
background:linear-gradient(135deg,#2D7EA3,#1E3A5F);
color:white;
font-weight:700;
cursor:pointer;
}

.message{
padding:16px;
border-radius:14px;
margin-bottom:24px;
background:#FEE2E2;
color:#B91C1C;
}

.bottom-text{
margin-top:28px;
text-align:center;
font-size:14px;
}

.bottom-text a{
color:#2D7EA3;
font-weight:700;
text-decoration:none;
}

.forgot-link{
text-align:center;
margin-bottom:30px;
margin-top:-15px;
}

.forgot-link a{
font-size:13px;
color:#2D7EA3;
text-decoration:none;
font-weight:600;
transition:0.3s;
}

.forgot-link a:hover{
color:#1E3A5F;
text-decoration:underline;
}

@keyframes slideIn{
to{
opacity:1;
transform:translateX(0);
}
}

@keyframes fadeInLeft{
to{
opacity:1;
transform:translateX(0);
}
}

@media(max-width:950px){
.auth-left{display:none;}
.auth-right{width:100%;}
}
</style>
</head>

<body>

<div class="auth-container">

<div class="auth-left">
    <div class="brand-content">
        <div class="brand-badge"> <i style="color: #FBBF24;" class="fas fa-star"> </i> Royal care Center</div>
        <h1>Welcome<br>Back</h1>
        <p>
            Log in to manage your appointments, therapy sessions,
            and track your recovery progress easily and securely.
        </p>
    </div>
</div>

<div class="auth-right">

    <div class="form-box">

        <h2>Login</h2>
        <p class="subtitle">Enter your account credentials</p>

        <?php if($message != "") { ?>
            <div class="message">
                <?php echo $message; ?>
            </div>
        <?php } ?>

        <form method="POST">

            <div class="input-group">
                <label>Email Address</label>
                <input type="email" name="email" required>
            </div>
            <div class="input-group">
                <label>Password</label>
                <input type="password" name="password" required>
            </div>
            <button type="submit" name="login" class="login-btn">
                Login
            </button>

        </form>

        <div class="bottom-text">
            Don't have an account?
            <a href="register.php">Create Account</a>
        </div>

    </div>

</div>

</div>

</body>
</html>