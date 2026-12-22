document.addEventListener('DOMContentLoaded', () => {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // 1. Preloader Curtain
    const preloader = document.getElementById('ra-preloader');
    if (preloader) {
        const dismiss = () => preloader.classList.add('is-done');
        window.requestAnimationFrame(() => setTimeout(dismiss, prefersReducedMotion ? 0 : 280));
    }

    // 2. Sticky Navbar Scroll Depth
    const navbar = document.querySelector('.ra-navbar');
    if (navbar) {
        const onScroll = () => navbar.classList.toggle('is-scrolled', window.scrollY > 24);
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
    }

    // 3. Radial Spotlight & Subtle 3D Tilt on Glass Cards
    document.querySelectorAll('.ra-glass-card').forEach((card) => {
        card.addEventListener('pointermove', (e) => {
            const rect = card.getBoundingClientRect();
            const x = ((e.clientX - rect.left) / rect.width) * 100;
            const y = ((e.clientY - rect.top) / rect.height) * 100;
            card.style.setProperty('--mx', `${x}%`);
            card.style.setProperty('--my', `${y}%`);

            if (!prefersReducedMotion && card.hasAttribute('data-tilt')) {
                const rx = ((e.clientY - rect.top) / rect.height - 0.5) * -5;
                const ry = ((e.clientX - rect.left) / rect.width - 0.5) * 5;
                card.style.transform = `perspective(900px) rotateX(${rx.toFixed(2)}deg) rotateY(${ry.toFixed(2)}deg) translateY(-3px)`;
            }
        });
        card.addEventListener('pointerleave', () => {
            if (card.hasAttribute('data-tilt')) {
                card.style.transform = '';
            }
        });
    });

    // 4. Magnetic CTA Buttons
    if (!prefersReducedMotion) {
        document.querySelectorAll('[data-magnetic]').forEach((btn) => {
            btn.addEventListener('pointermove', (e) => {
                const rect = btn.getBoundingClientRect();
                const dx = (e.clientX - (rect.left + rect.width / 2)) * 0.18;
                const dy = (e.clientY - (rect.top + rect.height / 2)) * 0.18;
                btn.style.transform = `translate(${dx.toFixed(1)}px, ${dy.toFixed(1)}px)`;
            });
            btn.addEventListener('pointerleave', () => {
                btn.style.transform = '';
            });
        });
    }

    // 5. Animated Numeric Counters
    const animateCounter = (el) => {
        const raw = el.getAttribute('data-counter') || '0';
        const target = parseFloat(raw.replace(/[^0-9.-]/g, '')) || 0;
        const prefix = el.getAttribute('data-prefix') || '';
        const suffix = el.getAttribute('data-suffix') || '';
        const decimals = parseInt(el.getAttribute('data-decimals') || '0', 10);

        if (prefersReducedMotion || target === 0) {
            el.textContent = `${prefix}${target.toLocaleString('en-IN', { minimumFractionDigits: decimals, maximumFractionDigits: decimals })}${suffix}`;
            return;
        }

        const duration = 900;
        const startTime = performance.now();
        const step = (now) => {
            const p = Math.min(1, (now - startTime) / duration);
            const eased = 1 - Math.pow(1 - p, 3);
            const val = target * eased;
            el.textContent = `${prefix}${val.toLocaleString('en-IN', { minimumFractionDigits: decimals, maximumFractionDigits: decimals })}${suffix}`;
            if (p < 1) requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
    };

    const counters = document.querySelectorAll('[data-counter]');
    if (counters.length > 0 && 'IntersectionObserver' in window) {
        const io = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    animateCounter(entry.target);
                    io.unobserve(entry.target);
                }
            });
        }, { threshold: 0.2 });
        counters.forEach((c) => io.observe(c));
    } else {
        counters.forEach(animateCounter);
    }

    // 6. GSAP ScrollTrigger & Hero Kinetic Typography
    if (typeof window.gsap !== 'undefined') {
        if (typeof window.ScrollTrigger !== 'undefined') {
            window.gsap.registerPlugin(window.ScrollTrigger);
        }

        if (!prefersReducedMotion) {
            document.querySelectorAll('[data-split-text]').forEach((el) => {
                const words = el.textContent.trim().split(/\s+/);
                el.innerHTML = words.map((w) => `<span class="d-inline-block overflow-hidden align-bottom me-2"><span class="ra-word d-inline-block">${w}</span></span>`).join('');
                window.gsap.from(el.querySelectorAll('.ra-word'), {
                    yPercent: 110,
                    opacity: 0,
                    duration: 0.75,
                    stagger: 0.045,
                    ease: 'power3.out',
                });
            });

            document.querySelectorAll('[data-reveal]').forEach((el, idx) => {
                window.gsap.from(el, {
                    y: 26,
                    opacity: 0,
                    duration: 0.65,
                    delay: Math.min(0.25, (idx % 4) * 0.06),
                    ease: 'power2.out',
                    scrollTrigger: typeof window.ScrollTrigger !== 'undefined' ? {
                        trigger: el,
                        start: 'top 88%',
                        once: true,
                    } : undefined,
                });
            });
        }
    }

    // 7. Three.js Interactive 3D Hero Canvas
    const canvas = document.getElementById('hero-webgl');
    if (canvas && typeof window.THREE !== 'undefined' && !prefersReducedMotion) {
        try {
            const THREE = window.THREE;
            const renderer = new THREE.WebGLRenderer({ canvas, alpha: true, antialias: true });
            renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));

            const scene = new THREE.Scene();
            const camera = new THREE.PerspectiveCamera(50, 1, 0.1, 100);
            camera.position.z = 6.5;

            const geo = new THREE.IcosahedronGeometry(1.75, 1);
            const wireMat = new THREE.MeshBasicMaterial({ color: 0x22d3ee, wireframe: true, transparent: true, opacity: 0.28 });
            const coreMesh = new THREE.Mesh(geo, wireMat);
            coreMesh.position.set(1.7, 0.1, 0);
            scene.add(coreMesh);

            const ringGeo = new THREE.TorusGeometry(2.35, 0.015, 12, 96);
            const ringMat = new THREE.MeshBasicMaterial({ color: 0x6366f1, transparent: true, opacity: 0.45 });
            const ringMesh = new THREE.Mesh(ringGeo, ringMat);
            ringMesh.position.set(1.7, 0.1, 0);
            ringMesh.rotation.x = 1.1;
            scene.add(ringMesh);

            const particleCount = 360;
            const pos = new Float32Array(particleCount * 3);
            for (let i = 0; i < particleCount * 3; i += 3) {
                pos[i] = (Math.random() - 0.5) * 14;
                pos[i + 1] = (Math.random() - 0.5) * 8;
                pos[i + 2] = (Math.random() - 0.5) * 6;
            }
            const pGeo = new THREE.BufferGeometry();
            pGeo.setAttribute('position', new THREE.BufferAttribute(pos, 3));
            const pMat = new THREE.PointsMaterial({ color: 0x38bdf8, size: 0.035, transparent: true, opacity: 0.65 });
            const stars = new THREE.Points(pGeo, pMat);
            scene.add(stars);

            const resize = () => {
                const w = canvas.parentElement ? canvas.parentElement.clientWidth : window.innerWidth;
                const h = canvas.parentElement ? canvas.parentElement.clientHeight : 600;
                renderer.setSize(w, h, false);
                camera.aspect = w / Math.max(1, h);
                camera.updateProjectionMatrix();
            };
            resize();
            window.addEventListener('resize', resize);

            let mouseX = 0;
            let mouseY = 0;
            window.addEventListener('pointermove', (e) => {
                mouseX = (e.clientX / window.innerWidth - 0.5) * 0.6;
                mouseY = (e.clientY / window.innerHeight - 0.5) * 0.6;
            }, { passive: true });

            let active = true;
            if ('IntersectionObserver' in window) {
                new IntersectionObserver(([entry]) => { active = entry.isIntersecting; }).observe(canvas);
            }

            const tick = () => {
                if (active) {
                    coreMesh.rotation.y += 0.0025;
                    coreMesh.rotation.x += 0.0012;
                    ringMesh.rotation.z -= 0.002;
                    stars.rotation.y += 0.0005;
                    camera.position.x += (mouseX - camera.position.x) * 0.04;
                    camera.position.y += (-mouseY - camera.position.y) * 0.04;
                    camera.lookAt(0, 0, 0);
                    renderer.render(scene, camera);
                }
                requestAnimationFrame(tick);
            };
            tick();
        } catch (_) {
            // Fallback cleanly if WebGL context unavailable.
        }
    }

    // 8. SaaS Dashboard Theme Switcher, Sidebar Toggle & Instant Table Filter
    const themeToggle = document.getElementById('raThemeToggle');
    const savedTheme = localStorage.getItem('ra_theme') || 'dark';
    if (document.body.classList.contains('ra-dashboard-body')) {
        document.documentElement.setAttribute('data-theme', savedTheme);
    }
    themeToggle?.addEventListener('click', () => {
        const next = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', next);
        localStorage.setItem('ra_theme', next);
    });

    const sidebar = document.getElementById('raSidebar');
    document.getElementById('raSidebarToggle')?.addEventListener('click', () => {
        sidebar?.classList.toggle('is-open');
    });

    document.querySelectorAll('[data-table-filter]').forEach((input) => {
        const tableSelector = input.getAttribute('data-table-filter');
        const table = document.querySelector(tableSelector);
        if (!table) return;
        input.addEventListener('input', () => {
            const term = input.value.trim().toLowerCase();
            table.querySelectorAll('tbody tr').forEach((row) => {
                row.style.display = row.textContent.toLowerCase().includes(term) ? '' : 'none';
            });
        });
    });
});
