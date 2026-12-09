// Indikator proses: logout, aksi Livewire yang lama, dan pindah halaman (mode SPA).
// Tampilannya ada di resources/views/components/loading-indicator.blade.php.

const DELAY_MS = 300;
// Batas cadangan untuk keadaan yang tidak memberi tanda apa pun (mis. tombol Stop di browser).
const NAVIGATE_TIMEOUT_MS = 30000;
const LOGOUT_TIMEOUT_MS = 10000;
const root = document.documentElement;
const pending = new Set();
let navigating = false;
let timer = null;
let navigateTimer = null;
let logoutTimer = null;

const render = () => {
    const busy = navigating || pending.size > 0;

    if (!busy) {
        clearTimeout(timer);
        timer = null;
        root.classList.remove('simutu-busy');
        return;
    }

    const label = document.getElementById('simutu-busy-label');
    if (label) label.textContent = navigating ? 'Membuka halaman...' : 'Memproses...';

    if (timer === null) {
        timer = setTimeout(() => root.classList.add('simutu-busy'), DELAY_MS);
    }
};

// Polling latar belakang tidak boleh memunculkan indikator.
const isPollOnly = (message) =>
    Array.from(message.actions).every((action) => action.metadata?.type === 'poll');

document.addEventListener('livewire:init', () => {
    window.Livewire.interceptMessage(({ message, onSend, onFinish }) => {
        onSend(() => {
            if (isPollOnly(message)) return;
            pending.add(message);
            render();
        });
        onFinish(() => {
            pending.delete(message);
            render();
        });
    });
});

const endNavigation = () => {
    clearTimeout(navigateTimer);
    navigating = false;
    render();
};

document.addEventListener('livewire:navigate', (event) => {
    queueMicrotask(() => {
        if (event.defaultPrevented) return;
        navigating = true;
        clearTimeout(navigateTimer);
        navigateTimer = setTimeout(endNavigation, NAVIGATE_TIMEOUT_MS);
        render();
    });
});

// <html> bisa diganti atributnya saat navigasi, jadi endNavigation juga menerapkan ulang keadaan terakhir.
document.addEventListener('livewire:navigated', endNavigation);

// Livewire tidak mengirim event saat pengambilan halaman gagal, hanya melempar ulang errornya.
window.addEventListener('unhandledrejection', () => {
    if (navigating) endNavigation();
});

// Peringatan "belum disimpan" Filament memakai dialog bawaan peramban (beforeunload). Dialog itu
// tidak memberi tahu pilihan pengguna: bila Batal, tidak ada event apa pun dan layar "Sedang keluar"
// akan macet. Karena itu saat logout kita bertanya sendiri sebelum layar ditutup, lalu meredam
// dialog bawaan untuk satu event beforeunload milik logout itu saja.
//
// Meredam TIDAK memakai stopImmediatePropagation: semua pendengar lain tetap berjalan (mis. simpan
// draf Input Harian saat halaman benar-benar ditinggalkan). Yang dibuang hanya efek preventDefault
// dan returnValue pada event itu, lewat properti milik event itu sendiri.
// Pendengar ini harus didaftarkan saat modul dimuat, lebih awal dari milik Filament, supaya sudah
// terpasang sebelum pendengar lain menyentuh event.
let silenceNextUnload = false;
window.addEventListener('beforeunload', (event) => {
    if (!silenceNextUnload) return;
    silenceNextUnload = false;
    event.preventDefault = () => {};
    Object.defineProperty(event, 'returnValue', { configurable: true, get: () => '', set: () => {} });
});

const hideLogout = () => {
    silenceNextUnload = false;
    clearTimeout(logoutTimer);
    root.classList.remove('simutu-logging-out');
};

// Syarat yang sama dengan peringatan Filament (resources/js/unsaved-changes-alert.js), tetapi hanya
// MEMBACA data komponen Livewire: tidak ada event yang ditembakkan, jadi tidak ada pendengar lain
// yang ikut jalan dan tidak ada efek samping.
const componentHasUnsavedChanges = (component) => {
    const data = component.ephemeral ?? {};

    if ((component.$wire.$get('mountedActions')?.length ?? 0) > 0) return true;

    // savedDataHash hanya ada bila halaman itu memang memakai peringatan Filament.
    if (typeof data.savedDataHash !== 'string' || typeof window.jsMd5 !== 'function') return false;
    if (component.$wire.__instance?.effects?.redirect) return false;

    const hash = window.jsMd5(JSON.stringify(component.$wire.$get('data')).replaceAll('\\', ''));

    return hash !== data.savedDataHash;
};

const hasUnsavedChanges = () => {
    try {
        return window.Livewire?.all().some(componentHasUnsavedChanges) ?? false;
    } catch (error) {
        // Tidak bisa memastikan: biarkan dialog bawaan peramban yang bekerja (tanpa meredamnya).
        return false;
    }
};

// Logout adalah POST biasa lalu redirect ke portal SDM: tanpa ini layar tampak diam.
// Form dengan data-simutu-force-logout (logout karena sesi habis) tidak ditanya: sesi sudah mati,
// isian memang tidak bisa disimpan lagi.
window.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement)) return;

    const path = new URL(form.getAttribute('action') ?? '', window.location.href).pathname;
    if (!path.endsWith('/logout')) return;

    const forced = form.dataset.simutuForceLogout === '1';
    const dirty = hasUnsavedChanges();

    if (dirty && !forced && !window.confirm('Ada perubahan yang belum disimpan. Tetap keluar?')) {
        event.preventDefault();
        return;
    }

    // Sudah ditanya (atau dipaksa): jangan biarkan dialog bawaan menanyakan lagi.
    silenceNextUnload = dirty;

    root.classList.add('simutu-logging-out');
    clearTimeout(logoutTimer);
    logoutTimer = setTimeout(hideLogout, LOGOUT_TIMEOUT_MS);
});

// Tombol "kembali" memulihkan halaman dari cache: jangan biarkan layar tertutup.
window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    hideLogout();
    endNavigation();
});
