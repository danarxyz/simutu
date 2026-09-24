"use strict";

// Tampilan jendela pencarian (Ctrl K). Mesinnya ada di search-engine.js,
// datanya (contoh pertanyaan, sinonim) di search-data.js.

// Setiap bagian dan setiap item kendala menjadi satu dokumen pencarian.
// Harus sejalan dengan pembacaan HTML di tests/run-search-tests.cjs.
function extractDocs() {
  const docs = [];
  const elements = new Map();
  const clean = (node) => node.textContent.replace(/\s+/g, " ").trim();

  for (const section of document.querySelectorAll("main > section[id]")) {
    const heading = section.querySelector("h2");
    if (!heading) continue;
    const copy = section.cloneNode(true);
    copy.querySelectorAll("details, h2").forEach((node) => node.remove());
    docs.push({
      id: section.id,
      title: clean(heading),
      group: section.querySelector(".eyebrow") ? clean(section.querySelector(".eyebrow")) : "",
      body: clean(copy),
      isProblem: false,
    });
    elements.set(section.id, section);
  }

  for (const item of document.querySelectorAll("details.problem[id]")) {
    docs.push({
      id: item.id,
      title: clean(item.querySelector("summary")),
      group: "Jika menemui kendala",
      body: clean(item.querySelector(".problem-body")),
      isProblem: true,
    });
    elements.set(item.id, item);
  }

  return { docs, elements };
}

function openEntry(entry) {
  document.querySelector("#search-dialog")?.close();
  if (entry.element.matches("details")) entry.element.open = true;
  document.querySelector("#side-nav")?.classList.remove("is-open");
  document.body.classList.remove("nav-open");
  const toggle = document.querySelector("#toc-toggle");
  if (toggle) {
    toggle.setAttribute("aria-expanded", "false");
    toggle.textContent = "Daftar isi";
  }
  entry.element.scrollIntoView({ block: "start", behavior: matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth" });
  const focusTarget = entry.element.querySelector("summary, h2");
  focusTarget?.focus({ preventScroll: true });
  history.replaceState(null, "", `#${entry.id}`);
}

function render(container, results, query) {
  container.replaceChildren();
  if (!query.trim()) return;

  if (!results.length) {
    const empty = document.createElement("div");
    empty.className = "search-empty";
    const title = document.createElement("p");
    title.className = "search-empty-title";
    title.textContent = "Belum ada yang cocok";
    const tip = document.createElement("p");
    tip.textContent = "Tulis apa yang terlihat di layar, misalnya \u201ctombol abu\u201d atau \u201cpesan merah\u201d.";
    const link = document.createElement("a");
    link.className = "search-empty-action";
    link.href = "#kendala";
    link.textContent = "Lihat semua kendala";
    link.addEventListener("click", () => document.querySelector("#search-dialog").close());
    const help = document.createElement("p");
    help.className = "search-empty-help";
    help.textContent = HELP_TEXT;
    const roles = document.createElement("p");
    roles.className = "search-empty-roles";
    roles.append(`Pencarian hanya di Panduan ${ROLE_NAME}. Coba di panduan peran lain: `);
    OTHER_ROLES.forEach((role, i) => {
      const a = document.createElement("a");
      a.href = role.href;
      a.textContent = role.name;
      roles.append(a, i < OTHER_ROLES.length - 1 ? ", " : ".");
    });
    empty.append(title, tip, link, roles, help);
    container.append(empty);
    return;
  }

  const list = document.createElement("ul");
  list.setAttribute("role", "listbox");
  list.setAttribute("aria-label", "Hasil pencarian");
  results.forEach((entry, index) => {
    const item = document.createElement("li");
    item.setAttribute("role", "option");
    item.id = `hasil-${index}`;
    const link = document.createElement("a");
    link.href = `#${entry.id}`;
    link.tabIndex = -1;
    const title = document.createElement("strong");
    title.textContent = entry.title;
    const group = document.createElement("span");
    group.textContent = entry.group;
    link.append(title, group);
    link.addEventListener("click", (event) => {
      event.preventDefault();
      openEntry(entry);
    });
    item.append(link);
    list.append(item);
  });
  container.append(list);
}

// Pencarian hanya mencakup panduan peran yang sedang dibuka; beri tahu pembaca dan tawarkan panduan lain.
const ROLE_NAME = (document.querySelector('.role-menu a[aria-current="page"] strong')?.textContent || "ini").trim();
const OTHER_ROLES = [...document.querySelectorAll('.role-menu a:not([aria-current="page"])')]
  .map((a) => ({ name: a.querySelector("strong")?.textContent.trim() || a.textContent.trim(), href: a.getAttribute("href") }));
const HELP_BY_ROLE = {
  "Pengisi Data": "Masih bingung? Tanyakan ke PIC mutu unit Anda, atau ke admin Komite Mutu.",
  "Penanggung Jawab Unit": "Masih bingung? Hubungi admin Komite Mutu.",
  "Admin": "Masih bingung? Hubungi tim IT SIMUTU.",
  "Manajemen": "Masih bingung? Hubungi admin Komite Mutu.",
};
const HELP_TEXT = HELP_BY_ROLE[ROLE_NAME] || "Masih bingung? Hubungi admin Komite Mutu.";

const { docs, elements } = extractDocs();
const engine = createGuideSearch(docs, globalThis.GUIDE_SEARCH_DATA, globalThis.MiniSearch, globalThis.sastrawijs.Stemmer);
const search = (query) => engine.search(query).map((result) => ({ ...result, element: elements.get(result.id) }));

const searchDialog = document.querySelector("#search-dialog");
const input = searchDialog.querySelector("input");
// Di HP kolom cari sempit: pakai placeholder pendek, contoh pencarian sudah tampil di bawahnya.
const fullPlaceholder = input.placeholder;
const fitPlaceholder = () => { input.placeholder = matchMedia("(max-width: 599px)").matches ? "Ketik pertanyaan" : fullPlaceholder; };
fitPlaceholder();
addEventListener("resize", fitPlaceholder);
const resultsBox = searchDialog.querySelector(".search-results");
if (!searchDialog.querySelector(".search-scope")) {
  const scope = document.createElement("p");
  scope.className = "search-scope";
  scope.append(`Mencari di Panduan ${ROLE_NAME} saja. Panduan lain: `);
  OTHER_ROLES.forEach((role, i) => {
    const a = document.createElement("a");
    a.href = role.href;
    a.textContent = role.name;
    scope.append(a, i < OTHER_ROLES.length - 1 ? " · " : "");
  });
  searchDialog.querySelector(".search-head").after(scope);
}
const clearButton = searchDialog.querySelector(".search-clear");
const suggest = searchDialog.querySelector(".search-suggest");
let currentResults = [];
let activeIndex = -1;
let timer;

function setActive(index) {
  const options = [...resultsBox.querySelectorAll("[role=option]")];
  activeIndex = options.length ? (index + options.length) % options.length : -1;
  options.forEach((option, i) => option.setAttribute("aria-selected", String(i === activeIndex)));
  if (activeIndex >= 0) {
    input.setAttribute("aria-activedescendant", options[activeIndex].id);
    options[activeIndex].scrollIntoView({ block: "nearest" });
  } else {
    input.removeAttribute("aria-activedescendant");
  }
}

function runSearch() {
  currentResults = search(input.value);
  render(resultsBox, currentResults, input.value);
  input.setAttribute("aria-expanded", String(currentResults.length > 0));
  setActive(0);
}

function update() {
  const hasQuery = input.value.trim() !== "";
  clearButton.hidden = !hasQuery;
  suggest.hidden = hasQuery;
  clearTimeout(timer);
  timer = setTimeout(runSearch, 120);
}

function openSearch() {
  if (searchDialog.open) return;
  document.querySelector("#side-nav")?.classList.remove("is-open");
  document.body.classList.remove("nav-open");
  searchDialog.showModal();
  input.focus();
  input.select();
}

input.addEventListener("input", update);
input.addEventListener("keydown", (event) => {
  if (event.key === "ArrowDown") { event.preventDefault(); setActive(activeIndex + 1); }
  if (event.key === "ArrowUp") { event.preventDefault(); setActive(activeIndex - 1); }
  // One Escape closes the dialog; without this, type="search" spends the first press clearing the field.
  if (event.key === "Escape") { event.preventDefault(); searchDialog.close(); }
  if (event.key === "Enter") {
    event.preventDefault();
    clearTimeout(timer);
    if (!currentResults.length) runSearch();
    const chosen = currentResults[Math.max(activeIndex, 0)];
    if (chosen) openEntry(chosen);
  }
});
clearButton.addEventListener("click", () => { input.value = ""; update(); input.focus(); });
searchDialog.querySelector(".search-close").addEventListener("click", () => searchDialog.close());
searchDialog.addEventListener("click", (event) => { if (event.target === searchDialog) searchDialog.close(); });
for (const example of suggest.querySelectorAll("button")) {
  example.addEventListener("click", () => { input.value = example.textContent; update(); input.focus(); });
}
for (const trigger of document.querySelectorAll("[data-open-search]")) {
  trigger.addEventListener("click", openSearch);
}
// Didengar di fase capture pada window agar Ctrl/⌘+K tidak didahului elemen lain.
// Memakai event.code juga, supaya tetap jalan saat tata letak keyboard bukan QWERTY/US.
window.addEventListener("keydown", (event) => {
  const typing = event.target.closest?.("input, textarea, [contenteditable]");
  const isK = event.code === "KeyK" || (event.key || "").toLowerCase() === "k";
  if ((event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey && isK) {
    event.preventDefault();
    event.stopPropagation();
    if (searchDialog.open) { input.focus(); input.select(); } else openSearch();
  } else if (event.key === "/" && !typing && !searchDialog.open) {
    event.preventDefault();
    openSearch();
  }
}, { capture: true });
if (/Mac|iPhone|iPad/.test(navigator.platform)) {
  for (const kbd of document.querySelectorAll(".search-kbd")) kbd.textContent = "\u2318K";
}

// Tautan langsung ke item kendala (#k-...) membuka accordion-nya.
function openFromHash() {
  const target = location.hash ? document.getElementById(location.hash.slice(1)) : null;
  if (target?.matches("details")) target.open = true;
}
window.addEventListener("hashchange", openFromHash);
openFromHash();
