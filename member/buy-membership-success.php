<?php
require '../includes/header.php';
include 'sidebar.php';

$session_id = $_GET['session_id'] ?? null;

$message = '';

if ($session_id) {
    $message = <<<HTML
        <div class="bg-green-100 border-l-4 border-green-500 text-green-800 p-6 rounded-lg mb-8">
            <h2 class="text-2xl font-bold mb-2">Thank You!</h2>
            <p class="text-lg">Your payment was successful.</p>
            <p class="mt-3">
                Your membership will be activated automatically. <br>
                If it doesn’t reflect in your dashboard in a few minutes, please contact support.
            </p>
        </div>
HTML;
} else {
    $message = <<<HTML
        <div class="bg-yellow-100 border-l-4 border-yellow-500 text-yellow-800 p-6 rounded-lg mb-8">
            <h2 class="text-2xl font-bold mb-2">Payment Status</h2>
            <p class="text-lg">No payment session information received.</p>
            <p class="mt-3">If you were redirected here after payment, please contact support.</p>
        </div>
HTML;
}
?>

<main class="pt-20 px-4 sm:px-6 lg:ml-72 w-full">
    <div class="max-w-4xl mx-auto">
        <h1 class="text-3xl font-bold text-gray-800 mb-6">Payment Complete</h1>

        <div class="bg-white rounded-xl shadow-lg p-8">
            <?= $message ?>

            <div class="mt-10 flex flex-col sm:flex-row gap-4">
                <a href="buy_membership.php" 
                   class="inline-block bg-indigo-600 text-white font-semibold px-8 py-4 rounded-xl hover:bg-indigo-700 transition text-center">
                    Back to Plans
                </a>
                <a href="dashboard.php" 
                   class="inline-block bg-gray-200 text-gray-800 font-semibold px-8 py-4 rounded-xl hover:bg-gray-300 transition text-center">
                    Go to Dashboard
                </a>
            </div>

            <p class="mt-8 text-center text-gray-600 text-sm">
                Need help? Contact us at support@yourgym.com or visit the counter.
            </p>
        </div>
    </div>
</main>

<?php require '../includes/footer.php'; ?>
