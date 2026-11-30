// Registrasi service worker PWA (hanya jalan di HTTPS/localhost).
if ("serviceWorker" in navigator) {
  window.addEventListener("load", () => {
    navigator.serviceWorker.register("/sw.js").catch(() => {});
  });
}

// Directive penyaring isian: karakter yang tidak lolos `clean` dari ketikan, tempelan, atau
// keyboard HP dibuang, lalu event input dipicu ulang agar wire:model menerima nilai bersih.
// - x-digits   : hanya angka (NIP/NIK).
// - x-username : huruf kecil a-z, angka, dan titik; huruf besar otomatis dikecilkan, titik di
//                awal/berurutan dibuang (titik di akhir ditolak validasi server).
const sanitizingDirective = (clean) => (el) => {
  const max = () => (el.maxLength > 0 ? el.maxLength : Infinity);
  const commit = (value, caret) => {
    el.value = value;
    el.setSelectionRange(caret, caret);
    el.dispatchEvent(new Event("input", { bubbles: true }));
  };
  const sanitize = () => {
    if (clean(el.value) === el.value) return;
    const caret = clean(el.value.slice(0, el.selectionStart ?? el.value.length)).length;
    const value = clean(el.value).slice(0, max());
    commit(value, Math.min(caret, value.length));
  };

  // Saat keyboard HP masih menyusun kata (composition), nilai jangan diubah dulu agar teks
  // tidak terduplikasi; dibersihkan begitu susunan selesai.
  el.addEventListener("input", (e) => e.isComposing || sanitize());
  el.addEventListener("compositionend", sanitize);

  // Tempelan dibersihkan sebelum masuk, agar maxlength tidak memotong isi dari teks berspasi.
  el.addEventListener("paste", (e) => {
    e.preventDefault();
    const text = clean(e.clipboardData?.getData("text") ?? "");
    const start = el.selectionStart ?? el.value.length;
    const end = el.selectionEnd ?? start;
    const value = (el.value.slice(0, start) + text + el.value.slice(end)).slice(0, max());
    commit(value, Math.min(start + text.length, value.length));
  });
};

// Tombol Kembali (browser, gestur geser, tombol back HP) menutup lapisan yang terbuka — modal
// (x-ui.modal), galeri gambar, panel notifikasi di HP, animasi TTE selesai — bukan pindah halaman.
//
// Tiap lapisan yang dibuka menyisipkan satu entri riwayat (URL tetap):
// - Kembali → popstate mendarat di entri di bawahnya → lapisan di atasnya ditutup. Lapisan yang
//   tak boleh ditutup (backCloses=false) tetap terbuka dan bergoyang, entrinya dikembalikan.
// - Ditutup lewat tombol/Esc/klik luar/server → entrinya dibuang dengan history.back().
// - Pindah halaman saat lapisan terbuka (tautan, form, redirect Livewire) → entri lapisan dibuang
//   dulu, baru pindah; jadi Kembali dari halaman tujuan langsung ke halaman ini.
// Popstate milik lapisan dihentikan sebelum sampai ke Livewire (listener capture, terpanggil lebih
// dulu) agar Livewire tidak memulihkan halaman/scroll dari cache navigasinya.
window.overlayHistory = (() => {
  const KEY = "overlay";
  const newPageId = () => Math.random().toString(36).slice(2);
  let page = newPageId(); // penanda halaman; diganti tiap pindah halaman lewat wire:navigate
  const stack = []; // lapisan terbuka, bawah → atas: { id, close, backCloses, blocked, depth }
  let ignore = 0; // popstate dari history.go() milik sendiri yang belum tiba
  let carry = null; // URL & state Livewire entri yang dibuang, dibawa ke entri tujuan
  let pending = null; // pindah halaman yang menunggu entri lapisan selesai dibuang

  // Entri saat ini bila milik halaman ini: depth 0 = entri halaman, n = entri lapisan ke-n.
  const entry = () => {
    const s = history.state?.[KEY];
    return s && s.page === page ? s : null;
  };
  const depth = () => entry()?.depth ?? 0;
  const write = (method, data) => history[method]({ ...history.state, [KEY]: { ...data, page } }, "");

  // Mundur n entri. URL & state Livewire entri saat ini ikut dibawa: query string yang berubah
  // selama modal terbuka (mis. halaman paginasi setelah hapus) tidak kembali ke nilai lama.
  function back(n) {
    carry = { url: location.href, alpine: history.state?.alpine };
    ignore++;
    history.go(-n);
  }

  // Selaraskan riwayat dengan tumpukan lapisan; ditunda selama popstate sendiri belum tiba.
  function settle() {
    if (ignore > 0) return;
    const cur = entry();
    if (pending) {
      if (depth() > 0) return back(depth());
      const go = pending;
      pending = null;
      return go();
    }
    // Entri lapisan yang sudah ditutup (mis. ditutup saat tertimpa lapisan lain): lewati.
    if (cur?.depth > 0 && !stack.some((o) => o.depth === cur.depth && o.id === cur.id)) return back(1);
    for (const o of stack) {
      if (o.depth > 0) continue;
      if (!entry()) write("replaceState", { depth: 0 }); // tandai entri halaman ini
      o.depth = depth() + 1;
      write("pushState", { id: o.id, depth: o.depth });
    }
  }

  window.addEventListener(
    "popstate",
    (e) => {
      if (ignore > 0) {
        ignore--;
        e.stopImmediatePropagation();
        if (carry && ignore === 0) {
          history.replaceState({ ...history.state, alpine: carry.alpine }, "", carry.url);
          carry = null;
        }
        return settle();
      }
      const cur = entry();
      if (!cur) return; // entri halaman lain: biarkan Livewire memulihkan halamannya
      e.stopImmediatePropagation();
      // Tutup lapisan di atas entri tujuan mulai dari paling atas, berhenti di lapisan yang wajib
      // ditutup lewat tombolnya; entri lapisan itu dikembalikan lalu card-nya digoyangkan.
      const above = stack.filter((o) => o.depth > cur.depth);
      let k = above.length - 1;
      for (; k >= 0 && above[k].backCloses; k--) {
        stack.splice(stack.indexOf(above[k]), 1);
        above[k].close?.();
      }
      if (k >= 0) {
        above.slice(0, k + 1).forEach((o) => write("pushState", { id: o.id, depth: o.depth }));
        above[k].blocked?.();
      }
      settle();
    },
    true
  );

  // Halaman diganti wire:navigate: lapisan halaman lama ikut hilang.
  document.addEventListener("livewire:navigating", () => {
    stack.length = 0;
    page = newPageId();
  });

  // Halaman sedang dipulihkan Livewire karena Kembali/Maju (lihat restoring()).
  let restoring = false;
  document.addEventListener("livewire:navigate", (e) => (restoring = !!e.detail?.history));
  document.addEventListener("livewire:navigated", () => (restoring = false));

  return {
    // close: menutup lapisan (dipanggil saat Kembali); blocked: isyarat bila backCloses=false.
    open(id, { close, backCloses = true, blocked } = {}) {
      if (stack.some((o) => o.id === id)) return;
      stack.push({ id, close, backCloses, blocked, depth: 0 });
      settle();
    },
    // Lapisan ditutup selain lewat Kembali (tombol, Esc, server, elemen dilepas).
    release(id) {
      const i = stack.findIndex((o) => o.id === id);
      if (i === -1) return;
      stack.splice(i, 1);
      settle();
    },
    // Tutup semua lapisan, buang entrinya, lalu jalankan go() (pindah halaman).
    leave(go) {
      stack.splice(0).forEach((o) => o.close?.());
      pending = go;
      settle();
    },
    top: () => stack.at(-1)?.id,
    isOpen: () => depth() > 0,
    // Snapshot Livewire bisa masih mencatat modal terbuka (ditutup di sisi klien tanpa request),
    // jadi modal tidak dibuka ulang saat halaman dipulihkan lewat Kembali/Maju.
    restoring: () => restoring,
  };
})();

// Pindah halaman dari dalam lapisan: buang dulu entri lapisan (lihat overlayHistory.leave).
// - wire:navigate (tautan & redirect navigate) — event-nya dibatalkan lalu diulang.
document.addEventListener("livewire:navigate", (e) => {
  if (e.detail?.history || !window.overlayHistory.isOpen()) return;
  e.preventDefault();
  const url = e.detail.url;
  window.overlayHistory.leave(() => window.Livewire.navigate(url.href ?? String(url)));
});
// - Redirect biasa dari server ($this->redirect / redirect()->route()).
document.addEventListener("livewire:init", () => {
  window.Livewire.interceptRequest(({ request, onRedirect }) => {
    onRedirect(({ url, preventDefault }) => {
      if (!window.overlayHistory.isOpen()) return;
      preventDefault();
      const navigate = [...(request.messages ?? [])].some((m) => m.responsePayload?.effects?.redirectUsingNavigate);
      window.overlayHistory.leave(() => (navigate ? window.Livewire.navigate(url) : (window.location.href = url)));
    });
  });
});
// - Tautan biasa (tanpa wire:navigate) di tab yang sama.
document.addEventListener("click", (e) => {
  if (e.defaultPrevented || !window.overlayHistory.isOpen()) return;
  if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
  const a = e.target.closest?.("a[href]");
  if (!a || (a.target && a.target !== "_self") || a.hasAttribute("download") || a.hasAttribute("data-gallery")) return;
  const href = a.getAttribute("href");
  if (href.startsWith("#") || !/^https?:$/.test(a.protocol)) return;
  if (a.hash && a.href.split("#")[0] === location.href.split("#")[0]) return; // pindah ke bagian halaman ini
  e.preventDefault();
  window.overlayHistory.leave(() => window.location.assign(a.href));
});
// - Form biasa (bukan wire:submit), mis. Batalkan Pengajuan SPPD.
document.addEventListener("submit", (e) => {
  if (e.defaultPrevented || !window.overlayHistory.isOpen()) return;
  const form = e.target;
  const submitter = e.submitter?.form === form ? e.submitter : null;
  const target = submitter?.getAttribute("formtarget") || form.getAttribute("target");
  const method = submitter?.getAttribute("formmethod") || form.getAttribute("method") || "";
  if ((target && target !== "_self") || method.toLowerCase() === "dialog") return;
  e.preventDefault();
  window.overlayHistory.leave(() => form.requestSubmit(submitter));
});

document.addEventListener("alpine:init", () => {
  window.Alpine.directive("digits", sanitizingDirective((v) => v.replace(/\D/g, "")));
  window.Alpine.directive(
    "username",
    sanitizingDirective((v) =>
      v
        .toLowerCase()
        .replace(/[^a-z0-9.]/g, "")
        .replace(/\.{2,}/g, ".")
        .replace(/^\./, "")
    )
  );
});

// Deteksi jaringan untuk mode aplikasi (PWA terpasang / standalone).
// Saat koneksi putus, alihkan ke halaman offline penuh dengan tombol refresh.
// (Di tab browser biasa dibiarkan apa adanya; fallback offline tetap via SW.)
(function () {
  const isStandalone =
    window.matchMedia("(display-mode: standalone)").matches || window.navigator.standalone === true;

  // Fallback offline hanya relevan di PWA terpasang (standalone).
  if (isStandalone) {
    window.addEventListener("offline", () => {
      if (location.pathname === "/offline.html") return;
      try {
        sessionStorage.setItem("sppd:lastUrl", location.href);
      } catch (e) {}
      location.href = "/offline.html";
    });
  }

  // Buka link target="_blank" (dokumen) tanpa tab baru.
  // - Mobile: navigasi di tab yang sama, jadi tombol "kembali" balik ke halaman
  //   SPPD dan tidak menutup aplikasi (Custom Tab / tab baru menutup app saat back).
  // - Desktop: tetap buka di browser eksternal.
  // Ctrl/Cmd/middle-click dibiarkan agar "buka di tab baru" manual tetap jalan.
  const isMobile = /Android|iPhone|iPad|iPod|Mobi/i.test(navigator.userAgent);
  document.addEventListener(
    "click",
    (e) => {
      if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      const a = e.target.closest && e.target.closest('a[target="_blank"]');
      if (!a || !a.href) return;
      e.preventDefault();
      if (isMobile) {
        // Dari dalam modal (mis. Dokumen SPPD): entri modal dibuang dulu agar Kembali dari
        // dokumen langsung ke halaman SPPD.
        window.overlayHistory.leave(() => (location.href = a.href));
      } else {
        window.open(a.href, "_blank", "noopener");
      }
    },
    true
  );
})();
