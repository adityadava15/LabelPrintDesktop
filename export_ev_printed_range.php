<?php
// export_ev_printed_range.php
// Fitur Download Semua Nomor dalam Range yang Sudah Di-Print untuk EV Charger PCB
// (per baris atau multi-select jadi 1 Excel; menampilkan seluruh nomor, bukan hanya awal & akhir)
// Dapat diakses oleh semua user yang sudah login (admin maupun user biasa)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['username'])) {
    http_response_code(403);
    die("Akses ditolak: Silakan login terlebih dahulu.");
}

require_once __DIR__ . '/db_config.php';

function evPrintedParseRange($startStr, $endStr)
{
    $startStr = trim((string) $startStr);
    $endStr = trim((string) $endStr);
    if ($startStr === '' || $endStr === '') {
        return ['success' => false];
    }
    if (!preg_match('/^(.*?)(\d+)$/', $startStr, $m1)) {
        return ['success' => false];
    }
    if (!preg_match('/^(.*?)(\d+)$/', $endStr, $m2)) {
        return ['success' => false];
    }
    if ($m1[1] !== $m2[1]) {
        return ['success' => false];
    }
    if (bccomp($m1[2], $m2[2]) === 1) {
        return ['success' => false];
    }
    return [
        'success' => true,
        'prefix' => $m1[1],
        'start_num' => $m1[2],
        'end_num' => $m2[2],
        'pad_len' => max(strlen($m1[2]), strlen($m2[2])),
        'count' => bcadd(bcsub($m2[2], $m1[2]), '1')
    ];
}

function evPrintedBuildBatchNumberMap($koneksi, array $rows)
{
    $batchIds = [];
    foreach ($rows as $row) {
        $bid = (int) ($row['batch_id'] ?? 0);
        if ($bid > 0) {
            $batchIds[$bid] = $bid;
        }
    }
    $map = [];
    if (empty($batchIds)) {
        return $map;
    }
    $idList = implode(',', array_values($batchIds));
    $res = $koneksi->query("SELECT batch_id, nomor FROM ev_charger_nomor_barcode WHERE batch_id IN ($idList) ORDER BY batch_id ASC, id ASC");
    while ($res && $r = $res->fetch_assoc()) {
        $bid = (int) ($r['batch_id'] ?? 0);
        $num = trim((string) ($r['nomor'] ?? ''));
        if ($bid > 0 && $num !== '') {
            if (!isset($map[$bid])) {
                $map[$bid] = [];
            }
            $map[$bid][] = $num;
        }
    }
    return $map;
}

function evPrintedExpandNumbers(array $row, array $batchNumberMap)
{
    $bid = (int) ($row['batch_id'] ?? 0);
    $startNum = trim((string) ($row['start_number'] ?? ''));
    $endNum = trim((string) ($row['end_number'] ?? ''));

    if ($startNum === '' && $endNum === '') {
        return [];
    }
    if ($startNum !== '' && $startNum === $endNum) {
        return [$startNum];
    }

    if ($bid > 0 && !empty($batchNumberMap[$bid])) {
        $allNums = $batchNumberMap[$bid];
        $startIdx = -1;
        $endIdx = -1;
        foreach ($allNums as $idx => $val) {
            if ($val === $startNum && $startIdx === -1) {
                $startIdx = $idx;
            }
            if ($val === $endNum) {
                $endIdx = $idx;
            }
        }
        if ($startIdx !== -1 && $endIdx !== -1 && $startIdx <= $endIdx) {
            return array_slice($allNums, $startIdx, ($endIdx - $startIdx + 1));
        }
    }

    $rangeInfo = evPrintedParseRange($startNum, $endNum);
    if (!empty($rangeInfo['success']) && bccomp($rangeInfo['count'], '50000') <= 0) {
        $expanded = [];
        $prefix = $rangeInfo['prefix'];
        $curr = $rangeInfo['start_num'];
        $end = $rangeInfo['end_num'];
        $padLen = (int) $rangeInfo['pad_len'];
        while (bccomp($curr, $end) <= 0) {
            $expanded[] = $prefix . str_pad($curr, $padLen, '0', STR_PAD_LEFT);
            $curr = bcadd($curr, '1');
        }
        return $expanded;
    }

    $fallback = [];
    if ($startNum !== '') $fallback[] = $startNum;
    if ($endNum !== '' && $endNum !== $startNum) $fallback[] = $endNum;
    return $fallback;
}

function evPrintedParseIds($rawIds)
{
    if (is_array($rawIds)) {
        $parts = $rawIds;
    } else {
        $parts = explode(',', (string) $rawIds);
    }
    $clean = [];
    foreach ($parts as $p) {
        $id = (int) trim((string) $p);
        if ($id > 0) {
            $clean[$id] = $id;
        }
    }
    return array_values($clean);
}

$rawIds = $_REQUEST['ids'] ?? ($_REQUEST['id'] ?? '');
$selectedIds = evPrintedParseIds($rawIds);

if (empty($selectedIds)) {
    http_response_code(400);
    die("Error: Silakan pilih minimal 1 record EV Charger PCB yang ingin diunduh.");
}

$idListSql = implode(',', $selectedIds);
$sql = "SELECT id, batch_id, nama_batch, wo, manual_wo, start_number, end_number, printed_at, username
        FROM ev_charger_log_print
        WHERE id IN ($idListSql)
        ORDER BY printed_at DESC, id DESC";

$res = $koneksi->query($sql);
$rawRows = [];
while ($res && $row = $res->fetch_assoc()) {
    $rawRows[] = $row;
}

if (empty($rawRows)) {
    http_response_code(404);
    die("Error: Record EV Charger PCB yang dipilih tidak ditemukan.");
}

$batchNumberMap = evPrintedBuildBatchNumberMap($koneksi, $rawRows);
$expandedRows = [];

foreach ($rawRows as $r) {
    $printedAt = !empty($r['printed_at']) ? date('Y-m-d H:i:s', strtotime($r['printed_at'])) : '';
    $manualWo = trim((string) ($r['manual_wo'] ?? ''));
    $woDisplay = $manualWo !== '' ? $manualWo : '-';
    $namaBatch = (string) ($r['nama_batch'] ?? '');
    $username = trim((string) ($r['username'] ?? '')) !== '' ? trim((string) $r['username']) : '-';

    $numbers = evPrintedExpandNumbers($r, $batchNumberMap);
    foreach ($numbers as $nomor) {
        $expandedRows[] = [
            'nama_batch' => $namaBatch,
            'manual_wo' => $woDisplay,
            'printed_at' => $printedAt,
            'nomor' => $nomor,
            'username' => $username,
        ];
    }
}

$totalRecords = count($rawRows);
$totalNumbers = count($expandedRows);

// Tentukan nama file yang jelas
if ($totalRecords === 1) {
    $r0 = $rawRows[0];
    $safeBatch = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string) ($r0['nama_batch'] ?? ''));
    $safeStart = preg_replace('/[^A-Za-z0-9_\-]/', '_', trim((string) ($r0['start_number'] ?? '')));
    $safeEnd = preg_replace('/[^A-Za-z0-9_\-]/', '_', trim((string) ($r0['end_number'] ?? '')));
    $wo0 = trim((string) ($r0['manual_wo'] ?? '')) !== '' ? trim((string) $r0['manual_wo']) : '-';
    $tgl0 = !empty($r0['printed_at']) ? date('Y-m-d H:i:s', strtotime($r0['printed_at'])) : '';
    $filename = "RECORD_EV_CHARGER_{$safeBatch}_{$safeStart}_{$safeEnd}.xls";
    $subtitleText = "Batch: {$r0['nama_batch']}  |  No. WO: {$wo0}  |  Tanggal Print: {$tgl0}  |  Total: {$totalNumbers} nomor  |  Diunduh oleh: " . ($_SESSION['username'] ?? '-');
} else {
    $filename = "RECORD_EV_CHARGER_{$totalRecords}_RECORD_{$totalNumbers}_NOMOR_" . date('Y-m-d') . ".xls";
    $subtitleText = "Total Dipilih: {$totalRecords} record ({$totalNumbers} nomor)  |  Diunduh pada: " . date('Y-m-d H:i:s') . "  |  Diunduh oleh: " . ($_SESSION['username'] ?? '-');
}

header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office"
      xmlns:x="urn:schemas-microsoft-com:office:excel"
      xmlns="http://www.w3.org/TR/REC-html40">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<style>
  @page {
    margin: 0.45in 0.45in 0.45in 0.45in;
    mso-header-margin: 0.25in;
    mso-footer-margin: 0.25in;
    mso-page-orientation: portrait;
    mso-horizontal-page-align: center;
  }
  body, table {
    font-family: Arial, Calibri, sans-serif;
    font-size: 10pt;
    border-collapse: collapse;
  }
  .title-main {
    font-size: 12pt;
    font-weight: bold;
    text-align: left;
    vertical-align: middle;
  }
  .title-sub {
    font-size: 9.5pt;
    color: #334155;
    text-align: left;
    vertical-align: middle;
  }
  .th-box {
    border: 1.5pt solid #000000;
    font-weight: bold;
    text-align: center;
    vertical-align: middle;
    padding: 6px 6px;
    background-color: #f1f5f9;
    font-size: 10pt;
  }
  .td-data {
    border: 0.5pt solid #000000;
    text-align: center;
    vertical-align: middle;
    padding: 4px 6px;
    font-size: 9.5pt;
    mso-number-format: "\@";
  }
  .td-data-left {
    border: 0.5pt solid #000000;
    text-align: left;
    vertical-align: middle;
    padding: 4px 6px;
    font-size: 9.5pt;
    mso-number-format: "\@";
  }
  .td-total-label {
    border-top: 1pt solid #000000;
    border-bottom: 1.5pt solid #000000;
    border-left: 1.5pt solid #000000;
    border-right: 0.5pt solid #000000;
    font-weight: bold;
    text-align: right;
    vertical-align: middle;
    padding: 5px 8px;
    background-color: #f8fafc;
  }
  .td-total-val {
    border-top: 1pt solid #000000;
    border-bottom: 1.5pt solid #000000;
    border-left: 0.5pt solid #000000;
    border-right: 1.5pt solid #000000;
    font-weight: bold;
    text-align: center;
    vertical-align: middle;
    padding: 5px 6px;
    background-color: #f8fafc;
    mso-number-format: "#,##0";
  }
</style>
<!--[if gte mso 9]>
<xml>
 <x:ExcelWorkbook>
  <x:ExcelWorksheets>
   <x:ExcelWorksheet>
    <x:Name>EV Charger Detail</x:Name>
    <x:WorksheetOptions>
     <x:DisplayGridlines/>
     <x:FitToPage/>
     <x:Print>
      <x:FitWidth>1</x:FitWidth>
      <x:FitHeight>0</x:FitHeight>
      <x:PaperSizeIndex>9</x:PaperSizeIndex>
     </x:Print>
    </x:WorksheetOptions>
   </x:ExcelWorksheet>
  </x:ExcelWorksheets>
 </x:ExcelWorkbook>
</xml>
<![endif]-->
</head>
<body>
<table>
  <tr style="height: 26px;">
    <td colspan="6" class="title-main">DAFTAR NOMOR BARCODE EV CHARGER PCB (SUDAH DI-PRINT)</td>
  </tr>
  <tr style="height: 20px;">
    <td colspan="6" class="title-sub"><?= htmlspecialchars($subtitleText) ?></td>
  </tr>
  <tr style="height: 10px;">
    <td colspan="6"></td>
  </tr>
  <tr style="height: 26px;">
    <th class="th-box" style="width: 50px;">NO</th>
    <th class="th-box" style="width: 175px;">Record Batch</th>
    <th class="th-box" style="width: 145px;">No. Work Order</th>
    <th class="th-box" style="width: 145px;">Tanggal Print</th>
    <th class="th-box" style="width: 210px;">Nomor Barcode</th>
    <th class="th-box" style="width: 115px;">User</th>
  </tr>
  <?php $no = 1; foreach ($expandedRows as $r): ?>
  <tr style="height: 22px;">
    <td class="td-data"><?= $no++ ?></td>
    <td class="td-data-left"><?= htmlspecialchars($r['nama_batch']) ?></td>
    <td class="td-data"><?= htmlspecialchars($r['manual_wo']) ?></td>
    <td class="td-data"><?= htmlspecialchars($r['printed_at']) ?></td>
    <td class="td-data"><?= htmlspecialchars($r['nomor']) ?></td>
    <td class="td-data"><?= htmlspecialchars($r['username']) ?></td>
  </tr>
  <?php endforeach; ?>
  <tr style="height: 24px;">
    <td colspan="4" class="td-total-label">TOTAL NOMOR (<?= $totalRecords ?> record)</td>
    <td class="td-total-val" x:num="<?= $totalNumbers ?>"><?= number_format($totalNumbers, 0, ',', '.') ?></td>
    <td class="td-total-val"></td>
  </tr>
</table>
</body>
</html>
<?php
exit;
