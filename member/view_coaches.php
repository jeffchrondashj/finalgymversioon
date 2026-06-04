<?php
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';

$user_id = $_SESSION['user_id'] ?? null;
if (!$user_id) {
    header('Location: ../login.php');
    exit;
}

$stmt = $pdo->prepare("
    SELECT 
        id, name, role, bio, photo, specialty_image,
        facebook, instagram,
        is_verified, is_active
    FROM coaches
    WHERE is_active = 1
    ORDER BY 
        is_verified DESC,
        sort_order ASC,
        name ASC
");
$stmt->execute();
$coaches = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="pt-16 sm:pt-20 px-4 sm:px-6 lg:ml-72 min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto py-6 sm:py-10">

        <!-- HEADER -->
        <div class="text-center mb-8 sm:mb-12">
            <h1 class="text-2xl sm:text-3xl lg:text-4xl font-bold text-gray-900">
                Our Coaches
            </h1>
            <p class="text-gray-600 mt-2 text-sm sm:text-base">
                Meet the expert team at Super Red Metallic Fitness Gym
            </p>
        </div>

        <?php if (empty($coaches)): ?>
            <div class="bg-white border border-gray-200 rounded-2xl p-10 text-center shadow-sm">
                <h2 class="text-xl font-semibold text-gray-700 mb-2">
                    No Coaches Available
                </h2>
                <p class="text-gray-500 text-sm">
                    We're currently updating our team roster. Check back soon!
                </p>
            </div>
        <?php else: ?>

        <!-- RESPONSIVE GRID -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">

            <?php foreach ($coaches as $coach): ?>
                <div class="bg-white rounded-2xl shadow-md hover:shadow-xl transition duration-300 overflow-hidden group">

                    <!-- SPECIALTY IMAGE -->
                    <div class="relative h-40 sm:h-48 overflow-hidden">
                        <?php if (!empty($coach['specialty_image'])): ?>
                            <img 
                                src="<?= htmlspecialchars($coach['specialty_image']) ?>?v=<?= time() ?>"
                                class="w-full h-full object-cover group-hover:scale-105 transition duration-500 cursor-pointer"
                                onclick="openImageModal(this.src, '<?= htmlspecialchars(addslashes($coach['name'])) ?> Specialty')"
                            >
                        <?php else: ?>
                            <div class="w-full h-full bg-gray-200 flex items-center justify-center text-gray-400 text-sm">
                                No specialty image
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- PROFILE SECTION -->
                    <div class="px-5 pb-6 relative">

                        <!-- PROFILE PHOTO -->
                        <div class="flex justify-center -mt-12">
                            <div class="relative">
                                <img 
                                    src="<?= htmlspecialchars($coach['photo'] ?: '/assets/placeholder-coach.jpg') ?>?v=<?= time() ?>"
                                    class="w-24 h-24 sm:w-28 sm:h-28 rounded-full object-cover border-4 border-white shadow-md cursor-pointer"
                                    onclick="openImageModal(this.src, '<?= htmlspecialchars(addslashes($coach['name'])) ?>')"
                                >

                                <?php if ($coach['is_verified']): ?>
                                    <div class="absolute bottom-0 right-0 bg-blue-600 rounded-full p-1 shadow">
                                        <svg class="w-4 h-4 text-white" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd"
                                                d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 
                                                7.707 9.293a1 1 0 00-1.414 1.414l2 
                                                2a1 1 0 001.414 0l4-4z"
                                                clip-rule="evenodd"/>
                                        </svg>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- NAME + ROLE -->
                        <div class="text-center mt-4">
                            <h3 class="font-semibold text-lg text-gray-900">
                                <?= htmlspecialchars($coach['name']) ?>
                            </h3>
                            <p class="text-red-600 text-sm font-medium">
                                <?= htmlspecialchars($coach['role']) ?>
                            </p>
                        </div>

                        <!-- BIO -->
                        <?php if (!empty($coach['bio'])): ?>
                            <p class="text-gray-600 text-sm mt-3 text-center line-clamp-10">
                                <?= nl2br(htmlspecialchars($coach['bio'])) ?>
                            </p>
                        <?php endif; ?>

                        <!-- SOCIAL -->
                        <div class="flex justify-center gap-6 mt-5">
                            <?php if (!empty($coach['facebook'])): ?>
                                <a href="<?= htmlspecialchars($coach['facebook']) ?>"
                                   target="_blank"
                                   class="text-gray-500 hover:text-blue-600 text-xl transition">
                                    <i class="fab fa-facebook-f"></i>
                                </a>
                            <?php endif; ?>

                            <?php if (!empty($coach['instagram'])): ?>
                                <a href="https://instagram.com/<?= htmlspecialchars(ltrim($coach['instagram'], '@')) ?>"
                                   target="_blank"
                                   class="text-gray-500 hover:text-pink-600 text-xl transition">
                                    <i class="fab fa-instagram"></i>
                                </a>
                            <?php endif; ?>
                        </div>

                    </div>
                </div>
            <?php endforeach; ?>

        </div>
        <?php endif; ?>

        <!-- CTA BUTTON -->
        <div class="mt-12 sm:mt-16 text-center">
            <a href="book-class.php"
               class="w-full sm:w-auto inline-block bg-red-600 hover:bg-red-700 text-white px-8 py-4 rounded-xl font-semibold text-base sm:text-lg transition transform hover:scale-105">
                Book a Class Now
            </a>
        </div>

    </div>
</main>


<!-- MOBILE-OPTIMIZED IMAGE MODAL -->
<div id="imageModal" class="fixed inset-0 hidden z-50 bg-black/90 flex items-center justify-center px-4">
    <div class="relative max-w-4xl w-full">
        
        <button onclick="closeImageModal()"
                class="absolute -top-10 right-0 text-white text-4xl hover:text-gray-300">
            ×
        </button>

        <img id="modalImage"
             class="w-full max-h-[80vh] object-contain rounded-lg shadow-2xl">

        <p id="modalCaption"
           class="text-white text-center mt-4 text-sm sm:text-base">
        </p>
    </div>
</div>

<script>
function openImageModal(src, caption = '') {
    const modal = document.getElementById('imageModal');
    document.getElementById('modalImage').src = src;
    document.getElementById('modalCaption').textContent = caption;
    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function closeImageModal() {
    const modal = document.getElementById('imageModal');
    modal.classList.add('hidden');
    document.body.style.overflow = '';
}

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeImageModal();
});
</script>

<?php require '../includes/footer.php'; ?>
