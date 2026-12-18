// Kirim undangan WhatsApp bertahap dari browser: 1 pesan → jeda (+acak) → pesan berikutnya,
// dengan istirahat berkala, jeda/lanjut/berhenti, dan berhenti otomatis saat ada masalah serius.
(() => {
  const bc = document.getElementById("bc");
  const openBtn = document.querySelector("[data-bc-open]");
  if (!bc || !openBtn) return;
  const $ = id => document.getElementById(id);
  const num = (id, min, max) => Math.min(max, Math.max(min, parseFloat($(id).value) || 0));
  const qs = bc.dataset.g ? "?g=" + encodeURIComponent(bc.dataset.g) : "";
  const sleep = ms => new Promise(r => setTimeout(r, ms));
  let list = [], running = false, paused = false, stopped = false;

  const fmt = s => s >= 3600 ? `${Math.floor(s / 3600)} jam ${Math.round(s % 3600 / 60)} menit` : s >= 60 ? `${Math.round(s / 60)} menit` : `${Math.round(s)} detik`;
  const estimate = n => {
    const avg = num("bcDelay", 1, 120) + num("bcJitter", 0, 120) / 2 + 1; // +1 dtk waktu kirim
    const every = num("bcEvery", 0, 500), rests = every ? Math.floor(Math.max(0, n - 1) / every) : 0;
    return Math.max(0, n - 1) * avg + rests * num("bcRest", 0, 900);
  };
  const showEst = () => { $("bcEst").textContent = list.length ? `${list.length} tamu belum terkirim · perkiraan selesai ± ${fmt(estimate(list.length))}` : "Tidak ada tamu bernomor WA yang belum dikirimi."; };
  ["bcDelay", "bcJitter", "bcEvery", "bcRest"].forEach(id => $(id).addEventListener("input", showEst));

  const status = t => { $("bcStatus").textContent = t; };
  const esc = t => String(t).replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]));
  const clock = s => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, "0")}`;
  const failed = [];
  const log = (t, ok, info, skip) => {
    const li = document.createElement("li");
    li.className = skip ? "ok skip" : ok ? "ok" : "bad";
    const jam = new Date().toLocaleTimeString("id-ID", { hour: "2-digit", minute: "2-digit", second: "2-digit" });
    li.innerHTML = `<span>${skip ? "↷" : ok ? "✓" : "✕"}</span><span><b>${esc(t.nama)}</b> · ${esc(t.wa)} — ${esc(info)}</span><time>${jam}</time>`;
    $("bcLog").prepend(li); $("bcLogH").hidden = false;
    if (!ok) failed.push(`${t.nama}, ${t.wa}, ${info}`);
  };
  // perbarui baris tabel tamu langsung tanpa muat ulang
  const rowStatus = (id, html, now) => {
    document.querySelectorAll("tr.bc-now").forEach(r => r.classList.remove("bc-now"));
    const tr = document.querySelector(`tr[data-id="${id}"]`);
    if (!tr) return;
    if (now) tr.classList.add("bc-now");
    if (html) tr.children[2].innerHTML = html;
  };
  bc.querySelectorAll("[data-lf]").forEach(b => b.addEventListener("click", () => {
    bc.querySelectorAll("[data-lf]").forEach(x => x.classList.toggle("on", x === b));
    $("bcLog").dataset.f = b.dataset.lf;
  }));
  $("bcCopy").addEventListener("click", () => {
    const txt = failed.length ? "Nama, WhatsApp, Alasan\n" + failed.join("\n") : "";
    if (!txt) { status("Belum ada yang gagal."); return; }
    navigator.clipboard?.writeText(txt).then(() => status(`${failed.length} tamu gagal disalin.`), () => status("Gagal menyalin."));
  });
  const setRunning = on => {
    running = on;
    $("bcStart").hidden = on; $("bcPause").hidden = !on; $("bcStop").hidden = !on; $("bcClose").hidden = on;
    bc.querySelectorAll(".fields input").forEach(i => i.disabled = on);
  };

  async function load() {
    status("Memuat daftar tamu…");
    try {
      const r = await fetch("tamu.php" + (qs ? qs + "&" : "?") + "act=pending", { cache: "no-store", credentials: "same-origin" });
      const j = await r.json();
      list = j.data || [];
      status(list.length ? "Siap." : "Semua tamu bernomor WA sudah dikirimi.");
      $("bcStart").disabled = !list.length;
    } catch (e) { status("Gagal memuat daftar tamu. Muat ulang halaman."); list = []; }
    showEst();
  }

  // tunggu sambil menghitung mundur; tetap menghormati jeda/berhenti
  async function wait(sec, label) {
    let left = sec;
    while (left > 0 && !stopped) {
      if (!paused) { status(`${label} ${Math.ceil(left)} detik…`); left -= 0.25; }
      await sleep(250);
    }
  }

  async function run() {
    if (!list.length) return;
    if (!confirm(`Kirim undangan WhatsApp ke ${list.length} tamu lewat Fonnte, satu per satu dengan jeda? Pesan yang sudah terkirim tidak bisa ditarik kembali.`)) return;
    stopped = false; paused = false; setRunning(true);
    const delay = num("bcDelay", 1, 120), jitter = num("bcJitter", 0, 120), every = num("bcEvery", 0, 500), rest = num("bcRest", 0, 900);
    let sent = 0, fail = 0, skip = 0, streak = 0, done = 0;
    const total = list.length, t0 = Date.now();
    const stats = () => {
      $("bcOk").textContent = sent; $("bcBad").textContent = fail; $("bcSkip").textContent = skip; $("bcLeft").textContent = total - done;
      const el = (Date.now() - t0) / 1000;
      $("bcTime").textContent = clock(el);
      $("bcEta").textContent = done && done < total ? `Sisa ± ${fmt(el / done * (total - done))}` : "Waktu berjalan";
      $("bcBar").style.width = (done / total * 100) + "%";
      document.title = `(${done}/${total}) Kirim WA · Admin`;
    };
    stats(); $("bcBar").style.width = "0";
    const tick = setInterval(stats, 1000);
    for (let i = 0; i < total && !stopped; i++) {
      while (paused && !stopped) { status("Dijeda. Tekan Lanjut untuk meneruskan."); await sleep(300); }
      if (stopped) break;
      const t = list[i];
      status(`Mengirim ${i + 1}/${total}: ${t.nama} (${t.wa})…`);
      rowStatus(t.id, '<span class="pill">Mengirim…</span>', true);
      let res;
      try {
        const fd = new FormData();
        fd.append("act", "fonnte_one"); fd.append("id", t.id); fd.append("ajax", "1"); fd.append("csrf", bc.dataset.csrf);
        const r = await fetch("tamu.php" + qs, { method: "POST", body: fd, credentials: "same-origin" });
        res = await r.json();
      } catch (e) { res = { ok: false, info: "koneksi ke server terputus" }; }
      const info = res.info || (res.ok ? "terkirim" : "gagal");
      if (res.skip) skip++; else if (res.ok) { sent++; streak = 0; } else { fail++; streak++; }
      done++;
      log(t, res.ok, info, res.skip);
      rowStatus(t.id, res.ok ? `<span class="pill ok">Terkirim</span><div class="sub">Fonnte · baru saja</div>` : `<span class="pill bad">Gagal</span><div class="sub">${esc(info)}</div>`, false);
      stats();
      if (res.fatal) { log({ nama: "Proses dihentikan", wa: "-" }, false, res.info); failed.pop(); stopped = true; break; }
      if (streak >= 3) { log({ nama: "Proses dihentikan", wa: "-" }, false, "3 kali gagal berturut-turut, periksa nomor/koneksi"); failed.pop(); stopped = true; break; }
      if (i < total - 1) {
        if (every && (i + 1) % every === 0) await wait(rest, `Istirahat sejenak (${i + 1} pesan)… lanjut dalam`);
        else await wait(delay + Math.random() * jitter, `Terkirim ${sent}/${total}. Pesan berikutnya dalam`);
      }
    }
    clearInterval(tick); stats(); rowStatus(0);
    document.title = "Daftar Tamu · Admin";
    setRunning(false);
    const ringkas = `${sent} berhasil, ${fail} gagal${skip ? `, ${skip} dilewati` : ""}${total - done ? `, ${total - done} belum diproses` : ""} · ${clock((Date.now() - t0) / 1000)}`;
    status((stopped ? "Berhenti — " : "Selesai — ") + ringkas + (fail ? ". Lihat tab Gagal untuk alasannya." : "."));
    $("bcStart").textContent = "Kirim sisa yang belum";
    const akhir = $("bcStatus").textContent;
    await load(); status(akhir);
    $("bcClose").textContent = "Tutup & muat ulang";
  }

  openBtn.addEventListener("click", () => { bc.hidden = false; bc.scrollIntoView({ behavior: "smooth", block: "start" }); load().then(() => { if (!$("bcLog").children.length) $("bcLeft").textContent = list.length; }); });
  $("bcStart").addEventListener("click", run);
  $("bcPause").addEventListener("click", () => { paused = !paused; $("bcPause").textContent = paused ? "Lanjut" : "Jeda"; });
  $("bcStop").addEventListener("click", () => { stopped = true; paused = false; status("Menghentikan setelah pesan yang sedang dikirim…"); });
  $("bcClose").addEventListener("click", () => { if ($("bcLog").children.length) location.reload(); else bc.hidden = true; });
  window.addEventListener("beforeunload", e => { if (running) { e.preventDefault(); e.returnValue = ""; } });
})();
