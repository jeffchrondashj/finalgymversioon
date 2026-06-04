<!-- SCRIPTS -->
<script src="https://cdn.jsdelivr.net/npm/swiper@10/swiper-bundle.min.js"></script>
<script>
// Lockout countdown
const lockoutTimerEl = document.getElementById('lockout-timer');
if (lockoutTimerEl) {
    const endTime = <?= json_encode($rate['lockout_until'] ?? 0) ?> * 1000;
    function update() {
        const left = endTime - Date.now();
        if (left <= 0) {
            lockoutTimerEl.textContent = "You may try again now.";
            setTimeout(() => location.reload(), 2000);
        } else {
            const m = Math.floor(left / 60000);
            const s = Math.floor((left % 60000) / 1000);
            lockoutTimerEl.textContent = `${m}m ${s.toString().padStart(2,'0')}s`;
            setTimeout(update, 1000);
        }
    }
    if (endTime > Date.now()) update();
}

// Mobile menu
const navToggle    = document.getElementById('nav-toggle');
const mobileMenu   = document.getElementById('mobile-menu');
const closeMenuBtn = document.getElementById('close-menu');
const overlay      = document.getElementById('menu-overlay');

function closeMenu() {
    mobileMenu?.classList.add('-translate-x-full');
    overlay?.classList.add('hidden');
}

navToggle?.addEventListener('click', () => {
    mobileMenu?.classList.remove('-translate-x-full');
    overlay?.classList.remove('hidden');
});
closeMenuBtn?.addEventListener('click', closeMenu);
overlay?.addEventListener('click', closeMenu);

document.querySelectorAll('#mobile-menu a').forEach(a => {
    a.addEventListener('click', () => setTimeout(closeMenu, 100));
});

document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && !mobileMenu?.classList.contains('-translate-x-full')) closeMenu();
});

// ────────────────────────────────────────────────
// CONTACT FORM VALIDATION + reCAPTCHA
// ────────────────────────────────────────────────
const form = document.getElementById('contactForm');
if (form) {
    const inputs = {
        name:    form.querySelector('#name'),
        email:   form.querySelector('#email'),
        subject: form.querySelector('#subject'),
        message: form.querySelector('#message')
    };

    const errorEls = {
        name:    form.querySelector('.name-error'),
        email:   form.querySelector('.email-error'),
        subject: form.querySelector('.subject-error'),
        message: form.querySelector('.message-error')
    };

    const validators = {
        name:    v => v.trim().length >= 2,
        email:   v => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v),
        subject: v => v.trim().length >= 3,
        message: v => v.trim().length >= 10
    };

    function validate(field, errorEl, validator) {
        const val = field.value.trim();
        const valid = validator(val);
        if (!valid) {
            errorEl.classList.remove('hidden');
            field.classList.add('border-red-500');
            field.classList.remove('border-gray-700');
        } else {
            errorEl.classList.add('hidden');
            field.classList.remove('border-red-500');
            field.classList.add('border-gray-700');
        }
        return valid;
    }

    // Real-time validation
    Object.keys(inputs).forEach(key => {
        const field = inputs[key];
        const err   = errorEls[key];
        const val   = validators[key];

        field.addEventListener('input', () => validate(field, err, val));
        field.addEventListener('blur',   () => validate(field, err, val));
    });

    // reCAPTCHA token
    let tokenRequested = false;
    function getToken(callback) {
        grecaptcha.ready(() => {
            grecaptcha.execute('<?= htmlspecialchars($recaptcha_site_key) ?>', {action: 'contact_form'})
                .then(token => {
                    document.getElementById('recaptcha_token').value = token;
                    callback();
                })
                .catch(() => alert('Verification failed. Please try again.'));
        });
    }

    form.addEventListener('focusin', () => {
        if (!tokenRequested) {
            tokenRequested = true;
            getToken(() => {});
        }
    }, { once: true });

    form.addEventListener('submit', e => {
        let valid = true;
        Object.keys(validators).forEach(k => {
            if (!validate(inputs[k], errorEls[k], validators[k])) valid = false;
        });

        if (!valid) {
            e.preventDefault();
            return;
        }

        const tokenField = document.getElementById('recaptcha_token');
        if (!tokenField.value) {
            e.preventDefault();
            const btn = document.getElementById('submitBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Verifying...';
            getToken(() => form.submit());
        }
    });
}

// Hero carousel auto-slide
const heroSlides = document.querySelectorAll('[data-carousel-item]');
const heroDots   = document.querySelectorAll('[data-slide]');
let current = 0;
const total = heroSlides.length;

function showSlide(idx) {
    heroSlides.forEach((s, i) => {
        s.classList.toggle('opacity-100', i === idx);
        s.classList.toggle('opacity-0',   i !== idx);
        s.classList.toggle('z-10',        i === idx);
        s.classList.toggle('z-0',         i !== idx);
    });
    heroDots.forEach((d, i) => {
        d.classList.toggle('bg-yellow-400', i === idx);
        d.classList.toggle('bg-white/50',   i !== idx);
        d.classList.toggle('scale-125',     i === idx);
    });
    current = idx;
}

document.getElementById('prevSlide')?.addEventListener('click', () => showSlide((current - 1 + total) % total));
document.getElementById('nextSlide')?.addEventListener('click', () => showSlide((current + 1) % total));
heroDots.forEach((d, i) => d.addEventListener('click', () => showSlide(i)));

let auto = setInterval(() => showSlide((current + 1) % total), 6000);
document.getElementById('heroCarousel')?.addEventListener('mouseenter', () => clearInterval(auto));
document.getElementById('heroCarousel')?.addEventListener('mouseleave', () => {
    auto = setInterval(() => showSlide((current + 1) % total), 6000);
});

// Swiper
if (document.querySelector('.swiperWhyUs')) {
    new Swiper('.swiperWhyUs', {
        slidesPerView: 1,
        spaceBetween: 24,
        loop: true,
        pagination: { el: '.swiper-pagination', clickable: true },
        breakpoints: { 640: { slidesPerView: 2 }, 1024: { slidesPerView: 3 } }
    });
}

if (document.querySelector('.swiperTestimonials')) {
    new Swiper('.swiperTestimonials', {
        slidesPerView: 1,
        spaceBetween: 24,
        loop: true,
        autoplay: { delay: 5000, disableOnInteraction: false },
        pagination: { el: '.swiper-pagination', clickable: true },
        navigation: { nextEl: '.swiper-button-next', prevEl: '.swiper-button-prev' },
        breakpoints: { 768: { slidesPerView: 2 }, 1024: { slidesPerView: 3 } }
    });
}

// PWA install
let deferredPrompt = null;
const installBtn = document.getElementById('installBtn');
const installBtnMobile = document.getElementById('installBtnMobile');

window.addEventListener('beforeinstallprompt', e => {
  //  e.preventDefault();
    deferredPrompt = e;
    installBtn?.classList.remove('hidden');
    installBtnMobile?.classList.remove('hidden');
});

function installApp() {
    if (!deferredPrompt) return;
    deferredPrompt.prompt();
    deferredPrompt.userChoice.then(() => {
        deferredPrompt = null;
        installBtn?.classList.add('hidden');
        installBtnMobile?.classList.add('hidden');
    });
}

installBtn?.addEventListener('click', installApp);
installBtnMobile?.addEventListener('click', installApp);

window.addEventListener('appinstalled', () => {
    installBtn?.classList.add('hidden');
    installBtnMobile?.classList.add('hidden');
    deferredPrompt = null;
});
</script>