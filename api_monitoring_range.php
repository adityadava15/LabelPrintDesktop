<?php
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Content-Type: application/json; charset=utf-8");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['username']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'error' => 'Akses ditolak. Fitur Monitoring Range hanya untuk login Admin.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

require_once __DIR__ . '/db_config.php';

if (!$koneksi || $koneksi instanceof DummyDb) {
    http_response_code(503);
    echo json_encode([
        'success' => false,
        'error' => 'Koneksi database tidak tersedia.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

ensureAppDbSchema($koneksi);

function mrCleanBarcodeStr($val) {
    $s = trim((string) $val);
    // Strip UTF-8 BOM or stray leading '?' from legacy imports
    $s = preg_replace('/^\xEF\xBB\xBF/', '', $s);
    $s = ltrim($s, '?');
    return trim($s);
}

function mrFormatRelativeTime($tsStr) {
    $tsStr = trim((string) $tsStr);
    if ($tsStr === '') {
        return '';
    }
    $ts = strtotime($tsStr);
    if ($ts === false) {
        return $tsStr;
    }
    $diff = time() - $ts;
    if ($diff < 0) {
        return date('d M Y, H:i', $ts);
    }
    if ($diff < 60) {
        return 'baru saja';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' mnt lalu';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . ' jam lalu';
    }
    if ($diff < 172800) {
        return 'kemarin, ' . date('H:i', $ts);
    }
    return date('d M Y, H:i', $ts);
}

function mrFormatUploadLabel($tsStr) {
    $tsStr = trim((string) $tsStr);
    if ($tsStr === '') {
        return 'Menunggu split batch';
    }
    $ts = strtotime($tsStr);
    if ($ts === false) {
        return 'Upload: ' . $tsStr;
    }
    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $d = date('Y-m-d', $ts);
    if ($d === $today) {
        return 'Upload hari ini, ' . date('H:i', $ts);
    }
    if ($d === $yesterday) {
        return 'Upload kemarin, ' . date('H:i', $ts);
    }
    return 'Upload ' . date('d M Y, H:i', $ts);
}

function mrExtractBatchSeq($namaBatch) {
    if (preg_match('/Batch\s+(\d+)/i', (string) $namaBatch, $m)) {
        return (int) $m[1];
    }
    return null;
}

function mrFormatNumber($n) {
    return number_format((float) $n, 0, '.', ',');
}

function mrGetProgressBarColor($remaining, $total) {
    $remaining = max(0, (int) $remaining);
    $total = (int) $total;
    if ($total <= 0) {
        return '#10b981';
    }
    // Sisa kurang dari 10% atau habis (0) -> merah
    if ($remaining === 0 || ($remaining * 10) < $total) {
        return '#ef4444';
    }
    // Sudah terpakai >= 70% dari total nomor -> kuning
    if ((($total - $remaining) * 10) >= ($total * 7)) {
        return '#eab308';
    }
    // Sisa masih banyak -> hijau
    return '#10b981';
}

function mrFormatGapList(array $nums) {
    sort($nums, SORT_NUMERIC);
    $nums = array_values(array_unique($nums));
    if (empty($nums)) {
        return '';
    }
    $ranges = [];
    $start = $nums[0];
    $prev = $nums[0];
    for ($i = 1; $i < count($nums); $i++) {
        if ($nums[$i] === $prev + 1) {
            $prev = $nums[$i];
        } else {
            $ranges[] = ($start === $prev) ? (string) $start : ($start . '–' . $prev);
            $start = $nums[$i];
            $prev = $nums[$i];
        }
    }
    $ranges[] = ($start === $prev) ? (string) $start : ($start . '–' . $prev);
    if (count($ranges) === 1) {
        return 'Batch ' . $ranges[0];
    }
    $last = array_pop($ranges);
    return 'Batch ' . implode(', ', $ranges) . ' & ' . $last;
}

function mrBuildBatchBasedSlide($koneksi, array $cfg) {
    $numTable = $cfg['numberTable'];
    $batchTable = $cfg['batchTable'];
    $logTable = $cfg['logTable'];
    $hasCreatedAt = !empty($cfg['hasCreatedAt']);

    // 1. Load batches
    $batchesById = [];
    $batchesByWo = [];
    $resBatch = $koneksi->query("SELECT id, nama_batch, wo FROM {$batchTable} ORDER BY id ASC");
    while ($resBatch && $row = $resBatch->fetch_assoc()) {
        $bid = (int) $row['id'];
        $wo = trim((string) $row['wo']);
        if ($wo === '') {
            continue;
        }
        $info = [
            'id' => $bid,
            'nama_batch' => (string) $row['nama_batch'],
            'wo' => $wo,
            'seq' => mrExtractBatchSeq($row['nama_batch'])
        ];
        $batchesById[$bid] = $info;
        if (!isset($batchesByWo[$wo])) {
            $batchesByWo[$wo] = [];
        }
        $batchesByWo[$wo][$bid] = $info;
    }

    // 2. Load per-batch number counts and min/max
    $batchNumStats = [];
    $woRangeStats = [];
    $resNum = $koneksi->query(
        "SELECT wo, batch_id, COUNT(*) AS cnt, MIN(nomor) AS min_num, MAX(nomor) AS max_num, MAX(id) AS max_id
         FROM {$numTable}
         WHERE batch_id IS NOT NULL AND wo IS NOT NULL AND wo <> ''
         GROUP BY wo, batch_id"
    );
    while ($resNum && $row = $resNum->fetch_assoc()) {
        $wo = trim((string) $row['wo']);
        $bid = (int) $row['batch_id'];
        $cnt = (int) $row['cnt'];
        $minNum = mrCleanBarcodeStr($row['min_num']);
        $maxNum = mrCleanBarcodeStr($row['max_num']);
        $maxId = (int) $row['max_id'];

        $batchNumStats[$bid] = [
            'wo' => $wo,
            'cnt' => $cnt,
            'min_num' => $minNum,
            'max_num' => $maxNum
        ];

        if (!isset($woRangeStats[$wo])) {
            $woRangeStats[$wo] = [
                'min_num' => $minNum,
                'max_num' => $maxNum,
                'max_id' => $maxId
            ];
        } else {
            if ($minNum !== '' && ($woRangeStats[$wo]['min_num'] === '' || strcmp($minNum, $woRangeStats[$wo]['min_num']) < 0)) {
                $woRangeStats[$wo]['min_num'] = $minNum;
            }
            if ($maxNum !== '' && ($woRangeStats[$wo]['max_num'] === '' || strcmp($maxNum, $woRangeStats[$wo]['max_num']) > 0)) {
                $woRangeStats[$wo]['max_num'] = $maxNum;
            }
            if ($maxId > $woRangeStats[$wo]['max_id']) {
                $woRangeStats[$wo]['max_id'] = $maxId;
            }
        }
    }

    // 3. Load print logs summary per batch_id
    $logByBatch = [];
    $resLogAgg = $koneksi->query(
        "SELECT batch_id, COUNT(*) AS print_count, MAX(printed_at) AS last_printed_at
         FROM {$logTable}
         WHERE batch_id IS NOT NULL
         GROUP BY batch_id"
    );
    while ($resLogAgg && $row = $resLogAgg->fetch_assoc()) {
        $bid = (int) $row['batch_id'];
        $logByBatch[$bid] = [
            'print_count' => (int) $row['print_count'],
            'last_printed_at' => (string) ($row['last_printed_at'] ?? '')
        ];
    }

    // 4. Build activeWos
    $activeWos = [];
    $totalBatchesAll = 0;
    $printedBatchesAll = 0;
    $gapAlerts = [];
    $reprintBatchIds = [];

    foreach ($batchesByWo as $wo => $woBatches) {
        $totalNumbers = 0;
        $remainingNumbers = 0;
        $totalBatches = 0;
        $printedBatches = 0;
        $reprintCount = 0;
        $maxPrintedSeq = 0;
        $unprintedSeqs = [];

        foreach ($woBatches as $bid => $bInfo) {
            $cnt = isset($batchNumStats[$bid]) ? $batchNumStats[$bid]['cnt'] : 0;
            if ($cnt <= 0) {
                continue;
            }
            $totalBatches++;
            $totalNumbers += $cnt;
            $pCount = isset($logByBatch[$bid]) ? $logByBatch[$bid]['print_count'] : 0;
            if ($pCount > 0) {
                $printedBatches++;
                if ($bInfo['seq'] !== null && $bInfo['seq'] > $maxPrintedSeq) {
                    $maxPrintedSeq = $bInfo['seq'];
                }
                if ($pCount > 1) {
                    $reprintCount++;
                    $reprintBatchIds[$bid] = [
                        'wo' => $wo,
                        'nama_batch' => $bInfo['nama_batch'],
                        'print_count' => $pCount,
                        'last_printed_at' => $logByBatch[$bid]['last_printed_at']
                    ];
                }
            } else {
                $remainingNumbers += $cnt;
                if ($bInfo['seq'] !== null) {
                    $unprintedSeqs[] = $bInfo['seq'];
                }
            }
        }

        if ($totalNumbers <= 0) {
            continue;
        }

        $totalBatchesAll += $totalBatches;
        $printedBatchesAll += $printedBatches;
        $unprintedBatches = $totalBatches - $printedBatches;
        $progressPercent = (int) round((($totalNumbers - $remainingNumbers) / $totalNumbers) * 100);

        // Detect skipped batches (gap)
        $skippedSeqs = [];
        if ($maxPrintedSeq > 1 && !empty($unprintedSeqs)) {
            foreach ($unprintedSeqs as $seq) {
                if ($seq < $maxPrintedSeq) {
                    $skippedSeqs[] = $seq;
                }
            }
        }
        if (!empty($skippedSeqs)) {
            $gapAlerts[] = [
                'wo' => $wo,
                'skipped' => $skippedSeqs,
                'maxPrintedSeq' => $maxPrintedSeq
            ];
        }

        if ($remainingNumbers === 0) {
            $status = ['text' => 'Selesai', 'variant' => 'success', 'icon' => 'dot'];
        } elseif ($reprintCount > 0) {
            $status = ['text' => $reprintCount . ' Reprint', 'variant' => 'warning', 'icon' => 'warning'];
        } elseif (!empty($skippedSeqs)) {
            $status = ['text' => 'Ada Gap', 'variant' => 'warning', 'icon' => 'warning'];
        } elseif ($progressPercent >= 80) {
            $status = ['text' => 'Hampir Selesai', 'variant' => 'info', 'icon' => 'dot'];
        } else {
            $status = ['text' => 'Berjalan', 'variant' => 'success', 'icon' => 'dot'];
        }
        $progressColor = mrGetProgressBarColor($remainingNumbers, $totalNumbers);

        $rangeStart = isset($woRangeStats[$wo]['min_num']) ? $woRangeStats[$wo]['min_num'] : '-';
        $rangeEnd = isset($woRangeStats[$wo]['max_num']) ? $woRangeStats[$wo]['max_num'] : '-';
        $sortOrder = isset($woRangeStats[$wo]['max_id']) ? $woRangeStats[$wo]['max_id'] : 0;

        $activeWos[] = [
            'wo' => $wo,
            'model' => $cfg['modelLabel'],
            'rangeStart' => $rangeStart,
            'rangeEnd' => $rangeEnd,
            'remaining' => $remainingNumbers,
            'total' => $totalNumbers,
            'progressPercent' => $progressPercent,
            'progressColor' => $progressColor,
            'progressLabel' => "Sisa {$unprintedBatches} dari {$totalBatches} Batch",
            'status' => $status,
            'openUrl' => $cfg['openUrlPrefix'] . urlencode($wo),
            '_sort' => ($remainingNumbers > 0 ? 1 : 0),
            '_maxId' => $sortOrder
        ];
    }

    // Sort: incomplete WOs first, then newest max_id first
    usort($activeWos, function ($a, $b) {
        if ($a['_sort'] !== $b['_sort']) {
            return $b['_sort'] - $a['_sort'];
        }
        return $b['_maxId'] - $a['_maxId'];
    });
    foreach ($activeWos as &$aw) {
        unset($aw['_sort'], $aw['_maxId']);
    }
    unset($aw);

    // 5. Load pending (unsplit) WOs
    $pendingWos = [];
    $createdSelect = $hasCreatedAt ? ', MAX(created_at) AS uploaded_at' : '';
    $resPending = $koneksi->query(
        "SELECT wo, COUNT(*) AS cnt, MIN(nomor) AS min_num, MAX(nomor) AS max_num{$createdSelect}
         FROM {$numTable}
         WHERE batch_id IS NULL AND wo IS NOT NULL AND wo <> ''
         GROUP BY wo
         ORDER BY MAX(id) DESC"
    );
    while ($resPending && $row = $resPending->fetch_assoc()) {
        $wo = trim((string) $row['wo']);
        $cnt = (int) $row['cnt'];
        if ($wo === '' || $cnt <= 0) {
            continue;
        }
        $uploadedAtRaw = $hasCreatedAt ? (string) ($row['uploaded_at'] ?? '') : '';
        $pendingWos[] = [
            'wo' => $wo,
            'model' => $cfg['modelLabel'],
            'rangeStart' => mrCleanBarcodeStr($row['min_num']),
            'rangeEnd' => mrCleanBarcodeStr($row['max_num']),
            'uploadedAt' => mrFormatUploadLabel($uploadedAtRaw),
            'uploadedAtRaw' => $uploadedAtRaw,
            'count' => $cnt,
            'defaultBatchSize' => $cfg['defaultBatchSize']
        ];
    }

    // 6. Build Activities & Alerts
    $activities = [];

    // 6a. Reprint alerts (danger)
    if (!empty($reprintBatchIds)) {
        // Fetch latest username per reprinted batch
        $repIds = implode(',', array_map('intval', array_keys($reprintBatchIds)));
        $repUsers = [];
        $resRepUser = $koneksi->query(
            "SELECT batch_id, username, printed_at FROM {$logTable} WHERE batch_id IN ({$repIds}) ORDER BY printed_at DESC, id DESC"
        );
        while ($resRepUser && $ru = $resRepUser->fetch_assoc()) {
            $rbid = (int) $ru['batch_id'];
            if (!isset($repUsers[$rbid])) {
                $repUsers[$rbid] = trim((string) ($ru['username'] ?? '')) ?: 'operator';
            }
        }
        foreach ($reprintBatchIds as $rbid => $rInfo) {
            $user = isset($repUsers[$rbid]) ? $repUsers[$rbid] : 'operator';
            $rel = mrFormatRelativeTime($rInfo['last_printed_at']);
            $activities[] = [
                'title' => 'Reprint Terdeteksi — ' . $rInfo['nama_batch'],
                'detail' => 'Dicetak ulang ' . $rInfo['print_count'] . 'x oleh ' . $user . ($rel !== '' ? ' • ' . $rel : ''),
                'level' => 'danger'
            ];
        }
    }

    // 6b. Gap alerts (warning)
    foreach ($gapAlerts as $ga) {
        $activities[] = [
            'title' => 'Urutan Batch Terlewat — ' . $ga['wo'],
            'detail' => mrFormatGapList($ga['skipped']) . ' belum dicetak (Batch ' . $ga['maxPrintedSeq'] . ' sudah)',
            'level' => 'warning'
        ];
    }

    // 6c. Pending unsplit WO alerts (warning)
    foreach ($pendingWos as $pw) {
        $detail = $pw['wo'] . ' (' . mrFormatNumber($pw['count']) . ' nomor) menunggu split batch';
        $isOld = false;
        if (!empty($pw['uploadedAtRaw'])) {
            $ts = strtotime($pw['uploadedAtRaw']);
            if ($ts !== false && (time() - $ts) > 43200) {
                $isOld = true;
            }
        }
        $activities[] = [
            'title' => $isOld ? ('WO Belum Di-Split > 12 Jam — ' . $pw['wo']) : ('WO Belum Di-Split — ' . $pw['wo']),
            'detail' => $detail,
            'level' => 'warning'
        ];
    }

    // 6d. Recent print logs (success)
    $resLogs = $koneksi->query(
        "SELECT nama_batch, start_number, end_number, printed_at, username
         FROM {$logTable}
         ORDER BY printed_at DESC, id DESC
         LIMIT 12"
    );
    while ($resLogs && $lg = $resLogs->fetch_assoc()) {
        $nb = trim((string) ($lg['nama_batch'] ?? 'Batch'));
        $sNum = mrCleanBarcodeStr($lg['start_number'] ?? '');
        $eNum = mrCleanBarcodeStr($lg['end_number'] ?? '');
        $usr = trim((string) ($lg['username'] ?? '')) ?: 'operator';
        $rel = mrFormatRelativeTime($lg['printed_at'] ?? '');
        $rangeTxt = ($sNum !== '' && $eNum !== '') ? ($sNum . '–' . $eNum) : 'Rentang tercatat';
        $activities[] = [
            'title' => 'Selesai Dicetak — ' . $nb,
            'detail' => $rangeTxt . ' • ' . $usr . ($rel !== '' ? ' • ' . $rel : ''),
            'level' => 'success'
        ];
    }

    if (empty($activities)) {
        $activities[] = [
            'title' => 'Belum ada aktivitas cetak',
            'detail' => 'Riwayat cetak dan peringatan akan muncul otomatis di sini.',
            'level' => 'info'
        ];
    }

    $totalActiveNumbers = 0;
    $remainingNumbersAll = 0;
    foreach ($activeWos as $aw) {
        $totalActiveNumbers += $aw['total'];
        $remainingNumbersAll += $aw['remaining'];
    }
    $percentPrinted = $totalActiveNumbers > 0
        ? (int) round((($totalActiveNumbers - $remainingNumbersAll) / $totalActiveNumbers) * 100)
        : 0;

    return [
        'id' => $cfg['id'],
        'label' => $cfg['label'],
        'title' => $cfg['title'],
        'subtitle' => $cfg['subtitle'],
        'accent' => $cfg['accent'],
        'accentTextOnFill' => '#ffffff',
        'accentSoft' => $cfg['accentSoft'],
        'accentBorder' => $cfg['accentBorder'],
        'summary' => [
            'percentPrinted' => $percentPrinted,
            'remainingNumbers' => $remainingNumbersAll,
            'totalActiveNumbers' => $totalActiveNumbers,
            'activeWoBadge' => count($activeWos) > 0 ? 'Berjalan' : 'Kosong',
            'activeWoSubtext' => $totalBatchesAll > 0
                ? ($printedBatchesAll . ' dari ' . $totalBatchesAll . ' Batch sudah tercetak')
                : 'Belum ada WO yang di-split',
            'pendingBadge' => count($pendingWos) > 0 ? 'Menunggu Split' : 'Terbagi',
            'pendingSubtextSuffix' => 'nomor menunggu split batch'
        ],
        'activeWos' => $activeWos,
        'pendingWos' => $pendingWos,
        'activities' => array_slice($activities, 0, 20)
    ];
}

function mrBuildEvChargerSlide($koneksi) {
    // 1. Active WOs grouped per Batch (batch_id) agar sisa quantity per batch terlihat jelas
    $activeWos = [];
    $totalActiveAll = 0;
    $totalPrintedAll = 0;
    $lowStockAlerts = [];
    $uniqueBatchNums = [];
    $batchTotalsSummary = [];

    $resActive = $koneksi->query(
        "SELECT n.batch_id,
                b.nama_batch,
                n.wo,
                COUNT(*) AS total_cnt,
                SUM(CASE WHEN n.is_printed = 1 THEN 1 ELSE 0 END) AS printed_cnt,
                MIN(n.nomor) AS min_num,
                MAX(n.nomor) AS max_num,
                MAX(n.id) AS max_id
         FROM ev_charger_nomor_barcode n
         INNER JOIN ev_charger_batch b ON b.id = n.batch_id
         WHERE n.batch_id IS NOT NULL AND n.wo IS NOT NULL AND n.wo <> ''
         GROUP BY n.batch_id, b.nama_batch, n.wo
         ORDER BY n.batch_id ASC"
    );
    while ($resActive && $row = $resActive->fetch_assoc()) {
        $batchId = (int) ($row['batch_id'] ?? 0);
        $batchName = trim((string) ($row['nama_batch'] ?? ''));
        $wo = trim((string) $row['wo']);
        $total = (int) $row['total_cnt'];
        $printed = (int) $row['printed_cnt'];
        if ($wo === '' || $total <= 0) {
            continue;
        }
        $batchNum = 0;
        if (preg_match('/[_\s-]*batch\s*(\d+)$/i', $wo, $wm)) {
            $batchNum = (int) $wm[1];
        } elseif (preg_match('/\bBatch\s*(\d+)\b/i', $batchName, $bm)) {
            $batchNum = (int) $bm[1];
        }
        $batchLabel = $batchNum > 0 ? ('Batch ' . $batchNum) : ($batchName !== '' ? $batchName : ('Batch #' . $batchId));
        if ($batchNum > 0) {
            $uniqueBatchNums[$batchNum] = true;
        }

        $remaining = max(0, $total - $printed);
        $pct = (int) round(($printed / $total) * 100);

        $totalActiveAll += $total;
        $totalPrintedAll += $printed;

        if (!isset($batchTotalsSummary[$batchLabel])) {
            $batchTotalsSummary[$batchLabel] = ['remaining' => 0, 'total' => 0, 'num' => $batchNum];
        }
        $batchTotalsSummary[$batchLabel]['remaining'] += $remaining;
        $batchTotalsSummary[$batchLabel]['total'] += $total;

        if ($remaining === 0) {
            $status = ['text' => 'Selesai', 'variant' => 'success', 'icon' => 'dot'];
        } elseif ($pct >= 80) {
            $status = ['text' => 'Hampir Habis', 'variant' => 'cyan', 'icon' => 'dot'];
            $lowStockAlerts[] = [
                'wo' => $wo . ' (' . $batchLabel . ')',
                'remaining' => $remaining,
                'total' => $total,
                'pct' => $pct
            ];
        } else {
            $status = ['text' => 'Berjalan', 'variant' => 'success', 'icon' => 'dot'];
        }
        $progressColor = mrGetProgressBarColor($remaining, $total);

        $openUrl = 'view.php?menu=ev_charger'
            . ($batchNum > 0 ? '&ev_batch_num=' . $batchNum : '')
            . '&wo=' . urlencode($wo)
            . '&batch_id=' . $batchId;

        $activeWos[] = [
            'wo' => $wo,
            'model' => $batchLabel,
            'batchNum' => $batchNum,
            'batchLabel' => $batchLabel,
            'rangeStart' => mrCleanBarcodeStr($row['min_num']),
            'rangeEnd' => mrCleanBarcodeStr($row['max_num']),
            'remaining' => $remaining,
            'total' => $total,
            'progressPercent' => $pct,
            'progressColor' => $progressColor,
            'progressLabel' => 'Tercetak ' . mrFormatNumber($printed) . ' dari ' . mrFormatNumber($total) . ' pcs',
            'status' => $status,
            'openUrl' => $openUrl,
            '_sort' => ($remaining > 0 ? 1 : 0),
            '_batchNum' => $batchNum,
            '_wo' => $wo
        ];
    }

    // Urutkan per nomor batch (ASC) agar Batch 3 & Batch 4 terkelompok rapi, item yang masih berjalan di atas selesai
    usort($activeWos, function ($a, $b) {
        if ($a['_batchNum'] !== $b['_batchNum']) {
            return $a['_batchNum'] - $b['_batchNum'];
        }
        if ($a['_sort'] !== $b['_sort']) {
            return $b['_sort'] - $a['_sort'];
        }
        return strcmp($a['_wo'], $b['_wo']);
    });
    foreach ($activeWos as &$aw) {
        unset($aw['_sort'], $aw['_batchNum'], $aw['_wo']);
    }
    unset($aw);

    // 2. Pending (unsplit) WOs
    $pendingWos = [];
    $resPending = $koneksi->query(
        "SELECT wo, COUNT(*) AS cnt, MIN(nomor) AS min_num, MAX(nomor) AS max_num, MAX(created_at) AS uploaded_at
         FROM ev_charger_nomor_barcode
         WHERE batch_id IS NULL AND wo IS NOT NULL AND wo <> ''
         GROUP BY wo
         ORDER BY MAX(id) DESC"
    );
    while ($resPending && $row = $resPending->fetch_assoc()) {
        $wo = trim((string) $row['wo']);
        $cnt = (int) $row['cnt'];
        if ($wo === '' || $cnt <= 0) {
            continue;
        }
        $uploadedAtRaw = (string) ($row['uploaded_at'] ?? '');
        $pendingWos[] = [
            'wo' => $wo,
            'model' => 'PCB EV Charger',
            'rangeStart' => mrCleanBarcodeStr($row['min_num']),
            'rangeEnd' => mrCleanBarcodeStr($row['max_num']),
            'uploadedAt' => mrFormatUploadLabel($uploadedAtRaw),
            'uploadedAtRaw' => $uploadedAtRaw,
            'count' => $cnt,
            'defaultBatchSize' => $cnt > 500 ? 500 : $cnt
        ];
    }

    // 3. Activities & Alerts
    $activities = [];

    foreach ($lowStockAlerts as $ls) {
        $activities[] = [
            'title' => 'Sisa Range Menipis — ' . $ls['wo'],
            'detail' => 'Tersisa ' . mrFormatNumber($ls['remaining']) . ' nomor dari ' . mrFormatNumber($ls['total']) . ' (' . $ls['pct'] . '% terpakai) • Cek stok WO baru',
            'level' => 'warning'
        ];
    }

    foreach ($pendingWos as $pw) {
        $activities[] = [
            'title' => 'WO Belum Di-Split — ' . $pw['wo'],
            'detail' => mrFormatNumber($pw['count']) . ' nomor menunggu split • ' . $pw['uploadedAt'],
            'level' => 'warning'
        ];
    }

    $resLogs = $koneksi->query(
        "SELECT nama_batch, wo, manual_wo, start_number, end_number, printed_at, username
         FROM ev_charger_log_print
         ORDER BY printed_at DESC, id DESC
         LIMIT 12"
    );
    while ($resLogs && $lg = $resLogs->fetch_assoc()) {
        $woLbl = trim((string) ($lg['manual_wo'] ?? '')) !== ''
            ? trim((string) $lg['manual_wo'])
            : (trim((string) ($lg['wo'] ?? '')) ?: trim((string) ($lg['nama_batch'] ?? 'EV Charge')));
        $sNum = mrCleanBarcodeStr($lg['start_number'] ?? '');
        $eNum = mrCleanBarcodeStr($lg['end_number'] ?? '');
        $usr = trim((string) ($lg['username'] ?? '')) ?: 'operator';
        $rel = mrFormatRelativeTime($lg['printed_at'] ?? '');
        $rangeTxt = ($sNum !== '' && $eNum !== '') ? ($sNum . '–' . $eNum) : 'Label tercetak';
        $activities[] = [
            'title' => 'Cetak Label EV — ' . $woLbl,
            'detail' => $rangeTxt . ' • ' . $usr . ($rel !== '' ? ' • ' . $rel : ''),
            'level' => 'success'
        ];
    }

    if (empty($activities)) {
        $activities[] = [
            'title' => 'Belum ada aktivitas cetak EV Charge',
            'detail' => 'Riwayat cetak dan peringatan akan muncul otomatis di sini.',
            'level' => 'cyan'
        ];
    }

    $remainingAll = max(0, $totalActiveAll - $totalPrintedAll);
    $percentPrinted = $totalActiveAll > 0
        ? (int) round(($totalPrintedAll / $totalActiveAll) * 100)
        : 0;

    $batchSummaryParts = [];
    foreach ($batchTotalsSummary as $bl => $bs) {
        $batchSummaryParts[] = $bl . ': sisa ' . mrFormatNumber($bs['remaining']) . '/' . mrFormatNumber($bs['total']);
    }
    $activeWoSubtext = $totalActiveAll > 0
        ? (!empty($batchSummaryParts)
            ? implode(' • ', $batchSummaryParts)
            : (mrFormatNumber($totalPrintedAll) . ' dari ' . mrFormatNumber($totalActiveAll) . ' label tercetak'))
        : 'Belum ada WO EV Charge yang di-split';

    return [
        'id' => 'ev-charge',
        'label' => 'EV Charge',
        'title' => 'Monitoring Range — EV Charge',
        'subtitle' => 'Pantau sisa nomor range PCB EV Charger per batch, WO belum split, dan aktivitas cetak.',
        'accent' => '#38bdf8',
        'accentTextOnFill' => '#ffffff',
        'accentSoft' => 'rgba(56, 189, 248, 0.16)',
        'accentBorder' => 'rgba(56, 189, 248, 0.35)',
        'summary' => [
            'percentPrinted' => $percentPrinted,
            'remainingNumbers' => $remainingAll,
            'totalActiveNumbers' => $totalActiveAll,
            'activeWoBadge' => count($activeWos) > 0 ? 'Berjalan' : 'Kosong',
            'activeWoCountLabel' => count($uniqueBatchNums) > 0 ? (count($uniqueBatchNums) . ' Batch') : (count($activeWos) . ' WO'),
            'activeWoSubtext' => $activeWoSubtext,
            'pendingBadge' => count($pendingWos) > 0 ? 'Menunggu Split' : 'Terbagi',
            'pendingSubtextSuffix' => 'nomor menunggu split batch'
        ],
        'activeWos' => $activeWos,
        'pendingWos' => $pendingWos,
        'activities' => array_slice($activities, 0, 20)
    ];
}

// ====== HANDLE POST SPLIT ACTION ======
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $rawBody = file_get_contents('php://input');
    $payload = json_decode((string) $rawBody, true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }

    $action = (string) ($payload['action'] ?? '');
    if ($action !== 'split') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Aksi tidak dikenal.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $category = (string) ($payload['category'] ?? '');
    $rawWo = trim((string) ($payload['wo'] ?? ''));
    $batchSize = (int) ($payload['batch_size'] ?? 0);

    $map = [
        'pcb-barcode' => ['numberTable' => 'nomor_barcode', 'batchTable' => 'batch', 'defaultSize' => 999],
        'ev-charge' => ['numberTable' => 'ev_charger_nomor_barcode', 'batchTable' => 'ev_charger_batch', 'defaultSize' => 500],
        'nameplate-12fr' => ['numberTable' => 'nameplate_nomor_barcode', 'batchTable' => 'nameplate_batch', 'defaultSize' => 1000]
    ];

    if (!isset($map[$category]) || $rawWo === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Parameter kategori atau WO tidak valid.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $cfg = $map[$category];
    if ($batchSize < 1) {
        $batchSize = $cfg['defaultSize'];
    }

    $numTable = $cfg['numberTable'];
    $batchTable = $cfg['batchTable'];
    $safeWo = $koneksi->real_escape_string($rawWo);

    $ids = [];
    $resIds = $koneksi->query("SELECT id FROM {$numTable} WHERE wo='{$safeWo}' AND batch_id IS NULL ORDER BY id ASC");
    while ($resIds && $r = $resIds->fetch_assoc()) {
        $ids[] = (int) $r['id'];
    }

    if (empty($ids)) {
        echo json_encode([
            'success' => false,
            'error' => "Semua nomor pada WO {$rawWo} sudah terbagi ke dalam batch."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $existingCntRes = $koneksi->query("SELECT COUNT(*) AS cnt FROM {$batchTable} WHERE wo='{$safeWo}'");
    $existingCntRow = $existingCntRes ? $existingCntRes->fetch_assoc() : ['cnt' => 0];
    $batchNum = ((int) ($existingCntRow['cnt'] ?? 0)) + 1;
    $createdBatches = 0;

    for ($i = 0; $i < count($ids); $i += $batchSize) {
        $namaBatch = "Batch {$batchNum} - {$rawWo}";
        $safeNamaBatch = $koneksi->real_escape_string($namaBatch);
        $batchId = $koneksi->insertAndGetId("INSERT INTO {$batchTable} (nama_batch, wo) VALUES ('{$safeNamaBatch}', '{$safeWo}')");
        if ($batchId > 0) {
            $chunk = array_slice($ids, $i, $batchSize);
            // Update in sub-chunks of 1000 IDs for SQL safety
            for ($j = 0; $j < count($chunk); $j += 1000) {
                $subChunk = array_slice($chunk, $j, 1000);
                if (!empty($subChunk)) {
                    $in = implode(',', array_map('intval', $subChunk));
                    $koneksi->query("UPDATE {$numTable} SET batch_id={$batchId} WHERE id IN ({$in})");
                }
            }
            $createdBatches++;
        }
        $batchNum++;
    }

    echo json_encode([
        'success' => true,
        'wo' => $rawWo,
        'batchCount' => $createdBatches,
        'totalNumbers' => count($ids),
        'message' => "{$rawWo} berhasil di-split menjadi {$createdBatches} batch."
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ====== HANDLE GET MONITORING DATA ======
$pcbSlide = mrBuildBatchBasedSlide($koneksi, [
    'id' => 'pcb-barcode',
    'label' => 'PCB Barcode',
    'title' => 'Monitoring Range — PCB Barcode',
    'subtitle' => 'Pantau sisa nomor range WO PCB Meter, antrean WO yang belum di-split, dan log aktivitas cetak.',
    'accent' => '#0084ff',
    'accentSoft' => 'rgba(0, 132, 255, 0.16)',
    'accentBorder' => 'rgba(0, 132, 255, 0.35)',
    'numberTable' => 'nomor_barcode',
    'batchTable' => 'batch',
    'logTable' => 'log_print',
    'hasCreatedAt' => false,
    'modelLabel' => 'PCB Meter',
    'defaultBatchSize' => 999,
    'openUrlPrefix' => 'view.php?menu=pcb&wo='
]);

$evSlide = mrBuildEvChargerSlide($koneksi);

$nameplateSlide = mrBuildBatchBasedSlide($koneksi, [
    'id' => 'nameplate-12fr',
    'label' => 'Nameplate 12FR',
    'title' => 'Monitoring Range — Nameplate 12FR',
    'subtitle' => 'Pantau sisa nomor range Nameplate HXE12FR, antrean WO yang belum di-split, dan riwayat cetak.',
    'accent' => '#10b981',
    'accentSoft' => 'rgba(16, 185, 129, 0.16)',
    'accentBorder' => 'rgba(16, 185, 129, 0.35)',
    'numberTable' => 'nameplate_nomor_barcode',
    'batchTable' => 'nameplate_batch',
    'logTable' => 'nameplate_log_print',
    'hasCreatedAt' => true,
    'modelLabel' => 'HXE12FR • Nameplate',
    'defaultBatchSize' => 1000,
    'openUrlPrefix' => 'view.php?menu=nameplate&wo_np='
]);

echo json_encode([
    'success' => true,
    'generatedAt' => date('Y-m-d H:i:s'),
    'data' => [
        'slides' => [
            $pcbSlide,
            $evSlide,
            $nameplateSlide
        ]
    ]
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
