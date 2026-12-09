{{-- Indikator proses. Perilakunya di resources/js/loading.js. Tanpa spinner dan tanpa bayangan (DESIGN.md). --}}
<div class="simutu-busy-indicator" role="status" aria-live="polite">
    <span class="simutu-track"></span>
    <span class="simutu-busy-pill" id="simutu-busy-label">Memproses...</span>
</div>

<div class="simutu-logout-overlay" role="alertdialog" aria-live="assertive" aria-label="Sedang keluar">
    <p class="simutu-logout-title">Sedang keluar...</p>
    <span class="simutu-track simutu-logout-track"></span>
    <p class="simutu-logout-note">Mohon tunggu, jangan tutup halaman ini.</p>
</div>

<style>
    /* Bilah pindah halaman bawaan Livewire dibuat sewarna brand. */
    #nprogress .bar { background: #F3900F !important; height: 3px !important; }

    .simutu-busy-indicator, .simutu-logout-overlay { visibility: hidden; position: fixed; }

    .simutu-busy-indicator { inset: 0 0 auto 0; z-index: 10000; pointer-events: none; }
    .simutu-busy .simutu-busy-indicator { visibility: visible; }
    .simutu-busy-indicator > .simutu-track { display: block; height: 3px; }
    .simutu-busy-pill {
        position: absolute; top: .625rem; left: 50%; transform: translateX(-50%);
        white-space: nowrap; border: 1px solid #fcd34d; border-radius: 9999px;
        background: #fffbeb; color: #78350f; font-size: .8125rem; font-weight: 600; padding: .25rem .875rem;
    }

    .simutu-logout-overlay {
        inset: 0; z-index: 10001; display: flex; flex-direction: column;
        align-items: center; justify-content: center; gap: .875rem; padding: 1.5rem;
        background: #fff; text-align: center;
    }
    .simutu-logging-out .simutu-logout-overlay { visibility: visible; }
    .simutu-logout-title { font-size: 1.125rem; font-weight: 700; color: #111827; }
    .simutu-logout-note { font-size: .875rem; color: #4b5563; }
    .simutu-logout-track { display: block; width: min(16rem, 80vw); height: 6px; border-radius: 9999px; }

    .simutu-track { position: relative; overflow: hidden; background: #fde7c3; }
    .simutu-track::after {
        content: ''; position: absolute; inset: 0 auto 0 0; width: 40%; background: #F3900F;
        animation: simutu-slide 1.1s ease-in-out infinite;
    }
    @keyframes simutu-slide { from { transform: translateX(-100%); } to { transform: translateX(250%); } }
    @media (prefers-reduced-motion: reduce) {
        .simutu-track::after { animation: none; width: 100%; }
    }
</style>
