<?php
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

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'therapist') {
    header("Location: ../login.php");
    exit();
}

include "../connect.php";

$user_id = (int)$_SESSION['user_id'];
$today   = date('Y-m-d');

// ============================================================
// AJAX: Real-time data endpoint
// ============================================================
if (isset($_GET['ajax']) && $_GET['ajax'] === 'updates') {
    header('Content-Type: application/json');
    header('Cache-Control: no-cache');

    $data = [];

    $s = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM appointments WHERE therapist_id=? AND appointment_date=? AND status NOT IN ('cancelled')");
    mysqli_stmt_bind_param($s, "is", $user_id, $today);
    mysqli_stmt_execute($s);
    $data['today_count'] = mysqli_fetch_assoc(mysqli_stmt_get_result($s))['c'] ?? 0;
    mysqli_stmt_close($s);

    $s = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM messages WHERE (receiver_id=? OR send_to_all=1 OR role_target='therapist') AND is_read=0");
    mysqli_stmt_bind_param($s, "i", $user_id);
    mysqli_stmt_execute($s);
    $data['unread_count'] = mysqli_fetch_assoc(mysqli_stmt_get_result($s))['c'] ?? 0;
    mysqli_stmt_close($s);

    $s = mysqli_prepare($conn, "
        SELECT m.*, u.full_name AS sender_name
        FROM messages m
        JOIN users u ON m.sender_id = u.id
        WHERE m.receiver_id = ? OR m.send_to_all = 1 OR m.role_target = 'therapist'
        ORDER BY m.sent_at DESC LIMIT 30
    ");
    mysqli_stmt_bind_param($s, "i", $user_id);
    mysqli_stmt_execute($s);
    $r    = mysqli_stmt_get_result($s);
    $msgs = [];
    while ($row = mysqli_fetch_assoc($r)) $msgs[] = $row;
    mysqli_free_result($r);
    mysqli_stmt_close($s);
    $data['messages'] = $msgs;

    $s = mysqli_prepare($conn, "
        SELECT a.*, u.full_name AS patient_name, u.phone AS patient_phone, u.email AS patient_email
        FROM appointments a
        JOIN users u ON a.patient_id = u.id
        WHERE a.therapist_id=? AND a.appointment_date=? AND a.status NOT IN ('cancelled')
        ORDER BY a.start_time ASC
    ");
    mysqli_stmt_bind_param($s, "is", $user_id, $today);
    mysqli_stmt_execute($s);
    $r        = mysqli_stmt_get_result($s);
    $sessions = [];
    while ($row = mysqli_fetch_assoc($r)) $sessions[] = $row;
    mysqli_free_result($r);
    mysqli_stmt_close($s);
    $data['today_sessions'] = $sessions;

    $week_end = date('Y-m-d', strtotime('+6 days'));
    $s = mysqli_prepare($conn, "
        SELECT a.*, u.full_name AS patient_name, u.phone AS patient_phone
        FROM appointments a
        JOIN users u ON a.patient_id = u.id
        WHERE a.therapist_id=? AND a.appointment_date BETWEEN ? AND ? AND a.status NOT IN ('cancelled')
        ORDER BY a.appointment_date ASC, a.start_time ASC
    ");
    mysqli_stmt_bind_param($s, "iss", $user_id, $today, $week_end);
    mysqli_stmt_execute($s);
    $r     = mysqli_stmt_get_result($s);
    $weeks = [];
    while ($row = mysqli_fetch_assoc($r)) $weeks[] = $row;
    mysqli_free_result($r);
    mysqli_stmt_close($s);
    $data['week_sessions'] = $weeks;

    $data['ok'] = true;
    echo json_encode($data);
    exit();
}

// ============================================================
// AJAX: Mark messages as read
// ============================================================
if (isset($_GET['ajax']) && $_GET['ajax'] === 'mark_read') {
    header('Content-Type: application/json');
    $sm = mysqli_prepare($conn, "UPDATE messages SET is_read=1 WHERE (receiver_id=? OR send_to_all=1 OR role_target='therapist') AND is_read=0");
    mysqli_stmt_bind_param($sm, "i", $user_id);
    mysqli_stmt_execute($sm);
    mysqli_stmt_close($sm);
    echo json_encode(['ok' => true]);
    exit();
}

// ============================================================
// HANDLE FORM ACTIONS
// ============================================================
if (isset($_POST['save_session'])) {
    $appt_id    = (int)($_POST['appointment_id'] ?? 0);
    $notes      = trim($_POST['notes'] ?? '');
    $attendance = $_POST['attendance'] ?? 'unknown';
    $status     = $attendance === 'present' ? 'completed' : 'confirmed';

    $s = mysqli_prepare($conn, "UPDATE appointments SET notes=?, attendance=?, status=? WHERE id=? AND therapist_id=?");
    mysqli_stmt_bind_param($s, "sssii", $notes, $attendance, $status, $appt_id, $user_id);
    mysqli_stmt_execute($s);
    mysqli_stmt_close($s);

    header("Location: dashboard.php?tab=today&msg=saved");
    exit();
}

if (isset($_POST['cancel_appointment'])) {
    $appt_id = (int)($_POST['appointment_id'] ?? 0);
    $s = mysqli_prepare($conn, "UPDATE appointments SET status='cancelled' WHERE id=? AND therapist_id=?");
    mysqli_stmt_bind_param($s, "ii", $appt_id, $user_id);
    mysqli_stmt_execute($s);
    mysqli_stmt_close($s);
    header("Location: dashboard.php?tab=today&msg=cancelled");
    exit();
}

if (isset($_POST['reschedule_appointment'])) {
    $appt_id  = (int)($_POST['appointment_id'] ?? 0);
    $new_date = $_POST['new_date'] ?? '';
    $new_time = $_POST['new_time'] ?? '';

    $cs = mysqli_prepare($conn, "
        SELECT id FROM appointments
        WHERE therapist_id=? AND appointment_date=? AND start_time=?
        AND status NOT IN ('cancelled') AND id != ?
    ");
    mysqli_stmt_bind_param($cs, "issi", $user_id, $new_date, $new_time, $appt_id);
    mysqli_stmt_execute($cs);
    $conflict = mysqli_num_rows(mysqli_stmt_get_result($cs));
    mysqli_stmt_close($cs);

    if ($conflict > 0) {
        header("Location: dashboard.php?tab=today&msg=conflict");
        exit();
    }

    $s = mysqli_prepare($conn, "UPDATE appointments SET appointment_date=?, start_time=?, status='confirmed' WHERE id=? AND therapist_id=?");
    mysqli_stmt_bind_param($s, "ssii", $new_date, $new_time, $appt_id, $user_id);
    mysqli_stmt_execute($s);
    mysqli_stmt_close($s);
    header("Location: dashboard.php?tab=today&msg=rescheduled");
    exit();
}

if (isset($_POST['save_availability'])) {
    $avail_check = mysqli_query($conn, "SHOW TABLES LIKE 'availability'");
    if ($avail_check && mysqli_num_rows($avail_check) == 0) {
        mysqli_query($conn, "CREATE TABLE availability (
            id INT AUTO_INCREMENT PRIMARY KEY,
            therapist_id INT NOT NULL,
            day_of_week VARCHAR(20) NOT NULL,
            start_time TIME NOT NULL,
            end_time TIME NOT NULL,
            is_available TINYINT(1) DEFAULT 1
        )");
    }
    if ($avail_check) mysqli_free_result($avail_check);

    $ds = mysqli_prepare($conn, "DELETE FROM availability WHERE therapist_id=?");
    mysqli_stmt_bind_param($ds, "i", $user_id);
    mysqli_stmt_execute($ds);
    mysqli_stmt_close($ds);

    if (!empty($_POST['days'])) {
        foreach ($_POST['days'] as $day) {
            $start = $_POST['start_' . $day] ?? '';
            $end   = $_POST['end_' . $day] ?? '';
            $avail = isset($_POST['avail_' . $day]) ? 1 : 0;
            if ($start && $end) {
                $is = mysqli_prepare($conn, "INSERT INTO availability (therapist_id, day_of_week, start_time, end_time, is_available) VALUES (?,?,?,?,?)");
                mysqli_stmt_bind_param($is, "isssi", $user_id, $day, $start, $end, $avail);
                mysqli_stmt_execute($is);
                mysqli_stmt_close($is);
            }
        }
    }
    header("Location: dashboard.php?tab=availability&msg=avail_saved");
    exit();
}

// ============================================================
// FETCH INITIAL DATA
// ============================================================
$stmt = mysqli_prepare($conn, "SELECT * FROM users WHERE id = ?");
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$user) {
    header("Location: ../login.php");
    exit();
}

$stmt2 = mysqli_prepare($conn, "
    SELECT a.*, u.full_name AS patient_name, u.phone AS patient_phone, u.email AS patient_email
    FROM appointments a
    JOIN users u ON a.patient_id = u.id
    WHERE a.therapist_id = ? AND a.appointment_date = ? AND a.status NOT IN ('cancelled')
    ORDER BY a.start_time ASC
");
mysqli_stmt_bind_param($stmt2, "is", $user_id, $today);
mysqli_stmt_execute($stmt2);
$r2             = mysqli_stmt_get_result($stmt2);
$today_sessions = [];
while ($row = mysqli_fetch_assoc($r2)) $today_sessions[] = $row;
mysqli_free_result($r2);
mysqli_stmt_close($stmt2);

$week_end = date('Y-m-d', strtotime('+6 days'));
$stmt3    = mysqli_prepare($conn, "
    SELECT a.*, u.full_name AS patient_name, u.phone AS patient_phone
    FROM appointments a
    JOIN users u ON a.patient_id = u.id
    WHERE a.therapist_id = ? AND a.appointment_date BETWEEN ? AND ? AND a.status NOT IN ('cancelled')
    ORDER BY a.appointment_date ASC, a.start_time ASC
");
mysqli_stmt_bind_param($stmt3, "iss", $user_id, $today, $week_end);
mysqli_stmt_execute($stmt3);
$r3            = mysqli_stmt_get_result($stmt3);
$week_sessions = [];
while ($row = mysqli_fetch_assoc($r3)) $week_sessions[] = $row;
mysqli_free_result($r3);
mysqli_stmt_close($stmt3);

$stmt4 = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM appointments WHERE therapist_id=? AND status='completed'");
mysqli_stmt_bind_param($stmt4, "i", $user_id);
mysqli_stmt_execute($stmt4);
$completed_count = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt4))['c'] ?? 0;
mysqli_stmt_close($stmt4);

$stmt5 = mysqli_prepare($conn, "
    SELECT m.*, u.full_name AS sender_name
    FROM messages m
    JOIN users u ON m.sender_id = u.id
    WHERE m.receiver_id = ? OR m.send_to_all = 1 OR m.role_target = 'therapist'
    ORDER BY m.sent_at DESC
");
mysqli_stmt_bind_param($stmt5, "i", $user_id);
mysqli_stmt_execute($stmt5);
$r5       = mysqli_stmt_get_result($stmt5);
$messages = [];
while ($row = mysqli_fetch_assoc($r5)) $messages[] = $row;
mysqli_free_result($r5);
mysqli_stmt_close($stmt5);

$stmt6 = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM messages WHERE (receiver_id=? OR send_to_all=1 OR role_target='therapist') AND is_read=0");
mysqli_stmt_bind_param($stmt6, "i", $user_id);
mysqli_stmt_execute($stmt6);
$unread_count = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt6))['c'] ?? 0;
mysqli_stmt_close($stmt6);

$availability      = [];
$avail_table_check = mysqli_query($conn, "SHOW TABLES LIKE 'availability'");
$avail_exists      = $avail_table_check && mysqli_num_rows($avail_table_check) > 0;
if ($avail_table_check) mysqli_free_result($avail_table_check);

if ($avail_exists) {
    $stmt7 = mysqli_prepare($conn, "
        SELECT * FROM availability WHERE therapist_id=?
        ORDER BY FIELD(day_of_week,'Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday')
    ");
    mysqli_stmt_bind_param($stmt7, "i", $user_id);
    mysqli_stmt_execute($stmt7);
    $r7 = mysqli_stmt_get_result($stmt7);
    while ($row = mysqli_fetch_assoc($r7)) $availability[$row['day_of_week']] = $row;
    mysqli_free_result($r7);
    mysqli_stmt_close($stmt7);
}

$first_name    = explode(' ', $user['full_name'])[0];
$avatar_letter = strtoupper(substr($user['full_name'], 0, 1));
$active_tab    = $_GET['tab'] ?? 'today';
$msg           = $_GET['msg'] ?? '';
$days_of_week  = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

// ============================================================
// RENDER HELPERS
// ============================================================
function renderSessionCard($s) {
    ob_start();
    $status = htmlspecialchars($s['status']);
    ?>
    <div class="session-card <?= $status ?>-card" data-appt-id="<?= (int)$s['id'] ?>">
        <div class="session-top">
            <div class="patient-info">
                <div class="patient-avatar"
                     onclick='openPatientModal(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>)'
                     title="View patient details">
                    <?= strtoupper(substr($s['patient_name'], 0, 1)) ?>
                </div>
                <div>
                    <div class="patient-name">
                        <?= htmlspecialchars($s['patient_name']) ?>
                        <span style="font-size:11px;color:#5ca982;font-weight:500;margin-left:6px;cursor:pointer;"
                              onclick='openPatientModal(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>)'>
                            <i class="fas fa-info-circle"></i> Details
                        </span>
                    </div>
                    <div class="patient-meta">
                        <i class="fas fa-phone"></i> <?= htmlspecialchars($s['patient_phone'] ?? 'N/A') ?>
                    </div>
                </div>
            </div>
            <div class="session-badges">
                <span class="badge time-badge">
                    <i class="fas fa-clock"></i> <?= date('g:i A', strtotime($s['start_time'])) ?>
                </span>
                <span class="badge service-badge"><?= htmlspecialchars($s['service_name'] ?? 'N/A') ?></span>
                <span class="badge <?= $status ?>" data-status="<?= $status ?>"><?= ucfirst($s['status']) ?></span>
            </div>
        </div>

        <?php if (!empty($s['notes'])): ?>
        <div class="existing-notes">
            <strong><i class="fas fa-notes-medical"></i> Session Notes:</strong>
            <?= nl2br(htmlspecialchars($s['notes'])) ?>
        </div>
        <?php endif; ?>

        <?php if ($s['status'] != 'cancelled'): ?>
        <div class="notes-section">
            <form method="POST" class="session-form">
                <input type="hidden" name="appointment_id" value="<?= (int)$s['id'] ?>">
                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-user-check"></i> Attendance</label>
                        <select name="attendance" required>
                            <?php $att = $s['attendance'] ?? 'unknown'; ?>
                            <option value="unknown" <?= $att == 'unknown' ? 'selected' : '' ?>>Not marked yet</option>
                            <option value="present" <?= $att == 'present' ? 'selected' : '' ?>>Present</option>
                            <option value="absent"  <?= $att == 'absent'  ? 'selected' : '' ?>>Absent</option>
                        </select>
                    </div>
                    <div style="display:flex;align-items:flex-end;">
                        <button type="submit" name="save_session" class="btn btn-primary" style="width:100%;">
                            <i class="fas fa-save"></i> Save Session
                        </button>
                    </div>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-notes-medical"></i> Session Notes / Treatment Plan</label>
                    <textarea name="notes" placeholder="Write session notes, treatment plan, patient progress..."><?= htmlspecialchars($s['notes'] ?? '') ?></textarea>
                </div>
            </form>
        </div>
        <div class="session-actions">
            <button class="btn btn-warning"
                    onclick="openRescheduleModal(<?= (int)$s['id'] ?>, '<?= htmlspecialchars(addslashes($s['patient_name'])) ?>')">
                <i class="fas fa-calendar-alt"></i> Reschedule
            </button>
            <button class="btn btn-danger"
                    onclick="confirmCancel(<?= (int)$s['id'] ?>, '<?= htmlspecialchars(addslashes($s['patient_name'])) ?>')">
                <i class="fas fa-times"></i> Cancel Appointment
            </button>
        </div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

function renderMsgCard($m) {
    ob_start();
    $unread = !$m['is_read'] ? 'unread' : '';
    ?>
    <div class="msg-card <?= $unread ?>"
         data-msg-id="<?= (int)$m['id'] ?>"
         onclick='openMsgModal(<?= json_encode($m, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>)'>
        <div class="msg-top">
            <div class="msg-sender-info">
                <div class="msg-avatar"><?= strtoupper(substr($m['sender_name'], 0, 1)) ?></div>
                <div>
                    <div class="msg-sender-name"><?= htmlspecialchars($m['sender_name']) ?></div>
                    <div class="msg-sender-type">
                        <?php
                        if ($m['send_to_all'])            echo 'Sent to everyone';
                        elseif ($m['role_target'] == 'therapist') echo 'Sent to all therapists';
                        else                              echo 'Sent to you';
                        ?>
                    </div>
                </div>
            </div>
            <div style="display:flex;align-items:center;gap:8px;">
                <?php if (!$m['is_read']): ?><div class="unread-dot"></div><?php endif; ?>
                <div class="msg-time-small"><?= date('d M Y', strtotime($m['sent_at'])) ?></div>
            </div>
        </div>
        <div class="msg-subject">
            <?php if ($m['send_to_all'] || $m['role_target'] == 'therapist'): ?>
            <span class="badge service-badge"><i class="fas fa-bullhorn"></i> Update</span>
            <?php endif; ?>
            <?= htmlspecialchars($m['subject'] ?? 'Message') ?>
        </div>
        <div class="msg-preview"><?= htmlspecialchars(substr($m['content'], 0, 100)) ?>...</div>
    </div>
    <?php
    return ob_get_clean();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Therapist Dashboard | Royal Care</title>
    <link rel="icon" type="image/x-icon" href="../images/logo-removebg-preview.png">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../main.css">
    <style>
        body { padding-top: 0 !important; background: #ebeff2; font-family: 'Poppins', sans-serif; }

        /* TOP BAR */
        .top-bar { margin-top: 0 !important; background: white; border-bottom: 1px solid #F1F5F9; padding: 12px 0; position: sticky; top: 0; z-index: 100; box-shadow: 0 2px 8px rgba(0,0,0,.05); }
        .top-bar-inner { max-width: 1300px; margin: 0 auto; padding: 0 3%; display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .back-btn { display: inline-flex; align-items: center; gap: 8px; background: #F8FAFC; border: 1px solid #E2E8F0; color: #475569; font-size: 13px; font-weight: 600; padding: 8px 16px; border-radius: 10px; text-decoration: none; transition: .2s; font-family: 'Poppins', sans-serif; }
        .back-btn:hover { background: #EFF6FF; border-color: #BFDBFE; color: #2563EB; transform: translateX(-2px); }
        .back-btn i { font-size: 12px; }
        .top-bar-brand { display: flex; align-items: center; gap: 8px; font-weight: 700; color: #1E3A5F; font-size: 15px; }
        .top-bar-brand img { height: 30px; width: auto; }

        /* LAYOUT */
        .dash-layout { display: flex; max-width: 1300px; margin: 32px auto 60px; padding: 0 3%; gap: 24px; align-items: flex-start; }
        .dash-sidebar { width: 240px; flex-shrink: 0; position: sticky; top: 72px; }
        .dash-main { flex: 1; min-width: 0; }

        /* SIDEBAR */
        .sidebar-profile { background: linear-gradient(145deg, #1E3A5F, #2D7EA3); border-radius: 20px; padding: 24px 18px; text-align: center; margin-bottom: 14px; }
        .sidebar-avatar { width: 66px; height: 66px; border-radius: 50%; background: rgba(255,255,255,.2); border: 3px solid rgba(255,255,255,.35); display: flex; align-items: center; justify-content: center; font-size: 26px; color: white; font-weight: 700; margin: 0 auto 12px; }
        .sidebar-name { color: white; font-weight: 700; font-size: 14px; }
        .sidebar-spec { color: rgba(255,255,255,.7); font-size: 11px; margin-top: 3px; }
        .sidebar-stats { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 14px; }
        .sidebar-stat { background: rgba(255,255,255,.12); border-radius: 10px; padding: 8px; text-align: center; }
        .sidebar-stat strong { display: block; color: white; font-size: 18px; font-weight: 700; }
        .sidebar-stat span { color: rgba(255,255,255,.65); font-size: 10px; }
        .sidebar-nav { background: white; border-radius: 20px; padding: 10px; box-shadow: 0 2px 12px rgba(0,0,0,.06); border: 1px solid #F1F5F9; }
        .nav-section-label { font-size: 10px; font-weight: 700; color: #94A3B8; text-transform: uppercase; letter-spacing: 1px; padding: 8px 10px 3px; }
        .nav-link, .logout-nav { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 12px; color: #475569; font-size: 13px; font-weight: 500; cursor: pointer; transition: .2s; margin-bottom: 2px; border: none; background: transparent; width: 100%; font-family: 'Poppins', sans-serif; text-align: left; text-decoration: none; position: relative; }
        .nav-link:hover, .logout-nav:hover { background: #F8FAFC; color: #0F172A; }
        .nav-link.active { background: linear-gradient(135deg, rgba(92,169,130,.12), rgba(30,58,95,.07)); color: #1E3A5F; font-weight: 600; }
        .nav-link.active::before { content: ''; position: absolute; left: 0; top: 20%; bottom: 20%; width: 3px; border-radius: 999px; background: linear-gradient(#5ca982, #1E3A5F); }
        .nav-icon { width: 34px; height: 34px; border-radius: 9px; display: flex; align-items: center; justify-content: center; font-size: 14px; flex-shrink: 0; background: #F1F5F9; color: #64748B; transition: .2s; }
        .nav-link.active .nav-icon { background: linear-gradient(135deg, #5ca982, #1E3A5F); color: white; }
        .nav-badge { margin-left: auto; background: #E11D48; color: white; font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 999px; }
        .logout-nav { color: #B91C1C; margin-top: 8px; }

        /* HEADER */
        .dash-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 22px; flex-wrap: wrap; gap: 10px; }
        .dash-header h1 { font-size: 21px; color: #0F172A; font-weight: 700; margin: 0; }
        .dash-header p { color: #64748B; font-size: 12px; margin-top: 3px; }

        /* LIVE INDICATOR */
        .live-indicator { display: inline-flex; align-items: center; gap: 6px; background: #DCFCE7; border: 1px solid #BBF7D0; color: #166534; font-size: 11px; font-weight: 600; padding: 4px 10px; border-radius: 999px; }
        .live-dot { width: 7px; height: 7px; border-radius: 50%; background: #16A34A; animation: pulse-dot 1.5s ease-in-out infinite; }
        @keyframes pulse-dot { 0%, 100% { opacity: 1; transform: scale(1); } 50% { opacity: .5; transform: scale(.8); } }

        /* TOAST */
        #toast-container { position: fixed; bottom: 24px; right: 24px; z-index: 9999; display: flex; flex-direction: column; gap: 10px; pointer-events: none; }
        .toast { background: white; border-radius: 14px; padding: 14px 18px; box-shadow: 0 8px 32px rgba(0,0,0,.15); display: flex; align-items: center; gap: 12px; min-width: 280px; max-width: 360px; pointer-events: auto; animation: toast-in .35s cubic-bezier(.34,1.56,.64,1) forwards; border: 1px solid #F1F5F9; }
        .toast.removing { animation: toast-out .3s ease forwards; }
        @keyframes toast-in { from { opacity: 0; transform: translateY(20px) scale(.95); } to { opacity: 1; transform: translateY(0) scale(1); } }
        @keyframes toast-out { from { opacity: 1; } to { opacity: 0; transform: translateY(10px); } }
        .toast-icon { width: 36px; height: 36px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 15px; flex-shrink: 0; }
        .toast-icon.info    { background: #EFF6FF; color: #2563EB; }
        .toast-icon.success { background: #DCFCE7; color: #16A34A; }
        .toast-icon.warning { background: #FFFBEB; color: #D97706; }
        .toast-icon.msg     { background: #FAF5FF; color: #7C3AED; }
        .toast-body { flex: 1; min-width: 0; }
        .toast-title { font-size: 13px; font-weight: 700; color: #0F172A; margin-bottom: 2px; }
        .toast-desc  { font-size: 11px; color: #64748B; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .toast-close { background: none; border: none; color: #94A3B8; cursor: pointer; font-size: 14px; padding: 2px; flex-shrink: 0; }

        /* ALERTS */
        .alert { padding: 11px 16px; border-radius: 11px; margin-bottom: 18px; font-size: 13px; font-weight: 500; display: flex; align-items: center; gap: 8px; }
        .alert.success { background: #DCFCE7; color: #166534; border: 1px solid #BBF7D0; }
        .alert.warning { background: #FEF9C3; color: #854D0E; border: 1px solid #FDE68A; }
        .alert.danger  { background: #FEE2E2; color: #B91C1C; border: 1px solid #FECACA; }

        /* STATS */
        .stats-row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; margin-bottom: 22px; }
        .stat-card { background: white; border-radius: 14px; padding: 16px; display: flex; align-items: center; gap: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.05); border: 1px solid #F1F5F9; transition: .3s; }
        .stat-card.updated { animation: stat-flash .6s ease; }
        @keyframes stat-flash { 0% { background: white; } 50% { background: #F0FDF4; } 100% { background: white; } }
        .stat-icon { width: 44px; height: 44px; border-radius: 11px; display: flex; align-items: center; justify-content: center; font-size: 17px; flex-shrink: 0; }
        .stat-icon.blue  { background: #EFF6FF; color: #2563EB; }
        .stat-icon.green { background: #F0FDF4; color: #16A34A; }
        .stat-icon.amber { background: #FFFBEB; color: #D97706; }
        .stat-card h3 { font-size: 22px; color: #0F172A; font-weight: 700; margin: 0; }
        .stat-card p  { color: #64748B; font-size: 11px; margin: 0; }

        /* TABS */
        .tab-section { display: none; }
        .tab-section.active { display: block; animation: fadeIn .25s ease; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: translateY(0); } }
        .section-title { font-size: 15px; font-weight: 700; color: #0F172A; margin-bottom: 14px; display: flex; align-items: center; gap: 8px; }
        .section-title::before { content: ''; width: 4px; height: 18px; background: linear-gradient(#5ca982, #1E3A5F); border-radius: 999px; flex-shrink: 0; }

        /* SESSION CARDS */
        .session-card, .week-day, .msg-card, .empty { background: white; border-radius: 16px; box-shadow: 0 2px 8px rgba(0,0,0,.05); border: 1px solid #F1F5F9; }
        .session-card { padding: 18px 20px; margin-bottom: 12px; transition: .25s; }
        .session-card:hover { border-color: #5ca982; box-shadow: 0 4px 16px rgba(92,169,130,.1); }
        .session-card.completed-card { border-left: 4px solid #16A34A; }
        .session-card.pending-card   { border-left: 4px solid #D97706; }
        .session-card.confirmed-card { border-left: 4px solid #2563EB; }
        .session-card.new-session { animation: new-card-in .5s cubic-bezier(.34,1.56,.64,1) forwards; }
        @keyframes new-card-in { from { opacity: 0; transform: translateY(-12px) scale(.97); } to { opacity: 1; transform: translateY(0) scale(1); } }
        .session-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 12px; flex-wrap: wrap; }
        .patient-info { display: flex; align-items: center; gap: 12px; }
        .patient-avatar { width: 44px; height: 44px; border-radius: 12px; background: linear-gradient(135deg, #5ca982, #1E3A5F); display: flex; align-items: center; justify-content: center; color: white; font-weight: 700; font-size: 16px; flex-shrink: 0; cursor: pointer; transition: .2s; }
        .patient-avatar:hover { transform: scale(1.05); }
        .patient-name { font-weight: 600; color: #0F172A; font-size: 14px; }
        .patient-meta { color: #64748B; font-size: 12px; margin-top: 2px; }
        .session-badges { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .session-actions { display: flex; gap: 8px; margin-top: 12px; padding-top: 12px; border-top: 1px solid #F1F5F9; flex-wrap: wrap; }

        /* BADGES */
        .badge { padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 600; white-space: nowrap; }
        .badge.pending     { background: #FEF9C3; color: #854D0E; }
        .badge.confirmed   { background: #DCFCE7; color: #166634; }
        .badge.completed   { background: #F1F5F9; color: #475569; }
        .badge.cancelled   { background: #FEE2E2; color: #B91C1C; }
        .badge.time-badge  { background: #EFF6FF; color: #2563EB; }
        .badge.service-badge { background: #FAF5FF; color: #7C3AED; }

        /* NOTES */
        .notes-section  { border-top: 1px solid #F1F5F9; padding-top: 12px; margin-top: 12px; }
        .existing-notes { background: #F0FDF4; border-radius: 10px; padding: 12px; font-size: 13px; color: #166634; line-height: 1.6; margin-bottom: 10px; border: 1px solid #BBF7D0; }
        .existing-notes strong { display: block; margin-bottom: 4px; font-size: 12px; }

        /* FORMS */
        .session-form { display: grid; gap: 10px; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .form-group { display: flex; flex-direction: column; gap: 4px; }
        .form-group label { font-size: 12px; font-weight: 600; color: #374151; }
        .form-group select,
        .form-group textarea,
        .form-group input[type="date"],
        .form-group input[type="time"] { width: 100%; padding: 8px 11px; border: 1px solid #CBD5E1; border-radius: 8px; font-size: 12px; background: #F8FAFC; font-family: 'Poppins', sans-serif; transition: .2s; box-sizing: border-box; }
        .form-group select:focus,
        .form-group textarea:focus,
        .form-group input:focus { outline: none; border-color: #5ca982; background: white; box-shadow: 0 0 0 3px rgba(92,169,130,.15); }
        .form-group textarea { resize: vertical; min-height: 70px; }

        /* BUTTONS */
        .btn { padding: 7px 14px; border-radius: 9px; font-size: 12px; font-weight: 600; cursor: pointer; border: none; font-family: 'Poppins', sans-serif; transition: .2s; display: inline-flex; align-items: center; gap: 6px; }
        .btn-primary { background: linear-gradient(135deg, #5ca982, #1E3A5F); color: white; }
        .btn-outline  { background: white; border: 1px solid #CBD5E1; color: #475569; }
        .btn-danger   { background: #FEE2E2; color: #B91C1C; border: 1px solid #FECACA; }
        .btn-warning  { background: #FEF9C3; color: #854D0E; border: 1px solid #FDE68A; }

        /* WEEK */
        .week-day { margin-bottom: 12px; overflow: hidden; }
        .week-day-header { padding: 12px 18px; background: #F8FAFC; border-bottom: 1px solid #F1F5F9; display: flex; justify-content: space-between; align-items: center; }
        .week-day-header h4 { font-size: 13px; font-weight: 700; color: #0F172A; }
        .week-day-header.today-header { background: linear-gradient(135deg, rgba(92,169,130,.1), rgba(30,58,95,.06)); }
        .week-session { padding: 12px 18px; border-bottom: 1px solid #F9FAFB; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
        .week-session:last-child { border: none; }
        .week-session-info { display: flex; align-items: center; gap: 12px; }
        .time-box { background: #EFF6FF; color: #2563EB; padding: 6px 10px; border-radius: 8px; font-size: 12px; font-weight: 700; white-space: nowrap; flex-shrink: 0; }

        /* AVAILABILITY */
        .avail-card { background: white; border-radius: 14px; padding: 18px 20px; margin-bottom: 10px; box-shadow: 0 2px 8px rgba(0,0,0,.05); border: 1px solid #F1F5F9; display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
        .avail-day-label { width: 100px; font-weight: 700; color: #0F172A; font-size: 13px; flex-shrink: 0; }
        .avail-toggle { display: flex; align-items: center; gap: 8px; }
        .toggle-switch { position: relative; width: 40px; height: 22px; }
        .toggle-switch input { opacity: 0; width: 0; height: 0; }
        .toggle-slider { position: absolute; inset: 0; cursor: pointer; background: #CBD5E1; border-radius: 999px; transition: .3s; }
        .toggle-slider::before { content: ''; position: absolute; height: 16px; width: 16px; left: 3px; bottom: 3px; background: white; border-radius: 50%; transition: .3s; }
        .toggle-switch input:checked + .toggle-slider { background: #5ca982; }
        .toggle-switch input:checked + .toggle-slider::before { transform: translateX(18px); }
        .avail-times { display: flex; align-items: center; gap: 10px; flex: 1; flex-wrap: wrap; }
        .avail-times label { font-size: 11px; color: #64748B; font-weight: 600; }
        .avail-times input[type="time"] { padding: 5px 9px; border: 1px solid #CBD5E1; border-radius: 8px; font-size: 12px; background: #F8FAFC; font-family: 'Poppins', sans-serif; }
        .avail-status { padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 600; }
        .avail-status.on  { background: #DCFCE7; color: #166634; }
        .avail-status.off { background: #F1F5F9; color: #64748B; }

        /* MESSAGES */
        .msg-card { padding: 16px 18px; margin-bottom: 10px; cursor: pointer; transition: .25s; }
        .msg-card.unread { border-left: 4px solid #2563EB; background: #EFF6FF; }
        .msg-card:hover { border-color: #5ca982; }
        .msg-card.new-msg { animation: new-card-in .5s cubic-bezier(.34,1.56,.64,1) forwards; }
        .msg-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 6px; }
        .msg-sender-info { display: flex; align-items: center; gap: 10px; }
        .msg-avatar { width: 34px; height: 34px; border-radius: 9px; background: linear-gradient(135deg, #5ca982, #1E3A5F); display: flex; align-items: center; justify-content: center; color: white; font-weight: 700; font-size: 13px; flex-shrink: 0; }
        .msg-sender-name { font-weight: 600; color: #0F172A; font-size: 13px; }
        .msg-sender-type, .msg-time-small { font-size: 11px; color: #64748B; }
        .msg-subject  { font-weight: 600; color: #0F172A; font-size: 13px; margin-bottom: 3px; }
        .msg-preview  { font-size: 12px; color: #475569; }
        .unread-dot   { width: 7px; height: 7px; border-radius: 50%; background: #2563EB; flex-shrink: 0; }

        /* EMPTY */
        .empty { text-align: center; padding: 40px 20px; color: #64748B; }
        .empty i { font-size: 32px; margin-bottom: 10px; color: #CBD5E1; display: block; }
        .empty p { font-size: 13px; }

        /* MODALS */
        .modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.45); z-index: 2000; align-items: center; justify-content: center; padding: 16px; }
        .modal-overlay.show { display: flex; }
        .modal { background: white; border-radius: 20px; padding: 24px; width: 100%; max-width: 500px; box-shadow: 0 20px 60px rgba(0,0,0,.15); max-height: 90vh; overflow-y: auto; }
        .modal h3 { font-size: 16px; color: #0F172A; margin-bottom: 16px; font-weight: 700; }
        .modal-close { width: 100%; margin-top: 14px; padding: 10px; border: none; border-radius: 10px; background: #F1F5F9; color: #475569; font-weight: 600; cursor: pointer; font-size: 13px; font-family: 'Poppins', sans-serif; }
        .modal-msg-body { background: #F8FAFC; border-radius: 10px; padding: 14px; font-size: 13px; color: #374151; line-height: 1.7; white-space: pre-wrap; }
        .patient-detail-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px; }
        .detail-item { background: #F8FAFC; border-radius: 10px; padding: 11px; border: 1px solid #F1F5F9; }
        .detail-item label { display: block; font-size: 10px; font-weight: 700; color: #94A3B8; text-transform: uppercase; letter-spacing: .5px; margin-bottom: 4px; }
        .detail-item span { font-size: 13px; color: #0F172A; font-weight: 500; }
        .reschedule-form .form-row { margin-bottom: 10px; }

        /* RESPONSIVE */
        @media (max-width: 900px) {
            .dash-layout { flex-direction: column; }
            .dash-sidebar { width: 100%; position: static; }
            .sidebar-nav { display: grid; grid-template-columns: repeat(2, 1fr); }
            .nav-section-label { display: none; }
            .stats-row { grid-template-columns: 1fr 1fr; }
            .form-row { grid-template-columns: 1fr; }
            .patient-detail-grid { grid-template-columns: 1fr; }
            .avail-card { flex-direction: column; align-items: flex-start; }
            .top-bar-brand { display: none; }
        }
        @media (max-width: 480px) {
            .stats-row { grid-template-columns: 1fr; }
            .back-btn { padding: 8px 10px; font-size: 0; }
            .back-btn i { font-size: 14px; }
        }
    </style>
</head>
<body>

<div id="toast-container"></div>

<!-- TOP BAR -->
<div class="top-bar">
    <div class="top-bar-inner">
        <a href="../main.html" class="back-btn">
            <i class="fas fa-arrow-left"></i>
            Back to Home
        </a>
        <div class="top-bar-brand">
            <img src="../images/logo-removebg-preview.png" alt="Rehab Smart">
            Rehab Smart
        </div>
        <a href="../logout.php" class="back-btn" style="color:#B91C1C;border-color:#FECACA;background:#FEF2F2;">
            <i class="fas fa-sign-out-alt"></i>
            Logout
        </a>
    </div>
</div>

<!-- LAYOUT -->
<div class="dash-layout">

    <!-- SIDEBAR -->
    <div class="dash-sidebar">
        <div class="sidebar-profile">
            <div class="sidebar-avatar"><?= htmlspecialchars($avatar_letter) ?></div>
            <div class="sidebar-name">Dr. <?= htmlspecialchars($user['full_name']) ?></div>
            <div class="sidebar-spec"><i class="fas fa-stethoscope"></i> Therapist</div>
            <div class="sidebar-stats">
                <div class="sidebar-stat">
                    <strong id="sidebar-today-count"><?= count($today_sessions) ?></strong>
                    <span>Today</span>
                </div>
                <div class="sidebar-stat">
                    <strong><?= $completed_count ?></strong>
                    <span>Completed</span>
                </div>
            </div>
        </div>

        <div class="sidebar-nav">
            <div class="nav-section-label">Sessions</div>
            <button class="nav-link <?= $active_tab == 'today' ? 'active' : '' ?>"
                    onclick="switchTab('today')" id="nav-today">
                <div class="nav-icon"><i class="fas fa-calendar-day"></i></div>
                <span>Today's Sessions</span>
                <span class="nav-badge" id="badge-today"
                      style="<?= count($today_sessions) > 0 ? '' : 'display:none' ?>">
                    <?= count($today_sessions) ?>
                </span>
            </button>

            <button class="nav-link <?= $active_tab == 'week' ? 'active' : '' ?>"
                    onclick="switchTab('week')" id="nav-week">
                <div class="nav-icon"><i class="fas fa-calendar-week"></i></div>
                <span>Weekly Schedule</span>
            </button>

            <div class="nav-section-label" style="margin-top:8px;">Management</div>
            <button class="nav-link <?= $active_tab == 'availability' ? 'active' : '' ?>"
                    onclick="switchTab('availability')" id="nav-availability">
                <div class="nav-icon"><i class="fas fa-clock"></i></div>
                <span>My Availability</span>
            </button>

            <div class="nav-section-label" style="margin-top:8px;">Communication</div>
            <button class="nav-link <?= $active_tab == 'messages' ? 'active' : '' ?>"
                    onclick="switchTab('messages')" id="nav-messages">
                <div class="nav-icon"><i class="fas fa-envelope"></i></div>
                <span>Messages</span>
                <span class="nav-badge" id="badge-messages"
                      style="<?= $unread_count > 0 ? '' : 'display:none' ?>">
                    <?= $unread_count ?>
                </span>
            </button>

            <a href="../logout.php" class="logout-nav">
                <div class="nav-icon" style="background:#FEE2E2;color:#B91C1C;">
                    <i class="fas fa-sign-out-alt"></i>
                </div>
                <span>Logout</span>
            </a>
        </div>
    </div>

    <!-- MAIN CONTENT -->
    <div class="dash-main">
        <div class="dash-header">
            <div>
                <h1>
                    Good <?= date('H') < 12 ? 'Morning' : (date('H') < 17 ? 'Afternoon' : 'Evening') ?>,
                    Dr. <?= htmlspecialchars($first_name) ?>!
                </h1>
                <p>
                    <?= date('l, d F Y') ?> &nbsp;·&nbsp;
                    <span class="live-indicator">
                        <span class="live-dot"></span> Live
                    </span>
                </p>
            </div>
        </div>

        <!-- ALERTS -->
        <?php if ($msg == 'saved'): ?>
        <div class="alert success"><i class="fas fa-check-circle"></i> Session notes saved successfully!</div>
        <?php elseif ($msg == 'cancelled'): ?>
        <div class="alert danger"><i class="fas fa-times-circle"></i> Appointment cancelled successfully.</div>
        <?php elseif ($msg == 'rescheduled'): ?>
        <div class="alert success"><i class="fas fa-calendar-check"></i> Appointment rescheduled successfully!</div>
        <?php elseif ($msg == 'conflict'): ?>
        <div class="alert warning"><i class="fas fa-exclamation-triangle"></i> Time slot already booked. Please choose a different time.</div>
        <?php elseif ($msg == 'avail_saved'): ?>
        <div class="alert success"><i class="fas fa-check-circle"></i> Availability updated successfully!</div>
        <?php endif; ?>

        <!-- STATS -->
        <div class="stats-row">
            <div class="stat-card" id="stat-today">
                <div class="stat-icon blue"><i class="fas fa-calendar-day"></i></div>
                <div>
                    <h3 id="stat-today-num"><?= count($today_sessions) ?></h3>
                    <p>Sessions Today</p>
                </div>
            </div>
            <div class="stat-card" id="stat-week">
                <div class="stat-icon amber"><i class="fas fa-calendar-week"></i></div>
                <div>
                    <h3 id="stat-week-num"><?= count($week_sessions) ?></h3>
                    <p>This Week</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green"><i class="fas fa-check-circle"></i></div>
                <div>
                    <h3><?= $completed_count ?></h3>
                    <p>Total Completed</p>
                </div>
            </div>
        </div>

        <!-- TODAY TAB -->
        <div id="tab-today" class="tab-section <?= $active_tab == 'today' ? 'active' : '' ?>">
            <div class="section-title">Today's Sessions - <?= date('d F Y') ?></div>
            <div id="today-sessions-list">
                <?php if (empty($today_sessions)): ?>
                <div class="empty" id="today-empty">
                    <i class="fas fa-calendar-times"></i>
                    <p>No sessions scheduled for today.<br>Enjoy your free time!</p>
                </div>
                <?php else: ?>
                    <?php foreach ($today_sessions as $s): ?>
                        <?= renderSessionCard($s) ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- WEEK TAB -->
        <div id="tab-week" class="tab-section <?= $active_tab == 'week' ? 'active' : '' ?>">
            <div class="section-title">Weekly Schedule</div>
            <div id="week-sessions-list">
                <?php if (empty($week_sessions)): ?>
                <div class="empty">
                    <i class="fas fa-calendar"></i>
                    <p>No sessions this week.</p>
                </div>
                <?php else: ?>
                    <?php
                    $by_day = [];
                    foreach ($week_sessions as $s) $by_day[$s['appointment_date']][] = $s;
                    foreach ($by_day as $date => $sessions):
                        $is_today = $date == $today;
                    ?>
                    <div class="week-day">
                        <div class="week-day-header <?= $is_today ? 'today-header' : '' ?>">
                            <h4>
                                <?= $is_today ? '<i class="fas fa-star" style="color:#D97706;"></i> Today - ' : '' ?>
                                <?= date('l, d F Y', strtotime($date)) ?>
                            </h4>
                            <span class="badge confirmed">
                                <?= count($sessions) ?> session<?= count($sessions) > 1 ? 's' : '' ?>
                            </span>
                        </div>
                        <?php foreach ($sessions as $s): ?>
                        <div class="week-session">
                            <div class="week-session-info">
                                <div class="time-box"><?= date('g:i A', strtotime($s['start_time'])) ?></div>
                                <div>
                                    <div style="font-weight:600;color:#0F172A;font-size:13px;">
                                        <?= htmlspecialchars($s['patient_name']) ?>
                                    </div>
                                    <div style="font-size:11px;color:#64748B;">
                                        <?= htmlspecialchars($s['service_name'] ?? 'N/A') ?>
                                        · <?= $s['duration_minutes'] ?? '?' ?> min
                                    </div>
                                </div>
                            </div>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span class="badge <?= htmlspecialchars($s['status']) ?>">
                                    <?= ucfirst($s['status']) ?>
                                </span>
                                <?php if ($s['status'] != 'completed'): ?>
                                <button class="btn btn-warning"
                                        style="padding:4px 10px;font-size:11px;"
                                        onclick="openRescheduleModal(<?= $s['id'] ?>, '<?= htmlspecialchars(addslashes($s['patient_name'])) ?>')">
                                    <i class="fas fa-calendar-alt"></i> Reschedule
                                </button>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- AVAILABILITY TAB -->
        <div id="tab-availability" class="tab-section <?= $active_tab == 'availability' ? 'active' : '' ?>">
            <div class="section-title">My Weekly Availability</div>
            <p style="color:#64748B;font-size:13px;margin-bottom:18px;">
                Set your available working hours for each day. Reception staff will use this to assign appointments to you.
            </p>
            <form method="POST">
                <?php foreach ($days_of_week as $day):
                    $a        = $availability[$day] ?? null;
                    $is_avail = $a ? (bool)$a['is_available'] : false;
                ?>
                <div class="avail-card">
                    <input type="hidden" name="days[]" value="<?= $day ?>">
                    <div class="avail-day-label"><?= $day ?></div>
                    <div class="avail-toggle">
                        <label class="toggle-switch">
                            <input type="checkbox"
                                   name="avail_<?= $day ?>"
                                   <?= $is_avail ? 'checked' : '' ?>
                                   onchange="toggleDay('<?= $day ?>', this.checked)">
                            <span class="toggle-slider"></span>
                        </label>
                        <span class="avail-status <?= $is_avail ? 'on' : 'off' ?>" id="status-<?= $day ?>">
                            <?= $is_avail ? 'Available' : 'Off' ?>
                        </span>
                    </div>
                    <div class="avail-times" id="times-<?= $day ?>"
                         style="<?= !$is_avail ? 'opacity:0.4;pointer-events:none;' : '' ?>">
                        <label>From</label>
                        <input type="time" name="start_<?= $day ?>" value="<?= $a ? $a['start_time'] : '09:00' ?>" required>
                        <label>To</label>
                        <input type="time" name="end_<?= $day ?>"   value="<?= $a ? $a['end_time']   : '17:00' ?>" required>
                    </div>
                </div>
                <?php endforeach; ?>
                <div style="margin-top:20px;">
                    <button type="submit" name="save_availability" class="btn btn-primary" style="padding:10px 24px;font-size:13px;">
                        <i class="fas fa-save"></i> Save Availability
                    </button>
                </div>
            </form>
        </div>

        <!-- MESSAGES TAB -->
        <div id="tab-messages" class="tab-section <?= $active_tab == 'messages' ? 'active' : '' ?>">
            <div class="section-title">Messages & Updates from Royal Care</div>
            <div id="messages-list">
                <?php if (empty($messages)): ?>
                <div class="empty" id="messages-empty">
                    <i class="fas fa-envelope-open"></i>
                    <p>No messages yet.</p>
                </div>
                <?php else: ?>
                    <?php foreach ($messages as $msg_item): ?>
                        <?= renderMsgCard($msg_item) ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

    </div><!-- end dash-main -->
</div><!-- end dash-layout -->

<!-- MODALS -->
<div class="modal-overlay" id="msgModal" onclick="closeModal(event,'msgModal')">
    <div class="modal">
        <h3><i class="fas fa-envelope-open-text"></i> Message</h3>
        <div id="msgModalContent"></div>
        <button class="modal-close" onclick="document.getElementById('msgModal').classList.remove('show')">Close</button>
    </div>
</div>

<div class="modal-overlay" id="patientModal" onclick="closeModal(event,'patientModal')">
    <div class="modal">
        <h3><i class="fas fa-user-injured"></i> Patient Details</h3>
        <div id="patientModalContent"></div>
        <button class="modal-close" onclick="document.getElementById('patientModal').classList.remove('show')">Close</button>
    </div>
</div>

<div class="modal-overlay" id="rescheduleModal" onclick="closeModal(event,'rescheduleModal')">
    <div class="modal">
        <h3><i class="fas fa-calendar-alt"></i> Reschedule Appointment</h3>
        <p style="color:#64748B;font-size:13px;margin-bottom:16px;" id="reschedulePatientName"></p>
        <form method="POST" class="reschedule-form">
            <input type="hidden" name="appointment_id" id="reschedule_appt_id">
            <div class="form-row">
                <div class="form-group">
                    <label><i class="fas fa-calendar"></i> New Date</label>
                    <input type="date" name="new_date" id="reschedule_date" min="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-clock"></i> New Time</label>
                    <input type="time" name="new_time" id="reschedule_time" required>
                </div>
            </div>
            <div style="display:flex;gap:10px;margin-top:14px;">
                <button type="submit" name="reschedule_appointment" class="btn btn-primary" style="flex:1;">
                    <i class="fas fa-check"></i> Confirm Reschedule
                </button>
                <button type="button" class="btn btn-outline" style="flex:1;"
                        onclick="document.getElementById('rescheduleModal').classList.remove('show')">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<div class="modal-overlay" id="cancelModal" onclick="closeModal(event,'cancelModal')">
    <div class="modal" style="max-width:380px;text-align:center;">
        <div style="width:56px;height:56px;border-radius:50%;background:#FEE2E2;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;font-size:22px;color:#B91C1C;">
            <i class="fas fa-exclamation-triangle"></i>
        </div>
        <h3 style="margin-bottom:8px;">Cancel Appointment?</h3>
        <p style="color:#64748B;font-size:13px;margin-bottom:20px;" id="cancelPatientText"></p>
        <form method="POST">
            <input type="hidden" name="appointment_id" id="cancel_appt_id">
            <div style="display:flex;gap:10px;">
                <button type="submit" name="cancel_appointment" class="btn btn-danger"
                        style="flex:1;justify-content:center;padding:10px;">
                    <i class="fas fa-times"></i> Yes, Cancel
                </button>
                <button type="button" class="btn btn-outline"
                        style="flex:1;justify-content:center;padding:10px;"
                        onclick="document.getElementById('cancelModal').classList.remove('show')">
                    Keep It
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// ============================================================
// STATE
// ============================================================
let _knownSessionIds = new Set(<?= json_encode(array_column($today_sessions, 'id')) ?>);
let _knownMsgIds     = new Set(<?= json_encode(array_column($messages, 'id')) ?>);
let _lastTodayCount  = <?= count($today_sessions) ?>;
let _lastWeekCount   = <?= count($week_sessions) ?>;
let _lastUnreadCount = <?= (int)$unread_count ?>;
let _messagesTabOpen = <?= $active_tab === 'messages' ? 'true' : 'false' ?>;
const TODAY          = <?= json_encode($today) ?>;

// ============================================================
// TOAST
// ============================================================
function showToast(title, desc, type = 'info', duration = 5000) {
    const icons = { info: 'fa-info-circle', success: 'fa-check-circle', warning: 'fa-calendar-plus', msg: 'fa-envelope' };
    const tc    = document.getElementById('toast-container');
    const t     = document.createElement('div');
    t.className = 'toast';
    t.innerHTML = `
        <div class="toast-icon ${type}"><i class="fas ${icons[type] || icons.info}"></i></div>
        <div class="toast-body">
            <div class="toast-title">${escapeHtml(title)}</div>
            <div class="toast-desc">${escapeHtml(desc)}</div>
        </div>
        <button class="toast-close" onclick="removeToast(this.parentElement)">
            <i class="fas fa-times"></i>
        </button>
    `;
    tc.appendChild(t);
    if (duration > 0) setTimeout(() => removeToast(t), duration);
}

function removeToast(el) {
    if (!el || el.classList.contains('removing')) return;
    el.classList.add('removing');
    setTimeout(() => el.remove(), 300);
}

// ============================================================
// POLLING
// ============================================================
async function pollUpdates() {
    try {
        const res  = await fetch('dashboard.php?ajax=updates', { cache: 'no-store', credentials: 'same-origin' });
        if (!res.ok) return;
        const data = await res.json();
        if (!data.ok) return;

        updateStats(data);
        updateTodaySessions(data.today_sessions || []);
        updateWeekSessions(data.week_sessions || []);
        updateMessages(data.messages || [], data.unread_count);

    } catch (_) { /* silent fail */ }
}

function updateStats(data) {
    const todayNum = document.getElementById('stat-today-num');
    const weekNum  = document.getElementById('stat-week-num');
    const sidebarT = document.getElementById('sidebar-today-count');

    if (data.today_count !== _lastTodayCount) {
        todayNum.textContent = data.today_count;
        sidebarT.textContent = data.today_count;
        document.getElementById('stat-today').classList.remove('updated');
        void document.getElementById('stat-today').offsetWidth;
        document.getElementById('stat-today').classList.add('updated');
        updateBadge('badge-today', data.today_count);
        _lastTodayCount = data.today_count;
    }

    if (data.week_sessions && data.week_sessions.length !== _lastWeekCount) {
        weekNum.textContent = data.week_sessions.length;
        document.getElementById('stat-week').classList.remove('updated');
        void document.getElementById('stat-week').offsetWidth;
        document.getElementById('stat-week').classList.add('updated');
        _lastWeekCount = data.week_sessions.length;
    }
}

function updateBadge(id, count) {
    const el = document.getElementById(id);
    if (!el) return;
    if (count > 0) { el.textContent = count; el.style.display = ''; }
    else el.style.display = 'none';
}

function updateTodaySessions(sessions) {
    const list = document.getElementById('today-sessions-list');

    sessions.forEach(s => {
        if (!_knownSessionIds.has(s.id)) {
            _knownSessionIds.add(s.id);
            const empty = document.getElementById('today-empty');
            if (empty) empty.remove();

            const card  = document.createElement('div');
            card.innerHTML = buildSessionCardHTML(s);
            const inner = card.firstElementChild;
            inner.classList.add('new-session');
            list.prepend(inner);
            showToast('New Appointment', s.patient_name + ' — ' + formatTime(s.start_time), 'warning');
        }
    });

    sessions.forEach(s => {
        const badge = list.querySelector(`[data-appt-id="${s.id}"] .badge[data-status]`);
        if (badge && badge.dataset.status !== s.status) {
            badge.dataset.status = s.status;
            badge.className      = `badge ${s.status}`;
            badge.textContent    = capitalize(s.status);
        }
    });
}

function updateWeekSessions(sessions) {
    if (sessions.length === _lastWeekCount) return;
    const list  = document.getElementById('week-sessions-list');
    const today = TODAY;

    if (!sessions.length) {
        list.innerHTML = '<div class="empty"><i class="fas fa-calendar"></i><p>No sessions this week.</p></div>';
        return;
    }

    const byDay = {};
    sessions.forEach(s => { (byDay[s.appointment_date] = byDay[s.appointment_date] || []).push(s); });

    list.innerHTML = Object.entries(byDay).map(([date, ss]) => {
        const isToday = date === today;
        return `
        <div class="week-day">
            <div class="week-day-header ${isToday ? 'today-header' : ''}">
                <h4>${isToday ? '<i class="fas fa-star" style="color:#D97706;"></i> Today - ' : ''}${formatDate(date)}</h4>
                <span class="badge confirmed">${ss.length} session${ss.length > 1 ? 's' : ''}</span>
            </div>
            ${ss.map(s => `
            <div class="week-session">
                <div class="week-session-info">
                    <div class="time-box">${formatTime(s.start_time)}</div>
                    <div>
                        <div style="font-weight:600;color:#0F172A;font-size:13px;">${escapeHtml(s.patient_name)}</div>
                        <div style="font-size:11px;color:#64748B;">${escapeHtml(s.service_name || 'N/A')} · ${s.duration_minutes || '?'} min</div>
                    </div>
                </div>
                <div style="display:flex;align-items:center;gap:8px;">
                    <span class="badge ${s.status}">${capitalize(s.status)}</span>
                    ${s.status !== 'completed' ? `
                    <button class="btn btn-warning" style="padding:4px 10px;font-size:11px;"
                            onclick="openRescheduleModal(${s.id}, '${escapeJs(s.patient_name)}')">
                        <i class="fas fa-calendar-alt"></i> Reschedule
                    </button>` : ''}
                </div>
            </div>`).join('')}
        </div>`;
    }).join('');
}

function updateMessages(msgs, unreadCount) {
    const list = document.getElementById('messages-list');

    if (unreadCount !== _lastUnreadCount && !_messagesTabOpen) {
        if (unreadCount > _lastUnreadCount) {
            showToast('New Message', 'You have a new message', 'msg');
        }
        updateBadge('badge-messages', unreadCount);
        _lastUnreadCount = unreadCount;
    }

    msgs.forEach(m => {
        if (!_knownMsgIds.has(m.id)) {
            _knownMsgIds.add(m.id);
            const empty = document.getElementById('messages-empty');
            if (empty) empty.remove();

            const wrapper = document.createElement('div');
            wrapper.innerHTML = buildMsgCardHTML(m);
            const inner = wrapper.firstElementChild;
            inner.classList.add('new-msg');
            list.prepend(inner);

            if (!_messagesTabOpen) {
                showToast('New Message', (m.subject || 'Message') + ' — ' + m.sender_name, 'msg');
            }
        }
    });

    if (_messagesTabOpen) {
        list.querySelectorAll('.msg-card.unread').forEach(c => c.classList.remove('unread'));
        _lastUnreadCount = 0;
        updateBadge('badge-messages', 0);
    }
}

// ============================================================
// HTML BUILDERS
// ============================================================
function buildSessionCardHTML(s) {
    const statusClass = s.status + '-card';
    const notes = s.notes
        ? `<div class="existing-notes"><strong><i class="fas fa-notes-medical"></i> Session Notes:</strong>${escapeHtml(s.notes).replace(/\n/g, '<br>')}</div>`
        : '';
    return `
    <div class="session-card ${statusClass}" data-appt-id="${s.id}">
        <div class="session-top">
            <div class="patient-info">
                <div class="patient-avatar" onclick='openPatientModal(${JSON.stringify(s)})'>
                    ${escapeHtml(s.patient_name.charAt(0).toUpperCase())}
                </div>
                <div>
                    <div class="patient-name">${escapeHtml(s.patient_name)}</div>
                    <div class="patient-meta"><i class="fas fa-phone"></i> ${escapeHtml(s.patient_phone || 'N/A')}</div>
                </div>
            </div>
            <div class="session-badges">
                <span class="badge time-badge"><i class="fas fa-clock"></i> ${formatTime(s.start_time)}</span>
                <span class="badge service-badge">${escapeHtml(s.service_name || 'N/A')}</span>
                <span class="badge ${s.status}" data-status="${s.status}">${capitalize(s.status)}</span>
            </div>
        </div>
        ${notes}
        ${s.status !== 'cancelled' ? `
        <div class="notes-section">
            <form method="POST" class="session-form">
                <input type="hidden" name="appointment_id" value="${s.id}">
                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-user-check"></i> Attendance</label>
                        <select name="attendance" required>
                            <option value="unknown" ${(s.attendance || 'unknown') === 'unknown' ? 'selected' : ''}>Not marked yet</option>
                            <option value="present" ${s.attendance === 'present' ? 'selected' : ''}>Present</option>
                            <option value="absent"  ${s.attendance === 'absent'  ? 'selected' : ''}>Absent</option>
                        </select>
                    </div>
                    <div style="display:flex;align-items:flex-end;">
                        <button type="submit" name="save_session" class="btn btn-primary" style="width:100%;">
                            <i class="fas fa-save"></i> Save Session
                        </button>
                    </div>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-notes-medical"></i> Session Notes</label>
                    <textarea name="notes">${escapeHtml(s.notes || '')}</textarea>
                </div>
            </form>
        </div>
        <div class="session-actions">
            <button class="btn btn-warning" onclick="openRescheduleModal(${s.id}, '${escapeJs(s.patient_name)}')">
                <i class="fas fa-calendar-alt"></i> Reschedule
            </button>
            <button class="btn btn-danger" onclick="confirmCancel(${s.id}, '${escapeJs(s.patient_name)}')">
                <i class="fas fa-times"></i> Cancel Appointment
            </button>
        </div>` : ''}
    </div>`;
}

function buildMsgCardHTML(m) {
    const unread    = !m.is_read ? 'unread' : '';
    const dot       = !m.is_read ? '<div class="unread-dot"></div>' : '';
    const broadcast = m.send_to_all
        ? 'Sent to everyone'
        : (m.role_target === 'therapist' ? 'Sent to all therapists' : 'Sent to you');
    const bulk      = (m.send_to_all || m.role_target === 'therapist')
        ? '<span class="badge service-badge"><i class="fas fa-bullhorn"></i> Update</span>'
        : '';
    const preview = (m.content || '').substring(0, 100);
    const dateStr = m.sent_at
        ? new Date(m.sent_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
        : '';
    return `
    <div class="msg-card ${unread}" data-msg-id="${m.id}" onclick='openMsgModal(${JSON.stringify(m)})'>
        <div class="msg-top">
            <div class="msg-sender-info">
                <div class="msg-avatar">${escapeHtml((m.sender_name || '?').charAt(0).toUpperCase())}</div>
                <div>
                    <div class="msg-sender-name">${escapeHtml(m.sender_name || 'Unknown')}</div>
                    <div class="msg-sender-type">${broadcast}</div>
                </div>
            </div>
            <div style="display:flex;align-items:center;gap:8px;">
                ${dot}
                <div class="msg-time-small">${dateStr}</div>
            </div>
        </div>
        <div class="msg-subject">${bulk}${escapeHtml(m.subject || 'Message')}</div>
        <div class="msg-preview">${escapeHtml(preview)}${preview.length >= 100 ? '...' : ''}</div>
    </div>`;
}

// ============================================================
// TAB SWITCHING
// ============================================================
function switchTab(tab) {
    document.querySelectorAll('.tab-section').forEach(s => s.classList.remove('active'));
    document.querySelectorAll('.nav-link').forEach(n => n.classList.remove('active'));
    document.getElementById('tab-' + tab).classList.add('active');
    const navEl = document.getElementById('nav-' + tab);
    if (navEl) navEl.classList.add('active');
    history.replaceState(null, '', '?tab=' + tab);
    _messagesTabOpen = tab === 'messages';

    if (tab === 'messages') {
        fetch('dashboard.php?ajax=mark_read', { cache: 'no-store', credentials: 'same-origin' });
        document.querySelectorAll('.msg-card.unread').forEach(c => c.classList.remove('unread'));
        updateBadge('badge-messages', 0);
        _lastUnreadCount = 0;
    }
}

// ============================================================
// HELPERS
// ============================================================
function escapeHtml(v) {
    return String(v ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');
}
function escapeJs(v)    { return String(v ?? '').replace(/'/g, "\\'"); }
function capitalize(v)  { return String(v || '').charAt(0).toUpperCase() + String(v || '').slice(1); }

function formatTime(t) {
    if (!t) return 'N/A';
    try {
        return new Date('1970-01-01T' + t).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });
    } catch (e) { return t; }
}
function formatDate(d) {
    try {
        return new Date(d + 'T00:00:00').toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    } catch (e) { return d; }
}

function openMsgModal(msg) {
    const sender  = escapeHtml(msg.sender_name || 'Unknown');
    const subject = escapeHtml(msg.subject || 'Message');
    const content = escapeHtml(msg.content || '');
    const date    = msg.sent_at
        ? new Date(msg.sent_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' })
        : '';
    document.getElementById('msgModalContent').innerHTML = `
        <div style="display:flex;align-items:center;gap:12px;padding:12px;background:#F8FAFC;border-radius:10px;margin-bottom:14px;">
            <div style="width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,#5ca982,#1E3A5F);display:flex;align-items:center;justify-content:center;color:white;font-weight:700;">
                ${sender.charAt(0).toUpperCase()}
            </div>
            <div>
                <div style="font-weight:700;color:#0F172A;font-size:14px;">${sender}</div>
                <div style="font-size:11px;color:#64748B;">${date}</div>
            </div>
        </div>
        <div style="font-weight:700;color:#0F172A;font-size:14px;margin-bottom:10px;">${subject}</div>
        <div class="modal-msg-body">${content}</div>`;
    document.getElementById('msgModal').classList.add('show');
}

function openPatientModal(s) {
    const pn      = escapeHtml(s.patient_name || 'Patient');
    const phone   = escapeHtml(s.patient_phone || 'N/A');
    const email   = escapeHtml(s.patient_email || 'N/A');
    const service = escapeHtml(s.service_name || 'N/A');
    const dur     = escapeHtml(s.duration_minutes ? s.duration_minutes + ' min' : 'N/A');
    const notes   = escapeHtml(s.notes || 'No notes yet');
    const time    = formatTime(s.start_time);
    document.getElementById('patientModalContent').innerHTML = `
        <div style="display:flex;align-items:center;gap:14px;padding:14px;background:linear-gradient(135deg,rgba(92,169,130,0.1),rgba(30,58,95,0.06));border-radius:12px;margin-bottom:16px;">
            <div style="width:52px;height:52px;border-radius:14px;background:linear-gradient(135deg,#5ca982,#1E3A5F);display:flex;align-items:center;justify-content:center;color:white;font-weight:700;font-size:20px;flex-shrink:0;">
                ${pn.charAt(0)}
            </div>
            <div>
                <div style="font-weight:700;color:#0F172A;font-size:15px;">${pn}</div>
                <div style="font-size:12px;color:#64748B;margin-top:2px;">Patient</div>
            </div>
        </div>
        <div class="patient-detail-grid">
            <div class="detail-item"><label><i class="fas fa-phone"></i> Phone</label><span>${phone}</span></div>
            <div class="detail-item"><label><i class="fas fa-envelope"></i> Email</label><span>${email}</span></div>
            <div class="detail-item"><label><i class="fas fa-stethoscope"></i> Service</label><span>${service}</span></div>
            <div class="detail-item"><label><i class="fas fa-clock"></i> Session Time</label><span>${time}</span></div>
            <div class="detail-item"><label><i class="fas fa-hourglass-half"></i> Duration</label><span>${dur}</span></div>
            <div class="detail-item"><label><i class="fas fa-notes-medical"></i> Session Notes</label><span>${notes}</span></div>
        </div>`;
    document.getElementById('patientModal').classList.add('show');
}

function openRescheduleModal(apptId, patientName) {
    document.getElementById('reschedule_appt_id').value      = apptId;
    document.getElementById('reschedulePatientName').textContent = 'Patient: ' + patientName;
    document.getElementById('rescheduleModal').classList.add('show');
}

function confirmCancel(apptId, patientName) {
    document.getElementById('cancel_appt_id').value     = apptId;
    document.getElementById('cancelPatientText').textContent = 'Are you sure you want to cancel the appointment for ' + patientName + '? This cannot be undone.';
    document.getElementById('cancelModal').classList.add('show');
}

function toggleDay(day, checked) {
    const statusEl = document.getElementById('status-' + day);
    const timesEl  = document.getElementById('times-' + day);
    statusEl.textContent        = checked ? 'Available' : 'Off';
    statusEl.className          = 'avail-status ' + (checked ? 'on' : 'off');
    timesEl.style.opacity       = checked ? '1' : '0.4';
    timesEl.style.pointerEvents = checked ? 'auto' : 'none';
}

function closeModal(e, id) {
    if (e.target === document.getElementById(id)) document.getElementById(id).classList.remove('show');
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') document.querySelectorAll('.modal-overlay.show').forEach(m => m.classList.remove('show'));
});

window.addEventListener('scroll', () => {
    document.querySelector('.top-bar').style.boxShadow =
        window.scrollY > 10 ? '0 4px 16px rgba(0,0,0,0.08)' : '0 2px 8px rgba(0,0,0,0.05)';
});

// ============================================================
// START POLLING
// ============================================================
setInterval(pollUpdates, 5000);
</script>
</body>
</html>