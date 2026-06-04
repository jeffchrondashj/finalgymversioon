<!-- includes/loading-overlay.php -->
<div id="loading-overlay" class="fixed inset-0 bg-black/70 backdrop-blur-md flex items-center justify-center z-[9999] transition-opacity duration-500 opacity-100">
  <div class="text-center">
    <div class="w-20 h-20 border-4 border-t-4 border-white border-t-blue-500 rounded-full animate-spin mx-auto mb-8"></div>
    <h2 class="text-white text-2xl font-bold tracking-wide drop-shadow-lg">Loading</h2>
    <p class="text-white/80 mt-3 text-lg">Preparing your data...</p>
  </div>
</div>

<script>
  window.addEventListener('load', () => {
    const overlay = document.getElementById('loading-overlay');
    if (overlay) {
      overlay.style.opacity = '0';
      setTimeout(() => { overlay.style.display = 'none'; }, 700);
    }
  });
</script>