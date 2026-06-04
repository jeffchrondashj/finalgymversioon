<?php
date_default_timezone_set('Asia/Manila');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Super Red Metallic Fitness Gym - Maintenance</title>
<script src="https://cdn.tailwindcss.com"></script>
<script>
    tailwind.config = {
        theme: {
            extend: {
                colors: {
                    metallic: '#c8102e',
                    darkbg: '#0a0e17'
                }
            }
        }
    }
</script>
<style>
    body {
        background: linear-gradient(135deg, #0a0e17, #1a1f2e);
        overflow-x: hidden;
    }
    .glow {
        text-shadow:
            0 0 10px rgba(200,16,46,0.7),
            0 0 25px rgba(200,16,46,0.5),
            0 0 50px rgba(200,16,46,0.3);
    }
    .glass {
        backdrop-filter: blur(14px);
        background: rgba(17, 24, 39, 0.85);
    }
</style>
</head>
<body class="min-h-screen flex items-center justify-center px-4">
<div class="glass w-full max-w-4xl rounded-3xl shadow-2xl p-6 sm:p-10 md:p-14 border border-red-600/40 text-center relative overflow-hidden">
    <!-- Animated Glow Background -->
    <div class="absolute inset-0 bg-gradient-to-r from-red-600/10 via-transparent to-red-600/10 animate-pulse"></div>
    
    <div class="relative z-10">
        <div class="text-6xl sm:text-7xl md:text-8xl mb-6">
            🔧 🛠️
        </div>
        
        <h1 class="text-3xl sm:text-5xl md:text-6xl font-extrabold text-metallic glow mb-6">
            Maintenance in Progress
        </h1>
        
        <p class="text-gray-300 text-base sm:text-lg md:text-xl mb-4">
            Super Red Metallic Fitness Gym is currently down for maintenance 💪
        </p>
        
        <p class="text-gray-400 mb-10 text-sm sm:text-base md:text-lg leading-relaxed">
            We're performing important upgrades to our systems to bring you an even better 
            training experience. This is temporary and we'll be back stronger very soon.
        </p>

        <div class="inline-flex items-center gap-3 bg-red-600/10 border border-red-500/30 rounded-2xl px-8 py-4">
            <div class="w-3 h-3 bg-red-500 rounded-full animate-pulse"></div>
            <span class="text-red-400 font-medium text-sm sm:text-base">
                Website is temporarily unavailable
            </span>
        </div>

        <p class="mt-12 text-gray-500 text-xs sm:text-sm">
            Thank you for your patience 🔥<br>
            <span class="text-red-500/70">Super Red Metallic Fitness Gym</span>
        </p>
    </div>
</div>
</body>
</html>