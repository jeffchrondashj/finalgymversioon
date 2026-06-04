<?php
$price = ($user['membership_category'] === 'student') ? $plan['student_price'] : $plan['regular_price'];
$savings = $plan['regular_price'] - $plan['student_price'];
?>

<div class="<?= $plan['color_class'] ?> text-white rounded-3xl shadow-2xl p-8 relative overflow-hidden transform hover:scale-105 transition duration-300">
    <div class="absolute top-0 right-0 bg-black bg-opacity-30 px-6 py-3 rounded-bl-3xl text-sm font-bold">
        <?= $plan['duration_days'] == 1 ? 'Today Only' : ucwords(str_replace('-', ' ', $plan['name'])) ?>
    </div>

    <h3 class="text-3xl font-bold mt-8 mb-2"><?= htmlspecialchars($plan['display_name']) ?></h3>
    <p class="text-white text-opacity-90 mb-8">Valid for <?= $plan['duration_days'] ?> day<?= $plan['duration_days'] > 1 ? 's' : '' ?></p>

    <div class="text-5xl font-extrabold mb-2">₱<?= number_format($price, 2) ?></div>

    <?php if ($user['membership_category'] === 'student' && $savings > 0): ?>
        <div class="flex items-center gap-2 mb-8">
            <span class="text-2xl line-through opacity-70">₱<?= number_format($plan['regular_price'], 2) ?></span>
            <span class="bg-green-500 text-white px-4 py-2 rounded-full font-bold">Save ₱<?= number_format($savings, 2) ?></span>
        </div>
    <?php endif; ?>

    <div class="space-y-5 mt-10">
        <label class="flex items-center gap-4 cursor-pointer bg-white bg-opacity-20 backdrop-blur rounded-2xl p-5 hover:bg-opacity-30 transition">
            <input type="radio" name="plan_id" value="<?= $plan['id'] ?>" required class="w-6 h-6 text-white">
            <span class="text-lg font-semibold">Select this plan</span>
        </label>

        <select name="payment_method" required class="w-full bg-white text-gray-800 rounded-2xl px-6 py-4 font-medium focus:ring-4 focus:ring-white focus:ring-opacity-50">
            <option value="" disabled selected>Payment Method</option>
            <option value="paymongo">💳 Pay Online (Instant)</option>
            <option value="cash">💵 Pay Cash at Desk</option>
        </select>

        <p class="text-sm text-white text-opacity-80 text-center">
            <?= $plan['duration_days'] == 1 ? 'Valid until 11:59 PM today' : 'Starts immediately upon activation' ?>
        </p>
    </div>
</div>