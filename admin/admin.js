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
