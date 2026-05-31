<?php
ini_set('session.gc_maxlifetime', 86400 * 7);
session_set_cookie_params([
    'lifetime' => 86400 * 7,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
session_unset();
session_destroy();
header("Location: login.php");
exit();
?>