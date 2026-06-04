<?php
// Updated: January 2026 – Cash Only, Strictly No Refunds, No Online Payments
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

// ── Security & Authentication ───────────────────────────────────────────────
$user_id = $_SESSION['user_id'] ?? null;
if (!$user_id) {
    header('Location: ../login.php');
    exit;
}

$stmt = $pdo->prepare("SELECT id, first_name, last_name, email FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$member = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
if (!$member) {
    header('Location: ../login.php');
    exit;
}

// ── Constants & Helper Functions ────────────────────────────────────────────
const MAX_WEEKLY_BOOKINGS = 3;

function getThisWeekRange(): array {
    $today = new DateTime();
    $start = (clone $today)->modify('monday this week 00:00:00');
    $end   = (clone $today)->modify('sunday this week 23:59:59');
    return [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')];
}

function userHasBookedClass(PDO $pdo, int $user_id, int $class_id): bool {
    $stmt = $pdo->prepare("
        SELECT 1 FROM class_bookings
         WHERE user_id = ? AND class_id = ?
           AND status IN ('pending', 'confirmed')
    ");
    $stmt->execute([$user_id, $class_id]);
    return (bool) $stmt->fetchColumn();
}

function getWeeklyBookingCount(PDO $pdo, int $user_id): int {
    [$week_start, $week_end] = getThisWeekRange();
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
          FROM class_bookings
         WHERE user_id = ?
           AND status IN ('pending', 'confirmed')
           AND booked_at BETWEEN ? AND ?
    ");
    $stmt->execute([$user_id, $week_start, $week_end]);
    return (int) $stmt->fetchColumn();
}

function alert(string $text, string $type = 'info'): string {
    $styles = [
        'success' => 'bg-emerald-50 border-emerald-500 text-emerald-800',
        'error'   => 'bg-red-50 border-red-500 text-red-800',
        'warning' => 'bg-amber-50 border-amber-500 text-amber-800',
        'info'    => 'bg-blue-50 border-blue-500 text-blue-800',
        'policy'  => 'bg-red-50 border-red-600 text-red-900',
    ];
    $cls = $styles[$type] ?? 'bg-gray-100 border-gray-400 text-gray-800';
    return "<div role=\"alert\" class=\"$cls border-l-4 p-5 rounded-2xl shadow-sm mb-6 leading-relaxed\">$text</div>";
}

// ── Data Preparation ────────────────────────────────────────────────────────
$weekly_count = getWeeklyBookingCount($pdo, $user_id);
$remaining    = max(0, MAX_WEEKLY_BOOKINGS - $weekly_count);
$can_book_any = $remaining > 0;
$message      = '';

// ── POST: Handle Booking Request (cash only) ────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['class_id'])) {
    $class_id = filter_input(INPUT_POST, 'class_id', FILTER_VALIDATE_INT);

    if (!$class_id) {
        $message = alert('Invalid class selection.', 'error');
    } else {
        $stmt = $pdo->prepare("
            SELECT name, price, instructor, schedule_date, start_time, end_time, description
              FROM gym_classes WHERE id = ?
        ");
        $stmt->execute([$class_id]);
        $class = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$class) {
            $message = alert('Class not found.', 'error');
        } elseif (userHasBookedClass($pdo, $user_id, $class_id)) {
            $message = alert('You have already booked this class.', 'warning');
        } elseif (!$can_book_any) {
            $message = alert('You have reached the weekly booking limit of 3 classes.', 'warning');
        } else {
            $amount     = (float) $class['price'];
            $class_name = $class['name'];
            $session    = date('M j, Y', strtotime($class['schedule_date'])) . ' • ' .
                          date('g:i A', strtotime($class['start_time'])) . ' – ' .
                          date('g:i A', strtotime($class['end_time']));

            $status = ($amount <= 0) ? 'confirmed' : 'pending';

            $stmt = $pdo->prepare("
                INSERT INTO class_bookings
                (user_id, class_id, payment_method, amount, status, booked_at)
                VALUES (?, ?, 'cash', ?, ?, NOW())
            ");
            $stmt->execute([$user_id, $class_id, $amount, $status]);

            // User notification
            $notif_title = $status === 'confirmed' ? 'Booking Confirmed' : 'Booking Submitted (Cash)';
            $notif_msg   = $status === 'confirmed'
                ? "You are confirmed for <strong>$class_name</strong> on $session.<br><strong class='text-red-700'>No refunds or cancellations – booking is final.</strong>"
                : "Your cash booking for <strong>$class_name</strong> ($session) has been submitted.<br>Please pay at reception to complete.<br><strong class='text-red-700'>No refunds once confirmed. No online payments accepted.</strong>";

            $pdo->prepare("
                INSERT INTO notifications (user_id, title, message, type, is_read)
                VALUES (?, ?, ?, 'booking', 0)
            ")->execute([$user_id, $notif_title, $notif_msg]);

            // Notify staff for paid classes
            if ($amount > 0) {
                $staff_msg = "{$member['first_name']} {$member['last_name']} booked “$class_name” (₱" . number_format($amount, 2) . ") – cash – $session";
                $pdo->prepare("
                    INSERT INTO notifications (user_id, title, message, type)
                    SELECT id, 'New Cash Booking', ?, 'warning'
                      FROM users WHERE role IN ('admin','staff')
                ")->execute([$staff_msg]);
            }

            $message = alert($notif_msg, 'success');
        }
    }
}

// ── Fetch Available Classes ─────────────────────────────────────────────────
$classes = $pdo->query("
    SELECT gc.*,
           (gc.capacity - COALESCE(cb.booked, 0)) AS slots_left
      FROM gym_classes gc
 LEFT JOIN (
        SELECT class_id, COUNT(*) AS booked
          FROM class_bookings
         WHERE status IN ('pending','confirmed')
      GROUP BY class_id
    ) cb ON gc.id = cb.class_id
     WHERE CONCAT(gc.schedule_date, ' ', gc.end_time) > NOW()
  ORDER BY gc.schedule_date ASC, gc.start_time ASC
")->fetchAll(PDO::FETCH_ASSOC);
?>
<main class="pt-16 sm:pt-20 px-4 sm:px-6 lg:pl-80 bg-gray-50/70 min-h-screen">
    <div class="max-w-7xl mx-auto pb-16 sm:pb-24">

        <!-- Header Section -->
        <div class="bg-white rounded-2xl sm:rounded-3xl shadow-lg border border-gray-200 p-5 sm:p-8 lg:p-10 mb-8">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-6 sm:gap-8">
                <div>
                    <h1 class="text-3xl sm:text-4xl lg:text-5xl font-bold text-gray-900">Book a Class</h1>
                    <p class="mt-2 sm:mt-3 text-lg sm:text-xl text-gray-600">
                        Hello <strong><?= htmlspecialchars($member['first_name'] ?? 'Member') ?></strong>!
                    </p>
                </div>

                <div class="flex justify-center sm:justify-end">
                    <div class="inline-flex items-center gap-4 sm:gap-6 bg-gray-50 px-5 sm:px-8 py-4 sm:py-6 rounded-xl sm:rounded-2xl border border-gray-200">
                        <div class="relative w-24 h-24 sm:w-28 lg:w-32">
                            <svg class="w-full h-full -rotate-90" viewBox="0 0 120 120">
                                <circle cx="60" cy="60" r="52" stroke="#e5e7eb" stroke-width="12" fill="none"/>
                                <circle cx="60" cy="60" r="52" stroke="#8b5cf6" stroke-width="12" fill="none"
                                        stroke-dasharray="327" stroke-dashoffset="<?= 327 * (1 - $weekly_count / MAX_WEEKLY_BOOKINGS) ?>"
                                        class="transition-all duration-1000 ease-out"/>
                            </svg>
                            <div class="absolute inset-0 flex items-center justify-center text-3xl sm:text-4xl lg:text-5xl font-black text-gray-800">
                                <?= $weekly_count ?>
                            </div>
                        </div>
                        <div class="text-center sm:text-left">
                            <p class="text-3xl sm:text-4xl lg:text-5xl font-bold text-gray-900">/ <?= MAX_WEEKLY_BOOKINGS ?></p>
                            <p class="text-base sm:text-lg text-gray-600 mt-0.5"><?= $remaining ?> remaining</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
<div class="bg-white border border-red-300 rounded-xl p-5 shadow-sm">
    <h2 class="text-lg font-bold text-red-800 mb-3 flex items-center gap-2">
        <span class="text-xl">⚠️</span> Important – Read Before Booking
    </h2>
    <ul class="space-y-2 text-red-900 text-sm list-disc pl-5">
        <li><strong>100% final</strong> — no refunds, no cancellations, ever.</li>
        <li><strong>Cash only</strong> at reception — no online payments.</li>
        <li>No-show = fee still charged / forfeited.</li>
        <li>Only confirm if you are 100% sure you’ll attend.</li>
        <li>Max 3 classes per week — respect the limit.</li>
    </ul>
    <p class="mt-4 text-center text-red-700 font-semibold text-sm italic">
        Booking = agreement to strict no-refund policy
    </p>
</div>

        <?= $message ?? '' ?>

        <?php if (!$can_book_any): ?>
        <div class="bg-amber-50 border border-amber-200 rounded-2xl p-6 sm:p-8 text-center mb-10">
            <h2 class="text-xl sm:text-2xl font-bold text-amber-800 mb-3">Weekly Limit Reached</h2>
            <p class="text-base sm:text-lg text-amber-700">
                You have booked the maximum 3 classes this week.<br>
                New slots open every Monday morning.
            </p>
        </div>
        <?php endif; ?>

        <!-- Class Cards Grid -->
        <div class="grid gap-5 sm:gap-6 md:gap-7 grid-cols-1 sm:grid-cols-2 lg:grid-cols-3">
        <?php foreach ($classes as $class):
            $slots_left     = (int) $class['slots_left'];
            $is_full        = $slots_left <= 0;
            $already_booked = userHasBookedClass($pdo, $user_id, $class['id']);
            $price          = (float) $class['price'];
            $can_book_this  = $can_book_any && !$is_full && !$already_booked;

            $session_short = date('D, M j', strtotime($class['schedule_date'])) . ' • ' .
                             date('g:i A', strtotime($class['start_time'])) . '–' .
                             date('g:i A', strtotime($class['end_time']));

            $start    = new DateTime($class['start_time']);
            $end      = new DateTime($class['end_time']);
            $duration = $start->diff($end);
            $minutes  = $duration->h * 60 + $duration->i;
        ?>
            <article class="bg-white rounded-2xl sm:rounded-3xl shadow border border-gray-200 overflow-hidden transition-all duration-300
                            <?= $can_book_this ? 'hover:shadow-xl hover:-translate-y-1 active:scale-[0.98]' : 'opacity-75' ?>">
                <header class="bg-gradient-to-r from-indigo-600 to-violet-600 px-6 sm:px-7 py-7 sm:py-8 text-white">
                    <h3 class="text-xl sm:text-2xl lg:text-3xl font-bold mb-1"><?= htmlspecialchars($class['name']) ?></h3>
                    <p class="text-base sm:text-lg opacity-90">with <?= htmlspecialchars($class['instructor'] ?: 'Trainer') ?></p>
                </header>

                <div class="p-6 sm:p-7 lg:p-8 space-y-5 sm:space-y-6">
                    <p class="text-gray-700 leading-relaxed min-h-[4rem] sm:min-h-[4.5rem] text-base sm:text-[1.05rem]">
                        <?= htmlspecialchars($class['description'] ?: 'High-energy group workout suitable for all levels.') ?>
                    </p>

                    <dl class="grid grid-cols-2 gap-x-4 gap-y-4 sm:gap-y-5 text-sm sm:text-base">
                        <div>
                            <dt class="text-gray-500">Date</dt>
                            <dd class="font-semibold text-gray-900"><?= date('D, M j', strtotime($class['schedule_date'])) ?></dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Time</dt>
                            <dd class="font-semibold text-gray-900"><?= date('g:i A', strtotime($class['start_time'])) ?> – <?= date('g:i A', strtotime($class['end_time'])) ?></dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Duration</dt>
                            <dd class="font-semibold text-gray-900"><?= $minutes ?> min</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Slots Left</dt>
                            <dd class="font-bold text-xl <?= $slots_left <= 3 ? 'text-red-600' : 'text-emerald-600' ?>">
                                <?= $slots_left ?>
                            </dd>
                        </div>
                    </dl>

                    <div class="pt-4 sm:pt-5 text-center">
                        <?php if ($price <= 0): ?>
                            <div class="text-4xl sm:text-5xl font-black text-emerald-600">FREE</div>
                        <?php else: ?>
                            <div class="text-4xl sm:text-5xl font-black text-indigo-700">
                                ₱<?= number_format($price, 2) ?>
                                <span class="text-lg sm:text-xl font-semibold text-gray-500 ml-2">cash only</span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="mt-6 sm:mt-8">
                        <?php if ($already_booked): ?>
                            <div class="bg-blue-50 text-blue-800 font-bold text-center py-4 sm:py-5 rounded-xl sm:rounded-2xl text-lg sm:text-xl">
                                ✓ Already Booked
                            </div>
                        <?php elseif ($is_full): ?>
                            <div class="bg-red-50 text-red-800 font-bold text-center py-4 sm:py-5 rounded-xl sm:rounded-2xl text-lg sm:text-xl">
                                Class Full
                            </div>
                        <?php elseif (!$can_book_any): ?>
                            <div class="bg-gray-100 text-gray-700 font-bold text-center py-4 sm:py-5 rounded-xl sm:rounded-2xl text-lg sm:text-xl">
                                Weekly Limit Reached
                            </div>
                        <?php else: ?>
                            <p class="text-center text-sm text-gray-600 italic mb-4 sm:mb-5">
                                Bookings are final — no refunds or cancellations.<br>No online payments accepted.
                            </p>
                            <button onclick="openBookingModal(<?= $class['id'] ?>, '<?= htmlspecialchars(addslashes($class['name'])) ?>', <?= $price ?>, '<?= htmlspecialchars(addslashes($session_short)) ?>')"
                                    class="w-full bg-indigo-600 hover:bg-indigo-700 active:bg-indigo-800 text-white font-bold text-base sm:text-lg py-4 sm:py-5 rounded-xl sm:rounded-2xl shadow-md transition duration-200 transform active:scale-[0.97] focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                                    aria-label="Book <?= htmlspecialchars($class['name']) ?>">
                                Book Now
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    </div>
</main>

<!-- Booking Confirmation Modal -->
<div id="bookingModal" class="hidden fixed inset-0 bg-black/70 backdrop-blur-sm flex items-center justify-center z-50 p-4 sm:p-6" role="dialog" aria-modal="true">
    <div class="bg-white rounded-2xl sm:rounded-3xl shadow-2xl w-full max-w-sm sm:max-w-md lg:max-w-lg p-6 sm:p-8 lg:p-10 transform transition-all duration-300 scale-95 opacity-0">
        <h2 class="text-2xl sm:text-3xl lg:text-4xl font-bold text-center mb-6 sm:mb-8 text-gray-900">Final Confirmation</h2>

        <div class="text-center mb-8 sm:mb-10 space-y-3 sm:space-y-4">
            <p class="text-lg sm:text-xl text-gray-600">You're about to book:</p>
            <p id="modalClassName" class="text-2xl sm:text-3xl font-bold text-indigo-700"></p>
            <p id="modalSessionTime" class="text-base sm:text-lg font-medium text-gray-700"></p>
            <p id="modalPrice" class="text-2xl sm:text-3xl font-bold mt-3 sm:mt-4"></p>
        </div>

        <div class="bg-red-50 border-l-4 border-red-600 p-5 sm:p-6 rounded-xl mb-8 sm:mb-10 text-red-900 text-center">
            <p class="font-bold text-lg sm:text-xl mb-3 sm:mb-4">NO REFUNDS – NO CANCELLATIONS – CASH ONLY</p>
            <p class="font-medium text-base sm:text-lg leading-relaxed">
                This booking is <strong>permanent and non-refundable</strong>.<br>
                No cancellations allowed — even in emergencies.<br>
                Payment must be made in <strong>cash at reception</strong>.<br>
                <strong>Only confirm if you are 100% sure you will attend.</strong>
            </p>
        </div>

        <div class="flex flex-col gap-4">
            <button id="confirmBookingBtn"
                    class="bg-indigo-600 hover:bg-indigo-700 active:bg-indigo-800 text-white font-bold text-lg sm:text-xl py-4 sm:py-5 rounded-xl sm:rounded-2xl shadow-md transition duration-200 transform active:scale-[0.97] focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 disabled:opacity-60 disabled:cursor-not-allowed">
                I Understand – Confirm Booking
            </button>
            <button type="button" onclick="closeModal('bookingModal')"
                    class="bg-gray-200 hover:bg-gray-300 active:bg-gray-400 text-gray-800 font-bold text-lg sm:text-xl py-4 sm:py-5 rounded-xl sm:rounded-2xl transition duration-200 transform active:scale-[0.97] focus:outline-none focus:ring-2 focus:ring-gray-400 focus:ring-offset-2">
                Cancel
            </button>
        </div>
    </div>
</div>

<script>
// Modal helpers
function openModal(id) {
    const modal = document.getElementById(id);
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    setTimeout(() => {
        const content = modal.querySelector('div:first-child');
        content.classList.remove('scale-95', 'opacity-0');
        content.classList.add('scale-100', 'opacity-100');
    }, 20);
}

function closeModal(id) {
    const modal = document.getElementById(id);
    const content = modal.querySelector('div:first-child');
    content.classList.remove('scale-100', 'opacity-100');
    content.classList.add('scale-95', 'opacity-0');
    setTimeout(() => {
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }, 300);
}

let pendingClassId = null;

function openBookingModal(id, name, price, session) {
    pendingClassId = id;
    document.getElementById('modalClassName').textContent = name;
    document.getElementById('modalSessionTime').textContent = session;
    document.getElementById('modalPrice').textContent =
        price <= 0 ? 'FREE' : `₱${Number(price).toFixed(2)} (cash only)`;
    openModal('bookingModal');
}

document.getElementById('confirmBookingBtn')?.addEventListener('click', () => {
    if (!pendingClassId) return;
    const btn = document.getElementById('confirmBookingBtn');
    btn.disabled = true;
    btn.textContent = 'Processing...';

    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '';

    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'class_id';
    input.value = pendingClassId;

    form.appendChild(input);
    document.body.appendChild(form);
    form.submit();
});
</script>

<?php require '../includes/footer.php'; ?>