<?php
ob_start();
require '../includes/header.php';
include 'sidebar.php';
require '../config/database.php';
//polish and updated 1/27
$user_id = $_SESSION['user_id'] ?? null;
if (!$user_id) {
    header('Location: ../login.php');
    exit;
}

$message = '';
$testimony = null;
$rating = null;
$status = null;

// Fetch existing testimony (latest one)
$stmt = $pdo->prepare("
    SELECT id, testimony, rating, status, created_at, updated_at
    FROM member_testimonies
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT 1
");
$stmt->execute([$user_id]);
$testimony = $stmt->fetch();

if ($testimony) {
    $rating  = $testimony['rating'];
    $status  = $testimony['status'];
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $testimony_text = trim($_POST['testimony'] ?? '');
    $rating         = (int)($_POST['rating'] ?? 0);

    $errors = [];

    if (empty($testimony_text)) {
        $errors[] = "Please write your testimony.";
    }
    if ($rating < 1 || $rating > 5) {
        $errors[] = "Please select a rating between 1 and 5 stars.";
    }

    if (!empty($errors)) {
        $message = '<div class="bg-red-100 text-red-800 px-6 py-4 rounded-lg mb-6">';
        $message .= '<ul class="list-disc pl-5">';
        foreach ($errors as $err) $message .= "<li>$err</li>";
        $message .= '</ul></div>';
    } else {
        // If already has pending → update it
        // Otherwise → create new
        if ($testimony && $testimony['status'] === 'pending') {
            $update = $pdo->prepare("
                UPDATE member_testimonies 
                SET testimony = ?, rating = ?, updated_at = NOW()
                WHERE id = ? AND user_id = ?
            ");
            $update->execute([$testimony_text, $rating, $testimony['id'], $user_id]);
            $message = '<div class="bg-green-100 text-green-800 px-6 py-4 rounded-lg mb-6">Testimony updated! Waiting for admin review.</div>';
        } else {
            // Create new (previous ones stay but are considered old / archived)
            $insert = $pdo->prepare("
                INSERT INTO member_testimonies 
                (user_id, testimony, rating, status, created_at, updated_at)
                VALUES (?, ?, ?, 'pending', NOW(), NOW())
            ");
            $insert->execute([$user_id, $testimony_text, $rating]);
            $message = '<div class="bg-green-100 text-green-800 px-6 py-4 rounded-lg mb-6">Testimony submitted! Waiting for admin approval.</div>';
        }

        // Refresh data
        $stmt->execute([$user_id]);
        $testimony = $stmt->fetch();
        $rating = $testimony['rating'];
        $status = $testimony['status'];
    }
}
?>

<main class="pt-20 px-4 sm:px-6 transition-all duration-300 lg:ml-72 w-full">
    <div class="max-w-4xl mx-auto">

        <div class="flex justify-between items-center mb-8">
            <h1 class="text-3xl font-bold text-gray-800">My Testimony</h1>
        </div>

        <?php echo $message; ?>

        <div class="bg-white rounded-2xl shadow-lg p-8">

            <?php if ($status === 'approved'): ?>
                <div class="bg-green-50 border-l-4 border-green-500 p-6 mb-8">
                    <p class="text-green-800 font-medium">Your testimony is currently live and approved.</p>
                </div>
            <?php elseif ($status === 'rejected'): ?>
                <div class="bg-red-50 border-l-4 border-red-500 p-6 mb-8">
                    <p class="text-red-800 font-medium">Your previous testimony was not approved.</p>
                    <p class="text-red-700 mt-2">You may submit a new version below.</p>
                </div>
            <?php elseif ($status === 'pending'): ?>
                <div class="bg-yellow-50 border-l-4 border-yellow-500 p-6 mb-8">
                    <p class="text-yellow-800 font-medium">Your testimony is pending admin approval.</p>
                    <p class="text-yellow-700 mt-2">You can still edit it while it's under review.</p>
                </div>
            <?php endif; ?>

            <form method="POST" class="space-y-8">

                <!-- Star Rating -->
                <div>
                    <label class="block text-lg font-medium text-gray-700 mb-3">
                        How would you rate your experience?
                    </label>
                    <div class="flex items-center space-x-2" id="star-rating">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <button type="button" 
                                    class="star text-4xl transition-colors <?php echo $i <= $rating ? 'text-yellow-400' : 'text-gray-300'; ?> hover:text-yellow-400"
                                    data-value="<?= $i ?>">
                                ★
                            </button>
                        <?php endfor; ?>
                    </div>
                    <input type="hidden" name="rating" id="rating-value" value="<?= htmlspecialchars($rating ?? '') ?>" required>
                </div>

                <!-- Testimony Text -->
                <div>
                    <label for="testimony" class="block text-lg font-medium text-gray-700 mb-3">
                        Share your testimony <span class="text-red-600">*</span>
                    </label>
                    <textarea 
                        name="testimony" 
                        id="testimony" 
                        rows="8" 
                        required 
                        class="w-full px-5 py-4 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 resize-none shadow-sm"
                        placeholder="I joined this community because..."><?php 
                            echo htmlspecialchars($testimony['testimony'] ?? ''); 
                        ?></textarea>
                    <p class="mt-2 text-sm text-gray-500">
                        Be honest and specific — max 800 characters recommended.
                    </p>
                </div>

                <div class="pt-4">
                    <button type="submit" 
                            class="px-10 py-4 bg-blue-600 text-white font-bold text-lg rounded-xl hover:bg-blue-700 shadow-lg transition">
                        <?= ($status === 'pending') ? 'Update Testimony' : 'Submit for Approval' ?>
                    </button>
                </div>

            </form>

        </div>

        <?php if ($testimony && $testimony['created_at']): ?>
            <p class="text-center text-sm text-gray-500 mt-8">
                Last submitted: <?= date('M d, Y \a\t g:i A', strtotime($testimony['updated_at'] ?? $testimony['created_at'])) ?>
            </p>
        <?php endif; ?>

    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const stars = document.querySelectorAll('.star');
    const ratingInput = document.getElementById('rating-value');

    stars.forEach(star => {
        star.addEventListener('click', () => {
            const value = parseInt(star.dataset.value);
            ratingInput.value = value;

            stars.forEach((s, index) => {
                s.classList.toggle('text-yellow-400', index < value);
                s.classList.toggle('text-gray-300', index >= value);
            });
        });
    });
});
</script>

<?php require '../includes/footer.php'; ?>