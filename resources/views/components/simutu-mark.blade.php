{{--
    Simbol SIMUTU "Lewat Target". Sumber kebenarannya
    resources/brand/svg/simutu-simbol-rapat.svg — kalau yang di sana berubah,
    salin lagi ke sini.

    viewBox sengaja dirapatkan ke isi gambar (30 40 196 176), bukan kanvas
    256x256 yang masih punya margin 40 di tiap sisi. Dengan kanvas penuh,
    class h-7 menghasilkan mark setinggi 19px, bukan 28px, dan panduan merek
    sendiri melarang simbol utama di bawah 24px.

    Default aria-hidden: di sidebar dan halaman login, tulisan "SIMUTU" selalu
    ada tepat di sebelahnya, jadi simbol ini hiasan dan tidak perlu diumumkan
    dua kali oleh pembaca layar.

    class sengaja dideklarasikan sebagai prop, bukan ikut $attributes->merge().
    merge() MENAMBAH kelas, bukan mengganti, sehingga <x-simutu-mark class="h-16">
    menghasilkan class="h-7 w-auto h-16 w-auto" dan yang menang ditentukan urutan
    CSS Tailwind, bukan markup. Sebagai prop, nilai yang dikirim menggantikan
    default dan ukurannya jadi pasti.
--}}
@props(['class' => 'h-7 w-auto'])

<svg class="{{ $class }}" {{ $attributes->merge(['aria-hidden' => 'true']) }}
    viewBox="30 40 196 176" fill="none" xmlns="http://www.w3.org/2000/svg">
    <rect x="46" y="144" width="40" height="72" rx="10" fill="#F3900F" />
    <rect x="108" y="76" width="40" height="140" rx="10" fill="#F3900F" />
    <rect x="170" y="40" width="40" height="176" rx="10" fill="#F3900F" />
    <path d="M40 112H216" stroke="#F15F11" stroke-width="20" stroke-linecap="round" />
</svg>
