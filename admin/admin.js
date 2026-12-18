// Konfirmasi hapus, salin teks, kosongkan baris rekening
document.querySelectorAll("form[data-confirm]").forEach(f => f.addEventListener("submit", e => { if (!confirm(f.dataset.confirm)) e.preventDefault(); }));
document.querySelectorAll("[data-confirm-btn]").forEach(b => b.addEventListener("click", e => { if (!confirm(b.dataset.confirmBtn)) e.preventDefault(); }));
document.querySelectorAll("[data-copy]").forEach(b => b.addEventListener("click", async () => {
  const t = b.dataset.copy, old = b.textContent;
  try { await navigator.clipboard.writeText(t); b.textContent = "Tersalin ✓"; }
  catch (e) { const a = document.createElement("textarea"); a.value = t; document.body.appendChild(a); a.select(); document.execCommand("copy"); a.remove(); b.textContent = "Tersalin ✓"; }
  setTimeout(() => b.textContent = old, 1500);
}));
document.querySelectorAll("[data-clear]").forEach(b => b.addEventListener("click", () => b.closest(".rowline").querySelectorAll("input").forEach(i => i.value = "")));
// tutup menu "⋯" saat klik di luar atau tekan Esc
document.addEventListener("click", e => document.querySelectorAll("details.more[open]").forEach(d => { if (!d.contains(e.target)) d.open = false; }));
document.addEventListener("keydown", e => { if (e.key === "Escape") document.querySelectorAll("details.more[open]").forEach(d => d.open = false); });
// menu "⋯" di dalam tabel: pakai posisi fixed supaya tidak terpotong / bikin scroll kecil di dalam tabel
document.querySelectorAll(".tbl details.more").forEach(d => d.addEventListener("toggle", () => {
  const m = d.querySelector(".menu"); if (!d.open) { m.classList.remove("fix"); return; }
  m.classList.add("fix");
  const r = d.querySelector("summary").getBoundingClientRect(), h = m.offsetHeight, w = m.offsetWidth;
  const atas = r.bottom + 4 + h > innerHeight && r.top - 4 - h > 0;
  m.style.top = (atas ? r.top - 4 - h : r.bottom + 4) + "px";
  m.style.left = Math.max(8, r.right - w) + "px";
}));
addEventListener("scroll", () => document.querySelectorAll(".tbl details.more[open]").forEach(d => d.open = false), { passive: true });
