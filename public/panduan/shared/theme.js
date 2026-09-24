// Tema terang/gelap. Default mengikuti pengaturan perangkat; pilihan pembaca disimpan di browser ini.
(() => {
  const root = document.documentElement;
  const KEY = "simutu-panduan-tema";
  let saved = null;
  try { saved = localStorage.getItem(KEY); } catch (e) { /* penyimpanan diblokir: ikuti perangkat */ }
  if (saved === "dark" || saved === "light") root.dataset.theme = saved;

  const isDark = () => root.dataset.theme ? root.dataset.theme === "dark" : matchMedia("(prefers-color-scheme: dark)").matches;
  const icons = '<svg class="i-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/></svg>'
    + '<svg class="i-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>';

  document.addEventListener("DOMContentLoaded", () => {
    const buttons = [];
    const label = () => buttons.forEach((b) => {
      const t = isDark() ? "Ganti ke tema terang" : "Ganti ke tema gelap";
      b.setAttribute("aria-label", t);
      const text = b.querySelector(".theme-text"); if (text) text.textContent = isDark() ? "Tema terang" : "Tema gelap";
    });
    const make = (extraClass, withText) => {
      const b = document.createElement("button");
      b.type = "button"; b.className = "theme-toggle " + extraClass;
      b.innerHTML = icons + (withText ? '<span class="theme-text"></span>' : "");
      b.addEventListener("click", () => {
        const next = isDark() ? "light" : "dark";
        root.dataset.theme = next;
        try { localStorage.setItem(KEY, next); } catch (e) { /* tetap berlaku di halaman ini */ }
        label();
      });
      buttons.push(b); return b;
    };
    const slot = document.querySelector(".header-actions, .home-top");
    if (slot) slot.insertBefore(make("theme-toggle-header", false), slot.querySelector(".print-button, .toc-button") || null);
    // Di HP tombol tema pindah ke panel Daftar isi agar header cukup untuk nama peran dan bagian.
    const nav = document.querySelector(".side-nav");
    if (nav) nav.insertBefore(make("theme-toggle-nav", true), nav.firstChild);
    label();
  });
})();
