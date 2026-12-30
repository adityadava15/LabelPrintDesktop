<?php
if (!defined('FREE_CANVAS_INCLUDED')) {
    define('FREE_CANVAS_INCLUDED', true);
}
?>
<div class="fc-workspace" id="fcWorkspace">
  <!-- TOP TOOLBAR -->
  <div class="fc-toolbar">
    <div class="fc-toolbar-group">
      <button type="button" class="fc-tb-btn fc-tb-toggle is-active" id="fcBtnToggleLeft" title="Tampilkan / Sembunyikan Panel Alat">Alat</button>
      <button type="button" class="fc-tb-btn fc-tb-toggle is-active" id="fcBtnToggleRight" title="Tampilkan / Sembunyikan Panel Properti">Properti</button>
    </div>

    <div class="fc-toolbar-sep"></div>

    <div class="fc-toolbar-group">
      <select id="fcPresetSelect" class="fc-select fc-preset-select" data-native-select="1" title="Preset Ukuran Label">
        <option value="">-- Preset Ukuran --</option>
        <option value="pcb_single">PCB Single (26.6 x 11.3 mm)</option>
        <option value="pcb_3x3">PCB Grid 3x3 (79.95 x 34.03 mm)</option>
        <option value="nameplate_full">Nameplate (97.97 x 16.02 mm)</option>
        <option value="nameplate_single">Nameplate Single (48.9 x 16.02 mm)</option>
        <option value="ev_sn">SN EV Charge (80 x 28 mm)</option>
        <option value="label_50x25" selected>Stiker 50 x 25 mm</option>
        <option value="label_60x40">Stiker 60 x 40 mm</option>
        <option value="label_100x50">Stiker 100 x 50 mm</option>
        <option value="custom">Kustom (mm)</option>
      </select>
      <span class="fc-dim-badge" id="fcDimBadge">50 x 25 mm</span>
    </div>

    <div class="fc-toolbar-sep"></div>

    <!-- Undo / Redo -->
    <div class="fc-toolbar-group">
      <button type="button" class="fc-tb-btn" id="fcBtnUndo" title="Undo (Ctrl+Z)" disabled>
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-9-9 9 9 0 0 0-6 2.3L3 13"/></svg>
      </button>
      <button type="button" class="fc-tb-btn" id="fcBtnRedo" title="Redo (Ctrl+Y)" disabled>
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 7v6h-6"/><path d="M3 17a9 9 0 0 1 9-9 9 9 0 0 1 6 2.3L21 13"/></svg>
      </button>
    </div>

    <div class="fc-toolbar-sep"></div>

    <!-- Clipboard / Delete -->
    <div class="fc-toolbar-group">
      <button type="button" class="fc-tb-btn" id="fcBtnDuplicate" title="Duplikat (Ctrl+D)">
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
      </button>
      <button type="button" class="fc-tb-btn fc-tb-danger" id="fcBtnDelete" title="Hapus Elemen (Delete)">
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
      </button>
    </div>

    <div class="fc-toolbar-sep"></div>

    <!-- Alignment -->
    <div class="fc-toolbar-group" title="Rata Posisi ke Canvas">
      <button type="button" class="fc-tb-btn" data-fc-align="left" title="Rata Kiri Canvas">
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" y1="4" x2="4" y2="20"/><rect x="8" y="6" width="12" height="4" rx="1"/><rect x="8" y="14" width="8" height="4" rx="1"/></svg>
      </button>
      <button type="button" class="fc-tb-btn" data-fc-align="centerH" title="Tengah Horizontal Canvas">
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="3" x2="12" y2="21"/><rect x="5" y="6" width="14" height="4" rx="1"/><rect x="7" y="14" width="10" height="4" rx="1"/></svg>
      </button>
      <button type="button" class="fc-tb-btn" data-fc-align="right" title="Rata Kanan Canvas">
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2"><line x1="20" y1="4" x2="20" y2="20"/><rect x="4" y="6" width="12" height="4" rx="1"/><rect x="8" y="14" width="8" height="4" rx="1"/></svg>
      </button>
      <button type="button" class="fc-tb-btn" data-fc-align="top" title="Rata Atas Canvas">
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" y1="4" x2="20" y2="4"/><rect x="6" y="8" width="4" height="12" rx="1"/><rect x="14" y="8" width="4" height="8" rx="1"/></svg>
      </button>
      <button type="button" class="fc-tb-btn" data-fc-align="centerV" title="Tengah Vertikal Canvas">
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"/><rect x="6" y="5" width="4" height="14" rx="1"/><rect x="14" y="7" width="4" height="10" rx="1"/></svg>
      </button>
      <button type="button" class="fc-tb-btn" data-fc-align="bottom" title="Rata Bawah Canvas">
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" y1="20" x2="20" y2="20"/><rect x="6" y="4" width="4" height="12" rx="1"/><rect x="14" y="8" width="4" height="8" rx="1"/></svg>
      </button>
    </div>

    <div class="fc-toolbar-sep"></div>

    <!-- View Toggles -->
    <div class="fc-toolbar-group">
      <button type="button" class="fc-tb-btn fc-tb-toggle is-active" id="fcBtnGrid" title="Tampilkan Grid">Grid</button>
      <button type="button" class="fc-tb-btn fc-tb-toggle is-active" id="fcBtnSnap" title="Snap ke Grid & Panduan">Snap</button>
      <button type="button" class="fc-tb-btn fc-tb-toggle is-active" id="fcBtnRuler" title="Tampilkan Penggaris (mm)">Ruler</button>
      <button type="button" class="fc-tb-btn fc-tb-toggle is-active" id="fcBtnMargin" title="Batas Margin Aman">Margin</button>
    </div>

    <div class="fc-toolbar-sep"></div>

    <!-- Zoom -->
    <div class="fc-toolbar-group">
      <button type="button" class="fc-tb-btn" id="fcBtnZoomOut" title="Perkecil">-</button>
      <span class="fc-zoom-label" id="fcZoomLabel">100%</span>
      <button type="button" class="fc-tb-btn" id="fcBtnZoomIn" title="Perbesar">+</button>
      <button type="button" class="fc-tb-btn fc-tb-toggle" id="fcBtnZoomFit" title="Pas ke Layar">Fit</button>
    </div>

    <div class="fc-toolbar-spacer"></div>

    <!-- File & Print -->
    <div class="fc-toolbar-group">
      <input type="file" id="fcImportJsonInput" accept=".json,application/json" style="display:none;">
      <button type="button" class="fc-tb-btn fc-tb-label" id="fcBtnImportJson" title="Buka File Desain (.json)">Buka</button>
      <button type="button" class="fc-tb-btn fc-tb-label" id="fcBtnExportJson" title="Simpan Desain ke File (.json)">Simpan</button>
      <button type="button" class="fc-tb-btn fc-tb-label" id="fcBtnClear" title="Kosongkan Canvas">Bersihkan</button>
      <button type="button" class="fc-tb-btn fc-tb-label" id="fcBtnPrinterSettings" title="Pengaturan Printer [F12]">Printer</button>
      <button type="button" class="fc-btn-print" id="fcBtnPrint">
        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
        Cetak Canvas
      </button>
    </div>
  </div>

  <!-- MAIN 3-COLUMN WORKSPACE -->
  <div class="fc-body">
    <!-- LEFT: TOOLS & LAYERS -->
    <aside class="fc-sidebar-left">
      <div class="fc-panel-section">
        <div class="fc-panel-title">Alat Desain</div>
        <div class="fc-tools-grid">
          <button type="button" class="fc-tool-btn is-active" data-fc-tool="select" title="Pilih & Geser (V)">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M5 3l14 9-7 1.5L9.5 21 5 3z"/></svg>
            <span>Pilih</span>
          </button>
          <button type="button" class="fc-tool-btn" data-fc-add="text" title="Tambah Teks (T)">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polyline points="4 7 4 4 20 4 20 7"/><line x1="9" y1="20" x2="15" y2="20"/><line x1="12" y1="4" x2="12" y2="20"/></svg>
            <span>Teks</span>
          </button>
          <button type="button" class="fc-tool-btn" data-fc-add="barcode" title="Tambah Barcode 1D (B)">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="5" x2="3" y2="19"/><line x1="7" y1="5" x2="7" y2="19" stroke-width="1.5"/><line x1="10" y1="5" x2="10" y2="19" stroke-width="2.5"/><line x1="14" y1="5" x2="14" y2="19" stroke-width="1.5"/><line x1="17" y1="5" x2="17" y2="19"/><line x1="21" y1="5" x2="21" y2="19" stroke-width="2.5"/></svg>
            <span>Barcode</span>
          </button>
          <button type="button" class="fc-tool-btn" data-fc-add="qr" title="Tambah QR Code (Q)">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="3" height="3"/><line x1="20" y1="14" x2="20" y2="14.01"/><line x1="14" y1="20" x2="21" y2="20"/><line x1="20" y1="17" x2="21" y2="17"/></svg>
            <span>QR Code</span>
          </button>
          <button type="button" class="fc-tool-btn" data-fc-add="line" title="Tambah Garis (L)">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="4" y1="12" x2="20" y2="12"/></svg>
            <span>Garis</span>
          </button>
          <button type="button" class="fc-tool-btn" data-fc-add="rect" title="Tambah Kotak / Bingkai (R)">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="6" width="16" height="12" rx="1.5"/></svg>
            <span>Kotak</span>
          </button>
          <button type="button" class="fc-tool-btn" data-fc-add="ellipse" title="Tambah Lingkaran / Elips (E)">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><ellipse cx="12" cy="12" rx="8" ry="6"/></svg>
            <span>Elips</span>
          </button>
          <button type="button" class="fc-tool-btn" data-fc-add="image" title="Sisipkan Gambar / Logo Lokal">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
            <span>Gambar</span>
          </button>
        </div>
        <input type="file" id="fcImageInput" accept="image/png,image/jpeg,image/webp,image/svg+xml,image/gif" style="display:none;">
      </div>

      <div class="fc-panel-section">
        <div class="fc-panel-title">Template Desain Label</div>
        <div class="fc-templates-list">
          <button type="button" class="fc-tpl-btn fc-online-tpl-btn" data-fc-online-tpl="pcb">
            <span>PCB Barcode</span>
            <span class="fc-online-dot" data-fc-online-status="pcb" title="Belum ada custom">Default</span>
          </button>
          <button type="button" class="fc-tpl-btn fc-online-tpl-btn" data-fc-online-tpl="ev_charger">
            <span>EV Charge Barcode</span>
            <span class="fc-online-dot" data-fc-online-status="ev_charger" title="Belum ada custom">Default</span>
          </button>
          <button type="button" class="fc-tpl-btn fc-online-tpl-btn" data-fc-online-tpl="nameplate">
            <span>Nameplate 12FR</span>
            <span class="fc-online-dot" data-fc-online-status="nameplate" title="Belum ada custom">Default</span>
          </button>
          <button type="button" class="fc-tpl-btn fc-online-tpl-btn" data-fc-online-tpl="ke_modem">
            <span>Ke Modem (Offline)</span>
            <span class="fc-online-dot" data-fc-online-status="ke_modem" title="Belum ada custom">Default</span>
          </button>
        </div>
      </div>

      <div class="fc-panel-section">
        <div class="fc-panel-title">Template Cepat</div>
        <div class="fc-templates-list">
          <button type="button" class="fc-tpl-btn" data-fc-tpl="pcb_label">Label PCB Standar</button>
          <button type="button" class="fc-tpl-btn" data-fc-tpl="nameplate_label">Label Nameplate + QR</button>
          <button type="button" class="fc-tpl-btn" data-fc-tpl="ev_sn_label">Stiker SN EV Charge</button>
          <button type="button" class="fc-tpl-btn" data-fc-tpl="shipping_label">Label Barcode + Info</button>
        </div>
      </div>

      <div class="fc-panel-section fc-layers-section">
        <div class="fc-panel-title fc-panel-title-row">
          <span>Layers</span>
          <span class="fc-layers-count" id="fcLayersCount">0</span>
        </div>
        <div class="fc-layers-list" id="fcLayersList">
          <div class="fc-empty-hint">Belum ada elemen di canvas.</div>
        </div>
      </div>
    </aside>

    <!-- CENTER: CANVAS STAGE -->
    <section class="fc-stage-wrap">
      <!-- Active Online Template Banner (muncul saat edit desain PCB / EV / Nameplate) -->
      <div class="fc-online-banner" id="fcOnlineBanner" style="display:none;">
        <div class="fc-online-info">
          <span class="fc-online-badge" id="fcOnlineBadge">MODE ONLINE</span>
          <strong id="fcOnlineTitle">PCB Barcode</strong>
          <span class="fc-online-meta" id="fcOnlineMeta">Default Bawaan</span>
        </div>
        <div class="fc-online-actions">
          <button type="button" class="fc-mini-btn fc-mini-test" id="fcOnlineTestPrint" title="Test Print Lembar Penuh">Test Print</button>
          <button type="button" class="fc-mini-btn fc-mini-apply" id="fcOnlineApply" title="Simpan & Terapkan ke Print Mode Online">Terapkan ke Online</button>
          <button type="button" class="fc-mini-btn" id="fcOnlineReset" title="Kembalikan ke Desain Default Pabrik">Reset Default</button>
          <button type="button" class="fc-mini-btn fc-mini-danger" id="fcOnlineClose" title="Keluar Mode Template Online">&times;</button>
        </div>
      </div>

      <!-- Batch Data Banner (muncul saat diimpor dari Custom Print atau ada daftar data) -->
      <div class="fc-batch-banner" id="fcBatchBanner" style="display:none;">
        <div class="fc-batch-info">
          <span class="fc-batch-dot"></span>
          <span>Data Batch Aktif: <strong id="fcBatchCount">0</strong> item</span>
          <span class="fc-batch-sep">|</span>
          <span>Preview item:</span>
          <button type="button" class="fc-mini-btn" id="fcBatchPrev" title="Item Sebelumnya">&larr;</button>
          <span id="fcBatchIndex" class="fc-batch-idx">1 / 1</span>
          <button type="button" class="fc-mini-btn" id="fcBatchNext" title="Item Berikutnya">&rarr;</button>
        </div>
        <button type="button" class="fc-mini-btn fc-mini-danger" id="fcBatchClear" title="Hapus Data Batch">Hapus Batch</button>
      </div>

      <!-- Ruler + Viewport Container -->
      <div class="fc-stage-grid" id="fcStageGrid">
        <div class="fc-ruler-corner" id="fcRulerCorner">mm</div>
        <div class="fc-ruler-h-wrap" id="fcRulerHWrap">
          <canvas id="fcRulerH" height="22"></canvas>
        </div>
        <div class="fc-ruler-v-wrap" id="fcRulerVWrap">
          <canvas id="fcRulerV" width="22"></canvas>
        </div>
        <div class="fc-viewport" id="fcViewport">
          <div class="fc-canvas-padding" id="fcCanvasPadding">
            <div class="fc-canvas" id="fcCanvas" tabindex="0">
              <div class="fc-grid-overlay" id="fcGridOverlay"></div>
              <div class="fc-margin-overlay" id="fcMarginOverlay"></div>
              <div class="fc-elements-layer" id="fcElementsLayer"></div>
              <div class="fc-guides-layer" id="fcGuidesLayer"></div>
              <div class="fc-marquee" id="fcMarquee" style="display:none;"></div>
            </div>
          </div>
        </div>
      </div>

      <!-- Bottom Status Bar -->
      <div class="fc-statusbar">
        <span id="fcStatusCursor">X: 0.0 mm &nbsp; Y: 0.0 mm</span>
        <span class="fc-status-sep">|</span>
        <span id="fcStatusSelection">Tidak ada elemen dipilih</span>
        <span class="fc-status-spacer"></span>
        <span class="fc-status-hint">Drag: Geser &bull; Panah: Nudge (Shift: 2mm) &bull; Shift+Klik: Multi-pilih &bull; Double-klik teks: Edit</span>
      </div>
    </section>

    <!-- RIGHT: INSPECTOR PROPERTIES -->
    <aside class="fc-sidebar-right">
      <div class="fc-inspector-head" id="fcInspectorTitle">Properti Canvas</div>
      <div class="fc-inspector-body" id="fcInspectorBody"></div>
    </aside>
  </div>
</div>

<div class="fc-toast" id="fcToast"></div>
