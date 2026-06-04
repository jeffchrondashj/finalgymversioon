<?php
declare(strict_types=1);
//polish and updated 1/27
/* ─────────────────────────────────────────────
   Bootstrap & Security
───────────────────────────────────────────── */
require '../includes/header.php';
require '../config/database.php';

if (
    empty($_SESSION['user_role']) ||
    !in_array($_SESSION['user_role'], ['admin', 'staff'], true)
) {
    header('Location: ../login.php', true, 302);
    exit;
}

date_default_timezone_set('Asia/Manila');

$todayDisplay = date('F j, Y');

const DEFAULT_AVATAR = '../assets/default-avatar.png';

/* ─────────────────────────────────────────────
   Helper Functions
───────────────────────────────────────────── */
function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>

<!-- Toast Container -->
<div id="toast-container" class="fixed top-5 right-5 z-50 flex flex-col gap-3 max-w-sm w-full pointer-events-none"></div>

<main class="pt-10 px-2 sm:px-3 lg:px-4 min-h-screen bg-gray-50 w-full overflow-x-hidden">
    <div class="w-full max-w-[1600px] mx-auto">

        <!-- HEADER -->
        <header class="mb-5 px-1">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-3xl font-bold text-gray-900">Live Dashboard</h1>
                    <p class="text-gray-600 mt-1"><?= e($todayDisplay) ?></p>
                </div>
                <div class="text-right">
                    <div class="inline-block text-3xl font-mono font-bold tracking-wider text-indigo-700 bg-white/90 backdrop-blur px-5 py-2.5 rounded-2xl shadow border border-indigo-100">
                        <span id="liveClock">00:00:00</span>
                    </div>
                </div>
            </div>
        </header>

        <!-- STATS -->
        <section class="grid grid-cols-1 md:grid-cols-3 gap-5 mb-8">
            <div class="bg-gradient-to-br from-green-500 to-green-600 rounded-2xl shadow-xl p-6 text-white">
                <p class="text-green-100 text-sm uppercase font-semibold tracking-wide">Currently Inside</p>
                <p class="text-5xl font-extrabold mt-2" id="currentCount">0</p>
            </div>

            <div class="bg-gradient-to-br from-blue-500 to-blue-600 rounded-2xl shadow-xl p-6 text-white">
                <p class="text-blue-100 text-sm uppercase font-semibold tracking-wide">Check-ins Today</p>
                <p class="text-5xl font-extrabold mt-2" id="totalCheckins">0</p>
            </div>

            <div class="bg-gradient-to-br from-purple-500 to-purple-600 rounded-2xl shadow-xl p-6 text-white">
                <p class="text-purple-100 text-sm uppercase font-semibold tracking-wide">Check-outs Today</p>
                <p class="text-5xl font-extrabold mt-2" id="totalCheckouts">0</p>
            </div>
        </section>

        <!-- MAIN GRID -->
        <section class="grid grid-cols-1 lg:grid-cols-3 gap-6">

            <!-- Recent Check-ins -->
            <div class="bg-white rounded-2xl shadow-xl p-6">
                <h2 class="text-2xl font-bold mb-5 text-gray-800">Recent Check-ins</h2>
                <div id="recentCheckinsList" class="space-y-3 text-sm text-gray-700 min-h-[180px]">
                    <p class="text-center py-10 text-gray-400">Loading...</p>
                </div>
            </div>

            <!-- Recent Check-outs -->
            <div class="bg-white rounded-2xl shadow-xl p-6">
                <h2 class="text-2xl font-bold mb-5 text-gray-800">Recent Check-outs</h2>
                <div id="recentCheckoutsList" class="space-y-3 text-sm text-gray-700 min-h-[180px]">
                    <p class="text-center py-10 text-gray-400">Loading...</p>
                </div>
            </div>

            <!-- Currently Inside -->
            <div class="bg-white rounded-2xl shadow-xl p-6">
                <h2 class="text-2xl font-bold mb-5 text-gray-800">Currently Inside</h2>

                <div class="relative mb-4">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 h-5 w-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                    <input type="search" id="searchCurrent" placeholder="Search name or ID…" class="w-full pl-10 pr-4 py-2.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-green-500 focus:border-green-500 outline-none">
                </div>

                <div id="currentMembersList" class="space-y-3 max-h-[720px] overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 pr-1">
                    <p class="text-center py-10 text-gray-500">Loading...</p>
                </div>
            </div>

        </section>

    </div>
</main>

<!-- JAVASCRIPT -->
<script>
// Toast function
function showToast(message, type = 'info') {
    const icons = {
        success: '✅',
        warning: '👋',
        error:   '⚠️',
        info:    'ℹ️'
    };
    const bg = {
        success: 'bg-green-600',
        warning: 'bg-amber-600',
        error:   'bg-red-600',
        info:    'bg-blue-600'
    };

    const toast = document.createElement('div');
    toast.className = `flex items-center gap-3 px-5 py-4 rounded-xl shadow-2xl text-white transform translate-x-8 opacity-0 transition-all duration-300 ${bg[type] || bg.info}`;
    toast.innerHTML = `<span class="text-xl">${icons[type] || icons.info}</span><span>${message}</span>`;

    const container = document.getElementById('toast-container');
    container.appendChild(toast);

    // Animate in
    requestAnimationFrame(() => {
        toast.classList.remove('translate-x-8', 'opacity-0');
    });

    // Auto dismiss
    setTimeout(() => {
        toast.classList.add('translate-x-8', 'opacity-0');
        setTimeout(() => toast.remove(), 500);
    }, 4800);
}

// ─── Live Clock ──────────────────────────────────────────
(function() {
    const clock = document.getElementById('liveClock');
    if (!clock) return;

    function update() {
        clock.textContent = new Date().toLocaleTimeString('en-US', {
            hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true
        });
    }
    update();
    setInterval(update, 1000);
})();

// Previous state tracking
let prev = {
    current_count: "0",
    total_checkins: "0",
    total_checkouts: "0",
    latest_checkin: null,
    latest_checkout: null
};

async function updateDashboard() {
    try {
        const res = await fetch('attendance-ajax.php', { cache: 'no-store' });
        if (!res.ok) throw new Error(res.statusText);

        const data = await res.json();

        // Update counters
        document.getElementById('currentCount').textContent   = data.current_count   ?? '0';
        document.getElementById('totalCheckins').textContent = data.total_checkins  ?? '0';
        document.getElementById('totalCheckouts').textContent= data.total_checkouts ?? '0';

        // Update lists
        document.getElementById('recentCheckinsList').innerHTML  = data.recent_checkins_html  || '<p class="text-center py-10 text-gray-400">No recent check-ins</p>';
        document.getElementById('recentCheckoutsList').innerHTML = data.recent_checkouts_html || '<p class="text-center py-10 text-gray-400">No recent check-outs</p>';
        document.getElementById('currentMembersList').innerHTML  = data.current_members_html || '<p class="text-center py-10 text-gray-500">No one currently inside</p>';

        // ─── Personalized Toasts ─────────────────────────────
        const curr = data;

        // New check-in
        if (curr.latest_checkin && (!prev.latest_checkin || curr.latest_checkin.time !== prev.latest_checkin.time)) {
            showToast(`${curr.latest_checkin.name} just checked in`, 'success');
        }

        // New check-out
        if (curr.latest_checkout && (!prev.latest_checkout || curr.latest_checkout.time !== prev.latest_checkout.time)) {
            showToast(`${curr.latest_checkout.name} just checked out`, 'warning');
        }

        // Fallback: count-based notifications
        if (Number(curr.current_count) > Number(prev.current_count)) {
            showToast(`+${curr.current_count - prev.current_count} person${curr.current_count - prev.current_count > 1 ? 's' : ''} entered`, 'success');
        }
        if (Number(curr.current_count) < Number(prev.current_count)) {
            showToast(`${prev.current_count - curr.current_count} person${prev.current_count - curr.current_count > 1 ? 's' : ''} left`, 'warning');
        }

        // Update previous state
        prev = {
            current_count: curr.current_count ?? "0",
            total_checkins: curr.total_checkins ?? "0",
            total_checkouts: curr.total_checkouts ?? "0",
            latest_checkin: curr.latest_checkin || null,
            latest_checkout: curr.latest_checkout || null
        };

        applySearchFilter();

    } catch (err) {
        console.error(err);
        showToast('Could not refresh dashboard', 'error');
    }
}

// Search
let searchTimer;
function applySearchFilter() {
    const term = document.getElementById('searchCurrent')?.value?.toLowerCase()?.trim() || '';
    document.querySelectorAll('#currentMembersList .member-card').forEach(el => {
        const name = el.dataset.name?.toLowerCase() || '';
        const id   = el.dataset.id?.toString() || '';
        el.style.display = (name.includes(term) || id.includes(term)) ? '' : 'none';
    });
}

document.getElementById('searchCurrent')?.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applySearchFilter, 300);
});

// Start
updateDashboard();
setInterval(updateDashboard, 5000);

</script>

<?php require '../includes/footer.php'; ?>