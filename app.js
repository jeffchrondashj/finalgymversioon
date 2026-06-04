
// App.js - Super Red Metallic Fitness Gym PWA

// 1. Register service worker
if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('/sw.js', { scope: '/' })
      .then(reg => console.log('SRM Fitness SW registered → scope:', reg.scope))
      .catch(err => console.error('SW failed:', err));
  });
}

// 2. Install prompt handling
let deferredPrompt = null;

window.addEventListener('beforeinstallprompt', e => {
  e.preventDefault();
  deferredPrompt = e;
  const btn = document.getElementById('install-button');
  if (btn) {
    btn.style.display = 'inline-block';
    btn.disabled = false;
  }
});

document.addEventListener('click', async e => {
  if (e.target.id !== 'install-button' || !deferredPrompt) return;

  deferredPrompt.prompt();
  const { outcome } = await deferredPrompt.userChoice;

  console.log('Install outcome:', outcome);
  deferredPrompt = null;

  const btn = document.getElementById('install-button');
  if (btn) {
    btn.disabled = true;
    btn.textContent = outcome === 'accepted' ? 'Installed – Train Hard!' : 'Install App';
  }
});

window.addEventListener('appinstalled', () => {
  console.log('SRM Fitness PWA installed');
  const msg = document.getElementById('installed-message');
  if (msg) msg.style.display = 'block';
});

// 3. Detect standalone mode (for redirect in install.html if needed)
function isInstalledMode() {
  return (
    window.matchMedia('(display-mode: standalone)').matches ||
    window.navigator.standalone === true ||
    window.matchMedia('(display-mode: fullscreen)').matches
  );
}

if (isInstalledMode() && window.location.pathname.includes('install.html')) {
  window.location.replace('/index.php');
}