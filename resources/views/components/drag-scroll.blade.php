{{--
    Drag-to-scroll (grab & geser) untuk konten yang overflow horizontal.
    Sasaran: tabel laporan/matriks lebar di panel admin & unit yang dioperasikan
    dengan mouse di desktop. Hanya aktif untuk pointer mouse — sentuhan (mobile)
    sudah punya scroll native sehingga tidak diganggu.

    Cara kerja:
      - pointerdown di dalam container scrollable-x → state "pending"
      - geser > THRESHOLD px → aktif drag, scroll mengikuti, klik berikutnya ditekan
      - klik tanpa geser → diteruskan normal (tombol/row tetap berfungsi)
      - input/select/textarea dikecualikan agar text selection & isian tetap jalan
--}}
<style>
    .simutu-dragscroll { cursor: grab; }
    .simutu-dragscroll.simutu-dragging { cursor: grabbing !important; user-select: none; }
    .simutu-dragscroll.simutu-dragging * { cursor: grabbing !important; }
    /* Petunjuk halus "ada konten di samping" — scroll-shadow.
       Hanya untuk tabel Filament (bg putih diketahui) agar gradien penutup pas. */
    .fi-ta-content.simutu-dragscroll {
        background:
            linear-gradient(to right, #fff 30%, rgba(255,255,255,0)) left center,
            linear-gradient(to left, #fff 30%, rgba(255,255,255,0)) right center,
            radial-gradient(farthest-side at 0 50%, rgba(0,0,0,.10), rgba(0,0,0,0)) left center,
            radial-gradient(farthest-side at 100% 50%, rgba(0,0,0,.10), rgba(0,0,0,0)) right center;
        background-repeat: no-repeat;
        background-size: 36px 100%, 36px 100%, 12px 100%, 12px 100%;
        background-attachment: local, local, scroll, scroll;
    }
</style>
<script>
(() => {
    if (window.__simutuDragScroll) return;
    window.__simutuDragScroll = true;

    const THRESHOLD = 6;          // px gerakan minimal sebelum dianggap drag
    const EXCLUDE = 'input, textarea, select, [contenteditable=""], [contenteditable="true"], .fi-input, .choices, .fi-dropdown-panel';

    let active = null;            // container yang sedang di-drag
    let pending = null;           // container kandidat (belum lewat threshold)
    let startX = 0, startScroll = 0, dragged = false;

    // Cari ancestor terdekat yang scrollable secara horizontal.
    const findScrollable = (el) => {
        for (let n = el; n && n !== document.body; n = n.parentElement) {
            if (n.scrollWidth - n.clientWidth > 2) {
                const ox = getComputedStyle(n).overflowX;
                if (ox === 'auto' || ox === 'scroll') return n;
            }
        }
        return null;
    };

    const onPointerDown = (e) => {
        if (e.pointerType !== 'mouse' || e.button !== 0) return;
        if (e.target.closest(EXCLUDE)) return;
        const sc = findScrollable(e.target);
        if (!sc) return;
        pending = sc;
        startX = e.clientX;
        startScroll = sc.scrollLeft;
        dragged = false;
    };

    const onPointerMove = (e) => {
        if (!pending) return;
        const dx = e.clientX - startX;
        if (!active) {
            if (Math.abs(dx) < THRESHOLD) return;
            active = pending;
            dragged = true;
            active.classList.add('simutu-dragging');
            try { active.setPointerCapture(e.pointerId); } catch (_) {}
        }
        active.scrollLeft = startScroll - dx;
        e.preventDefault();
    };

    const onPointerUp = () => {
        if (active) {
            active.classList.remove('simutu-dragging');
            // Tekan klik yang ter-trigger akibat drag (mis. klik row/tombol).
            if (dragged) {
                const kill = (ev) => { ev.stopPropagation(); ev.preventDefault(); };
                document.addEventListener('click', kill, { capture: true, once: true });
                setTimeout(() => document.removeEventListener('click', kill, true), 0);
            }
        }
        active = null;
        pending = null;
    };

    document.addEventListener('pointerdown', onPointerDown, true);
    document.addEventListener('pointermove', onPointerMove, true);
    document.addEventListener('pointerup', onPointerUp, true);
    document.addEventListener('pointercancel', onPointerUp, true);

    // Tandai container yang overflow → cursor grab + hint. Re-run saat konten berubah.
    const mark = () => {
        document.querySelectorAll('.fi-ta-content, [data-drag-scroll]').forEach((el) => {
            const overflow = el.scrollWidth - el.clientWidth > 2;
            el.classList.toggle('simutu-dragscroll', overflow);
        });
    };

    let raf = 0;
    const scheduleMark = () => { cancelAnimationFrame(raf); raf = requestAnimationFrame(mark); };

    document.addEventListener('DOMContentLoaded', scheduleMark);
    document.addEventListener('livewire:navigated', scheduleMark);
    document.addEventListener('livewire:update', scheduleMark);
    window.addEventListener('resize', scheduleMark);
    new MutationObserver(scheduleMark).observe(document.body, { childList: true, subtree: true });
    scheduleMark();
})();
</script>
