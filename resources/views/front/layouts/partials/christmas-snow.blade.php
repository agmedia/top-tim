<style>
    #christmas-snow {
        position: fixed;
        inset: 0;
        overflow: hidden;
        pointer-events: none;
        user-select: none;
        z-index: 9999;
    }

    #christmas-snow span {
        position: absolute;
        top: -1.5em;
        line-height: 1;
        color: #fff;
        text-shadow: 0 1px 2px rgb(0 0 0 / 25%);
        animation: christmas-snowfall linear infinite;
    }

    @keyframes christmas-snowfall {
        to { transform: translate3d(var(--drift), 110vh, 0) rotate(360deg); }
    }

    @media print, (prefers-reduced-motion: reduce) {
        #christmas-snow { display: none; }
    }
</style>
<div id="christmas-snow" aria-hidden="true"></div>
<script>
    (() => {
        const snow = document.getElementById('christmas-snow');
        const motionPreference = window.matchMedia('(prefers-reduced-motion: reduce)');
        const random = (min, max) => min + Math.random() * (max - min);

        function renderSnow() {
            snow.replaceChildren();
            if (motionPreference.matches) return;

            const count = window.matchMedia('(max-width: 767px)').matches ? 24 : 80;
            const flakes = document.createDocumentFragment();
            for (let i = 0; i < count; i++) {
                const flake = document.createElement('span');
                const duration = random(6, 16);
                flake.textContent = '❄';
                flake.style.left = random(0, 100) + '%';
                flake.style.fontSize = random(8, 22) + 'px';
                flake.style.opacity = random(0.3, 0.9);
                flake.style.animationDuration = duration + 's';
                flake.style.animationDelay = -random(0, duration) + 's';
                flake.style.setProperty('--drift', random(-20, 20) + 'vw');
                flakes.appendChild(flake);
            }
            snow.appendChild(flakes);
        }

        renderSnow();
        motionPreference.addEventListener('change', renderSnow);
    })();
</script>
