// assets/js/index.js

// ────────────────────────────────────────────────
// LOCKOUT COUNTDOWN (if user is rate-limited)
// ────────────────────────────────────────────────
const lockoutTimerEl = document.getElementById('lockout-timer');
if (lockoutTimerEl) {
    const endTime = Number(lockoutTimerEl.dataset.endTime || 0) * 1000; // better to use data attribute in future
    // Fallback: if you still pass it via inline JSON:
    // const endTime = <?= json_encode($rate['lockout_until'] ?? 0) ?> * 1000;

    function updateTimer() {
        const left = endTime - Date.now();
        if (left <= 0) {
            lockoutTimerEl.textContent = "You may try again now.";
            setTimeout(() => location.reload(), 1800);
            return;
        }

        const m = Math.floor(left / 60000);
        const s = Math.floor((left % 60000) / 1000);
        lockoutTimerEl.textContent = `${m}m ${s.toString().padStart(2, '0')}s`;
        setTimeout(updateTimer, 980);
    }

    if (endTime > Date.now()) {
        updateTimer();
    }
}

// ────────────────────────────────────────────────
// MOBILE MENU TOGGLE
// ────────────────────────────────────────────────
const navToggle     = document.getElementById('nav-toggle');
const mobileMenu    = document.getElementById('mobile-menu');
const closeMenuBtn  = document.getElementById('close-menu');
const menuOverlay   = document.getElementById('menu-overlay');

function closeMobileMenu() {
    mobileMenu?.classList.add('-translate-x-full');
    menuOverlay?.classList.add('hidden');
}

navToggle?.addEventListener('click', () => {
    mobileMenu?.classList.remove('-translate-x-full');
    menuOverlay?.classList.remove('hidden');
});

closeMenuBtn?.addEventListener('click', closeMobileMenu);
menuOverlay?.addEventListener('click', closeMobileMenu);

// Close menu when clicking any link
document.querySelectorAll('#mobile-menu a').forEach(link => {
    link.addEventListener('click', () => {
        setTimeout(closeMobileMenu, 80);
    });
});

// Close with Escape key
document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && !mobileMenu?.classList.contains('-translate-x-full')) {
        closeMobileMenu();
    }
});

// ────────────────────────────────────────────────
// HERO CAROUSEL (vanilla JS version)
// ────────────────────────────────────────────────
const heroSection = document.getElementById('heroCarousel');
if (heroSection) {
    const slides = document.querySelectorAll('[data-carousel-item]');
    const dots   = document.querySelectorAll('[data-slide]');
    const prev   = document.getElementById('prevSlide');
    const next   = document.getElementById('nextSlide');

    let currentSlide = 0;
    const totalSlides = slides.length;

    function showSlide(index) {
        slides.forEach((slide, i) => {
            slide.classList.toggle('opacity-100', i === index);
            slide.classList.toggle('opacity-0',   i !== index);
            slide.classList.toggle('z-10',        i === index);
            slide.classList.toggle('z-0',         i !== index);
        });

        dots.forEach((dot, i) => {
            dot.classList.toggle('bg-yellow-400', i === index);
            dot.classList.toggle('bg-white/50',   i !== index);
            dot.classList.toggle('scale-125',     i === index);
        });

        currentSlide = index;
    }

    prev?.addEventListener('click', () => {
        showSlide((currentSlide - 1 + totalSlides) % totalSlides);
    });

    next?.addEventListener('click', () => {
        showSlide((currentSlide + 1) % totalSlides);
    });

    dots.forEach((dot, i) => {
        dot.addEventListener('click', () => showSlide(i));
    });

    // Auto-advance
    let autoInterval = setInterval(() => {
        showSlide((currentSlide + 1) % totalSlides);
    }, 6000);

    heroSection.addEventListener('mouseenter', () => clearInterval(autoInterval));
    heroSection.addEventListener('mouseleave', () => {
        autoInterval = setInterval(() => {
            showSlide((currentSlide + 1) % totalSlides);
        }, 6000);
    });
}

// ────────────────────────────────────────────────
// CONTACT FORM VALIDATION + reCAPTCHA v3
// ────────────────────────────────────────────────
const contactForm = document.getElementById('contactForm');
if (contactForm) {
    const fields = {
        name:    { el: document.getElementById('name'),    validator: v => v.trim().length >= 2,    error: '.name-error'    },
        email:   { el: document.getElementById('email'),   validator: v => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v), error: '.email-error'   },
        subject: { el: document.getElementById('subject'), validator: v => v.trim().length >= 3,    error: '.subject-error' },
        message: { el: document.getElementById('message'), validator: v => v.trim().length >= 10,   error: '.message-error' }
    };

    function validateField(key) {
        const { el, validator, error } = fields[key];
        const value = el.value.trim();
        const isValid = validator(value);
        const errorEl = contactForm.querySelector(error);

        if (!isValid) {
            errorEl.classList.remove('hidden');
            el.classList.add('border-red-500');
            el.classList.remove('border-gray-700');
        } else {
            errorEl.classList.add('hidden');
            el.classList.remove('border-red-500');
            el.classList.add('border-gray-700');
        }
        return isValid;
    }

    // Real-time validation
    Object.keys(fields).forEach(key => {
        const { el } = fields[key];
        el.addEventListener('input', () => validateField(key));
        el.addEventListener('blur',  () => validateField(key));
    });

    // Lazy reCAPTCHA token loading
    let tokenRequested = false;
    const recaptchaTokenField = document.getElementById('recaptcha_token');

    function getRecaptchaToken(callback) {
        grecaptcha.ready(() => {
            grecaptcha.execute('<?= htmlspecialchars($recaptcha_site_key) ?>', { action: 'contact_form' })
                .then(token => {
                    recaptchaTokenField.value = token;
                    callback?.();
                })
                .catch(err => {
                    console.error('reCAPTCHA error:', err);
                    alert('Verification failed. Please try again.');
                });
        });
    }

    // Start loading token on first focus
    contactForm.addEventListener('focusin', () => {
        if (!tokenRequested) {
            tokenRequested = true;
            getRecaptchaToken();
        }
    }, { once: true });

    // Form submission
    contactForm.addEventListener('submit', e => {
        let isFormValid = true;
        Object.keys(fields).forEach(key => {
            if (!validateField(key)) isFormValid = false;
        });

        if (!isFormValid) {
            e.preventDefault();
            return;
        }

        // Ensure we have a token before submit
        if (!recaptchaTokenField.value) {
            e.preventDefault();
            const submitBtn = document.getElementById('submitBtn');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Verifying...';

            getRecaptchaToken(() => contactForm.submit());
        }
    });
}

// ────────────────────────────────────────────────
// SWIPER INITIALIZATION
// ────────────────────────────────────────────────
if (typeof Swiper !== 'undefined') {
    // Why Choose Us
    const whyUsSwiper = document.querySelector('.swiperWhyUs');
    if (whyUsSwiper) {
        new Swiper(whyUsSwiper, {
            slidesPerView: 1,
            spaceBetween: 24,
            loop: true,
            pagination: {
                el: '.swiper-pagination',
                clickable: true,
            },
            breakpoints: {
                640:  { slidesPerView: 2 },
                1024: { slidesPerView: 3 }
            }
        });
    }

    // Testimonials
    const testimonialsSwiper = document.querySelector('.swiperTestimonials');
    if (testimonialsSwiper) {
        new Swiper(testimonialsSwiper, {
            slidesPerView: 1,
            spaceBetween: 24,
            loop: true,
            autoplay: {
                delay: 5000,
                disableOnInteraction: false,
            },
            pagination: {
                el: '.swiper-pagination',
                clickable: true,
            },
            navigation: {
                nextEl: '.swiper-button-next',
                prevEl: '.swiper-button-prev',
            },
            breakpoints: {
                768:  { slidesPerView: 2 },
                1024: { slidesPerView: 3 }
            }
        });
    }
}

// ────────────────────────────────────────────────
// PWA INSTALL PROMPT
// ────────────────────────────────────────────────
let deferredInstallPrompt = null;
const installButtonDesktop = document.getElementById('installBtn');
const installButtonMobile  = document.getElementById('installBtnMobile');

window.addEventListener('beforeinstallprompt', e => {
    e.preventDefault();
    deferredInstallPrompt = e;
    installButtonDesktop?.classList.remove('hidden');
    installButtonMobile?.classList.remove('hidden');
});

function triggerInstall() {
    if (!deferredInstallPrompt) return;
    deferredInstallPrompt.prompt();
    deferredInstallPrompt.userChoice.then(() => {
        deferredInstallPrompt = null;
        installButtonDesktop?.classList.add('hidden');
        installButtonMobile?.classList.add('hidden');
    });
}

installButtonDesktop?.addEventListener('click', triggerInstall);
installButtonMobile?.addEventListener('click', triggerInstall);

window.addEventListener('appinstalled', () => {
    installButtonDesktop?.classList.add('hidden');
    installButtonMobile?.classList.add('hidden');
    deferredInstallPrompt = null;
});