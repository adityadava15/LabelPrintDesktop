/**
 * Studio UI JavaScript
 * Manages Header Printer Status, Keyboard Shortcuts (Enter, F12),
 * and Studio Interactions.
 */
(function (global) {
  "use strict";

  var LOADING_STORAGE_KEY = "app_pending_swirl_loading";

  function showAppLoadingScreen(label, persistType) {
    if (persistType) {
      try {
        sessionStorage.setItem(LOADING_STORAGE_KEY, String(persistType));
      } catch (e) {}
    }
    var el = document.getElementById("appGlobalLoadingScreen");
    if (el) {
      if (label) {
        el.setAttribute("aria-label", String(label));
      }
      el.classList.remove("is-hidden");
    }
  }

  function hideAppLoadingScreen() {
    try {
      sessionStorage.removeItem(LOADING_STORAGE_KEY);
    } catch (e) {}
    var el = document.getElementById("appGlobalLoadingScreen");
    if (el) {
      el.classList.add("is-hidden");
    }
  }

  function isSamePrinter(a, b) {
    if (!a || !b) return false;
    return String(a).trim().toLowerCase() === String(b).trim().toLowerCase();
  }

  function updateStudioPrinterStatus() {
    fetch("api_printers.php?action=list&t=" + Date.now())
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data && data.success && Array.isArray(data.printers)) {
          var serverAppDef = (data.app_default_printer || "").trim();
          var localAppDef = "";
          var pref = "";
          try {
            localAppDef = (localStorage.getItem("app_default_printer") || "").trim();
            pref = (localStorage.getItem("preferred_printer") || "").trim();
          } catch (e) {}

          var appDef = serverAppDef || localAppDef;
          if (serverAppDef) {
            try {
              localStorage.setItem("app_default_printer", serverAppDef);
              localStorage.setItem("preferred_printer", serverAppDef);
            } catch (e) {}
          } else if (localAppDef) {
            var fd = new FormData();
            fd.append("action", "set_app_default");
            fd.append("name", localAppDef);
            fetch("api_printers.php", { method: "POST", body: fd }).catch(function () {});
          }

          var activeP = null;
          if (appDef) {
            activeP = data.printers.find(function (p) { return isSamePrinter(p.name, appDef); });
          }
          if (!activeP && pref) {
            activeP = data.printers.find(function (p) { return isSamePrinter(p.name, pref); });
          }
          if (!activeP) {
            activeP = data.printers.find(function (p) { return p.is_default || p.is_windows_default; }) || data.printers[0];
          }
          if (activeP) {
            currentActivePrinterName = activeP.name;
            var isReady = activeP.is_ready;
            var port = activeP.port || "USB001";
            var statusStr = activeP.status || (isReady ? "Ready" : "Offline");
            var isAppDefaultActive = !!(appDef && isSamePrinter(activeP.name, appDef));
            var defaultBadge = isAppDefaultActive ? " ★ Default" : "";
            var txt = "Printer: " + activeP.name + " (" + statusStr + ")" + defaultBadge + " | Port: " + port;
            var fullTxt = "● Printer: " + activeP.name + defaultBadge + " | Status: " + statusStr + " | Port: " + port;

            var el1 = document.getElementById("headerPrinterStatusText");
            var el2 = document.getElementById("headerPrinterSubText");
            var dot1 = document.getElementById("headerPrinterDot");
            var dot2 = document.getElementById("headerPrinterSubDot");

            if (el1) el1.textContent = txt;
            if (el2) el2.textContent = fullTxt;
            if (dot1) dot1.className = "studio-printer-dot" + (isReady ? "" : " offline");
            if (dot2) dot2.className = "studio-printer-dot" + (isReady ? "" : " offline");
          }
        }
      })
      .catch(function (e) {
        console.warn("Studio printer status fetch error:", e);
      });
  }

  function initStudioEvents() {
    updateStudioPrinterStatus();

    // 1. Click on Header Printer Status opens Printer Settings Modal
    var box = document.getElementById("headerPrinterStatusBox");
    if (box) {
      box.addEventListener("click", function () {
        openPrinterStudioSettings();
      });
    }

    var subBar = document.querySelector(".studio-subbar");
    if (subBar) {
      subBar.addEventListener("click", function () {
        openPrinterStudioSettings();
      });
    }

    // 2. Button Pengaturan Printer [F12]
    var btnSettings = document.getElementById("btnStudioPrinterSettings");
    if (btnSettings) {
      btnSettings.addEventListener("click", function () {
        openPrinterStudioSettings();
      });
    }

    // 3. Button CETAK SEKARANG [Enter]
    var btnPrintNow = document.getElementById("btnStudioPrintNow");
    if (btnPrintNow) {
      btnPrintNow.addEventListener("click", function () {
        var form = document.getElementById("printForm");
        var legacyPrintBtn = document.getElementById("printBtn");
        if (legacyPrintBtn) {
          legacyPrintBtn.click();
        } else if (form) {
          form.submit();
        }
      });
    }

    // 4. Button Batal
    var btnCancel = document.getElementById("btnStudioCancel");
    if (btnCancel) {
      btnCancel.addEventListener("click", function () {
        var currentUrl = new URL(window.location.href);
        currentUrl.searchParams.delete("batch_id");
        currentUrl.searchParams.delete("batch_id_np");
        window.location.href = currentUrl.toString();
      });
    }

    // 5. Keyboard shortcuts: Enter to print, F12 for printer settings
    window.addEventListener("keydown", function (e) {
      // Jangan jalankan shortcut halaman utama jika modal Print / Safety sedang terbuka
      var printModal = document.getElementById("appPrintModalOverlay");
      var safetyModal = document.getElementById("appPrintSafetyModalOverlay");
      if ((printModal && printModal.classList.contains("is-open")) ||
          (safetyModal && safetyModal.classList.contains("is-open"))) {
        return;
      }
      // Don't intercept if an input or select is focused
      if (e.target.matches("input, textarea, select")) {
        return;
      }
      if (e.key === "Enter") {
        if (btnPrintNow && !btnPrintNow.disabled) {
          e.preventDefault();
          btnPrintNow.click();
        }
      } else if (e.key === "F12") {
        e.preventDefault();
        openPrinterStudioSettings();
      }
    });

    // 6. Theme Toggle Logic
    var themeBtn = document.getElementById("themeToggleBtn");
    var themeIcon = document.getElementById("themeToggleIcon");
    var themeText = document.getElementById("themeToggleText");
    var storageKey = "uiThemeMode";

    function applyStudioTheme(theme) {
      var isLight = theme === "light";
      document.body.classList.toggle("light-theme", isLight);
      if (themeIcon) themeIcon.innerHTML = isLight ? "&#127769;" : "&#9728;&#65039;";
      if (themeText) themeText.textContent = isLight ? "Dark Mode" : "Light Mode";
      if (themeBtn) themeBtn.setAttribute("aria-pressed", isLight ? "true" : "false");
    }

    var currentTheme = "dark";
    try {
      var saved = localStorage.getItem(storageKey);
      if (saved === "light" || saved === "dark") {
        currentTheme = saved;
      }
    } catch (e) {}

    applyStudioTheme(currentTheme);

    if (themeBtn) {
      themeBtn.addEventListener("click", function () {
        currentTheme = currentTheme === "light" ? "dark" : "light";
        applyStudioTheme(currentTheme);
        try {
          localStorage.setItem(storageKey, currentTheme);
        } catch (e) {}
      });
    }

    // 7. Work Order and Batch dropdown change listeners
    var woSelect = document.getElementById("studioWoSelect");
    if (woSelect) {
      woSelect.addEventListener("change", function () {
        var val = this.value;
        var currentUrl = new URL(window.location.href);
        if (val) {
          currentUrl.searchParams.set("wo", val);
          currentUrl.searchParams.delete("batch_id");
        } else {
          currentUrl.searchParams.delete("wo");
          currentUrl.searchParams.delete("batch_id");
        }
        window.location.href = currentUrl.toString();
      });
    }

    var batchSelect = document.getElementById("studioBatchSelect");
    if (batchSelect) {
      batchSelect.addEventListener("change", function () {
        var val = this.value;
        showAppLoadingScreen("Memuat data batch...", "batch");
        var currentUrl = new URL(window.location.href);
        if (val) {
          currentUrl.searchParams.set("batch_id", val);
        } else {
          currentUrl.searchParams.delete("batch_id");
        }
        window.location.href = currentUrl.toString();
      });
    }

    var npWoSelect = document.getElementById("studioNpWoSelect");
    if (npWoSelect) {
      npWoSelect.addEventListener("change", function () {
        var val = this.value;
        var currentUrl = new URL(window.location.href);
        currentUrl.searchParams.set("menu", "nameplate");
        if (val) {
          currentUrl.searchParams.set("wo_np", val);
        } else {
          currentUrl.searchParams.delete("wo_np");
        }
        currentUrl.searchParams.delete("batch_id_np");
        window.location.href = currentUrl.toString();
      });
    }

    var npBatchSelect = document.getElementById("studioNpBatchSelect") || document.querySelector('select[name="batch_id_np"]');
    if (npBatchSelect) {
      npBatchSelect.addEventListener("change", function () {
        var val = this.value;
        showAppLoadingScreen("Memuat data batch nameplate...", "batch");
        if (this.id === "studioNpBatchSelect") {
          var currentUrl = new URL(window.location.href);
          currentUrl.searchParams.set("menu", "nameplate");
          if (val) {
            currentUrl.searchParams.set("batch_id_np", val);
          } else {
            currentUrl.searchParams.delete("batch_id_np");
          }
          var prodDateEl = document.getElementById("npProdDateInput");
          if (prodDateEl && prodDateEl.value) {
            currentUrl.searchParams.set("prod_date_np", prodDateEl.value);
          }
          window.location.href = currentUrl.toString();
        }
      });
    }
  }

  function openPrinterStudioSettings() {
    if (window.AppPrinter && typeof window.AppPrinter.open === "function") {
      window.AppPrinter.open({
        title: "Pengaturan Printer Studio",
        badge: "Standar",
        totalLabels: 1,
        totalPages: 1
      });
    }
  }

  function escapeHtml(str) {
    return String(str == null ? "" : str)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  function formatStickerDate(dateVal, isEv) {
    var d = null;
    if (dateVal && /^\d{4}-\d{2}-\d{2}$/.test(String(dateVal).trim())) {
      var parts = String(dateVal).trim().split("-");
      d = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
    }
    if (!d || isNaN(d.getTime())) {
      d = new Date();
    }
    var dd = String(d.getDate()).padStart(2, "0");
    var mm = String(d.getMonth() + 1).padStart(2, "0");
    var yyyy = String(d.getFullYear());
    return isEv ? (dd + "-" + mm + "-" + yyyy.slice(-2)) : (dd + "-" + mm + "-" + yyyy);
  }

  function buildStickerCustomText(opts, isSample) {
    var isEv = !!(opts && opts.isEv);
    var typeEl = document.getElementById(isEv ? "evTypeNameSelect" : "typeMeterSelect");
    var dateEl = document.getElementById("printDateInput");
    var typeText = (opts && typeof opts.typeText === "string")
      ? opts.typeText.trim()
      : (typeEl ? String(typeEl.value || "").trim() : "");
    var dateVal = (opts && typeof opts.dateValue === "string" && opts.dateValue)
      ? opts.dateValue
      : (dateEl ? String(dateEl.value || "") : "");
    var batchLabel = (opts && opts.batchLabel) ? String(opts.batchLabel).trim() : "Batch";
    var dateStr = formatStickerDate(dateVal, isEv);

    if (isSample) {
      var sampleType = typeText || (isEv ? "EV CHARGER" : "HXE310");
      var sampleBatch = (batchLabel && batchLabel !== "Batch") ? batchLabel : "Batch 1";
      return isEv ? (sampleType + " " + dateStr) : (sampleType + " " + dateStr + " " + sampleBatch);
    }

    if (isEv) {
      return [typeText, dateStr].filter(Boolean).join(" ");
    }
    return [typeText, dateStr, batchLabel].filter(Boolean).join(" ");
  }

  function renderStudioStickerPreview(opts) {
    opts = opts || {};
    var container = opts.container || document.getElementById("studioPreviewCanvas");
    if (!container) return;

    var totalTextEl = opts.totalTextEl || document.getElementById("studioPreviewTotalText");
    var numbers = Array.isArray(opts.numbers) ? opts.numbers.map(String) : [];
    var isEv = !!opts.isEv;
    var batchLabel = opts.batchLabel ? String(opts.batchLabel).trim() : "Batch";
    var isLocked = !!opts.isLocked;
    var isSample = numbers.length === 0;

    if (totalTextEl && !isLocked) {
      if (isSample) {
        totalTextEl.textContent = "Total: 0 Labels (Pilih Batch)";
      } else {
        totalTextEl.textContent = "Total: " + numbers.length + " Labels (Ready)";
      }
    }

    var customText = buildStickerCustomText(opts, isSample);
    var totalPages = 1;
    var sheets = [];
    var skippedPages = 0;
    var skippedLabels = 0;

    if (isSample) {
      sheets.push({
        pageNum: 1,
        isSample: true,
        items: [
          "6003149566", "6003149567", "6003149568",
          "6003149569", "6003149570", "6003149571",
          "6003149572", "6003149573", "6003149574"
        ]
      });
    } else {
      totalPages = Math.ceil(numbers.length / 9);
      var firstItems = numbers.slice(0, 9);
      sheets.push({
        pageNum: 1,
        isSample: false,
        items: firstItems
      });

      if (totalPages === 2) {
        sheets.push({
          pageNum: 2,
          isSample: false,
          items: numbers.slice(9)
        });
      } else if (totalPages >= 3) {
        var lastStartIdx = (totalPages - 1) * 9;
        var lastItems = numbers.slice(lastStartIdx);
        skippedPages = totalPages - 2;
        skippedLabels = Math.max(0, numbers.length - firstItems.length - lastItems.length);
        sheets.push({
          pageNum: totalPages,
          isSample: false,
          items: lastItems
        });
      }
    }

    var html = '<div class="studio-sticker-preview-list">';
    var svgTasks = [];

    for (var s = 0; s < sheets.length; s++) {
      if (s === 1 && skippedPages > 0) {
        html += '<div class="studio-sheet-divider">&bull;&bull;&bull; ' +
          skippedPages + ' halaman di antara awal &amp; akhir (' + skippedLabels + ' label) &bull;&bull;&bull;</div>';
      }

      var sheet = sheets[s];
      var badgeHtml = sheet.isSample
        ? 'Contoh Halaman <span class="studio-sheet-page-num">1</span> dari 1'
        : 'Halaman <span class="studio-sheet-page-num">' + sheet.pageNum + '</span> dari ' + totalPages;

      html += '<div class="studio-sheet-card">';
      html += '  <div class="studio-sheet-card-header">';
      html += '    <span class="studio-sheet-page-badge">' + badgeHtml + '</span>';
      html += '    <span class="studio-sheet-meta">' + sheet.items.length + ' label</span>';
      html += '  </div>';
      html += '  <div class="studio-sheet-paper">';
      html += '    <div class="studio-sheet-grid">';

      for (var c = 0; c < 9; c++) {
        if (c < sheet.items.length) {
          var code = sheet.items[c];
          var svgId = "studio_sheet_bc_" + s + "_" + c;
          svgTasks.push({ id: svgId, code: code });
          html += '<div class="studio-sheet-cell">';
          html += '  <div class="studio-sheet-svg-wrap"><svg id="' + svgId + '"></svg></div>';
          if (isEv) {
            html += '  <div class="studio-sheet-ev-line">';
            html += '    <span class="studio-sheet-ev-code">' + escapeHtml(code) + '</span>';
            html += '    <span class="studio-sheet-ev-batch">' + escapeHtml(batchLabel) + '</span>';
            html += '  </div>';
          } else {
            html += '  <div class="studio-sheet-code">' + escapeHtml(code) + '</div>';
          }
          html += '  <div class="studio-sheet-custom">' + escapeHtml(customText) + '</div>';
          html += '</div>';
        } else {
          html += '<div class="studio-sheet-cell is-empty"></div>';
        }
      }

      html += '    </div>';
      html += '  </div>';
      html += '</div>';
    }

    html += '</div>';
    container.innerHTML = html;

    if (typeof global.JsBarcode === "function") {
      for (var t = 0; t < svgTasks.length; t++) {
        var task = svgTasks[t];
        var svgEl = document.getElementById(task.id);
        if (!svgEl) continue;
        try {
          global.JsBarcode(svgEl, task.code, {
            format: "CODE128",
            displayValue: false,
            height: 40,
            width: 1.8,
            margin: 0
          });
          svgEl.setAttribute("shape-rendering", "crispEdges");
          svgEl.setAttribute("preserveAspectRatio", "none");
        } catch (e) {}
      }
    }

    // Auto-fit single-line custom text agar tidak terpotong "..." di preview online
    container.querySelectorAll(".studio-sheet-custom").forEach(function (el) {
      if (!el.textContent) return;
      el.style.fontSize = "8px";
      var maxW = el.clientWidth || 150;
      var ratio = el.scrollWidth > maxW ? (maxW / el.scrollWidth) : 1;
      if (ratio < 1) {
        el.style.fontSize = Math.max(5.5, (8 * ratio)).toFixed(2) + "px";
      }
    });
  }

  function bindStudioStickerPreview(initialOpts) {
    var state = Object.assign({}, initialOpts || {});
    renderStudioStickerPreview(state);

    var typeEl = document.getElementById(state.isEv ? "evTypeNameSelect" : "typeMeterSelect");
    var dateEl = document.getElementById("printDateInput");

    function refreshCustomTextOnly() {
      var isSample = !Array.isArray(state.numbers) || state.numbers.length === 0;
      var text = buildStickerCustomText(state, isSample);
      var container = state.container || document.getElementById("studioPreviewCanvas");
      if (!container) return;
      container.querySelectorAll(".studio-sheet-custom").forEach(function (el) {
        el.textContent = text;
        el.style.fontSize = "8px";
        var maxW = el.clientWidth || 150;
        if (el.scrollWidth > maxW) {
          el.style.fontSize = Math.max(5.5, (8 * (maxW / el.scrollWidth))).toFixed(2) + "px";
        }
      });
    }

    if (typeEl) {
      typeEl.addEventListener("change", refreshCustomTextOnly);
    }
    if (dateEl) {
      dateEl.addEventListener("input", refreshCustomTextOnly);
      dateEl.addEventListener("change", refreshCustomTextOnly);
    }

    return {
      updateNumbers: function (newNumbers) {
        state.numbers = Array.isArray(newNumbers) ? newNumbers.map(String) : [];
        renderStudioStickerPreview(state);
      }
    };
  }

  function initEvChargerRange(opts) {
    if (!opts) return;
    var startInput = document.getElementById("evStartNumber");
    var endInput = document.getElementById("evEndNumber");
    var qtyInput = document.getElementById("evPrintQty");
    if (!startInput || !endInput || !qtyInput) return;

    var estimateEl = document.getElementById("evSheetsEstimate");
    var allNumbers = Array.isArray(opts.allNumbers) ? opts.allNumbers.map(String) : [];
    var unprintedNumbers = Array.isArray(opts.unprintedNumbers) ? opts.unprintedNumbers.map(String) : [];
    var allowPrinted = !!opts.allowPrinted;
    var onRangeChange = typeof opts.onRangeChange === "function" ? opts.onRangeChange : null;

    var unprintedLookup = Object.create(null);
    for (var u = 0; u < unprintedNumbers.length; u++) {
      unprintedLookup[unprintedNumbers[u]] = true;
    }

    function getRangeListFromStart(startVal) {
      var sIdx = allNumbers.indexOf(startVal);
      if (sIdx === -1) {
        if (!allowPrinted) {
          var uIdx = unprintedNumbers.indexOf(startVal);
          if (uIdx !== -1) return unprintedNumbers.slice(uIdx);
        }
        return [];
      }
      if (allowPrinted) {
        return allNumbers.slice(sIdx);
      }
      if (!unprintedLookup[startVal]) {
        return [];
      }
      var contiguous = [];
      for (var i = sIdx; i < allNumbers.length; i++) {
        if (!unprintedLookup[allNumbers[i]]) break;
        contiguous.push(allNumbers[i]);
      }
      return contiguous;
    }

    function updateEstimate(qty) {
      var sheets = qty > 0 ? Math.ceil(qty / 9) : 0;
      if (estimateEl) {
        estimateEl.textContent = sheets + " Lembar";
      }
    }

    function notifyRangeChange(selectedNumbers) {
      if (onRangeChange && Array.isArray(selectedNumbers)) {
        onRangeChange(selectedNumbers);
      }
    }

    function applyQuantity(rawQty, clampInput) {
      var qty = parseInt(rawQty, 10);
      if (isNaN(qty) || qty < 1) {
        updateEstimate(0);
        if (clampInput) {
          qty = 1;
          qtyInput.value = "1";
        } else {
          return;
        }
      }
      var startVal = startInput.value.trim();
      var list = getRangeListFromStart(startVal);
      if (list.length === 0) {
        updateEstimate(qty);
        return;
      }
      var maxAvail = list.length;
      qtyInput.max = String(maxAvail);
      var effectiveQty = Math.min(qty, maxAvail);
      endInput.value = list[effectiveQty - 1];
      updateEstimate(effectiveQty);
      if (clampInput && qty > maxAvail) {
        qtyInput.value = String(effectiveQty);
      }
      notifyRangeChange(list.slice(0, effectiveQty));
    }

    function syncQtyFromRange() {
      var startVal = startInput.value.trim();
      var endVal = endInput.value.trim();
      var list = getRangeListFromStart(startVal);
      if (list.length === 0) return;
      qtyInput.max = String(list.length);
      var endIdx = list.indexOf(endVal);
      if (endIdx !== -1) {
        var count = endIdx + 1;
        qtyInput.value = String(count);
        updateEstimate(count);
        notifyRangeChange(list.slice(0, count));
      }
    }

    qtyInput.addEventListener("input", function () {
      applyQuantity(this.value, false);
    });
    qtyInput.addEventListener("change", function () {
      applyQuantity(this.value, true);
    });
    startInput.addEventListener("input", syncQtyFromRange);
    endInput.addEventListener("input", syncQtyFromRange);

    var btnQuickAll = document.getElementById("btnEvQuickAll");
    if (btnQuickAll) {
      btnQuickAll.addEventListener("click", function () {
        if (unprintedNumbers.length === 0) return;
        startInput.value = unprintedNumbers[0];
        var list = getRangeListFromStart(unprintedNumbers[0]);
        if (list.length > 0) {
          endInput.value = list[list.length - 1];
          qtyInput.max = String(list.length);
          qtyInput.value = String(list.length);
          updateEstimate(list.length);
          notifyRangeChange(list);
        }
      });
    }

    [
      { id: "btnEvQuickHalfSet", qty: 20 },
      { id: "btnEvQuickSet", qty: 40 },
      { id: "btnEvQuick2Set", qty: 80 }
    ].forEach(function (cfg) {
      var btn = document.getElementById(cfg.id);
      if (!btn) return;
      btn.addEventListener("click", function () {
        qtyInput.value = String(cfg.qty);
        applyQuantity(cfg.qty, true);
      });
    });
  }

  global.showAppLoadingScreen = showAppLoadingScreen;
  global.hideAppLoadingScreen = hideAppLoadingScreen;
  global.updateStudioPrinterStatus = updateStudioPrinterStatus;
  global.openPrinterStudioSettings = openPrinterStudioSettings;
  global.renderStudioStickerPreview = renderStudioStickerPreview;
  global.bindStudioStickerPreview = bindStudioStickerPreview;
  global.initEvChargerRange = initEvChargerRange;

  window.addEventListener("load", function () {
    var el = document.getElementById("appGlobalLoadingScreen");
    if (!el) return;
    var isPendingPrint = el.getAttribute("data-pending-print") === "1";
    if (isPendingPrint) {
      setTimeout(function () {
        var modalOverlay = document.getElementById("appPrintModalOverlay");
        if (!modalOverlay || !modalOverlay.classList.contains("is-open")) {
          hideAppLoadingScreen();
        }
      }, 4000);
      return;
    }
    setTimeout(function () {
      requestAnimationFrame(hideAppLoadingScreen);
    }, 80);
  });

  window.addEventListener("pageshow", function (event) {
    if (event.persisted) {
      hideAppLoadingScreen();
    }
  });

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initStudioEvents);
  } else {
    initStudioEvents();
  }
})(window);
