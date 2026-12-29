<?php
if (!isset($_SESSION['username']) || ($_SESSION['role'] ?? '') !== 'admin') {
    return;
}
$mrJsVer = file_exists(__DIR__ . '/JS2/monitoring-range.js') ? filemtime(__DIR__ . '/JS2/monitoring-range.js') : time();
?>
<div class="monitoring-dashboard" id="monitoringDashboardRoot">
  <!-- Top Header & Slide Switcher -->
  <section class="mr-page-head">
    <div class="mr-title-block">
      <h1 class="mr-page-title" id="mrPageTitle">Monitoring Range — PCB Barcode</h1>
      <p class="mr-page-subtitle" id="mrPageSubtitle">
        Pantau sisa nomor range WO PCB Meter, antrean WO yang belum di-split, dan log aktivitas cetak.
      </p>
    </div>

    <div class="mr-head-controls">
      <div class="mr-slide-switcher" id="mrSlideSwitcher" role="tablist" aria-label="Kategori Monitoring Range"></div>
      <button type="button" class="mr-refresh-btn" id="mrRefreshBtn" title="Muat ulang data dari database">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <polyline points="23 4 23 10 17 10"></polyline>
          <polyline points="1 20 1 14 7 14"></polyline>
          <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
        </svg>
        <span>Refresh</span>
      </button>
    </div>
  </section>

  <!-- Summary Strip -->
  <section class="mr-summary-strip" aria-label="Ringkasan Monitoring Range">
    <!-- Card 1: Sisa Nomor Range Aktif -->
    <article class="mr-summary-card mr-summary-card--donut">
      <div class="mr-mini-donut" aria-hidden="true">
        <svg viewBox="0 0 58 58" width="58" height="58">
          <circle class="mr-donut-track" cx="29" cy="29" r="23" />
          <circle class="mr-donut-fill" id="mrDonutArc" cx="29" cy="29" r="23" />
        </svg>
        <span class="mr-donut-value" id="mrDonutPercent">0%</span>
      </div>
      <div class="mr-summary-info">
        <span class="mr-summary-label">SISA NOMOR RANGE AKTIF</span>
        <div class="mr-summary-metric-row">
          <span class="mr-summary-value mr-mono" id="mrSummaryRemaining">-</span>
          <span class="mr-summary-unit" id="mrSummaryTotal">memuat data...</span>
        </div>
      </div>
    </article>

    <!-- Card 2: WO Aktif -->
    <article class="mr-summary-card">
      <div class="mr-summary-card-top">
        <span class="mr-summary-label">WO AKTIF (SUDAH SPLIT)</span>
        <span class="mr-pill mr-pill--accent" id="mrSummaryActiveBadge">Berjalan</span>
      </div>
      <div class="mr-summary-value mr-mono" id="mrSummaryActiveWo">0 WO</div>
      <div class="mr-summary-subtext" id="mrSummaryActiveSub">Memuat ringkasan batch...</div>
    </article>

    <!-- Card 3: WO Belum Di-Split -->
    <article class="mr-summary-card mr-summary-card--warning">
      <div class="mr-summary-card-top">
        <span class="mr-summary-label">WO BELUM DI-SPLIT</span>
        <span class="mr-pill mr-pill--warning" id="mrSummaryPendingBadge">Menunggu Split</span>
      </div>
      <div class="mr-summary-value mr-summary-value--warning mr-mono" id="mrSummaryPendingWo">0 WO</div>
      <div class="mr-summary-subtext mr-summary-subtext--warning" id="mrSummaryPendingSub">
        Memuat antrean WO...
      </div>
    </article>
  </section>

  <!-- Main 2-Column Layout -->
  <section class="mr-dashboard-grid">
    <!-- Left Column -->
    <div class="mr-left-column">
      <!-- [1] Range WO Aktif -->
      <section class="mr-panel-card" aria-labelledby="mrActivePanelTitle">
        <div class="mr-panel-head">
          <h2 class="mr-panel-title" id="mrActivePanelTitle">[1] RANGE WO AKTIF — SISA NOMOR BARCODE</h2>
          <div class="mr-panel-controls">
            <select id="mrBatchFilterSelect" class="mr-batch-filter" data-native-select="1" aria-label="Pilih Batch" hidden>
              <option value="">Semua Batch</option>
            </select>
            <label class="mr-search-box">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                <circle cx="11" cy="11" r="7.5" />
                <path d="M20 20l-3.8-3.8" stroke-linecap="round" />
              </svg>
              <input
                type="search"
                id="mrWoSearchInput"
                placeholder="Cari WO atau nomor..."
                autocomplete="off"
              />
            </label>
          </div>
        </div>
        <div class="mr-row-list" id="mrActiveWoList">
          <div class="mr-empty-state">Memuat data WO aktif dari database...</div>
        </div>
      </section>

      <!-- [2] WO Belum Di-Split -->
      <section class="mr-panel-card mr-panel-card--warning" aria-labelledby="mrPendingPanelTitle">
        <div class="mr-panel-head mr-panel-head--left">
          <h2 class="mr-panel-title" id="mrPendingPanelTitle">[2] WO BELUM DI-SPLIT (MENUNGGU PEMBAGIAN BATCH)</h2>
          <span class="mr-pill mr-pill--warning" id="mrPendingQueueBadge">0 Antrean</span>
        </div>
        <div class="mr-row-list" id="mrPendingWoList">
          <div class="mr-empty-state">Memuat antrean WO belum di-split...</div>
        </div>
      </section>
    </div>

    <!-- Right Column: [3] Aktivitas & Alert -->
    <aside class="mr-panel-card mr-panel-card--feed" aria-labelledby="mrFeedPanelTitle">
      <div class="mr-panel-head">
        <h2 class="mr-panel-title" id="mrFeedPanelTitle">[3] AKTIVITAS &amp; ALERT</h2>
        <span class="mr-pill mr-pill--success">Live Feed</span>
      </div>
      <div class="mr-feed-list" id="mrActivityFeedList">
        <div class="mr-empty-state">Memuat aktivitas &amp; alert...</div>
      </div>
    </aside>
  </section>

  <!-- Split Batch Modal -->
  <div class="mr-modal-backdrop" id="mrSplitModal" hidden>
    <div class="mr-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="mrSplitModalTitle">
      <div class="mr-modal-header">
        <h3 class="mr-modal-title" id="mrSplitModalTitle">Split Batch WO</h3>
        <button type="button" class="mr-modal-close" id="mrSplitModalClose" aria-label="Tutup modal">&times;</button>
      </div>
      <form id="mrSplitModalForm" class="mr-modal-body">
        <div class="mr-modal-meta">
          <div>
            <span class="mr-modal-meta-label">Work Order</span>
            <strong class="mr-modal-meta-val" id="mrModalWoCode">-</strong>
          </div>
          <div>
            <span class="mr-modal-meta-label">Kategori</span>
            <span class="mr-modal-meta-val" id="mrModalWoModel">-</span>
          </div>
          <div>
            <span class="mr-modal-meta-label">Range Nomor</span>
            <span class="mr-modal-meta-val mr-mono" id="mrModalWoRange">-</span>
          </div>
          <div>
            <span class="mr-modal-meta-label">Total Nomor</span>
            <span class="mr-modal-meta-val mr-mono" id="mrModalWoTotal">-</span>
          </div>
        </div>

        <label class="mr-modal-field">
          <span>Jumlah Nomor per Batch</span>
          <input type="number" id="mrBatchSizeInput" min="1" step="1" required />
        </label>

        <div class="mr-modal-preview" id="mrSplitPreviewText">Akan dibagi menjadi 1 batch.</div>

        <div class="mr-modal-actions">
          <button type="button" class="mr-btn-secondary" id="mrSplitModalCancel">Batal</button>
          <button type="submit" class="mr-btn-primary" id="mrSplitModalConfirm">Konfirmasi Split &rarr;</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Toast Notification -->
  <div class="mr-toast" id="mrToast" role="status" aria-live="polite" hidden></div>
</div>

<script src="JS2/monitoring-range.js?v=<?= $mrJsVer ?>"></script>
