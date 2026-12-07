<style>
  .mch-qr-box svg {
    width: 100%;
    height: 100%;
    display: block;
    transform: scale(1.055);
    transform-origin: center center;
  }
</style>
<div class="studio-grid-layout">
  <!-- LEFT COLUMN: Card 1 (Konfigurasi Data ID Mesin) & Card 2 (Pengaturan Cetak & Label) -->
  <div class="studio-col-left">

    <!-- CARD [1]: KONFIGURASI DATA ID MESIN -->
    <div class="studio-card">
      <div class="studio-card-title">
        <span>[1] KONFIGURASI DATA ID MESIN</span>
      </div>

      <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 14px;">
        <button type="button" id="mchTabBtnForm" class="studio-btn" style="background: var(--studio-primary) !important; border-color: var(--studio-primary) !important; color: #ffffff !important;">Input Form</button>
        <button type="button" id="mchTabBtnList" class="studio-btn">Daftar / Paste Excel</button>
      </div>

      <!-- Panel 1: Mode Input Form (Satuan / Range) -->
      <div id="mchPanelFormMode">
        <div class="studio-form-group">
          <label class="studio-label" for="mchIdInput">ID Machine (Kotak Merah)</label>
          <input type="text" id="mchIdInput" class="studio-input" value="MCH-001" placeholder="Contoh: MCH-001 atau FE-0158" style="font-family: monospace; font-weight: bold;">
        </div>

        <div class="studio-row-2col">
          <div class="studio-form-group">
            <label class="studio-label" for="mchTypeInput">Machine Type (Kotak Hijau)</label>
            <input type="text" id="mchTypeInput" class="studio-input" value="GK420t" placeholder="Contoh: GK420t" style="font-weight: bold;">
          </div>
          <div class="studio-form-group">
            <label class="studio-label" for="mchBrandInput">Machine Brand (Kotak Kuning)</label>
            <input type="text" id="mchBrandInput" class="studio-input" value="ZEBRA" placeholder="Contoh: ZEBRA" style="font-weight: bold;">
          </div>
        </div>

        <div class="studio-form-group">
          <label class="studio-label" for="mchQrLinkInput">Link Spesifikasi Mesin (Konten QR)</label>
          <input type="text" id="mchQrLinkInput" class="studio-input" value="https://spec.hexing.local/machine/MCH-001" placeholder="https://... (nanti isi link spesifikasi mesin)" style="font-family: monospace; font-size: 12.5px;">
          <div style="font-size: 11px; color: var(--studio-text-muted); margin-top: 4px; line-height: 1.35;">
            Isi QR hanya berisi link ini. Jika mode Range aktif, token <code>{id}</code> pada link otomatis diganti ID Machine.
          </div>
        </div>

        <div class="studio-form-group" style="margin-bottom: 10px;">
          <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 12.5px; color: var(--studio-text); font-weight: 600;">
            <input type="checkbox" id="mchUseRangeChk" style="width: 15px; height: 15px; accent-color: var(--studio-primary);">
            <span>Generate Urutan Range ID Machine</span>
          </label>
        </div>

        <div id="mchRangeBox" style="display: none; padding: 10px 12px; border-radius: 8px; background: var(--studio-inner-bg); border: 1px solid var(--studio-inner-border); margin-bottom: 10px;">
          <div style="font-size: 11px; color: var(--studio-text-muted); margin-bottom: 8px;">
            Kolom <strong>ID Machine</strong> di atas dipakai sebagai Prefix ID (misal <code>MCH-</code> + <code>001</code>..<code>005</code>).
          </div>
          <div class="studio-row-2col">
            <div class="studio-form-group">
              <label class="studio-label" for="mchStartNum">Nomor Awal</label>
              <input type="number" id="mchStartNum" class="studio-input" value="1" min="0">
            </div>
            <div class="studio-form-group">
              <label class="studio-label" for="mchEndNum">Nomor Akhir</label>
              <input type="number" id="mchEndNum" class="studio-input" value="5" min="0">
            </div>
          </div>
          <div class="studio-form-group" style="margin-bottom: 0;">
            <label class="studio-label" for="mchDigits">Panjang Digit Counter</label>
            <input type="number" id="mchDigits" class="studio-input" value="3" min="1" max="10">
          </div>
        </div>

        <button type="button" id="mchBtnApplyForm" class="studio-btn" style="width: 100%;">&#8635; Perbarui Preview</button>
      </div>

      <!-- Panel 2: Mode Daftar / Paste Excel -->
      <div id="mchPanelListMode" style="display: none;">
        <div class="studio-form-group" style="margin-bottom: 8px;">
          <label class="studio-label" for="mchListTextarea">Daftar Mesin (1 baris = 1 mesin, paste dari Excel)</label>
          <textarea id="mchListTextarea" class="studio-input" rows="7" style="height: 170px !important; padding: 10px 12px !important; font-family: monospace; font-size: 12.5px; resize: vertical; line-height: 1.45;" placeholder="MCH-001 | GK420t | ZEBRA | https://spec.hexing.local/machine/MCH-001">MCH-001 | GK420t | ZEBRA | https://spec.hexing.local/machine/MCH-001&#10;MCH-002 | SM482 | HANWHA | https://spec.hexing.local/machine/MCH-002&#10;MCH-003 | NPM-D3 | PANASONIC | https://spec.hexing.local/machine/MCH-003</textarea>
        </div>
        <div style="font-size: 11px; color: var(--studio-text-muted); line-height: 1.4; margin-bottom: 10px;">
          Format kolom: <code>ID Machine | Machine Type | Machine Brand | Link Spesifikasi QR</code> (mendukung pemisah Tab dari Excel, <code>|</code>, atau <code>;</code>).
        </div>
        <button type="button" id="mchBtnLoadExample" class="studio-btn" style="width: 100%;">Muat Contoh Daftar (3 Mesin)</button>
      </div>
    </div>

    <!-- CARD [2]: PENGATURAN CETAK & FORMAT LABEL -->
    <div class="studio-card">
      <div class="studio-card-title">
        <span>[2] PENGATURAN CETAK &amp; LABEL</span>
      </div>

      <div class="studio-row-2col">
        <div class="studio-form-group">
          <label class="studio-label" for="mchHeaderText">Template Header (Baris Atas)</label>
          <input type="text" id="mchHeaderText" class="studio-input" value="PT. Hexing Technology" placeholder="Kosongkan jika tanpa header">
        </div>
        <div class="studio-form-group">
          <label class="studio-label" for="mchIdPrefix">Awalan ID Machine (Baris Bawah)</label>
          <input type="text" id="mchIdPrefix" class="studio-input" value="Machine ID: " placeholder="Kosongkan jika tanpa awalan">
        </div>
      </div>

      <div class="studio-row-2col">
        <div class="studio-form-group">
          <label class="studio-label" for="mchCopies">Jumlah Copy per Label</label>
          <input type="number" id="mchCopies" class="studio-input" value="1" min="1" max="50">
        </div>
        <div class="studio-form-group">
          <label class="studio-label" for="mchOffsetY">Geser Vertikal (mm)</label>
          <input type="number" id="mchOffsetY" class="studio-input" value="5" step="0.5" min="-10" max="20" title="0.5 cm = 5 mm">
        </div>
      </div>

      <div class="studio-form-group" style="margin-bottom: 0;">
        <label class="studio-label" for="mchPrinterMode">Mode Halaman Printer</label>
        <select id="mchPrinterMode" class="studio-select">
          <option value="gap_sensor">Thermal Roll (80 x 28 mm, Sensor Gap 4mm)</option>
          <option value="continuous">Continuous Feed (80 x 32 mm include Gap 4mm)</option>
        </select>
      </div>
    </div>

  </div>

  <!-- RIGHT COLUMN: PREVIEW STIKER ID MESIN & ACTIONS -->
  <div class="studio-col-right">
    <div class="studio-card studio-preview-card">
      <div class="studio-preview-header">
        <div class="studio-preview-title">PREVIEW STIKER ID MESIN</div>
        <div class="studio-preview-total" id="mchSummaryBadge">
          Total: <span id="mchCountLabel" style="color: var(--studio-accent-cyan); font-weight: 700;">1</span> Stiker ID Mesin (<span id="mchSizeLabel">80mm x 28mm, Gap 4mm</span>)
        </div>
      </div>

      <!-- Scrollable Canvas -->
      <div class="studio-preview-canvas" id="mchPreviewScrollArea" style="display: flex; flex-wrap: wrap; justify-content: center; align-content: flex-start; gap: 14px; padding: 20px !important;">
        <!-- Machine ID Stickers injected by JS2/machine-id-print.js -->
      </div>

      <!-- Info Strip -->
      <div class="studio-custom-text-box" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
        <span style="font-size: 12px; color: var(--studio-text-muted);">
          Ukuran fisik stiker: <strong style="color: var(--studio-text);">8cm x 2.8cm</strong> &bull; Gap antar stiker: <strong style="color: var(--studio-text);">0.4cm</strong>
        </span>
        <span style="font-size: 11.5px; color: var(--studio-accent-cyan); font-weight: 600;">
          QR Link Spesifikasi | Garis Pemisah | ID, Type &amp; Brand
        </span>
      </div>

      <!-- Bottom Actions Bar -->
      <div class="studio-preview-actions">
        <button type="button" id="btnStudioPrintNow" class="studio-btn-execute">
          CETAK SEKARANG [Enter]
        </button>
        <button type="button" id="mchBtnReset" class="studio-btn-action">
          Reset
        </button>
        <button type="button" id="btnStudioPrinterSettings" class="studio-btn-action">
          Pengaturan Printer [F12]
        </button>
      </div>

      <!-- Hidden trigger button for studio-ui.js Enter shortcut -->
      <button type="button" id="printBtn" style="display: none;">Print</button>
    </div>
  </div>
</div>
