(function () {
  "use strict";

  const authScreen = document.getElementById("auth-screen");
  const appShell = document.getElementById("app-shell");
  const loginForm = document.getElementById("login-form");
  const loginUsername = document.getElementById("login-username");
  const loginUsernameLabel = document.getElementById("login-username-label");
  const loginPassword = document.getElementById("login-password");
  const loginMessage = document.getElementById("auth-message");
  const registerForm = document.getElementById("register-form");
  const registerMessage = document.getElementById("register-message");
  const registerToggle = document.getElementById("register-toggle");
  const registerNotice = document.getElementById("register-notice");
  const loginToggle = document.getElementById("login-toggle");
  const authOptions = document.querySelectorAll(".auth-option");
  const soundToggleButtons = document.querySelectorAll("[data-sound-toggle]");
  const logoutButton = document.getElementById("logout-button");
  const adminNavLinks = document.querySelectorAll(".admin-nav-link");
  const adminDashboard = document.getElementById("admin-dashboard");
  const studentDashboard = document.getElementById("student-dashboard");
  const adminMaster = document.getElementById("admin-master");
  const adminTable = document.getElementById("admin-table");
  const studentTable = document.getElementById("student-table");
  const refreshAdmin = document.getElementById("refresh-admin");
  const requestForm = document.getElementById("request-form");
  const formMessage = document.getElementById("form-message");
  const trackForm = document.getElementById("track-form");
  const trackInput = document.getElementById("track-code");
  const trackResult = document.getElementById("track-result");
  const uniformSelect = document.getElementById("uniform-name");
  const sizeSelect = document.getElementById("uniform-size");
  const quantityInput = document.getElementById("request-quantity");

  let loginRole = "mahasiswa";
  let registrationAllowed = false;
  let csrf = "";
  let currentUser = null;
  let stockOptions = [];
  let quotaOptions = [];
  let requests = [];
  let masterData = null;
  let reportData = null;
  let soundEnabled = true;
  let notificationAudioContext = null;
  let queuedNotificationSounds = 0;
  let audioUnavailableWarningShown = false;
  const noticeAnimationTimers = new WeakMap();
  const notificationSignalTimes = new WeakMap();
  const dataTableInstances = new WeakMap();

  function escapeHtml(value) {
    return String(value == null ? "" : value).replace(/[&<>"']/g, function (character) {
      return {
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#039;",
      }[character];
    });
  }

  function getScrollBehavior() {
    return window.matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth";
  }

  async function readResponse(response) {
    let payload;
    try {
      payload = await response.json();
    } catch (error) {
      throw new Error("Respons server tidak valid. Hubungi administrator.");
    }
    if (!response.ok) {
      throw new Error(payload.error || "Permintaan gagal. Silakan coba lagi.");
    }
    return payload;
  }

  async function api(url, options) {
    const requestOptions = options || {};
    const headers = Object.assign({ Accept: "application/json" }, requestOptions.headers || {});
    if (requestOptions.body && typeof requestOptions.body === "string") {
      headers["Content-Type"] = "application/json";
    }
    const response = await fetch(url, Object.assign({}, requestOptions, {
      credentials: "same-origin",
      headers: headers,
    }));
    return readResponse(response);
  }

  function postJson(url, payload) {
    return api(url, {
      method: "POST",
      body: JSON.stringify(Object.assign({}, payload, { csrf: csrf })),
    });
  }

  async function apiForm(url, formData) {
    formData.append("csrf", csrf);
    const response = await fetch(url, {
      method: "POST",
      body: formData,
      credentials: "same-origin",
      headers: { Accept: "application/json" },
    });
    return readResponse(response);
  }

  function readSoundPreference() {
    try {
      return window.localStorage.getItem("sigap-notification-sound") !== "off";
    } catch (error) {
      console.warn("Preferensi suara notifikasi tidak dapat dibaca.", error);
      return true;
    }
  }

  function saveSoundPreference() {
    try {
      window.localStorage.setItem("sigap-notification-sound", soundEnabled ? "on" : "off");
    } catch (error) {
      console.warn("Preferensi suara notifikasi tidak dapat disimpan.", error);
    }
  }

  function updateSoundControls() {
    soundToggleButtons.forEach(function (button) {
      button.setAttribute("aria-pressed", String(soundEnabled));
      button.title = soundEnabled ? "Matikan suara notifikasi" : "Nyalakan suara notifikasi";
      const label = button.querySelector("[data-sound-label]");
      if (label) label.textContent = soundEnabled ? "Suara aktif" : "Suara mati";
    });
  }

  function getNotificationAudioContext() {
    if (notificationAudioContext) return notificationAudioContext;
    const AudioContextConstructor = window.AudioContext || window.webkitAudioContext;
    if (!AudioContextConstructor) {
      if (!audioUnavailableWarningShown) {
        console.warn("Browser ini tidak mendukung suara notifikasi.");
        audioUnavailableWarningShown = true;
      }
      return null;
    }
    try {
      notificationAudioContext = new AudioContextConstructor();
      return notificationAudioContext;
    } catch (error) {
      console.warn("Suara notifikasi tidak dapat disiapkan.", error);
      return null;
    }
  }

  function playNotificationSound() {
    if (!soundEnabled) return;
    const audioContext = getNotificationAudioContext();
    if (!audioContext) return;
    if (audioContext.state !== "running") {
      queuedNotificationSounds = Math.min(queuedNotificationSounds + 1, 3);
      return;
    }

    [660, 880].forEach(function (frequency, index) {
      const startsAt = audioContext.currentTime + index * 0.12;
      const oscillator = audioContext.createOscillator();
      const volume = audioContext.createGain();
      oscillator.type = "sine";
      oscillator.frequency.value = frequency;
      volume.gain.setValueAtTime(0.0001, startsAt);
      volume.gain.exponentialRampToValueAtTime(0.035, startsAt + 0.015);
      volume.gain.exponentialRampToValueAtTime(0.0001, startsAt + 0.2);
      oscillator.connect(volume);
      volume.connect(audioContext.destination);
      oscillator.start(startsAt);
      oscillator.stop(startsAt + 0.21);
    });
  }

  function resumeNotificationAudio() {
    if (!soundEnabled) return;
    const audioContext = getNotificationAudioContext();
    if (!audioContext) return;

    const playQueuedSounds = function () {
      if (!soundEnabled || audioContext.state !== "running") return;
      const queued = queuedNotificationSounds;
      queuedNotificationSounds = 0;
      for (let index = 0; index < queued; index += 1) {
        window.setTimeout(playNotificationSound, index * 260);
      }
    };

    if (audioContext.state === "running") {
      playQueuedSounds();
    } else {
      audioContext.resume().then(playQueuedSounds).catch(function (error) {
        console.warn("Suara notifikasi tidak dapat diaktifkan.", error);
      });
    }
  }

  function replayNoticeAnimation(region) {
    const timer = noticeAnimationTimers.get(region);
    if (timer) window.clearTimeout(timer);
    region.classList.remove("notice-pop");
    void region.offsetWidth;
    region.classList.add("notice-pop");
    noticeAnimationTimers.set(region, window.setTimeout(function () {
      region.classList.remove("notice-pop");
      noticeAnimationTimers.delete(region);
    }, 320));
  }

  function announceInlineNotification(region) {
    if (!region || !region.textContent.trim() || region.hidden ||
        region.closest("[hidden]") || !region.getClientRects().length) return;
    const now = Date.now();
    if (now - (notificationSignalTimes.get(region) || 0) < 50) return;
    notificationSignalTimes.set(region, now);
    replayNoticeAnimation(region);
    playNotificationSound();
  }

  function observeInlineNotifications() {
    const regionSelector = '[role="alert"], .form-message, #track-result, #report-summary';
    const observer = new MutationObserver(function (mutations) {
      const changedRegions = new Set();
      const addRegion = function (region) {
        if (region && region.textContent.trim() && !region.hidden &&
            !region.closest("[hidden]") && region.getClientRects().length) {
          changedRegions.add(region);
        }
      };
      mutations.forEach(function (mutation) {
        const target = mutation.target.nodeType === 1 ? mutation.target : mutation.target.parentElement;
        if (!target) return;
        if (target.matches(regionSelector)) addRegion(target);
        addRegion(target.closest(regionSelector));
        target.querySelectorAll(regionSelector).forEach(addRegion);
      });
      if (!changedRegions.size) return;
      changedRegions.forEach(announceInlineNotification);
    });
    observer.observe(document.body, { childList: true, characterData: true, subtree: true });
  }

  function notify(title, text, icon) {
    playNotificationSound();
    if (window.Swal) {
      return window.Swal.fire({
        title: title,
        text: text || "",
        icon: icon || "info",
        showClass: { popup: "sigap-notification-in" },
        hideClass: { popup: "sigap-notification-out" },
      });
    }
    window.alert(text ? title + "\n" + text : title);
    return Promise.resolve({ isConfirmed: true });
  }

  function setAuthMode(mode) {
    const isRegister = mode === "register";
    loginForm.hidden = isRegister;
    registerForm.hidden = !isRegister;
    registerToggle.hidden = isRegister || loginRole !== "mahasiswa" || !registrationAllowed;
    loginMessage.textContent = "";
    registerMessage.textContent = "";
  }

  function enhanceTables(root) {
    if (typeof window.DataTable !== "function") return;
    root.querySelectorAll("table").forEach(function (table) {
      const initialized = typeof window.DataTable.isDataTable === "function" &&
        window.DataTable.isDataTable(table);
      if (!initialized) {
        const instance = new window.DataTable(table, {
          pageLength: 10,
          lengthMenu: [10, 25, 50],
          language: {
            search: "Cari:",
            lengthMenu: "Tampilkan _MENU_",
            info: "Menampilkan _START_–_END_ dari _TOTAL_ data",
            infoEmpty: "Tidak ada data",
            zeroRecords: "Data tidak ditemukan",
            paginate: { first: "Awal", last: "Akhir", next: "Berikutnya", previous: "Sebelumnya" },
          },
        });
        dataTableInstances.set(table, instance);
      }
    });
  }

  function statusLabel(status) {
    const labels = {
      Menunggu: "Menunggu verifikasi",
      Disetujui: "Disetujui · siap diambil",
      Ditolak: "Ditolak",
      Diserahkan: "Diserahkan",
    };
    return labels[status] || status || "-";
  }

  function statusBadge(status) {
    const classes = {
      Diserahkan: "selesai",
      Ditolak: "dibatalkan",
      Disetujui: "siap",
      Menunggu: "menunggu",
    };
    return '<span class="status-badge ' + (classes[status] || "") + '">' +
      escapeHtml(statusLabel(status)) + "</span>";
  }

  function findRequestItem(request) {
    return request && request.items && request.items.length ? request.items[0] : {};
  }

  function getQuotaForStock(stock) {
    return quotaOptions.find(function (quota) {
      return Number(quota.id) === Number(stock.quotaId);
    });
  }

  function renderQuotaOptions(year, options) {
    document.getElementById("student-academic-year").textContent = year || "";
    const list = document.getElementById("student-quota-list");
    if (!options.length) {
      list.innerHTML = '<div class="empty-state">Belum ada jatah seragam untuk tahun ajaran ini. Silakan hubungi Admin Logistik.</div>';
      return;
    }
    list.innerHTML = options.map(function (quota) {
      return '<div class="quota-card"><strong>' + escapeHtml(quota.uniform) + '</strong><span>Sisa ' +
        escapeHtml(quota.remaining) + ' dari ' + escapeHtml(quota.total) + ' · Terpakai ' +
        escapeHtml(quota.used) + ' · Dipesan ' + escapeHtml(quota.reserved) + '</span></div>';
    }).join("");
  }

  function renderUniformOptions(options) {
    stockOptions = options.filter(function (item) {
      const quota = getQuotaForStock(item);
      return quota && Number(quota.remaining) > 0;
    });
    const names = Array.from(new Set(stockOptions.map(function (item) { return item.name; })));
    uniformSelect.replaceChildren(new Option("Pilih seragam", ""));
    names.forEach(function (name) { uniformSelect.add(new Option(name, name)); });
    if (!names.length) {
      uniformSelect.replaceChildren(new Option("Tidak ada kuota tersedia", ""));
    }
    updateSizeOptions();
  }

  function updateSizeOptions() {
    const selectedSize = sizeSelect.value;
    const available = stockOptions.filter(function (item) {
      return item.name === uniformSelect.value;
    });
    sizeSelect.replaceChildren(new Option(uniformSelect.value ? "Pilih ukuran" : "Pilih seragam dahulu", ""));
    available.forEach(function (item) {
      const quota = getQuotaForStock(item);
      const remaining = quota ? Number(quota.remaining) : 0;
      const disabled = !item.active || item.hasActiveRequest ||
        Number(item.available) < 1 || remaining < 1;
      const parts = [item.size, "stok " + Number(item.available)];
      if (!item.active) parts.push("Nonaktif");
      else if (item.hasActiveRequest) parts.push("Pengajuan aktif");
      else if (Number(item.available) < 1) parts.push("Habis");
      const option = new Option(parts.join(" · "), String(item.size));
      option.disabled = disabled;
      sizeSelect.add(option);
    });
    if (available.some(function (item) { return item.size === selectedSize; })) {
      sizeSelect.value = selectedSize;
    }
    const selectedStock = available.find(function (item) { return item.size === selectedSize; });
    const quota = selectedStock ? getQuotaForStock(selectedStock) : null;
    const max = selectedStock
      ? Math.min(5, Number(selectedStock.available), Number(quota ? quota.remaining : 0))
      : 5;
    quantityInput.max = String(Math.max(1, max));
    if (Number(quantityInput.value) > max) quantityInput.value = String(Math.max(1, max));
  }

  async function loadOptions() {
    const data = await api("api/options.php");
    quotaOptions = data.quotas || [];
    renderQuotaOptions(data.academicYear, quotaOptions);
    renderUniformOptions(data.uniforms || []);
  }

  function renderDataTable(container, html) {
    container.innerHTML = html;
    enhanceTables(container);
  }

  function printBooking(request) {
    const item = findRequestItem(request);
    const slip = document.getElementById("print-slip");
    slip.innerHTML =
      '<div class="slip-header"><img src="logo-poltek.jpeg" alt="Logo Politeknik Kelapa Sawit CWE">' +
      '<div><strong>POLITEKNIK KELAPA SAWIT CITRA WIDYA EDUKASI</strong><span>BUKTI PENGAMBILAN SERAGAM</span></div></div>' +
      '<div class="slip-code">' + escapeHtml(request.code) + '</div>' +
      '<dl><dt>Nama mahasiswa</dt><dd>' + escapeHtml(request.student.name) + '</dd>' +
      '<dt>NIM</dt><dd>' + escapeHtml(request.student.nim) + '</dd>' +
      '<dt>Jurusan / Kelas</dt><dd>' + escapeHtml(request.student.program) + " / " +
      escapeHtml(request.student.class) + '</dd><dt>Seragam</dt><dd>' + escapeHtml(item.uniform) +
      " · ukuran " + escapeHtml(item.size) + " · " + escapeHtml(item.quantity) + " pcs</dd>" +
      '<dt>Status</dt><dd>' + escapeHtml(statusLabel(request.status)) + '</dd>' +
      '<dt>Catatan admin</dt><dd>' + escapeHtml(request.note || "-") + '</dd></dl>' +
      '<p>Tunjukkan kode booking ini kepada petugas logistik kampus.</p>';
    slip.hidden = false;
    document.body.classList.add("printing-slip");
    window.print();
    window.setTimeout(function () {
      document.body.classList.remove("printing-slip");
      slip.hidden = true;
    }, 500);
  }

  function renderStudentTable() {
    if (!requests.length) {
      studentTable.innerHTML = '<div class="empty-state">Belum ada pengajuan untuk akun ini.</div>';
      return;
    }
    renderDataTable(studentTable,
      '<table><thead><tr><th>Kode booking</th><th>Seragam</th><th>Ukuran</th><th>Jumlah</th><th>Tanggal</th><th>Status</th><th>Catatan admin</th><th>Bukti</th></tr></thead><tbody>' +
      requests.map(function (request) {
        const item = findRequestItem(request);
        const printButton = request.status === "Disetujui"
          ? '<button class="table-action" type="button" data-print-booking="' + escapeHtml(request.code) + '">Cetak slip</button>'
          : "—";
        return "<tr><td>" + escapeHtml(request.code) + "</td><td>" +
          escapeHtml(item.uniform || "-") + "</td><td>" + escapeHtml(item.size || "-") +
          "</td><td>" + escapeHtml(item.quantity || 0) + "</td><td>" +
          escapeHtml(request.createdAt || "-") + "</td><td>" + statusBadge(request.status) +
          "</td><td>" + escapeHtml(request.note || "-") + "</td><td>" + printButton + "</td></tr>";
      }).join("") + "</tbody></table>");
  }

  function renderAdminSummary() {
    const summary = masterData ? masterData.summary : {};
    document.getElementById("admin-stock-total").textContent = String(summary.availableStock || 0);
    document.getElementById("admin-count-waiting").textContent = String(summary.waiting || 0);
    document.getElementById("admin-count-ready").textContent = String(summary.approved || 0);
    document.getElementById("admin-count-completed").textContent = String(summary.delivered || 0);
    document.getElementById("admin-low-stock-count").textContent = String(summary.lowStockCount || 0);
  }

  function recordActions(resource, id) {
    return '<button class="table-action" type="button" data-record-action="edit" data-resource="' +
      resource + '" data-id="' + id + '">Ubah</button> ' +
      '<button class="table-action" type="button" data-record-action="delete" data-resource="' +
      resource + '" data-id="' + id + '">Hapus</button>';
  }

  function renderMasterTables() {
    if (!masterData) return;
    const students = document.getElementById("master-students");
    const uniforms = document.getElementById("master-uniforms");
    const stocks = document.getElementById("master-stocks");
    const quotas = document.getElementById("master-quotas");

    renderDataTable(students, masterData.students.length
      ? '<table><thead><tr><th>NIM</th><th>Nama</th><th>Jurusan</th><th>Kelas</th><th>Angkatan</th><th>Aksi</th></tr></thead><tbody>' +
        masterData.students.map(function (student) {
          return '<tr><td>' + escapeHtml(student.nim) + '</td><td>' + escapeHtml(student.name) +
            '</td><td>' + escapeHtml(student.program) + '</td><td>' + escapeHtml(student.class) +
            '</td><td>' + escapeHtml(student.cohort) + '</td><td>' +
            recordActions("student", student.id) + '</td></tr>';
        }).join("") + '</tbody></table>'
      : '<div class="empty-state">Belum ada data mahasiswa.</div>');

    renderDataTable(uniforms, masterData.uniforms.length
      ? '<table><thead><tr><th>Nama seragam</th><th>Jenis</th><th>Untuk</th><th>Aksi</th></tr></thead><tbody>' +
        masterData.uniforms.map(function (uniform) {
          return '<tr><td>' + escapeHtml(uniform.name) + '</td><td>' + escapeHtml(uniform.type) +
            '</td><td>' + escapeHtml(uniform.gender) + '</td><td>' +
            recordActions("uniform", uniform.id) + '</td></tr>';
        }).join("") + '</tbody></table>'
      : '<div class="empty-state">Belum ada katalog seragam.</div>');

    renderDataTable(stocks, masterData.stocks.length
      ? '<table><thead><tr><th>Seragam</th><th>Ukuran</th><th>Stok</th><th>Status</th><th>Aksi</th></tr></thead><tbody>' +
        masterData.stocks.map(function (stock) {
          return '<tr><td>' + escapeHtml(stock.uniform) + '</td><td>' + escapeHtml(stock.size) +
            '</td><td>' + escapeHtml(stock.quantity) + '</td><td>' + escapeHtml(stock.status) +
            '</td><td>' + recordActions("stock", stock.id) +
            (stock.status === "Aktif" ? ' <button class="table-action" type="button" data-restock-id="' +
              stock.id + '">Restock</button>' : "") + '</td></tr>';
        }).join("") + '</tbody></table>'
      : '<div class="empty-state">Belum ada stok ukuran.</div>');

    renderDataTable(quotas, masterData.quotas.length
      ? '<table><thead><tr><th>Mahasiswa</th><th>Jurusan / Kelas</th><th>Seragam</th><th>Tahun ajaran</th><th>Total</th><th>Terpakai</th><th>Dipesan</th><th>Aksi</th></tr></thead><tbody>' +
        masterData.quotas.map(function (quota) {
          return '<tr><td>' + escapeHtml(quota.nim + " · " + quota.student) + '</td><td>' +
            escapeHtml(quota.program + " / " + quota.class) + '</td><td>' +
            escapeHtml(quota.uniform) + '</td><td>' + escapeHtml(quota.year) + '</td><td>' +
            escapeHtml(quota.total) + '</td><td>' + escapeHtml(quota.used) + '</td><td>' +
            escapeHtml(quota.reserved) + '</td><td>' + recordActions("quota", quota.id) +
            '</td></tr>';
        }).join("") + '</tbody></table>'
      : '<div class="empty-state">Belum ada jatah mahasiswa.</div>');
  }

  function populateSelect(select, items, placeholder, labelForItem) {
    select.replaceChildren(new Option(placeholder, ""));
    items.forEach(function (item) { select.add(new Option(labelForItem(item), String(item.id))); });
  }

  async function loadMasterData() {
    masterData = await api("api/manage.php");
    populateSelect(document.getElementById("master-stock-uniform"), masterData.uniforms,
      "Pilih seragam", function (uniform) { return uniform.name; });
    populateSelect(document.getElementById("master-quota-student"), masterData.students,
      "Pilih mahasiswa", function (student) { return student.nim + " · " + student.name; });
    populateSelect(document.getElementById("master-quota-uniform"), masterData.uniforms,
      "Pilih seragam", function (uniform) { return uniform.name; });
    populateSelect(document.getElementById("bulk-quota-uniform"), masterData.uniforms,
      "Pilih seragam", function (uniform) { return uniform.name; });
    populateSelect(document.getElementById("report-uniform"), masterData.uniforms,
      "Semua seragam", function (uniform) { return uniform.name; });
    document.getElementById("master-quota-year").value = masterData.academicYear;
    document.getElementById("bulk-quota-year").value = masterData.academicYear;
    renderMasterTables();
    renderAdminSummary();
  }

  function fillForm(form, record) {
    Object.keys(record).forEach(function (key) {
      const field = form.elements.namedItem(key);
      if (!field) return;
      if (field.type === "checkbox") field.checked = key === "active"
        ? record.status === "Aktif" || Boolean(record[key])
        : Boolean(record[key]);
      else field.value = record[key] == null ? "" : String(record[key]);
    });
    const activeField = form.elements.namedItem("active");
    if (activeField && record.status) activeField.checked = record.status === "Aktif";
    const password = form.elements.namedItem("password");
    if (password) password.value = "";
    form.scrollIntoView({ behavior: getScrollBehavior(), block: "center" });
  }

  async function saveMasterForm(form, action, messageId) {
    const message = document.getElementById(messageId);
    const submit = form.querySelector('button[type="submit"]');
    const fields = Object.fromEntries(new FormData(form).entries());
    if (form.elements.namedItem("active")) {
      fields.active = form.elements.namedItem("active").checked;
    }
    fields.id = fields.id ? Number(fields.id) : null;
    message.textContent = "";
    message.classList.remove("visible");
    if (action === "student.save" && fields.id === null &&
        (!fields.password || fields.password.length < 8)) {
      message.textContent = "Password minimal 8 karakter wajib untuk akun mahasiswa baru.";
      message.classList.add("visible");
      announceInlineNotification(message);
      return;
    }
    submit.disabled = true;
    try {
      await postJson("api/manage.php", Object.assign({ action: action }, fields));
      form.reset();
      message.textContent = "Data berhasil disimpan.";
      message.classList.add("visible");
      announceInlineNotification(message);
      await loadMasterData();
    } catch (error) {
      message.textContent = error.message;
      message.classList.add("visible");
      announceInlineNotification(message);
    } finally {
      submit.disabled = false;
    }
  }

  function editMasterRecord(resource, id) {
    if (!masterData) return;
    const mapping = {
      student: ["students", "student-master-form"],
      uniform: ["uniforms", "uniform-master-form"],
      stock: ["stocks", "stock-master-form"],
      quota: ["quotas", "quota-master-form"],
    }[resource];
    if (!mapping) return;
    const record = masterData[mapping[0]].find(function (item) {
      return Number(item.id) === Number(id);
    });
    if (record) fillForm(document.getElementById(mapping[1]), record);
  }

  async function deleteMasterRecord(resource, id) {
    let confirmed;
    if (window.Swal) {
      const answer = await window.Swal.fire({
        title: "Hapus data?",
        text: "Data yang masih digunakan transaksi tidak dapat dihapus.",
        icon: "warning",
        showCancelButton: true,
        confirmButtonText: "Hapus",
        cancelButtonText: "Batal",
      });
      confirmed = answer.isConfirmed;
    } else {
      confirmed = window.confirm("Hapus data ini? Data yang masih digunakan transaksi tidak dapat dihapus.");
    }
    if (!confirmed) return;
    try {
      await postJson("api/manage.php", { action: "delete", resource: resource, id: id });
      await loadMasterData();
      notify("Data dihapus", "", "success");
    } catch (error) {
      notify("Tidak dapat menghapus data", error.message, "error");
    }
  }

  function renderReport(data) {
    reportData = data;
    const summary = data.summary;
    const reportSummary = document.getElementById("report-summary");
    reportSummary.textContent =
      "Total " + summary.total + " · Menunggu " + summary.Menunggu +
      " · Disetujui " + summary.Disetujui + " · Diserahkan " + summary.Diserahkan +
      " · Ditolak " + summary.Ditolak;
    announceInlineNotification(reportSummary);
    const table = document.getElementById("report-table");
    renderDataTable(table, data.rows.length
      ? '<table><thead><tr><th>Tanggal pengajuan</th><th>Kode</th><th>NIM</th><th>Mahasiswa</th><th>Jurusan</th><th>Kelas</th><th>Seragam</th><th>Ukuran</th><th>Jumlah</th><th>Status</th><th>Catatan</th></tr></thead><tbody>' +
        data.rows.map(function (row) {
          return '<tr><td>' + escapeHtml(row.createdAt) + '</td><td>' + escapeHtml(row.code) +
            '</td><td>' + escapeHtml(row.nim) + '</td><td>' + escapeHtml(row.student) +
            '</td><td>' + escapeHtml(row.program) + '</td><td>' + escapeHtml(row.class) +
            '</td><td>' + escapeHtml(row.uniform) + '</td><td>' + escapeHtml(row.size) +
            '</td><td>' + escapeHtml(row.quantity) + '</td><td>' + statusBadge(row.status) +
            '</td><td>' + escapeHtml(row.note || "-") + '</td></tr>';
        }).join("") + '</tbody></table>'
      : '<div class="empty-state">Tidak ada data untuk filter laporan ini.</div>');

    const stockTable = document.getElementById("stock-report-table");
    renderDataTable(stockTable, data.stocks.length
      ? '<table><thead><tr><th>Seragam</th><th>Ukuran</th><th>Stok tersedia</th><th>Status</th><th>Peringatan</th></tr></thead><tbody>' +
        data.stocks.map(function (stock) {
          return '<tr><td>' + escapeHtml(stock.uniform) + '</td><td>' + escapeHtml(stock.size) +
            '</td><td>' + escapeHtml(stock.quantity) + '</td><td>' + escapeHtml(stock.status) +
            '</td><td>' + (stock.low ? "Stok menipis" : "—") + '</td></tr>';
        }).join("") + '</tbody></table>'
      : '<div class="empty-state">Belum ada data stok.</div>');
  }

  async function loadReport() {
    const form = document.getElementById("report-form");
    const params = new URLSearchParams();
    new FormData(form).forEach(function (value, key) {
      if (String(value).trim()) params.set(key, String(value).trim());
    });
    const query = params.toString();
    const result = await api("api/reports.php" + (query ? "?" + query : ""));
    renderReport(result);
  }

  function downloadReportCsv() {
    if (!reportData) {
      notify("Tampilkan laporan terlebih dahulu", "", "info");
      return;
    }
    const columns = [
      ["Tanggal pengajuan", "createdAt"], ["Tanggal penyerahan", "handedOverAt"],
      ["Kode booking", "code"], ["NIM", "nim"], ["Nama mahasiswa", "student"],
      ["Jurusan", "program"], ["Kelas", "class"], ["Seragam", "uniform"],
      ["Ukuran", "size"], ["Jumlah", "quantity"], ["Status", "status"], ["Catatan admin", "note"],
    ];
    const csvCell = function (value) {
      let text = String(value == null ? "" : value);
      if (/^[\t\r\n ]*[=+\-@]/.test(text)) text = "'" + text;
      return '"' + text.replace(/"/g, '""') + '"';
    };
    const rows = [columns.map(function (column) { return csvCell(column[0]); }).join(",")];
    reportData.rows.forEach(function (row) {
      rows.push(columns.map(function (column) { return csvCell(row[column[1]]); }).join(","));
    });
    const blob = new Blob(["\uFEFF" + rows.join("\r\n")], { type: "text/csv;charset=utf-8" });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.href = url;
    link.download = "laporan-distribusi-sigap.csv";
    link.click();
    window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
  }

  function renderAdminTable() {
    if (!requests.length) {
      adminTable.innerHTML = '<div class="empty-state">Belum ada pengajuan seragam.</div>';
      return;
    }
    renderDataTable(adminTable,
      '<table><thead><tr><th>Kode booking</th><th>NIM</th><th>Mahasiswa</th><th>Jurusan / Kelas</th><th>Seragam</th><th>Ukuran</th><th>Jumlah</th><th>Diajukan</th><th>Status</th><th>Catatan</th><th>Aksi</th></tr></thead><tbody>' +
      requests.map(function (request) {
        const item = findRequestItem(request);
        let actions = "";
        if (request.status === "Menunggu") {
          actions = '<button class="table-action" type="button" data-request-id="' +
            request.id + '" data-next-status="Disetujui">Setujui</button> ' +
            '<button class="table-action" type="button" data-request-id="' +
            request.id + '" data-next-status="Ditolak">Tolak</button>';
        } else if (request.status === "Disetujui") {
          actions = '<button class="table-action" type="button" data-request-id="' +
            request.id + '" data-next-status="Diserahkan">Konfirmasi serahkan</button>';
        }
        return '<tr><td>' + escapeHtml(request.code) + '</td><td>' +
          escapeHtml(request.student.nim) + '</td><td>' + escapeHtml(request.student.name) +
          '</td><td>' + escapeHtml(request.student.program + " / " + request.student.class) +
          '</td><td>' + escapeHtml(item.uniform || "-") + '</td><td>' +
          escapeHtml(item.size || "-") + '</td><td>' + escapeHtml(item.quantity || 0) +
          '</td><td>' + escapeHtml(request.createdAt || "-") + '</td><td>' +
          statusBadge(request.status) + '</td><td>' + escapeHtml(request.note || "-") +
          '</td><td>' + actions + '</td></tr>';
      }).join("") + '</tbody></table>');
  }

  async function loadRequests() {
    const data = await api("api/requests.php");
    requests = data.requests || [];
    if (currentUser && currentUser.role === "admin") renderAdminTable();
    else renderStudentTable();
  }

  async function showApp(user) {
    currentUser = user;
    authScreen.classList.add("hidden");
    appShell.classList.add("active");
    const isAdmin = user.role === "admin";
    appShell.dataset.role = isAdmin ? "admin" : "mahasiswa";
    adminNavLinks.forEach(function (link) { link.hidden = !isAdmin; });
    adminDashboard.classList.toggle("visible", isAdmin);
    studentDashboard.classList.toggle("visible", !isAdmin);
    document.getElementById("admin-welcome").textContent = user.name ? "Halo, " + user.name : "";
    document.getElementById("student-welcome").textContent = user.name ? "Halo, " + user.name : "";

    if (!isAdmin) {
      document.getElementById("full-name").value = user.name || "";
      document.getElementById("identity").value = user.identifier || "";
      document.getElementById("study-program").value = user.program || "";
      document.getElementById("student-class").value = user.class || "";
      document.getElementById("cohort").value = user.cohort || "";
      document.getElementById("gender").value = user.gender || "";
      document.getElementById("full-name").readOnly = true;
      document.getElementById("identity").readOnly = true;
      document.getElementById("study-program").disabled = true;
      document.getElementById("student-class").readOnly = true;
      document.getElementById("cohort").readOnly = true;
      document.getElementById("gender").disabled = true;
    }

    try {
      if (isAdmin) {
        await Promise.all([loadMasterData(), loadRequests()]);
        adminDashboard.scrollIntoView({ behavior: getScrollBehavior(), block: "start" });
      } else {
        await Promise.all([loadOptions(), loadRequests()]);
      }
    } catch (error) {
      if (isAdmin) {
        adminTable.innerHTML = '<div class="empty-state" role="alert">' +
          escapeHtml(error.message) + "</div>";
      } else {
        formMessage.textContent = error.message;
        formMessage.classList.add("visible");
        announceInlineNotification(formMessage);
      }
    }
  }

  authOptions.forEach(function (option) {
    option.addEventListener("click", function () {
      loginRole = option.dataset.loginRole;
      authOptions.forEach(function (item) {
        item.classList.toggle("active", item === option);
        item.setAttribute("aria-pressed", String(item === option));
      });
      loginUsernameLabel.textContent = loginRole === "admin" ? "Username" : "NIM";
      loginUsername.placeholder = loginRole === "admin" ? "Masukkan username" : "Masukkan NIM";
      loginUsername.value = "";
      loginPassword.value = "";
      setAuthMode("login");
      loginUsername.focus();
    });
  });

  registerToggle.addEventListener("click", function () { setAuthMode("register"); });
  loginToggle.addEventListener("click", function () { setAuthMode("login"); });

  loginForm.addEventListener("submit", async function (event) {
    event.preventDefault();
    loginMessage.textContent = "";
    const submit = loginForm.querySelector('button[type="submit"]');
    submit.disabled = true;
    try {
      const result = await postJson("api/auth.php", {
        action: "login",
        role: loginRole,
        identifier: loginUsername.value.trim(),
        password: loginPassword.value,
      });
      csrf = result.csrf;
      loginPassword.value = "";
      await showApp(result.user);
    } catch (error) {
      loginMessage.textContent = error.message;
      announceInlineNotification(loginMessage);
    } finally {
      submit.disabled = false;
    }
  });

  registerForm.addEventListener("submit", async function (event) {
    event.preventDefault();
    registerMessage.textContent = "";
    const fields = new FormData(registerForm);
    const submit = registerForm.querySelector('button[type="submit"]');
    submit.disabled = true;
    try {
      const result = await postJson("api/auth.php", {
        action: "register",
        nim: fields.get("nim").trim(),
        name: fields.get("name").trim(),
        program: fields.get("program"),
        cohort: fields.get("cohort").trim(),
        gender: fields.get("gender"),
        class: fields.get("class").trim(),
        password: fields.get("password"),
      });
      csrf = result.csrf;
      registerForm.reset();
      await showApp(result.user);
    } catch (error) {
      registerMessage.textContent = error.message;
      announceInlineNotification(registerMessage);
    } finally {
      submit.disabled = false;
    }
  });

  logoutButton.addEventListener("click", async function () {
    logoutButton.disabled = true;
    try {
      await postJson("api/auth.php", { action: "logout" });
      const anonymousSession = await api("api/auth.php");
      csrf = anonymousSession.csrf;
      registrationAllowed = Boolean(anonymousSession.registrationAllowed);
      registerToggle.hidden = !registrationAllowed;
      registerNotice.hidden = registrationAllowed;
      currentUser = null;
      requests = [];
      masterData = null;
      appShell.classList.remove("active");
      delete appShell.dataset.role;
      adminNavLinks.forEach(function (link) { link.hidden = true; });
      authScreen.classList.remove("hidden");
      loginForm.reset();
      registerForm.reset();
      loginRole = "mahasiswa";
      authOptions.forEach(function (option) {
        const selected = option.dataset.loginRole === loginRole;
        option.classList.toggle("active", selected);
        option.setAttribute("aria-pressed", String(selected));
      });
      loginUsernameLabel.textContent = "NIM";
      loginUsername.placeholder = "Masukkan NIM";
      setAuthMode("login");
    } catch (error) {
      notify("Gagal keluar", error.message, "error");
    } finally {
      logoutButton.disabled = false;
    }
  });

  uniformSelect.addEventListener("change", function () {
    sizeSelect.value = "";
    updateSizeOptions();
  });
  sizeSelect.addEventListener("change", updateSizeOptions);

  requestForm.addEventListener("submit", async function (event) {
    event.preventDefault();
    formMessage.textContent = "";
    if (!requestForm.reportValidity()) return;
    const stock = stockOptions.find(function (item) {
      return item.name === uniformSelect.value && item.size === sizeSelect.value;
    });
    const quota = stock ? getQuotaForStock(stock) : null;
    const quantity = Number(quantityInput.value);
    if (!stock || !quota || !stock.active || stock.hasActiveRequest ||
        quantity < 1 || quantity > Math.min(5, Number(stock.available), Number(quota.remaining))) {
      formMessage.textContent = "Pilih seragam dan ukuran dengan stok serta kuota yang mencukupi.";
      formMessage.classList.add("visible");
      announceInlineNotification(formMessage);
      return;
    }

    const submit = requestForm.querySelector('button[type="submit"]');
    submit.disabled = true;
    try {
      const result = await postJson("api/requests.php", {
        stockId: Number(stock.stockId),
        quotaId: Number(stock.quotaId),
        quantity: quantity,
      });
      formMessage.innerHTML = "<strong>Pengajuan berhasil dikirim.</strong> Kode booking: <b>" +
        escapeHtml(result.code) + "</b>. Simpan kode ini untuk melacak status.";
      formMessage.classList.add("visible");
      announceInlineNotification(formMessage);
      trackInput.value = result.code;
      uniformSelect.value = "";
      sizeSelect.value = "";
      quantityInput.value = "1";
      updateSizeOptions();
      await Promise.all([loadOptions(), loadRequests()]);
    } catch (error) {
      formMessage.textContent = error.message;
      formMessage.classList.add("visible");
      announceInlineNotification(formMessage);
    } finally {
      submit.disabled = false;
    }
  });

  trackForm.addEventListener("submit", function (event) {
    event.preventDefault();
    const code = trackInput.value.trim().toUpperCase();
    const request = requests.find(function (item) { return item.code.toUpperCase() === code; });
    if (!request) {
      trackResult.textContent = "Kode tidak ditemukan pada akun ini. Pastikan kode benar dan muat ulang daftar pengajuan.";
    } else {
      const item = findRequestItem(request);
      trackResult.innerHTML = "Pengajuan <strong>" + escapeHtml(request.code) + "</strong><br>Status: <strong>" +
        escapeHtml(statusLabel(request.status)) + "</strong><br>Seragam: " +
        escapeHtml(item.uniform || "-") + " · ukuran " + escapeHtml(item.size || "-") +
        " · jumlah " + escapeHtml(item.quantity || 0) + "<br>Catatan admin: " +
        escapeHtml(request.note || "—");
    }
    trackResult.classList.add("visible");
    announceInlineNotification(trackResult);
  });

  studentTable.addEventListener("click", function (event) {
    const button = event.target.closest("[data-print-booking]");
    if (!button) return;
    const request = requests.find(function (item) { return item.code === button.dataset.printBooking; });
    if (request && request.status === "Disetujui") printBooking(request);
  });

  adminTable.addEventListener("click", async function (event) {
    const button = event.target.closest("[data-request-id]");
    if (!button) return;
    const status = button.dataset.nextStatus;
    let note = "";
    if (status === "Ditolak") {
      if (window.Swal) {
        const result = await window.Swal.fire({
          title: "Alasan penolakan",
          input: "textarea",
          inputLabel: "Catatan wajib disampaikan kepada mahasiswa",
          inputPlaceholder: "Tuliskan alasan penolakan...",
          inputAttributes: { maxlength: 2000 },
          showCancelButton: true,
          confirmButtonText: "Tolak pengajuan",
          cancelButtonText: "Batal",
          inputValidator: function (value) { return value && value.trim() ? undefined : "Alasan penolakan wajib diisi."; },
        });
        if (!result.isConfirmed) return;
        note = result.value.trim();
      } else {
        note = window.prompt("Alasan penolakan wajib diisi:") || "";
        if (!note.trim()) return;
      }
    }
    if (status === "Diserahkan") {
      let confirmed = window.confirm("Konfirmasi penyerahan fisik? Stok dan kuota akan diperbarui.");
      if (window.Swal) {
        const result = await window.Swal.fire({
          title: "Konfirmasi penyerahan?",
          text: "Stok dan kuota akan diperbarui secara atomik.",
          icon: "warning",
          showCancelButton: true,
          confirmButtonText: "Serahkan",
          cancelButtonText: "Batal",
        });
        confirmed = result.isConfirmed;
      }
      if (!confirmed) return;
    }
    button.disabled = true;
    try {
      await api("api/requests.php", {
        method: "PATCH",
        body: JSON.stringify({
          requestId: Number(button.dataset.requestId),
          status: status,
          note: note,
          csrf: csrf,
        }),
      });
      await Promise.all([loadRequests(), loadMasterData()]);
      notify("Status pengajuan diperbarui", "", "success");
    } catch (error) {
      notify("Tidak dapat memperbarui pengajuan", error.message, "error");
      button.disabled = false;
    }
  });

  refreshAdmin.addEventListener("click", async function () {
    refreshAdmin.disabled = true;
    try {
      await Promise.all([loadRequests(), loadMasterData()]);
    } catch (error) {
      adminTable.innerHTML = '<div class="empty-state" role="alert">' +
        escapeHtml(error.message) + "</div>";
    } finally {
      refreshAdmin.disabled = false;
    }
  });

  adminMaster.addEventListener("click", async function (event) {
    const restockButton = event.target.closest("[data-restock-id]");
    if (restockButton) {
      const amount = window.prompt("Jumlah stok yang ditambahkan:", "1");
      if (amount === null) return;
      const value = Number(amount);
      if (!Number.isInteger(value) || value < 1 || value > 100000) {
        notify("Jumlah restock tidak valid", "Masukkan bilangan bulat antara 1 dan 100.000.", "error");
        return;
      }
      restockButton.disabled = true;
      try {
        await postJson("api/manage.php", { action: "stock.restock", id: Number(restockButton.dataset.restockId), amount: value });
        await loadMasterData();
        notify("Restock berhasil", "", "success");
      } catch (error) {
        notify("Restock gagal", error.message, "error");
        restockButton.disabled = false;
      }
      return;
    }
    const button = event.target.closest("[data-record-action]");
    if (!button) return;
    const resource = button.dataset.resource;
    const id = Number(button.dataset.id);
    if (button.dataset.recordAction === "edit") editMasterRecord(resource, id);
    if (button.dataset.recordAction === "delete") await deleteMasterRecord(resource, id);
  });

  document.getElementById("refresh-master").addEventListener("click", async function () {
    try {
      await Promise.all([loadMasterData(), loadRequests()]);
    } catch (error) {
      notify("Gagal memuat data", error.message, "error");
    }
  });

  [
    ["student-master-form", "student.save", "student-master-message"],
    ["uniform-master-form", "uniform.save", "uniform-master-message"],
    ["stock-master-form", "stock.save", "stock-master-message"],
    ["quota-master-form", "quota.save", "quota-master-message"],
  ].forEach(function (entry) {
    document.getElementById(entry[0]).addEventListener("submit", function (event) {
      event.preventDefault();
      saveMasterForm(event.currentTarget, entry[1], entry[2]);
    });
  });

  document.getElementById("student-import-form").addEventListener("submit", async function (event) {
    event.preventDefault();
    const form = event.currentTarget;
    const message = document.getElementById("student-import-message");
    const button = form.querySelector('button[type="submit"]');
    message.textContent = "";
    button.disabled = true;
    try {
      const result = await apiForm("api/import_students.php", new FormData(form));
      message.textContent = "Impor berhasil: " + result.inserted + " mahasiswa ditambahkan.";
      message.classList.add("visible");
      announceInlineNotification(message);
      form.reset();
      await loadMasterData();
    } catch (error) {
      message.textContent = error.message;
      message.classList.add("visible");
      announceInlineNotification(message);
    } finally {
      button.disabled = false;
    }
  });

  document.getElementById("quota-bulk-form").addEventListener("submit", async function (event) {
    event.preventDefault();
    const form = event.currentTarget;
    const message = document.getElementById("quota-bulk-message");
    const fields = Object.fromEntries(new FormData(form).entries());
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    message.textContent = "";
    try {
      const result = await postJson("api/manage.php", Object.assign({ action: "quota.generate" }, fields));
      message.textContent = result.message + " Dibuat: " + result.created + ", dilewati: " + result.skipped + ".";
      message.classList.add("visible");
      announceInlineNotification(message);
      await loadMasterData();
    } catch (error) {
      message.textContent = error.message;
      message.classList.add("visible");
      announceInlineNotification(message);
    } finally {
      button.disabled = false;
    }
  });

  document.getElementById("report-form").addEventListener("submit", async function (event) {
    event.preventDefault();
    try {
      await loadReport();
    } catch (error) {
      document.getElementById("report-table").innerHTML =
        '<div class="empty-state" role="alert">' + escapeHtml(error.message) + "</div>";
    }
  });

  document.getElementById("print-report").addEventListener("click", function () {
    const instances = Array.from(document.querySelectorAll("#report-table table, #stock-report-table table"))
      .map(function (table) {
        const instance = dataTableInstances.get(table);
        return instance ? { instance: instance, pageLength: instance.page.len() } : null;
      })
      .filter(Boolean);
    instances.forEach(function (entry) { entry.instance.page.len(-1).draw(); });
    const restore = function () {
      instances.forEach(function (entry) { entry.instance.page.len(entry.pageLength).draw(); });
    };
    window.addEventListener("afterprint", restore, { once: true });
    window.setTimeout(function () {
      window.print();
      window.setTimeout(restore, 5000);
    }, 50);
  });
  document.getElementById("export-report-csv").addEventListener("click", downloadReportCsv);

  soundEnabled = readSoundPreference();
  updateSoundControls();
  soundToggleButtons.forEach(function (button) {
    button.addEventListener("click", function () {
      soundEnabled = !soundEnabled;
      if (!soundEnabled) queuedNotificationSounds = 0;
      saveSoundPreference();
      updateSoundControls();
      resumeNotificationAudio();
    });
  });
  document.addEventListener("pointerdown", resumeNotificationAudio, { passive: true });
  document.addEventListener("keydown", resumeNotificationAudio);
  observeInlineNotifications();

  async function initialize() {
    try {
      const result = await api("api/auth.php");
      csrf = result.csrf;
      registrationAllowed = Boolean(result.registrationAllowed);
      registerToggle.hidden = !registrationAllowed;
      registerNotice.hidden = registrationAllowed;
      if (result.authenticated) await showApp(result.user);
    } catch (error) {
      loginMessage.textContent = error.message +
        " Pastikan website dijalankan melalui hosting PHP, bukan dibuka langsung sebagai file.";
      announceInlineNotification(loginMessage);
    }
  }

  initialize();
}());
