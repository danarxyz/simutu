@props([])

{{--
    Validation stamp: stempel "✓ VALID / DIVERIFIKASI" yang muncul saat periode
    telah disetujui. Dipakai di Input Harian (callout action) dan Riwayat Harian
    (banner header). Markup dipusatkan di sini agar dekorasi (rotasi, double
    border, shadow berwarna) konsisten dan tidak menyimpang antar halaman.
    Lihat DESIGN.md §5 "Validation State Tiers".
--}}

<div class="-rotate-6 select-none pointer-events-none
            border-[3px] border-double border-emerald-600 dark:border-emerald-500
            rounded-md px-3 py-1.5 opacity-80
            bg-white/70 dark:bg-gray-900/70
            shadow-sm shadow-emerald-200 dark:shadow-emerald-900/30">
    <p class="text-[11px] font-black uppercase tracking-[0.18em] text-emerald-700 dark:text-emerald-400 leading-none">
        ✓ VALID
    </p>
    <p class="text-[9px] text-emerald-500 dark:text-emerald-500 text-center mt-0.5 font-medium leading-none">
        DIVERIFIKASI
    </p>
</div>
