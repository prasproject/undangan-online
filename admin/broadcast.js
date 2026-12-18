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
  let pilih = null; // null = semua yang belum dikirim; array id = hanya tamu yang dicentang
  const KEY = "tamuPilih";
  const sel = () => { try { return JSON.parse(sessionStorage.getItem(KEY) || "{}"); } catch (e) { return {}; } };
  const simpan = o => sessionStorage.setItem(KEY, JSON.stringify(o));

  const fmt = s => s >= 3600 ? `${Math.floor(s / 3600)} jam ${Math.round(s % 3600 / 60)} menit` : s >= 60 ? `${Math.round(s / 60)} menit` : `${Math.round(s)} detik`;
  const estimate = n => {
    const avg = num("bcDelay", 1, 120) + num("bcJitter", 0, 120) / 2 + 1; // +1 dtk waktu kirim
    const every = num("bcEvery", 0, 500), rests = every ? Math.floor(Math.max(0, n - 1) / every) : 0;
    return Math.max(0, n - 1) * avg + rests * num("bcRest", 0, 900);
  };
  const showEst = () => { $("bcEst").textContent = list.length ? `${list.length} tamu ${pilih ? "dipilih" : "belum terkirim"} · perkiraan selesai ± ${fmt(estimate(list.length))}` : "Tidak ada tamu bernomor WA yang belum dikirimi."; };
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
    if (html) tr.querySelector("td.st").innerHTML = html;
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
      const url = pilih ? "tamu.php?act=pending&ids=" + pilih.join(",") : "tamu.php" + (qs ? qs + "&" : "?") + "act=pending";
      const r = await fetch(url, { cache: "no-store", credentials: "same-origin" });
      const j = await r.json();
      list = j.data || [];
      const ulang = list.filter(t => t.dikirim).length;
      status(list.length ? (ulang ? `Siap. ${ulang} di antaranya sudah pernah dikirimi (akan dikirim ulang).` : "Siap.") : (pilih ? "Tidak ada tamu terpilih yang bernomor WA." : "Semua tamu bernomor WA sudah dikirimi."));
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
    const ulang = list.filter(t => t.dikirim).length;
    if (!confirm(`Kirim undangan WhatsApp ke ${list.length} tamu${pilih ? " yang dipilih" : ""} lewat Fonnte, satu per satu dengan jeda? Pesan yang sudah terkirim tidak bisa ditarik kembali.`)) return;
    if (ulang && !confirm(`${ulang} tamu yang dipilih SUDAH pernah dikirimi undangan. Kirim ulang ke mereka juga?\n\nOK = kirim ulang · Batal = lewati yang sudah terkirim`)) list = list.filter(t => !t.dikirim);
    if (!list.length) { status("Tidak ada yang dikirim."); return; }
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
        fd.append("act", "fonnte_one"); fd.append("id", t.id); fd.append("ajax", "1"); if (t.dikirim) fd.append("ulang", "1"); fd.append("csrf", bc.dataset.csrf);
        const r = await fetch("tamu.php" + qs, { method: "POST", body: fd, credentials: "same-origin" });
        res = await r.json();
      } catch (e) { res = { ok: false, info: "koneksi ke server terputus" }; }
      const info = res.info || (res.ok ? "terkirim" : "gagal");
      if (res.skip) skip++; else if (res.ok) { sent++; streak = 0; } else { fail++; streak++; }
      done++;
      log(t, res.ok, info, res.skip);
      if (pilih && res.ok && !res.skip) { const o = sel(); delete o[t.id]; simpan(o); const c = document.querySelector(`.cek-t[value="${t.id}"]`); if (c) c.checked = false; }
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
    $("bcStart").textContent = pilih ? "Kirim lagi ke yang tersisa" : "Kirim sisa yang belum";
    const akhir = $("bcStatus").textContent;
    if (pilih) pilih = Object.keys(sel()).map(Number);
    if (pilih && !pilih.length) { list = []; $("bcStart").disabled = true; } else await load();
    status(akhir); window.pilihRefresh?.();
    $("bcClose").textContent = "Tutup & muat ulang";
  }

  const buka = ids => {
    pilih = ids; bc.hidden = false;
    bc.querySelector("h3").textContent = ids ? `Kirim ke ${ids.length} tamu yang dipilih` : bc.dataset.judul;
    $("bcStart").textContent = "Mulai kirim";
    bc.scrollIntoView({ behavior: "smooth", block: "start" });
    load().then(() => { if (!$("bcLog").children.length) $("bcLeft").textContent = list.length; });
  };
  bc.dataset.judul = bc.querySelector("h3").textContent;
  window.bcBuka = buka;
  openBtn.addEventListener("click", () => { if (running) return; buka(null); });
  $("bcStart").addEventListener("click", run);
  $("bcPause").addEventListener("click", () => { paused = !paused; $("bcPause").textContent = paused ? "Lanjut" : "Jeda"; });
  $("bcStop").addEventListener("click", () => { stopped = true; paused = false; status("Menghentikan setelah pesan yang sedang dikirim…"); });
  $("bcClose").addEventListener("click", () => { if ($("bcLog").children.length) location.reload(); else bc.hidden = true; });
  window.addEventListener("beforeunload", e => { if (running) { e.preventDefault(); e.returnValue = ""; } });
})();

// Checklist tamu: pilihan disimpan di sessionStorage agar tetap ada saat pindah halaman/filter
(() => {
  const bar = document.getElementById("pilihBar");
  if (!bar) return;
  const KEY = "tamuPilih", $ = id => document.getElementById(id);
  const sel = () => { try { return JSON.parse(sessionStorage.getItem(KEY) || "{}"); } catch (e) { return {}; } };
  const simpan = o => sessionStorage.setItem(KEY, JSON.stringify(o));
  const boxes = [...document.querySelectorAll(".cek-t")];
  const hal = $("cekHal");
  const refresh = () => {
    const o = sel(), n = Object.keys(o).length;
    boxes.forEach(b => b.checked = !!o[b.value]);
    boxes.forEach(b => b.closest("tr").classList.toggle("dipilih", b.checked));
    const on = boxes.filter(b => b.checked).length;
    if (hal) { hal.checked = boxes.length > 0 && on === boxes.length; hal.indeterminate = on > 0 && on < boxes.length; }
    $("pilihN").textContent = n; bar.hidden = !n;
  };
  window.pilihRefresh = refresh;
  const set = (b, on) => { const o = sel(); if (on) o[b.value] = 1; else delete o[b.value]; simpan(o); };
  boxes.forEach(b => b.addEventListener("change", () => { set(b, b.checked); refresh(); }));
  hal?.addEventListener("change", () => { const o = sel(); boxes.forEach(b => { if (hal.checked) o[b.value] = 1; else delete o[b.value]; }); simpan(o); refresh(); });
  $("pilihBatal").addEventListener("click", () => { simpan({}); refresh(); });
  $("pilihSemua").addEventListener("click", async () => {
    const btn = $("pilihSemua"), old = btn.textContent; btn.textContent = "Memuat…";
    try {
      const qs = new URLSearchParams(location.search); qs.set("act", "ids"); qs.delete("p");
      const j = await (await fetch("tamu.php?" + qs, { cache: "no-store", credentials: "same-origin" })).json();
      const o = sel(); (j.data || []).forEach(t => o[t.id] = 1); simpan(o);
    } catch (e) { alert("Gagal memuat daftar tamu."); }
    btn.textContent = old; refresh();
  });
  $("pilihKirim").addEventListener("click", () => { const ids = Object.keys(sel()).map(Number); if (ids.length && window.bcBuka) window.bcBuka(ids); });
  refresh();
})();
