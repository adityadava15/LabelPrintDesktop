(function () {
  "use strict";

  var root = document.getElementById("monitoringDashboardRoot");
  if (!root) return;

  var DONUT_RADIUS = 23;
  var DONUT_CIRCUMFERENCE = 2 * Math.PI * DONUT_RADIUS;

  var state = {
    data: null,
    activeSlideId: "pcb-barcode",
    searchQuery: "",
    selectedBatch: "",
    modalTarget: null,
    isLoading: false,
    isSplitting: false
  };

  var el = {
    pageTitle: document.getElementById("mrPageTitle"),
    pageSubtitle: document.getElementById("mrPageSubtitle"),
    slideSwitcher: document.getElementById("mrSlideSwitcher"),
    refreshBtn: document.getElementById("mrRefreshBtn"),

    donutArc: document.getElementById("mrDonutArc"),
    donutPercent: document.getElementById("mrDonutPercent"),
    summaryRemaining: document.getElementById("mrSummaryRemaining"),
    summaryTotal: document.getElementById("mrSummaryTotal"),
    summaryActiveBadge: document.getElementById("mrSummaryActiveBadge"),
    summaryActiveWo: document.getElementById("mrSummaryActiveWo"),
    summaryActiveSub: document.getElementById("mrSummaryActiveSub"),
    summaryPendingBadge: document.getElementById("mrSummaryPendingBadge"),
    summaryPendingWo: document.getElementById("mrSummaryPendingWo"),
    summaryPendingSub: document.getElementById("mrSummaryPendingSub"),

    woSearchInput: document.getElementById("mrWoSearchInput"),
    batchFilterSelect: document.getElementById("mrBatchFilterSelect"),
    activeWoList: document.getElementById("mrActiveWoList"),
    pendingQueueBadge: document.getElementById("mrPendingQueueBadge"),
    pendingWoList: document.getElementById("mrPendingWoList"),
    activityFeedList: document.getElementById("mrActivityFeedList"),

    splitModal: document.getElementById("mrSplitModal"),
    splitModalClose: document.getElementById("mrSplitModalClose"),
    splitModalCancel: document.getElementById("mrSplitModalCancel"),
    splitModalForm: document.getElementById("mrSplitModalForm"),
    splitModalConfirm: document.getElementById("mrSplitModalConfirm"),
    modalWoCode: document.getElementById("mrModalWoCode"),
    modalWoModel: document.getElementById("mrModalWoModel"),
    modalWoRange: document.getElementById("mrModalWoRange"),
    modalWoTotal: document.getElementById("mrModalWoTotal"),
    batchSizeInput: document.getElementById("mrBatchSizeInput"),
    splitPreviewText: document.getElementById("mrSplitPreviewText"),
    toast: document.getElementById("mrToast")
  };

  function formatNumber(n) {
    return Number(n || 0).toLocaleString("en-US");
  }

  function escapeHtml(str) {
    return String(str == null ? "" : str)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  var toastTimer = null;
  function showToast(message) {
    if (!el.toast) return;
    el.toast.textContent = message;
    el.toast.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () {
      el.toast.hidden = true;
    }, 3500);
  }

  function applySlideAccent(slide) {
    root.style.setProperty("--mr-accent", slide.accent);
    root.style.setProperty("--mr-accent-on-fill", slide.accentTextOnFill || "#ffffff");
    root.style.setProperty("--mr-accent-soft", slide.accentSoft);
    root.style.setProperty("--mr-accent-border", slide.accentBorder);
  }

  function getActiveSlide() {
    if (!state.data || !Array.isArray(state.data.slides) || state.data.slides.length === 0) {
      return null;
    }
    for (var i = 0; i < state.data.slides.length; i++) {
      if (state.data.slides[i].id === state.activeSlideId) {
        return state.data.slides[i];
      }
    }
    return state.data.slides[0];
  }

  function renderSlideSwitcher() {
    if (!state.data || !Array.isArray(state.data.slides)) return;
    el.slideSwitcher.innerHTML = state.data.slides
      .map(function (slide) {
        var isActive = slide.id === state.activeSlideId;
        var totalWos = (slide.activeWos ? slide.activeWos.length : 0) + (slide.pendingWos ? slide.pendingWos.length : 0);
        return (
          '<button type="button" role="tab" aria-selected="' + (isActive ? "true" : "false") + '" ' +
          'class="mr-slide-btn ' + (isActive ? "is-active" : "") + '" data-slide="' + escapeHtml(slide.id) + '">' +
          "<span>" + escapeHtml(slide.label) + "</span>" +
          '<span class="mr-slide-count">' + totalWos + "</span>" +
          "</button>"
        );
      })
      .join("");
  }

  function getAvailableBatches(slide) {
    if (!slide || !Array.isArray(slide.activeWos)) return [];
    var map = {};
    var keys = [];
    slide.activeWos.forEach(function (item) {
      if (!item.batchLabel) return;
      var key = item.batchNum > 0 ? String(item.batchNum) : item.batchLabel;
      if (!map[key]) {
        map[key] = { key: key, num: item.batchNum || 0, label: item.batchLabel, remaining: 0, total: 0 };
        keys.push(key);
      }
      map[key].remaining += Number(item.remaining || 0);
      map[key].total += Number(item.total || 0);
    });
    return keys
      .map(function (k) { return map[k]; })
      .sort(function (a, b) { return a.num - b.num; });
  }

  function getFilteredBatchWos(slide) {
    if (!slide || !Array.isArray(slide.activeWos)) return [];
    var batches = getAvailableBatches(slide);
    if (batches.length === 0 || !state.selectedBatch || state.selectedBatch === "__all__") {
      return slide.activeWos;
    }
    return slide.activeWos.filter(function (item) {
      var key = item.batchNum > 0 ? String(item.batchNum) : (item.batchLabel || "");
      return key === state.selectedBatch;
    });
  }

  function renderBatchFilter(slide) {
    if (!el.batchFilterSelect) return;
    var batches = getAvailableBatches(slide);
    if (batches.length === 0) {
      el.batchFilterSelect.hidden = true;
      state.selectedBatch = "";
      return;
    }

    var exists = state.selectedBatch === "__all__" || batches.some(function (b) { return b.key === state.selectedBatch; });
    if (!exists) {
      state.selectedBatch = batches[0].key;
    }

    var optionsHtml = batches.map(function (b) {
      var sel = b.key === state.selectedBatch ? " selected" : "";
      return '<option value="' + escapeHtml(b.key) + '"' + sel + '>' +
        escapeHtml(b.label) + " (sisa " + formatNumber(b.remaining) + "/" + formatNumber(b.total) + ")" +
        "</option>";
    });
    if (batches.length > 1) {
      optionsHtml.push('<option value="__all__"' + (state.selectedBatch === "__all__" ? " selected" : "") + '>Semua Batch</option>');
    }
    el.batchFilterSelect.innerHTML = optionsHtml.join("");
    el.batchFilterSelect.hidden = false;
  }

  function renderSummary(slide) {
    var batches = getAvailableBatches(slide);
    var activeRows = getFilteredBatchWos(slide);
    var totalActive = activeRows.reduce(function (acc, w) { return acc + Number(w.total || 0); }, 0);
    var totalRemaining = activeRows.reduce(function (acc, w) { return acc + Number(w.remaining || 0); }, 0);
    var totalPendingNumbers = slide.pendingWos.reduce(function (acc, w) { return acc + Number(w.count || 0); }, 0);
    var pct = totalActive > 0 ? Math.round(((totalActive - totalRemaining) / totalActive) * 100) : 0;

    el.donutArc.style.strokeDasharray = String(DONUT_CIRCUMFERENCE);
    el.donutArc.style.strokeDashoffset = String(DONUT_CIRCUMFERENCE * (1 - pct / 100));
    el.donutPercent.textContent = pct + "%";

    el.summaryRemaining.textContent = formatNumber(totalRemaining);
    el.summaryTotal.textContent = "dari " + formatNumber(totalActive) + " nomor tersisa";

    el.summaryActiveBadge.textContent = slide.summary.activeWoBadge;
    if (batches.length > 0 && state.selectedBatch && state.selectedBatch !== "__all__") {
      var found = batches.find(function (b) { return b.key === state.selectedBatch; });
      el.summaryActiveWo.textContent = found ? found.label : (activeRows.length + " WO");
      el.summaryActiveSub.textContent = activeRows.length + " model PCB • sisa " + formatNumber(totalRemaining) + " dari " + formatNumber(totalActive);
    } else {
      el.summaryActiveWo.textContent = slide.summary.activeWoCountLabel || (slide.activeWos.length + " WO");
      el.summaryActiveSub.textContent = slide.summary.activeWoSubtext;
    }

    el.summaryPendingBadge.textContent = slide.summary.pendingBadge;
    el.summaryPendingWo.textContent = slide.pendingWos.length + " WO";
    el.summaryPendingSub.textContent =
      slide.pendingWos.length > 0
        ? formatNumber(totalPendingNumbers) + " " + slide.summary.pendingSubtextSuffix
        : "Semua WO sudah di-split ke batch";
  }

  function renderActiveWos(slide) {
    var q = state.searchQuery.trim().toLowerCase();
    var batchRows = getFilteredBatchWos(slide);
    var list = batchRows.filter(function (item) {
      if (!q) return true;
      return (
        String(item.wo || "").toLowerCase().indexOf(q) !== -1 ||
        String(item.model || "").toLowerCase().indexOf(q) !== -1 ||
        String(item.rangeStart || "").toLowerCase().indexOf(q) !== -1 ||
        String(item.rangeEnd || "").toLowerCase().indexOf(q) !== -1
      );
    });

    if (list.length === 0) {
      el.activeWoList.innerHTML = q
        ? '<div class="mr-empty-state">Tidak ada WO yang cocok dengan pencarian "' + escapeHtml(state.searchQuery) + '".</div>'
        : '<div class="mr-empty-state">Belum ada WO aktif yang sudah di-split pada kategori ini.</div>';
      return;
    }

    el.activeWoList.innerHTML = list
      .map(function (item) {
        var iconHtml =
          item.status && item.status.icon === "warning"
            ? '<span aria-hidden="true">&#9888;</span>'
            : '<span class="mr-pill-dot" aria-hidden="true"></span>';

        var barWidth = item.progressPercent > 0 ? Math.max(4, Math.min(100, item.progressPercent)) : 0;
        var woCodeHtml = item.openUrl
          ? '<a class="mr-wo-code" href="' + escapeHtml(item.openUrl) + '" title="Buka WO di halaman cetak">' + escapeHtml(item.wo) + "</a>"
          : '<span class="mr-wo-code">' + escapeHtml(item.wo) + "</span>";

        return (
          '<article class="mr-wo-row">' +
            '<div class="mr-wo-id-col">' +
              '<div class="mr-wo-title-line">' +
                woCodeHtml +
                '<span class="mr-model-tag">' + escapeHtml(item.model) + "</span>" +
              "</div>" +
              '<div class="mr-wo-range mr-mono">' + escapeHtml(item.rangeStart) + " &mdash; " + escapeHtml(item.rangeEnd) + "</div>" +
            "</div>" +

            '<div class="mr-wo-progress-col">' +
              '<div class="mr-wo-progress-head">' +
                '<div class="mr-wo-remaining">' +
                  "<strong>Sisa " + formatNumber(item.remaining) + "</strong>" +
                  "<span>dari " + formatNumber(item.total) + "</span>" +
                "</div>" +
                '<span class="mr-wo-batch-info">' + escapeHtml(item.progressLabel) + "</span>" +
              "</div>" +
              '<div class="mr-progress-track">' +
                '<div class="mr-progress-fill" style="width: ' + barWidth + "%; background: " + escapeHtml(item.progressColor) + ';"></div>' +
              "</div>" +
            "</div>" +

            '<div class="mr-wo-status-col">' +
              '<span class="mr-pill mr-pill--' + escapeHtml(item.status.variant) + '">' +
                iconHtml +
                "<span>" + escapeHtml(item.status.text) + "</span>" +
              "</span>" +
            "</div>" +
          "</article>"
        );
      })
      .join("");
  }

  function renderPendingWos(slide) {
    el.pendingQueueBadge.textContent = slide.pendingWos.length + " Antrean";

    if (slide.pendingWos.length === 0) {
      el.pendingWoList.innerHTML =
        '<div class="mr-empty-state">Tidak ada antrean WO yang menunggu split batch.</div>';
      return;
    }

    el.pendingWoList.innerHTML = slide.pendingWos
      .map(function (item) {
        return (
          '<article class="mr-pending-row">' +
            '<div class="mr-wo-id-col">' +
              '<span class="mr-wo-code">' + escapeHtml(item.wo) + "</span>" +
              '<span class="mr-pending-model">' + escapeHtml(item.model) + "</span>" +
            "</div>" +

            '<div class="mr-pending-range-col">' +
              '<span class="mr-pending-range mr-mono">' + escapeHtml(item.rangeStart) + " &mdash; " + escapeHtml(item.rangeEnd) + "</span>" +
              '<span class="mr-pending-time">' + escapeHtml(item.uploadedAt) + "</span>" +
            "</div>" +

            '<span class="mr-pending-count-pill">' + formatNumber(item.count) + " nomor</span>" +

            '<button type="button" class="mr-btn-split" data-split-wo="' + escapeHtml(item.wo) + '">' +
              "Split Sekarang &rarr;" +
            "</button>" +
          "</article>"
        );
      })
      .join("");
  }

  function renderActivities(slide) {
    if (!slide.activities || slide.activities.length === 0) {
      el.activityFeedList.innerHTML = '<div class="mr-empty-state">Belum ada aktivitas atau alert.</div>';
      return;
    }

    el.activityFeedList.innerHTML = slide.activities
      .map(function (item) {
        var alertClass =
          item.level === "danger"
            ? "mr-feed-item--danger"
            : item.level === "warning"
              ? "mr-feed-item--warning"
              : "";
        return (
          '<article class="mr-feed-item ' + alertClass + '">' +
            '<span class="mr-feed-dot mr-feed-dot--' + escapeHtml(item.level) + '" aria-hidden="true"></span>' +
            '<div class="mr-feed-body">' +
              '<div class="mr-feed-title">' + escapeHtml(item.title) + "</div>" +
              '<div class="mr-feed-detail">' + escapeHtml(item.detail) + "</div>" +
            "</div>" +
          "</article>"
        );
      })
      .join("");
  }

  function renderAll() {
    var slide = getActiveSlide();
    if (!slide) return;
    applySlideAccent(slide);
    el.pageTitle.textContent = slide.title;
    el.pageSubtitle.textContent = slide.subtitle;
    renderSlideSwitcher();
    renderBatchFilter(slide);
    renderSummary(slide);
    renderActiveWos(slide);
    renderPendingWos(slide);
    renderActivities(slide);
  }

  function openSplitModal(woCode) {
    var slide = getActiveSlide();
    if (!slide) return;
    var target = null;
    for (var i = 0; i < slide.pendingWos.length; i++) {
      if (slide.pendingWos[i].wo === woCode) {
        target = slide.pendingWos[i];
        break;
      }
    }
    if (!target) return;

    state.modalTarget = { slideId: slide.id, wo: target };
    el.modalWoCode.textContent = target.wo;
    el.modalWoModel.textContent = target.model;
    el.modalWoRange.textContent = target.rangeStart + " — " + target.rangeEnd;
    el.modalWoTotal.textContent = formatNumber(target.count) + " nomor";
    el.batchSizeInput.value = target.defaultBatchSize || 999;
    el.batchSizeInput.max = target.count;
    updateSplitPreview();
    el.splitModal.hidden = false;
    el.batchSizeInput.focus();
  }

  function updateSplitPreview() {
    if (!state.modalTarget) return;
    var total = Number(state.modalTarget.wo.count || 0);
    var size = Math.max(1, Number(el.batchSizeInput.value) || 1);
    var batches = Math.ceil(total / size);
    el.splitPreviewText.textContent =
      "Akan dibagi menjadi " + batches + " batch (" + formatNumber(size) + " nomor/batch).";
  }

  function closeSplitModal() {
    if (state.isSplitting) return;
    el.splitModal.hidden = true;
    state.modalTarget = null;
  }

  function confirmSplit(e) {
    e.preventDefault();
    if (!state.modalTarget || state.isSplitting) return;

    var slideId = state.modalTarget.slideId;
    var woCode = state.modalTarget.wo.wo;
    var batchSize = Math.max(1, Number(el.batchSizeInput.value) || 1);

    state.isSplitting = true;
    el.splitModalConfirm.disabled = true;
    el.splitModalConfirm.textContent = "Memproses Split...";

    fetch("api_monitoring_range.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        action: "split",
        category: slideId,
        wo: woCode,
        batch_size: batchSize
      })
    })
      .then(function (res) { return res.json(); })
      .then(function (json) {
        state.isSplitting = false;
        el.splitModalConfirm.disabled = false;
        el.splitModalConfirm.innerHTML = "Konfirmasi Split &rarr;";

        if (!json || !json.success) {
          showToast((json && json.error) ? json.error : "Gagal melakukan split batch.");
          return;
        }

        closeSplitModal();
        showToast(json.message || (woCode + " berhasil di-split."));
        loadData(true);
      })
      .catch(function (err) {
        state.isSplitting = false;
        el.splitModalConfirm.disabled = false;
        el.splitModalConfirm.innerHTML = "Konfirmasi Split &rarr;";
        showToast("Error saat split batch: " + err.message);
      });
  }

  function loadData(silent) {
    if (state.isLoading) return;
    state.isLoading = true;
    if (el.refreshBtn) el.refreshBtn.classList.add("is-loading");

    fetch("api_monitoring_range.php?t=" + Date.now(), { cache: "no-store" })
      .then(function (res) { return res.json(); })
      .then(function (json) {
        state.isLoading = false;
        if (el.refreshBtn) el.refreshBtn.classList.remove("is-loading");

        if (!json || !json.success || !json.data) {
          throw new Error((json && json.error) ? json.error : "Respons server tidak valid");
        }
        state.data = json.data;
        renderAll();
      })
      .catch(function (err) {
        state.isLoading = false;
        if (el.refreshBtn) el.refreshBtn.classList.remove("is-loading");
        if (!silent) {
          el.activeWoList.innerHTML =
            '<div class="mr-empty-state">Gagal memuat data monitoring: ' + escapeHtml(err.message) + "</div>";
        }
      });
  }

  function bindEvents() {
    el.slideSwitcher.addEventListener("click", function (e) {
      var btn = e.target.closest("[data-slide]");
      if (!btn) return;
      state.activeSlideId = btn.dataset.slide;
      state.searchQuery = "";
      state.selectedBatch = "";
      el.woSearchInput.value = "";
      renderAll();
    });

    if (el.batchFilterSelect) {
      el.batchFilterSelect.addEventListener("change", function (e) {
        state.selectedBatch = e.target.value;
        var slide = getActiveSlide();
        if (slide) {
          renderSummary(slide);
          renderActiveWos(slide);
        }
      });
    }

    if (el.refreshBtn) {
      el.refreshBtn.addEventListener("click", function () {
        loadData(false);
        showToast("Memperbarui data monitoring...");
      });
    }

    el.woSearchInput.addEventListener("input", function (e) {
      state.searchQuery = e.target.value;
      var slide = getActiveSlide();
      if (slide) renderActiveWos(slide);
    });

    el.pendingWoList.addEventListener("click", function (e) {
      var btn = e.target.closest("[data-split-wo]");
      if (!btn) return;
      openSplitModal(btn.dataset.splitWo);
    });

    el.batchSizeInput.addEventListener("input", updateSplitPreview);
    el.splitModalClose.addEventListener("click", closeSplitModal);
    el.splitModalCancel.addEventListener("click", closeSplitModal);
    el.splitModal.addEventListener("click", function (e) {
      if (e.target === el.splitModal) closeSplitModal();
    });
    el.splitModalForm.addEventListener("submit", confirmSplit);

    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && !el.splitModal.hidden) {
        closeSplitModal();
      }
    });
  }

  bindEvents();
  loadData(false);

  // Auto-refresh live feed every 30 seconds while tab is visible
  setInterval(function () {
    if (!document.hidden && el.splitModal.hidden) {
      loadData(true);
    }
  }, 30000);
})();
