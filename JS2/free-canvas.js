/**
 * Free Canvas Designer Engine (100% Offline, Millimeter-accurate)
 * Supports: Text, 1D Barcode (JsBarcode), QR Code (qrcode-generator),
 * Line, Rect, Ellipse, Local Image, Undo/Redo, Copy/Paste/Duplicate,
 * Layers, Snap-to-Grid, Smart Alignment Guides, Multi-Select, Rulers,
 * Custom Print Batch Import, JSON Save/Load, and exact mm Print via AppPrinter.
 */
(function () {
  "use strict";

  var BASE_PX_PER_MM = 6; // 100% zoom => 6 px per mm (e.g. 50mm = 300px)
  var STORAGE_KEY = "fc_saved_state_v1";
  var IMPORT_KEY = "fc_import_payload";
  var MAX_HISTORY = 50;

  var PRESETS = {
    pcb_single:       { label: "PCB Single", widthMm: 26.65, heightMm: 11.34, marginMm: 0.8, cols: 3, rows: 3 },
    pcb_3x3:          { label: "PCB Grid 3x3", widthMm: 79.95, heightMm: 34.03, marginMm: 1, cols: 1, rows: 1 },
    nameplate_full:   { label: "Nameplate 1x2", widthMm: 97.97, heightMm: 16.02, marginMm: 1, cols: 1, rows: 1 },
    nameplate_single: { label: "Nameplate Single", widthMm: 45.05, heightMm: 13.01, marginMm: 1, cols: 2, rows: 1 },
    ev_sn:            { label: "SN EV Charge", widthMm: 80, heightMm: 28, marginMm: 1.5, cols: 1, rows: 1 },
    label_50x25:      { label: "Stiker 50x25", widthMm: 50, heightMm: 25, marginMm: 1.5, cols: 1, rows: 1 },
    label_60x40:      { label: "Stiker 60x40", widthMm: 60, heightMm: 40, marginMm: 2, cols: 1, rows: 1 },
    label_100x50:     { label: "Stiker 100x50", widthMm: 100, heightMm: 50, marginMm: 2, cols: 1, rows: 1 }
  };

  // Desain default exact sesuai hasil cetak aktual (PCB, EV Charge, Nameplate 12FR)
  var ONLINE_DESIGNS = {
    pcb: {
      title: "PCB Barcode",
      sample: {
        barcode: "6003149566",
        nomor: "6003149566",
        custom_text: "HXE310 29-12-2026 Batch 1",
        batch: "Batch 1"
      },
      tokens: ["{{barcode}}", "{{nomor}}", "{{custom_text}}", "{{batch}}"],
      canvas: {
        widthMm: 26.65,
        heightMm: 11.34,
        bg: "#ffffff",
        marginMm: 0.6,
        gridSizeMm: 0.5,
        showGrid: true,
        snapToGrid: true,
        showRulers: true,
        showMargin: true,
        preset: "pcb_single",
        printCols: 3,
        printRows: 3,
        printGapXMm: 0,
        printGapYMm: 0,
        printOffsetXMm: 0,
        printOffsetYMm: 0,
        printPageWMm: 79.95,
        printPageHMm: 34.03,
        printCopies: 9
      },
      elements: [
        { id: "def_pcb_bc", type: "barcode", name: "Barcode PCB", x: 1.75, y: 0.9, w: 23.15, h: 4.35, rotation: 0, opacity: 1, locked: false, visible: true, value: "{{barcode}}", format: "CODE128", displayValue: false, fontSize: 11, barWidth: 2, margin: 0, color: "#000000", bg: "transparent" },
        { id: "def_pcb_num", type: "text", name: "Nomor PCB", x: 1.0, y: 5.55, w: 24.65, h: 2.05, rotation: 0, opacity: 1, locked: false, visible: true, text: "{{nomor}}", fontFamily: "Calibri", fontSizePt: 4.5, fontWeight: "bold", fontStyle: "normal", textDecoration: "none", textAlign: "center", verticalAlign: "middle", lineHeight: 1.0, letterSpacing: 0.05, color: "#000000", singleLine: true },
        { id: "def_pcb_meta", type: "text", name: "Info Bawah", x: 1.0, y: 7.75, w: 24.65, h: 1.95, rotation: 0, opacity: 1, locked: false, visible: true, text: "{{custom_text}}", fontFamily: "Calibri", fontSizePt: 3.3, fontWeight: "bold", fontStyle: "normal", textDecoration: "none", textAlign: "center", verticalAlign: "middle", lineHeight: 1.0, letterSpacing: 0, color: "#000000", singleLine: true }
      ]
    },
    ev_charger: {
      title: "EV Charge Barcode",
      sample: {
        barcode: "6003360409",
        nomor: "6003360409",
        batch: "Batch 3",
        custom_text: "2150511950-LED board(Nozzle) 24-12-26"
      },
      tokens: ["{{barcode}}", "{{nomor}}", "{{batch}}", "{{custom_text}}"],
      canvas: {
        widthMm: 26.65,
        heightMm: 11.34,
        bg: "#ffffff",
        marginMm: 0.6,
        gridSizeMm: 0.5,
        showGrid: true,
        snapToGrid: true,
        showRulers: true,
        showMargin: true,
        preset: "pcb_single",
        printCols: 3,
        printRows: 3,
        printGapXMm: 0,
        printGapYMm: 0,
        printOffsetXMm: 0,
        printOffsetYMm: 0,
        printPageWMm: 79.95,
        printPageHMm: 34.03,
        printCopies: 9
      },
      elements: [
        { id: "def_ev_bc", type: "barcode", name: "Barcode EV", x: 1.75, y: 0.9, w: 23.15, h: 4.35, rotation: 0, opacity: 1, locked: false, visible: true, value: "{{barcode}}", format: "CODE128", displayValue: false, fontSize: 11, barWidth: 2, margin: 0, color: "#000000", bg: "transparent" },
        { id: "def_ev_num", type: "text", name: "Nomor EV", x: 1.75, y: 5.55, w: 15.2, h: 2.05, rotation: 0, opacity: 1, locked: false, visible: true, text: "{{nomor}}", fontFamily: "Calibri", fontSizePt: 4.5, fontWeight: "bold", fontStyle: "normal", textDecoration: "none", textAlign: "left", verticalAlign: "middle", lineHeight: 1.0, letterSpacing: 0.05, color: "#000000", singleLine: true },
        { id: "def_ev_batch", type: "text", name: "Label Batch", x: 17.6, y: 5.6, w: 7.3, h: 1.95, rotation: 0, opacity: 1, locked: false, visible: true, text: "{{batch}}", fontFamily: "Calibri", fontSizePt: 3.8, fontWeight: "normal", fontStyle: "normal", textDecoration: "none", textAlign: "right", verticalAlign: "middle", lineHeight: 1.0, letterSpacing: 0, color: "#000000", singleLine: true },
        { id: "def_ev_meta", type: "text", name: "Info Bawah EV", x: 1.35, y: 7.75, w: 23.95, h: 1.95, rotation: 0, opacity: 1, locked: false, visible: true, text: "{{custom_text}}", fontFamily: "Calibri", fontSizePt: 3.25, fontWeight: "normal", fontStyle: "normal", textDecoration: "none", textAlign: "center", verticalAlign: "middle", lineHeight: 1.0, letterSpacing: 0, color: "#000000", singleLine: true }
      ]
    },
    nameplate: {
      title: "Nameplate 12FR",
      sample: {
        prod_line: "Produksi : 12-26",
        barcode: "012345678901",
        serial: "01 2345 6789 01",
        qr_label: "Garansi 5 Tahun",
        qr: "PLN02190000502026012345678901"
      },
      tokens: ["{{prod_line}}", "{{barcode}}", "{{serial}}", "{{qr_label}}", "{{qr}}"],
      canvas: {
        widthMm: 45.05,
        heightMm: 13.01,
        bg: "#ffffff",
        marginMm: 0.6,
        gridSizeMm: 0.5,
        showGrid: true,
        snapToGrid: true,
        showRulers: true,
        showMargin: true,
        preset: "nameplate_single",
        printCols: 2,
        printRows: 1,
        printGapXMm: 4,
        printGapYMm: 0,
        printOffsetXMm: 2,
        printOffsetYMm: 1.5,
        printPageWMm: 97.97,
        printPageHMm: 16.02,
        printCopies: 2
      },
      elements: [
        { id: "def_np_prod", type: "text", name: "Teks Produksi", x: 1.0, y: 0.7, w: 30.66, h: 2.1, rotation: 0, opacity: 1, locked: false, visible: true, text: "{{prod_line}}", fontFamily: "Century Gothic", fontSizePt: 4.6, fontWeight: "normal", fontStyle: "normal", textDecoration: "none", textAlign: "left", verticalAlign: "middle", lineHeight: 1.0, letterSpacing: 0.05, color: "#000000", singleLine: true },
        { id: "def_np_bc", type: "barcode", name: "Barcode Nameplate", x: 1.0, y: 2.95, w: 30.66, h: 5.26, rotation: 0, opacity: 1, locked: false, visible: true, value: "{{barcode}}", format: "CODE128", displayValue: false, fontSize: 11, barWidth: 1.8, margin: 0, color: "#000000", bg: "transparent" },
        { id: "def_np_serial", type: "text", name: "Serial Nameplate", x: 1.0, y: 8.5, w: 30.66, h: 3.3, rotation: 0, opacity: 1, locked: false, visible: true, text: "{{serial}}", fontFamily: "Century Gothic", fontSizePt: 7.8, fontWeight: "bold", fontStyle: "normal", textDecoration: "none", textAlign: "center", verticalAlign: "middle", lineHeight: 1.0, letterSpacing: 0, color: "#000000", singleLine: true },
        { id: "def_np_qrlbl", type: "text", name: "Label QR", x: 31.6, y: 0.7, w: 12.6, h: 2.4, rotation: 0, opacity: 1, locked: false, visible: true, text: "{{qr_label}}", fontFamily: "Calibri", fontSizePt: 4.6, fontWeight: "normal", fontStyle: "normal", textDecoration: "none", textAlign: "right", verticalAlign: "middle", lineHeight: 1.0, letterSpacing: 0.05, color: "#000000", singleLine: true },
        { id: "def_np_qr", type: "qr", name: "QR Code", x: 35.1, y: 3.4, w: 8.51, h: 8.51, rotation: 0, opacity: 1, locked: false, visible: true, value: "{{qr}}", ecc: "L", margin: 1, color: "#000000", bg: "#ffffff" }
      ]
    },
    ke_modem: {
      title: "Ke Modem (Template Offline)",
      badge: "OFFLINE",
      applyLabel: "Simpan ke Offline",
      sample: {
        main1: "KE", sub1: "MODEM",
        main2: "KE", sub2: "MODEM",
        main3: "KE", sub3: "MODEM",
        main: "KE", subtitle: "MODEM"
      },
      tokens: ["{{main1}}", "{{sub1}}", "{{main2}}", "{{sub2}}", "{{main3}}", "{{sub3}}"],
      canvas: {
        widthMm: 45.05,
        heightMm: 13.01,
        bg: "#ffffff",
        marginMm: 0.5,
        gridSizeMm: 0.5,
        showGrid: true,
        snapToGrid: true,
        showRulers: true,
        showMargin: false,
        preset: "nameplate_single",
        printCols: 2,
        printRows: 1,
        printGapXMm: 4,
        printGapYMm: 0,
        printOffsetXMm: 2,
        printOffsetYMm: 1.5,
        printPageWMm: 97.97,
        printPageHMm: 16.02,
        printCopies: 2
      },
      elements: [
        { id: "def_km_border", type: "rect", name: "Bingkai Putus-putus", x: 0, y: 0, w: 45.05, h: 13.01, rotation: 0, opacity: 1, locked: false, visible: true, fillColor: "transparent", strokeColor: "#000000", strokeWidthMm: 0.25, strokeStyle: "dashed", borderRadiusMm: 0 },
        { id: "def_km_div1", type: "line", name: "Garis Pemisah 1", x: 14.8, y: 0.2, w: 0.5, h: 12.6, rotation: 0, opacity: 1, locked: false, visible: true, strokeColor: "#000000", strokeWidthMm: 0.25, strokeStyle: "solid", orientation: "vertical" },
        { id: "def_km_div2", type: "line", name: "Garis Pemisah 2", x: 29.8, y: 0.2, w: 0.5, h: 12.6, rotation: 0, opacity: 1, locked: false, visible: true, strokeColor: "#000000", strokeWidthMm: 0.25, strokeStyle: "solid", orientation: "vertical" },
        { id: "def_km_m1", type: "text", name: "Teks 1 Atas", x: 0.5, y: 2.3, w: 14.0, h: 4.2, rotation: 0, opacity: 1, locked: false, visible: true, text: "{{main1}}", fontFamily: "Arial", fontSizePt: 8.5, fontWeight: "bold", fontStyle: "normal", textDecoration: "none", textAlign: "center", verticalAlign: "bottom", lineHeight: 1.05, letterSpacing: 0.05, color: "#000000", singleLine: true },
        { id: "def_km_s1", type: "text", name: "Teks 1 Bawah", x: 0.5, y: 6.7, w: 14.0, h: 4.2, rotation: 0, opacity: 1, locked: false, visible: true, text: "{{sub1}}", fontFamily: "Arial", fontSizePt: 8.5, fontWeight: "bold", fontStyle: "normal", textDecoration: "none", textAlign: "center", verticalAlign: "top", lineHeight: 1.05, letterSpacing: 0.05, color: "#000000", singleLine: true },
        { id: "def_km_m2", type: "text", name: "Teks 2 Atas", x: 15.5, y: 2.3, w: 14.0, h: 4.2, rotation: 0, opacity: 1, locked: false, visible: true, text: "{{main2}}", fontFamily: "Arial", fontSizePt: 8.5, fontWeight: "bold", fontStyle: "normal", textDecoration: "none", textAlign: "center", verticalAlign: "bottom", lineHeight: 1.05, letterSpacing: 0.05, color: "#000000", singleLine: true },
        { id: "def_km_s2", type: "text", name: "Teks 2 Bawah", x: 15.5, y: 6.7, w: 14.0, h: 4.2, rotation: 0, opacity: 1, locked: false, visible: true, text: "{{sub2}}", fontFamily: "Arial", fontSizePt: 8.5, fontWeight: "bold", fontStyle: "normal", textDecoration: "none", textAlign: "center", verticalAlign: "top", lineHeight: 1.05, letterSpacing: 0.05, color: "#000000", singleLine: true },
        { id: "def_km_m3", type: "text", name: "Teks 3 Atas", x: 30.5, y: 2.3, w: 14.0, h: 4.2, rotation: 0, opacity: 1, locked: false, visible: true, text: "{{main3}}", fontFamily: "Arial", fontSizePt: 8.5, fontWeight: "bold", fontStyle: "normal", textDecoration: "none", textAlign: "center", verticalAlign: "bottom", lineHeight: 1.05, letterSpacing: 0.05, color: "#000000", singleLine: true },
        { id: "def_km_s3", type: "text", name: "Teks 3 Bawah", x: 30.5, y: 6.7, w: 14.0, h: 4.2, rotation: 0, opacity: 1, locked: false, visible: true, text: "{{sub3}}", fontFamily: "Arial", fontSizePt: 8.5, fontWeight: "bold", fontStyle: "normal", textDecoration: "none", textAlign: "center", verticalAlign: "top", lineHeight: 1.05, letterSpacing: 0.05, color: "#000000", singleLine: true }
      ]
    }
  };

  var state = {
    canvas: {
      widthMm: 50,
      heightMm: 25,
      bg: "#ffffff",
      marginMm: 1.5,
      gridSizeMm: 1,
      showGrid: true,
      snapToGrid: true,
      showRulers: true,
      showMargin: true,
      preset: "label_50x25",
      printCols: 1,
      printRows: 1,
      printGapXMm: 0,
      printGapYMm: 0,
      printOffsetXMm: 0,
      printOffsetYMm: 0,
      printPageWMm: 0,
      printPageHMm: 0,
      printCopies: 1
    },
    elements: [],
    selectedIds: [],
    zoom: 1.5,
    batchItems: [], // [{main, subtitle, qr}]
    batchPreviewIdx: 0,
    activeOnlineType: "", // "", "pcb", "ev_charger", "nameplate"
    savedOnlineTemplates: {} // { pcb: tpl|null, ev_charger: tpl|null, nameplate: tpl|null }
  };

  var historyStack = [];
  var historyIndex = -1;
  var clipboard = [];
  var idCounter = 1;
  var toastTimer = null;
  var editingTextId = null;
  var autoFitActive = true;
  var resizeTimer = null;

  var dom = {};

  function round1(n) { return Math.round((Number(n) || 0) * 100) / 100; }
  function clamp(n, min, max) { return Math.max(min, Math.min(max, n)); }
  function pxPerMm() { return BASE_PX_PER_MM * state.zoom; }
  function mmToPx(mm) { return mm * pxPerMm(); }
  function pxToMm(px) { return px / pxPerMm(); }
  function deepClone(obj) { return JSON.parse(JSON.stringify(obj)); }

  function uid(prefix) {
    idCounter += 1;
    return (prefix || "el") + "_" + Date.now().toString(36) + "_" + idCounter;
  }

  function escapeHtml(s) {
    return String(s == null ? "" : s)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  function showToast(msg) {
    if (!dom.toast) return;
    dom.toast.textContent = msg;
    dom.toast.classList.add("is-visible");
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(function () {
      dom.toast.classList.remove("is-visible");
    }, 2200);
  }

  function snapVal(val) {
    if (!state.canvas.snapToGrid) return round1(val);
    var g = parseFloat(state.canvas.gridSizeMm) || 1;
    return round1(Math.round(val / g) * g);
  }

  function getElById(id) {
    for (var i = 0; i < state.elements.length; i++) {
      if (state.elements[i].id === id) return state.elements[i];
    }
    return null;
  }

  function getSelectedElements() {
    var out = [];
    state.selectedIds.forEach(function (id) {
      var el = getElById(id);
      if (el) out.push(el);
    });
    return out;
  }

  function resolveTokens(raw, batchItem, index) {
    var text = String(raw == null ? "" : raw);
    if (!batchItem) return text;
    return text.replace(/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/g, function (m, key) {
      var k = String(key).toLowerCase();
      if (k === "index") return String((index || 0) + 1);
      if (Object.prototype.hasOwnProperty.call(batchItem, k)) {
        return String(batchItem[k] == null ? "" : batchItem[k]);
      }
      if (k === "qr" && batchItem.main != null) return String(batchItem.main);
      return m;
    });
  }

  function activePreviewItem() {
    if (state.activeOnlineType && ONLINE_DESIGNS[state.activeOnlineType]) {
      return ONLINE_DESIGNS[state.activeOnlineType].sample;
    }
    if (state.batchItems.length > 0) {
      var idx = clamp(state.batchPreviewIdx, 0, state.batchItems.length - 1);
      return state.batchItems[idx];
    }
    return null;
  }

  // ============================================================
  // HISTORY & PERSISTENCE
  // ============================================================
  function serializeSnapshot() {
    return JSON.stringify({
      canvas: state.canvas,
      elements: state.elements
    });
  }

  function persistState() {
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify({
        canvas: state.canvas,
        elements: state.elements,
        batchItems: state.batchItems.slice(0, 500)
      }));
    } catch (e) {}
  }

  function pushHistory() {
    var snap = serializeSnapshot();
    if (historyIndex >= 0 && historyStack[historyIndex] === snap) {
      persistState();
      return;
    }
    if (historyIndex < historyStack.length - 1) {
      historyStack = historyStack.slice(0, historyIndex + 1);
    }
    historyStack.push(snap);
    if (historyStack.length > MAX_HISTORY) {
      historyStack.shift();
    } else {
      historyIndex += 1;
    }
    updateHistoryButtons();
    persistState();
  }

  function updateHistoryButtons() {
    if (dom.btnUndo) dom.btnUndo.disabled = historyIndex <= 0;
    if (dom.btnRedo) dom.btnRedo.disabled = historyIndex >= historyStack.length - 1;
  }

  function undo() {
    if (historyIndex <= 0) return;
    historyIndex -= 1;
    applySnapshot(historyStack[historyIndex]);
    updateHistoryButtons();
    persistState();
    showToast("Undo");
  }

  function redo() {
    if (historyIndex >= historyStack.length - 1) return;
    historyIndex += 1;
    applySnapshot(historyStack[historyIndex]);
    updateHistoryButtons();
    persistState();
    showToast("Redo");
  }

  function applySnapshot(snapStr) {
    try {
      var data = JSON.parse(snapStr);
      if (data.canvas) Object.assign(state.canvas, data.canvas);
      if (Array.isArray(data.elements)) state.elements = data.elements;
      state.selectedIds = state.selectedIds.filter(function (id) { return !!getElById(id); });
      renderAll();
    } catch (e) {}
  }

  // ============================================================
  // ELEMENT FACTORY
  // ============================================================
  function createElementDefaults(type) {
    var cw = state.canvas.widthMm;
    var ch = state.canvas.heightMm;
    var base = {
      id: uid(type),
      type: type,
      name: "",
      x: 0,
      y: 0,
      w: 20,
      h: 10,
      rotation: 0,
      opacity: 1,
      locked: false,
      visible: true
    };

    if (type === "text") {
      Object.assign(base, {
        name: "Teks",
        w: Math.min(36, round1(cw * 0.72)),
        h: 6,
        text: "LABEL TEKS",
        fontFamily: "Arial",
        fontSizePt: 10,
        fontWeight: "bold",
        fontStyle: "normal",
        textDecoration: "none",
        textAlign: "center",
        verticalAlign: "middle",
        lineHeight: 1.15,
        letterSpacing: 0,
        color: "#000000"
      });
    } else if (type === "barcode") {
      Object.assign(base, {
        name: "Barcode",
        w: Math.min(40, round1(cw * 0.8)),
        h: Math.min(12, round1(ch * 0.45)),
        value: "HXE3100001",
        format: "CODE128",
        displayValue: true,
        fontSize: 12,
        barWidth: 2,
        margin: 4,
        color: "#000000",
        bg: "transparent"
      });
    } else if (type === "qr") {
      var side = round1(Math.min(14, cw * 0.45, ch * 0.65));
      Object.assign(base, {
        name: "QR Code",
        w: side,
        h: side,
        value: "QR-12345678",
        ecc: "M",
        margin: 1,
        color: "#000000",
        bg: "#ffffff"
      });
    } else if (type === "line") {
      Object.assign(base, {
        name: "Garis",
        w: Math.min(36, round1(cw * 0.75)),
        h: 0.6,
        strokeColor: "#000000",
        strokeWidthMm: 0.4,
        strokeStyle: "solid",
        orientation: "horizontal"
      });
    } else if (type === "rect") {
      Object.assign(base, {
        name: "Kotak",
        w: Math.min(28, round1(cw * 0.6)),
        h: Math.min(14, round1(ch * 0.55)),
        fillColor: "transparent",
        strokeColor: "#000000",
        strokeWidthMm: 0.35,
        strokeStyle: "solid",
        borderRadiusMm: 0
      });
    } else if (type === "ellipse") {
      Object.assign(base, {
        name: "Elips",
        w: Math.min(16, round1(cw * 0.4)),
        h: Math.min(16, round1(ch * 0.55)),
        fillColor: "transparent",
        strokeColor: "#000000",
        strokeWidthMm: 0.35,
        strokeStyle: "solid"
      });
    } else if (type === "image") {
      Object.assign(base, {
        name: "Gambar",
        w: Math.min(18, round1(cw * 0.4)),
        h: Math.min(18, round1(ch * 0.5)),
        src: "",
        fit: "contain",
        grayscale: false
      });
    }

    base.x = snapVal(Math.max(0, (cw - base.w) / 2));
    base.y = snapVal(Math.max(0, (ch - base.h) / 2));
    return base;
  }

  function addElement(type, overrides) {
    var el = createElementDefaults(type);
    if (overrides) Object.assign(el, overrides);
    state.elements.push(el);
    state.selectedIds = [el.id];
    renderAll();
    pushHistory();
    return el;
  }

  // ============================================================
  // SVG RENDERERS (Barcode & QR - Crisp Vector for Screen & Print)
  // ============================================================
  function buildBarcodeSvgMarkup(el, batchItem, idx) {
    var rawVal = resolveTokens(el.value || "000000", batchItem, idx).trim();
    if (!rawVal) {
      return '<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:8px;color:#888;border:1px dashed #ccc;">Kosong</div>';
    }
    var ns = "http://www.w3.org/2000/svg";
    var svg = document.createElementNS(ns, "svg");
    try {
      if (typeof window.JsBarcode === "function") {
        window.JsBarcode(svg, rawVal, {
          format: el.format || "CODE128",
          displayValue: !!el.displayValue,
          fontSize: Number(el.fontSize) || 12,
          width: Number(el.barWidth) || 2,
          height: 50,
          margin: el.margin != null ? Number(el.margin) : 4,
          lineColor: el.color || "#000000",
          background: (!el.bg || el.bg === "transparent") ? "transparent" : el.bg
        });
        svg.setAttribute("preserveAspectRatio", "none");
        svg.setAttribute("shape-rendering", "crispEdges");
        svg.style.width = "100%";
        svg.style.height = "100%";
        svg.style.display = "block";
        return svg.outerHTML;
      }
    } catch (e) {
      return '<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:7px;color:#b91c1c;border:1px dashed #ef4444;text-align:center;padding:2px;">Barcode tidak valid</div>';
    }
    return '<div style="font-size:8px;color:#666;">JsBarcode belum siap</div>';
  }

  function buildQrSvgMarkup(el, batchItem, idx) {
    var rawVal = resolveTokens(el.value || "QR", batchItem, idx).trim();
    if (!rawVal) {
      return '<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:7px;color:#888;border:1px dashed #ccc;">QR</div>';
    }
    try {
      if (typeof window.qrcode === "function") {
        var qr = window.qrcode(0, el.ecc || "M");
        var mode = /^\d+$/.test(rawVal) ? "Numeric" : (/^[0-9A-Z $%*+\-./:]+$/.test(rawVal) ? "Alphanumeric" : "Byte");
        qr.addData(rawVal, mode);
        qr.make();
        var tag = qr.createSvgTag({
          cellSize: 1,
          margin: el.margin != null ? Number(el.margin) : 1,
          scalable: true
        });
        var holder = document.createElement("div");
        holder.innerHTML = tag;
        var svg = holder.firstElementChild;
        if (svg) {
          svg.setAttribute("shape-rendering", "crispEdges");
          svg.style.width = "100%";
          svg.style.height = "100%";
          svg.style.display = "block";
          if (el.bg && el.bg !== "transparent") {
            svg.style.background = el.bg;
          }
          if (el.color && el.color !== "#000000") {
            svg.querySelectorAll("path, rect").forEach(function (n) {
              var fill = n.getAttribute("fill");
              if (fill && fill !== "transparent" && fill !== "#fff" && fill !== "#ffffff" && fill !== "white") {
                n.setAttribute("fill", el.color);
              }
            });
          }
          return svg.outerHTML;
        }
      }
    } catch (e) {
      return '<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:7px;color:#b91c1c;border:1px dashed #ef4444;">QR Error</div>';
    }
    return '<div style="font-size:8px;color:#666;">QR belum siap</div>';
  }

  function buildElementInnerHtml(el, batchItem, idx, forPrint) {
    if (el.type === "text") {
      var resolved = resolveTokens(el.text, batchItem, idx);
      var vAlignMap = { top: "flex-start", middle: "center", bottom: "flex-end" };
      var jc = vAlignMap[el.verticalAlign] || "center";
      var fontUnit = forPrint ? (el.fontSizePt + "pt") : (el.fontSizePt * (1.333333 / 3.779527559) * pxPerMm() + "px");
      var letterSp = forPrint ? (el.letterSpacing + "pt") : (el.letterSpacing * (1.333333 / 3.779527559) * pxPerMm() + "px");
      var wrapStyle = el.singleLine ? "white-space:nowrap;overflow:hidden;" : "white-space:pre-wrap;word-break:break-word;";
      var fitCls = el.singleLine ? " fc-el-text-single" : "";
      if (el.singleLine && !forPrint) {
        // Render SVG auto-fit agar teks panjang seperti nama model EV tidak terpotong atau turun ke baris 2
        var align = (el.textAlign === "right" ? "right" : (el.textAlign === "center" ? "center" : "left"));
        var anchor = align === "right" ? "end" : (align === "center" ? "middle" : "start");
        var preserve = align === "right" ? "xMaxYMid meet" : (align === "center" ? "xMidYMid meet" : "xMinYMid meet");
        var pxSize = Math.max(8, el.fontSizePt * 2.5);
        var measureCanvas = buildElementInnerHtml._mc || (buildElementInnerHtml._mc = document.createElement("canvas"));
        var mctx = measureCanvas.getContext("2d");
        mctx.font = (el.fontStyle || "normal") + " " + (el.fontWeight || "normal") + " " + pxSize + "px " + (el.fontFamily || "Arial") + ",sans-serif";
        var measuredW = Math.max(10, mctx.measureText(resolved || " ").width + 4);
        var boxRatio = Math.max(0.1, (el.w || 10) / Math.max(0.1, el.h || 2));
        var baseH = Math.max(pxSize * 1.15, 10);
        var minVw = Math.ceil(baseH * boxRatio);
        var vw = Math.max(minVw, Math.ceil(measuredW));
        var tx = align === "right" ? (vw - 2) : (align === "center" ? (vw / 2) : 2);
        var ty = (baseH * 0.78).toFixed(2);
        return '<svg xmlns="http://www.w3.org/2000/svg" width="100%" height="100%" viewBox="0 0 ' + vw + ' ' + baseH.toFixed(1) + '" preserveAspectRatio="' + preserve + '" style="display:block;width:100%;height:100%;">' +
          '<text x="' + tx + '" y="' + ty + '" fill="' + escapeHtml(el.color || "#000000") + '" font-family="' + escapeHtml(el.fontFamily || "Arial") + ',sans-serif" font-size="' + pxSize.toFixed(2) + '" font-weight="' + escapeHtml(el.fontWeight || "normal") + '" font-style="' + escapeHtml(el.fontStyle || "normal") + '" text-anchor="' + anchor + '" letter-spacing="' + escapeHtml((el.letterSpacing || 0) + "px") + '">' + escapeHtml(resolved) + '</text>' +
          '</svg>';
      }
      return '<div class="fc-el-text' + fitCls + '" style="' +
        'font-family:' + escapeHtml(el.fontFamily || "Arial") + ',sans-serif;' +
        'font-size:' + fontUnit + ';' +
        'font-weight:' + escapeHtml(el.fontWeight || "normal") + ';' +
        'font-style:' + escapeHtml(el.fontStyle || "normal") + ';' +
        'text-decoration:' + escapeHtml(el.textDecoration || "none") + ';' +
        'text-align:' + escapeHtml(el.textAlign || "left") + ';' +
        'justify-content:' + jc + ';' +
        'line-height:' + (el.lineHeight || 1.15) + ';' +
        'letter-spacing:' + letterSp + ';' +
        'color:' + escapeHtml(el.color || "#000000") + ';' +
        wrapStyle +
        '">' + escapeHtml(resolved) + '</div>';
    }
    if (el.type === "barcode") {
      return '<div class="fc-el-barcode" style="width:100%;height:100%;overflow:hidden;">' + buildBarcodeSvgMarkup(el, batchItem, idx) + '</div>';
    }
    if (el.type === "qr") {
      return '<div class="fc-el-qr" style="width:100%;height:100%;overflow:hidden;">' + buildQrSvgMarkup(el, batchItem, idx) + '</div>';
    }
    if (el.type === "line") {
      var isVert = el.orientation === "vertical";
      var thickness = forPrint ? (el.strokeWidthMm + "mm") : (Math.max(1, mmToPx(el.strokeWidthMm || 0.4)) + "px");
      var style = el.strokeStyle === "dashed" ? "dashed" : "solid";
      if (isVert) {
        return '<div style="width:100%;height:100%;display:flex;justify-content:center;"><div style="height:100%;border-left:' + thickness + ' ' + style + ' ' + escapeHtml(el.strokeColor || "#000000") + ';"></div></div>';
      }
      return '<div style="width:100%;height:100%;display:flex;align-items:center;"><div style="width:100%;border-top:' + thickness + ' ' + style + ' ' + escapeHtml(el.strokeColor || "#000000") + ';"></div></div>';
    }
    if (el.type === "rect") {
      var bw = forPrint ? (el.strokeWidthMm + "mm") : (el.strokeWidthMm > 0 ? Math.max(1, mmToPx(el.strokeWidthMm)) + "px" : "0px");
      var br = forPrint ? ((el.borderRadiusMm || 0) + "mm") : (mmToPx(el.borderRadiusMm || 0) + "px");
      return '<div style="width:100%;height:100%;box-sizing:border-box;background:' + escapeHtml(el.fillColor || "transparent") + ';border:' + bw + ' ' + (el.strokeStyle === "dashed" ? "dashed" : "solid") + ' ' + escapeHtml(el.strokeColor || "#000000") + ';border-radius:' + br + ';"></div>';
    }
    if (el.type === "ellipse") {
      var ebw = forPrint ? (el.strokeWidthMm + "mm") : (el.strokeWidthMm > 0 ? Math.max(1, mmToPx(el.strokeWidthMm)) + "px" : "0px");
      return '<div style="width:100%;height:100%;box-sizing:border-box;background:' + escapeHtml(el.fillColor || "transparent") + ';border:' + ebw + ' ' + (el.strokeStyle === "dashed" ? "dashed" : "solid") + ' ' + escapeHtml(el.strokeColor || "#000000") + ';border-radius:50%;"></div>';
    }
    if (el.type === "image") {
      if (!el.src) {
        return '<div style="width:100%;height:100%;border:1px dashed #94a3b8;display:flex;align-items:center;justify-content:center;font-size:9px;color:#64748b;">Gambar</div>';
      }
      var filter = el.grayscale ? "grayscale(100%) contrast(1.2)" : "none";
      return '<div class="fc-el-image" style="width:100%;height:100%;overflow:hidden;"><img src="' + escapeHtml(el.src) + '" alt="" style="width:100%;height:100%;object-fit:' + escapeHtml(el.fit || "contain") + ';filter:' + filter + ';display:block;"></div>';
    }
    return "";
  }

  // ============================================================
  // RENDERING (CANVAS, RULERS, LAYERS, INSPECTOR, BATCH BANNER)
  // ============================================================
  function renderCanvasSurface() {
    var cw = mmToPx(state.canvas.widthMm);
    var ch = mmToPx(state.canvas.heightMm);

    dom.canvas.style.width = cw + "px";
    dom.canvas.style.height = ch + "px";
    dom.canvas.style.background = state.canvas.bg || "#ffffff";

    if (dom.dimBadge) {
      dom.dimBadge.textContent = round1(state.canvas.widthMm) + " x " + round1(state.canvas.heightMm) + " mm";
    }
    if (dom.zoomLabel) {
      dom.zoomLabel.textContent = Math.round(state.zoom * 100) + "%";
    }

    // Grid overlay
    if (state.canvas.showGrid) {
      var gPx = Math.max(4, mmToPx(state.canvas.gridSizeMm || 1));
      var gMajor = gPx * 5;
      dom.gridOverlay.style.display = "block";
      dom.gridOverlay.style.backgroundImage =
        "linear-gradient(to right, rgba(14,165,233,0.14) 1px, transparent 1px)," +
        "linear-gradient(to bottom, rgba(14,165,233,0.14) 1px, transparent 1px)," +
        "linear-gradient(to right, rgba(14,165,233,0.26) 1px, transparent 1px)," +
        "linear-gradient(to bottom, rgba(14,165,233,0.26) 1px, transparent 1px)";
      dom.gridOverlay.style.backgroundSize =
        gPx + "px " + gPx + "px, " +
        gPx + "px " + gPx + "px, " +
        gMajor + "px " + gMajor + "px, " +
        gMajor + "px " + gMajor + "px";
    } else {
      dom.gridOverlay.style.display = "none";
    }

    // Safe margin overlay
    if (state.canvas.showMargin && state.canvas.marginMm > 0) {
      var mPx = mmToPx(state.canvas.marginMm);
      dom.marginOverlay.style.display = "block";
      dom.marginOverlay.style.left = mPx + "px";
      dom.marginOverlay.style.top = mPx + "px";
      dom.marginOverlay.style.right = mPx + "px";
      dom.marginOverlay.style.bottom = mPx + "px";
    } else {
      dom.marginOverlay.style.display = "none";
    }

    // Rulers visibility
    dom.stageGrid.classList.toggle("no-rulers", !state.canvas.showRulers);

    // Toggle button active states
    if (dom.btnGrid) dom.btnGrid.classList.toggle("is-active", !!state.canvas.showGrid);
    if (dom.btnSnap) dom.btnSnap.classList.toggle("is-active", !!state.canvas.snapToGrid);
    if (dom.btnRuler) dom.btnRuler.classList.toggle("is-active", !!state.canvas.showRulers);
    if (dom.btnMargin) dom.btnMargin.classList.toggle("is-active", !!state.canvas.showMargin);
  }

  function renderElements() {
    var previewItem = activePreviewItem();
    var html = "";
    for (var i = 0; i < state.elements.length; i++) {
      var el = state.elements[i];
      if (!el.visible) continue;
      var left = mmToPx(el.x);
      var top = mmToPx(el.y);
      var w = mmToPx(el.w);
      var h = mmToPx(el.h);
      var isSel = state.selectedIds.indexOf(el.id) !== -1;
      var cls = "fc-el" + (isSel ? " is-selected" : "") + (el.locked ? " is-locked" : "");
      var inner = editingTextId === el.id
        ? ""
        : buildElementInnerHtml(el, previewItem, state.batchPreviewIdx, false);
      html += '<div class="' + cls + '" data-fc-id="' + escapeHtml(el.id) + '" style="' +
        'left:' + left + 'px;' +
        'top:' + top + 'px;' +
        'width:' + w + 'px;' +
        'height:' + h + 'px;' +
        'opacity:' + (el.opacity != null ? el.opacity : 1) + ';' +
        'transform:rotate(' + (el.rotation || 0) + 'deg);' +
        'z-index:' + (i + 1) + ';' +
        '">' +
        '<div class="fc-el-content">' + inner + '</div>' +
        '</div>';
    }
    dom.elementsLayer.innerHTML = html;

    // Render selection boxes + resize handles OUTSIDE overflow:hidden elementsLayer
    dom.canvas.querySelectorAll(".fc-selection-box").forEach(function (n) { n.remove(); });
    state.selectedIds.forEach(function (id) {
      var el = getElById(id);
      if (!el || !el.visible || editingTextId === el.id) return;
      var box = document.createElement("div");
      box.className = "fc-selection-box" + (el.locked ? " is-locked" : "");
      box.style.left = mmToPx(el.x) + "px";
      box.style.top = mmToPx(el.y) + "px";
      box.style.width = mmToPx(el.w) + "px";
      box.style.height = mmToPx(el.h) + "px";
      box.style.transform = "rotate(" + (el.rotation || 0) + "deg)";
      if (!el.locked && state.selectedIds.length === 1) {
        ["nw", "n", "ne", "e", "se", "s", "sw", "w"].forEach(function (dir) {
          var h = document.createElement("div");
          h.className = "fc-handle";
          h.setAttribute("data-dir", dir);
          h.setAttribute("data-fc-handle-id", el.id);
          box.appendChild(h);
        });
      }
      dom.canvas.appendChild(box);
    });

    updateStatusSelection();
  }

  function renderRulers() {
    if (!state.canvas.showRulers) return;
    var isLight = document.body.classList.contains("light-theme");
    var bg = isLight ? "#ffffff" : "#141f36";
    var tickColor = isLight ? "#64748b" : "#8c9cb3";
    var textColor = isLight ? "#334155" : "#cbd5e1";

    var vpRect = dom.viewport.getBoundingClientRect();
    var cRect = dom.canvas.getBoundingClientRect();
    var ppm = pxPerMm();
    var dpr = Math.max(1, window.devicePixelRatio || 1);

    // Horizontal ruler (HiDPI sharp)
    var rh = dom.rulerH;
    var rw = Math.max(100, Math.floor(dom.rulerHWrap.clientWidth));
    if (rh.width !== Math.round(rw * dpr) || rh.height !== Math.round(22 * dpr)) {
      rh.width = Math.round(rw * dpr);
      rh.height = Math.round(22 * dpr);
      rh.style.width = rw + "px";
      rh.style.height = "22px";
    }
    var ctxH = rh.getContext("2d");
    ctxH.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctxH.fillStyle = bg;
    ctxH.fillRect(0, 0, rw, 22);
    ctxH.strokeStyle = tickColor;
    ctxH.fillStyle = textColor;
    ctxH.font = "9px -apple-system, Arial, sans-serif";
    ctxH.textBaseline = "top";
    var originX = cRect.left - vpRect.left;
    var startMmX = Math.floor(-originX / ppm) - 5;
    var endMmX = Math.ceil((rw - originX) / ppm) + 5;
    ctxH.beginPath();
    for (var mx = startMmX; mx <= endMmX; mx++) {
      var x = Math.round(originX + mx * ppm) + 0.5;
      if (x < -10 || x > rw + 10) continue;
      var isMajorX = (mx % 10 === 0);
      var isMidX = (mx % 5 === 0);
      var tickH = isMajorX ? 12 : (isMidX ? 8 : 4);
      if (!isMajorX && !isMidX && ppm < 4) continue;
      ctxH.moveTo(x, 22);
      ctxH.lineTo(x, 22 - tickH);
      if (isMajorX) ctxH.fillText(String(mx), x + 2, 2);
    }
    ctxH.stroke();

    // Vertical ruler (HiDPI sharp)
    var rv = dom.rulerV;
    var rvh = Math.max(100, Math.floor(dom.rulerVWrap.clientHeight));
    if (rv.width !== Math.round(22 * dpr) || rv.height !== Math.round(rvh * dpr)) {
      rv.width = Math.round(22 * dpr);
      rv.height = Math.round(rvh * dpr);
      rv.style.width = "22px";
      rv.style.height = rvh + "px";
    }
    var ctxV = rv.getContext("2d");
    ctxV.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctxV.fillStyle = bg;
    ctxV.fillRect(0, 0, 22, rvh);
    ctxV.strokeStyle = tickColor;
    ctxV.fillStyle = textColor;
    ctxV.font = "9px -apple-system, Arial, sans-serif";
    var originY = cRect.top - vpRect.top;
    var startMmY = Math.floor(-originY / ppm) - 5;
    var endMmY = Math.ceil((rvh - originY) / ppm) + 5;
    ctxV.beginPath();
    for (var my = startMmY; my <= endMmY; my++) {
      var y = Math.round(originY + my * ppm) + 0.5;
      if (y < -10 || y > rvh + 10) continue;
      var isMajorY = (my % 10 === 0);
      var isMidY = (my % 5 === 0);
      var tickW = isMajorY ? 12 : (isMidY ? 8 : 4);
      if (!isMajorY && !isMidY && ppm < 4) continue;
      ctxV.moveTo(22, y);
      ctxV.lineTo(22 - tickW, y);
      if (isMajorY) {
        ctxV.save();
        ctxV.translate(2, y + 2);
        ctxV.rotate(Math.PI / 2);
        ctxV.fillText(String(my), 0, -9);
        ctxV.restore();
      }
    }
    ctxV.stroke();
  }

  function renderLayers() {
    if (dom.layersCount) dom.layersCount.textContent = String(state.elements.length);
    if (!dom.layersList) return;
    if (state.elements.length === 0) {
      dom.layersList.innerHTML = '<div class="fc-empty-hint">Belum ada elemen. Gunakan Alat Desain di atas untuk mulai membuat label.</div>';
      return;
    }
    var typeTag = { text: "TXT", barcode: "BAR", qr: "QR", line: "LIN", rect: "BOX", ellipse: "ELP", image: "IMG" };
    var html = "";
    for (var i = state.elements.length - 1; i >= 0; i--) {
      var el = state.elements[i];
      var isSel = state.selectedIds.indexOf(el.id) !== -1;
      var label = el.name || el.type;
      if (el.type === "text" && el.text) label = el.text.replace(/\n/g, " ").slice(0, 22);
      else if (el.type === "barcode" && el.value) label = el.value.slice(0, 18);
      else if (el.type === "qr" && el.value) label = el.value.slice(0, 18);
      html += '<div class="fc-layer-item' + (isSel ? " is-selected" : "") + (!el.visible ? " is-hidden" : "") + '" data-layer-id="' + escapeHtml(el.id) + '">' +
        '<span class="fc-layer-badge">' + (typeTag[el.type] || "EL") + '</span>' +
        '<span class="fc-layer-name" title="' + escapeHtml(label) + '">' + escapeHtml(label) + '</span>' +
        '<button type="button" class="fc-layer-act' + (el.locked ? " is-active" : "") + '" data-layer-lock="' + escapeHtml(el.id) + '" title="' + (el.locked ? "Buka Kunci" : "Kunci") + '">' + (el.locked ? "&#128274;" : "&#128275;") + '</button>' +
        '<button type="button" class="fc-layer-act" data-layer-eye="' + escapeHtml(el.id) + '" title="' + (el.visible ? "Sembunyikan" : "Tampilkan") + '">' + (el.visible ? "&#128065;" : "&#8709;") + '</button>' +
        '</div>';
    }
    dom.layersList.innerHTML = html;
  }

  function renderBatchBanner() {
    if (!dom.batchBanner) return;
    if (state.batchItems.length === 0) {
      dom.batchBanner.style.display = "none";
      return;
    }
    dom.batchBanner.style.display = "flex";
    dom.batchCount.textContent = String(state.batchItems.length);
    dom.batchIndex.textContent = (state.batchPreviewIdx + 1) + " / " + state.batchItems.length;
  }

  function updateStatusSelection() {
    if (!dom.statusSelection) return;
    if (state.selectedIds.length === 0) {
      dom.statusSelection.textContent = state.elements.length + " elemen di canvas";
    } else if (state.selectedIds.length === 1) {
      var el = getElById(state.selectedIds[0]);
      if (el) {
        dom.statusSelection.textContent =
          (el.name || el.type).toUpperCase() +
          " | X: " + round1(el.x) + " Y: " + round1(el.y) +
          " | W: " + round1(el.w) + " H: " + round1(el.h) + " mm";
      }
    } else {
      dom.statusSelection.textContent = state.selectedIds.length + " elemen dipilih";
    }
  }

  // ============================================================
  // RIGHT INSPECTOR PANEL
  // ============================================================
  function renderInspector() {
    var sel = getSelectedElements();
    if (sel.length === 0) {
      dom.inspectorTitle.textContent = "Properti Canvas";
      dom.inspectorBody.innerHTML = buildCanvasInspectorHtml();
      bindCanvasInspector();
    } else if (sel.length > 1) {
      dom.inspectorTitle.textContent = sel.length + " Elemen Dipilih";
      dom.inspectorBody.innerHTML =
        '<div class="fc-prop-section">' +
          '<div class="fc-prop-subtitle">Rata Posisi (Canvas)</div>' +
          '<div class="fc-btn-row">' +
            '<button type="button" class="fc-prop-btn" data-ins-align="left">Kiri</button>' +
            '<button type="button" class="fc-prop-btn" data-ins-align="centerH">Tengah H</button>' +
            '<button type="button" class="fc-prop-btn" data-ins-align="right">Kanan</button>' +
          '</div>' +
          '<div class="fc-btn-row">' +
            '<button type="button" class="fc-prop-btn" data-ins-align="top">Atas</button>' +
            '<button type="button" class="fc-prop-btn" data-ins-align="centerV">Tengah V</button>' +
            '<button type="button" class="fc-prop-btn" data-ins-align="bottom">Bawah</button>' +
          '</div>' +
        '</div>' +
        '<div class="fc-prop-section">' +
          '<div class="fc-btn-row">' +
            '<button type="button" class="fc-prop-btn" id="fcInsDup">Duplikat</button>' +
            '<button type="button" class="fc-prop-btn is-danger" id="fcInsDel">Hapus Semua</button>' +
          '</div>' +
        '</div>';
      dom.inspectorBody.querySelectorAll("[data-ins-align]").forEach(function (btn) {
        btn.addEventListener("click", function () { alignSelection(btn.getAttribute("data-ins-align")); });
      });
      var d = document.getElementById("fcInsDup");
      var x = document.getElementById("fcInsDel");
      if (d) d.addEventListener("click", duplicateSelection);
      if (x) x.addEventListener("click", deleteSelection);
    } else {
      var el = sel[0];
      dom.inspectorTitle.textContent = "Properti: " + (el.name || el.type);
      dom.inspectorBody.innerHTML = buildElementInspectorHtml(el);
      bindElementInspector(el);
    }
  }

  function buildCanvasInspectorHtml() {
    var c = state.canvas;
    return '' +
      '<div class="fc-prop-section">' +
        '<div class="fc-prop-subtitle">Ukuran Kertas / Label (mm)</div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>Lebar (mm)</label><input type="number" id="fcCanvasW" step="0.1" min="5" max="400" value="' + round1(c.widthMm) + '"></div>' +
          '<div class="fc-prop-field"><label>Tinggi (mm)</label><input type="number" id="fcCanvasH" step="0.1" min="5" max="400" value="' + round1(c.heightMm) + '"></div>' +
        '</div>' +
        '<div class="fc-btn-row">' +
          '<button type="button" class="fc-prop-btn" id="fcSwapWH" title="Tukar Lebar & Tinggi">Tukar Orientasi (W/H)</button>' +
        '</div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>Margin Aman (mm)</label><input type="number" id="fcCanvasMargin" step="0.5" min="0" max="20" value="' + round1(c.marginMm) + '"></div>' +
          '<div class="fc-prop-field"><label>Warna Latar</label><input type="color" id="fcCanvasBg" value="' + escapeHtml(c.bg || "#ffffff") + '"></div>' +
        '</div>' +
      '</div>' +
      '<div class="fc-prop-section">' +
        '<div class="fc-prop-subtitle">Grid & Panduan</div>' +
        '<div class="fc-prop-field"><label>Ukuran Grid (mm)</label>' +
          '<select id="fcGridSize">' +
            [0.5, 1, 2, 2.5, 5, 10].map(function (g) {
              return '<option value="' + g + '"' + (Number(c.gridSizeMm) === g ? " selected" : "") + '>' + g + ' mm</option>';
            }).join("") +
          '</select>' +
        '</div>' +
        '<label class="fc-prop-check"><input type="checkbox" id="fcChkGrid"' + (c.showGrid ? " checked" : "") + '> Tampilkan Grid</label>' +
        '<label class="fc-prop-check"><input type="checkbox" id="fcChkSnap"' + (c.snapToGrid ? " checked" : "") + '> Snap ke Grid & Smart Guides</label>' +
        '<label class="fc-prop-check"><input type="checkbox" id="fcChkRuler"' + (c.showRulers ? " checked" : "") + '> Tampilkan Penggaris (mm)</label>' +
        '<label class="fc-prop-check"><input type="checkbox" id="fcChkMargin"' + (c.showMargin ? " checked" : "") + '> Tampilkan Margin Aman</label>' +
      '</div>' +
      '<div class="fc-prop-section">' +
        '<div class="fc-prop-subtitle">Pengaturan Cetak Grid / Copy</div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>Kolom / Lembar</label><input type="number" id="fcPrintCols" min="1" max="10" value="' + (c.printCols || 1) + '"></div>' +
          '<div class="fc-prop-field"><label>Baris / Lembar</label><input type="number" id="fcPrintRows" min="1" max="20" value="' + (c.printRows || 1) + '"></div>' +
        '</div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>Gap X (mm)</label><input type="number" id="fcPrintGapX" step="0.5" min="0" max="20" value="' + round1(c.printGapXMm || 0) + '"></div>' +
          '<div class="fc-prop-field"><label>Gap Y (mm)</label><input type="number" id="fcPrintGapY" step="0.5" min="0" max="20" value="' + round1(c.printGapYMm || 0) + '"></div>' +
        '</div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>Offset X (mm)</label><input type="number" id="fcPrintOffsetX" step="0.2" min="-20" max="50" value="' + round1(c.printOffsetXMm || 0) + '"></div>' +
          '<div class="fc-prop-field"><label>Offset Y (mm)</label><input type="number" id="fcPrintOffsetY" step="0.2" min="-20" max="50" value="' + round1(c.printOffsetYMm || 0) + '"></div>' +
        '</div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>Lebar Kertas (0=Auto)</label><input type="number" id="fcPrintPageW" step="0.1" min="0" max="400" value="' + round1(c.printPageWMm || 0) + '"></div>' +
          '<div class="fc-prop-field"><label>Tinggi Kertas (0=Auto)</label><input type="number" id="fcPrintPageH" step="0.1" min="0" max="400" value="' + round1(c.printPageHMm || 0) + '"></div>' +
        '</div>' +
        '<div class="fc-prop-field"><label>Jumlah Copy (jika bukan batch)</label><input type="number" id="fcPrintCopies" min="1" max="100" value="' + (c.printCopies || 1) + '"></div>' +
      '</div>' +
      '<div class="fc-prop-section">' +
        '<div class="fc-prop-subtitle">Token Data Dinamis</div>' +
        '<div style="font-size:11px;color:var(--studio-text-muted);line-height:1.45;">Gunakan token ini di Teks, Barcode, atau QR saat memakai template online / batch Custom Print:</div>' +
        '<div class="fc-token-chips">' +
          (state.activeOnlineType && ONLINE_DESIGNS[state.activeOnlineType]
            ? ONLINE_DESIGNS[state.activeOnlineType].tokens.map(function (tk) { return '<span class="fc-chip">' + tk + '</span>'; }).join("")
            : '<span class="fc-chip">{{main}}</span><span class="fc-chip">{{subtitle}}</span><span class="fc-chip">{{qr}}</span><span class="fc-chip">{{index}}</span>') +
        '</div>' +
      '</div>';
  }

  function bindCanvasInspector() {
    var bindNum = function (id, key, min, max, reFit) {
      var el = document.getElementById(id);
      if (!el) return;
      el.addEventListener("input", function () {
        var v = parseFloat(el.value);
        if (!isFinite(v)) return;
        state.canvas[key] = clamp(v, min, max);
        if (key === "widthMm" || key === "heightMm") {
          state.canvas.preset = "custom";
          if (dom.presetSelect) dom.presetSelect.value = "custom";
        }
        renderCanvasSurface();
        renderRulers();
        if (reFit) renderElements();
        persistState();
      });
      el.addEventListener("change", function () { pushHistory(); });
    };
    bindNum("fcCanvasW", "widthMm", 5, 400, true);
    bindNum("fcCanvasH", "heightMm", 5, 400, true);
    bindNum("fcCanvasMargin", "marginMm", 0, 20, false);
    bindNum("fcPrintCols", "printCols", 1, 10, false);
    bindNum("fcPrintRows", "printRows", 1, 20, false);
    bindNum("fcPrintGapX", "printGapXMm", 0, 20, false);
    bindNum("fcPrintGapY", "printGapYMm", 0, 20, false);
    bindNum("fcPrintOffsetX", "printOffsetXMm", -20, 50, false);
    bindNum("fcPrintOffsetY", "printOffsetYMm", -20, 50, false);
    bindNum("fcPrintPageW", "printPageWMm", 0, 400, false);
    bindNum("fcPrintPageH", "printPageHMm", 0, 400, false);
    bindNum("fcPrintCopies", "printCopies", 1, 100, false);

    var swapBtn = document.getElementById("fcSwapWH");
    if (swapBtn) {
      swapBtn.addEventListener("click", function () {
        var tmp = state.canvas.widthMm;
        state.canvas.widthMm = state.canvas.heightMm;
        state.canvas.heightMm = tmp;
        state.canvas.preset = "custom";
        if (dom.presetSelect) dom.presetSelect.value = "custom";
        renderAll();
        pushHistory();
      });
    }
    var bgEl = document.getElementById("fcCanvasBg");
    if (bgEl) {
      bgEl.addEventListener("input", function () { state.canvas.bg = bgEl.value; renderCanvasSurface(); persistState(); });
      bgEl.addEventListener("change", function () { pushHistory(); });
    }
    var gEl = document.getElementById("fcGridSize");
    if (gEl) {
      gEl.addEventListener("change", function () { state.canvas.gridSizeMm = parseFloat(gEl.value) || 1; renderCanvasSurface(); pushHistory(); });
    }
    var bindChk = function (id, key) {
      var el = document.getElementById(id);
      if (!el) return;
      el.addEventListener("change", function () {
        state.canvas[key] = el.checked;
        renderCanvasSurface();
        renderRulers();
        persistState();
      });
    };
    bindChk("fcChkGrid", "showGrid");
    bindChk("fcChkSnap", "snapToGrid");
    bindChk("fcChkRuler", "showRulers");
    bindChk("fcChkMargin", "showMargin");
  }

  function buildElementInspectorHtml(el) {
    var html = '' +
      '<div class="fc-prop-section">' +
        '<div class="fc-prop-subtitle">Posisi & Ukuran (mm)</div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>X (mm)</label><input type="number" id="fcElX" step="0.2" value="' + round1(el.x) + '"></div>' +
          '<div class="fc-prop-field"><label>Y (mm)</label><input type="number" id="fcElY" step="0.2" value="' + round1(el.y) + '"></div>' +
        '</div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>Lebar (mm)</label><input type="number" id="fcElW" step="0.2" min="0.5" value="' + round1(el.w) + '"></div>' +
          '<div class="fc-prop-field"><label>Tinggi (mm)</label><input type="number" id="fcElH" step="0.2" min="0.5" value="' + round1(el.h) + '"></div>' +
        '</div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>Rotasi (&deg;)</label><input type="number" id="fcElRot" step="1" value="' + round1(el.rotation || 0) + '"></div>' +
          '<div class="fc-prop-field"><label>Opacity</label><input type="number" id="fcElOpacity" step="0.1" min="0.1" max="1" value="' + (el.opacity != null ? el.opacity : 1) + '"></div>' +
        '</div>' +
        '<div class="fc-btn-row">' +
          '<button type="button" class="fc-prop-btn" data-rot="0">0&deg;</button>' +
          '<button type="button" class="fc-prop-btn" data-rot="90">90&deg;</button>' +
          '<button type="button" class="fc-prop-btn" data-rot="180">180&deg;</button>' +
          '<button type="button" class="fc-prop-btn" data-rot="270">270&deg;</button>' +
        '</div>' +
      '</div>';

    if (el.type === "text") {
      var fonts = ["Arial", "Arial Black", "Calibri", "Segoe UI", "Courier New", "Consolas", "Times New Roman", "Verdana"];
      html += '<div class="fc-prop-section">' +
        '<div class="fc-prop-subtitle">Konten & Tipografi</div>' +
        '<div class="fc-prop-field"><label>Isi Teks</label><textarea id="fcTxtVal">' + escapeHtml(el.text || "") + '</textarea></div>' +
        '<div class="fc-token-chips">' +
          '<button type="button" class="fc-chip" data-insert-token="{{main}}">+{{main}}</button>' +
          '<button type="button" class="fc-chip" data-insert-token="{{subtitle}}">+{{subtitle}}</button>' +
          '<button type="button" class="fc-chip" data-insert-token="{{index}}">+{{index}}</button>' +
        '</div>' +
        '<div class="fc-prop-field"><label>Font</label><select id="fcTxtFont">' +
          fonts.map(function (f) { return '<option value="' + f + '"' + (el.fontFamily === f ? " selected" : "") + '>' + f + '</option>'; }).join("") +
        '</select></div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>Ukuran (pt)</label><input type="number" id="fcTxtSize" step="0.5" min="3" max="120" value="' + (el.fontSizePt || 10) + '"></div>' +
          '<div class="fc-prop-field"><label>Warna</label><input type="color" id="fcTxtColor" value="' + escapeHtml(el.color || "#000000") + '"></div>' +
        '</div>' +
        '<div class="fc-btn-row">' +
          '<button type="button" class="fc-prop-btn' + (el.fontWeight === "bold" ? " is-active" : "") + '" id="fcTxtBold"><strong>B</strong></button>' +
          '<button type="button" class="fc-prop-btn' + (el.fontStyle === "italic" ? " is-active" : "") + '" id="fcTxtItalic"><em>I</em></button>' +
          '<button type="button" class="fc-prop-btn' + (el.textDecoration === "underline" ? " is-active" : "") + '" id="fcTxtUnderline"><u>U</u></button>' +
        '</div>' +
        '<div class="fc-btn-row">' +
          '<button type="button" class="fc-prop-btn' + (el.textAlign === "left" ? " is-active" : "") + '" data-talign="left">Kiri</button>' +
          '<button type="button" class="fc-prop-btn' + (el.textAlign === "center" ? " is-active" : "") + '" data-talign="center">Tengah</button>' +
          '<button type="button" class="fc-prop-btn' + (el.textAlign === "right" ? " is-active" : "") + '" data-talign="right">Kanan</button>' +
        '</div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>Spasi Huruf (pt)</label><input type="number" id="fcTxtLS" step="0.1" min="-2" max="10" value="' + (el.letterSpacing || 0) + '"></div>' +
          '<div class="fc-prop-field"><label>Line Height</label><input type="number" id="fcTxtLH" step="0.05" min="0.8" max="3" value="' + (el.lineHeight || 1.15) + '"></div>' +
        '</div>' +
        '<label class="fc-prop-check"><input type="checkbox" id="fcTxtSingleLine"' + (el.singleLine ? " checked" : "") + '> Satu Baris (Auto-Fit, anti terpotong)</label>' +
      '</div>';
    } else if (el.type === "barcode") {
      html += '<div class="fc-prop-section">' +
        '<div class="fc-prop-subtitle">Pengaturan Barcode 1D</div>' +
        '<div class="fc-prop-field"><label>Nilai / Data Barcode</label><input type="text" id="fcBarVal" value="' + escapeHtml(el.value || "") + '"></div>' +
        '<div class="fc-token-chips">' +
          '<button type="button" class="fc-chip" data-insert-bar="{{main}}">{{main}}</button>' +
          '<button type="button" class="fc-chip" data-insert-bar="{{qr}}">{{qr}}</button>' +
        '</div>' +
        '<div class="fc-prop-field"><label>Format</label><select id="fcBarFmt">' +
          ["CODE128", "CODE39", "EAN13", "ITF14"].map(function (f) { return '<option value="' + f + '"' + (el.format === f ? " selected" : "") + '>' + f + '</option>'; }).join("") +
        '</select></div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>Tebal Bar</label><input type="number" id="fcBarW" step="0.2" min="1" max="5" value="' + (el.barWidth || 2) + '"></div>' +
          '<div class="fc-prop-field"><label>Margin</label><input type="number" id="fcBarMargin" step="1" min="0" max="20" value="' + (el.margin != null ? el.margin : 4) + '"></div>' +
        '</div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>Ukuran Teks</label><input type="number" id="fcBarFS" step="1" min="6" max="32" value="' + (el.fontSize || 12) + '"></div>' +
          '<div class="fc-prop-field"><label>Warna Bar</label><input type="color" id="fcBarColor" value="' + escapeHtml(el.color || "#000000") + '"></div>' +
        '</div>' +
        '<label class="fc-prop-check"><input type="checkbox" id="fcBarShowVal"' + (el.displayValue ? " checked" : "") + '> Tampilkan teks di bawah</label>' +
      '</div>';
    } else if (el.type === "qr") {
      html += '<div class="fc-prop-section">' +
        '<div class="fc-prop-subtitle">Pengaturan QR Code</div>' +
        '<div class="fc-prop-field"><label>Data / Payload QR</label><textarea id="fcQrVal">' + escapeHtml(el.value || "") + '</textarea></div>' +
        '<div class="fc-token-chips">' +
          '<button type="button" class="fc-chip" data-insert-qr="{{qr}}">{{qr}}</button>' +
          '<button type="button" class="fc-chip" data-insert-qr="{{main}}">{{main}}</button>' +
        '</div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>Koreksi Error</label><select id="fcQrEcc">' +
            ["L", "M", "Q", "H"].map(function (c) { return '<option value="' + c + '"' + ((el.ecc || "M") === c ? " selected" : "") + '>' + c + '</option>'; }).join("") +
          '</select></div>' +
          '<div class="fc-prop-field"><label>Margin</label><input type="number" id="fcQrMargin" step="1" min="0" max="6" value="' + (el.margin != null ? el.margin : 1) + '"></div>' +
        '</div>' +
        '<div class="fc-prop-field"><label>Warna QR</label><input type="color" id="fcQrColor" value="' + escapeHtml(el.color || "#000000") + '"></div>' +
      '</div>';
    } else if (el.type === "line") {
      html += '<div class="fc-prop-section">' +
        '<div class="fc-prop-subtitle">Pengaturan Garis</div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>Tebal (mm)</label><input type="number" id="fcLineW" step="0.1" min="0.1" max="10" value="' + (el.strokeWidthMm || 0.4) + '"></div>' +
          '<div class="fc-prop-field"><label>Warna</label><input type="color" id="fcLineColor" value="' + escapeHtml(el.strokeColor || "#000000") + '"></div>' +
        '</div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>Gaya</label><select id="fcLineStyle"><option value="solid"' + (el.strokeStyle === "solid" ? " selected" : "") + '>Solid</option><option value="dashed"' + (el.strokeStyle === "dashed" ? " selected" : "") + '>Dashed</option></select></div>' +
          '<div class="fc-prop-field"><label>Arah</label><select id="fcLineOrient"><option value="horizontal"' + (el.orientation !== "vertical" ? " selected" : "") + '>Horizontal</option><option value="vertical"' + (el.orientation === "vertical" ? " selected" : "") + '>Vertikal</option></select></div>' +
        '</div>' +
      '</div>';
    } else if (el.type === "rect" || el.type === "ellipse") {
      var isTransparent = !el.fillColor || el.fillColor === "transparent";
      html += '<div class="fc-prop-section">' +
        '<div class="fc-prop-subtitle">Gaya Bentuk</div>' +
        '<div class="fc-prop-grid-2">' +
          '<div class="fc-prop-field"><label>Warna Garis</label><input type="color" id="fcShapeStroke" value="' + escapeHtml(el.strokeColor || "#000000") + '"></div>' +
          '<div class="fc-prop-field"><label>Tebal Garis (mm)</label><input type="number" id="fcShapeSW" step="0.1" min="0" max="10" value="' + (el.strokeWidthMm != null ? el.strokeWidthMm : 0.35) + '"></div>' +
        '</div>' +
        '<label class="fc-prop-check"><input type="checkbox" id="fcShapeFillOn"' + (!isTransparent ? " checked" : "") + '> Aktifkan Warna Isi (Fill)</label>' +
        (!isTransparent ? '<div class="fc-prop-field"><label>Warna Isi</label><input type="color" id="fcShapeFill" value="' + escapeHtml(el.fillColor || "#000000") + '"></div>' : '') +
        (el.type === "rect" ? '<div class="fc-prop-field"><label>Radius Sudut (mm)</label><input type="number" id="fcShapeBR" step="0.5" min="0" max="20" value="' + (el.borderRadiusMm || 0) + '"></div>' : '') +
        '<div class="fc-prop-field"><label>Gaya Garis</label><select id="fcShapeStyle"><option value="solid"' + (el.strokeStyle !== "dashed" ? " selected" : "") + '>Solid</option><option value="dashed"' + (el.strokeStyle === "dashed" ? " selected" : "") + '>Dashed</option></select></div>' +
      '</div>';
    } else if (el.type === "image") {
      html += '<div class="fc-prop-section">' +
        '<div class="fc-prop-subtitle">Pengaturan Gambar</div>' +
        '<div class="fc-prop-field"><label>Mode Fit</label><select id="fcImgFit">' +
          '<option value="contain"' + (el.fit === "contain" ? " selected" : "") + '>Contain (Proporsional)</option>' +
          '<option value="cover"' + (el.fit === "cover" ? " selected" : "") + '>Cover (Penuhi Kotak)</option>' +
          '<option value="fill"' + (el.fit === "fill" ? " selected" : "") + '>Stretch (Isi Penuh)</option>' +
        '</select></div>' +
        '<label class="fc-prop-check"><input type="checkbox" id="fcImgGray"' + (el.grayscale ? " checked" : "") + '> Hitam-Putih / Kontras Thermal</label>' +
        '<button type="button" class="fc-prop-btn" id="fcImgReplace">Ganti Gambar Lokal</button>' +
      '</div>';
    }

    html += '<div class="fc-prop-section">' +
      '<div class="fc-prop-subtitle">Susunan & Aksi</div>' +
      '<div class="fc-btn-row">' +
        '<button type="button" class="fc-prop-btn" id="fcActFront" title="Paling Depan">Depan</button>' +
        '<button type="button" class="fc-prop-btn" id="fcActUp" title="Maju 1 Layer">Naik</button>' +
        '<button type="button" class="fc-prop-btn" id="fcActDown" title="Mundur 1 Layer">Turun</button>' +
        '<button type="button" class="fc-prop-btn" id="fcActBack" title="Paling Belakang">Belakang</button>' +
      '</div>' +
      '<div class="fc-btn-row">' +
        '<button type="button" class="fc-prop-btn' + (el.locked ? " is-active" : "") + '" id="fcActLock">' + (el.locked ? "Buka Kunci" : "Kunci") + '</button>' +
        '<button type="button" class="fc-prop-btn" id="fcActDup">Duplikat</button>' +
        '<button type="button" class="fc-prop-btn is-danger" id="fcActDel">Hapus</button>' +
      '</div>' +
    '</div>';

    return html;
  }

  function bindElementInspector(el) {
    var bindNum = function (id, key, min, max, after) {
      var inp = document.getElementById(id);
      if (!inp) return;
      inp.addEventListener("input", function () {
        var v = parseFloat(inp.value);
        if (!isFinite(v)) return;
        if (min != null) v = Math.max(min, v);
        if (max != null) v = Math.min(max, v);
        el[key] = v;
        renderElements();
        if (after) after();
        persistState();
      });
      inp.addEventListener("change", function () { pushHistory(); });
    };

    bindNum("fcElX", "x", -200, 500);
    bindNum("fcElY", "y", -200, 500);
    bindNum("fcElW", "w", 0.5, 400);
    bindNum("fcElH", "h", 0.5, 400);
    bindNum("fcElRot", "rotation", -360, 360);
    bindNum("fcElOpacity", "opacity", 0.05, 1);

    dom.inspectorBody.querySelectorAll("[data-rot]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        el.rotation = parseInt(btn.getAttribute("data-rot"), 10) || 0;
        renderElements(); renderInspector(); pushHistory();
      });
    });

    if (el.type === "text") {
      var t = document.getElementById("fcTxtVal");
      if (t) {
        t.addEventListener("input", function () { el.text = t.value; renderElements(); renderLayers(); persistState(); });
        t.addEventListener("change", pushHistory);
      }
      dom.inspectorBody.querySelectorAll("[data-insert-token]").forEach(function (b) {
        b.addEventListener("click", function () {
          el.text = (el.text || "") + b.getAttribute("data-insert-token");
          renderElements(); renderInspector(); pushHistory();
        });
      });
      var f = document.getElementById("fcTxtFont");
      if (f) f.addEventListener("change", function () { el.fontFamily = f.value; renderElements(); pushHistory(); });
      bindNum("fcTxtSize", "fontSizePt", 2, 120);
      bindNum("fcTxtLS", "letterSpacing", -2, 10);
      bindNum("fcTxtLH", "lineHeight", 0.8, 3);
      var sl = document.getElementById("fcTxtSingleLine");
      if (sl) sl.addEventListener("change", function () { el.singleLine = sl.checked; renderElements(); pushHistory(); });
      var c = document.getElementById("fcTxtColor");
      if (c) { c.addEventListener("input", function () { el.color = c.value; renderElements(); persistState(); }); c.addEventListener("change", pushHistory); }
      var bold = document.getElementById("fcTxtBold");
      if (bold) bold.addEventListener("click", function () { el.fontWeight = el.fontWeight === "bold" ? "normal" : "bold"; renderElements(); renderInspector(); pushHistory(); });
      var ital = document.getElementById("fcTxtItalic");
      if (ital) ital.addEventListener("click", function () { el.fontStyle = el.fontStyle === "italic" ? "normal" : "italic"; renderElements(); renderInspector(); pushHistory(); });
      var und = document.getElementById("fcTxtUnderline");
      if (und) und.addEventListener("click", function () { el.textDecoration = el.textDecoration === "underline" ? "none" : "underline"; renderElements(); renderInspector(); pushHistory(); });
      dom.inspectorBody.querySelectorAll("[data-talign]").forEach(function (b) {
        b.addEventListener("click", function () { el.textAlign = b.getAttribute("data-talign"); renderElements(); renderInspector(); pushHistory(); });
      });
    } else if (el.type === "barcode") {
      var bv = document.getElementById("fcBarVal");
      if (bv) { bv.addEventListener("input", function () { el.value = bv.value; renderElements(); renderLayers(); persistState(); }); bv.addEventListener("change", pushHistory); }
      dom.inspectorBody.querySelectorAll("[data-insert-bar]").forEach(function (b) {
        b.addEventListener("click", function () { el.value = b.getAttribute("data-insert-bar"); renderElements(); renderInspector(); pushHistory(); });
      });
      var bf = document.getElementById("fcBarFmt");
      if (bf) bf.addEventListener("change", function () { el.format = bf.value; renderElements(); pushHistory(); });
      bindNum("fcBarW", "barWidth", 1, 5);
      bindNum("fcBarMargin", "margin", 0, 20);
      bindNum("fcBarFS", "fontSize", 6, 32);
      var bc = document.getElementById("fcBarColor");
      if (bc) { bc.addEventListener("input", function () { el.color = bc.value; renderElements(); persistState(); }); bc.addEventListener("change", pushHistory); }
      var bs = document.getElementById("fcBarShowVal");
      if (bs) bs.addEventListener("change", function () { el.displayValue = bs.checked; renderElements(); pushHistory(); });
    } else if (el.type === "qr") {
      var qv = document.getElementById("fcQrVal");
      if (qv) { qv.addEventListener("input", function () { el.value = qv.value; renderElements(); renderLayers(); persistState(); }); qv.addEventListener("change", pushHistory); }
      dom.inspectorBody.querySelectorAll("[data-insert-qr]").forEach(function (b) {
        b.addEventListener("click", function () { el.value = b.getAttribute("data-insert-qr"); renderElements(); renderInspector(); pushHistory(); });
      });
      var qe = document.getElementById("fcQrEcc");
      if (qe) qe.addEventListener("change", function () { el.ecc = qe.value; renderElements(); pushHistory(); });
      bindNum("fcQrMargin", "margin", 0, 6);
      var qc = document.getElementById("fcQrColor");
      if (qc) { qc.addEventListener("input", function () { el.color = qc.value; renderElements(); persistState(); }); qc.addEventListener("change", pushHistory); }
    } else if (el.type === "line") {
      bindNum("fcLineW", "strokeWidthMm", 0.1, 10);
      var lc = document.getElementById("fcLineColor");
      if (lc) { lc.addEventListener("input", function () { el.strokeColor = lc.value; renderElements(); persistState(); }); lc.addEventListener("change", pushHistory); }
      var ls = document.getElementById("fcLineStyle");
      if (ls) ls.addEventListener("change", function () { el.strokeStyle = ls.value; renderElements(); pushHistory(); });
      var lo = document.getElementById("fcLineOrient");
      if (lo) lo.addEventListener("change", function () {
        var newO = lo.value;
        if (newO !== el.orientation) {
          var tmp = el.w; el.w = el.h; el.h = tmp;
          el.orientation = newO;
          renderAll(); pushHistory();
        }
      });
    } else if (el.type === "rect" || el.type === "ellipse") {
      var ss = document.getElementById("fcShapeStroke");
      if (ss) { ss.addEventListener("input", function () { el.strokeColor = ss.value; renderElements(); persistState(); }); ss.addEventListener("change", pushHistory); }
      bindNum("fcShapeSW", "strokeWidthMm", 0, 10);
      bindNum("fcShapeBR", "borderRadiusMm", 0, 20);
      var sfOn = document.getElementById("fcShapeFillOn");
      if (sfOn) sfOn.addEventListener("change", function () {
        el.fillColor = sfOn.checked ? "#e2e8f0" : "transparent";
        renderElements(); renderInspector(); pushHistory();
      });
      var sf = document.getElementById("fcShapeFill");
      if (sf) { sf.addEventListener("input", function () { el.fillColor = sf.value; renderElements(); persistState(); }); sf.addEventListener("change", pushHistory); }
      var sst = document.getElementById("fcShapeStyle");
      if (sst) sst.addEventListener("change", function () { el.strokeStyle = sst.value; renderElements(); pushHistory(); });
    } else if (el.type === "image") {
      var imf = document.getElementById("fcImgFit");
      if (imf) imf.addEventListener("change", function () { el.fit = imf.value; renderElements(); pushHistory(); });
      var img = document.getElementById("fcImgGray");
      if (img) img.addEventListener("change", function () { el.grayscale = img.checked; renderElements(); pushHistory(); });
      var imr = document.getElementById("fcImgReplace");
      if (imr) imr.addEventListener("click", function () {
        dom.imageInput.setAttribute("data-replace-id", el.id);
        dom.imageInput.click();
      });
    }

    var bindAct = function (id, fn) {
      var b = document.getElementById(id);
      if (b) b.addEventListener("click", fn);
    };
    bindAct("fcActFront", function () { reorderElement(el.id, "front"); });
    bindAct("fcActBack", function () { reorderElement(el.id, "back"); });
    bindAct("fcActUp", function () { reorderElement(el.id, "up"); });
    bindAct("fcActDown", function () { reorderElement(el.id, "down"); });
    bindAct("fcActLock", function () { el.locked = !el.locked; renderAll(); pushHistory(); });
    bindAct("fcActDup", duplicateSelection);
    bindAct("fcActDel", deleteSelection);
  }

  function renderOnlineStatusUi() {
    document.querySelectorAll("[data-fc-online-status]").forEach(function (badge) {
      var t = badge.getAttribute("data-fc-online-status");
      var saved = state.savedOnlineTemplates && state.savedOnlineTemplates[t];
      if (saved) {
        badge.textContent = "Custom";
        badge.classList.add("is-custom");
        badge.title = "Custom aktif (" + (saved.updated_at || "tersimpan") + ")";
      } else {
        badge.textContent = "Default";
        badge.classList.remove("is-custom");
        badge.title = "Masih memakai desain default pabrik";
      }
    });
    document.querySelectorAll("[data-fc-online-tpl]").forEach(function (btn) {
      btn.classList.toggle("is-active", btn.getAttribute("data-fc-online-tpl") === state.activeOnlineType);
    });
    if (!dom.onlineBanner) return;
    if (!state.activeOnlineType || !ONLINE_DESIGNS[state.activeOnlineType]) {
      dom.onlineBanner.style.display = "none";
      return;
    }
    var def = ONLINE_DESIGNS[state.activeOnlineType];
    var savedTpl = state.savedOnlineTemplates[state.activeOnlineType];
    dom.onlineBanner.style.display = "flex";
    if (dom.onlineBadge) dom.onlineBadge.textContent = def.badge || "MODE ONLINE";
    if (dom.onlineApply) dom.onlineApply.textContent = def.applyLabel || "Terapkan ke Online";
    dom.onlineTitle.textContent = def.title;
    dom.onlineMeta.textContent = savedTpl
      ? ("Custom Aktif • Tersimpan " + (savedTpl.updated_at || ""))
      : "Default Bawaan Pabrik (belum di-override)";
  }

  function fetchOnlineTemplates() {
    fetch("api_print_templates.php?action=get_all&t=" + Date.now(), { cache: "no-store" })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (json && json.success && json.templates) {
          state.savedOnlineTemplates = json.templates;
          renderOnlineStatusUi();
        }
      })
      .catch(function () {});
  }

  function loadOnlineDesign(type, forceDefault) {
    var def = ONLINE_DESIGNS[type];
    if (!def) return;
    var saved = !forceDefault && state.savedOnlineTemplates ? state.savedOnlineTemplates[type] : null;
    var source = saved || def;

    state.activeOnlineType = type;
    state.canvas = Object.assign({
      widthMm: 26.65, heightMm: 11.34, bg: "#ffffff", marginMm: 0.6,
      gridSizeMm: 0.5, showGrid: true, snapToGrid: true, showRulers: true, showMargin: true,
      preset: "custom", printCols: 1, printRows: 1, printGapXMm: 0, printGapYMm: 0,
      printOffsetXMm: 0, printOffsetYMm: 0, printPageWMm: 0, printPageHMm: 0, printCopies: 1
    }, deepClone(source.canvas));
    state.elements = deepClone(source.elements);
    state.selectedIds = [];
    if (dom.presetSelect) dom.presetSelect.value = state.canvas.preset || "custom";

    zoomToFit();
    renderAll();
    pushHistory();
    showToast(saved
      ? ("Desain custom " + def.title + " dimuat")
      : ("Desain default " + def.title + " dimuat"));
  }

  function applyOnlineDesign() {
    if (!state.activeOnlineType || !ONLINE_DESIGNS[state.activeOnlineType]) return;
    var type = state.activeOnlineType;
    var def = ONLINE_DESIGNS[type];
    var tpl = {
      canvas: deepClone(state.canvas),
      elements: deepClone(state.elements)
    };
    fetch("api_print_templates.php?action=save", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ type: type, template: tpl })
    })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!json || !json.success) {
          alert((json && json.error) ? json.error : "Gagal menyimpan desain.");
          return;
        }
        state.savedOnlineTemplates[type] = Object.assign({}, tpl, { updated_at: json.updated_at || "baru saja" });
        renderOnlineStatusUi();
        showToast(def.badge === "OFFLINE"
          ? ("Desain disimpan ke Template Offline (" + def.title + ")")
          : ("Desain diterapkan ke Mode Online (" + def.title + ")"));
      })
      .catch(function (err) {
        alert("Gagal menyimpan desain: " + err.message);
      });
  }

  function resetOnlineDesign() {
    if (!state.activeOnlineType || !ONLINE_DESIGNS[state.activeOnlineType]) return;
    var type = state.activeOnlineType;
    var def = ONLINE_DESIGNS[type];
    if (!confirm("Kembalikan desain " + def.title + " di Mode Online ke bawaan pabrik?")) return;

    fetch("api_print_templates.php?action=reset", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ type: type })
    })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!json || !json.success) {
          alert((json && json.error) ? json.error : "Gagal mereset desain.");
          return;
        }
        state.savedOnlineTemplates[type] = null;
        loadOnlineDesign(type, true);
        renderOnlineStatusUi();
        showToast("Desain " + def.title + " dikembalikan ke default");
      })
      .catch(function (err) {
        alert("Gagal mereset desain: " + err.message);
      });
  }

  function renderAll() {
    renderCanvasSurface();
    renderElements();
    renderLayers();
    renderInspector();
    renderBatchBanner();
    renderOnlineStatusUi();
    requestAnimationFrame(renderRulers);
  }

  // ============================================================
  // ELEMENT ACTIONS
  // ============================================================
  function reorderElement(id, dir) {
    var idx = state.elements.findIndex(function (e) { return e.id === id; });
    if (idx === -1) return;
    var item = state.elements.splice(idx, 1)[0];
    if (dir === "front") state.elements.push(item);
    else if (dir === "back") state.elements.unshift(item);
    else if (dir === "up") state.elements.splice(Math.min(state.elements.length, idx + 1), 0, item);
    else if (dir === "down") state.elements.splice(Math.max(0, idx - 1), 0, item);
    renderElements();
    renderLayers();
    pushHistory();
  }

  function deleteSelection() {
    if (state.selectedIds.length === 0) return;
    state.elements = state.elements.filter(function (e) {
      return state.selectedIds.indexOf(e.id) === -1 || e.locked;
    });
    state.selectedIds = [];
    renderAll();
    pushHistory();
  }

  function duplicateSelection() {
    var sel = getSelectedElements();
    if (sel.length === 0) return;
    var newIds = [];
    sel.forEach(function (src) {
      var copy = deepClone(src);
      copy.id = uid(src.type);
      copy.locked = false;
      copy.x = round1(copy.x + 2);
      copy.y = round1(copy.y + 2);
      state.elements.push(copy);
      newIds.push(copy.id);
    });
    state.selectedIds = newIds;
    renderAll();
    pushHistory();
    showToast("Elemen diduplikat");
  }

  function alignSelection(mode) {
    var sel = getSelectedElements().filter(function (e) { return !e.locked; });
    if (sel.length === 0) return;
    var cw = state.canvas.widthMm;
    var ch = state.canvas.heightMm;
    sel.forEach(function (el) {
      if (mode === "left") el.x = 0;
      else if (mode === "centerH") el.x = round1((cw - el.w) / 2);
      else if (mode === "right") el.x = round1(cw - el.w);
      else if (mode === "top") el.y = 0;
      else if (mode === "centerV") el.y = round1((ch - el.h) / 2);
      else if (mode === "bottom") el.y = round1(ch - el.h);
    });
    renderElements();
    renderInspector();
    pushHistory();
  }

  function syncWorkspaceHeight() {
    if (!dom.root) return;
    var header = document.querySelector(".studio-header");
    var headerH = header ? Math.ceil(header.getBoundingClientRect().height) : 116;
    dom.root.style.setProperty("--fc-header-h", headerH + "px");
  }

  function zoomToFit() {
    var vp = dom.viewport;
    if (!vp) return;
    autoFitActive = true;
    var padX = Math.max(44, Math.min(110, Math.round(vp.clientWidth * 0.12)));
    var padY = Math.max(44, Math.min(110, Math.round(vp.clientHeight * 0.14)));
    var availW = Math.max(160, vp.clientWidth - padX);
    var availH = Math.max(120, vp.clientHeight - padY);
    var zW = availW / (state.canvas.widthMm * BASE_PX_PER_MM);
    var zH = availH / (state.canvas.heightMm * BASE_PX_PER_MM);
    state.zoom = clamp(Math.round(Math.min(zW, zH) * 20) / 20, 0.25, 6.0);
    renderCanvasSurface();
    renderElements();
    requestAnimationFrame(renderRulers);
  }

  // ============================================================
  // POINTER INTERACTION (DRAG, RESIZE, MARQUEE, SMART GUIDES)
  // ============================================================
  function clearGuides() {
    dom.guidesLayer.innerHTML = "";
  }

  function showGuide(type, posMm) {
    var line = document.createElement("div");
    line.className = "fc-guide-line " + type;
    if (type === "v") line.style.left = mmToPx(posMm) + "px";
    else line.style.top = mmToPx(posMm) + "px";
    dom.guidesLayer.appendChild(line);
  }

  function computeSmartSnap(movingEl, proposedX, proposedY) {
    clearGuides();
    if (!state.canvas.snapToGrid) return { x: round1(proposedX), y: round1(proposedY) };
    var thresh = 0.7; // mm
    var bestX = proposedX;
    var bestY = proposedY;
    var guideX = null;
    var guideY = null;

    var xTargets = [0, state.canvas.widthMm / 2, state.canvas.widthMm];
    var yTargets = [0, state.canvas.heightMm / 2, state.canvas.heightMm];

    state.elements.forEach(function (other) {
      if (state.selectedIds.indexOf(other.id) !== -1 || !other.visible) return;
      xTargets.push(other.x, other.x + other.w / 2, other.x + other.w);
      yTargets.push(other.y, other.y + other.h / 2, other.y + other.h);
    });

    var bestDx = thresh;
    xTargets.forEach(function (tx) {
      // left, center, right edges of moving element
      [0, movingEl.w / 2, movingEl.w].forEach(function (off) {
        var d = Math.abs((proposedX + off) - tx);
        if (d < bestDx) { bestDx = d; bestX = tx - off; guideX = tx; }
      });
    });
    if (guideX !== null) showGuide("v", guideX);
    else bestX = snapVal(proposedX);

    var bestDy = thresh;
    yTargets.forEach(function (ty) {
      [0, movingEl.h / 2, movingEl.h].forEach(function (off) {
        var d = Math.abs((proposedY + off) - ty);
        if (d < bestDy) { bestDy = d; bestY = ty - off; guideY = ty; }
      });
    });
    if (guideY !== null) showGuide("h", guideY);
    else bestY = snapVal(proposedY);

    return { x: round1(bestX), y: round1(bestY) };
  }

  function startInlineTextEdit(el) {
    if (el.locked || el.type !== "text") return;
    editingTextId = el.id;
    renderElements();
    var editor = document.createElement("textarea");
    editor.className = "fc-el-text-editor";
    editor.value = el.text || "";
    editor.style.position = "absolute";
    editor.style.left = mmToPx(el.x) + "px";
    editor.style.top = mmToPx(el.y) + "px";
    editor.style.width = Math.max(40, mmToPx(el.w)) + "px";
    editor.style.height = Math.max(24, mmToPx(el.h)) + "px";
    editor.style.fontFamily = (el.fontFamily || "Arial") + ", sans-serif";
    editor.style.fontSize = (el.fontSizePt * (1.333333 / 3.779527559) * pxPerMm()) + "px";
    editor.style.fontWeight = el.fontWeight || "normal";
    editor.style.textAlign = el.textAlign || "left";
    editor.style.zIndex = 50;
    dom.canvas.appendChild(editor);
    editor.focus();
    editor.select();

    var finish = function () {
      if (editingTextId !== el.id) return;
      el.text = editor.value;
      editingTextId = null;
      editor.remove();
      renderAll();
      pushHistory();
    };
    editor.addEventListener("blur", finish);
    editor.addEventListener("keydown", function (e) {
      if (e.key === "Escape") { finish(); }
      if (e.key === "Enter" && !e.shiftKey) { e.preventDefault(); finish(); }
    });
  }

  function bindStageEvents() {
    dom.canvas.addEventListener("mousedown", function (e) {
      if (editingTextId) return;

      // Resize handle?
      var handle = e.target.closest(".fc-handle");
      if (handle) {
        e.preventDefault();
        e.stopPropagation();
        var hid = handle.getAttribute("data-fc-handle-id");
        var dir = handle.getAttribute("data-dir");
        var target = getElById(hid);
        if (!target || target.locked) return;
        var startMouseX = e.clientX;
        var startMouseY = e.clientY;
        var orig = { x: target.x, y: target.y, w: target.w, h: target.h };

        var onMove = function (ev) {
          var dx = pxToMm(ev.clientX - startMouseX);
          var dy = pxToMm(ev.clientY - startMouseY);
          var nx = orig.x, ny = orig.y, nw = orig.w, nh = orig.h;
          if (dir.indexOf("e") !== -1) nw = Math.max(0.5, orig.w + dx);
          if (dir.indexOf("s") !== -1) nh = Math.max(0.5, orig.h + dy);
          if (dir.indexOf("w") !== -1) {
            nw = Math.max(0.5, orig.w - dx);
            nx = orig.x + (orig.w - nw);
          }
          if (dir.indexOf("n") !== -1) {
            nh = Math.max(0.5, orig.h - dy);
            ny = orig.y + (orig.h - nh);
          }
          if (ev.shiftKey && (target.type === "qr" || target.type === "image")) {
            var ratio = orig.w / Math.max(0.1, orig.h);
            if (Math.abs(dx) > Math.abs(dy)) nh = nw / ratio;
            else nw = nh * ratio;
          }
          target.x = snapVal(nx);
          target.y = snapVal(ny);
          target.w = Math.max(0.5, snapVal(nw));
          target.h = Math.max(0.5, snapVal(nh));
          renderElements();
        };
        var onUp = function () {
          document.removeEventListener("mousemove", onMove);
          document.removeEventListener("mouseup", onUp);
          renderInspector();
          pushHistory();
        };
        document.addEventListener("mousemove", onMove);
        document.addEventListener("mouseup", onUp);
        return;
      }

      // Element click / drag?
      var elNode = e.target.closest(".fc-el");
      if (elNode) {
        e.preventDefault();
        var id = elNode.getAttribute("data-fc-id");
        if (e.shiftKey) {
          var pos = state.selectedIds.indexOf(id);
          if (pos === -1) state.selectedIds.push(id);
          else state.selectedIds.splice(pos, 1);
          renderAll();
          return;
        }
        if (state.selectedIds.indexOf(id) === -1) {
          state.selectedIds = [id];
          renderAll();
        }
        var movable = getSelectedElements().filter(function (item) { return !item.locked; });
        if (movable.length === 0) return;

        var startX = e.clientX;
        var startY = e.clientY;
        var moved = false;
        var origins = movable.map(function (item) { return { el: item, x: item.x, y: item.y }; });

        var onDragMove = function (ev) {
          var dxMm = pxToMm(ev.clientX - startX);
          var dyMm = pxToMm(ev.clientY - startY);
          if (!moved && Math.abs(ev.clientX - startX) < 2 && Math.abs(ev.clientY - startY) < 2) return;
          moved = true;
          if (origins.length === 1) {
            var snapped = computeSmartSnap(origins[0].el, origins[0].x + dxMm, origins[0].y + dyMm);
            origins[0].el.x = snapped.x;
            origins[0].el.y = snapped.y;
          } else {
            clearGuides();
            origins.forEach(function (o) {
              o.el.x = snapVal(o.x + dxMm);
              o.el.y = snapVal(o.y + dyMm);
            });
          }
          renderElements();
        };
        var onDragUp = function () {
          document.removeEventListener("mousemove", onDragMove);
          document.removeEventListener("mouseup", onDragUp);
          clearGuides();
          if (moved) {
            renderInspector();
            pushHistory();
          }
        };
        document.addEventListener("mousemove", onDragMove);
        document.addEventListener("mouseup", onDragUp);
        return;
      }

      // Empty canvas click => marquee select or deselect
      if (!e.shiftKey) state.selectedIds = [];
      renderAll();

      var cRect = dom.canvas.getBoundingClientRect();
      var mStartX = e.clientX - cRect.left;
      var mStartY = e.clientY - cRect.top;
      dom.marquee.style.display = "none";

      var onMarqueeMove = function (ev) {
        var curX = ev.clientX - cRect.left;
        var curY = ev.clientY - cRect.top;
        var x = Math.min(mStartX, curX);
        var y = Math.min(mStartY, curY);
        var w = Math.abs(curX - mStartX);
        var h = Math.abs(curY - mStartY);
        if (w < 4 && h < 4) return;
        dom.marquee.style.display = "block";
        dom.marquee.style.left = x + "px";
        dom.marquee.style.top = y + "px";
        dom.marquee.style.width = w + "px";
        dom.marquee.style.height = h + "px";
        var x1 = pxToMm(x), y1 = pxToMm(y), x2 = pxToMm(x + w), y2 = pxToMm(y + h);
        state.selectedIds = [];
        state.elements.forEach(function (item) {
          if (!item.visible) return;
          if (item.x + item.w >= x1 && item.x <= x2 && item.y + item.h >= y1 && item.y <= y2) {
            state.selectedIds.push(item.id);
          }
        });
        renderElements();
      };
      var onMarqueeUp = function () {
        document.removeEventListener("mousemove", onMarqueeMove);
        document.removeEventListener("mouseup", onMarqueeUp);
        dom.marquee.style.display = "none";
        renderLayers();
        renderInspector();
      };
      document.addEventListener("mousemove", onMarqueeMove);
      document.addEventListener("mouseup", onMarqueeUp);
    });

    dom.canvas.addEventListener("dblclick", function (e) {
      var elNode = e.target.closest(".fc-el");
      if (!elNode) return;
      var el = getElById(elNode.getAttribute("data-fc-id"));
      if (el && el.type === "text") {
        startInlineTextEdit(el);
      }
    });

    dom.canvas.addEventListener("mousemove", function (e) {
      var cRect = dom.canvas.getBoundingClientRect();
      var xm = round1(pxToMm(e.clientX - cRect.left));
      var ym = round1(pxToMm(e.clientY - cRect.top));
      if (dom.statusCursor) {
        dom.statusCursor.innerHTML = "X: " + xm.toFixed(1) + " mm &nbsp; Y: " + ym.toFixed(1) + " mm";
      }
    });

    dom.viewport.addEventListener("scroll", function () { renderRulers(); });
    window.addEventListener("resize", function () {
      syncWorkspaceHeight();
      if (resizeTimer) clearTimeout(resizeTimer);
      resizeTimer = setTimeout(function () {
        if (autoFitActive) zoomToFit();
        else renderRulers();
      }, 60);
    });

    if (typeof window.ResizeObserver === "function") {
      var ro = new window.ResizeObserver(function () {
        syncWorkspaceHeight();
        if (resizeTimer) clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function () {
          if (autoFitActive) zoomToFit();
          else renderRulers();
        }, 50);
      });
      var hdr = document.querySelector(".studio-header");
      if (hdr) ro.observe(hdr);
      if (dom.viewport) ro.observe(dom.viewport);
    }

    // Re-render rulers when theme toggles
    var themeBtn = document.getElementById("themeToggleBtn");
    if (themeBtn) {
      themeBtn.addEventListener("click", function () { setTimeout(renderRulers, 30); });
    }
  }

  // ============================================================
  // KEYBOARD SHORTCUTS
  // ============================================================
  function bindKeyboard() {
    window.addEventListener("keydown", function (e) {
      var printModal = document.getElementById("appPrintModalOverlay");
      if (printModal && printModal.classList.contains("is-open")) return;
      if (editingTextId) return;
      if (e.target && e.target.matches && e.target.matches("input, textarea, select")) return;

      var ctrl = e.ctrlKey || e.metaKey;
      var k = e.key.toLowerCase();

      if (ctrl && k === "z" && !e.shiftKey) { e.preventDefault(); undo(); return; }
      if (ctrl && (k === "y" || (k === "z" && e.shiftKey))) { e.preventDefault(); redo(); return; }
      if (ctrl && k === "d") { e.preventDefault(); duplicateSelection(); return; }
      if (ctrl && k === "a") {
        e.preventDefault();
        state.selectedIds = state.elements.filter(function (el) { return el.visible; }).map(function (el) { return el.id; });
        renderAll();
        return;
      }
      if (ctrl && k === "c") {
        clipboard = deepClone(getSelectedElements());
        if (clipboard.length) showToast(clipboard.length + " elemen disalin");
        return;
      }
      if (ctrl && k === "v" && clipboard.length) {
        e.preventDefault();
        var ids = [];
        clipboard.forEach(function (src) {
          var copy = deepClone(src);
          copy.id = uid(src.type);
          copy.locked = false;
          copy.x = round1(copy.x + 2);
          copy.y = round1(copy.y + 2);
          state.elements.push(copy);
          ids.push(copy.id);
        });
        state.selectedIds = ids;
        renderAll();
        pushHistory();
        return;
      }
      if (e.key === "Delete" || e.key === "Backspace") {
        if (state.selectedIds.length) { e.preventDefault(); deleteSelection(); }
        return;
      }
      if (e.key === "Escape") {
        state.selectedIds = [];
        renderAll();
        return;
      }
      if (["ArrowLeft", "ArrowRight", "ArrowUp", "ArrowDown"].indexOf(e.key) !== -1 && state.selectedIds.length) {
        e.preventDefault();
        var step = e.shiftKey ? 2 : 0.5;
        var changed = false;
        getSelectedElements().forEach(function (el) {
          if (el.locked) return;
          if (e.key === "ArrowLeft") el.x = round1(el.x - step);
          if (e.key === "ArrowRight") el.x = round1(el.x + step);
          if (e.key === "ArrowUp") el.y = round1(el.y - step);
          if (e.key === "ArrowDown") el.y = round1(el.y + step);
          changed = true;
        });
        if (changed) { renderElements(); renderInspector(); pushHistory(); }
        return;
      }
      if (!ctrl) {
        if (k === "t") addElement("text");
        else if (k === "b") addElement("barcode");
        else if (k === "q") addElement("qr");
        else if (k === "l") addElement("line");
        else if (k === "r") addElement("rect");
        else if (k === "e") addElement("ellipse");
      }
    });
  }

  // ============================================================
  // TEMPLATES & CUSTOM PRINT IMPORT
  // ============================================================
  function applyQuickTemplate(tpl) {
    state.elements = [];
    if (tpl === "pcb_label") {
      Object.assign(state.canvas, { widthMm: 26.6, heightMm: 11.3, marginMm: 0.8, preset: "pcb_single" });
      state.elements.push(
        Object.assign(createElementDefaults("barcode"), { x: 1.5, y: 1.2, w: 23.6, h: 6.2, value: "{{main}}", displayValue: false, barWidth: 2, margin: 0 }),
        Object.assign(createElementDefaults("text"), { x: 1, y: 7.5, w: 24.6, h: 3.1, text: "{{main}}", fontSizePt: 7, fontWeight: "bold", textAlign: "center" })
      );
    } else if (tpl === "nameplate_label") {
      Object.assign(state.canvas, { widthMm: 48.9, heightMm: 16.02, marginMm: 1, preset: "nameplate_single" });
      state.elements.push(
        Object.assign(createElementDefaults("barcode"), { x: 1.5, y: 1.5, w: 32, h: 7.5, value: "{{main}}", displayValue: false, barWidth: 1.8, margin: 0 }),
        Object.assign(createElementDefaults("text"), { x: 1.5, y: 9.4, w: 32, h: 2.8, text: "{{main}}", fontSizePt: 7, fontWeight: "bold", textAlign: "left" }),
        Object.assign(createElementDefaults("text"), { x: 1.5, y: 12.2, w: 32, h: 2.6, text: "{{subtitle}}", fontSizePt: 5.5, fontWeight: "normal", textAlign: "left" }),
        Object.assign(createElementDefaults("qr"), { x: 35.5, y: 2.2, w: 11.5, h: 11.5, value: "{{qr}}", ecc: "L", margin: 1 })
      );
    } else if (tpl === "ev_sn_label") {
      Object.assign(state.canvas, { widthMm: 80, heightMm: 28, marginMm: 1.5, preset: "ev_sn" });
      state.elements.push(
        Object.assign(createElementDefaults("qr"), { x: 3.2, y: 4, w: 20, h: 20, value: "{{qr}}", ecc: "M", margin: 1 }),
        Object.assign(createElementDefaults("text"), { x: 26, y: 4, w: 50, h: 4, text: "Nomor Serial:", fontSizePt: 8, fontWeight: "bold", textAlign: "left" }),
        Object.assign(createElementDefaults("text"), { x: 26, y: 8.5, w: 50, h: 11, text: "{{main}}", fontFamily: "Arial Black", fontSizePt: 16, fontWeight: "bold", textAlign: "left", lineHeight: 1.05 }),
        Object.assign(createElementDefaults("text"), { x: 26, y: 20, w: 50, h: 4, text: "{{subtitle}}", fontSizePt: 8.5, fontWeight: "bold", textAlign: "left" })
      );
    } else {
      // shipping_label
      Object.assign(state.canvas, { widthMm: 60, heightMm: 40, marginMm: 2, preset: "label_60x40" });
      state.elements.push(
        Object.assign(createElementDefaults("rect"), { x: 1.5, y: 1.5, w: 57, h: 37, strokeWidthMm: 0.4, borderRadiusMm: 1 }),
        Object.assign(createElementDefaults("text"), { x: 4, y: 3.5, w: 52, h: 6, text: "LABEL PRODUKSI", fontSizePt: 12, fontWeight: "bold", textAlign: "center" }),
        Object.assign(createElementDefaults("line"), { x: 4, y: 10.5, w: 52, h: 0.5, strokeWidthMm: 0.35 }),
        Object.assign(createElementDefaults("barcode"), { x: 6, y: 13, w: 48, h: 14, value: "HXE3100001", displayValue: true, fontSize: 12, barWidth: 2, margin: 2 }),
        Object.assign(createElementDefaults("text"), { x: 4, y: 30, w: 52, h: 6, text: "Batch / Tanggal Produksi", fontSizePt: 8, fontWeight: "normal", textAlign: "center" })
      );
    }
    if (dom.presetSelect) dom.presetSelect.value = state.canvas.preset;
    state.selectedIds = [];
    zoomToFit();
    renderAll();
    pushHistory();
    showToast("Template dimuat");
  }

  function importFromCustomPrint(payload) {
    if (!payload) return;
    var items = Array.isArray(payload.items) ? payload.items : [];
    state.batchItems = items;
    state.batchPreviewIdx = 0;

    var layout = payload.layout || "custom_size";
    var hasSub = items.some(function (it) { return it && it.subtitle; }) || !!(payload.subText || "").trim();
    var hasQr = items.some(function (it) { return it && it.qr; }) || !!(payload.qrText || "").trim();
    var genBar = payload.generateBarcode !== false;

    state.elements = [];

    if (layout === "pcb") {
      Object.assign(state.canvas, { widthMm: 26.6, heightMm: 11.3, marginMm: 0.8, preset: "pcb_single", printCols: 3, printRows: 3, printGapXMm: 0, printGapYMm: 0 });
      if (genBar) {
        state.elements.push(Object.assign(createElementDefaults("barcode"), { x: 1.4, y: 1.0, w: 23.8, h: hasSub ? 5.2 : 6.4, value: items.length ? "{{main}}" : "HXE3100001", displayValue: false, barWidth: 2, margin: 0 }));
      }
      state.elements.push(Object.assign(createElementDefaults("text"), { x: 1, y: genBar ? (hasSub ? 6.2 : 7.4) : 2.5, w: 24.6, h: 2.8, text: items.length ? "{{main}}" : "HXE3100001", fontSizePt: 7, fontWeight: "bold", textAlign: "center" }));
      if (hasSub) {
        state.elements.push(Object.assign(createElementDefaults("text"), { x: 1, y: 8.8, w: 24.6, h: 2.2, text: "{{subtitle}}", fontSizePt: 4.5, fontWeight: "normal", textAlign: "center" }));
      }
    } else if (layout === "nameplate" || layout === "ke_modem") {
      Object.assign(state.canvas, { widthMm: 48.9, heightMm: 16.02, marginMm: 1, preset: "nameplate_single", printCols: 2, printRows: 1, printGapXMm: 0, printGapYMm: 0 });
      var rightW = hasQr ? 32 : 45.5;
      if (genBar) {
        state.elements.push(Object.assign(createElementDefaults("barcode"), { x: 1.5, y: 1.5, w: rightW, h: 7.4, value: items.length ? "{{main}}" : "PLN00001", displayValue: false, barWidth: 1.8, margin: 0 }));
      }
      state.elements.push(Object.assign(createElementDefaults("text"), { x: 1.5, y: genBar ? 9.3 : 3.5, w: rightW, h: 3, text: items.length ? "{{main}}" : "PLN00001", fontSizePt: 7.5, fontWeight: "bold", textAlign: "left" }));
      if (hasSub) {
        state.elements.push(Object.assign(createElementDefaults("text"), { x: 1.5, y: 12.4, w: rightW, h: 2.6, text: "{{subtitle}}", fontSizePt: 5.5, fontWeight: "normal", textAlign: "left" }));
      }
      if (hasQr) {
        state.elements.push(Object.assign(createElementDefaults("qr"), { x: 35.5, y: 2.2, w: 11.5, h: 11.5, value: "{{qr}}", ecc: "L", margin: 1 }));
      }
    } else {
      var lw = parseFloat(payload.widthMm) || 50;
      var lh = parseFloat(payload.heightMm) || 25;
      Object.assign(state.canvas, {
        widthMm: lw,
        heightMm: lh,
        marginMm: 1.5,
        preset: "custom",
        printCols: parseInt(payload.cols, 10) || 1,
        printRows: parseInt(payload.rows, 10) || 1,
        printGapXMm: 0,
        printGapYMm: 0,
        printCopies: parseInt(payload.copyCount, 10) || 1
      });
      var contentW = hasQr ? round1(lw * 0.68 - 3) : round1(lw - 4);
      if (genBar) {
        state.elements.push(Object.assign(createElementDefaults("barcode"), { x: 2, y: 2, w: contentW, h: round1(lh * 0.48), value: items.length ? "{{main}}" : "CUSTOM-001", displayValue: false, barWidth: 2, margin: 2 }));
      }
      state.elements.push(Object.assign(createElementDefaults("text"), { x: 2, y: genBar ? round1(lh * 0.54) : round1(lh * 0.25), w: contentW, h: round1(lh * 0.2), text: items.length ? "{{main}}" : "CUSTOM-001", fontSizePt: 9, fontWeight: "bold", textAlign: "center" }));
      if (hasSub) {
        state.elements.push(Object.assign(createElementDefaults("text"), { x: 2, y: round1(lh * 0.76), w: contentW, h: round1(lh * 0.16), text: "{{subtitle}}", fontSizePt: 7, fontWeight: "normal", textAlign: "center" }));
      }
      if (hasQr) {
        var qs = round1(Math.min(lw * 0.28, lh * 0.78));
        state.elements.push(Object.assign(createElementDefaults("qr"), { x: round1(lw - qs - 2), y: round1((lh - qs) / 2), w: qs, h: qs, value: "{{qr}}", ecc: "M", margin: 1 }));
      }
    }

    if (dom.presetSelect) dom.presetSelect.value = state.canvas.preset;
    state.selectedIds = [];
    zoomToFit();
    renderAll();
    pushHistory();
    showToast("Data diimpor dari Custom Print (" + (items.length || 1) + " item)");
  }

  // ============================================================
  // PRINT (EXACT MM VIA APPPRINTER)
  // ============================================================
  function buildSlotHtml(batchItem, idx) {
    var html = '<div class="fc-print-slot" style="position:relative;width:' + state.canvas.widthMm + 'mm;height:' + state.canvas.heightMm + 'mm;background:' + escapeHtml(state.canvas.bg || "#ffffff") + ';overflow:hidden;box-sizing:border-box;">';
    state.elements.forEach(function (el) {
      if (!el.visible) return;
      html += '<div style="position:absolute;left:' + el.x + 'mm;top:' + el.y + 'mm;width:' + el.w + 'mm;height:' + el.h + 'mm;opacity:' + (el.opacity != null ? el.opacity : 1) + ';transform:rotate(' + (el.rotation || 0) + 'deg);transform-origin:center center;box-sizing:border-box;overflow:hidden;">' +
        buildElementInnerHtml(el, batchItem, idx, true) +
        '</div>';
    });
    html += '</div>';
    return html;
  }

  function printCanvas() {
    var cols = Math.max(1, parseInt(state.canvas.printCols, 10) || 1);
    var rows = Math.max(1, parseInt(state.canvas.printRows, 10) || 1);
    var gapX = Math.max(0, parseFloat(state.canvas.printGapXMm) || 0);
    var gapY = Math.max(0, parseFloat(state.canvas.printGapYMm) || 0);
    var offsetX = parseFloat(state.canvas.printOffsetXMm) || 0;
    var offsetY = parseFloat(state.canvas.printOffsetYMm) || 0;
    var perPage = cols * rows;

    var autoW = round1(cols * state.canvas.widthMm + (cols - 1) * gapX);
    var autoH = round1(rows * state.canvas.heightMm + (rows - 1) * gapY);
    var sheetW = (parseFloat(state.canvas.printPageWMm) > 0) ? parseFloat(state.canvas.printPageWMm) : autoW;
    var sheetH = (parseFloat(state.canvas.printPageHMm) > 0) ? parseFloat(state.canvas.printPageHMm) : autoH;

    var jobs = [];
    if (state.activeOnlineType && ONLINE_DESIGNS[state.activeOnlineType]) {
      var sample = ONLINE_DESIGNS[state.activeOnlineType].sample;
      for (var t = 0; t < perPage; t++) {
        jobs.push({ item: sample, idx: t });
      }
    } else if (state.batchItems.length > 0) {
      state.batchItems.forEach(function (it, i) { jobs.push({ item: it, idx: i }); });
    } else {
      var copies = Math.max(1, parseInt(state.canvas.printCopies, 10) || 1);
      for (var c = 0; c < copies; c++) {
        jobs.push({ item: null, idx: c });
      }
    }

    var pagesHtml = "";
    for (var p = 0; p < jobs.length; p += perPage) {
      pagesHtml += '<div class="page" style="position:relative;width:' + sheetW + 'mm;height:' + sheetH + 'mm;background:#fff;overflow:hidden;box-sizing:border-box;page-break-after:always;">';
      pagesHtml += '<div style="position:absolute;left:' + offsetX + 'mm;top:' + offsetY + 'mm;display:grid;grid-template-columns:repeat(' + cols + ',' + state.canvas.widthMm + 'mm);grid-auto-rows:' + state.canvas.heightMm + 'mm;column-gap:' + gapX + 'mm;row-gap:' + gapY + 'mm;">';
      for (var s = 0; s < perPage; s++) {
        var j = jobs[p + s];
        if (j) pagesHtml += buildSlotHtml(j.item, j.idx);
        else pagesHtml += '<div style="width:' + state.canvas.widthMm + 'mm;height:' + state.canvas.heightMm + 'mm;"></div>';
      }
      pagesHtml += '</div></div>';
    }

    var w = window.open("", "_blank");
    if (!w) {
      alert("Pop-up diblokir oleh browser. Izinkan pop-up untuk mencetak.");
      return;
    }
    w.document.write('<!DOCTYPE html><html lang="id" translate="no"><head><meta charset="UTF-8"><title>Cetak Free Canvas</title>');
    w.document.write('<style>');
    w.document.write('@page { size: ' + sheetW + 'mm ' + sheetH + 'mm; margin: 0 !important; }');
    w.document.write('* { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }');
    w.document.write('html, body { margin: 0 !important; padding: 0 !important; background: #fff; }');
    w.document.write('.page { page-break-inside: avoid; break-inside: avoid; }');
    w.document.write('.page:last-of-type { page-break-after: auto !important; break-after: auto !important; }');
    w.document.write('.fc-el-text { width:100%; height:100%; display:flex; flex-direction:column; white-space:pre-wrap; word-break:break-word; }');
    w.document.write('.fc-el-barcode svg, .fc-el-qr svg { width:100%; height:100%; display:block; }');
    w.document.write('</style></head><body>');
    w.document.write(pagesHtml);
    w.document.write('</body></html>');
    w.document.close();
  }

  // ============================================================
  // JSON EXPORT / IMPORT & IMAGE UPLOAD
  // ============================================================
  function exportJson() {
    var payload = {
      app: "PCBBarcodePrint_FreeCanvas",
      version: 1,
      canvas: state.canvas,
      elements: state.elements
    };
    var blob = new Blob([JSON.stringify(payload, null, 2)], { type: "application/json" });
    var url = URL.createObjectURL(blob);
    var a = document.createElement("a");
    a.href = url;
    a.download = "label-design-" + round1(state.canvas.widthMm) + "x" + round1(state.canvas.heightMm) + "mm.json";
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
    showToast("Desain disimpan ke file JSON");
  }

  function handleJsonImport(file) {
    if (!file) return;
    var reader = new FileReader();
    reader.onload = function () {
      try {
        var data = JSON.parse(String(reader.result || "{}"));
        if (data.canvas) Object.assign(state.canvas, data.canvas);
        if (Array.isArray(data.elements)) state.elements = data.elements;
        state.selectedIds = [];
        if (dom.presetSelect) dom.presetSelect.value = state.canvas.preset || "custom";
        zoomToFit();
        renderAll();
        pushHistory();
        showToast("Desain JSON berhasil dibuka");
      } catch (e) {
        alert("File JSON tidak valid: " + e.message);
      }
    };
    reader.readAsText(file);
  }

  function handleImageUpload(file) {
    if (!file) return;
    var reader = new FileReader();
    reader.onload = function () {
      var dataUrl = String(reader.result || "");
      var replaceId = dom.imageInput.getAttribute("data-replace-id");
      dom.imageInput.removeAttribute("data-replace-id");
      if (replaceId) {
        var existing = getElById(replaceId);
        if (existing) {
          existing.src = dataUrl;
          renderElements();
          pushHistory();
          showToast("Gambar diperbarui");
          return;
        }
      }
      addElement("image", { src: dataUrl, name: file.name.slice(0, 18) });
      showToast("Gambar ditambahkan");
    };
    reader.readAsDataURL(file);
  }

  // ============================================================
  // INIT & BINDINGS
  // ============================================================
  function bindToolbarAndPanels() {
    if (dom.presetSelect) {
      dom.presetSelect.addEventListener("change", function () {
        var key = dom.presetSelect.value;
        var p = PRESETS[key];
        if (p) {
          state.canvas.preset = key;
          state.canvas.widthMm = p.widthMm;
          state.canvas.heightMm = p.heightMm;
          state.canvas.marginMm = p.marginMm;
          zoomToFit();
          renderAll();
          pushHistory();
        }
      });
    }

    dom.btnUndo.addEventListener("click", undo);
    dom.btnRedo.addEventListener("click", redo);
    dom.btnDuplicate.addEventListener("click", duplicateSelection);
    dom.btnDelete.addEventListener("click", deleteSelection);

    document.querySelectorAll("[data-fc-align]").forEach(function (btn) {
      btn.addEventListener("click", function () { alignSelection(btn.getAttribute("data-fc-align")); });
    });

    dom.btnGrid.addEventListener("click", function () { state.canvas.showGrid = !state.canvas.showGrid; renderCanvasSurface(); renderInspector(); persistState(); });
    dom.btnSnap.addEventListener("click", function () { state.canvas.snapToGrid = !state.canvas.snapToGrid; renderCanvasSurface(); renderInspector(); persistState(); });
    dom.btnRuler.addEventListener("click", function () { state.canvas.showRulers = !state.canvas.showRulers; renderCanvasSurface(); renderInspector(); requestAnimationFrame(renderRulers); persistState(); });
    dom.btnMargin.addEventListener("click", function () { state.canvas.showMargin = !state.canvas.showMargin; renderCanvasSurface(); renderInspector(); persistState(); });

    if (dom.btnToggleLeft) {
      dom.btnToggleLeft.addEventListener("click", function () {
        var collapsed = dom.root.classList.toggle("is-left-collapsed");
        dom.btnToggleLeft.classList.toggle("is-active", !collapsed);
        requestAnimationFrame(function () {
          if (autoFitActive) zoomToFit();
          else renderRulers();
        });
      });
    }
    if (dom.btnToggleRight) {
      dom.btnToggleRight.addEventListener("click", function () {
        var collapsed = dom.root.classList.toggle("is-right-collapsed");
        dom.btnToggleRight.classList.toggle("is-active", !collapsed);
        requestAnimationFrame(function () {
          if (autoFitActive) zoomToFit();
          else renderRulers();
        });
      });
    }

    dom.btnZoomOut.addEventListener("click", function () { autoFitActive = false; state.zoom = clamp(round1(state.zoom - 0.2), 0.25, 6); renderCanvasSurface(); renderElements(); requestAnimationFrame(renderRulers); });
    dom.btnZoomIn.addEventListener("click", function () { autoFitActive = false; state.zoom = clamp(round1(state.zoom + 0.2), 0.25, 6); renderCanvasSurface(); renderElements(); requestAnimationFrame(renderRulers); });
    dom.btnZoomFit.addEventListener("click", zoomToFit);

    dom.btnImportJson.addEventListener("click", function () { dom.importJsonInput.value = ""; dom.importJsonInput.click(); });
    dom.importJsonInput.addEventListener("change", function () { handleJsonImport(dom.importJsonInput.files[0]); });
    dom.btnExportJson.addEventListener("click", exportJson);

    dom.btnClear.addEventListener("click", function () {
      if (state.elements.length === 0) return;
      if (!confirm("Kosongkan semua elemen di canvas?")) return;
      state.elements = [];
      state.selectedIds = [];
      renderAll();
      pushHistory();
      showToast("Canvas dibersihkan");
    });

    dom.btnPrinterSettings.addEventListener("click", function () {
      if (typeof window.openPrinterStudioSettings === "function") {
        window.openPrinterStudioSettings();
      }
    });

    dom.btnPrint.addEventListener("click", printCanvas);

    // Add element buttons
    document.querySelectorAll("[data-fc-add]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var type = btn.getAttribute("data-fc-add");
        if (type === "image") {
          dom.imageInput.value = "";
          dom.imageInput.click();
        } else {
          addElement(type);
        }
      });
    });

    // Online mode template loaders
    document.querySelectorAll("[data-fc-online-tpl]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var t = btn.getAttribute("data-fc-online-tpl");
        if (state.elements.length > 0 && state.activeOnlineType !== t && !confirm("Muat desain " + (ONLINE_DESIGNS[t] ? ONLINE_DESIGNS[t].title : t) + " ke canvas? Perubahan yang belum disimpan akan terganti.")) {
          return;
        }
        loadOnlineDesign(t, false);
      });
    });

    if (dom.onlineTestPrint) dom.onlineTestPrint.addEventListener("click", printCanvas);
    if (dom.onlineApply) dom.onlineApply.addEventListener("click", applyOnlineDesign);
    if (dom.onlineReset) dom.onlineReset.addEventListener("click", resetOnlineDesign);
    if (dom.onlineClose) {
      dom.onlineClose.addEventListener("click", function () {
        state.activeOnlineType = "";
        renderAll();
      });
    }

    // Quick templates
    document.querySelectorAll("[data-fc-tpl]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        if (state.elements.length > 0 && !confirm("Ganti desain saat ini dengan template?")) return;
        applyQuickTemplate(btn.getAttribute("data-fc-tpl"));
      });
    });

    dom.imageInput.addEventListener("change", function () { handleImageUpload(dom.imageInput.files[0]); });

    // Layers interactions
    dom.layersList.addEventListener("click", function (e) {
      var lockBtn = e.target.closest("[data-layer-lock]");
      if (lockBtn) {
        e.stopPropagation();
        var lEl = getElById(lockBtn.getAttribute("data-layer-lock"));
        if (lEl) { lEl.locked = !lEl.locked; renderAll(); pushHistory(); }
        return;
      }
      var eyeBtn = e.target.closest("[data-layer-eye]");
      if (eyeBtn) {
        e.stopPropagation();
        var vEl = getElById(eyeBtn.getAttribute("data-layer-eye"));
        if (vEl) { vEl.visible = !vEl.visible; renderAll(); pushHistory(); }
        return;
      }
      var row = e.target.closest("[data-layer-id]");
      if (row) {
        var rid = row.getAttribute("data-layer-id");
        state.selectedIds = [rid];
        renderAll();
      }
    });

    // Batch banner controls
    dom.batchPrev.addEventListener("click", function () {
      if (state.batchItems.length === 0) return;
      state.batchPreviewIdx = (state.batchPreviewIdx - 1 + state.batchItems.length) % state.batchItems.length;
      renderBatchBanner();
      renderElements();
    });
    dom.batchNext.addEventListener("click", function () {
      if (state.batchItems.length === 0) return;
      state.batchPreviewIdx = (state.batchPreviewIdx + 1) % state.batchItems.length;
      renderBatchBanner();
      renderElements();
    });
    dom.batchClear.addEventListener("click", function () {
      if (!confirm("Hapus data batch aktif dari canvas?")) return;
      state.batchItems = [];
      state.batchPreviewIdx = 0;
      renderBatchBanner();
      renderElements();
      persistState();
    });
  }

  function init() {
    var root = document.getElementById("fcWorkspace");
    if (!root) return;

    dom = {
      root: root,
      presetSelect: document.getElementById("fcPresetSelect"),
      dimBadge: document.getElementById("fcDimBadge"),
      btnUndo: document.getElementById("fcBtnUndo"),
      btnRedo: document.getElementById("fcBtnRedo"),
      btnToggleLeft: document.getElementById("fcBtnToggleLeft"),
      btnToggleRight: document.getElementById("fcBtnToggleRight"),
      btnDuplicate: document.getElementById("fcBtnDuplicate"),
      btnDelete: document.getElementById("fcBtnDelete"),
      btnGrid: document.getElementById("fcBtnGrid"),
      btnSnap: document.getElementById("fcBtnSnap"),
      btnRuler: document.getElementById("fcBtnRuler"),
      btnMargin: document.getElementById("fcBtnMargin"),
      btnZoomOut: document.getElementById("fcBtnZoomOut"),
      btnZoomIn: document.getElementById("fcBtnZoomIn"),
      btnZoomFit: document.getElementById("fcBtnZoomFit"),
      zoomLabel: document.getElementById("fcZoomLabel"),
      importJsonInput: document.getElementById("fcImportJsonInput"),
      btnImportJson: document.getElementById("fcBtnImportJson"),
      btnExportJson: document.getElementById("fcBtnExportJson"),
      btnClear: document.getElementById("fcBtnClear"),
      btnPrinterSettings: document.getElementById("fcBtnPrinterSettings"),
      btnPrint: document.getElementById("fcBtnPrint"),
      imageInput: document.getElementById("fcImageInput"),
      layersList: document.getElementById("fcLayersList"),
      layersCount: document.getElementById("fcLayersCount"),
      batchBanner: document.getElementById("fcBatchBanner"),
      batchCount: document.getElementById("fcBatchCount"),
      batchIndex: document.getElementById("fcBatchIndex"),
      batchPrev: document.getElementById("fcBatchPrev"),
      batchNext: document.getElementById("fcBatchNext"),
      batchClear: document.getElementById("fcBatchClear"),
      onlineBanner: document.getElementById("fcOnlineBanner"),
      onlineBadge: document.getElementById("fcOnlineBadge"),
      onlineTitle: document.getElementById("fcOnlineTitle"),
      onlineMeta: document.getElementById("fcOnlineMeta"),
      onlineTestPrint: document.getElementById("fcOnlineTestPrint"),
      onlineApply: document.getElementById("fcOnlineApply"),
      onlineReset: document.getElementById("fcOnlineReset"),
      onlineClose: document.getElementById("fcOnlineClose"),
      stageGrid: document.getElementById("fcStageGrid"),
      rulerHWrap: document.getElementById("fcRulerHWrap"),
      rulerVWrap: document.getElementById("fcRulerVWrap"),
      rulerH: document.getElementById("fcRulerH"),
      rulerV: document.getElementById("fcRulerV"),
      viewport: document.getElementById("fcViewport"),
      canvas: document.getElementById("fcCanvas"),
      gridOverlay: document.getElementById("fcGridOverlay"),
      marginOverlay: document.getElementById("fcMarginOverlay"),
      elementsLayer: document.getElementById("fcElementsLayer"),
      guidesLayer: document.getElementById("fcGuidesLayer"),
      marquee: document.getElementById("fcMarquee"),
      statusCursor: document.getElementById("fcStatusCursor"),
      statusSelection: document.getElementById("fcStatusSelection"),
      inspectorTitle: document.getElementById("fcInspectorTitle"),
      inspectorBody: document.getElementById("fcInspectorBody"),
      toast: document.getElementById("fcToast")
    };

    syncWorkspaceHeight();
    bindToolbarAndPanels();
    bindStageEvents();
    bindKeyboard();

    // Check if arriving from Custom Print ("Atur Posisi di Canvas")
    var params = new URLSearchParams(window.location.search);
    var imported = false;
    if (params.get("from") === "custom") {
      try {
        var rawImp = localStorage.getItem(IMPORT_KEY);
        if (rawImp) {
          var payload = JSON.parse(rawImp);
          localStorage.removeItem(IMPORT_KEY);
          importFromCustomPrint(payload);
          imported = true;
          // Clean query parameter so refresh won't re-import
          params.delete("from");
          var cleanUrl = window.location.pathname + "?" + params.toString();
          window.history.replaceState({}, "", cleanUrl);
        }
      } catch (e) {}
    }

    if (!imported) {
      var restored = false;
      try {
        var saved = localStorage.getItem(STORAGE_KEY);
        if (saved) {
          var data = JSON.parse(saved);
          if (data.canvas) Object.assign(state.canvas, data.canvas);
          if (Array.isArray(data.elements)) state.elements = data.elements;
          if (Array.isArray(data.batchItems)) state.batchItems = data.batchItems;
          if (dom.presetSelect) dom.presetSelect.value = state.canvas.preset || "custom";
          restored = true;
        }
      } catch (e) {}

      if (!restored || state.elements.length === 0) {
        // Default welcoming starter label (50 x 25 mm)
        state.elements.push(
          Object.assign(createElementDefaults("rect"), { x: 1.5, y: 1.5, w: 47, h: 22, strokeWidthMm: 0.35, borderRadiusMm: 1 }),
          Object.assign(createElementDefaults("barcode"), { x: 5, y: 3.5, w: 40, h: 11, value: "HXE3100001", displayValue: false, barWidth: 2, margin: 1 }),
          Object.assign(createElementDefaults("text"), { x: 4, y: 15.2, w: 42, h: 4.5, text: "HXE3100001", fontSizePt: 10, fontWeight: "bold", textAlign: "center" }),
          Object.assign(createElementDefaults("text"), { x: 4, y: 19.3, w: 42, h: 3.2, text: "Custom Free Canvas Label", fontSizePt: 6.5, fontWeight: "normal", textAlign: "center" })
        );
      }
      zoomToFit();
      renderAll();
      pushHistory();
    }

    fetchOnlineTemplates();
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
