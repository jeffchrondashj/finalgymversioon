<?php
// my-classes.php
// Updated: February 2026 – Cash Only, Strictly No Refunds, User Cancel with Confirmation

require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

// ── Security & Authentication ───────────────────────────────────────────────
$user_id = $_SESSION['user_id'] ?? null;
if (!$user_id) {
    header('Location: ../login.php');
    exit;
}

// Fetch member basic info
$stmt = $pdo->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$member = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$member) {
    header('Location: ../login.php');
    exit;
}

// ── Fetch all bookings ──────────────────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT 
        cb.id AS booking_id,
        cb.status,
        cb.payment_method,
        cb.amount,
        cb.booked_at,
        gc.name AS class_name,
        gc.instructor,
        gc.schedule_date,
        gc.start_time,
        gc.end_time
    FROM class_bookings cb
    JOIN gym_classes gc ON cb.class_id = gc.id
    WHERE cb.user_id = ?
    ORDER BY 
        CASE 
            WHEN cb.status = 'confirmed' AND gc.schedule_date >= CURDATE() THEN 1
            WHEN cb.status = 'pending' THEN 2
            WHEN gc.schedule_date < CURDATE() OR 
                 (gc.schedule_date = CURDATE() AND gc.start_time < CURTIME()) THEN 3
            ELSE 4
        END,
        gc.schedule_date ASC,
        gc.start_time ASC
");
$stmt->execute([$user_id]);
$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ── Group bookings ──────────────────────────────────────────────────────────
$upcoming   = [];
$pending    = [];
$past       = [];
$cancelled  = [];

$today = date('Y-m-d');
$now   = date('H:i:s');

foreach ($bookings as $b) {
    $class_date = $b['schedule_date'];
    $start_time = $b['start_time'];

    $is_future     = ($class_date > $today) || ($class_date === $today && $start_time >= $now);
    $is_upcoming   = $b['status'] === 'confirmed' && $is_future;
    $is_pending    = $b['status'] === 'pending';
    $is_past       = !$is_future && $b['status'] === 'confirmed';
    $is_cancelled  = in_array($b['status'], ['cancelled', 'rejected']);

    if ($is_upcoming)    $upcoming[]   = $b;
    elseif ($is_pending) $pending[]    = $b;
    elseif ($is_past)    $past[]       = $b;
    elseif ($is_cancelled) $cancelled[] = $b;
    else                 $past[]       = $b; // fallback
}
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-7xl mx-auto">

        <!-- Messages -->
        <?php if (isset($_SESSION['success'])): ?>
            <div class="mb-6 p-4 bg-green-100 border-l-4 border-green-500 text-green-800 rounded-r-xl">
                <?= htmlspecialchars($_SESSION['success']) ?>
            </div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="mb-6 p-4 bg-red-100 border-l-4 border-red-500 text-red-800 rounded-r-xl">
                <?= htmlspecialchars($_SESSION['error']) ?>
            </div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        <!-- Header -->
        <div class="bg-gradient-to-r from-indigo-600 to-purple-700 text-white rounded-3xl shadow-xl p-8 md:p-10 mb-10">
            <h1 class="text-4xl md:text-5xl font-black mb-3">My Classes</h1>
            <p class="text-lg md:text-xl opacity-90">
                Hello, <strong><?= htmlspecialchars($member['first_name']) ?></strong>!
                Manage your booked classes here.
            </p>
        </div>

        <?php if (empty($bookings)): ?>
            <div class="bg-white rounded-3xl shadow-xl p-12 md:p-16 text-center">
                <div class="text-8xl mb-6 text-gray-200">🏋️</div>
                <h2 class="text-3xl font-bold text-gray-700 mb-4">No Bookings Yet</h2>
                <p class="text-lg text-gray-600 mb-8">Start your fitness journey — book your first class today!</p>
                <a href="book-class.php" 
                   class="inline-block bg-indigo-600 text-white px-10 py-5 rounded-2xl font-bold text-lg hover:bg-indigo-700 transition shadow-lg">
                    Book a Class Now →
                </a>
            </div>
        <?php else: ?>

            <!-- Tabs -->
            <div class="flex flex-wrap gap-3 mb-8 border-b border-gray-200 pb-1">
                <button class="tab-btn px-6 py-3 font-semibold text-lg rounded-t-xl transition-all active" data-tab="upcoming">
                    Upcoming (<?= count($upcoming) ?>)
                </button>
                <button class="tab-btn px-6 py-3 font-semibold text-lg rounded-t-xl transition-all" data-tab="pending">
                    Pending (<?= count($pending) ?>)
                </button>
                <button class="tab-btn px-6 py-3 font-semibold text-lg rounded-t-xl transition-all" data-tab="past">
                    Past (<?= count($past) ?>)
                </button>
                <button class="tab-btn px-6 py-3 font-semibold text-lg rounded-t-xl transition-all" data-tab="cancelled">
                    Cancelled (<?= count($cancelled) ?>)
                </button>
            </div>

            <!-- Upcoming -->
            <div id="upcoming" class="tab-content">
                <?php if (empty($upcoming)): ?>
                    <div class="bg-white rounded-3xl p-10 text-center shadow-md">
                        <p class="text-xl text-gray-600">No upcoming classes booked.</p>
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <?php foreach ($upcoming as $b): 
                            $date_str = date('F j, Y', strtotime($b['schedule_date']));
                            $time_str = date('g:i A', strtotime($b['start_time'])) . ' – ' . 
                                        date('g:i A', strtotime($b['end_time']));
                        ?>
                            <div class="bg-white rounded-3xl shadow-lg overflow-hidden hover:shadow-xl transition-all duration-200">
                                <div class="bg-gradient-to-r from-green-600 to-emerald-700 p-6 text-white">
                                    <h3 class="text-2xl font-black"><?= htmlspecialchars($b['class_name']) ?></h3>
                                    <p class="mt-1 opacity-90">with <?= htmlspecialchars($b['instructor']) ?></p>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-3 text-base mb-6">
                                        <div class="flex justify-between">
                                            <span class="text-gray-600">Date</span>
                                            <span class="font-semibold"><?= $date_str ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-600">Time</span>
                                            <span class="font-semibold"><?= $time_str ?></span>
                                        </div>
                                    </div>

                                    <div class="bg-green-100 text-green-800 font-bold text-center py-3 rounded-2xl mb-4">
                                        Confirmed
                                    </div>

                                    <button type="button"
                                            class="cancel-btn w-full bg-red-600 hover:bg-red-700 text-white font-bold py-3.5 rounded-2xl transition shadow-sm"
                                            data-booking-id="<?= $b['booking_id'] ?>"
                                            data-class-name="<?= htmlspecialchars($b['class_name']) ?>">
                                        Cancel Booking
                                    </button>

                                    <p class="text-center text-sm text-gray-500 mt-3 italic">
                                        No refunds will be issued for cancelled bookings.
                                    </p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Pending -->
            <div id="pending" class="tab-content hidden">
                <?php if (empty($pending)): ?>
                    <div class="bg-white rounded-3xl p-10 text-center shadow-md">
                        <p class="text-xl text-gray-600">No pending bookings.</p>
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <?php foreach ($pending as $b): 
                            $date_str = date('F j, Y', strtotime($b['schedule_date']));
                            $time_str = date('g:i A', strtotime($b['start_time'])) . ' – ' . 
                                        date('g:i A', strtotime($b['end_time']));
                        ?>
                            <div class="bg-white rounded-3xl shadow-lg overflow-hidden">
                                <div class="bg-gradient-to-r from-amber-500 to-orange-600 p-6 text-white">
                                    <h3 class="text-2xl font-black"><?= htmlspecialchars($b['class_name']) ?></h3>
                                    <p class="mt-1 opacity-90">with <?= htmlspecialchars($b['instructor']) ?></p>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-3 text-base mb-6">
                                        <div class="flex justify-between">
                                            <span class="text-gray-600">Date</span>
                                            <span class="font-semibold"><?= $date_str ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-600">Time</span>
                                            <span class="font-semibold"><?= $time_str ?></span>
                                        </div>
                                    </div>

                                    <div class="bg-amber-100 text-amber-800 font-bold text-center py-3 rounded-2xl mb-4">
                                        <?php if ($b['payment_method'] === 'online'): ?>
                                            Awaiting Payment Confirmation
                                        <?php else: ?>
                                            Pending Cash Payment
                                        <?php endif; ?>
                                    </div>

                                    <button type="button"
                                            class="cancel-btn w-full bg-red-600 hover:bg-red-700 text-white font-bold py-3.5 rounded-2xl transition shadow-sm"
                                            data-booking-id="<?= $b['booking_id'] ?>"
                                            data-class-name="<?= htmlspecialchars($b['class_name']) ?>">
                                        Cancel Booking
                                    </button>

                                    <p class="text-center text-sm text-gray-500 mt-3 italic">
                                        No refunds will be issued.
                                    </p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Past -->
            <div id="past" class="tab-content hidden">
                <?php if (empty($past)): ?>
                    <div class="bg-white rounded-3xl p-10 text-center shadow-md">
                        <p class="text-xl text-gray-600">No past classes yet.</p>
                    </div>
                <?php else: ?>
                    <div class="space-y-4">
                        <?php foreach ($past as $b): 
                            $date_str = date('M j, Y', strtotime($b['schedule_date']));
                            $time_str = date('g:i A', strtotime($b['start_time']));
                        ?>
                            <div class="bg-white rounded-3xl shadow p-6 flex flex-col sm:flex-row justify-between items-center gap-4 opacity-90">
                                <div>
                                    <h3 class="text-xl font-bold"><?= htmlspecialchars($b['class_name']) ?></h3>
                                    <p class="text-gray-600 mt-1">with <?= htmlspecialchars($b['instructor']) ?></p>
                                    <p class="mt-2 text-gray-700">
                                        <?= $date_str ?> • <?= $time_str ?>
                                    </p>
                                </div>
                                <div class="bg-gray-100 text-gray-700 font-bold px-6 py-3 rounded-2xl whitespace-nowrap">
                                    Completed
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Cancelled -->
            <div id="cancelled" class="tab-content hidden">
                <?php if (empty($cancelled)): ?>
                    <div class="bg-white rounded-3xl p-10 text-center shadow-md">
                        <p class="text-xl text-gray-600">No cancelled bookings.</p>
                    </div>
                <?php else: ?>
                    <div class="space-y-4">
                        <?php foreach ($cancelled as $b): 
                            $date_str = date('M j, Y', strtotime($b['schedule_date']));
                            $time_str = date('g:i A', strtotime($b['start_time']));
                        ?>
                            <div class="bg-white rounded-3xl shadow p-6 flex flex-col sm:flex-row justify-between items-center gap-4 opacity-75">
                                <div>
                                    <h3 class="text-xl font-bold text-gray-700 line-through">
                                        <?= htmlspecialchars($b['class_name']) ?>
                                    </h3>
                                    <p class="mt-2 text-gray-600">
                                        <?= $date_str ?> • <?= $time_str ?>
                                    </p>
                                </div>
                                <div class="bg-red-100 text-red-700 font-bold px-6 py-3 rounded-2xl whitespace-nowrap">
                                    Cancelled
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

        <?php endif; ?>
    </div>
</main>

<!-- Cancel Confirmation Modal -->
<div id="cancelModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center hidden z-50">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full mx-4 p-6">
        <h3 class="text-2xl font-bold text-gray-800 mb-4">Cancel Booking?</h3>
        <p class="text-gray-600 mb-6">
            Are you sure you want to cancel <strong id="modalClassName"></strong>?<br>
            <span class="text-red-600 font-semibold">This action cannot be undone and no refund will be issued.</span>
        </p>
        <div class="flex gap-4">
            <button id="cancelConfirmBtn" class="flex-1 bg-red-600 hover:bg-red-700 text-white font-bold py-3 rounded-xl transition">
                Yes, Cancel Booking
            </button>
            <button id="cancelCloseBtn" class="flex-1 bg-gray-200 hover:bg-gray-300 text-gray-800 font-bold py-3 rounded-xl transition">
                Keep Booking
            </button>
        </div>
    </div>
</div>

<!-- Tab Switching -->
<script>
document.addEventListener('DOMContentLoaded', () => {
    const tabButtons = document.querySelectorAll('.tab-btn');
    const tabContents = document.querySelectorAll('.tab-content');

    tabButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            tabButtons.forEach(b => {
                b.classList.remove('active', 'bg-white', 'shadow-md', 'text-indigo-700');
                b.classList.add('text-gray-600', 'hover:bg-gray-100');
            });

            tabContents.forEach(c => c.classList.add('hidden'));

            btn.classList.add('active', 'bg-white', 'shadow-md', 'text-indigo-700');
            btn.classList.remove('text-gray-600', 'hover:bg-gray-100');

            const tabId = btn.getAttribute('data-tab');
            document.getElementById(tabId).classList.remove('hidden');
        });
    });

    // Default: open first tab
    if (tabButtons.length > 0) tabButtons[0].click();

    // ── Cancel Modal Logic ──────────────────────────────────────────────────
    const modal = document.getElementById('cancelModal');
    const modalClassName = document.getElementById('modalClassName');
    const confirmBtn = document.getElementById('cancelConfirmBtn');
    const closeBtn = document.getElementById('cancelCloseBtn');

    let currentBookingId = null;

    document.querySelectorAll('.cancel-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            currentBookingId = btn.dataset.bookingId;
            modalClassName.textContent = btn.dataset.className;
            modal.classList.remove('hidden');
        });
    });

    closeBtn.addEventListener('click', () => {
        modal.classList.add('hidden');
        currentBookingId = null;
    });

    confirmBtn.addEventListener('click', () => {
        if (!currentBookingId) return;

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'cancel-booking.php';

        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'booking_id';
        input.value = currentBookingId;

        form.appendChild(input);
        document.body.appendChild(form);
        form.submit();
    });
});
</script>

<style>
.tab-btn {
    background: none;
    border: none;
    cursor: pointer;
}

.tab-btn.active {
    background: white;
    box-shadow: 0 -4px 12px rgba(0,0,0,0.07);
    color: #4338ca;
}
</style>

<?php require '../includes/footer.php'; ?>