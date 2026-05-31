<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'patient') {
    header("Location: ../login.php");
    exit();
}

include "../init.php";

$user_id = $_SESSION['user_id'];



$sql = "SELECT * FROM users WHERE id = ?";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$user = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);



$sql2 = "SELECT * FROM appointments 
         WHERE patient_id = ? 
         ORDER BY appointment_date DESC, start_time DESC";
$stmt2 = mysqli_prepare($conn, $sql2);
mysqli_stmt_bind_param($stmt2, "i", $user_id);
mysqli_stmt_execute($stmt2);
$appts_result = mysqli_stmt_get_result($stmt2);
mysqli_stmt_close($stmt2);

$upcoming = [];
$past = [];

$today = date('Y-m-d');

while ($row = mysqli_fetch_assoc($appts_result)) {

    if ($row['appointment_date'] >= $today && $row['status'] != 'cancelled') {
        $upcoming[] = $row;
    } else {
        $past[] = $row;
    }
}


$sql3 = "SELECT m.*, u.full_name AS sender_name
         FROM messages m
         JOIN users u ON m.sender_id = u.id
         WHERE m.receiver_id = ?
            OR m.send_to_all = 1
            OR m.role_target = 'patient'
         ORDER BY m.sent_at DESC";

$stmt3 = mysqli_prepare($conn, $sql3);
mysqli_stmt_bind_param($stmt3, "i", $user_id);
mysqli_stmt_execute($stmt3);

$result3 = mysqli_stmt_get_result($stmt3);

$messages = [];

while ($row = mysqli_fetch_assoc($result3)) {
    $messages[] = $row;
}

mysqli_stmt_close($stmt3);



$sql_unread = "SELECT COUNT(*) as c
               FROM messages
               WHERE (
                    receiver_id = ?
                    OR send_to_all = 1
                    OR role_target = 'patient'
               )
               AND is_read = 0";

$stmt_unread = mysqli_prepare($conn, $sql_unread);
mysqli_stmt_bind_param($stmt_unread, "i", $user_id);
mysqli_stmt_execute($stmt_unread);

$result_unread = mysqli_stmt_get_result($stmt_unread);
$unread_data = mysqli_fetch_assoc($result_unread);

$unread_count = $unread_data['c'];

mysqli_stmt_close($stmt_unread);



$ann_result = mysqli_query($conn,
    "SELECT ann.*, u.full_name AS author
     FROM announcements ann
     JOIN users u ON ann.created_by = u.id
     ORDER BY ann.created_at DESC
     LIMIT 10"
);

$announcements = [];

while ($row = mysqli_fetch_assoc($ann_result)) {
    $announcements[] = $row;
}



$sql_rem = "SELECT r.*, a.service_name, a.appointment_date, a.start_time
            FROM reminders r
            JOIN appointments a ON r.appointment_id = a.id
            WHERE r.patient_id = ?
            ORDER BY r.created_at DESC
            LIMIT 20";

$stmt_rem = mysqli_prepare($conn, $sql_rem);
mysqli_stmt_bind_param($stmt_rem, "i", $user_id);
mysqli_stmt_execute($stmt_rem);

$result_rem = mysqli_stmt_get_result($stmt_rem);

$reminders = [];

while ($row = mysqli_fetch_assoc($result_rem)) {
    $reminders[] = $row;
}

mysqli_stmt_close($stmt_rem);


$sql_remunread = "SELECT COUNT(*) as c
                  FROM reminders
                  WHERE patient_id = ?
                  AND is_read = 0";

$stmt_remunread = mysqli_prepare($conn, $sql_remunread);
mysqli_stmt_bind_param($stmt_remunread, "i", $user_id);
mysqli_stmt_execute($stmt_remunread);

$result_remunread = mysqli_stmt_get_result($stmt_remunread);
$rem_data = mysqli_fetch_assoc($result_remunread);

$rem_unread = $rem_data['c'];

mysqli_stmt_close($stmt_remunread);


if (isset($_GET['tab'])) {

    if ($_GET['tab'] == 'messages') {

        $sql_mark = "UPDATE messages
                     SET is_read = 1
                     WHERE (
                            receiver_id = ?
                            OR send_to_all = 1
                            OR role_target = 'patient'
                     )
                     AND is_read = 0";

        $s = mysqli_prepare($conn, $sql_mark);

        mysqli_stmt_bind_param($s, "i", $user_id);
        mysqli_stmt_execute($s);

        mysqli_stmt_close($s);
    }

    if ($_GET['tab'] == 'reminders') {

        $sql_mark2 = "UPDATE reminders
                      SET is_read = 1
                      WHERE patient_id = ?
                      AND is_read = 0";

        $s2 = mysqli_prepare($conn, $sql_mark2);

        mysqli_stmt_bind_param($s2, "i", $user_id);
        mysqli_stmt_execute($s2);

        mysqli_stmt_close($s2);
    }
}


$first_name = explode(' ', $user['full_name'])[0];

$avatar_letter = strtoupper(substr($user['full_name'], 0, 1));

$active_tab = $_GET['tab'] ?? 'appointments';

$total_notif = $unread_count + $rem_unread;

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Dashboard | Royal Care</title>
<link rel="icon" type="image/x-icon" href="../images/logo-removebg-preview.png">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../main.css">
<style>

.dash-layout {
    display: flex;
    max-width: 1300px;
    margin: 40px auto 60px;
    padding: 0 3%;
    gap: 28px;
    align-items: flex-start;
}


.dash-sidebar {
    width: 260px;
    flex-shrink: 0;
    position: sticky;
    top: 100px;
}

.sidebar-profile {
    background: linear-gradient(145deg, #1E3A5F, #2D7EA3);
    border-radius: 22px;
    padding: 28px 20px;
    text-align: center;
    margin-bottom: 16px;
    position: relative;
    overflow: hidden;
}

.sidebar-profile::before {
    content: '';
    position: absolute;
    top: -40px; right: -40px;
    width: 120px; height: 120px;
    border-radius: 50%;
    background: rgba(255,255,255,0.06);
}

.sidebar-profile::after {
    content: '';
    position: absolute;
    bottom: -30px; left: -30px;
    width: 100px; height: 100px;
    border-radius: 50%;
    background: rgba(255,255,255,0.04);
}

.sidebar-avatar {
    width: 72px; height: 72px; border-radius: 50%;
    background: rgba(255,255,255,0.2);
    border: 3px solid rgba(255,255,255,0.4);
    display: flex; align-items: center; justify-content: center;
    font-size: 28px; color: white; font-weight: 700;
    margin: 0 auto 14px;
    position: relative; z-index: 1;
}

.sidebar-name {
    color: white; font-weight: 700;
    font-size: 15px; margin-bottom: 4px;
    position: relative; z-index: 1;
}

.sidebar-role {
    color: rgba(255,255,255,0.65);
    font-size: 12px;
    position: relative; z-index: 1;
}

.sidebar-stats {
    display: grid; grid-template-columns: 1fr 1fr;
    gap: 8px; margin-top: 16px;
    position: relative; z-index: 1;
}

.sidebar-stat {
    background: rgba(255,255,255,0.12);
    border-radius: 12px; padding: 10px 8px;
    text-align: center;
}

.sidebar-stat strong {
    display: block; color: white;
    font-size: 20px; font-weight: 700;
}

.sidebar-stat span {
    color: rgba(255,255,255,0.65);
    font-size: 10px;
}

/* NAV MENU */
.sidebar-nav {
    background: white; border-radius: 22px;
    padding: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.06);
    border: 1px solid #F1F5F9;
}

.nav-section-label {
    font-size: 10px; font-weight: 700; color: #94A3B8;
    text-transform: uppercase; letter-spacing: 1px;
    padding: 8px 12px 4px;
}

.nav-link {
    display: flex; align-items: center; gap: 12px;
    padding: 12px 14px; border-radius: 14px;
    color: #475569; font-size: 14px; font-weight: 500;
    cursor: pointer; transition: 0.2s; margin-bottom: 3px;
    border: none; background: transparent; width: 100%;
    font-family: 'Poppins', sans-serif; text-align: left;
    position: relative;
}

.nav-link:hover { background: #F8FAFC; color: #0F172A; }

.nav-link.active {
    background: linear-gradient(135deg, rgba(92,169,130,0.15), rgba(30,58,95,0.08));
    color: #1E3A5F; font-weight: 600;
}

.nav-link.active::before {
    content: '';
    position: absolute; left: 0; top: 20%; bottom: 20%;
    width: 4px; border-radius: 999px;
    background: linear-gradient(#5ca982, #1E3A5F);
}

.nav-icon {
    width: 36px; height: 36px; border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    font-size: 15px; flex-shrink: 0; transition: 0.2s;
}

.nav-link .nav-icon { background: #F1F5F9; color: #64748B; }
.nav-link.active .nav-icon { background: linear-gradient(135deg,#5ca982,#1E3A5F); color: white; }
.nav-link:hover .nav-icon { background: #E2E8F0; color: #0F172A; }

.nav-badge {
    margin-left: auto; background: #E11D48; color: white;
    font-size: 10px; font-weight: 700;
    padding: 2px 7px; border-radius: 999px; min-width: 20px;
    text-align: center;
}

.nav-link.active .nav-badge { background: #1E3A5F; }

.sidebar-book-btn {
    display: flex; align-items: center; justify-content: center; gap: 8px;
    width: 100%; padding: 13px;
    margin-top: 12px; border-radius: 14px;
    background: linear-gradient(135deg, #5ca982, #1E3A5F);
    color: white; text-decoration: none;
    font-weight: 600; font-size: 14px; transition: 0.3s;
    border: none; cursor: pointer; font-family: 'Poppins',sans-serif;
}
.sidebar-book-btn:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(92,169,130,0.35); }

/* ============================================================
   MAIN CONTENT
============================================================ */
.dash-main { flex: 1; min-width: 0; }

.dash-header {
    display: flex; justify-content: space-between; align-items: center;
    margin-bottom: 24px; flex-wrap: wrap; gap: 12px;
}
.dash-header h1 { font-size: 22px; color: #0F172A; font-weight: 700; }
.dash-header p  { color: #64748B; font-size: 13px; margin-top: 3px; }

/* STATS ROW */
.stats-row {
    display: grid; grid-template-columns: repeat(3,1fr);
    gap: 14px; margin-bottom: 24px;
}
.stat-card {
    background: white; border-radius: 16px;
    padding: 18px; display: flex; align-items: center; gap: 14px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05); border: 1px solid #F1F5F9;
}
.stat-icon {
    width: 46px; height: 46px; border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 18px; flex-shrink: 0;
}
.stat-icon.blue  { background:#EFF6FF; color:#2563EB; }
.stat-icon.green { background:#F0FDF4; color:#16A34A; }
.stat-icon.amber { background:#FFFBEB; color:#D97706; }
.stat-card h3 { font-size: 22px; color:#0F172A; font-weight:700; margin:0; }
.stat-card p  { color:#64748B; font-size:12px; margin:0; }

/* TAB SECTION */
.tab-section { display: none; }
.tab-section.active { display: block; animation: fadeIn 0.3s ease; }
@keyframes fadeIn { from{opacity:0;transform:translateY(6px)} to{opacity:1;transform:translateY(0)} }

/* SECTION HEADER */
.section-header {
    display: flex; justify-content: space-between; align-items: center;
    margin-bottom: 18px; flex-wrap: wrap; gap: 10px;
}
.section-title {
    font-size: 17px; font-weight: 700; color: #0F172A;
    display: flex; align-items: center; gap: 10px;
}
.section-title::before {
    content: ''; width: 4px; height: 20px;
    background: linear-gradient(#5ca982,#1E3A5F);
    border-radius: 999px; flex-shrink: 0;
}

/* SUB TABS */
.sub-tabs { display:flex; gap:8px; margin-bottom:16px; }
.sub-tab {
    padding: 7px 16px; border-radius: 10px;
    border: 1px solid #CBD5E1; background: white;
    color: #64748B; font-size: 13px; font-weight: 600;
    cursor: pointer; transition: 0.2s;
    font-family: 'Poppins',sans-serif;
}
.sub-tab:hover { border-color:#5ca982; color:#5ca982; }
.sub-tab.active { background:linear-gradient(135deg,#5ca982,#1E3A5F); border-color:transparent; color:white; }

/* APPOINTMENT CARD */
.appt-card {
    background: white; border-radius: 16px;
    padding: 18px 20px; margin-bottom: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    display: flex; align-items: center; justify-content: space-between;
    gap: 14px; border: 1px solid #F1F5F9; transition: 0.25s;
}
.appt-card:hover { border-color:#5ca982; box-shadow:0 6px 20px rgba(92,169,130,0.1); }
.appt-info { display:flex; align-items:center; gap:14px; flex:1; }
.appt-icon {
    width:44px; height:44px; border-radius:12px;
    background:#F0FDF4; color:#5ca982;
    display:flex; align-items:center; justify-content:center;
    font-size:16px; flex-shrink:0;
}
.appt-service { font-weight:600; color:#0F172A; font-size:14px; }
.appt-meta    { color:#64748B; font-size:12px; margin-top:3px; }
.appt-actions { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }

/* BADGES */
.badge { padding:4px 10px; border-radius:999px; font-size:11px; font-weight:600; white-space:nowrap; }
.badge.pending   { background:#FEF9C3; color:#854D0E; }
.badge.confirmed { background:#DCFCE7; color:#166534; }
.badge.completed { background:#F1F5F9; color:#475569; }
.badge.cancelled { background:#FEE2E2; color:#B91C1C; }

/* BUTTONS */
.btn-sm {
    padding:7px 13px; border-radius:9px;
    font-size:12px; font-weight:600; cursor:pointer;
    transition:0.2s; font-family:'Poppins',sans-serif;
    display:inline-flex; align-items:center; gap:5px;
}
.btn-outline { border:1px solid #CBD5E1; background:white; color:#475569; }
.btn-outline:hover { border-color:#5ca982; color:#5ca982; }
.btn-danger  { border:1px solid #FEE2E2; background:white; color:#B91C1C; }
.btn-danger:hover { background:#FEE2E2; }

/* REMINDER CARD */
.reminder-card {
    background: white; border-radius: 16px;
    padding: 16px 20px; margin-bottom: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    border: 1px solid #F1F5F9;
    display: flex; gap: 14px; align-items: flex-start;
    transition: 0.25s;
}
.reminder-card.unread { border-left: 4px solid #5ca982; background: #F0FDF4; }
.reminder-card:hover  { box-shadow: 0 4px 16px rgba(0,0,0,0.08); }

.reminder-icon {
    width: 40px; height: 40px; border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 16px; flex-shrink: 0;
}
.reminder-icon.confirmation { background:#DCFCE7; color:#16A34A; }
.reminder-icon.reminder     { background:#EFF6FF; color:#2563EB; }
.reminder-icon.cancellation { background:#FEE2E2; color:#B91C1C; }
.reminder-icon.reschedule   { background:#FFFBEB; color:#D97706; }

.reminder-content { flex: 1; }
.reminder-title {
    font-weight: 600; color: #0F172A; font-size: 13px;
    margin-bottom: 4px; display:flex; align-items:center; gap:8px;
}
.unread-dot {
    width: 7px; height: 7px; border-radius: 50%;
    background: #5ca982; flex-shrink: 0;
}
.reminder-msg  { font-size: 13px; color: #475569; line-height: 1.5; }
.reminder-time { font-size: 11px; color: #94A3B8; margin-top: 6px; }

/* MESSAGE CARD */
.msg-card {
    background: white; border-radius: 16px;
    padding: 16px 20px; margin-bottom: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    border: 1px solid #F1F5F9; cursor: pointer; transition: 0.25s;
}
.msg-card.unread { border-left: 4px solid #2563EB; background: #EFF6FF; }
.msg-card:hover  { border-color:#5ca982; box-shadow:0 4px 16px rgba(0,0,0,0.08); }
.msg-top { display:flex; justify-content:space-between; align-items:flex-start; gap:12px; margin-bottom:8px; }
.msg-sender-info { display:flex; align-items:center; gap:10px; }
.msg-avatar {
    width:36px; height:36px; border-radius:10px;
    background:linear-gradient(135deg,#5ca982,#1E3A5F);
    display:flex; align-items:center; justify-content:center;
    color:white; font-weight:700; font-size:14px; flex-shrink:0;
}
.msg-sender-name { font-weight:600; color:#0F172A; font-size:13px; }
.msg-sender-type { font-size:11px; color:#64748B; }
.msg-time-small  { font-size:11px; color:#94A3B8; white-space:nowrap; }
.msg-subject  { font-weight:600; color:#0F172A; font-size:13px; margin-bottom:4px; }
.msg-preview  { font-size:12px; color:#475569; }

/* ANN CARD */
.ann-card {
    background: white; border-radius: 16px;
    padding: 18px 20px; margin-bottom: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    border: 1px solid #F1F5F9; border-left: 4px solid #D97706;
}
.ann-badge {
    display:inline-flex; align-items:center; gap:5px;
    background:#FFFBEB; color:#D97706;
    padding:3px 10px; border-radius:999px;
    font-size:11px; font-weight:600; margin-bottom:10px;
}
.ann-card h4 { font-size:14px; font-weight:700; color:#0F172A; margin-bottom:8px; }
.ann-card p  { font-size:13px; color:#475569; line-height:1.6; }
.ann-time    { font-size:11px; color:#94A3B8; margin-top:8px; display:flex; align-items:center; gap:5px; }

/* PROFILE */
.profile-card {
    background:white; border-radius:18px; padding:26px;
    box-shadow:0 2px 10px rgba(0,0,0,0.05); border:1px solid #F1F5F9;
}
.profile-hero {
    display:flex; align-items:center; gap:18px;
    margin-bottom:22px; padding-bottom:20px; border-bottom:1px solid #F1F5F9;
}
.profile-avatar-lg {
    width:72px; height:72px; border-radius:18px;
    background:linear-gradient(135deg,#5ca982,#1E3A5F);
    display:flex; align-items:center; justify-content:center;
    font-size:28px; color:white; font-weight:700; flex-shrink:0;
}
.profile-name { font-size:19px; font-weight:700; color:#0F172A; }
.profile-role { color:#5ca982; font-size:13px; font-weight:600; margin-top:3px; }
.profile-grid { display:grid; grid-template-columns:repeat(2,1fr); gap:16px; }
.profile-field label {
    display:block; font-size:11px; color:#64748B; font-weight:600;
    margin-bottom:5px; text-transform:uppercase; letter-spacing:0.5px;
}
.profile-field p { font-size:14px; color:#0F172A; font-weight:500; }

/* EMPTY */
.empty {
    text-align:center; padding:50px 20px; color:#64748B;
    background:white; border-radius:16px;
    box-shadow:0 2px 10px rgba(0,0,0,0.05); border:1px solid #F1F5F9;
}
.empty i { font-size:36px; margin-bottom:12px; color:#CBD5E1; display:block; }
.empty p  { font-size:13px; line-height:1.6; }

/* MODAL */
.modal-overlay {
    display:none; position:fixed; inset:0;
    background:rgba(0,0,0,0.45); z-index:2000;
    align-items:center; justify-content:center;
}
.modal-overlay.show { display:flex; }
.modal {
    background:white; border-radius:22px; padding:26px;
    width:100%; max-width:500px; margin:16px;
    box-shadow:0 20px 60px rgba(0,0,0,0.15);
    max-height:90vh; overflow-y:auto;
}
.modal h3 { font-size:17px; color:#0F172A; margin-bottom:16px; font-weight:700; }
.modal-row {
    display:flex; justify-content:space-between;
    padding:10px 0; border-bottom:1px solid #F9FAFB;
    font-size:13px; gap:12px;
}
.modal-row span:first-child { color:#64748B; }
.modal-row span:last-child  { font-weight:600; color:#0F172A; text-align:right; }
.modal-notes {
    margin-top:14px; padding:14px; background:#F0FDF4;
    border-radius:12px; font-size:13px; color:#166534;
    line-height:1.7; border:1px solid #BBF7D0;
}
.modal-notes h4 { color:#166534; margin-bottom:6px; font-size:13px; }
.modal-close {
    width:100%; margin-top:16px; padding:11px; border:none;
    border-radius:12px; background:#F1F5F9; color:#475569;
    font-weight:600; cursor:pointer; font-size:13px;
    font-family:'Poppins',sans-serif; transition:0.2s;
}
.modal-close:hover { background:#E2E8F0; }
.modal-msg-sender {
    display:flex; align-items:center; gap:12px;
    padding:14px; background:#F8FAFC; border-radius:12px; margin-bottom:14px;
}
.modal-msg-avatar {
    width:42px; height:42px; border-radius:12px;
    background:linear-gradient(135deg,#5ca982,#1E3A5F);
    display:flex; align-items:center; justify-content:center;
    color:white; font-weight:700; font-size:17px;
}
.modal-msg-body {
    background:#F8FAFC; border-radius:12px; padding:14px;
    font-size:13px; color:#374151; line-height:1.7; white-space:pre-wrap;
}

/* NAVBAR PROFILE */
.profile-nav-wrapper { position:relative; }
.profile-nav-btn {
    display:flex; align-items:center; gap:8px;
    background:#5ca982; color:white !important;
    padding:8px 14px; border-radius:10px; font-weight:600;
    font-size:0.8rem; cursor:pointer; text-transform:uppercase;
    border:none; font-family:'Poppins',sans-serif; transition:0.3s; position:relative;
}
.profile-nav-btn:hover { background:#4a9070 !important; }
.profile-avatar-sm {
    width:28px; height:28px; border-radius:50%;
    background:rgba(255,255,255,0.3);
    display:flex; align-items:center; justify-content:center;
    font-weight:700; font-size:13px;
}
.notif-bubble {
    position:absolute; top:-5px; right:-5px;
    background:#E11D48; color:white;
    width:18px; height:18px; border-radius:50%;
    font-size:10px; font-weight:700;
    display:flex; align-items:center; justify-content:center;
}
.profile-dropdown {
    position:absolute; top:calc(100% + 10px); right:0;
    background:white; width:220px;
    box-shadow:0 10px 30px rgba(0,0,0,0.15);
    border-radius:16px; opacity:0; visibility:hidden;
    transform:translateY(-8px); transition:0.3s;
    padding:10px; z-index:999;
}
.profile-nav-wrapper.open .profile-dropdown { opacity:1; visibility:visible; transform:translateY(0); }
.profile-dropdown-header { padding:12px; border-bottom:1px solid #F1F5F9; margin-bottom:8px; }
.profile-dropdown-header strong { display:block; font-size:14px; color:#0F172A; }
.profile-dropdown-header span  { font-size:12px; color:#64748B; }
.dropdown-item {
    display:flex; align-items:center; gap:10px;
    padding:10px 12px; border-radius:10px; color:#475569;
    font-size:13px; text-decoration:none; transition:0.2s; cursor:pointer;
    border:none; background:none; width:100%; font-family:'Poppins',sans-serif;
}
.dropdown-item:hover { background:#F8FAFC; color:#0F172A; }
.dropdown-item.danger { color:#B91C1C; }
.dropdown-item.danger:hover { background:#FEE2E2; }
.dropdown-notif {
    margin-left:auto; background:#E11D48; color:white;
    font-size:10px; font-weight:700; padding:1px 6px; border-radius:999px;
}

@media(max-width:900px) {
    .dash-layout { flex-direction:column; }
    .dash-sidebar { width:100%; position:static; }
    .sidebar-nav { display:grid; grid-template-columns:repeat(2,1fr); }
    .nav-section-label { display:none; }
    .stats-row { grid-template-columns:1fr 1fr; }
}
@media(max-width:480px) {
    .stats-row { grid-template-columns:1fr; }
    .profile-grid { grid-template-columns:1fr; }
}
</style>
</head>
<body>

<div class="dash-layout">

    <!-- ===== SIDEBAR ===== -->
    <div class="dash-sidebar">

        <!-- Profile Card -->
        <div class="sidebar-profile">
            <div class="sidebar-avatar"><?= $avatar_letter ?></div>
            <div class="sidebar-name"><?= htmlspecialchars($user['full_name']) ?></div>
            <div class="sidebar-role"><i class="fas fa-user-injured"></i> Patient</div>
            <div class="sidebar-stats">
                <div class="sidebar-stat">
                    <strong><?= count($upcoming) ?></strong>
                    <span>Upcoming</span>
                </div>
                <div class="sidebar-stat">
                    <strong><?= count(array_filter($past, fn($a)=>$a['status']=='completed')) ?></strong>
                    <span>Completed</span>
                </div>
            </div>
        </div>

        <!-- Nav Menu -->
        <div class="sidebar-nav">
            <div class="nav-section-label">Main</div>

            <button class="nav-link <?= $active_tab=='appointments'?'active':'' ?>"
                    onclick="switchTab('appointments')" id="nav-appointments">
                <div class="nav-icon"><i class="fas fa-calendar-check"></i></div>
                <span>My Appointments</span>
            </button>

            <div class="nav-section-label" style="margin-top:8px;">Notifications</div>

            <button class="nav-link <?= $active_tab=='reminders'?'active':'' ?>"
                    onclick="switchTab('reminders')" id="nav-reminders">
                <div class="nav-icon"><i class="fas fa-bell"></i></div>
                <span>Reminders</span>
                <?php if($rem_unread > 0): ?>
                <span class="nav-badge"><?= $rem_unread ?></span>
                <?php endif; ?>
            </button>

            <button class="nav-link <?= $active_tab=='messages'?'active':'' ?>"
                    onclick="switchTab('messages')" id="nav-messages">
                <div class="nav-icon"><i class="fas fa-envelope"></i></div>
                <span>Messages</span>
                <?php if($unread_count > 0): ?>
                <span class="nav-badge"><?= $unread_count ?></span>
                <?php endif; ?>
            </button>

            <button class="nav-link <?= $active_tab=='news'?'active':'' ?>"
                    onclick="switchTab('news')" id="nav-news">
                <div class="nav-icon"><i class="fas fa-bullhorn"></i></div>
                <span>News & Updates</span>
                <?php if(count($announcements) > 0): ?>
                <span class="nav-badge" style="background:#D97706;"><?= count($announcements) ?></span>
                <?php endif; ?>
            </button>

            <div class="nav-section-label" style="margin-top:8px;">Account</div>

            <button class="nav-link <?= $active_tab=='profile'?'active':'' ?>"
                    onclick="switchTab('profile')" id="nav-profile">
                <div class="nav-icon"><i class="fas fa-user"></i></div>
                <span>My Profile</span>
            </button>

            <a href="../logout.php" class="nav-link" style="color:#B91C1C;">
                <div class="nav-icon" style="background:#FEE2E2;color:#B91C1C;"><i class="fas fa-sign-out-alt"></i></div>
                <span>Logout</span>
            </a>

            <a href="../booking.php" class="sidebar-book-btn">
                <i class="fas fa-plus"></i> Book Appointment
            </a>
        </div>
    </div>

    <!-- ===== MAIN ===== -->
    <div class="dash-main">

        <!-- Header -->
        <div class="dash-header">
            <div>
                <h1>Welcome back, <?= htmlspecialchars($first_name) ?>! 👋</h1>
                <p><?= date('l, d F Y') ?></p>
            </div>
        </div>

        <!-- Stats Row -->
        <div class="stats-row">
            <div class="stat-card">
                <div class="stat-icon blue"><i class="fas fa-calendar"></i></div>
                <div><h3><?= count($upcoming) ?></h3><p>Upcoming Appointments</p></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green"><i class="fas fa-check-circle"></i></div>
                <div><h3><?= count(array_filter($past, fn($a)=>$a['status']=='completed')) ?></h3><p>Completed Sessions</p></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon amber"><i class="fas fa-bell"></i></div>
                <div><h3><?= $total_notif ?></h3><p>Unread Notifications</p></div>
            </div>
        </div>

        <!-- ===== APPOINTMENTS ===== -->
        <div id="tab-appointments" class="tab-section <?= $active_tab=='appointments'?'active':'' ?>">
            <div class="section-header">
                <div class="section-title">My Appointments</div>
            </div>
            <div class="sub-tabs">
                <button class="sub-tab active" id="sub-upcoming" onclick="switchSub('upcoming')">
                    Upcoming (<?= count($upcoming) ?>)
                </button>
                <button class="sub-tab" id="sub-past" onclick="switchSub('past')">
                    Past (<?= count($past) ?>)
                </button>
            </div>

            <div id="subtab-upcoming">
                <?php if(empty($upcoming)): ?>
                <div class="empty"><i class="fas fa-calendar-times"></i><p>No upcoming appointments.<br>Book your first session now!</p></div>
                <?php else: foreach($upcoming as $a): ?>
                <div class="appt-card">
                    <div class="appt-info">
                        <div class="appt-icon"><i class="fas fa-stethoscope"></i></div>
                        <div>
                            <div class="appt-service"><?= htmlspecialchars($a['service_name']) ?></div>
                            <div class="appt-meta">
                                <i class="fas fa-calendar"></i> <?= date('D, d M Y', strtotime($a['appointment_date'])) ?>
                                &nbsp;|&nbsp; <i class="fas fa-clock"></i> <?= date('g:i A', strtotime($a['start_time'])) ?>
                                &nbsp;|&nbsp; <?= $a['duration_minutes'] ?> min
                            </div>
                        </div>
                    </div>
                    <div class="appt-actions">
                        <span class="badge <?= $a['status'] ?>"><?= ucfirst($a['status']) ?></span>
                        <button class="btn-sm btn-outline" onclick="openApptModal(<?= $a['id'] ?>)">
                            <i class="fas fa-eye"></i> Details
                        </button>
                        <?php if($a['status']=='pending'): ?>
                        <form method="POST" action="cancel_appointment.php" style="display:inline;">
                            <input type="hidden" name="appointment_id" value="<?= $a['id'] ?>">
                            <button type="submit" class="btn-sm btn-danger"
                                onclick="return confirm('Cancel this appointment?')">
                                <i class="fas fa-times"></i> Cancel
                            </button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; endif; ?>
            </div>

            <div id="subtab-past" style="display:none;">
                <?php if(empty($past)): ?>
                <div class="empty"><i class="fas fa-history"></i><p>No past appointments yet.</p></div>
                <?php else: foreach($past as $a): ?>
                <div class="appt-card">
                    <div class="appt-info">
                        <div class="appt-icon"><i class="fas fa-stethoscope"></i></div>
                        <div>
                            <div class="appt-service"><?= htmlspecialchars($a['service_name']) ?></div>
                            <div class="appt-meta">
                                <i class="fas fa-calendar"></i> <?= date('D, d M Y', strtotime($a['appointment_date'])) ?>
                                &nbsp;|&nbsp; <i class="fas fa-clock"></i> <?= date('g:i A', strtotime($a['start_time'])) ?>
                            </div>
                        </div>
                    </div>
                    <div class="appt-actions">
                        <span class="badge <?= $a['status'] ?>"><?= ucfirst($a['status']) ?></span>
                        <button class="btn-sm btn-outline" onclick="openApptModal(<?= $a['id'] ?>)">
                            <i class="fas fa-eye"></i> Details
                        </button>
                    </div>
                </div>
                <?php endforeach; endif; ?>
            </div>
        </div>

        <!-- ===== REMINDERS ===== -->
        <div id="tab-reminders" class="tab-section <?= $active_tab=='reminders'?'active':'' ?>">
            <div class="section-header">
                <div class="section-title">
                    Reminders & Notifications
                    <?php if($rem_unread > 0): ?>
                    <span style="font-size:12px;color:#5ca982;font-weight:500;"><?= $rem_unread ?> new</span>
                    <?php endif; ?>
                </div>
            </div>

            <?php if(empty($reminders)): ?>
            <div class="empty">
                <i class="fas fa-bell-slash"></i>
                <p>No reminders yet.<br>You'll receive reminders here when you have upcoming appointments.</p>
            </div>
            <?php else: ?>

            <?php
            $icons = [
                'confirmation' => 'fa-check-circle',
                'reminder'     => 'fa-bell',
                'cancellation' => 'fa-times-circle',
                'reschedule'   => 'fa-calendar-alt',
            ];
            $labels = [
                'confirmation' => 'Booking Confirmed',
                'reminder'     => 'Appointment Reminder',
                'cancellation' => 'Appointment Cancelled',
                'reschedule'   => 'Appointment Rescheduled',
            ];
            foreach($reminders as $rem): ?>
            <div class="reminder-card <?= !$rem['is_read'] ? 'unread' : '' ?>">
                <div class="reminder-icon <?= $rem['reminder_type'] ?>">
                    <i class="fas <?= $icons[$rem['reminder_type']] ?? 'fa-bell' ?>"></i>
                </div>
                <div class="reminder-content">
                    <div class="reminder-title">
                        <?php if(!$rem['is_read']): ?><div class="unread-dot"></div><?php endif; ?>
                        <?= $labels[$rem['reminder_type']] ?? 'Notification' ?>
                    </div>
                    <div class="reminder-msg"><?= htmlspecialchars($rem['message']) ?></div>
                    <div class="reminder-time">
                        <i class="fas fa-calendar"></i>
                        <?= htmlspecialchars($rem['service_name']) ?>
                        — <?= date('D, d M Y', strtotime($rem['appointment_date'])) ?>
                        at <?= date('g:i A', strtotime($rem['start_time'])) ?>
                        &nbsp;·&nbsp;
                        <?= date('d M Y, g:i A', strtotime($rem['created_at'])) ?>
                    </div>
                </div>
            </div>
            <?php endforeach; endif; ?>
        </div>

        <!-- ===== MESSAGES ===== -->
        <div id="tab-messages" class="tab-section <?= $active_tab=='messages'?'active':'' ?>">
            <div class="section-header">
                <div class="section-title">Messages from Royal Care</div>
            </div>

            <?php if(empty($messages)): ?>
            <div class="empty">
                <i class="fas fa-envelope-open"></i>
                <p>No messages yet.<br>Messages from the admin will appear here.</p>
            </div>
            <?php else: foreach($messages as $msg): ?>
            <div class="msg-card <?= !$msg['is_read'] ? 'unread' : '' ?>"
                 onclick="openMsgModal(<?= htmlspecialchars(json_encode($msg)) ?>)">
                <div class="msg-top">
                    <div class="msg-sender-info">
                        <div class="msg-avatar"><?= strtoupper(substr($msg['sender_name'],0,1)) ?></div>
                        <div>
                            <div class="msg-sender-name"><?= htmlspecialchars($msg['sender_name']) ?></div>
                            <div class="msg-sender-type">
                                <?php
                                if($msg['send_to_all']) echo 'Sent to everyone';
                                elseif($msg['role_target']=='patient') echo 'Sent to all patients';
                                else echo 'Sent to you';
                                ?>
                            </div>
                        </div>
                    </div>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <?php if(!$msg['is_read']): ?><div class="unread-dot" style="width:7px;height:7px;border-radius:50%;background:#2563EB;"></div><?php endif; ?>
                        <div class="msg-time-small"><?= date('d M Y', strtotime($msg['sent_at'])) ?></div>
                    </div>
                </div>
                <div class="msg-subject"><?= htmlspecialchars($msg['subject'] ?? 'Message') ?></div>
                <div class="msg-preview"><?= htmlspecialchars(substr($msg['content'],0,100)) ?>...</div>
            </div>
            <?php endforeach; endif; ?>
        </div>

        <!-- ===== NEWS ===== -->
        <div id="tab-news" class="tab-section <?= $active_tab=='news'?'active':'' ?>">
            <div class="section-header">
                <div class="section-title">News & Announcements</div>
            </div>

            <?php if(empty($announcements)): ?>
            <div class="empty">
                <i class="fas fa-newspaper"></i>
                <p>No announcements yet.<br>Stay tuned for updates from Royal Care Center!</p>
            </div>
            <?php else: foreach($announcements as $ann): ?>
            <div class="ann-card">
                <div class="ann-badge"><i class="fas fa-bullhorn"></i> Royal Care Center</div>
                <h4><?= htmlspecialchars($ann['title']) ?></h4>
                <p><?= nl2br(htmlspecialchars($ann['content'])) ?></p>
                <div class="ann-time">
                    <i class="fas fa-clock"></i>
                    <?= date('d M Y, g:i A', strtotime($ann['created_at'])) ?>
                </div>
            </div>
            <?php endforeach; endif; ?>
        </div>

        <!-- ===== PROFILE ===== -->
        <div id="tab-profile" class="tab-section <?= $active_tab=='profile'?'active':'' ?>">
            <div class="section-header">
                <div class="section-title">My Profile</div>
            </div>
            <div class="profile-card">
                <div class="profile-hero">
                    <div class="profile-avatar-lg"><?= $avatar_letter ?></div>
                    <div>
                        <div class="profile-name"><?= htmlspecialchars($user['full_name']) ?></div>
                        <div class="profile-role"><i class="fas fa-user-injured"></i> Patient</div>
                    </div>
                </div>
                <div class="profile-grid">
                    <div class="profile-field">
                        <label><i class="fas fa-user"></i> Full Name</label>
                        <p><?= htmlspecialchars($user['full_name']) ?></p>
                    </div>
                    <div class="profile-field">
                        <label><i class="fas fa-envelope"></i> Email</label>
                        <p><?= htmlspecialchars($user['email']) ?></p>
                    </div>
                    <div class="profile-field">
                        <label><i class="fas fa-phone"></i> Phone</label>
                        <p><?= htmlspecialchars($user['phone']) ?></p>
                    </div>
                    <div class="profile-field">
                        <label><i class="fas fa-calendar-plus"></i> Member Since</label>
                        <p><?= date('d M Y', strtotime($user['created_at'])) ?></p>
                    </div>
                    <div class="profile-field">
                        <label><i class="fas fa-calendar-check"></i> Total Appointments</label>
                        <p><?= count($upcoming) + count($past) ?></p>
                    </div>
                    <div class="profile-field">
                        <label><i class="fas fa-check"></i> Completed Sessions</label>
                        <p><?= count(array_filter($past, fn($a)=>$a['status']=='completed')) ?></p>
                    </div>
                </div>
            </div>
        </div>

    </div><!-- end dash-main -->
</div><!-- end dash-layout -->


<!-- APPOINTMENT MODAL -->
<div class="modal-overlay" id="apptModal" onclick="closeModal(event,'apptModal')">
    <div class="modal">
        <h3><i class="fas fa-calendar-check"></i> Appointment Details</h3>
        <div id="apptModalContent"></div>
        <button class="modal-close" onclick="document.getElementById('apptModal').classList.remove('show')">Close</button>
    </div>
</div>

<!-- MESSAGE MODAL -->
<div class="modal-overlay" id="msgModal" onclick="closeModal(event,'msgModal')">
    <div class="modal">
        <h3><i class="fas fa-envelope-open-text"></i> Message</h3>
        <div id="msgModalContent"></div>
        <button class="modal-close" onclick="document.getElementById('msgModal').classList.remove('show')">Close</button>
    </div>
</div>


<script>
const allAppts = <?= json_encode(array_values(array_merge($upcoming, $past))) ?>;

// ===== TAB SWITCHING =====5
function switchTab(tab) {
    document.querySelectorAll('.tab-section').forEach(s => s.classList.remove('active'));
    document.querySelectorAll('.nav-link').forEach(n => n.classList.remove('active'));

    document.getElementById('tab-' + tab).classList.add('active');
    const navEl = document.getElementById('nav-' + tab);
    if (navEl) navEl.classList.add('active');

    document.querySelector('.profile-nav-wrapper')?.classList.remove('open');

    // علّم مقروء
    if (tab === 'messages') {
        fetch('?tab=messages');
        document.querySelectorAll('.msg-card.unread').forEach(c => c.classList.remove('unread'));
        document.querySelectorAll('[id="nav-messages"] .nav-badge').forEach(b => b.remove());
        const bubble = document.querySelector('.notif-bubble');
        if(bubble) bubble.textContent = Math.max(0, parseInt(bubble.textContent||0) - <?= $unread_count ?>);
    }
    if (tab === 'reminders') {
        fetch('?tab=reminders');
        document.querySelectorAll('.reminder-card.unread').forEach(c => c.classList.remove('unread'));
        document.querySelectorAll('[id="nav-reminders"] .nav-badge').forEach(b => b.remove());
    }
}

// ===== SUB TABS =====
function switchSub(sub) {
    document.getElementById('subtab-upcoming').style.display = sub==='upcoming' ? 'block' : 'none';
    document.getElementById('subtab-past').style.display     = sub==='past'     ? 'block' : 'none';
    document.getElementById('sub-upcoming').classList.toggle('active', sub==='upcoming');
    document.getElementById('sub-past').classList.toggle('active',     sub==='past');
}

// ===== APPOINTMENT MODAL =====
function openApptModal(id) {
    const a = allAppts.find(x => x.id == id);
    if (!a) return;
    const colors = {pending:'#854D0E',confirmed:'#166534',completed:'#475569',cancelled:'#B91C1C'};
    document.getElementById('apptModalContent').innerHTML = `
        <div class="modal-row"><span>Service</span><span>${a.service_name}</span></div>
        <div class="modal-row"><span>Department</span><span>${a.department_id||'N/A'}</span></div>
        <div class="modal-row"><span>Date</span><span>${a.appointment_date}</span></div>
        <div class="modal-row"><span>Time</span><span>${a.start_time}</span></div>
        <div class="modal-row"><span>Duration</span><span>${a.duration_minutes} minutes</span></div>
        <div class="modal-row"><span>Price</span><span>${a.price} ILS</span></div>
        <div class="modal-row"><span>Insurance</span><span>${a.insurance_status=='yes'?'Has Insurance':'No Insurance'}</span></div>
        <div class="modal-row">
            <span>Status</span>
            <span style="color:${colors[a.status]};font-weight:700;">${a.status.charAt(0).toUpperCase()+a.status.slice(1)}</span>
        </div>
        ${a.notes ? `<div class="modal-notes"><h4><i class="fas fa-notes-medical"></i> Doctor's Notes</h4><p>${a.notes}</p></div>` : ''}
    `;
    document.getElementById('apptModal').classList.add('show');
}

// ===== MESSAGE MODAL =====
function openMsgModal(msg) {
    document.getElementById('msgModalContent').innerHTML = `
        <div class="modal-msg-sender">
            <div class="modal-msg-avatar">${msg.sender_name.charAt(0).toUpperCase()}</div>
            <div>
                <div style="font-weight:700;color:#0F172A;font-size:14px;">${msg.sender_name}</div>
                <div style="font-size:12px;color:#64748B;">${new Date(msg.sent_at).toLocaleDateString('en-GB',{day:'numeric',month:'long',year:'numeric'})}</div>
            </div>
        </div>
        <div style="font-weight:700;color:#0F172A;font-size:14px;margin-bottom:12px;">${msg.subject||'Message'}</div>
        <div class="modal-msg-body">${msg.content}</div>
    `;
    document.getElementById('msgModal').classList.add('show');
}

// ===== MODAL CLOSE =====
function closeModal(e, id) {
    if (e.target === document.getElementById(id)) document.getElementById(id).classList.remove('show');
}
document.addEventListener('keydown', e => {
    if (e.key==='Escape') document.querySelectorAll('.modal-overlay.show').forEach(m=>m.classList.remove('show'));
});

// ===== NAVBAR =====
function toggleProfileDropdown() {
    document.getElementById('profileWrapper').classList.toggle('open');
}
document.addEventListener('click', function(e) {
    const w = document.getElementById('profileWrapper');
    if (w && !w.contains(e.target)) w.classList.remove('open');
});
function toggleMobileMenu() {
    const nav = document.getElementById('navMenu');
    const icon = document.querySelector('.mobile-toggle i');
    nav.classList.toggle('active');
    icon.classList.replace(nav.classList.contains('active')?'fa-bars':'fa-times', nav.classList.contains('active')?'fa-times':'fa-bars');
}
window.addEventListener('scroll', () => {
    document.querySelector('.navbar').classList.toggle('scrolled', window.scrollY > 50);
});
</script>

</body>
</html>