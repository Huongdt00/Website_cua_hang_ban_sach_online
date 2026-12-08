
(() => {
    "use strict";

    const canvas = document.getElementById("space-canvas");
    if (!canvas) return;

    const ctx = canvas.getContext("2d");
    if (!ctx) return;

    const reduceMotion = window.matchMedia(
        "(prefers-reduced-motion: reduce)"
    ).matches;

    const pointer = {
        x: 0,
        y: 0,
        targetX: 0,
        targetY: 0
    };

    let width = 0;
    let height = 0;
    let particles = [];
    let animationId = null;
    let lastFrame = 0;
    let dpr = 1;

    const colors = [
        [194, 160, 255],
        [137, 117, 255],
        [131, 232, 255],
        [237, 173, 255],
        [255, 255, 255]
    ];

    function random(min, max) {
        return Math.random() * (max - min) + min;
    }

    class Particle {
        constructor(initial = false) {
            this.reset(initial);
        }

        reset(initial = false) {
            this.x = random(0, width);
            this.y = initial ? random(0, height) : height + random(0, 40);

            this.radius = random(0.4, 1.8);
            this.speedY = random(0.08, 0.48);
            this.speedX = random(-0.12, 0.12);
            this.alpha = random(0.18, 0.8);
            this.twinkleSpeed = random(0.008, 0.025);
            this.phase = random(0, Math.PI * 2);
            this.parallax = random(0.15, 1);
            this.color = colors[Math.floor(random(0, colors.length))];

            this.isSparkle = Math.random() < 0.075;
            this.sparkleSize = random(2, 7);
        }

        update() {
            this.phase += this.twinkleSpeed;

            if (reduceMotion) return;

            this.y -= this.speedY;
            this.x += this.speedX;

            // Tạo cảm giác các hạt nằm ở nhiều lớp không gian.
            this.x += pointer.x * this.parallax * 0.0007;
            this.y += pointer.y * this.parallax * 0.0003;

            if (this.y < -10 || this.x < -15 || this.x > width + 15) {
                this.reset(false);
            }
        }

        draw() {
            const flicker = 0.55 + Math.sin(this.phase) * 0.45;
            const alpha = Math.max(0.04, this.alpha * flicker);
            const [r, g, b] = this.color;

            ctx.save();
            ctx.globalAlpha = alpha;
            ctx.fillStyle = `rgb(${r}, ${g}, ${b})`;
            ctx.shadowColor = `rgba(${r}, ${g}, ${b}, 0.8)`;
            ctx.shadowBlur = this.isSparkle ? 13 : 5;

            ctx.beginPath();
            ctx.arc(this.x, this.y, this.radius, 0, Math.PI * 2);
            ctx.fill();

            if (this.isSparkle) {
                const size = this.sparkleSize * flicker;

                ctx.strokeStyle = `rgba(${r}, ${g}, ${b}, ${alpha})`;
                ctx.lineWidth = 0.65;
                ctx.beginPath();
                ctx.moveTo(this.x - size, this.y);
                ctx.lineTo(this.x + size, this.y);
                ctx.moveTo(this.x, this.y - size);
                ctx.lineTo(this.x, this.y + size);
                ctx.stroke();
            }

            ctx.restore();
        }
    }

    function resizeCanvas() {
        dpr = Math.min(window.devicePixelRatio || 1, 1.75);

        width = window.innerWidth;
        height = window.innerHeight;

        canvas.width = Math.round(width * dpr);
        canvas.height = Math.round(height * dpr);
        canvas.style.width = `${width}px`;
        canvas.style.height = `${height}px`;

        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

        const area = width * height;
        const density = width < 650 ? 0.000105 : 0.00016;
        const particleCount = Math.max(
            55,
            Math.min(190, Math.round(area * density))
        );

        particles = Array.from(
            { length: particleCount },
            () => new Particle(true)
        );

        drawStaticFrame();
    }

    function drawStaticFrame() {
        ctx.clearRect(0, 0, width, height);
        particles.forEach(particle => particle.draw());
    }

    function animate(timestamp = 0) {
        animationId = null;

        // Giới hạn gần 30 FPS để giảm tải máy.
        if (timestamp - lastFrame < 32) {
            animationId = requestAnimationFrame(animate);
            return;
        }

        lastFrame = timestamp;
        ctx.clearRect(0, 0, width, height);

        for (const particle of particles) {
            particle.update();
            particle.draw();
        }

        animationId = requestAnimationFrame(animate);
    }

    function startAnimation() {
        if (animationId === null && !reduceMotion) {
            animationId = requestAnimationFrame(animate);
        }
    }

    function stopAnimation() {
        if (animationId !== null) {
            cancelAnimationFrame(animationId);
            animationId = null;
        }
    }

    // Theo dõi chuyển động chuột.
    window.addEventListener("pointermove", event => {
        pointer.targetX = event.clientX - width / 2;
        pointer.targetY = event.clientY - height / 2;
    }, { passive: true });

    // Làm chuyển động của nền mượt hơn.
    function smoothPointer() {
        pointer.x += (pointer.targetX - pointer.x) * 0.035;
        pointer.y += (pointer.targetY - pointer.y) * 0.035;

        if (!reduceMotion) {
            requestAnimationFrame(smoothPointer);
        }
    }

    // Hiệu ứng nghiêng khu vực sách 3D.
    const hero = document.getElementById("hero-universe");

    if (hero && !reduceMotion) {
        hero.addEventListener("pointermove", event => {
            const rect = hero.getBoundingClientRect();

            const x = (event.clientX - rect.left) / rect.width - 0.5;
            const y = (event.clientY - rect.top) / rect.height - 0.5;

            hero.style.transform =
                `perspective(900px) rotateY(${-7 + x * 13}deg) rotateX(${-y * 9}deg)`;
        });

        hero.addEventListener("pointerleave", () => {
            hero.style.transform =
                "perspective(900px) rotateY(-7deg) rotateX(0deg)";
        });
    }

    // Hiện các khu vực khi cuộn trang đến.
    const revealItems = document.querySelectorAll(".reveal");

    if ("IntersectionObserver" in window && !reduceMotion) {
        const observer = new IntersectionObserver(entries => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add("is-visible");
                    observer.unobserve(entry.target);
                }
            });
        }, {
            threshold: 0.08,
            rootMargin: "0px 0px -25px 0px"
        });

        revealItems.forEach(item => observer.observe(item));
    } else {
        revealItems.forEach(item => item.classList.add("is-visible"));
    }

    // Hiệu ứng nghiêng thẻ sách trên máy tính.
    const finePointer = window.matchMedia("(hover: hover) and (pointer: fine)").matches;

    if (finePointer && !reduceMotion) {
        document.querySelectorAll(".book-card").forEach(card => {
            card.addEventListener("pointermove", event => {
                const rect = card.getBoundingClientRect();

                const x = (event.clientX - rect.left) / rect.width;
                const y = (event.clientY - rect.top) / rect.height;

                const rotateY = (x - 0.5) * 7;
                const rotateX = (0.5 - y) * 7;

                card.style.transform =
                    `perspective(850px) rotateX(${rotateX}deg) rotateY(${rotateY}deg) translateY(-4px)`;
            });

            card.addEventListener("pointerleave", () => {
                card.style.transform = "";
            });
        });
    }

    // Giảm tải khi chuyển sang tab khác.
    document.addEventListener("visibilitychange", () => {
        if (document.hidden) {
            stopAnimation();
        } else {
            lastFrame = 0;
            startAnimation();
        }
    });

    window.addEventListener("resize", resizeCanvas, { passive: true });

    resizeCanvas();

    if (!reduceMotion) {
        smoothPointer();
        startAnimation();
    }

    // Dọn tài nguyên khi rời trang.
    window.addEventListener("pagehide", stopAnimation);
})();
