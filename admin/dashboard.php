<?php
// ==================== SESSION ====================
ini_set('session.gc_maxlifetime', 86400 * 7);
session_set_cookie_params([
    'lifetime' => 86400 * 7,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Keep session alive
if (isset($_SESSION['user_id'])) {
    $_SESSION['last_activity'] = time();
}

$is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'session_expired', 'message' => 'Session expired, please login again']);
        exit();
    }
    header("Location: ../login.php");
    exit();
}

include "../connect.php";

$admin_id = (int)$_SESSION['user_id'];

// ==================== AJAX HANDLERS ====================
if ($is_ajax) {
    header('Content-Type: application/json');

    $action = $_POST['action'] ?? $_GET['action'] ?? '';

    // ---- Poll: get latest data ----
    if ($action === 'poll') {
        $today = date('Y-m-d');
        $pending  = mysqli_fetch_assoc(mysqli_query($conn,"SELECT COUNT(*) as c FROM appointments WHERE status='pending'"))['c'];
        $todayC   = mysqli_fetch_assoc(mysqli_query($conn,"SELECT COUNT(*) as c FROM appointments WHERE appointment_date='$today'"))['c'];
        $patients = mysqli_fetch_assoc(mysqli_query($conn,"SELECT COUNT(*) as c FROM users WHERE role='patient'"))['c'];
        $therapists=mysqli_fetch_assoc(mysqli_query($conn,"SELECT COUNT(*) as c FROM users WHERE role='therapist'"))['c'];

        // Latest appointments
        $aRes = mysqli_query($conn,"
            SELECT a.id, a.status, a.service_name, a.appointment_date, a.start_time,
                   a.department_id, a.patient_id,
                   u.full_name AS patient_name, u.phone AS patient_phone,
                   t.full_name AS therapist_name, t.specialization AS therapist_spec
            FROM appointments a
            JOIN users u ON a.patient_id = u.id
            LEFT JOIN users t ON a.therapist_id = t.id
            ORDER BY a.appointment_date DESC, a.start_time DESC LIMIT 200");
        $appts = [];
        while ($r = mysqli_fetch_assoc($aRes)) $appts[] = $r;

        echo json_encode([
            'success'     => true,
            'pending'     => (int)$pending,
            'today'       => (int)$todayC,
            'patients'    => (int)$patients,
            'therapists'  => (int)$therapists,
            'appointments'=> $appts,
        ]);
        exit();
    }

    // ---- Confirm booking ----
    if ($action === 'confirm_booking') {
        $appt_id      = (int)($_POST['appointment_id'] ?? 0);
        $therapist_id = (int)($_POST['therapist_id'] ?? 0);
        if (!$appt_id || !$therapist_id) { echo json_encode(['success'=>false,'error'=>'Missing data']); exit(); }

        $appt_info = mysqli_fetch_assoc(mysqli_query($conn,
            "SELECT a.*, u.full_name as patient_name FROM appointments a JOIN users u ON a.patient_id=u.id WHERE a.id=$appt_id"));

        $s = mysqli_prepare($conn, "UPDATE appointments SET therapist_id=?, status='confirmed' WHERE id=?");
        mysqli_stmt_bind_param($s, "ii", $therapist_id, $appt_id);
        mysqli_stmt_execute($s);

        $msg = "Your appointment for {$appt_info['service_name']} on ".date('D, d M Y',strtotime($appt_info['appointment_date']))." at ".date('g:i A',strtotime($appt_info['start_time']))." has been confirmed. See you soon!";
        $s2 = mysqli_prepare($conn,"INSERT INTO reminders (appointment_id,patient_id,reminder_type,message) VALUES (?,?,'confirmation',?)");
        mysqli_stmt_bind_param($s2,"iis",$appt_id,$appt_info['patient_id'],$msg);
        mysqli_stmt_execute($s2);

        echo json_encode(['success'=>true,'message'=>'✅ Appointment confirmed and patient notified!']);
        exit();
    }

    // ---- Cancel booking ----
    if ($action === 'cancel_booking') {
        $appt_id = (int)($_POST['appointment_id'] ?? 0);
        $appt_info = mysqli_fetch_assoc(mysqli_query($conn,"SELECT * FROM appointments WHERE id=$appt_id"));

        $s = mysqli_prepare($conn,"UPDATE appointments SET status='cancelled' WHERE id=?");
        mysqli_stmt_bind_param($s,"i",$appt_id);
        mysqli_stmt_execute($s);

        $msg = "Your appointment for {$appt_info['service_name']} on ".date('D, d M Y',strtotime($appt_info['appointment_date']))." has been cancelled. Please contact us to reschedule.";
        $s2 = mysqli_prepare($conn,"INSERT INTO reminders (appointment_id,patient_id,reminder_type,message) VALUES (?,?,'cancellation',?)");
        mysqli_stmt_bind_param($s2,"iis",$appt_id,$appt_info['patient_id'],$msg);
        mysqli_stmt_execute($s2);

        echo json_encode(['success'=>true,'message'=>'❌ Appointment cancelled and patient notified.','type'=>'danger']);
        exit();
    }

    // ---- Change status ----
    if ($action === 'change_status') {
        $appt_id = (int)($_POST['appointment_id'] ?? 0);
        $status  = $_POST['status'] ?? '';
        $allowed = ['pending','confirmed','completed','cancelled','rescheduled'];
        if (!in_array($status, $allowed)) { echo json_encode(['success'=>false,'error'=>'Invalid status']); exit(); }

        $appt_info = mysqli_fetch_assoc(mysqli_query($conn,"SELECT * FROM appointments WHERE id=$appt_id"));
        $s = mysqli_prepare($conn,"UPDATE appointments SET status=? WHERE id=?");
        mysqli_stmt_bind_param($s,"si",$status,$appt_id);
        mysqli_stmt_execute($s);

        $rem_type = $status=='completed'?'confirmation':($status=='cancelled'?'cancellation':'reminder');
        $msgs = [
            'completed'  =>"Your session for {$appt_info['service_name']} has been marked as completed. Thank you!",
            'cancelled'  =>"Your appointment for {$appt_info['service_name']} has been cancelled.",
            'confirmed'  =>"Your appointment for {$appt_info['service_name']} has been confirmed.",
            'rescheduled'=>"Your appointment for {$appt_info['service_name']} has been rescheduled.",
        ];
        if (isset($msgs[$status])) {
            $rmsg = $msgs[$status];
            $s2 = mysqli_prepare($conn,"INSERT INTO reminders (appointment_id,patient_id,reminder_type,message) VALUES (?,?,?,?)");
            mysqli_stmt_bind_param($s2,"iiss",$appt_id,$appt_info['patient_id'],$rem_type,$rmsg);
            mysqli_stmt_execute($s2);
        }
        echo json_encode(['success'=>true,'message'=>'✅ Status updated successfully!']);
        exit();
    }

    // ---- Toggle user ----
    if ($action === 'toggle_user') {
        $uid    = (int)($_POST['user_id'] ?? 0);
        $status = $_POST['new_status'] ?? '';
        if (!in_array($status,['active','inactive'])) { echo json_encode(['success'=>false,'error'=>'Invalid']); exit(); }
        $s = mysqli_prepare($conn,"UPDATE users SET status=? WHERE id=?");
        mysqli_stmt_bind_param($s,"si",$status,$uid);
        mysqli_stmt_execute($s);
        echo json_encode(['success'=>true,'message'=>'✅ User updated!','new_status'=>$status]);
        exit();
    }

    // ---- Add therapist ----
    if ($action === 'add_therapist') {
        $name  = trim($_POST['t_name'] ?? '');
        $email = trim($_POST['t_email'] ?? '');
        $phone = trim($_POST['t_phone'] ?? '');
        $spec  = trim($_POST['t_specialization'] ?? '');
        $raw_password = $_POST['t_password'] ?? '';

        if ($name===''||$email===''||$phone===''||$raw_password==='') { echo json_encode(['success'=>false,'message'=>'❌ Please fill all required fields!','type'=>'danger']); exit(); }
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)) { echo json_encode(['success'=>false,'message'=>'❌ Invalid email address!','type'=>'danger']); exit(); }
        if (!preg_match('/^05[0-9]{8}$/',$phone)) { echo json_encode(['success'=>false,'message'=>'❌ Phone must start with 05 and be 10 digits!','type'=>'danger']); exit(); }

        $s = mysqli_prepare($conn,"SELECT id FROM users WHERE email=? OR phone=? LIMIT 1");
        mysqli_stmt_bind_param($s,"ss",$email,$phone);
        mysqli_stmt_execute($s);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($s))) { echo json_encode(['success'=>false,'message'=>'❌ Email or phone already registered!','type'=>'danger']); exit(); }

        $pass = password_hash($raw_password,PASSWORD_DEFAULT);
        $s2 = mysqli_prepare($conn,"INSERT INTO users (full_name,email,phone,password,role,specialization,status) VALUES (?,?,?,?,'therapist',?,'active')");
        mysqli_stmt_bind_param($s2,"sssss",$name,$email,$phone,$pass,$spec);
        mysqli_stmt_execute($s2);
        $new_id = mysqli_insert_id($conn);

        echo json_encode(['success'=>true,'message'=>'✅ Therapist added successfully!','therapist'=>['id'=>$new_id,'full_name'=>$name,'email'=>$email,'phone'=>$phone,'specialization'=>$spec,'status'=>'active','total_sessions'=>0]]);
        exit();
    }

    // ---- Add service ----
    if ($action === 'add_service') {
        $sname  = trim($_POST['s_name'] ?? '');
        $sdesc  = trim($_POST['s_desc'] ?? '');
        $sdur   = (int)($_POST['s_duration'] ?? 45);
        $sprice = (float)($_POST['s_price'] ?? 0);
        if ($sname==='') { echo json_encode(['success'=>false,'message'=>'❌ Service name required!','type'=>'danger']); exit(); }
        $s = mysqli_prepare($conn,"INSERT INTO services (service_name,description,duration_minutes,price) VALUES (?,?,?,?)");
        mysqli_stmt_bind_param($s,"ssid",$sname,$sdesc,$sdur,$sprice);
        mysqli_stmt_execute($s);
        $new_id = mysqli_insert_id($conn);
        echo json_encode(['success'=>true,'message'=>'✅ Service added!','service'=>['id'=>$new_id,'service_name'=>$sname,'description'=>$sdesc,'duration_minutes'=>$sdur,'price'=>$sprice,'is_active'=>1,'max_patients'=>4,'off_day'=>null]]);
        exit();
    }

    // ---- Toggle service ----
    if ($action === 'toggle_service') {
        $sid    = (int)($_POST['service_id'] ?? 0);
        $active = (int)($_POST['new_active'] ?? 0);
        $s = mysqli_prepare($conn,"UPDATE services SET is_active=? WHERE id=?");
        mysqli_stmt_bind_param($s,"ii",$active,$sid);
        mysqli_stmt_execute($s);
        echo json_encode(['success'=>true,'message'=>'✅ Service updated!','new_active'=>$active]);
        exit();
    }

    // ---- Delete feedback ----
    if ($action === 'delete_feedback') {
        $fid = (int)($_POST['feedback_id'] ?? 0);
        $s = mysqli_prepare($conn,"DELETE FROM feedback WHERE id=?");
        mysqli_stmt_bind_param($s,"i",$fid);
        mysqli_stmt_execute($s);
        echo json_encode(['success'=>true,'message'=>'✅ Feedback deleted!']);
        exit();
    }

    // ---- Send message ----
    if ($action === 'send_message') {
        $subject  = trim($_POST['subject'] ?? '');
        $content  = trim($_POST['content'] ?? '');
        $target   = $_POST['target'] ?? 'all';
        $receiver = null; $send_all = 0; $role_target = null;
        if ($target==='all')            { $send_all=1; }
        elseif ($target==='patients')   { $role_target='patient'; }
        elseif ($target==='therapists') { $role_target='therapist'; }
        else                            { $receiver=(int)$target; }
        $s = mysqli_prepare($conn,"INSERT INTO messages (sender_id,receiver_id,send_to_all,role_target,subject,content) VALUES (?,?,?,?,?,?)");
        mysqli_stmt_bind_param($s,"iiisss",$admin_id,$receiver,$send_all,$role_target,$subject,$content);
        mysqli_stmt_execute($s);
        $new_id = mysqli_insert_id($conn);
        echo json_encode(['success'=>true,'message'=>'✅ Message sent successfully!','msg_id'=>$new_id]);
        exit();
    }

    // ---- Add announcement ----
    if ($action === 'add_announcement') {
        $title   = trim($_POST['ann_title'] ?? '');
        $content = trim($_POST['ann_content'] ?? '');
        if ($title===''||$content==='') { echo json_encode(['success'=>false,'message'=>'❌ Title and content required!','type'=>'danger']); exit(); }

        $s = mysqli_prepare($conn,"INSERT INTO announcements (title,content,created_by) VALUES (?,?,?)");
        mysqli_stmt_bind_param($s,"ssi",$title,$content,$admin_id);
        mysqli_stmt_execute($s);
        $ann_id = mysqli_insert_id($conn);

        $receiver=null;$send_all=1;$role_target=null;
        $s2 = mysqli_prepare($conn,"INSERT INTO messages (sender_id,receiver_id,send_to_all,role_target,subject,content) VALUES (?,?,?,?,?,?)");
        mysqli_stmt_bind_param($s2,"iiisss",$admin_id,$receiver,$send_all,$role_target,$title,$content);
        mysqli_stmt_execute($s2);

        $admin_name = mysqli_fetch_assoc(mysqli_query($conn,"SELECT full_name FROM users WHERE id=$admin_id"))['full_name'] ?? 'Admin';
        echo json_encode(['success'=>true,'message'=>'✅ Announcement published!','announcement'=>['id'=>$ann_id,'title'=>$title,'content'=>$content,'author'=>$admin_name,'created_at'=>date('Y-m-d H:i:s')]]);
        exit();
    }

    // ---- Delete announcement ----
    if ($action === 'delete_announcement') {
        $aid = (int)($_POST['ann_id'] ?? 0);
        $s = mysqli_prepare($conn,"DELETE FROM announcements WHERE id=?");
        mysqli_stmt_bind_param($s,"i",$aid);
        mysqli_stmt_execute($s);
        echo json_encode(['success'=>true,'message'=>'✅ Announcement deleted!']);
        exit();
    }

    echo json_encode(['success'=>false,'error'=>'Unknown action']);
    exit();
}

// ==================== INITIAL PAGE LOAD ====================
$departments = ['علاج طبيعي أطفال','علاج طبيعي كبار','علاج طبيعي عظام وعمود فقري','علاج وظيفي','علاج نطق','تربية خاصة وتعديل سلوك'];
$today = date('Y-m-d');

$total_patients   = mysqli_fetch_assoc(mysqli_query($conn,"SELECT COUNT(*) as c FROM users WHERE role='patient'"))['c'];
$total_therapists = mysqli_fetch_assoc(mysqli_query($conn,"SELECT COUNT(*) as c FROM users WHERE role='therapist'"))['c'];
$today_appts      = mysqli_fetch_assoc(mysqli_query($conn,"SELECT COUNT(*) as c FROM appointments WHERE appointment_date='$today'"))['c'];
$total_appts      = mysqli_fetch_assoc(mysqli_query($conn,"SELECT COUNT(*) as c FROM appointments"))['c'];
$pending_appts    = mysqli_fetch_assoc(mysqli_query($conn,"SELECT COUNT(*) as c FROM appointments WHERE status='pending'"))['c'];
$confirmed_appts  = mysqli_fetch_assoc(mysqli_query($conn,"SELECT COUNT(*) as c FROM appointments WHERE status='confirmed'"))['c'];
$completed_appts  = mysqli_fetch_assoc(mysqli_query($conn,"SELECT COUNT(*) as c FROM appointments WHERE status='completed'"))['c'];
$cancelled_appts  = mysqli_fetch_assoc(mysqli_query($conn,"SELECT COUNT(*) as c FROM appointments WHERE status='cancelled'"))['c'];

$appts_result = mysqli_query($conn,"SELECT a.*,u.full_name AS patient_name,u.phone AS patient_phone,t.full_name AS therapist_name,t.specialization AS therapist_spec FROM appointments a JOIN users u ON a.patient_id=u.id LEFT JOIN users t ON a.therapist_id=t.id ORDER BY a.appointment_date DESC,a.start_time DESC");
$appointments=[];while($row=mysqli_fetch_assoc($appts_result))$appointments[]=$row;

$patients_result=mysqli_query($conn,"SELECT u.*,COUNT(a.id) as total_appts FROM users u LEFT JOIN appointments a ON u.id=a.patient_id WHERE u.role='patient' GROUP BY u.id ORDER BY u.created_at DESC");
$patients=[];while($row=mysqli_fetch_assoc($patients_result))$patients[]=$row;

$therapists_result=mysqli_query($conn,"SELECT u.*,COUNT(a.id) as total_sessions FROM users u LEFT JOIN appointments a ON u.id=a.therapist_id WHERE u.role='therapist' GROUP BY u.id ORDER BY u.created_at DESC");
$therapists=[];while($row=mysqli_fetch_assoc($therapists_result))$therapists[]=$row;

$therapist_today=[];
$th_today_result=mysqli_query($conn,"SELECT therapist_id,COUNT(*) as cnt FROM appointments WHERE appointment_date='$today' AND therapist_id IS NOT NULL AND status!='cancelled' GROUP BY therapist_id");
while($row=mysqli_fetch_assoc($th_today_result))$therapist_today[$row['therapist_id']]=$row['cnt'];

$services_result=mysqli_query($conn,"SELECT * FROM services ORDER BY id DESC");
$services=[];while($row=mysqli_fetch_assoc($services_result))$services[]=$row;

$ann_result=mysqli_query($conn,"SELECT ann.*,u.full_name AS author FROM announcements ann JOIN users u ON ann.created_by=u.id ORDER BY ann.created_at DESC");
$announcements=[];while($row=mysqli_fetch_assoc($ann_result))$announcements[]=$row;

$msg_result=mysqli_query($conn,"SELECT m.*,u.full_name AS receiver_name FROM messages m LEFT JOIN users u ON m.receiver_id=u.id ORDER BY m.sent_at DESC");
$messages=[];while($row=mysqli_fetch_assoc($msg_result))$messages[]=$row;

$fb_result=mysqli_query($conn,"SELECT f.*,u.full_name AS patient_name,a.service_name FROM feedback f JOIN users u ON f.patient_id=u.id JOIN appointments a ON f.appointment_id=a.id ORDER BY f.created_at DESC");
$feedbacks=[];while($row=mysqli_fetch_assoc($fb_result))$feedbacks[]=$row;

$dept_stats=[];
foreach($departments as $dept){
    $s=mysqli_prepare($conn,"SELECT COUNT(*) as count FROM appointments WHERE department_id=?");
    mysqli_stmt_bind_param($s,"s",$dept);mysqli_stmt_execute($s);
    $dept_stats[]=['department_id'=>$dept,'count'=>(int)(mysqli_fetch_assoc(mysqli_stmt_get_result($s))['count']??0)];
}

$active_tab=$_GET['tab']??'overview';

$therapists_json=json_encode(array_map(fn($t)=>['id'=>$t['id'],'full_name'=>$t['full_name'],'specialization'=>$t['specialization']??'','status'=>$t['status'],'today_count'=>$therapist_today[$t['id']]??0],$therapists));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard | Royal Care</title>
<link rel="icon" type="image/x-icon" href="../images/logo-removebg-preview.png">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box;font-family:'Poppins',sans-serif;}
body{background:#F1F5F9;min-height:100vh;}
.top-bar{background:white;border-bottom:1px solid #E2E8F0;height:64px;position:fixed;top:0;left:240px;right:0;z-index:180;box-shadow:0 1px 4px rgba(0,0,0,0.06);}
.top-bar-inner{height:100%;padding:0 24px;display:grid;grid-template-columns:auto 1fr auto;align-items:center;gap:14px;}
.topbar-brand{display:flex;align-items:center;justify-content:center;gap:9px;font-weight:700;color:#1E3A5F;font-size:16px;min-width:0;}
.topbar-brand img{height:30px;width:auto;flex-shrink:0;}
.topbar-brand span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.topbar-back-btn,.topbar-logout-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:38px;padding:8px 16px;border-radius:9px;text-decoration:none;transition:0.2s;font-family:'Poppins',sans-serif;font-size:13px;font-weight:600;white-space:nowrap;}
.topbar-back-btn{background:white;border:1.5px solid #D1D5DB;color:#374151;}
.topbar-back-btn:hover{border-color:#1E3A5F;color:#1E3A5F;background:#F8FAFC;}
.topbar-logout-btn{background:#FEF2F2;border:1.5px solid #FECACA;color:#DC2626;}
.topbar-logout-btn:hover{background:#FEE2E2;border-color:#FCA5A5;}
.mobile-menu-btn{display:none;position:fixed;top:14px;left:14px;z-index:400;width:44px;height:44px;border-radius:12px;background:linear-gradient(135deg,#1E3A5F,#2D7EA3);border:none;color:white;font-size:18px;align-items:center;justify-content:center;cursor:pointer;box-shadow:0 4px 14px rgba(0,0,0,0.2);}
.sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:150;}
.sidebar-overlay.show{display:block;}
.sidebar{width:240px;height:100vh;background:linear-gradient(180deg,#1E3A5F,#2D7EA3);display:flex;flex-direction:column;position:fixed;top:0;left:0;overflow-y:auto;z-index:200;transition:transform 0.3s ease;}
.sidebar-logo{padding:24px 18px 16px;border-bottom:1px solid rgba(255,255,255,0.12);display:flex;align-items:center;justify-content:space-between;}
.sidebar-logo .brand{color:white;font-size:16px;font-weight:700;}
.sidebar-logo .badge-role{display:inline-block;margin-top:4px;background:rgba(255,255,255,0.15);color:rgba(255,255,255,0.8);font-size:10px;padding:2px 8px;border-radius:999px;}
.sidebar-close{display:none;background:none;border:none;color:rgba(255,255,255,0.7);font-size:20px;cursor:pointer;}
.nav-section{padding:12px 14px 3px;color:rgba(255,255,255,0.4);font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:1px;}
.nav-item{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;margin:2px 8px;color:rgba(255,255,255,0.7);font-size:13px;font-weight:500;cursor:pointer;border:none;background:transparent;width:calc(100% - 16px);font-family:'Poppins',sans-serif;transition:0.2s;text-align:left;}
.nav-item:hover,.nav-item.active{background:rgba(255,255,255,0.15);color:white;}
.nav-item .ni{width:16px;text-align:center;font-size:13px;}
.nav-badge{margin-left:auto;background:rgba(225,29,72,0.9);color:white;font-size:10px;font-weight:700;padding:1px 6px;border-radius:999px;}
.sidebar-bottom{margin-top:auto;padding:12px 8px 18px;}
.logout-link{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;color:rgba(255,130,130,0.9);text-decoration:none;font-size:13px;transition:0.2s;}
.logout-link:hover{background:rgba(255,100,100,0.15);color:#ff8080;}
.main{margin-left:240px;padding:24px;padding-top:84px;min-height:100vh;}
.topbar{display:flex;justify-content:space-between;align-items:center;margin-bottom:22px;flex-wrap:wrap;gap:10px;}
.topbar h1{font-size:20px;color:#0F172A;font-weight:700;}
.topbar p{color:#64748B;font-size:12px;margin-top:2px;}
.topbar-actions{display:flex;gap:8px;flex-wrap:wrap;}
/* Toast notifications */
.toast-container{position:fixed;top:80px;right:20px;z-index:9999;display:flex;flex-direction:column;gap:8px;pointer-events:none;}
.toast{background:white;border-radius:12px;padding:12px 18px;box-shadow:0 8px 32px rgba(0,0,0,0.15);border-left:4px solid #16A34A;font-size:13px;font-weight:500;color:#0F172A;transform:translateX(120%);transition:transform 0.35s cubic-bezier(0.34,1.56,0.64,1);pointer-events:all;max-width:340px;}
.toast.show{transform:translateX(0);}
.toast.danger{border-left-color:#DC2626;color:#B91C1C;}
.toast.info{border-left-color:#2563EB;}
/* Live pulse dot */
.live-dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:#16A34A;margin-left:6px;animation:pulse-dot 2s infinite;}
@keyframes pulse-dot{0%,100%{opacity:1;transform:scale(1);}50%{opacity:0.5;transform:scale(0.8);}}
.stats-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:20px;}
.stat-card{background:white;border-radius:14px;padding:16px;display:flex;align-items:center;gap:12px;box-shadow:0 2px 8px rgba(0,0,0,0.05);border:1px solid #F1F5F9;transition:0.3s;}
.stat-card.updated{animation:statPop 0.4s ease;}
@keyframes statPop{0%{transform:scale(1);}50%{transform:scale(1.04);}100%{transform:scale(1);}}
.stat-icon{width:44px;height:44px;border-radius:11px;display:flex;align-items:center;justify-content:center;font-size:17px;flex-shrink:0;}
.stat-icon.blue{background:#EFF6FF;color:#2563EB;}
.stat-icon.green{background:#F0FDF4;color:#16A34A;}
.stat-icon.amber{background:#FFFBEB;color:#D97706;}
.stat-icon.red{background:#FFF1F2;color:#E11D48;}
.stat-icon.purple{background:#FAF5FF;color:#7C3AED;}
.stat-card h3{font-size:22px;color:#0F172A;font-weight:700;margin:0;transition:color 0.3s;}
.stat-card p{color:#64748B;font-size:11px;margin:0;}
.card{background:white;border-radius:14px;box-shadow:0 2px 8px rgba(0,0,0,0.05);border:1px solid #F1F5F9;overflow:hidden;margin-bottom:18px;}
.card-header{padding:14px 18px;border-bottom:1px solid #F1F5F9;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;}
.card-header h3{font-size:14px;color:#0F172A;font-weight:700;}
.card-body{padding:16px 18px;}
.table-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;}
table{width:100%;border-collapse:collapse;font-size:12px;min-width:500px;}
th{background:#F8FAFC;color:#64748B;font-weight:600;padding:10px 12px;text-align:left;border-bottom:1px solid #F1F5F9;white-space:nowrap;}
td{padding:10px 12px;border-bottom:1px solid #F9FAFB;color:#0F172A;vertical-align:middle;}
tr:last-child td{border:none;}
tr:hover td{background:#FAFAFA;}
tr.new-row{animation:rowFadeIn 0.5s ease;}
@keyframes rowFadeIn{from{background:#DCFCE7;}to{background:transparent;}}
.badge{padding:3px 8px;border-radius:999px;font-size:11px;font-weight:600;white-space:nowrap;}
.badge.pending{background:#FEF9C3;color:#854D0E;}
.badge.confirmed{background:#DCFCE7;color:#166634;}
.badge.completed{background:#F1F5F9;color:#475569;}
.badge.cancelled{background:#FEE2E2;color:#B91C1C;}
.badge.active{background:#DCFCE7;color:#166634;}
.badge.inactive{background:#FEE2E2;color:#B91C1C;}
.btn{padding:6px 12px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;border:none;font-family:'Poppins',sans-serif;transition:0.2s;display:inline-flex;align-items:center;gap:5px;text-decoration:none;white-space:nowrap;}
.btn:disabled{opacity:0.5;cursor:not-allowed;}
.btn-primary{background:linear-gradient(135deg,#5ca982,#1E3A5F);color:white;}
.btn-primary:hover:not(:disabled){opacity:0.9;}
.btn-confirm{background:#DCFCE7;color:#166634;border:1px solid #BBF7D0;}
.btn-confirm:hover:not(:disabled){background:#BBF7D0;}
.btn-outline{background:white;border:1px solid #CBD5E1;color:#475569;}
.btn-outline:hover:not(:disabled){border-color:#5ca982;color:#5ca982;}
.btn-danger{background:#FEE2E2;color:#B91C1C;border:1px solid #FECACA;}
.btn-danger:hover:not(:disabled){background:#FECACA;}
.btn-loading{position:relative;pointer-events:none;}
.btn-loading::after{content:'';position:absolute;inset:0;background:inherit;border-radius:inherit;display:flex;align-items:center;justify-content:center;}
.form-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:10px;}
.form-group{display:flex;flex-direction:column;gap:4px;}
.form-group.full{grid-column:1/-1;}
.form-group label{font-size:12px;font-weight:600;color:#374151;}
.form-group input,.form-group select,.form-group textarea{width:100%;padding:8px 11px;border:1px solid #CBD5E1;border-radius:8px;font-size:12px;background:#F8FAFC;font-family:'Poppins',sans-serif;transition:0.2s;}
.form-group input:focus,.form-group select:focus,.form-group textarea:focus{outline:none;border-color:#5ca982;background:white;box-shadow:0 0 0 3px rgba(92,169,130,0.15);}
.form-group textarea{resize:vertical;min-height:75px;}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:2000;align-items:center;justify-content:center;padding:16px;}
.modal-overlay.show{display:flex;}
.modal{background:white;border-radius:18px;padding:24px;width:100%;max-width:500px;box-shadow:0 20px 60px rgba(0,0,0,0.15);max-height:90vh;overflow-y:auto;}
.modal h3{font-size:16px;color:#0F172A;margin-bottom:16px;font-weight:700;}
.modal-actions{display:flex;gap:8px;margin-top:16px;justify-content:flex-end;flex-wrap:wrap;}
.therapist-cards{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:8px;}
.therapist-card{border:2px solid #E2E8F0;border-radius:12px;padding:12px;cursor:pointer;transition:0.2s;background:#F8FAFC;}
.therapist-card:hover{border-color:#5ca982;background:#F0FDF4;}
.therapist-card.selected{border-color:#5ca982;background:#DCFCE7;}
.therapist-card.busy{border-color:#FEE2E2;background:#FFF5F5;opacity:0.7;cursor:default;}
.th-name{font-weight:700;color:#0F172A;font-size:13px;margin-bottom:3px;}
.th-spec{font-size:11px;color:#5ca982;font-weight:600;}
.th-count{font-size:11px;color:#64748B;margin-top:4px;}
.th-busy-badge{display:inline-block;background:#FEE2E2;color:#B91C1C;font-size:10px;font-weight:700;padding:1px 6px;border-radius:999px;margin-top:3px;}
.dept-bar{display:flex;align-items:center;gap:10px;margin-bottom:10px;}
.dept-label{width:160px;font-size:12px;color:#374151;font-weight:500;flex-shrink:0;}
.dept-track{flex:1;background:#F1F5F9;border-radius:999px;height:8px;overflow:hidden;}
.dept-fill{height:100%;border-radius:999px;background:linear-gradient(90deg,#5ca982,#2D7EA3);}
.dept-count{font-size:12px;font-weight:700;color:#0F172A;width:36px;text-align:right;flex-shrink:0;}
.stars{color:#F59E0B;font-size:13px;}
.fb-card{background:#F8FAFC;border-radius:11px;padding:13px;margin-bottom:9px;border:1px solid #F1F5F9;}
.fb-top{display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:5px;}
.fb-patient{font-weight:600;color:#0F172A;font-size:13px;}
.fb-service{font-size:11px;color:#64748B;}
.fb-comment{font-size:12px;color:#475569;line-height:1.5;margin-top:4px;}
.fb-date{font-size:11px;color:#94A3B8;margin-top:5px;}
.msg-item{background:#F8FAFC;border-radius:11px;padding:13px;margin-bottom:9px;border:1px solid #F1F5F9;}
.msg-top{display:flex;justify-content:space-between;margin-bottom:4px;gap:8px;flex-wrap:wrap;}
.msg-subject{font-weight:600;color:#0F172A;font-size:13px;}
.msg-to{font-size:11px;color:#64748B;}
.msg-preview{font-size:12px;color:#475569;}
.msg-time{font-size:11px;color:#94A3B8;white-space:nowrap;}
.ann-item{background:#FFFBEB;border-radius:11px;padding:13px;margin-bottom:9px;border:1px solid #FDE68A;}
.ann-item h4{font-weight:700;color:#0F172A;font-size:13px;margin-bottom:5px;}
.ann-item p{font-size:12px;color:#475569;line-height:1.5;}
.ann-meta{font-size:11px;color:#94A3B8;margin-top:5px;}
.search-input{padding:7px 11px;border:1px solid #CBD5E1;border-radius:8px;font-size:12px;background:white;font-family:'Poppins',sans-serif;width:180px;}
.search-input:focus{outline:none;border-color:#5ca982;}
.needs-assign{display:inline-flex;align-items:center;gap:4px;background:#FFFBEB;color:#D97706;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;}
.spec-badge{display:inline-block;background:#EFF6FF;color:#2563EB;font-size:10px;font-weight:600;padding:2px 7px;border-radius:999px;}
.tab-section{display:none;}
.tab-section.active{display:block;animation:fadeIn 0.25s ease;}
@keyframes fadeIn{from{opacity:0;transform:translateY(4px)}to{opacity:1;transform:translateY(0)}}
.spinner{display:inline-block;width:14px;height:14px;border:2px solid rgba(255,255,255,0.3);border-top-color:white;border-radius:50%;animation:spin 0.6s linear infinite;}
@keyframes spin{to{transform:rotate(360deg)}}
@media(max-width:1100px){.stats-grid{grid-template-columns:repeat(2,1fr);}}
@media(max-width:768px){
.mobile-menu-btn{display:flex;}
.sidebar-close{display:block;}
.sidebar{transform:translateX(-100%);}
.sidebar.open{transform:translateX(0);}
.main{margin-left:0;padding:16px;padding-top:80px;}
.top-bar{left:0;height:60px;z-index:250;}
.top-bar-inner{padding:0 14px 0 68px;grid-template-columns:auto 1fr auto;gap:8px;}
.topbar-brand{font-size:13px;}
.topbar-brand img{height:24px;}
.topbar-back-btn,.topbar-logout-btn{padding:8px 10px;min-width:38px;font-size:0;gap:0;}
.topbar-back-btn i,.topbar-logout-btn i{font-size:14px;}
.stats-grid{grid-template-columns:repeat(2,1fr);gap:10px;}
.topbar h1{font-size:17px;}
.therapist-cards{grid-template-columns:1fr;}
.search-input{width:100%;}
.card-header{flex-direction:column;align-items:flex-start;}
.modal{margin:8px;}
.form-grid{grid-template-columns:1fr;}
.dept-label{width:100px;}
.toast-container{right:10px;left:10px;}
.toast{max-width:100%;}
}
@media(max-width:480px){
.topbar-brand span{display:none;}
.top-bar-inner{padding-left:64px;}
.stats-grid{grid-template-columns:1fr;}
.topbar{flex-direction:column;align-items:flex-start;}
.modal-actions{flex-direction:column;}
.modal-actions .btn{width:100%;justify-content:center;}
}
</style>
</head>
<body>

<!-- TOAST CONTAINER -->
<div class="toast-container" id="toastContainer"></div>

<button class="mobile-menu-btn" onclick="toggleSidebar()">
    <i class="fas fa-bars" id="menuIcon"></i>
</button>
<div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

<div class="top-bar">
    <div class="top-bar-inner">
        <a href="../main.html" class="topbar-back-btn"><i class="fas fa-arrow-left"></i> Back to Home</a>
        <div class="topbar-brand">
            <img src="../images/logo-removebg-preview.png" alt="Rehab Smart">
            <span>Rehab Smart</span>
        </div>
        <a href="../logout.php" class="topbar-logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
</div>

<div class="sidebar" id="sidebar">
    <div class="sidebar-logo">
        <div>
            <div class="brand">🏥 Royal Care</div>
            <span class="badge-role">Admin Panel</span>
        </div>
        <button class="sidebar-close" onclick="closeSidebar()"><i class="fas fa-times"></i></button>
    </div>
    <div class="nav-section">Overview</div>
    <button class="nav-item <?= $active_tab=='overview'?'active':'' ?>" onclick="setTab('overview')"><span class="ni"><i class="fas fa-chart-pie"></i></span> Dashboard</button>
    <div class="nav-section">Appointments</div>
    <button class="nav-item <?= $active_tab=='appointments'?'active':'' ?>" id="navAppts" onclick="setTab('appointments')"><span class="ni"><i class="fas fa-calendar-check"></i></span> Appointments <span class="nav-badge" id="pendingBadge" style="<?= $pending_appts>0?'':'display:none' ?>"><?= $pending_appts ?></span></button>
    <div class="nav-section">Users</div>
    <button class="nav-item <?= $active_tab=='patients'?'active':'' ?>" onclick="setTab('patients')"><span class="ni"><i class="fas fa-users"></i></span> Patients</button>
    <button class="nav-item <?= $active_tab=='therapists'?'active':'' ?>" onclick="setTab('therapists')"><span class="ni"><i class="fas fa-user-md"></i></span> Therapists</button>
    <div class="nav-section">Clinic</div>
    <button class="nav-item <?= $active_tab=='services'?'active':'' ?>" onclick="setTab('services')"><span class="ni"><i class="fas fa-stethoscope"></i></span> Services</button>
    <button class="nav-item <?= $active_tab=='feedback'?'active':'' ?>" onclick="setTab('feedback')"><span class="ni"><i class="fas fa-star"></i></span> Feedback</button>
    <div class="nav-section">Communication</div>
    <button class="nav-item <?= $active_tab=='messages'?'active':'' ?>" onclick="setTab('messages')"><span class="ni"><i class="fas fa-envelope"></i></span> Messages</button>
    <button class="nav-item <?= $active_tab=='announcements'?'active':'' ?>" onclick="setTab('announcements')"><span class="ni"><i class="fas fa-bullhorn"></i></span> Announcements</button>
    <div class="nav-section">Reports</div>
    <button class="nav-item <?= $active_tab=='reports'?'active':'' ?>" onclick="setTab('reports')"><span class="ni"><i class="fas fa-chart-bar"></i></span> Reports</button>
    <div class="sidebar-bottom">
        <a href="../logout.php" class="logout-link"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
</div>

<div class="main">
    <div class="topbar">
        <div>
            <h1>Admin Dashboard <span class="live-dot" title="Live updates active"></span></h1>
            <p><?= date('l, d F Y') ?> — Royal Care Center</p>
        </div>
        <div class="topbar-actions">
            <button class="btn btn-primary" onclick="openModal('msgModal')"><i class="fas fa-paper-plane"></i> <span>Send Message</span></button>
            <button class="btn btn-outline" onclick="openModal('annModal')"><i class="fas fa-bullhorn"></i> <span>Announce</span></button>
        </div>
    </div>

    <!-- OVERVIEW -->
    <div id="tab-overview" class="tab-section <?= $active_tab=='overview'?'active':'' ?>">
        <div class="stats-grid">
            <div class="stat-card"><div class="stat-icon amber"><i class="fas fa-clock"></i></div><div><h3 id="statPending"><?= $pending_appts ?></h3><p>Pending — Need Action</p></div></div>
            <div class="stat-card"><div class="stat-icon blue"><i class="fas fa-calendar"></i></div><div><h3 id="statToday"><?= $today_appts ?></h3><p>Today's Appointments</p></div></div>
            <div class="stat-card"><div class="stat-icon green"><i class="fas fa-users"></i></div><div><h3 id="statPatients"><?= $total_patients ?></h3><p>Total Patients</p></div></div>
            <div class="stat-card"><div class="stat-icon purple"><i class="fas fa-user-md"></i></div><div><h3 id="statTherapists"><?= $total_therapists ?></h3><p>Therapists</p></div></div>
        </div>
        <div class="card" id="pendingCard">
            <div class="card-header"><h3><i class="fas fa-exclamation-circle" style="color:#D97706;"></i> Pending — Need Your Action</h3><span class="badge pending" id="pendingCount"><?= count(array_filter($appointments,fn($a)=>$a['status']=='pending')) ?> pending</span></div>
            <div class="table-wrap"><table><thead><tr><th>Patient</th><th>Service</th><th>Date</th><th>Time</th><th>Actions</th></tr></thead><tbody id="pendingTbody">
            <?php foreach(array_filter($appointments,fn($a)=>$a['status']=='pending') as $a): ?>
            <tr data-appt-id="<?= $a['id'] ?>">
                <td style="font-weight:600;"><?= htmlspecialchars($a['patient_name']) ?></td>
                <td><?= htmlspecialchars($a['service_name']) ?></td>
                <td><?= date('d M Y',strtotime($a['appointment_date'])) ?></td>
                <td><?= date('g:i A',strtotime($a['start_time'])) ?></td>
                <td><div style="display:flex;gap:6px;flex-wrap:wrap;">
                    <button class="btn btn-confirm" onclick="openConfirm(<?= $a['id'] ?>,'<?= htmlspecialchars(addslashes($a['service_name'])) ?>','<?= htmlspecialchars($a['department_id']??'') ?>')"><i class="fas fa-check"></i> Confirm</button>
                    <button class="btn btn-danger" onclick="ajaxCancel(<?= $a['id'] ?>,this)"><i class="fas fa-times"></i> Reject</button>
                </div></td>
            </tr>
            <?php endforeach; ?>
            </tbody></table></div>
        </div>
        <div class="card">
            <div class="card-header"><h3><i class="fas fa-calendar-day"></i> Today's Schedule</h3><button class="btn btn-outline" onclick="setTabDirect('appointments')" style="font-size:11px;">View All</button></div>
            <div class="table-wrap"><table><thead><tr><th>Patient</th><th>Service</th><th>Time</th><th>Therapist</th><th>Status</th></tr></thead><tbody id="todayTbody">
            <?php $today_list=array_filter($appointments,fn($a)=>$a['appointment_date']==$today);
            if(empty($today_list)): ?>
            <tr><td colspan="5" style="text-align:center;color:#94A3B8;padding:20px;">No appointments today</td></tr>
            <?php else: foreach($today_list as $a): ?>
            <tr>
                <td style="font-weight:600;"><?= htmlspecialchars($a['patient_name']) ?></td>
                <td><?= htmlspecialchars($a['service_name']) ?></td>
                <td><?= date('g:i A',strtotime($a['start_time'])) ?></td>
                <td><?php if($a['therapist_name']): ?><?= htmlspecialchars($a['therapist_name']) ?><?php if($a['therapist_spec']): ?><br><span class="spec-badge"><?= htmlspecialchars($a['therapist_spec']) ?></span><?php endif; ?><?php else: ?><span class="needs-assign"><i class="fas fa-exclamation"></i> Not assigned</span><?php endif; ?></td>
                <td><span class="badge <?= $a['status'] ?>"><?= ucfirst($a['status']) ?></span></td>
            </tr>
            <?php endforeach; endif; ?>
            </tbody></table></div>
        </div>
        <div class="card">
            <div class="card-header"><h3><i class="fas fa-chart-bar"></i> Bookings by Department</h3></div>
            <div class="card-body" id="deptBars">
                <?php $counts=array_map('intval',array_column($dept_stats,'count'));$maxc=!empty($counts)?max($counts):1;$maxc=max($maxc,1);
                foreach($dept_stats as $d):$count=(int)$d['count'];$pct=$count>0?round(($count/$maxc)*100):0; ?>
                <div class="dept-bar"><div class="dept-label"><?= htmlspecialchars($d['department_id']) ?></div><div class="dept-track"><div class="dept-fill" style="width:<?= $pct ?>%"></div></div><div class="dept-count"><?= $count ?></div></div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- APPOINTMENTS -->
    <div id="tab-appointments" class="tab-section <?= $active_tab=='appointments'?'active':'' ?>">
        <div class="card">
            <div class="card-header"><h3><i class="fas fa-calendar-check"></i> All Appointments (<span id="apptCountLabel"><?= count($appointments) ?></span>)</h3><input type="text" class="search-input" id="apptSearch" placeholder="Search patient..." onkeyup="filterTable('apptSearch','apptTable')"></div>
            <div class="table-wrap"><table id="apptTable"><thead><tr><th>#</th><th>Patient</th><th>Service</th><th>Date</th><th>Time</th><th>Therapist</th><th>Status</th><th>Actions</th></tr></thead><tbody id="apptTbody">
            <?php foreach($appointments as $a): ?>
            <tr data-appt-id="<?= $a['id'] ?>">
                <td><?= $a['id'] ?></td>
                <td style="font-weight:600;"><?= htmlspecialchars($a['patient_name']) ?><br><small style="color:#64748B;"><?= htmlspecialchars($a['patient_phone']) ?></small></td>
                <td><?= htmlspecialchars($a['service_name']) ?><br><small style="color:#64748B;"><?= htmlspecialchars($a['department_id']??'-') ?></small></td>
                <td><?= date('d M Y',strtotime($a['appointment_date'])) ?></td>
                <td><?= date('g:i A',strtotime($a['start_time'])) ?></td>
                <td><?php if($a['therapist_name']): ?><?= htmlspecialchars($a['therapist_name']) ?><?php if($a['therapist_spec']): ?><br><span class="spec-badge"><?= htmlspecialchars($a['therapist_spec']) ?></span><?php endif; ?><?php else: ?><span class="needs-assign"><i class="fas fa-exclamation"></i> Not assigned</span><?php endif; ?></td>
                <td><span class="badge <?= $a['status'] ?>" id="statusBadge-<?= $a['id'] ?>"><?= ucfirst($a['status']) ?></span></td>
                <td><div style="display:flex;gap:4px;flex-wrap:wrap;">
                    <?php if($a['status']=='pending'): ?><button class="btn btn-confirm" onclick="openConfirm(<?= $a['id'] ?>,'<?= htmlspecialchars(addslashes($a['service_name'])) ?>','<?= htmlspecialchars($a['department_id']??'') ?>')"><i class="fas fa-check"></i></button><?php endif; ?>
                    <button class="btn btn-outline" onclick="openStatus(<?= $a['id'] ?>,'<?= $a['status'] ?>')"><i class="fas fa-edit"></i></button>
                    <?php if($a['status']!='cancelled'): ?><button class="btn btn-danger" onclick="ajaxCancel(<?= $a['id'] ?>,this)"><i class="fas fa-times"></i></button><?php endif; ?>
                </div></td>
            </tr>
            <?php endforeach; ?>
            </tbody></table></div>
        </div>
    </div>

    <!-- PATIENTS -->
    <div id="tab-patients" class="tab-section <?= $active_tab=='patients'?'active':'' ?>">
        <div class="card">
            <div class="card-header"><h3><i class="fas fa-users"></i> Patients (<span id="patCountLabel"><?= count($patients) ?></span>)</h3><input type="text" class="search-input" id="patSearch" placeholder="Search..." onkeyup="filterTable('patSearch','patTable')"></div>
            <div class="table-wrap"><table id="patTable"><thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Appts</th><th>Joined</th><th>Status</th><th>Action</th></tr></thead><tbody>
            <?php foreach($patients as $p): ?>
            <tr>
                <td style="font-weight:600;"><?= htmlspecialchars($p['full_name']) ?></td>
                <td><?= htmlspecialchars($p['email']) ?></td>
                <td><?= htmlspecialchars($p['phone']) ?></td>
                <td><span class="badge confirmed"><?= $p['total_appts'] ?></span></td>
                <td><?= date('d M Y',strtotime($p['created_at'])) ?></td>
                <td><span class="badge <?= $p['status'] ?>" id="patStatusBadge-<?= $p['id'] ?>"><?= ucfirst($p['status']) ?></span></td>
                <td><button class="btn <?= $p['status']=='active'?'btn-danger':'btn-confirm' ?>" id="patToggleBtn-<?= $p['id'] ?>" onclick="ajaxToggleUser(<?= $p['id'] ?>,'<?= $p['status']=='active'?'inactive':'active' ?>',this,'pat')"><?= $p['status']=='active'?'Deactivate':'Activate' ?></button></td>
            </tr>
            <?php endforeach; ?>
            </tbody></table></div>
        </div>
    </div>

    <!-- THERAPISTS -->
    <div id="tab-therapists" class="tab-section <?= $active_tab=='therapists'?'active':'' ?>">
        <div class="card">
            <div class="card-header"><h3><i class="fas fa-user-md"></i> Therapists (<span id="thCountLabel"><?= count($therapists) ?></span>)</h3><button class="btn btn-primary" onclick="openModal('addTherapistModal')"><i class="fas fa-plus"></i> Add Therapist</button></div>
            <div class="table-wrap"><table><thead><tr><th>Name</th><th>Specialization</th><th>Email</th><th>Phone</th><th>Sessions</th><th>Status</th><th>Action</th></tr></thead><tbody id="therapistsTbody">
            <?php foreach($therapists as $t): ?>
            <tr data-th-id="<?= $t['id'] ?>">
                <td style="font-weight:600;"><?= htmlspecialchars($t['full_name']) ?></td>
                <td><?php if($t['specialization']): ?><span class="spec-badge"><?= htmlspecialchars($t['specialization']) ?></span><?php else: ?><span style="color:#94A3B8;font-size:11px;">Not set</span><?php endif; ?></td>
                <td><?= htmlspecialchars($t['email']) ?></td>
                <td><?= htmlspecialchars($t['phone']) ?></td>
                <td><span class="badge confirmed"><?= $t['total_sessions'] ?></span></td>
                <td><span class="badge <?= $t['status'] ?>" id="thStatusBadge-<?= $t['id'] ?>"><?= ucfirst($t['status']) ?></span></td>
                <td><button class="btn <?= $t['status']=='active'?'btn-danger':'btn-confirm' ?>" id="thToggleBtn-<?= $t['id'] ?>" onclick="ajaxToggleUser(<?= $t['id'] ?>,'<?= $t['status']=='active'?'inactive':'active' ?>',this,'th')"><?= $t['status']=='active'?'Deactivate':'Activate' ?></button></td>
            </tr>
            <?php endforeach; if(empty($therapists)) echo '<tr><td colspan="7" style="text-align:center;color:#94A3B8;padding:20px;">No therapists yet.</td></tr>'; ?>
            </tbody></table></div>
        </div>
    </div>

    <!-- SERVICES -->
    <div id="tab-services" class="tab-section <?= $active_tab=='services'?'active':'' ?>">
        <div class="card">
            <div class="card-header"><h3><i class="fas fa-stethoscope"></i> Services (<span id="svcCountLabel"><?= count($services) ?></span>)</h3><button class="btn btn-primary" onclick="openModal('addServiceModal')"><i class="fas fa-plus"></i> Add Service</button></div>
            <div class="table-wrap"><table><thead><tr><th>Service Name</th><th>Duration</th><th>Price</th><th>Max Patients</th><th>Off Day</th><th>Status</th><th>Action</th></tr></thead><tbody id="servicesTbody">
            <?php foreach($services as $svc): ?>
            <tr data-svc-id="<?= $svc['id'] ?>">
                <td style="font-weight:600;"><?= htmlspecialchars($svc['service_name']) ?></td>
                <td><?= $svc['duration_minutes'] ?> min</td>
                <td><?= number_format($svc['price'],0) ?> ILS</td>
                <td><span class="badge <?= ($svc['max_patients']??4)==1?'pending':'confirmed' ?>"><?= $svc['max_patients']??4 ?> patient<?= ($svc['max_patients']??4)>1?'s':'' ?></span></td>
                <td><?= $svc['off_day']?'<span class="badge pending">'.$svc['off_day'].'</span>':'<span style="color:#94A3B8;">None</span>' ?></td>
                <td><span class="badge <?= $svc['is_active']?'active':'inactive' ?>" id="svcStatusBadge-<?= $svc['id'] ?>"><?= $svc['is_active']?'Active':'Inactive' ?></span></td>
                <td><button class="btn <?= $svc['is_active']?'btn-danger':'btn-confirm' ?>" id="svcToggleBtn-<?= $svc['id'] ?>" onclick="ajaxToggleService(<?= $svc['id'] ?>,<?= $svc['is_active']?0:1 ?>,this)"><?= $svc['is_active']?'Deactivate':'Activate' ?></button></td>
            </tr>
            <?php endforeach; if(empty($services)) echo '<tr><td colspan="7" style="text-align:center;color:#94A3B8;padding:20px;">No services yet.</td></tr>'; ?>
            </tbody></table></div>
        </div>
    </div>

    <!-- FEEDBACK -->
    <div id="tab-feedback" class="tab-section <?= $active_tab=='feedback'?'active':'' ?>">
        <div class="card">
            <div class="card-header"><h3><i class="fas fa-star"></i> Patient Feedback (<?= count($feedbacks) ?>)</h3></div>
            <div class="card-body" id="feedbackContainer">
                <?php if(empty($feedbacks)): ?><p style="text-align:center;color:#94A3B8;padding:20px;">No feedback yet.</p>
                <?php else: foreach($feedbacks as $fb): ?>
                <div class="fb-card" id="fb-<?= $fb['id'] ?>">
                    <div class="fb-top">
                        <div><div class="fb-patient"><?= htmlspecialchars($fb['patient_name']) ?></div><div class="fb-service"><?= htmlspecialchars($fb['service_name']) ?></div><div class="stars"><?= str_repeat('★',$fb['rating']).str_repeat('☆',5-$fb['rating']) ?> <span style="color:#64748B;font-size:11px;">(<?= $fb['rating'] ?>/5)</span></div></div>
                        <button class="btn btn-danger" onclick="ajaxDeleteFeedback(<?= $fb['id'] ?>,this)"><i class="fas fa-trash"></i></button>
                    </div>
                    <?php if($fb['comment']): ?><div class="fb-comment">"<?= htmlspecialchars($fb['comment']) ?>"</div><?php endif; ?>
                    <div class="fb-date"><?= date('d M Y',strtotime($fb['created_at'])) ?></div>
                </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>

    <!-- MESSAGES -->
    <div id="tab-messages" class="tab-section <?= $active_tab=='messages'?'active':'' ?>">
        <div class="card">
            <div class="card-header"><h3><i class="fas fa-envelope"></i> Sent Messages</h3><button class="btn btn-primary" onclick="openModal('msgModal')"><i class="fas fa-plus"></i> New</button></div>
            <div class="card-body" id="messagesContainer">
                <?php if(empty($messages)): ?><p style="text-align:center;color:#94A3B8;padding:20px;">No messages sent yet.</p>
                <?php else: foreach($messages as $m): ?>
                <div class="msg-item">
                    <div class="msg-top"><div><div class="msg-subject"><?= htmlspecialchars($m['subject']??'No subject') ?></div><div class="msg-to">To: <?php if($m['send_to_all']) echo 'Everyone'; elseif($m['role_target']) echo 'All '.ucfirst($m['role_target']).'s'; else echo htmlspecialchars($m['receiver_name']??'Unknown'); ?></div></div><div class="msg-time"><?= date('d M Y',strtotime($m['sent_at'])) ?></div></div>
                    <div class="msg-preview"><?= htmlspecialchars(substr($m['content'],0,100)) ?>...</div>
                </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>

    <!-- ANNOUNCEMENTS -->
    <div id="tab-announcements" class="tab-section <?= $active_tab=='announcements'?'active':'' ?>">
        <div class="card">
            <div class="card-header"><h3><i class="fas fa-bullhorn"></i> Announcements</h3><button class="btn btn-primary" onclick="openModal('annModal')"><i class="fas fa-plus"></i> New</button></div>
            <div class="card-body" id="annContainer">
                <?php if(empty($announcements)): ?><p id="noAnnMsg" style="text-align:center;color:#94A3B8;padding:20px;">No announcements yet.</p>
                <?php else: foreach($announcements as $ann): ?>
                <div class="ann-item" id="ann-<?= $ann['id'] ?>">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;">
                        <div><h4><?= htmlspecialchars($ann['title']) ?></h4><p><?= nl2br(htmlspecialchars($ann['content'])) ?></p><div class="ann-meta">By <?= htmlspecialchars($ann['author']) ?> — <?= date('d M Y',strtotime($ann['created_at'])) ?></div></div>
                        <button class="btn btn-danger" onclick="ajaxDeleteAnn(<?= $ann['id'] ?>,this)"><i class="fas fa-trash"></i></button>
                    </div>
                </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>

    <!-- REPORTS -->
    <div id="tab-reports" class="tab-section <?= $active_tab=='reports'?'active':'' ?>">
        <div class="stats-grid">
            <div class="stat-card"><div class="stat-icon blue"><i class="fas fa-calendar-check"></i></div><div><h3><?= $total_appts ?></h3><p>Total</p></div></div>
            <div class="stat-card"><div class="stat-icon green"><i class="fas fa-check"></i></div><div><h3><?= $completed_appts ?></h3><p>Completed</p></div></div>
            <div class="stat-card"><div class="stat-icon amber"><i class="fas fa-clock"></i></div><div><h3><?= $confirmed_appts ?></h3><p>Confirmed</p></div></div>
            <div class="stat-card"><div class="stat-icon red"><i class="fas fa-times"></i></div><div><h3><?= $cancelled_appts ?></h3><p>Cancelled</p></div></div>
        </div>
        <div class="card">
            <div class="card-header"><h3><i class="fas fa-chart-pie"></i> By Department</h3></div>
            <div class="card-body">
                <?php foreach($dept_stats as $d):$pct=$total_appts?round(($d['count']/$total_appts)*100):0; ?>
                <div class="dept-bar"><div class="dept-label"><?= htmlspecialchars($d['department_id']) ?></div><div class="dept-track"><div class="dept-fill" style="width:<?= max($pct,3) ?>%"></div></div><div class="dept-count"><?= $d['count'] ?>(<?= $pct ?>%)</div></div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3><i class="fas fa-percentage"></i> Rates</h3></div>
            <div class="card-body">
                <?php $rate=$total_appts>0?round(($completed_appts/$total_appts)*100):0; ?>
                <div class="dept-bar"><div class="dept-label">Completion Rate</div><div class="dept-track"><div class="dept-fill" style="width:<?= $rate ?>%"></div></div><div class="dept-count"><?= $rate ?>%</div></div>
                <?php $crate=$total_appts>0?round(($cancelled_appts/$total_appts)*100):0; ?>
                <div class="dept-bar" style="margin-top:8px;"><div class="dept-label">Cancellation Rate</div><div class="dept-track"><div class="dept-fill" style="width:<?= $crate ?>%;background:linear-gradient(90deg,#E11D48,#F43F5E);"></div></div><div class="dept-count"><?= $crate ?>%</div></div>
            </div>
        </div>
    </div>

</div><!-- end main -->

<!-- MODALS -->
<div class="modal-overlay" id="confirmModal" onclick="closeModalOut(event,'confirmModal')">
    <div class="modal">
        <h3><i class="fas fa-check-circle" style="color:#16A34A;"></i> Confirm & Assign Therapist</h3>
        <p style="font-size:12px;color:#64748B;margin-bottom:4px;">Service: <strong id="confirmServiceName">-</strong></p>
        <p style="font-size:12px;color:#64748B;margin-bottom:14px;">Choose a therapist. Patient will be notified automatically.</p>
        <input type="hidden" id="confirmApptId">
        <input type="hidden" id="selectedTherapistId">
        <div id="therapistCards" class="therapist-cards"></div>
        <p id="noTherapistMsg" style="display:none;color:#94A3B8;text-align:center;padding:16px;font-size:13px;">No active therapists available.</p>
        <div class="modal-actions">
            <button type="button" class="btn btn-outline" onclick="closeModal('confirmModal')">Cancel</button>
            <button type="button" class="btn btn-primary" id="confirmSubmitBtn" disabled onclick="submitConfirm()"><i class="fas fa-check"></i> Confirm & Notify Patient</button>
        </div>
    </div>
</div>
<div class="modal-overlay" id="statusModal" onclick="closeModalOut(event,'statusModal')">
    <div class="modal">
        <h3><i class="fas fa-edit"></i> Change Status</h3>
        <input type="hidden" id="statusApptId">
        <div class="form-group"><label>New Status</label><select id="statusSelect" required><option value="pending">Pending</option><option value="confirmed">Confirmed</option><option value="completed">Completed</option><option value="cancelled">Cancelled</option></select></div>
        <p style="font-size:11px;color:#64748B;margin-top:6px;"><i class="fas fa-info-circle"></i> Patient will receive a notification automatically.</p>
        <div class="modal-actions"><button type="button" class="btn btn-outline" onclick="closeModal('statusModal')">Cancel</button><button type="button" class="btn btn-primary" onclick="submitStatus()"><i class="fas fa-check"></i> Update</button></div>
    </div>
</div>
<div class="modal-overlay" id="addTherapistModal" onclick="closeModalOut(event,'addTherapistModal')">
    <div class="modal">
        <h3><i class="fas fa-user-plus"></i> Add New Therapist</h3>
        <div class="form-grid" id="addTherapistForm">
            <div class="form-group"><label>Full Name</label><input type="text" id="t_name" placeholder="Dr. Name" required></div>
            <div class="form-group"><label>Email</label><input type="email" id="t_email" placeholder="email@example.com" required></div>
            <div class="form-group"><label>Phone</label><input type="text" id="t_phone" placeholder="05xxxxxxxx" maxlength="10" inputmode="numeric" required></div>
            <div class="form-group"><label>Password</label><input type="password" id="t_password" placeholder="Temporary password" required></div>
            <div class="form-group full"><label>Specialization</label><select id="t_specialization" required><option value="">-- Select specialization --</option><option>علاج طبيعي أطفال</option><option>علاج طبيعي كبار</option><option>علاج طبيعي عظام وعمود فقري</option><option>علاج وظيفي</option><option>علاج نطق</option><option>تربية خاصة وتعديل سلوك</option></select></div>
        </div>
        <div class="modal-actions"><button type="button" class="btn btn-outline" onclick="closeModal('addTherapistModal')">Cancel</button><button type="button" class="btn btn-primary" id="addThBtn" onclick="submitAddTherapist()"><i class="fas fa-plus"></i> Add</button></div>
    </div>
</div>
<div class="modal-overlay" id="addServiceModal" onclick="closeModalOut(event,'addServiceModal')">
    <div class="modal">
        <h3><i class="fas fa-stethoscope"></i> Add New Service</h3>
        <div class="form-grid">
            <div class="form-group full"><label>Service Name</label><input type="text" id="s_name" required></div>
            <div class="form-group full"><label>Description</label><textarea id="s_desc"></textarea></div>
            <div class="form-group"><label>Duration (minutes)</label><input type="number" id="s_duration" value="45" min="10" required></div>
            <div class="form-group"><label>Price (ILS)</label><input type="number" id="s_price" step="0.01" placeholder="0.00" required></div>
        </div>
        <div class="modal-actions"><button type="button" class="btn btn-outline" onclick="closeModal('addServiceModal')">Cancel</button><button type="button" class="btn btn-primary" id="addSvcBtn" onclick="submitAddService()"><i class="fas fa-plus"></i> Add</button></div>
    </div>
</div>
<div class="modal-overlay" id="msgModal" onclick="closeModalOut(event,'msgModal')">
    <div class="modal">
        <h3><i class="fas fa-paper-plane"></i> Send Message</h3>
        <div class="form-grid">
            <div class="form-group"><label>Send To</label><select id="msg_target" required>
                <option value="all">Everyone</option><option value="patients">All Patients</option><option value="therapists">All Therapists</option>
                <optgroup label="Specific Patient"><?php foreach($patients as $p): ?><option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['full_name']) ?></option><?php endforeach; ?></optgroup>
                <optgroup label="Specific Therapist"><?php foreach($therapists as $t): ?><option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['full_name']) ?></option><?php endforeach; ?></optgroup>
            </select></div>
            <div class="form-group"><label>Subject</label><input type="text" id="msg_subject" placeholder="Subject" required></div>
            <div class="form-group full"><label>Message</label><textarea id="msg_content" rows="4" placeholder="Write your message..." required></textarea></div>
        </div>
        <div class="modal-actions"><button type="button" class="btn btn-outline" onclick="closeModal('msgModal')">Cancel</button><button type="button" class="btn btn-primary" id="sendMsgBtn" onclick="submitMessage()"><i class="fas fa-paper-plane"></i> Send</button></div>
    </div>
</div>
<div class="modal-overlay" id="annModal" onclick="closeModalOut(event,'annModal')">
    <div class="modal">
        <h3><i class="fas fa-bullhorn"></i> New Announcement</h3>
        <div class="form-group" style="margin-bottom:10px;"><label>Title</label><input type="text" id="ann_title" required></div>
        <div class="form-group"><label>Content</label><textarea id="ann_content" rows="5" required></textarea></div>
        <div class="modal-actions"><button type="button" class="btn btn-outline" onclick="closeModal('annModal')">Cancel</button><button type="button" class="btn btn-primary" id="addAnnBtn" onclick="submitAnnouncement()"><i class="fas fa-bullhorn"></i> Publish</button></div>
    </div>
</div>

<script>
// ===================== DATA =====================
let therapistsData = <?= $therapists_json ?>;
const SELF_URL = '<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>';

// ===================== TOAST =====================
function showToast(msg, type='success') {
    const c = document.getElementById('toastContainer');
    const t = document.createElement('div');
    t.className = 'toast' + (type==='danger'?' danger':(type==='info'?' info':''));
    t.innerHTML = msg;
    c.appendChild(t);
    requestAnimationFrame(()=>{ requestAnimationFrame(()=>{ t.classList.add('show'); }); });
    setTimeout(()=>{ t.classList.remove('show'); setTimeout(()=>t.remove(),400); }, 3800);
}

// ===================== AJAX CORE =====================
async function ajaxPost(data) {
    const fd = new FormData();
    for (const [k,v] of Object.entries(data)) fd.append(k, v);
    const res = await fetch(SELF_URL, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        body: fd
    });
    if (!res.ok) throw new Error('Network error');
    const json = await res.json();
    if (json.error === 'session_expired') {
        showToast('⚠️ Session expired, please login again.', 'danger');
        setTimeout(() => { window.location.href = '../login.php'; }, 2500);
        return null;
    }
    return json;
}

// ===================== SIDEBAR =====================
function toggleSidebar() {
    const s=document.getElementById('sidebar'),o=document.getElementById('sidebarOverlay'),ic=document.getElementById('menuIcon');
    const open=s.classList.contains('open');
    s.classList.toggle('open',!open);o.classList.toggle('show',!open);
    ic.className=open?'fas fa-bars':'fas fa-times';
}
function closeSidebar() {
    document.getElementById('sidebar').classList.remove('open');
    document.getElementById('sidebarOverlay').classList.remove('show');
    document.getElementById('menuIcon').className='fas fa-bars';
}
function setTab(tab) {
    document.querySelectorAll('.tab-section').forEach(s=>s.classList.remove('active'));
    document.querySelectorAll('.nav-item').forEach(s=>s.classList.remove('active'));
    const el=document.getElementById('tab-'+tab);
    if(el) el.classList.add('active');
    if(event&&event.currentTarget) event.currentTarget.classList.add('active');
    history.replaceState(null,'','?tab='+tab);
    closeSidebar();
}
function setTabDirect(tab) {
    document.querySelectorAll('.tab-section').forEach(s=>s.classList.remove('active'));
    document.querySelectorAll('.nav-item').forEach(s=>s.classList.remove('active'));
    document.getElementById('tab-'+tab).classList.add('active');
    history.replaceState(null,'','?tab='+tab);
}
function openModal(id){document.getElementById(id).classList.add('show');}
function closeModal(id){document.getElementById(id).classList.remove('show');}
function closeModalOut(e,id){if(e.target===document.getElementById(id))closeModal(id);}

// ===================== CONFIRM BOOKING =====================
function openConfirm(apptId, serviceName, departmentId) {
    document.getElementById('confirmApptId').value = apptId;
    document.getElementById('selectedTherapistId').value = '';
    document.getElementById('confirmSubmitBtn').disabled = true;
    document.getElementById('confirmServiceName').textContent = serviceName||'-';
    const container = document.getElementById('therapistCards');
    const noMsg     = document.getElementById('noTherapistMsg');
    const active    = therapistsData.filter(t=>t.status==='active');
    if (!active.length) {
        container.style.display='none'; noMsg.style.display='block';
    } else {
        container.style.display='grid'; noMsg.style.display='none';
        const sorted = [...active].sort((a,b)=>a.today_count-b.today_count);
        container.innerHTML = sorted.map(t=>{
            const isBusy = t.today_count>=8;
            return `<div class="therapist-card ${isBusy?'busy':''}" onclick="${isBusy?'':`selectTherapist(${t.id},this)`}" data-id="${t.id}">
                <div class="th-name">${t.full_name}</div>
                <div class="th-spec">${t.specialization||'General'}</div>
                <div class="th-count"><i class="fas fa-calendar"></i> ${t.today_count} sessions today</div>
                ${isBusy?'<span class="th-busy-badge">Heavy Schedule</span>':''}
            </div>`;
        }).join('');
    }
    openModal('confirmModal');
}
function selectTherapist(id, card) {
    document.querySelectorAll('.therapist-card').forEach(c=>c.classList.remove('selected'));
    card.classList.add('selected');
    document.getElementById('selectedTherapistId').value = id;
    document.getElementById('confirmSubmitBtn').disabled = false;
}
async function submitConfirm() {
    const apptId      = document.getElementById('confirmApptId').value;
    const therapistId = document.getElementById('selectedTherapistId').value;
    if (!therapistId) return;
    const btn = document.getElementById('confirmSubmitBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner"></span> Confirming...';
    try {
        const res = await ajaxPost({ action:'confirm_booking', appointment_id:apptId, therapist_id:therapistId });
        if (res && res.success) {
            showToast(res.message || '✅ Appointment confirmed!');
            closeModal('confirmModal');
            // Update badge in table
            const badge = document.getElementById('statusBadge-'+apptId);
            if (badge) { badge.className='badge confirmed'; badge.textContent='Confirmed'; }
            // Remove from pending list
            const pendingRow = document.querySelector('#pendingTbody tr[data-appt-id="'+apptId+'"]');
            if (pendingRow) pendingRow.style.transition='opacity 0.4s', pendingRow.style.opacity='0', setTimeout(()=>pendingRow.remove(), 400);
            // Update therapist count
            const th = therapistsData.find(t=>t.id==therapistId);
            if (th) th.today_count++;
        } else if (res) {
            showToast(res.message||'❌ Error', 'danger');
        }
    } catch(e) { showToast('❌ Network error', 'danger'); }
    btn.disabled = false;
    btn.innerHTML = '<i class="fas fa-check"></i> Confirm & Notify Patient';
}

// ===================== CANCEL =====================
async function ajaxCancel(apptId, btn) {
    if (!confirm('Cancel this appointment?')) return;
    btn.disabled = true;
    try {
        const res = await ajaxPost({ action:'cancel_booking', appointment_id:apptId });
        if (res && res.success) {
            showToast(res.message, res.type||'success');
            const badge = document.getElementById('statusBadge-'+apptId);
            if (badge) { badge.className='badge cancelled'; badge.textContent='Cancelled'; }
            const pendingRow = document.querySelector('#pendingTbody tr[data-appt-id="'+apptId+'"]');
            if (pendingRow) { pendingRow.style.opacity='0'; setTimeout(()=>pendingRow.remove(),400); }
        } else if (res) {
            showToast(res.message||'Error', 'danger');
            btn.disabled = false;
        }
    } catch(e) { showToast('❌ Network error','danger'); btn.disabled=false; }
}

// ===================== CHANGE STATUS =====================
function openStatus(apptId, currentStatus) {
    document.getElementById('statusApptId').value = apptId;
    document.getElementById('statusSelect').value = currentStatus;
    openModal('statusModal');
}
async function submitStatus() {
    const apptId = document.getElementById('statusApptId').value;
    const status = document.getElementById('statusSelect').value;
    try {
        const res = await ajaxPost({ action:'change_status', appointment_id:apptId, status:status });
        if (res && res.success) {
            showToast(res.message);
            const badge = document.getElementById('statusBadge-'+apptId);
            if (badge) { badge.className='badge '+status; badge.textContent=status.charAt(0).toUpperCase()+status.slice(1); }
            closeModal('statusModal');
        } else if (res) { showToast(res.message||'Error','danger'); }
    } catch(e) { showToast('❌ Network error','danger'); }
}

// ===================== TOGGLE USER =====================
async function ajaxToggleUser(uid, newStatus, btn, prefix) {
    btn.disabled = true;
    try {
        const res = await ajaxPost({ action:'toggle_user', user_id:uid, new_status:newStatus });
        if (res && res.success) {
            showToast(res.message);
            const badge = document.getElementById(prefix+'StatusBadge-'+uid);
            if (badge) { badge.className='badge '+newStatus; badge.textContent=newStatus.charAt(0).toUpperCase()+newStatus.slice(1); }
            const nextStatus = newStatus==='active'?'inactive':'active';
            btn.className = 'btn '+(newStatus==='active'?'btn-danger':'btn-confirm');
            btn.textContent = newStatus==='active'?'Deactivate':'Activate';
            btn.onclick = ()=>ajaxToggleUser(uid, nextStatus, btn, prefix);
        } else if (res) { showToast(res.message||'Error','danger'); }
    } catch(e) { showToast('❌ Network error','danger'); }
    btn.disabled = false;
}

// ===================== TOGGLE SERVICE =====================
async function ajaxToggleService(svcId, newActive, btn) {
    btn.disabled = true;
    try {
        const res = await ajaxPost({ action:'toggle_service', service_id:svcId, new_active:newActive });
        if (res && res.success) {
            showToast(res.message);
            const badge = document.getElementById('svcStatusBadge-'+svcId);
            if (badge) { badge.className='badge '+(newActive?'active':'inactive'); badge.textContent=newActive?'Active':'Inactive'; }
            const nextActive = newActive?0:1;
            btn.className = 'btn '+(newActive?'btn-danger':'btn-confirm');
            btn.textContent = newActive?'Deactivate':'Activate';
            btn.onclick = ()=>ajaxToggleService(svcId, nextActive, btn);
        } else if (res) { showToast(res.error||'Error','danger'); }
    } catch(e) { showToast('❌ Network error','danger'); }
    btn.disabled = false;
}

// ===================== ADD THERAPIST =====================
async function submitAddTherapist() {
    const name  = document.getElementById('t_name').value.trim();
    const email = document.getElementById('t_email').value.trim();
    const phone = document.getElementById('t_phone').value.trim();
    const pass  = document.getElementById('t_password').value;
    const spec  = document.getElementById('t_specialization').value;
    if (!name||!email||!phone||!pass) { showToast('❌ Please fill all required fields!','danger'); return; }
    const btn = document.getElementById('addThBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner"></span>';
    try {
        const res = await ajaxPost({ action:'add_therapist', t_name:name, t_email:email, t_phone:phone, t_password:pass, t_specialization:spec });
        if (res && res.success) {
            showToast(res.message);
            closeModal('addTherapistModal');
            // Clear form
            ['t_name','t_email','t_phone','t_password'].forEach(id=>document.getElementById(id).value='');
            document.getElementById('t_specialization').selectedIndex=0;
            // Add to table
            const tbody = document.getElementById('therapistsTbody');
            const t = res.therapist;
            const row = document.createElement('tr');
            row.className='new-row'; row.dataset.thId=t.id;
            row.innerHTML=`<td style="font-weight:600;">${t.full_name}</td><td>${t.specialization?'<span class="spec-badge">'+t.specialization+'</span>':'<span style="color:#94A3B8;font-size:11px;">Not set</span>'}</td><td>${t.email}</td><td>${t.phone}</td><td><span class="badge confirmed">0</span></td><td><span class="badge active" id="thStatusBadge-${t.id}">Active</span></td><td><button class="btn btn-danger" id="thToggleBtn-${t.id}" onclick="ajaxToggleUser(${t.id},'inactive',this,'th')">Deactivate</button></td>`;
            tbody.insertBefore(row, tbody.firstChild);
            // Update therapistsData for confirm modal
            therapistsData.push({id:t.id,full_name:t.full_name,specialization:t.specialization,status:'active',today_count:0});
            document.getElementById('thCountLabel').textContent = parseInt(document.getElementById('thCountLabel').textContent)+1;
        } else if (res) { showToast(res.message,'danger'); }
    } catch(e) { showToast('❌ Network error','danger'); }
    btn.disabled=false; btn.innerHTML='<i class="fas fa-plus"></i> Add';
}

// ===================== ADD SERVICE =====================
async function submitAddService() {
    const name  = document.getElementById('s_name').value.trim();
    const desc  = document.getElementById('s_desc').value.trim();
    const dur   = document.getElementById('s_duration').value;
    const price = document.getElementById('s_price').value;
    if (!name) { showToast('❌ Service name required!','danger'); return; }
    const btn = document.getElementById('addSvcBtn');
    btn.disabled=true; btn.innerHTML='<span class="spinner"></span>';
    try {
        const res = await ajaxPost({ action:'add_service', s_name:name, s_desc:desc, s_duration:dur, s_price:price });
        if (res && res.success) {
            showToast(res.message);
            closeModal('addServiceModal');
            document.getElementById('s_name').value=''; document.getElementById('s_desc').value='';
            const s = res.service;
            const tbody = document.getElementById('servicesTbody');
            const row = document.createElement('tr');
            row.className='new-row'; row.dataset.svcId=s.id;
            row.innerHTML=`<td style="font-weight:600;">${s.service_name}</td><td>${s.duration_minutes} min</td><td>${parseInt(s.price).toLocaleString()} ILS</td><td><span class="badge confirmed">4 patients</span></td><td><span style="color:#94A3B8;">None</span></td><td><span class="badge active" id="svcStatusBadge-${s.id}">Active</span></td><td><button class="btn btn-danger" id="svcToggleBtn-${s.id}" onclick="ajaxToggleService(${s.id},0,this)">Deactivate</button></td>`;
            tbody.insertBefore(row, tbody.firstChild);
            document.getElementById('svcCountLabel').textContent = parseInt(document.getElementById('svcCountLabel').textContent)+1;
        } else if (res) { showToast(res.message,'danger'); }
    } catch(e) { showToast('❌ Network error','danger'); }
    btn.disabled=false; btn.innerHTML='<i class="fas fa-plus"></i> Add';
}

// ===================== DELETE FEEDBACK =====================
async function ajaxDeleteFeedback(fid, btn) {
    if (!confirm('Delete this feedback?')) return;
    btn.disabled=true;
    try {
        const res = await ajaxPost({ action:'delete_feedback', feedback_id:fid });
        if (res && res.success) {
            showToast(res.message);
            const el = document.getElementById('fb-'+fid);
            if (el) { el.style.opacity='0'; el.style.transition='opacity 0.4s'; setTimeout(()=>el.remove(),400); }
        } else if (res) { showToast(res.message||'Error','danger'); btn.disabled=false; }
    } catch(e) { showToast('❌ Network error','danger'); btn.disabled=false; }
}

// ===================== SEND MESSAGE =====================
async function submitMessage() {
    const target  = document.getElementById('msg_target').value;
    const subject = document.getElementById('msg_subject').value.trim();
    const content = document.getElementById('msg_content').value.trim();
    if (!subject||!content) { showToast('❌ Subject and message are required!','danger'); return; }
    const btn = document.getElementById('sendMsgBtn');
    btn.disabled=true; btn.innerHTML='<span class="spinner"></span> Sending...';
    try {
        const res = await ajaxPost({ action:'send_message', target:target, subject:subject, content:content });
        if (res && res.success) {
            showToast(res.message);
            closeModal('msgModal');
            document.getElementById('msg_subject').value='';
            document.getElementById('msg_content').value='';
            // Prepend to messages list
            const container = document.getElementById('messagesContainer');
            const p = document.querySelector('#messagesContainer p');
            if (p) p.remove();
            const toLabel = target==='all'?'Everyone':target==='patients'?'All Patients':target==='therapists'?'All Therapists':'Specific User';
            const div = document.createElement('div');
            div.className='msg-item new-row';
            div.innerHTML=`<div class="msg-top"><div><div class="msg-subject">${subject}</div><div class="msg-to">To: ${toLabel}</div></div><div class="msg-time">Just now</div></div><div class="msg-preview">${content.substring(0,100)}...</div>`;
            container.insertBefore(div, container.firstChild);
        } else if (res) { showToast(res.message||'Error','danger'); }
    } catch(e) { showToast('❌ Network error','danger'); }
    btn.disabled=false; btn.innerHTML='<i class="fas fa-paper-plane"></i> Send';
}

// ===================== ADD ANNOUNCEMENT =====================
async function submitAnnouncement() {
    const title   = document.getElementById('ann_title').value.trim();
    const content = document.getElementById('ann_content').value.trim();
    if (!title||!content) { showToast('❌ Title and content required!','danger'); return; }
    const btn = document.getElementById('addAnnBtn');
    btn.disabled=true; btn.innerHTML='<span class="spinner"></span>';
    try {
        const res = await ajaxPost({ action:'add_announcement', ann_title:title, ann_content:content });
        if (res && res.success) {
            showToast(res.message);
            closeModal('annModal');
            document.getElementById('ann_title').value='';
            document.getElementById('ann_content').value='';
            const container = document.getElementById('annContainer');
            const p = document.getElementById('noAnnMsg');
            if (p) p.remove();
            const ann = res.announcement;
            const div = document.createElement('div');
            div.className='ann-item new-row'; div.id='ann-'+ann.id;
            div.innerHTML=`<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;"><div><h4>${ann.title}</h4><p>${ann.content.replace(/\n/g,'<br>')}</p><div class="ann-meta">By ${ann.author} — Just now</div></div><button class="btn btn-danger" onclick="ajaxDeleteAnn(${ann.id},this)"><i class="fas fa-trash"></i></button></div>`;
            container.insertBefore(div, container.firstChild);
        } else if (res) { showToast(res.message,'danger'); }
    } catch(e) { showToast('❌ Network error','danger'); }
    btn.disabled=false; btn.innerHTML='<i class="fas fa-bullhorn"></i> Publish';
}

// ===================== DELETE ANNOUNCEMENT =====================
async function ajaxDeleteAnn(aid, btn) {
    if (!confirm('Delete this announcement?')) return;
    btn.disabled=true;
    try {
        const res = await ajaxPost({ action:'delete_announcement', ann_id:aid });
        if (res && res.success) {
            showToast(res.message);
            const el = document.getElementById('ann-'+aid);
            if (el) { el.style.opacity='0'; el.style.transition='opacity 0.4s'; setTimeout(()=>el.remove(),400); }
        } else if (res) { showToast('Error','danger'); btn.disabled=false; }
    } catch(e) { showToast('❌ Network error','danger'); btn.disabled=false; }
}

// ===================== SESSION KEEPALIVE =====================
async function keepSessionAlive() {
    try {
        const fd = new FormData();
        fd.append('action', 'poll');
        await fetch(SELF_URL, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: fd
        });
    } catch(_) {}
}
// Keepalive every 4 minutes
setInterval(keepSessionAlive, 4 * 60 * 1000);

// ===================== LIVE POLLING =====================
let lastPending = <?= $pending_appts ?>;
async function pollUpdates() {
    try {
        const res = await fetch(SELF_URL, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: new URLSearchParams({ action: 'poll' })
        });
        const data = await res.json();
        // Silent fail on session issues during polling - don't interrupt the user
        if (!data.success) return;
        // Update stat cards
        const statEls = { statPending:data.pending, statToday:data.today, statPatients:data.patients, statTherapists:data.therapists };
        for (const [id,val] of Object.entries(statEls)) {
            const el = document.getElementById(id);
            if (el && el.textContent != val) {
                el.textContent = val;
                el.closest('.stat-card').classList.remove('updated');
                void el.closest('.stat-card').offsetWidth;
                el.closest('.stat-card').classList.add('updated');
            }
        }
        // Update pending badge
        const badge = document.getElementById('pendingBadge');
        if (badge) { badge.textContent=data.pending; badge.style.display=data.pending>0?'':'none'; }
        // Notify if new pending
        if (data.pending > lastPending) {
            showToast(`🔔 ${data.pending - lastPending} new appointment(s) pending review!`, 'info');
        }
        lastPending = data.pending;
        // Update status badges in appointments table (in case another admin changed something)
        data.appointments.forEach(a => {
            const badge = document.getElementById('statusBadge-'+a.id);
            if (badge && badge.textContent.toLowerCase() !== a.status) {
                badge.className = 'badge '+a.status;
                badge.textContent = a.status.charAt(0).toUpperCase()+a.status.slice(1);
            }
        });
    } catch(e) { /* silent fail */ }
}
setInterval(pollUpdates, 15000); // Poll every 15 seconds

// ===================== FILTER TABLE =====================
function filterTable(inputId, tableId) {
    const val  = document.getElementById(inputId).value.toLowerCase();
    const rows = document.getElementById(tableId).querySelectorAll('tbody tr');
    rows.forEach(row=>{ row.style.display=row.textContent.toLowerCase().includes(val)?'':'none'; });
}

// ===================== KEYBOARD & SCROLL =====================
document.addEventListener('keydown', e => {
    if(e.key==='Escape') {
        document.querySelectorAll('.modal-overlay.show').forEach(m=>m.classList.remove('show'));
        closeSidebar();
    }
});
window.addEventListener('scroll', () => {
    document.querySelector('.top-bar').style.boxShadow =
        window.scrollY>10?'0 4px 16px rgba(0,0,0,0.08)':'0 1px 4px rgba(0,0,0,0.06)';
});
</script>
</body>
</html>