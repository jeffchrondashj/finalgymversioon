<?php
// admin/members.php
// Member list with LIVE SEARCH, category filter, pagination & modal profile viewer

ob_start();
require '../includes/header.php';      // adjust if you have admin_header.php
include 'sidebar.php';
require '../config/database.php';

// Security - using 'role' instead of 'user_role'
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'staff'])) {
    header('Location: ../login.php');
    exit;
}

// ────────────────────────────────────────────────
// Get filters & pagination
// ────────────────────────────────────────────────

$search   = trim($_GET['search']   ?? '');
$category = trim($_GET['category'] ?? '');
$page     = max(1, (int)($_GET['page'] ?? 1));

$limit  = 20;
$offset = ($page - 1) * $limit;

// ────────────────────────────────────────────────
// Build WHERE clause & parameters
// ────────────────────────────────────────────────

$whereConditions = [];
$params = [];

// Always exclude admin and staff roles
$whereConditions[] = "u.role NOT IN ('admin', 'staff')";

if ($search !== '') {
    $whereConditions[] = "(
        u.member_id LIKE ? OR
        u.first_name LIKE ? OR
        u.last_name LIKE ? OR
        CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR
        u.email LIKE ?
    )";
    $searchTerm = '%' . $search . '%';
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

if ($category !== '' && in_array($category, ['Regular', 'Student', 'Senior', 'PWD'])) {
    $whereConditions[] = "u.membership_category = ?";
    $params[] = $category;
}

$where = implode(' AND ', $whereConditions);

// ────────────────────────────────────────────────
// Total count
// ────────────────────────────────────────────────

$countSql = "SELECT COUNT(*) FROM users u WHERE $where";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $limit));

// ────────────────────────────────────────────────
// Main query
// ────────────────────────────────────────────────

$sql = "
    SELECT 
        u.id, u.member_id,
        u.first_name, u.middle_name, u.last_name, u.suffix,
        u.email, u.membership_category, u.created_at, u.role,
        FLOOR(DATEDIFF(CURDATE(), u.birthdate)/365.25) AS age
    FROM users u
    WHERE $where
    ORDER BY COALESCE(u.member_id, '999999999') ASC, u.last_name ASC, u.first_name ASC
    LIMIT ? OFFSET ?
";

$stmt = $pdo->prepare($sql);

// Merge params with limit and offset
$executeParams = array_merge($params, [$limit, $offset]);
$stmt->execute($executeParams);
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="pt-20 px-4 sm:px-6 lg:px-8 transition-all duration-300 lg:ml-72 w-full min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto py-8">

        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-8 gap-4">
            <div>
                <h1 class="text-3xl font-bold text-gray-900">Members</h1>
                <p class="text-gray-600 mt-1"><?= number_format($total) ?> member<?= $total === 1 ? '' : 's' ?></p>
            </div>
        </div>

        <!-- Filters -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 mb-8">
            <form id="filterForm" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="lg:col-span-2">
                    <input type="text" name="search" id="liveSearchInput"
                           value="<?= htmlspecialchars($search) ?>"
                           placeholder="Search by Member ID, Name, or Email..."
                           class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                </div>

                <div>
                    <select name="category" id="categorySelect"
                            class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                        <option value="">All Categories</option>
                        <option value="Regular"  <?= $category === 'Regular'  ? 'selected' : '' ?>>Regular</option>
                        <option value="Student"  <?= $category === 'Student'  ? 'selected' : '' ?>>Student</option>
                        <option value="Senior"   <?= $category === 'Senior'   ? 'selected' : '' ?>>Senior</option>
                        <option value="PWD"      <?= $category === 'PWD'      ? 'selected' : '' ?>>PWD</option>
                    </select>
                </div>

                <div class="flex items-end gap-3">
                    <button type="submit" class="flex-1 bg-indigo-600 hover:bg-indigo-700 text-white px-6 py-3 rounded-lg font-medium transition shadow-sm">
                        Search
                    </button>
                    <?php if ($search !== '' || $category !== ''): ?>
                        <a href="members.php" class="flex-1 bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg font-medium transition text-center shadow-sm">
                            Clear
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Results container (replaced by live search) -->
        <div id="resultsContainer">
            <?php if ($members): ?>
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Member ID</th>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Name</th>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Email</th>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Category</th>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Age</th>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Joined</th>
                                    <th class="px-6 py-4 text-center text-xs font-semibold text-gray-600 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="tableBody">
                                <?php foreach ($members as $m): ?>
                                    <?php
                                    $fullName = trim($m['first_name'] . ' ' .
                                        ($m['middle_name'] ? $m['middle_name'][0] . '. ' : '') .
                                        $m['last_name'] . ($m['suffix'] ? ' ' . $m['suffix'] : ''));
                                    $cat = $m['membership_category'] ?? 'Regular';
                                    $memberIdDisplay = $m['member_id'] ? htmlspecialchars($m['member_id']) : '<span class="text-gray-400 italic">Pending</span>';
                                    ?>
                                    <tr class="hover:bg-indigo-50/40 transition-colors">
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium"><?= $memberIdDisplay ?></td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm font-medium text-gray-900"><?= htmlspecialchars($fullName) ?></div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600 break-all"><?= htmlspecialchars($m['email']) ?></td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="inline-flex px-3 py-1 text-xs font-semibold rounded-full
                                                <?php
                                                if ($cat === 'Student') echo 'bg-green-100 text-green-800';
                                                elseif ($cat === 'Senior') echo 'bg-purple-100 text-purple-800';
                                                elseif ($cat === 'PWD') echo 'bg-orange-100 text-orange-800';
                                                else echo 'bg-blue-100 text-blue-800';
                                                ?>">
                                                <?= htmlspecialchars($cat) ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                                            <?= $m['age'] ? $m['age'] . ' yrs' : '—' ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                                            <?= date('M d, Y', strtotime($m['created_at'])) ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-center text-sm font-medium">
                                            <button type="button" onclick="showMemberProfile(<?= $m['id'] ?>)"
                                                    class="text-indigo-600 hover:text-indigo-900 font-medium">View</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <div class="mt-8 flex justify-center items-center gap-2 flex-wrap" id="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?page=<?= $page-1 ?>&search=<?= urlencode($search) ?>&category=<?= urlencode($category) ?>"
                               class="px-5 py-2.5 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Previous</a>
                        <?php endif; ?>

                        <?php
                        $start = max(1, $page - 3);
                        $end   = min($totalPages, $page + 3);
                        for ($i = $start; $i <= $end; $i++): ?>
                            <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&category=<?= urlencode($category) ?>"
                               class="px-4 py-2.5 rounded-lg <?= $i === $page ? 'bg-indigo-600 text-white font-bold' : 'bg-white border border-gray-300 hover:bg-gray-50' ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>

                        <?php if ($page < $totalPages): ?>
                            <a href="?page=<?= $page+1 ?>&search=<?= urlencode($search) ?>&category=<?= urlencode($category) ?>"
                               class="px-5 py-2.5 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Next</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

            <?php else: ?>
                <div class="bg-yellow-50 border-l-4 border-yellow-400 p-6 rounded-lg">
                    <p class="text-yellow-800">
                        <?= ($search !== '' || $category !== '') ? 'No members match your search/filter.' : 'No members found.' ?>
                    </p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<!-- Modal -->
<div id="memberModal" class="fixed inset-0 z-50 hidden bg-black/60 flex items-center justify-center p-4">
    <div id="memberModalContent" class="bg-white rounded-2xl max-w-5xl w-full max-h-[92vh] overflow-y-auto relative shadow-2xl"></div>
</div>

<script>
// Modal controls
function showMemberProfile(id) {
    fetch(`view_member_profile_modal.php?id=${id}`)
        .then(r => r.ok ? r.text() : Promise.reject())
        .then(html => {
            document.getElementById('memberModalContent').innerHTML = html;
            document.getElementById('memberModal').classList.remove('hidden');
        })
        .catch(() => alert('Failed to load profile'));
}

function closeMemberModal() {
    document.getElementById('memberModal').classList.add('hidden');
}

document.getElementById('memberModal')?.addEventListener('click', e => {
    if (e.target === document.getElementById('memberModal')) closeMemberModal();
});

// ────────────────────────────────────────────────
// Live search (debounced fetch + replace content)
// ────────────────────────────────────────────────
const searchInput = document.getElementById('liveSearchInput');
const categorySelect = document.getElementById('categorySelect');
const resultsContainer = document.getElementById('resultsContainer');

let debounceTimer;

function updateResults() {
    const search = searchInput.value.trim();
    const cat = categorySelect.value;

    const url = new URL(window.location);
    url.searchParams.set('search', search);
    url.searchParams.set('category', cat);
    url.searchParams.delete('page'); // reset page on filter change

    fetch(url)
        .then(r => r.text())
        .then(html => {
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');
            const newContent = doc.getElementById('resultsContainer');
            if (newContent) {
                resultsContainer.innerHTML = newContent.innerHTML;
            }
        })
        .catch(err => console.error('Live search error:', err));
}

function debouncedUpdate() {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(updateResults, 400);
}

searchInput.addEventListener('input', debouncedUpdate);
categorySelect.addEventListener('change', updateResults);
</script>

<?php
ob_end_flush();
require '../includes/footer.php';
?>