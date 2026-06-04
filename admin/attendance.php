<?php
// IMPORTANT: NO whitespace or blank lines before <?php
// final for production
ob_start();
//good ui na
date_default_timezone_set('Asia/Manila');

require '../includes/header.php';
require '../config/database.php';

// ────────────────────────────────────────────────────────────────
// AJAX HANDLER – MUST BE FIRST
// ────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_member_id'])) {

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');

    if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'staff'])) {
        http_response_code(403);
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }

    $numeric_id = trim($_POST['ajax_member_id'] ?? '');

    if ($numeric_id === '' || !preg_match('/^\d{6,}$/', $numeric_id)) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Invalid member ID format']);
        exit;
    }

    try {
        $result = processMemberAttendance($pdo, $numeric_id);
        ob_end_clean();
        echo json_encode($result);
        exit;
    } catch (Exception $e) {
        error_log("AJAX attendance error: " . $e->getMessage());
        http_response_code(500);
        ob_end_clean();
        echo json_encode([
            'success' => false,
            'message' => 'Server error – contact administrator'
        ]);
        exit;
    }
}

// Normal page – role protection
if (!in_array($_SESSION['user_role'] ?? '', ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

function processMemberAttendance($pdo, $numeric_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT 
                m.id AS membership_id, 
                u.member_id, 
                u.first_name, 
                u.last_name, 
                pi.filename AS profile_image,
                u.membership_category, 
                p.display_name AS plan_name
            FROM memberships m
            JOIN users u ON m.user_id = u.id
            LEFT JOIN profile_images pi 
                ON pi.user_id = u.id AND pi.is_active = 1
            JOIN membership_plans p ON m.plan_id = p.id
            WHERE u.member_id LIKE ? 
              AND m.status = 'active'
              AND (p.name != 'day-pass' OR DATE(m.start_date) = CURDATE())
            LIMIT 1
        ");
        $stmt->execute(["%-$numeric_id"]);
        $member = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$member) {
            return ['success' => false, 'message' => 'No active membership found (inactive, expired or not found)'];
        }

        $today    = date('Y-m-d');
        $time_now = date('g:i:s A');

        $stmt = $pdo->prepare("
            SELECT * FROM attendance 
            WHERE member_id = ? AND DATE(check_in) = ?
            ORDER BY check_in DESC LIMIT 1
        ");
        $stmt->execute([$member['membership_id'], $today]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$record) {
            $stmt = $pdo->prepare("INSERT INTO attendance (member_id, check_in) VALUES (?, NOW())");
            $stmt->execute([$member['membership_id']]);
            $action = 'checked in';
        } elseif (is_null($record['check_out'])) {
            $stmt = $pdo->prepare("UPDATE attendance SET check_out = NOW() WHERE id = ?");
            $stmt->execute([$record['id']]);
            $action = 'checked out';
        } else {
            return ['success' => false, 'message' => 'Member already checked out today.'];
        }

        return [
            'success' => true,
            'action'  => $action,
            'time'    => $time_now,
            'member'  => [
                'name'          => $member['first_name'] . ' ' . $member['last_name'],
                'member_id'     => $member['member_id'],
                'profile_image' => $member['profile_image'] 
                                    ? "../uploads/profile-photo/" . $member['profile_image'] 
                                    : "../assets/default-avatar.png",
                'category'      => ucfirst($member['membership_category']),
                'plan'          => $member['plan_name']
            ]
        ];
    } catch (PDOException $e) {
        error_log("Attendance error: " . $e->getMessage() . " | Line: " . $e->getLine());
        return ['success' => false, 'message' => 'Database error – please try again later or contact support'];
    }
}


?>

<!-- QR Scanner Library -->
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>

<style>
    @keyframes pulse-success {
        0%   { transform: scale(1);   box-shadow: 0 0 0 0 rgba(34,197,94,0.7); }
        50%  { transform: scale(1.04); box-shadow: 0 0 0 16px rgba(34,197,94,0); }
        100% { transform: scale(1);   box-shadow: 0 0 0 0 rgba(34,197,94,0); }
    }
    @keyframes shake {
        0%, 100% { transform: translateX(0); }
        20%, 60% { transform: translateX(-6px); }
        40%, 80% { transform: translateX(6px); }
    }
    .animate-pulse-success { animation: pulse-success 1.5s ease-out; }
    .animate-shake         { animation: shake 0.7s ease-in-out; }
    #qr-reader video       { border-radius: 12px; width: 100%; height: 100%; object-fit: cover; }

    .countdown-timer {
        position: absolute;
        top: -10px;
        right: 20px;
        z-index: 30;
        pointer-events: none;
    }
    .countdown-box {
        background: rgba(255, 255, 255, 0.97);
        backdrop-filter: blur(8px);
        padding: 16px 28px;
        border-radius: 16px;
        box-shadow: 0 10px 25px rgba(0,0,0,0.15);
        border: 1px solid rgba(99, 102, 241, 0.3);
        text-align: center;
        min-width: 180px;
    }
    .countdown-number {
        font-size: 2.8rem;
        font-weight: 900;
        color: #4f46e5;
        line-height: 1;
    }
</style>

<main class="pt-10 px-5 sm:px-8 pb-9 bg-gray-50 min-h-screen">
    <div class="max-w-17xl mx-auto">

        <header class="mb-10">
            <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-5">
                <div>
                    <h1 class="text-4xl font-bold text-gray-900">Member Attendance</h1>
                    <p class="text-gray-600 mt-1"><?= date('F j, Y') ?></p>
                </div>
                <div class="text-right">
                    <div class="text-3xl md:text-4xl font-mono font-bold tracking-wider text-indigo-700 bg-white/90 backdrop-blur-md px-7 py-4 rounded-2xl shadow-lg border border-indigo-100">
                        <span id="liveClock">00:00:00</span>
                    </div>
                </div>
            </div>
        </header>

        <?php if (isset($_SESSION['attendance_message'])): ?>
            <?= $_SESSION['attendance_message']; unset($_SESSION['attendance_message']); ?>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-5 gap-8 lg:gap-12">

            <!-- Member Profile -->
            <div class="lg:col-span-2 bg-white rounded-3xl shadow-xl p-8 order-2 lg:order-1">
                <h2 class="text-2xl font-bold mb-7 text-center text-gray-800">Member Profile</h2>
                <div id="memberProfile" class="min-h-[420px] flex items-center justify-center text-center transition-all duration-300 relative">
                    <div>
                        <div class="w-56 h-56 mx-auto rounded-3xl border-4 border-dashed border-gray-300 bg-gray-50 mb-6 flex items-center justify-center">
                            <svg class="w-20 h-20 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                        </div>
                        <p class="text-gray-500 text-lg">Scan QR code or enter Member ID</p>
                    </div>
                </div>
            </div>

            <!-- Scanner + Manual -->
            <div class="lg:col-span-3 bg-white rounded-3xl shadow-xl p-8 order-1 lg:order-2 relative">
                <div class="relative">
                    <h2 class="text-2xl font-bold text-center mb-9 text-gray-800">Attendance Input</h2>
                </div>

                <div class="grid grid-cols-1 xl:grid-cols-2 gap-10">

                    <div>
                        <h3 class="text-xl font-semibold text-center mb-5">QR Scanner</h3>
                        <div id="qr-reader" class="w-full aspect-square border-4 border-indigo-500 rounded-2xl shadow-lg overflow-hidden bg-black"></div>
                        <p class="text-center text-gray-500 mt-5 text-sm">Align QR code inside the frame</p>
                    </div>

                    <div class="flex flex-col justify-center">
                        <h3 class="text-xl font-semibold text-center mb-6">Manual Entry</h3>
                        <p class="text-center text-gray-600 italic mb-4">MEM-XXXX-XXXXXX or just the 6+ digits</p>

                        <form id="manualAttendanceForm" class="space-y-6">
                            <input type="text" name="manual_member_id" id="manual_member_id" required placeholder="000123 or MEM-XXXX-XXXXXX"
                                   class="w-full px-6 py-5 text-center text-2xl font-mono border-2 border-gray-300 rounded-2xl focus:ring-4 focus:ring-indigo-200 focus:border-indigo-600 outline-none transition-all duration-200">

                            <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-5 rounded-2xl shadow-lg hover:shadow-xl transition duration-200">
                                Record Attendance
                            </button>

                            <p class="text-center text-sm text-gray-500 pt-2">Use when QR scanner is unavailable</p>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<script>
// ── Live Clock ───────────────────────────────────────────────────────────────
function updateLiveClock() {
    const now = new Date();
    document.getElementById('liveClock').textContent = now.toLocaleTimeString('en-US', {
        timeZone: 'Asia/Manila',
        hour12: true,
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit'
    });
}
setInterval(updateLiveClock, 1000);
updateLiveClock();

// ── Profile builder ────────────────────────────────────────────────────────
function buildProfileHTML(member, action, time) {
    const color = action === 'checked in' ? 'green' : 'blue';
    const icon  = action === 'checked in' ? '→' : '←';
    return `
    <div class="max-w-md mx-auto bg-white rounded-3xl shadow-2xl overflow-hidden animate-pulse-success relative">
        <div class="text-center p-10">
            <img src="${member.profile_image}" class="w-40 h-40 mx-auto mb-6 object-cover rounded-full border-8 border-${color}-200 shadow-xl">
            <h3 class="text-3xl font-bold text-gray-800">${member.name}</h3>
            <p class="text-lg text-gray-600 mt-1">${member.category} Member</p>
            <p class="text-xl font-semibold text-indigo-600 mt-2">${member.plan}</p>
            <p class="mt-7 text-4xl font-black text-indigo-700 font-mono tracking-widest">${member.member_id}</p>
        </div>
        <div class="px-8 pb-10">
            <div class="p-6 bg-${color}-50 rounded-2xl shadow-md border border-${color}-100 text-center">
                <p class="text-3xl font-bold text-${color}-700">${icon} ${action.toUpperCase()} ${icon}</p>
                <p class="text-lg mt-3 text-gray-700">at <span class="font-semibold">${time}</span></p>
            </div>
        </div>
    </div>`;
}

// ── Shared success + countdown + reload logic ───────────────────────────────
function showSuccessAndStartReload(member, action, time) {
    document.getElementById('memberProfile').innerHTML = buildProfileHTML(member, action, time);

    if (action === 'checked in') {
        memberCooldownUntil = Date.now() + MEMBER_COOLDOWN_MS;
    }

    startCountdownAndReload(5);
}

// ── Countdown beside Attendance Input header ────────────────────────────────
function startCountdownAndReload(seconds = 5) {
    let remaining = seconds;

    const container = document.querySelector('.lg\\:col-span-3 .relative');
    if (!container) return;

    const timerEl = document.createElement('div');
    timerEl.className = 'countdown-timer';
    timerEl.innerHTML = `
        <div class="countdown-box">
            <div class="countdown-number">${remaining}</div>
            <div style="font-size:1.05rem; font-weight:600; color:#374151;">
                Page reload in...
            </div>
        </div>`;

    container.appendChild(timerEl);

    const numberDisplay = timerEl.querySelector('.countdown-number');

    const interval = setInterval(() => {
        remaining--;
        numberDisplay.textContent = remaining;

        if (remaining <= 0) {
            clearInterval(interval);
            timerEl.remove();
            setTimeout(() => location.reload(), 400);
        }
    }, 1000);

    // safety
    setTimeout(() => {
        clearInterval(interval);
        timerEl?.remove();
        location.reload();
    }, (seconds + 2.5) * 1000);
}

// ── Scanner & Cooldown Logic ────────────────────────────────────────────────
let scanner = null;
let lastProcessedCode = null;
let memberCooldownUntil = 0;
let processingCooldownUntil = 0;

const MEMBER_COOLDOWN_MS  = 5 * 60 * 1000;   // 5 min lock after check-in
const PROCESS_COOLDOWN_MS = 1800;

let isProcessing = false;

function initScanner() {
    if (scanner) return;

    Html5Qrcode.getCameras().then(cameras => {
        if (!cameras?.length) {
            document.getElementById('qr-reader').innerHTML = 
                '<div class="text-red-600 text-center p-10 text-lg">No camera found or permission denied</div>';
            return;
        }

        scanner = new Html5Qrcode("qr-reader", { verbose: false });
        startScanner();
    }).catch(err => console.error("Camera init error:", err));
}

function startScanner() {
    if (!scanner) return;

    scanner.start(
        { facingMode: "environment" },
        { fps: 10, qrbox: { width: 280, height: 280 }, aspectRatio: 1.0, disableFlip: false },
        onScanSuccess,
        () => {}
    ).catch(err => console.warn("Scanner start failed:", err));
}

function onScanSuccess(decodedText) {
    const now = Date.now();
    if (isProcessing || now < processingCooldownUntil || now < memberCooldownUntil) return;

    const match = decodedText.match(/(\d{6,})$/);
    if (!match) return;

    const code = match[1];
    if (code === lastProcessedCode) return;

    isProcessing = true;
    lastProcessedCode = code;
    processingCooldownUntil = now + PROCESS_COOLDOWN_MS;

    const profile = document.getElementById('memberProfile');
    profile.innerHTML = `
        <div class="text-center mt-20 px-6">
            <p class="text-2xl font-semibold text-indigo-600 animate-pulse">Verifying...</p>
            <p class="text-gray-500 mt-4">Please wait</p>
        </div>`;

    sendAttendanceRequest(code);
}

// ── Shared AJAX request for both QR and manual ──────────────────────────────
function sendAttendanceRequest(code) {
    const profile = document.getElementById('memberProfile');

    fetch('', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'ajax_member_id=' + encodeURIComponent(code),
        credentials: 'same-origin',
        cache: 'no-cache'
    })
    .then(r => {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
    })
    .then(data => {
        if (data.success) {
            showSuccessAndStartReload(data.member, data.action, data.time);
        } else {
            profile.innerHTML = `
                <div class="text-center mt-20 px-6 animate-shake">
                    <p class="text-2xl font-semibold text-red-600">${data.message || 'Failed'}</p>
                    <p class="text-gray-600 mt-4">Try again</p>
                </div>`;
            setTimeout(() => location.reload(), 5000);
        }
    })
    .catch(err => {
        console.error(err);
        profile.innerHTML = `
            <div class="text-center mt-20 px-6 animate-shake">
                <p class="text-xl font-semibold text-red-600">Error – try again</p>
                <p class="text-gray-500 mt-2 text-sm">${err.message.includes('403') ? 'Session expired' : ''}</p>
            </div>`;
        setTimeout(() => location.reload(), 6000);
    })
    .finally(() => isProcessing = false);
}

// ── Manual entry – same flow as QR ──────────────────────────────────────────
document.getElementById('manualAttendanceForm')?.addEventListener('submit', e => {
    e.preventDefault();

    const input = document.getElementById('manual_member_id');
    const value = input.value.trim();

    const match = value.match(/(\d{6,})$/);
    if (!match) {
        alert('Please enter a valid member ID (at least 6 digits)');
        return;
    }

    const code = match[1];

    const profile = document.getElementById('memberProfile');
    profile.innerHTML = `
        <div class="text-center mt-20 px-6">
            <p class="text-2xl font-semibold text-indigo-600 animate-pulse">Verifying...</p>
            <p class="text-gray-500 mt-4">Please wait</p>
        </div>`;

    sendAttendanceRequest(code);

    input.value = ''; // clear field
});

document.addEventListener('DOMContentLoaded', () => {
    initScanner();

    <?php if (isset($_SESSION['last_attendance_result'])): 
        $r = $_SESSION['last_attendance_result'];
        unset($_SESSION['last_attendance_result']);
    ?>
        document.getElementById('memberProfile').innerHTML = 
            buildProfileHTML(
                <?= json_encode($r['member']) ?>,
                "<?= htmlspecialchars($r['action'], ENT_QUOTES, 'UTF-8') ?>",
                "<?= htmlspecialchars($r['time'], ENT_QUOTES, 'UTF-8') ?>"
            );
        startCountdownAndReload(5);
    <?php endif; ?>
});
</script>

<?php
ob_end_flush();
require '../includes/footer.php';
?>