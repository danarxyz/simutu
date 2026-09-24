"use strict";

for (const frame of document.querySelectorAll(".shot-window")) {
  const width = Number(frame.dataset.width);
  const [top, bottom] = frame.dataset.crop.split(",").map(Number);
  const height = bottom - top;

  if (!width || height <= 0) continue;

  frame.style.aspectRatio = `${width} / ${height}`;
  frame.style.setProperty("--crop-offset", `${(-top / width) * 100}%`);

  for (const pin of frame.querySelectorAll(".pin")) {
    const [x, y] = pin.dataset.at.split(",").map(Number);
    pin.style.left = `${(x / width) * 100}%`;
    pin.style.top = `${((y - top) / height) * 100}%`;
  }
}

const dialog = document.querySelector("#image-dialog");
const dialogImage = dialog.querySelector("img");

for (const button of document.querySelectorAll(".capture-button")) {
  button.addEventListener("click", () => {
    const image = button.querySelector("img");
    dialogImage.src = image.src;
    dialogImage.alt = image.alt;
    dialog.showModal();
  });
}

dialog.querySelector(".dialog-close").addEventListener("click", () => dialog.close());
dialog.addEventListener("click", (event) => {
  if (event.target === dialog) dialog.close();
});
dialog.addEventListener("close", () => {
  dialogImage.removeAttribute("src");
});

// Tombol cetak: di header (layar lebar), di panel Daftar isi (HP), dan di penutup halaman.
const sideNavBox = document.querySelector("#side-nav");
if (sideNavBox && !sideNavBox.querySelector(".nav-print")) {
  const navPrint = document.createElement("button");
  navPrint.type = "button";
  navPrint.className = "nav-print";
  navPrint.dataset.print = "";
  navPrint.textContent = "Cetak panduan (A4)";
  sideNavBox.insertBefore(navPrint, sideNavBox.firstChild);
}
for (const button of document.querySelectorAll("#print-guide, [data-print]")) {
  button.addEventListener("click", () => {
    if (typeof setNavOpen === "function" && sideNavBox?.classList.contains("is-open")) setNavOpen(false);
    window.print();
  });
}

const navLinks = new Map(
  [...document.querySelectorAll('.side-nav a[href^="#"]')]
    .map((link) => [link.getAttribute("href").slice(1), link]),
);

// Gulir daftar isi (bukan halaman) agar item aktif tetap terlihat, dengan sedikit ruang di atas dan bawah.
const navBox = document.querySelector("#side-nav");
function keepInView(link) {
  if (!navBox || navBox.scrollHeight <= navBox.clientHeight) return;
  const box = navBox.getBoundingClientRect(), item = link.getBoundingClientRect(), room = 64;
  let delta = 0;
  if (item.top < box.top + room) delta = item.top - box.top - room;
  else if (item.bottom > box.bottom - room) delta = item.bottom - box.bottom + room;
  if (delta) navBox.scrollBy({ top: delta, behavior: matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth" });
}

const observer = new IntersectionObserver((entries) => {
  const visible = entries
    .filter((entry) => entry.isIntersecting)
    .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0];

  if (!visible) return;

  for (const link of navLinks.values()) link.removeAttribute("aria-current");
  const active = navLinks.get(visible.target.id);
  if (!active) return;
  active.setAttribute("aria-current", "location");
  keepInView(active);
  showSection(visible.target.id === "awal" ? "" : (active.dataset.short || active.textContent.trim()));
}, { rootMargin: "-18% 0px -70% 0px", threshold: 0 });

for (const section of document.querySelectorAll("main > section[id]")) {
  observer.observe(section);
}

const tocToggle = document.querySelector("#toc-toggle");
const sideNav = document.querySelector("#side-nav");

function setNavOpen(open) {
  sideNav.classList.toggle("is-open", open);
  document.body.classList.toggle("nav-open", open);
  tocToggle.setAttribute("aria-expanded", String(open));
  renderToc();
}

// Di HP, tombol Daftar isi menampilkan nama bagian yang sedang dibaca.
let currentSection = "";
function showSection(name) { currentSection = name; renderToc(); }
function renderToc() {
  if (!tocToggle) return;
  const open = sideNav.classList.contains("is-open");
  if (open) { tocToggle.textContent = "Tutup"; tocToggle.removeAttribute("aria-label"); return; }
  tocToggle.innerHTML = currentSection
    ? `<span class="toc-current">${currentSection.replace(/[&<>]/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;" })[c])}</span><span class="toc-caret" aria-hidden="true"></span>`
    : "Daftar isi";
  if (currentSection) tocToggle.setAttribute("aria-label", `Daftar isi, sedang di bagian ${currentSection}`);
  else tocToggle.removeAttribute("aria-label");
}

tocToggle.addEventListener("click", () => setNavOpen(!sideNav.classList.contains("is-open")));
sideNav.addEventListener("click", (event) => {
  if (event.target.closest("a")) setNavOpen(false);
});
document.addEventListener("keydown", (event) => {
  if (event.key === "Escape" && sideNav.classList.contains("is-open")) {
    setNavOpen(false);
    tocToggle.focus();
  }
});

// Paper-only extras: running header with the guide name, page numbers, and a table of contents.
(() => {
  const title = document.title.replace(/"/g, "'");
  const style = document.createElement("style");
  style.textContent = `@media print { @page { @top-left { content: "${title}"; font: 8pt system-ui, sans-serif; color: #6b7280; } @bottom-right { content: "Halaman " counter(page) " dari " counter(pages); font: 8pt system-ui, sans-serif; color: #6b7280; } } @page :first { @top-left { content: none; } @bottom-right { content: none; } } }`;
  document.head.append(style);

  const nav = document.querySelector(".side-nav nav");
  const cover = document.querySelector(".cover");
  if (!nav || !cover) return;
  const toc = document.createElement("section");
  toc.className = "print-toc";
  toc.setAttribute("aria-hidden", "true");
  let html = "<h2>Daftar isi</h2><ol>";
  let open = false;
  for (const node of nav.children) {
    if (node.classList.contains("nav-group")) {
      html += (open ? "</ol></li>" : "") + `<li><p class="toc-group">${node.textContent}</p><ol>`;
      open = true;
    } else if (node.tagName === "A") {
      if (!open) { html += `<li><p class="toc-group">Mulai</p><ol>`; open = true; }
      html += `<li>${node.textContent}</li>`;
    }
  }
  html += (open ? "</ol></li>" : "") + "</ol>";
  toc.innerHTML = html;
  cover.after(toc);
})();

// Print every troubleshooting answer, then restore what the reader had open.
let closedBeforePrint = [];
window.addEventListener("beforeprint", () => {
  closedBeforePrint = [...document.querySelectorAll("details.problem:not([open])")];
  for (const item of closedBeforePrint) item.open = true;
});
window.addEventListener("afterprint", () => {
  for (const item of closedBeforePrint) item.open = false;
  closedBeforePrint = [];
});

// Tutup pilihan peran saat mengetuk di luar menu atau menekan Esc.
document.addEventListener("click", (event) => {
  for (const menu of document.querySelectorAll(".role-switch[open]")) {
    if (!menu.contains(event.target)) menu.open = false;
  }
});
document.addEventListener("keydown", (event) => {
  if (event.key !== "Escape") return;
  for (const menu of document.querySelectorAll(".role-switch[open]")) {
    menu.open = false;
    menu.querySelector("summary")?.focus();
  }
});

// "Cek sebelum selesai": centang tersimpan di browser ini saja (per halaman), bisa dihapus.
for (const list of document.querySelectorAll("ul.checklist[data-key]")) {
  const key = `simutu-panduan-cek:${list.dataset.key}`;
  let saved = [];
  try { saved = JSON.parse(localStorage.getItem(key) || "[]"); } catch (e) { saved = []; }
  const boxes = [];
  [...list.children].forEach((item, index) => {
    const label = document.createElement("label");
    const box = document.createElement("input");
    box.type = "checkbox";
    box.checked = saved.includes(index);
    const text = document.createElement("span");
    text.append(...item.childNodes);
    label.append(box, text);
    item.append(label);
    boxes.push(box);
  });
  list.classList.add("is-interactive");

  const actions = document.createElement("div");
  actions.className = "checklist-actions";
  const status = document.createElement("span");
  status.className = "checklist-status";
  status.setAttribute("aria-live", "polite");
  const reset = document.createElement("button");
  reset.type = "button";
  reset.textContent = "Hapus semua centang";
  const print = document.createElement("button");
  print.type = "button";
  print.textContent = "Cetak panduan";
  print.addEventListener("click", () => window.print());
  actions.append(reset, print, status);
  list.after(actions);

  const persist = () => {
    const done = boxes.flatMap((b, i) => (b.checked ? [i] : []));
    status.textContent = `${done.length} dari ${boxes.length} dicentang`;
    try { localStorage.setItem(key, JSON.stringify(done)); } catch (e) { /* penyimpanan diblokir: centang tetap berlaku di halaman ini */ }
  };
  boxes.forEach((b) => b.addEventListener("change", persist));
  reset.addEventListener("click", () => { boxes.forEach((b) => { b.checked = false; }); persist(); boxes[0]?.focus(); });
  status.textContent = `${saved.length} dari ${boxes.length} dicentang`;
}
