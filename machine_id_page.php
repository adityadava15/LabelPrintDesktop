<style>
  .mch-qr-box svg {
    width: 100%;
    height: 100%;
    display: block;
    transform: scale(1.055);
    transform-origin: center center;
  }
  .mch-txt-dropzone {
    border: 1.5px dashed rgba(56, 189, 248, 0.45);
    background: rgba(15, 23, 42, 0.45);
    border-radius: 10px;
    padding: 16px 14px;
    text-align: center;
    cursor: pointer;
    transition: all 0.18s ease;
    margin-bottom: 10px;
  }
  .mch-txt-dropzone:hover,
  .mch-txt-dropzone.is-dragover {
    border-color: #38bdf8;
    background: rgba(56, 189, 248, 0.1);
  }
  body.light-theme .mch-txt-dropzone {
    background: #f8fafc;
    border-color: #94a3b8;
  }
  body.light-theme .mch-txt-dropzone:hover,
  body.light-theme .mch-txt-dropzone.is-dragover {
    background: #eff6ff;
    border-color: #2563eb;
  }
  .mch-txt-format-box {
    background: rgba(2, 6, 23, 0.55);
    border: 1px solid var(--studio-inner-border);
    border-radius: 8px;
    padding: 9px 11px;
    margin-bottom: 10px;
  }
  body.light-theme .mch-txt-format-box {
    background: #f1f5f9;
  }
  .mch-txt-format-pre {
    margin: 5px 0 0 0;
    font-family: Consolas, "Courier New", monospace;
    font-size: 11px;
    line-height: 1.45;
    color: var(--studio-text);
    white-space: pre;
    overflow-x: auto;
    padding-bottom: 2px;
  }
  .mch-txt-status {
    border-radius: 8px;
    padding: 9px 11px;
    font-size: 11.5px;
    line-height: 1.45;
    margin-bottom: 10px;
    display: none;
  }
  .mch-txt-status.is-ok {
    display: block;
    background: rgba(16, 185, 129, 0.12);
    border: 1px solid rgba(16, 185, 129, 0.4);
    color: #34d399;
  }
  .mch-txt-status.is-warn {
    display: block;
    background: rgba(245, 158, 11, 0.12);
    border: 1px solid rgba(245, 158, 11, 0.45);
    color: #fbbf24;
  }
  .mch-txt-status.is-err {
    display: block;
    background: rgba(239, 68, 68, 0.12);
    border: 1px solid rgba(239, 68, 68, 0.45);
    color: #f87171;
  }
  body.light-theme .mch-txt-status.is-ok { color: #047857; background: rgba(16, 185, 129, 0.1); }
  body.light-theme .mch-txt-status.is-warn { color: #b45309; background: rgba(245, 158, 11, 0.12); }
  body.light-theme .mch-txt-status.is-err { color: #b91c1c; background: rgba(239, 68, 68, 0.1); }
</style>
<div class="studio-grid-layout">
  <!-- LEFT COLUMN: Card 1 (Konfigurasi Data ID Mesin) & Card 2 (Pengaturan Cetak & Label) -->
  <div class="studio-col-left">

    <!-- CARD [1]: KONFIGURASI DATA ID MESIN -->
    <div class="studio-card">
      <div class="studio-card-title">
        <span>[1] KONFIGURASI DATA ID MESIN</span>
      </div>

      <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 6px; margin-bottom: 14px;">
        <button type="button" id="mchTabBtnForm" class="studio-btn" style="padding: 8px 6px !important; font-size: 12px !important; background: var(--studio-primary) !important; border-color: var(--studio-primary) !important; color: #ffffff !important;">Input Form</button>
        <button type="button" id="mchTabBtnList" class="studio-btn" style="padding: 8px 6px !important; font-size: 12px !important;">Daftar / Paste</button>
        <button type="button" id="mchTabBtnTxt" class="studio-btn" style="padding: 8px 6px !important; font-size: 12px !important;">Import .TXT</button>
      </div>

      <!-- Panel 1: Mode Input Form (Satuan / Range) -->
      <div id="mchPanelFormMode">
        <div class="studio-form-group">
          <label class="studio-label" for="mchIdInput">ID Machine (Kotak Merah)</label>
          <input type="text" id="mchIdInput" class="studio-input" value="MCH-001" placeholder="Contoh: MCH-001 atau AC1" style="font-family: monospace; font-weight: bold;">
        </div>

        <div class="studio-row-2col">
          <div class="studio-form-group">
            <label class="studio-label" for="mchTypeInput">Machine Type (Kotak Hijau)</label>
            <input type="text" id="mchTypeInput" class="studio-input" value="GK420t" placeholder="Contoh: AC Stand" style="font-weight: bold;">
          </div>
          <div class="studio-form-group">
            <label class="studio-label" for="mchBrandInput">Machine Brand (Kotak Kuning)</label>
            <input type="text" id="mchBrandInput" class="studio-input" value="ZEBRA" placeholder="Contoh: Gree GVC-48TS(S)/I" style="font-weight: bold;">
          </div>
        </div>

        <div class="studio-form-group">
          <label class="studio-label" for="mchQrLinkInput">Link Spesifikasi Mesin (Konten QR)</label>
          <input type="text" id="mchQrLinkInput" class="studio-input" value="https://spec.hexing.local/machine/MCH-001" placeholder="http://... atau https://..." style="font-family: monospace; font-size: 12.5px;">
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

      <!-- Panel 2: Mode Daftar / Paste -->
      <div id="mchPanelListMode" style="display: none;">
        <div class="studio-form-group" style="margin-bottom: 8px;">
          <label class="studio-label" for="mchListTextarea">Daftar Mesin (1 baris = 1 mesin)</label>
          <textarea id="mchListTextarea" class="studio-input" rows="8" style="height: 185px !important; padding: 10px 12px !important; font-family: monospace; font-size: 12px; resize: vertical; line-height: 1.45; white-space: pre;" placeholder="AC1 | AC Stand | Changhong CFS-45KA | http://192.168.89.16:4000/machine-info?id=machine-6072d636-3168-4f21-8ed0-94eaee36b3bd">AC1 | AC Stand | Changhong CFS-45KA | http://192.168.89.16:4000/machine-info?id=machine-6072d636-3168-4f21-8ed0-94eaee36b3bd&#10;AC2 | AC Stand | Gree GVC-48TS(S)/I | http://192.168.89.16:4000/machine-info?id=machine-d8fdb1f5-3e75-4ebe-bbc9-49f1ebdaf1cc&#10;AC3 | AC Stand | Gree GVC-48TS(S)/I | http://192.168.89.16:4000/machine-info?id=machine-e5b39f91-3f0d-4ff1-b0d9-931632eb98ef</textarea>
        </div>
        <div style="font-size: 11px; color: var(--studio-text-muted); line-height: 1.4; margin-bottom: 10px;">
          Format kolom: <code>ID | Tipe Mesin | Brand | Link QR</code> (mendukung pemisah <code>|</code> atau Tab Excel). ID kembar (misal 2 baris <code>AC6</code>) tetap dicetak semuanya tanpa dilewati.
        </div>
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
          <button type="button" id="mchBtnLoadExample" class="studio-btn" style="width: 100%;">Muat Contoh (3 Data)</button>
          <button type="button" id="mchBtnQuickImportTxt" class="studio-btn" style="width: 100%; border-color: rgba(56,189,248,0.45) !important; color: var(--studio-accent-cyan) !important;">&#128194; Pilih File .TXT</button>
        </div>
      </div>

      <!-- Panel 3: Mode Import File .TXT -->
      <div id="mchPanelTxtMode" style="display: none;">
        <input type="file" id="mchTxtFileInput" accept=".txt,text/plain" style="display: none;">

        <div id="mchTxtDropzone" class="mch-txt-dropzone" tabindex="0" role="button" aria-label="Pilih atau tarik file TXT daftar ID mesin">
          <div style="font-size: 24px; line-height: 1; margin-bottom: 6px;">&#128196;</div>
          <div style="font-size: 13px; font-weight: 700; color: var(--studio-text); margin-bottom: 3px;" id="mchTxtDropTitle">
            Klik untuk Pilih File .TXT atau Tarik File ke Sini
          </div>
          <div style="font-size: 11px; color: var(--studio-text-muted);">
            Mendukung puluhan hingga ratusan data mesin sekaligus (.txt UTF-8 / ANSI)
          </div>
        </div>

        <div id="mchTxtStatusBox" class="mch-txt-status"></div>

        <div class="mch-txt-format-box">
          <div style="font-size: 11px; font-weight: 700; color: var(--studio-accent-cyan);">
            Format Wajib Isi File .TXT (4 Kolom dipisah tanda <code>|</code>):
          </div>
          <div style="font-size: 10.5px; color: var(--studio-text-muted); margin-top: 2px;">
            <code>ID | Tipe Mesin | Brand / Model | http://... (Link QR)</code>
          </div>
          <pre class="mch-txt-format-pre">AC1 | AC Stand | Changhong CFS-45KA | http://192.168.89.16:4000/machine-info?id=machine-6072d636-3168-4f21-8ed0-94eaee36b3bd
AC2 | AC Stand | Gree GVC-48TS(S)/I | http://192.168.89.16:4000/machine-info?id=machine-d8fdb1f5-3e75-4ebe-bbc9-49f1ebdaf1cc
AC6 | AC Split | N/A | http://192.168.89.16:4000/machine-info?id=machine-dd1d94eb-0233-41e7-810d-9fa81102a2f3</pre>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
          <button type="button" id="mchBtnBrowseTxt" class="studio-btn" style="width: 100%; background: var(--studio-primary) !important; border-color: var(--studio-primary) !important; color: #fff !important;">&#128194; Pilih File .TXT</button>
          <button type="button" id="mchBtnDownloadSampleTxt" class="studio-btn" style="width: 100%;">&#11015; Contoh .TXT</button>
        </div>
        <div id="mchTxtEditActions" style="display: none; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 8px;">
          <button type="button" id="mchBtnViewImportedList" class="studio-btn" style="width: 100%; font-size: 11.5px;">&#9998; Lihat / Edit Daftar</button>
          <button type="button" id="mchBtnClearTxt" class="studio-btn" style="width: 100%; font-size: 11.5px;">&#10006; Hapus Import</button>
        </div>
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
