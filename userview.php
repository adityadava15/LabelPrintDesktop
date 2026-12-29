<?php
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$isOfflineMode = (isset($_SESSION['app_mode']) && $_SESSION['app_mode'] === 'offline');
if ($isOfflineMode) {
    if (!isset($_SESSION['username'])) {
        $_SESSION['username'] = 'Operator (Offline)';
        $_SESSION['role'] = 'user';
    }
}

if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'user') {
    header("Location: Login1.php");
    exit;
}

$allowedMenus = ['pcb', 'ev_charger', 'ev_charger_sn', 'machine_id', 'nameplate', 'record', 'custom', 'canvas'];
$requestedMenu = isset($_REQUEST['menu']) ? (string) $_REQUEST['menu'] : '';
$menu = in_array($requestedMenu, $allowedMenus, true) ? $requestedMenu : ($isOfflineMode ? 'custom' : 'pcb');
if ($isOfflineMode && !in_array($menu, ['custom', 'canvas'], true)) {
    $menu = 'custom';
}
$isEvChargerMenu = $menu === 'ev_charger';
$isEvChargerSnMenu = $menu === 'ev_charger_sn';

// ====== KONEKSI ======
require_once __DIR__ . '/db_config.php';

// ====== AJAX SAVE MACHINE ID LOG HANDLER ======
if (isset($_POST['action']) && $_POST['action'] === 'save_machine_id_log') {
    header('Content-Type: application/json');
    $totalPrinted = (int)($_POST['total_printed'] ?? 0);
    $startId = $koneksi->real_escape_string(trim((string)($_POST['start_id'] ?? '')));
    $endId = $koneksi->real_escape_string(trim((string)($_POST['end_id'] ?? '')));
    $machineType = $koneksi->real_escape_string(trim((string)($_POST['machine_type'] ?? '')));
    $machineBrand = $koneksi->real_escape_string(trim((string)($_POST['machine_brand'] ?? '')));
    $prodDate = $koneksi->real_escape_string(trim((string)($_POST['prod_date'] ?? '')));
    $username = isset($_SESSION['username']) ? $koneksi->real_escape_string($_SESSION['username']) : 'user';

    if ($totalPrinted > 0 && !$isOfflineMode && $koneksi && !($koneksi instanceof DummyDb)) {
        $koneksi->query("INSERT INTO machine_id_log_print (total_printed, start_id, end_id, machine_type, machine_brand, prod_date, printed_at, username)
                         VALUES ($totalPrinted, '$startId', '$endId', '$machineType', '$machineBrand', '$prodDate', NOW(), '$username')");
    }
    echo json_encode(['success' => true]);
    exit;
}

// ====== AJAX SAVE EV SN LOG HANDLER ======
if (isset($_POST['action']) && $_POST['action'] === 'save_ev_sn_log') {
    header('Content-Type: application/json');
    $totalPrinted = (int)($_POST['total_printed'] ?? 0);
    $startSn = $koneksi->real_escape_string(trim((string)($_POST['start_sn'] ?? '')));
    $endSn = $koneksi->real_escape_string(trim((string)($_POST['end_sn'] ?? '')));
    $prodDate = $koneksi->real_escape_string(trim((string)($_POST['prod_date'] ?? '')));
    $username = isset($_SESSION['username']) ? $koneksi->real_escape_string($_SESSION['username']) : 'user';

    if ($totalPrinted > 0 && !$isOfflineMode && $koneksi && !($koneksi instanceof DummyDb)) {
        $koneksi->query("INSERT INTO ev_charger_sn_log_print (total_printed, start_sn, end_sn, prod_date, printed_at, username)
                         VALUES ($totalPrinted, '$startSn', '$endSn', '$prodDate', NOW(), '$username')");
    }
    echo json_encode(['success' => true]);
    exit;
}

$pcbBatchTable = $isEvChargerMenu ? 'ev_charger_batch' : 'batch';
$pcbNumberTable = $isEvChargerMenu ? 'ev_charger_nomor_barcode' : 'nomor_barcode';

if (!$isOfflineMode && $koneksi && !($koneksi instanceof DummyDb)) {
    ensureAppDbSchema($koneksi);
}
function loadEvChargerTypeOptions($koneksi, $filePath)
{
    $defaultOptions = [
        "2150156800-Electronic lock board",
        "2150172180-LED board S (Head)",
        "2150172190-LED board L (Head)",
        "2150174700-EMC Filter(DC)",
        "2150176020-EMC Filter(AC)",
        "2150511950-LED board(Nozzle)",
        "2150513770-PLC board",
        "2150514390-CCU"
    ];

    $optionsMap = [];
    foreach ($defaultOptions as $defaultOpt) {
        $optionsMap[$defaultOpt] = true;
    }

    if (is_file($filePath)) {
        $fileJson = file_get_contents($filePath);
        $fileOptions = json_decode((string) $fileJson, true);
        if (is_array($fileOptions)) {
            foreach ($fileOptions as $fileOption) {
                $optionName = trim((string) $fileOption);
                if ($optionName !== '') {
                    $optionsMap[$optionName] = true;
                }
            }
        }
    }

    $evTypeOptionsRes = $koneksi->query("SELECT option_name FROM ev_charger_type_option ORDER BY option_name ASC");
    while ($evTypeOptionsRes && $evTypeOptionRow = $evTypeOptionsRes->fetch_assoc()) {
        $optionName = trim((string) $evTypeOptionRow['option_name']);
        if ($optionName !== '') {
            $optionsMap[$optionName] = true;
        }
    }

    $options = array_keys($optionsMap);
    natcasesort($options);
    return array_values($options);
}

$evTypeOptionsFile = __DIR__ . DIRECTORY_SEPARATOR . 'ev_charger_type_options.json';
$evTypeOptions = loadEvChargerTypeOptions($koneksi, $evTypeOptionsFile);

function loadTypeMeterOptions($koneksi, $filePath)
{
    $defaultOptions = [
        "HXE310",
        "HXE118-KP PM",
        "HXE12FR",
        "HXF300",
        "HXE310-KP",
        "HXM300",
        "HXE110 AFS",
        "HXE128-KP"
    ];

    $optionsMap = [];

    if (is_file($filePath)) {
        $fileJson = file_get_contents($filePath);
        $fileOptions = json_decode((string) $fileJson, true);
        if (is_array($fileOptions)) {
            foreach ($fileOptions as $fileOption) {
                $optionName = trim((string) $fileOption);
                if ($optionName !== '') {
                    $optionsMap[$optionName] = true;
                }
            }
        }
    }

    $res = $koneksi->query("SELECT option_name FROM type_meter_option ORDER BY option_name ASC");
    while ($res && $row = $res->fetch_assoc()) {
        $optionName = trim((string) $row['option_name']);
        if ($optionName !== '') {
            $optionsMap[$optionName] = true;
        }
    }

    if (empty($optionsMap)) {
        foreach ($defaultOptions as $def) {
            $optionsMap[$def] = true;
        }
    }

    $options = array_keys($optionsMap);
    natcasesort($options);
    return array_values($options);
}

$typeMeterOptionsFile = __DIR__ . DIRECTORY_SEPARATOR . 'type_meter_options.json';
$typeMeterOptions = loadTypeMeterOptions($koneksi, $typeMeterOptionsFile);

if (!$isOfflineMode) {
// Ambil daftar WO unik dari batch aktif
$woList = $koneksi->query("SELECT DISTINCT wo FROM {$pcbBatchTable} ORDER BY wo ASC");
$selectedWO = isset($_REQUEST['wo']) ? (string) $_REQUEST['wo'] : '';
$selectedWONameplate = isset($_REQUEST['wo_np']) ? trim((string) $_REQUEST['wo_np']) : '';
$selectedBatchIdNameplate = isset($_REQUEST['batch_id_np']) && $_REQUEST['batch_id_np'] !== '' ? (int) $_REQUEST['batch_id_np'] : null;
$productionDateNameplate = isset($_REQUEST['prod_date_np']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_REQUEST['prod_date_np'])
    ? $_REQUEST['prod_date_np']
    : date('Y-m-d');
$nameplatePrintScript = '';

function normalizeNameplateNumber($rawNumber)
{
    return preg_replace('/\D+/', '', (string) $rawNumber);
}

function formatNameplateNumber($rawNumber)
{
    $digits = normalizeNameplateNumber($rawNumber);
    if ($digits === '') {
        return trim((string) $rawNumber);
    }

    $groups = [2, 4, 4];
    $parts = [];
    $cursor = 0;
    foreach ($groups as $groupLen) {
        if (strlen($digits) <= $cursor) {
            break;
        }
        $parts[] = substr($digits, $cursor, $groupLen);
        $cursor += $groupLen;
    }

    if (strlen($digits) > $cursor) {
        $parts[] = substr($digits, $cursor);
    }

    return implode(' ', $parts);
}

function buildNameplateSerialSpans($rawNumber)
{
    $formatted = formatNameplateNumber($rawNumber);
    $groups = preg_split('/\s+/', trim($formatted));
    $groups = array_values(array_filter($groups, static function ($g) {
        return $g !== '';
    }));

    if (empty($groups)) {
        return '<span></span>';
    }

    $html = '';
    foreach ($groups as $group) {
        $html .= '<span>' . htmlspecialchars($group, ENT_QUOTES, 'UTF-8') . '</span>';
    }

    return $html;
}

function buildHdTextPlaceholder($className, $text, $align = 'left', $strokeWidth = null)
{
    $extraAttr = ($strokeWidth !== null && is_numeric($strokeWidth))
        ? ' data-stroke-width="' . htmlspecialchars((string) $strokeWidth, ENT_QUOTES, 'UTF-8') . '"'
        : '';
    return '<div class="' . htmlspecialchars($className, ENT_QUOTES, 'UTF-8') . ' hd-text" data-align="' . htmlspecialchars($align, ENT_QUOTES, 'UTF-8') . '" data-text="' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '"' . $extraAttr . '></div>';
}

function buildEvPcbCodeLine($numberText, $batchText = 'Batch', $isPreview = false)
{
    $wrapperClass = $isPreview ? 'ev-pcb-preview-code-line' : 'ev-pcb-code-line';
    $numberClass = $isPreview ? 'ev-pcb-preview-code-text' : 'ev-pcb-code-text';
    $batchClass = $isPreview ? 'ev-pcb-preview-batch-text' : 'ev-pcb-batch-text';

    return '<div class="' . $wrapperClass . '">' .
        buildHdTextPlaceholder($numberClass, $numberText, 'left') .
        buildHdTextPlaceholder($batchClass, $batchText, 'right') .
        '</div>';
}

function buildLocalAssetBaseUrl()
{
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
    $host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? $_SERVER['HTTP_HOST']
        : 'localhost';
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
    $scriptDir = ($scriptDir === '/' || $scriptDir === '.') ? '' : trim($scriptDir, '/');

    return ($isHttps ? 'https' : 'http') . '://' . $host . ($scriptDir !== '' ? '/' . $scriptDir : '') . '/';
}

$assetBaseUrl = buildLocalAssetBaseUrl();

$printScript = '';
if (isset($_POST['print']) || isset($_POST['print_ev_charger'])) {
    $isEvChargerPrint = isset($_POST['print_ev_charger']);
    $batch_id = (int) $_POST['batch_id'];
    $wo = $koneksi->real_escape_string($_POST['wo']);
    $start = $koneksi->real_escape_string($_POST['start']);
    $end = $koneksi->real_escape_string($_POST['end']);
    // Untuk EV Charger di portal user, setiap cetak barcode WAJIB direcord otomatis agar tidak terjadi duplikasi
    $recordBatch = $isEvChargerPrint ? true : (isset($_POST['record_batch']) && $_POST['record_batch'] === '1');

    $batchRes = $koneksi->query("SELECT nama_batch FROM {$pcbBatchTable} WHERE id=$batch_id");
    $batchRow = $batchRes->fetch_assoc();
    $nama_batch = $batchRow['nama_batch'];
    preg_match('/Batch (\d+)/', $nama_batch, $matches);
    $batch_num = isset($matches[1]) ? $matches[1] : '';

    $dateInput = isset($_POST['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_POST['date'])
        ? (string) $_POST['date']
        : date('Y-m-d');
    $printedRowIds = [];
    if ($isEvChargerPrint) {
        $evTypeName = isset($_POST['ev_type_name']) ? $koneksi->real_escape_string($_POST['ev_type_name']) : '';
        $date = date('d-m-y', strtotime($dateInput));
        $customText = trim(preg_replace('/\s+/', ' ', $evTypeName . ' ' . $date));

        $evStart = trim((string) ($_POST['ev_start_number'] ?? ''));
        $evEnd = trim((string) ($_POST['ev_end_number'] ?? ''));

        // Load all numbers for this batch in order
        $res = $koneksi->query("SELECT id, nomor, is_printed FROM ev_charger_nomor_barcode WHERE batch_id=$batch_id ORDER BY id ASC");
        $allBatchRows = [];
        $unprintedRows = [];
        while ($r = $res->fetch_assoc()) {
            $r['nomor'] = trim((string) $r['nomor']);
            if ($r['nomor'] === '') continue;
            $allBatchRows[] = $r;
            if ((int)$r['is_printed'] === 0) {
                $unprintedRows[] = $r;
            }
        }

        if ($evStart === '' && !empty($unprintedRows)) {
            $evStart = $unprintedRows[0]['nomor'];
        }
        if ($evEnd === '' && !empty($unprintedRows)) {
            $evEnd = end($unprintedRows)['nomor'];
        }

        $startIndex = -1;
        $endIndex = -1;
        foreach ($allBatchRows as $idx => $row) {
            if ($row['nomor'] === $evStart && $startIndex === -1) {
                $startIndex = $idx;
            }
            if ($row['nomor'] === $evEnd) {
                $endIndex = $idx;
            }
        }

        $printError = null;
        if (empty($unprintedRows)) {
            $printError = "Batch EV Charger ini sudah di-record ke database seluruhnya dan tidak dapat di-print ulang oleh user biasa. Hanya Admin yang dapat mencetak ulang.";
        } elseif ($startIndex === -1 || $endIndex === -1) {
            $printError = "Nomor awal atau nomor akhir tidak ditemukan dalam batch ini.";
        } elseif ($startIndex > $endIndex) {
            $printError = "Nomor akhir harus lebih besar atau sama dengan nomor awal.";
        } else {
            $selectedRows = array_slice($allBatchRows, $startIndex, ($endIndex - $startIndex + 1));
            $alreadyPrinted = [];
            foreach ($selectedRows as $row) {
                if ((int)$row['is_printed'] === 1) {
                    $alreadyPrinted[] = $row['nomor'];
                }
            }
            if (!empty($alreadyPrinted)) {
                $printError = "Nomor " . $alreadyPrinted[0] . " sudah pernah di-print dan di-record ke database sehingga tidak dapat di-print ulang oleh user biasa (hanya Admin).";
            }
        }

        if ($printError) {
            echo "<script>alert(" . json_encode($printError) . "); window.history.back();</script>";
            exit;
        }

        $numbers = array_column($selectedRows, 'nomor');
        $printedRowIds = array_column($selectedRows, 'id');
    } else {
        $checkPcbPrinted = $koneksi->query("SELECT COUNT(*) AS cnt FROM log_print WHERE batch_id=$batch_id");
        $pcbPrintedRow = $checkPcbPrinted ? $checkPcbPrinted->fetch_assoc() : ['cnt' => 0];
        if ((int) ($pcbPrintedRow['cnt'] ?? 0) > 0) {
            $redirectUrl = "userview.php?menu=" . urlencode($menu) . "&wo=" . urlencode((string) ($_POST['wo'] ?? '')) . "&batch_id=" . (int) $batch_id;
            echo "<script>alert('Batch ini sudah di-record ke database dan tidak dapat di-print ulang oleh user biasa. Hanya Admin yang dapat mencetak ulang.'); window.location.href = " . json_encode($redirectUrl) . ";</script>";
            exit;
        }

        $type_meter = isset($_POST['type_meter']) ? $koneksi->real_escape_string($_POST['type_meter']) : '';
        $date = date('d-m-Y', strtotime($dateInput));
        $customText = $type_meter . ' ' . $date . ' Batch ' . $batch_num;

        $res = $koneksi->query("SELECT nomor FROM nomor_barcode WHERE batch_id=$batch_id ORDER BY id ASC");
        $numbers = [];
        while ($r = $res->fetch_assoc()) {
            $cleanNum = trim((string) $r['nomor']);
            if ($cleanNum !== '') {
                $numbers[] = $cleanNum;
            }
        }
    }

    if (!empty($numbers)) {
        $chunks = array_chunk($numbers, 9);
        $totalChunkCount = count($chunks);

        $printedNumbers = $numbers;

        if ($recordBatch && !empty($printedNumbers)) {
            $startPrinted = $koneksi->real_escape_string($printedNumbers[0]);
            $endPrinted = $koneksi->real_escape_string($printedNumbers[count($printedNumbers) - 1]);
            $username = isset($_SESSION['username']) ? $koneksi->real_escape_string($_SESSION['username']) : 'system';
            if ($isEvChargerPrint) {
                $safeWo = $koneksi->real_escape_string($wo);
                $evManualWo = trim((string) ($_POST['ev_manual_wo'] ?? ''));
                $safeManualWoSql = $evManualWo !== '' ? ("'" . $koneksi->real_escape_string($evManualWo) . "'") : "NULL";
                $sql = "INSERT INTO ev_charger_log_print (start_number, end_number, batch_id, nama_batch, wo, manual_wo, printed_at, username)
                        VALUES ('$startPrinted','$endPrinted','$batch_id','$nama_batch','$safeWo',$safeManualWoSql,NOW(),'$username')";
                $koneksi->query($sql);

                if (!empty($printedRowIds)) {
                    $inIds = implode(',', array_map('intval', $printedRowIds));
                    $koneksi->query("UPDATE ev_charger_nomor_barcode SET is_printed=1, printed_at=NOW(), printed_by='$username' WHERE id IN ($inIds)");
                }
            } else {
                $sql = "INSERT INTO log_print (start_number, end_number, batch_id, nama_batch, printed_at, username)
                        VALUES ('$startPrinted','$endPrinted','$batch_id','$nama_batch',NOW(),'$username')";
                $koneksi->query($sql);
            }
        }
        require_once __DIR__ . '/print_template_helper.php';
        $customTplType = $isEvChargerPrint ? 'ev_charger' : 'pcb';
        $customTpl = loadCustomPrintTemplate($customTplType);
        ob_start();
        if ($customTpl !== null):
            $tplItems = [];
            foreach ($numbers as $tplNum) {
                $tplItems[] = [
                    'barcode' => $tplNum,
                    'nomor' => $tplNum,
                    'batch' => 'Batch ' . $batch_num,
                    'custom_text' => $customText
                ];
            }
            $tplHtml = buildCustomTemplatePrintHtml($customTpl, $tplItems, 'Cetak Barcode', '');
            $tplHtmlJs = str_replace('</', '<\\/', json_encode($tplHtml, JSON_UNESCAPED_UNICODE));
?>
<script>
(function () {
  var w = window.open('', '_blank');
  if (w) {
    w.document.open();
    w.document.write(<?= $tplHtmlJs ?>);
    w.document.close();
  }
})();
</script>
<?php
        else:
?>
<script>
var w = window.open('', '_blank');
w.document.write('<html><head><title>Cetak Barcode</title>');
w.document.write('<style>');
w.document.write(`
  @page {
    size: 79.95mm 34.03mm;
    margin: 0;
  }
  body {
    margin: 0;
    padding: 0;
  }
  .page {
    width: 79.95mm;
    height: 34.03mm;
    max-height: 34.03mm;
    margin-top: 0;
    overflow: hidden;
    box-sizing: border-box;
    page-break-inside: avoid;
    break-inside: avoid;
    page-break-after: always;
    break-after: page;
    position: relative;
  }
  .page:last-child {
    page-break-after: auto;
    break-after: auto;
  }
  .page table {
    width: 100%;
    height: 100%;
    table-layout: fixed;
    border-collapse: separate;
    border-spacing: 0 0.5mm;
    margin-top: 0;
    position: relative;
    top: -2.35mm;
  }
  .label {
    text-align: center;
    vertical-align: top;
    font-size: 8pt;
    height: 100%;
    padding-top: 0.2mm;
    transform: translateY(1.2mm);
  }
  .page table tr:first-child .label {
    transform: translateY(1.9mm);
  }
  .page table tr td.label:nth-child(2),
  .page table tr td.label:nth-child(3) {
    transform: translate(-0.2mm, 1.2mm);
  }
  .page table tr:first-child td.label:nth-child(2),
  .page table tr:first-child td.label:nth-child(3) {
    transform: translate(-0.2mm, 1.9mm);
  }
  .label svg {
    width: 23.27mm;
    height: 5.96mm;
    margin-bottom: 0px;
    shape-rendering: crispEdges;
    overflow: visible;
  }
	  .pcb-code-text {
	    width: 100%;
	    height: 9px;
    margin-top: calc(-3.4px - 0.2mm);
    font-family: Calibri, Arial, sans-serif;
    font-size: 6pt;
    font-weight: 400;
	    letter-spacing: 0.01em;
	    display: block;
	  }
	  .ev-pcb-code-line {
	    display: flex;
	    align-items: flex-end;
	    justify-content: space-between;
	    width: 100%;
	    height: 9px;
	    margin-top: calc(-3.4px - 0.2mm);
	    gap: 1mm;
	  }
		  .ev-pcb-code-text {
		    flex: 1 1 auto;
		    min-width: 0;
		    height: 100%;
		    font-family: Calibri, Arial, sans-serif;
		    font-size: 5.6pt;
		    font-weight: 480;
		    letter-spacing: 0.01em;
		    display: block;
		    transform: translateX(1.7mm);
		  }
		  .ev-pcb-batch-text {
		    flex: 0 0 6mm;
		    height: 100%;
		    font-family: Calibri, Arial, sans-serif;
		    font-size: 5.1pt;
		    font-weight: 480;
		    letter-spacing: 0;
		    display: block;
		    transform: translateX(-2.1mm);
		  }
	  .pcb-custom-text {
	    width: 100%;
	    height: 7px;
	    margin-top: -0.4px;
	    font-family: Calibri, Arial, sans-serif;
	    font-size: 7px;
	    font-weight: 1000;
	    letter-spacing: 0.01em;
	    display: block;
	  }
		  .ev-pcb-custom-text {
		    width: 100%;
		    height: 6.5px;
		    margin-top: -0.4px;
		    font-family: Calibri, Arial, sans-serif;
		    font-size: 6.9px;
		    font-weight: 1000;
		    letter-spacing: 0;
		    display: block;
		  }
	  .pcb-code-text svg,
	  .ev-pcb-code-text svg,
	  .ev-pcb-batch-text svg,
	  .pcb-custom-text svg,
	  .ev-pcb-custom-text svg {
	    width: 100%;
	    height: 100%;
	    display: block;
	    overflow: visible;
	  }
  .page-number {
    position: absolute;
    left: 81.22mm;
    top: 2.8cm;
					    font-family: Arial, sans-serif;
    font-size: 8pt;
    color: #333;
    white-space: nowrap;
  }
  .arrow {
    color: #0b1f3a;
    font-weight: bold;
  }
  @media print {
    .page-number {
      display: none;
    }
  }
  td:empty {
    height: 1.133cm;
  }
`);
w.document.write('</style></head><body onload="window.print();">');

<?php foreach ($chunks as $pageIndex => $chunk): ?>
  w.document.write('<div class="page"><table>');
  <?php for ($row = 0; $row < 3; $row++): ?>
    w.document.write('<tr>');
    <?php for ($col = 0; $col < 3; $col++): ?>
      <?php $idx = $row * 3 + $col; ?>
      <?php if (isset($chunk[$idx])): $num = $chunk[$idx]; $id = "code{$pageIndex}_{$idx}"; ?>
        w.document.write('<td class="label">');
        w.document.write('<svg id="<?= $id ?>"></svg>');
	        w.document.write('<?= addslashes($isEvChargerPrint ? buildEvPcbCodeLine($num, 'Batch ' . $batch_num) : buildHdTextPlaceholder('pcb-code-text', $num, 'center')) ?>');
	        w.document.write('<?= addslashes(buildHdTextPlaceholder($isEvChargerPrint ? 'ev-pcb-custom-text' : 'pcb-custom-text', $customText, 'center', $isEvChargerPrint ? null : '0.90')) ?>');
        w.document.write('</td>');
      <?php else: ?>
        w.document.write('<td></td>');
      <?php endif; ?>
    <?php endfor; ?>
    w.document.write('</tr>');
  <?php endfor; ?>
  w.document.write('</table>');
  w.document.write('<div class="page-number"><span class="arrow">&larr;</span> Page ke <?= $pageIndex + 1 ?></div>');
  w.document.write('</div>');
<?php endforeach; ?>

w.document.write('<script src="JS2/JsBarcode.all.min.js"><\/script>');
w.document.write('<script src="JS2/text-hd-offline.js?v=<?= file_exists(__DIR__ . '/JS2/text-hd-offline.js') ? filemtime(__DIR__ . '/JS2/text-hd-offline.js') : time() ?>"><\/script>');
w.document.write('<script>');
<?php
        foreach ($chunks as $pageIndex => $chunk) {
            foreach ($chunk as $i => $num) {
                $id = "code{$pageIndex}_{$i}";
                $safeJsNum = json_encode((string) $num, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                echo "w.document.write(" . json_encode("try{JsBarcode(\"#{$id}\",{$safeJsNum},{format:\"CODE128\",displayValue:false,fontSize:11,height:54.5,width:3,margin:0});}catch(e){}", JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ");\n";
            }
        }
?>
w.document.write('Array.prototype.forEach.call(document.querySelectorAll("svg[id^=code]"), function(svg) { var vb = (svg.getAttribute("viewBox") || "").trim().split(/\\s+/); var vbW = parseFloat(vb[2]), vbH = parseFloat(vb[3]); if (isFinite(vbW) && vbW > 0 && isFinite(vbH) && vbH > 0) { var beforeMm = Math.min(6.96, 23.27 * (vbH / vbW)); var targetMm = Math.max(2.0, beforeMm - 1.0); var newH = targetMm * vbW / 23.27; var sy = newH / vbH; Array.prototype.forEach.call(svg.querySelectorAll("rect"), function(r) { var rh = parseFloat(r.getAttribute("height")); if (isFinite(rh)) r.setAttribute("height", (rh * sy).toFixed(3)); }); svg.setAttribute("height", newH.toFixed(3) + "px"); svg.setAttribute("viewBox", "0 0 " + vbW + " " + newH.toFixed(3)); } svg.setAttribute("shape-rendering", "crispEdges"); svg.setAttribute("vector-effect", "non-scaling-stroke"); });');
w.document.write('if (window.OfflineTextRenderer && typeof window.OfflineTextRenderer.renderAll === "function") { window.OfflineTextRenderer.renderAll(document, ".hd-text[data-text]"); } else if (window.opener && window.opener.OfflineTextRenderer && typeof window.opener.OfflineTextRenderer.renderAll === "function") { window.opener.OfflineTextRenderer.renderAll(document, ".hd-text[data-text]"); }');
w.document.write('<\/script>');
w.document.write('</body></html>');
w.document.close();
</script>
<?php
        endif;
        $printScript = ob_get_clean();
    }

}

if (isset($_POST['print_nameplate'])) {
    $batchIdNameplatePrint = (int) $_POST['batch_id_np'];
    $recordNameplate = isset($_POST['record_nameplate']) && $_POST['record_nameplate'] === '1';
    $productionDateInput = isset($_POST['prod_date_np']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_POST['prod_date_np'])
        ? $_POST['prod_date_np']
        : date('Y-m-d');
    $productionLabel = date('m-y', strtotime($productionDateInput));
    $productionYear2 = date('y', strtotime($productionDateInput));
    $batchMetaRes = $koneksi->query("SELECT nama_batch, wo FROM nameplate_batch WHERE id=$batchIdNameplatePrint LIMIT 1");
    $batchMeta = $batchMetaRes ? $batchMetaRes->fetch_assoc() : null;
    $nameplateBatchName = $batchMeta ? $batchMeta['nama_batch'] : ('Batch ID ' . $batchIdNameplatePrint);
    $nameplateBatchWo = $batchMeta ? $batchMeta['wo'] : '';
    if ($nameplateBatchWo !== '') {
        $selectedWONameplate = $nameplateBatchWo;
    }
    if ($batchIdNameplatePrint > 0) {
        $selectedBatchIdNameplate = $batchIdNameplatePrint;
    }

    $checkNpAlready = $koneksi->query("SELECT COUNT(*) AS cnt FROM nameplate_log_print WHERE batch_id=$batchIdNameplatePrint");
    $npAlreadyRow = $checkNpAlready ? $checkNpAlready->fetch_assoc() : ['cnt' => 0];
    if ((int) ($npAlreadyRow['cnt'] ?? 0) > 0) {
        $redirectNpUrl = "userview.php?menu=nameplate&wo_np=" . urlencode($nameplateBatchWo) . "&batch_id_np=" . (int) $batchIdNameplatePrint . "&prod_date_np=" . urlencode($productionDateInput);
        echo "<script>alert('Batch nameplate ini sudah di-record ke database dan tidak dapat di-print ulang oleh user biasa. Hanya Admin yang dapat mencetak ulang.'); window.location.href = " . json_encode($redirectNpUrl) . ";</script>";
        exit;
    }

    $nameplateRowsRes = $koneksi->query("SELECT nomor FROM nameplate_nomor_barcode WHERE batch_id=$batchIdNameplatePrint ORDER BY id ASC");
    $nameplateNumbersToPrint = [];
    while ($nameplateRowsRes && $nameplateRow = $nameplateRowsRes->fetch_assoc()) {
        $rawNumber = normalizeNameplateNumber($nameplateRow['nomor']);
        if ($rawNumber !== '') {
            $nameplateNumbersToPrint[] = $rawNumber;
        }
    }

    if ($recordNameplate && !empty($nameplateNumbersToPrint)) {
        $startNp = $koneksi->real_escape_string($nameplateNumbersToPrint[0]);
        $endNp = $koneksi->real_escape_string($nameplateNumbersToPrint[count($nameplateNumbersToPrint) - 1]);
        $safeNameplateBatch = $koneksi->real_escape_string($nameplateBatchName);
        $safeNameplateWo = $koneksi->real_escape_string($nameplateBatchWo);
        $username = isset($_SESSION['username']) ? $koneksi->real_escape_string($_SESSION['username']) : 'system';
        $sqlNp = "INSERT IGNORE INTO nameplate_log_print (start_number, end_number, batch_id, nama_batch, wo, printed_at, username)
                  VALUES ('$startNp','$endNp','$batchIdNameplatePrint','$safeNameplateBatch','$safeNameplateWo',NOW(),'$username')";
        $koneksi->query($sqlNp);
    }

    if (!empty($nameplateNumbersToPrint)) {
        require_once __DIR__ . '/print_template_helper.php';
        $customNpTpl = loadCustomPrintTemplate('nameplate');
        $nameplatePages = array_chunk($nameplateNumbersToPrint, 2);
        ob_start();
        if ($customNpTpl !== null):
            $tplNpItems = [];
            foreach ($nameplateNumbersToPrint as $rawNumber) {
                $serialPlain = trim(strip_tags(str_replace('</span><span>', ' ', buildNameplateSerialSpans($rawNumber))));
                $qrPayload = 'PLN021900005020' . $productionYear2 . $rawNumber;
                $tplNpItems[] = [
                    'prod_line' => 'Produksi : ' . $productionLabel,
                    'barcode' => $rawNumber,
                    'serial' => $serialPlain,
                    'qr_label' => 'Garansi 5 Tahun',
                    'qr' => $qrPayload
                ];
            }
            $tplNpHtml = buildCustomTemplatePrintHtml($customNpTpl, $tplNpItems, 'Print Nameplate Barcode', $assetBaseUrl);
            $tplNpHtmlJs = str_replace('</', '<\\/', json_encode($tplNpHtml, JSON_UNESCAPED_UNICODE));
?>
<script>
(function () {
  var npWin = window.open('', '_blank');
  if (npWin) {
    npWin.document.open();
    npWin.document.write(<?= $tplNpHtmlJs ?>);
    npWin.document.close();
  }
})();
</script>
<?php
        else:
?>
<script>
var npWin = window.open('', '_blank');
var npAssetBase = <?= json_encode($assetBaseUrl) ?>;
npWin.document.write('<html><head><title>Print Nameplate Barcode</title>');
npWin.document.write('<base href="' + npAssetBase + '">');
npWin.document.write('<style>');
		npWin.document.write(`
				  @page {
				    size: 97.97mm 16.02mm;
			    margin: 0 !important;
			  }
	  * {
	    box-sizing: border-box;
	    -webkit-print-color-adjust: exact;
	    print-color-adjust: exact;
	  }
		  html, body {
		    margin: 0;
		    padding: 0;
		  }
	  body {
						      font-family: Arial, sans-serif;
	    color: #000;
	    background: #55657c;
	    display: block;
	  }
			  .print-page {
			    width: 97.97mm;
			    height: 16.02mm;
			    margin: 0;
		    padding: 0;
		    overflow: hidden;
		    position: relative;
		  }
		  .print-page + .print-page {
		    margin-top: 0;
		  }
		  .page-cut {
		    display: none;
		    width: 0;
		    height: 0;
		    margin: 0;
		    padding: 0;
		  }
		  .page-number {
		    position: absolute;
		    left: calc(100% + 6px);
		    top: 50%;
		    transform: translateY(-50%);
				      font-family: Arial, sans-serif;
		    font-size: 8pt;
		    color: #333;
		    white-space: nowrap;
		    z-index: 5;
		  }
		  .page-number .arrow {
		    color: #0b1f3a;
		    font-weight: bold;
		  }
			  .sheet {
			    width: 97.97mm;
			    margin: 0;
		    padding: 0 2mm;
		    box-sizing: border-box;
		    display: block;
			    height: 16.02mm;
			    min-height: 16.02mm;
		    background: #fff;
		    overflow: hidden;
		    white-space: nowrap;
		    font-size: 0;
		  }
		  .sheet + .sheet {
		    margin-top: 0;
		  }
				  .sticker {
				    display: inline-block;
				    vertical-align: top;
				    width: 45.05mm;
				    height: 13.01mm;
			    border: 0;
			    padding: 0.3mm 0.6mm 0;
			    overflow: hidden;
			    font-size: 12px;
		  }
		  .sheet .sticker:first-child {
		    transform: translate(0mm, 0.3mm);
		  }
		  .sheet .sticker + .sticker {
		    margin-left: 4mm;
		    transform: translate(1mm, 0.3mm);
		  }
				  .sticker-layout {
				    width: 100%;
				    height: 100%;
				    display: table;
				    table-layout: fixed;
				    border-collapse: collapse;
				    transform: translateY(-0.8mm);
			  }
				  .barcode-wrap {
				    display: table-cell;
				    vertical-align: top;
			    min-width: 0;
			    width: 100%;
          transform: translate(1mm, -0.3mm);
			  }
				  .prod-line {
				    width: 100%;
				    height: 2.5mm;
				    font-size: 5.5pt;
				    font-family: "Century Gothic", Arial, sans-serif;
			    font-weight: 420;
			    letter-spacing: 0.01em;
			    line-height: 1;
			    margin: 0 0 0.8mm 0;
			    white-space: nowrap;
				    transform: translate(-0.28mm, 2.2mm);
		  }
			  .prod-line svg,
			  .qr-label svg {
			    display: block;
			    width: 100%;
			    height: 100%;
			    overflow: visible;
			  }
				  .barcode-wrap > svg {
				    width: 30.66mm;
				    max-width: 30.66mm;
				    height: 5.26mm;
				    display: block;
				    margin: 1.4mm 0 0 0;
				    shape-rendering: crispEdges;
				    overflow: visible;
			  }
					  .serial {
					    margin-top: 1.1mm;
					    font-size: 9.4pt;
					    width: 30.66mm;
					    max-width: 30.66mm;
					    display: flex;
				    justify-content: center;
				    gap: 1.1mm;
				    align-items: baseline;
						    font-family: "Century Gothic", Arial, sans-serif;
					    font-weight: 600;
				    letter-spacing: 0;
				    line-height: 1;
				    transform: translateY(-0.9mm);
				  }
		  .serial span {
		    white-space: nowrap;
		  }
					  .qr-wrap {
					    display: table-cell;
					    vertical-align: top;
					    width: 12.64mm;
					    text-align: right;
					    transform: translateX(-2.5mm);
				  }
						  .qr-label {
						    display: block;
						    position: static;
						    width: 13.51mm;
						    height: 6.8mm;
					    font-size: 18.3pt;
					    font-family: Calibri, Arial, sans-serif;
				    font-weight: 440;
				    letter-spacing: 0.01em;
				    line-height: 1;
				    white-space: nowrap;
				    text-align: right;
				    pointer-events: none;
				    margin: 0 0 0.4mm auto;
						    transform: translate(-0.9mm, -0.4mm);
				  }
							  .qr {
							    width: 8.51mm;
							    height: 8.51mm;
					    display: flex;
				    align-items: center;
				    justify-content: center;
				    background: #fff;
					    padding: 0.1mm;
						    overflow: hidden;
						    margin-top: 0;
						    margin-left: auto;
						    transform: translateY(-3.2mm);
						  }
					  .qr svg {
					    width: 100%;
				    height: 100%;
				    display: block;
				    background: #fff;
				  }
	  .page-break {
	    display: none;
	  }
		  @media screen {
		    html {
		      background: #55657c;
		    }
		    body {
		      display: block;
		      width: fit-content;
			      min-width: calc(97.97mm + 96px);
		      padding: 8px 72px 8px 8px;
		    }
		    .print-page + .print-page {
		      margin-top: 6px;
		    }
		    .page-cut {
		      display: none !important;
		    }
		    .print-page {
		      overflow: visible;
		    }
		    .sheet {
		      box-shadow: 0 8px 18px rgba(0, 0, 0, 0.2);
		    }
		  }
		  @media print {
		    html,
		    body {
		      width: 97.97mm !important;
		      min-width: 97.97mm !important;
		      max-width: 97.97mm !important;
		      background: #fff;
		    }
		    body {
		      display: block !important;
		      padding: 0 !important;
		      line-height: 1 !important;
		    }
		    .print-page {
		      width: 97.97mm !important;
		      height: 16.02mm !important;
		      margin: 0 !important;
		      break-inside: avoid;
		      page-break-inside: avoid;
		    }
		    .page-cut {
		      display: block !important;
		      width: 0 !important;
		      height: 0 !important;
		      margin: 0 !important;
		      padding: 0 !important;
		      break-before: page;
		      page-break-before: always;
		    }
		    .sheet {
		      height: 16.02mm;
		      min-height: 16.02mm;
		      margin: 0 !important;
		      box-shadow: none;
		      break-after: auto;
		      page-break-after: auto;
		    }
		    .sticker {
		      height: 13mm;
		    }
		    .print-page + .print-page {
		      margin-top: 0 !important;
		    }
		    .page-number {
		      display: none !important;
		    }
		  }
	`);
npWin.document.write('</style></head><body onload="setTimeout(function(){window.print();}, 300);">');
<?php foreach ($nameplatePages as $pageIndex => $pageNumbers): ?>
npWin.document.write('<div class="print-page"><div class="sheet">');
<?php
for ($idx = 0; $idx < 2; $idx++):
    if (isset($pageNumbers[$idx])):
        $rawNumber = $pageNumbers[$idx];
        $serialHtml = buildNameplateSerialSpans($rawNumber);
        $qrPayload = 'PLN021900005020' . $productionYear2 . $rawNumber;
        $svgId = "np_barcode_{$pageIndex}_{$idx}";
        $stickerHtml =
            '<div class="sticker">' .
                '<div class="sticker-layout">' .
                    '<div class="barcode-wrap">' .
                        buildHdTextPlaceholder('prod-line', 'Produksi : ' . $productionLabel) .
                        '<svg id="' . $svgId . '" data-barcode-value="' . htmlspecialchars($rawNumber, ENT_QUOTES, 'UTF-8') . '"></svg>' .
                        '<div class="serial">' . $serialHtml . '</div>' .
                    '</div>' .
                    '<div class="qr-wrap">' . buildHdTextPlaceholder('qr-label', 'Garansi 5 Tahun', 'right') . '<div class="qr"><svg class="np-qr" data-qr="' . htmlspecialchars($qrPayload, ENT_QUOTES) . '" aria-label="QR"></svg></div></div>' .
                '</div>' .
            '</div>';
    else:
        $stickerHtml = '<div class="sticker"></div>';
    endif;
?>
			npWin.document.write('<?= addslashes($stickerHtml) ?>');
			<?php endfor; ?>
			npWin.document.write('</div><div class="page-number"><span class="arrow">&larr;</span> Page ke <?= $pageIndex + 1 ?></div></div>');
			<?php if ($pageIndex < count($nameplatePages) - 1): ?>
			npWin.document.write('<div class="page-cut"></div>');
			<?php endif; ?>
			<?php endforeach; ?>
npWin.document.write('<script src="' + npAssetBase + 'JS2/JsBarcode.all.min.js"><\/script>');
npWin.document.write('<script src="' + npAssetBase + 'JS2/qrcode-generator.min.js"><\/script>');
npWin.document.write('<script src="' + npAssetBase + 'JS2/qrcode-offline.js"><\/script>');
npWin.document.write('<script src="' + npAssetBase + 'JS2/text-hd-offline.js"><\/script>');
npWin.document.write('<script>');
npWin.document.write('(function(){');
npWin.document.write('var barcodeLib = window.JsBarcode || (window.opener && window.opener.JsBarcode);');
<?php foreach ($nameplatePages as $pageIndex => $pageNumbers): ?>
<?php foreach ($pageNumbers as $idx => $rawNumber): $safeNpJs = json_encode((string) $rawNumber, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>
npWin.document.write(<?= json_encode("if (barcodeLib) { try { barcodeLib(\"#np_barcode_{$pageIndex}_{$idx}\",{$safeNpJs},{format:\"CODE128\",displayValue:false,height:26,width:1.8,margin:0}); } catch(e) {} }", JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
<?php endforeach; ?>
<?php endforeach; ?>
		npWin.document.write('Array.prototype.forEach.call(document.querySelectorAll(\"svg[id^=\\\"np_barcode_\\\"]\"), function(svg) { svg.setAttribute(\"shape-rendering\", \"crispEdges\"); svg.setAttribute(\"vector-effect\", \"non-scaling-stroke\"); });');
		npWin.document.write('if (window.OfflineTextRenderer && typeof window.OfflineTextRenderer.renderAll === "function") { window.OfflineTextRenderer.renderAll(document, ".hd-text[data-text]"); } else if (window.opener && window.opener.OfflineTextRenderer && typeof window.opener.OfflineTextRenderer.renderAll === "function") { window.opener.OfflineTextRenderer.renderAll(document, ".hd-text[data-text]"); }');
		npWin.document.write('if (window.QRCodeRuntime && typeof window.QRCodeRuntime.renderAll === "function") { window.QRCodeRuntime.renderAll(document, ".np-qr[data-qr]"); } else if (window.opener && window.opener.QRCodeRuntime && typeof window.opener.QRCodeRuntime.renderAll === "function") { window.opener.QRCodeRuntime.renderAll(document, ".np-qr[data-qr]"); }');
npWin.document.write('})();');
npWin.document.write('<\/script>');
npWin.document.write('</body></html>');
npWin.document.close();
</script>
<?php
        endif;
        $nameplatePrintScript = ob_get_clean();
    }
}

// ====== DATA PREVIEW BATCH ======
$selectedBatchId = isset($_REQUEST['batch_id']) && $_REQUEST['batch_id'] !== '' ? (int) $_REQUEST['batch_id'] : null;
$awal9 = $akhir9 = [];
$woBatch = '';
$pcbBatchLabel = 'Batch';
$pcbTotalPages = 0;
$start = '';
$end = '';
$isPrinted = false;
$isFullyPrinted = false;
$allNumbers = [];
$unprintedNumbers = [];
$printedNumbers = [];
$totalBatchCount = 0;
$printedCount = 0;
$unprintedCount = 0;
$defaultEvStart = '';
$defaultEvEnd = '';
$defaultEvQty = 0;
$pcbPrintLogTable = $isEvChargerMenu ? 'ev_charger_log_print' : 'log_print';

if ($selectedBatchId) {
    $batchMetaPcbRes = $koneksi->query("SELECT nama_batch FROM {$pcbBatchTable} WHERE id=$selectedBatchId LIMIT 1");
    $batchMetaPcb = $batchMetaPcbRes ? $batchMetaPcbRes->fetch_assoc() : null;
    if ($batchMetaPcb && preg_match('/Batch (\d+)/', (string) $batchMetaPcb['nama_batch'], $pcbBatchMatches)) {
        $pcbBatchLabel = 'Batch ' . $pcbBatchMatches[1];
    }

    if ($isEvChargerMenu) {
        $res = $koneksi->query("SELECT id, nomor, wo, is_printed, printed_at, printed_by FROM ev_charger_nomor_barcode WHERE batch_id=$selectedBatchId ORDER BY id ASC");
        while ($r = $res->fetch_assoc()) {
            $num = $r['nomor'];
            $woBatch = $r['wo'];
            $allNumbers[] = $num;
            if ((int) $r['is_printed'] === 1) {
                $printedNumbers[] = $num;
            } else {
                $unprintedNumbers[] = $num;
            }
        }

        $totalBatchCount = count($allNumbers);
        $printedCount = count($printedNumbers);
        $unprintedCount = count($unprintedNumbers);
        $isFullyPrinted = ($totalBatchCount > 0 && $unprintedCount === 0);
        $isPrinted = $isFullyPrinted;

        // Preview numbers: use unprinted numbers if available, else all numbers
        $previewSource = !empty($unprintedNumbers) ? $unprintedNumbers : $allNumbers;
        if (!empty($previewSource)) {
            $awal9 = array_slice($previewSource, 0, 9);
            $akhir9 = array_slice($previewSource, -9);
            $start = $previewSource[0];
            $end = end($previewSource);
        }
        $pcbTotalPages = (int) ceil($unprintedCount / 9);

        $defaultEvStart = !empty($unprintedNumbers) ? $unprintedNumbers[0] : (!empty($allNumbers) ? $allNumbers[0] : '');
        $defaultEvEnd = !empty($unprintedNumbers) ? end($unprintedNumbers) : (!empty($allNumbers) ? end($allNumbers) : '');
        $defaultEvQty = $unprintedCount;
    } else {
        $res = $koneksi->query("SELECT nomor, wo FROM {$pcbNumberTable} WHERE batch_id=$selectedBatchId ORDER BY id ASC");
        $numbers = [];
        while ($r = $res->fetch_assoc()) {
            $numbers[] = $r['nomor'];
            $woBatch = $r['wo'];
        }
        if (count($numbers) > 0) {
            $pcbTotalPages = (int) ceil(count($numbers) / 9);
            $awal9 = array_slice($numbers, 0, 9);
            $akhir9 = array_slice($numbers, -9);
            $start = $numbers[0];
            $end = end($numbers);
        }

        $checkPrint = $koneksi->query("SELECT COUNT(*) as cnt FROM {$pcbPrintLogTable} WHERE batch_id=$selectedBatchId");
        $printRow = $checkPrint->fetch_assoc();
        if ($printRow['cnt'] > 0) {
            $isPrinted = true;
        }
    }
}

$nameplateNumbers = [];
$nameplatePreviewNumbers = [];
$isNameplateRecorded = false;
$nameplateYear2 = date('y', strtotime($productionDateNameplate));
$nameplateProductionLabel = date('m-y', strtotime($productionDateNameplate));
if ($selectedBatchIdNameplate) {
    $checkNpRecorded = $koneksi->query("SELECT COUNT(*) AS cnt FROM nameplate_log_print WHERE batch_id=$selectedBatchIdNameplate");
    $npRecordedRow = $checkNpRecorded ? $checkNpRecorded->fetch_assoc() : ['cnt' => 0];
    if ((int) $npRecordedRow['cnt'] > 0) {
        $isNameplateRecorded = true;
    }

    $nameplateRes = $koneksi->query("SELECT nomor FROM nameplate_nomor_barcode WHERE batch_id=$selectedBatchIdNameplate ORDER BY id ASC");
    while ($nameplateRes && $npRow = $nameplateRes->fetch_assoc()) {
        $rawNumber = normalizeNameplateNumber($npRow['nomor']);
        if ($rawNumber !== '') {
            $nameplateNumbers[] = $rawNumber;
        }
    }
    if (!empty($nameplateNumbers)) {
        $nameplatePreviewNumbers = array_merge(
            array_slice($nameplateNumbers, 0, 2),
            array_slice($nameplateNumbers, -2)
        );
    }
}

// ====== RECORD PRINT DATA UNTUK USER ======
$recordType = isset($_GET['record_type']) ? $_GET['record_type'] : 'pcb';
if (!in_array($recordType, ['pcb', 'nameplate', 'ev_charger', 'ev_charger_sn'], true)) {
    $recordType = 'pcb';
}

$activeRecordRows = [];
$activeRecordLabel = 'PCB';

if ($menu === 'record') {
    $pcbRecordRows = [];
    $nameplateRecordRows = [];
    $evChargerRecordRows = [];
    $evSnRecordRows = [];
    $machineIdRecordRows = [];

    $pcbRecordRes = $koneksi->query("SELECT batch_id, nama_batch, printed_at, start_number, end_number, username FROM log_print ORDER BY printed_at DESC LIMIT 200");
    while ($pcbRecordRes && $recordRow = $pcbRecordRes->fetch_assoc()) {
        $pcbRecordRows[] = $recordRow;
    }

    $nameplateRecordRes = $koneksi->query("SELECT batch_id, nama_batch, printed_at, start_number, end_number, username FROM nameplate_log_print ORDER BY printed_at DESC LIMIT 200");
    while ($nameplateRecordRes && $recordRowNp = $nameplateRecordRes->fetch_assoc()) {
        $nameplateRecordRows[] = $recordRowNp;
    }

    $evChargerRecordRes = $koneksi->query("SELECT id, batch_id, wo, nama_batch, manual_wo, printed_at, start_number, end_number, username FROM ev_charger_log_print ORDER BY printed_at DESC, id DESC LIMIT 200");
    while ($evChargerRecordRes && $recordRowEv = $evChargerRecordRes->fetch_assoc()) {
        $evChargerRecordRows[] = $recordRowEv;
    }

    $evSnRecordRes = $koneksi->query("SELECT total_printed, start_sn, end_sn, prod_date, printed_at, username FROM ev_charger_sn_log_print ORDER BY printed_at DESC LIMIT 200");
    while ($evSnRecordRes && $recordRowSn = $evSnRecordRes->fetch_assoc()) {
        $evSnRecordRows[] = [
            'nama_batch' => "SN EV ({$recordRowSn['total_printed']} pcs - {$recordRowSn['prod_date']})",
            'printed_at' => $recordRowSn['printed_at'],
            'start_number' => $recordRowSn['start_sn'],
            'end_number' => $recordRowSn['end_sn'],
            'quantity' => isset($recordRowSn['total_printed']) ? (string) $recordRowSn['total_printed'] : null,
            'username' => $recordRowSn['username']
        ];
    }

    $machineIdRecordRes = $koneksi->query("SELECT total_printed, start_id, end_id, machine_type, machine_brand, prod_date, printed_at, username FROM machine_id_log_print ORDER BY printed_at DESC LIMIT 200");
    while ($machineIdRecordRes && $recordRowMch = $machineIdRecordRes->fetch_assoc()) {
        $machineIdRecordRows[] = [
            'nama_batch' => "ID Mesin ({$recordRowMch['total_printed']} pcs - {$recordRowMch['machine_type']} / {$recordRowMch['machine_brand']})",
            'printed_at' => $recordRowMch['printed_at'],
            'start_number' => $recordRowMch['start_id'],
            'end_number' => $recordRowMch['end_id'],
            'quantity' => isset($recordRowMch['total_printed']) ? (string) $recordRowMch['total_printed'] : null,
            'username' => $recordRowMch['username']
        ];
    }

    $enrichRecordPrintQuantities = function ($koneksi, array $rows, $numberTable) {
        if (empty($rows)) {
            return $rows;
        }
        $batchIds = [];
        foreach ($rows as $row) {
            $bid = (int) ($row['batch_id'] ?? 0);
            if ($bid > 0) {
                $batchIds[$bid] = $bid;
            }
        }
        $batchSummary = [];
        $boundaryIds = [];
        if (!empty($batchIds)) {
            $inList = implode(',', array_values($batchIds));
            $summaryRes = $koneksi->query(
                "SELECT batch_id, COUNT(id) AS cnt, MIN(id) AS min_id, MAX(id) AS max_id
                 FROM {$numberTable}
                 WHERE batch_id IN ({$inList})
                 GROUP BY batch_id"
            );
            while ($summaryRes && $sr = $summaryRes->fetch_assoc()) {
                $bid = (int) $sr['batch_id'];
                $minId = (int) $sr['min_id'];
                $maxId = (int) $sr['max_id'];
                $batchSummary[$bid] = [
                    'cnt' => (int) $sr['cnt'],
                    'min_id' => $minId,
                    'max_id' => $maxId,
                    'first_nomor' => null,
                    'last_nomor' => null
                ];
                if ($minId > 0) {
                    $boundaryIds[$minId] = $minId;
                }
                if ($maxId > 0) {
                    $boundaryIds[$maxId] = $maxId;
                }
            }
            if (!empty($boundaryIds)) {
                $idInList = implode(',', array_values($boundaryIds));
                $boundaryRes = $koneksi->query(
                    "SELECT id, batch_id, nomor
                     FROM {$numberTable}
                     WHERE id IN ({$idInList})"
                );
                while ($boundaryRes && $br = $boundaryRes->fetch_assoc()) {
                    $id = (int) $br['id'];
                    $bid = (int) $br['batch_id'];
                    $nomor = trim((string) ($br['nomor'] ?? ''));
                    if (isset($batchSummary[$bid])) {
                        if ($id === $batchSummary[$bid]['min_id']) {
                            $batchSummary[$bid]['first_nomor'] = $nomor;
                        }
                        if ($id === $batchSummary[$bid]['max_id']) {
                            $batchSummary[$bid]['last_nomor'] = $nomor;
                        }
                    }
                }
            }
        }
        $partialBatchIds = [];
        foreach ($rows as $idx => $row) {
            $startStr = trim((string) ($row['start_number'] ?? ''));
            $endStr = trim((string) ($row['end_number'] ?? ''));
            $bid = (int) ($row['batch_id'] ?? 0);
            if ($startStr === '' && $endStr === '') {
                $rows[$idx]['quantity'] = null;
            } elseif ($startStr !== '' && $startStr === $endStr) {
                $rows[$idx]['quantity'] = '1';
            } elseif (
                $bid > 0 &&
                isset($batchSummary[$bid]) &&
                $batchSummary[$bid]['first_nomor'] === $startStr &&
                $batchSummary[$bid]['last_nomor'] === $endStr
            ) {
                $rows[$idx]['quantity'] = (string) $batchSummary[$bid]['cnt'];
            } elseif ($bid > 0 && isset($batchSummary[$bid])) {
                $partialBatchIds[$bid] = $bid;
            }
        }
        $partialMap = [];
        if (!empty($partialBatchIds)) {
            $partialInList = implode(',', array_values($partialBatchIds));
            $partialRes = $koneksi->query(
                "SELECT batch_id, nomor
                 FROM {$numberTable}
                 WHERE batch_id IN ({$partialInList})
                 ORDER BY batch_id ASC, id ASC"
            );
            while ($partialRes && $pr = $partialRes->fetch_row()) {
                $partialMap[(int) $pr[0]][] = trim((string) $pr[1]);
            }
        }
        foreach ($rows as $idx => $row) {
            if (array_key_exists('quantity', $row)) {
                continue;
            }
            $startStr = trim((string) ($row['start_number'] ?? ''));
            $endStr = trim((string) ($row['end_number'] ?? ''));
            $bid = (int) ($row['batch_id'] ?? 0);
            $qty = null;
            if (!empty($partialMap[$bid])) {
                $nums = $partialMap[$bid];
                $startIdx = -1;
                $endIdx = -1;
                foreach ($nums as $pos => $val) {
                    if ($val === $startStr && $startIdx === -1) {
                        $startIdx = $pos;
                    }
                    if ($val === $endStr) {
                        $endIdx = $pos;
                    }
                }
                if ($startIdx !== -1 && $endIdx !== -1 && $startIdx <= $endIdx) {
                    $qty = (string) ($endIdx - $startIdx + 1);
                }
            }
            if ($qty === null && preg_match('/^(.*?)(\d+)$/', $startStr, $m1) && preg_match('/^(.*?)(\d+)$/', $endStr, $m2)) {
                if ($m1[1] === $m2[1] && bccomp($m1[2], $m2[2]) <= 0) {
                    $qty = bcadd(bcsub($m2[2], $m1[2]), '1');
                }
            }
            $rows[$idx]['quantity'] = $qty;
        }
        return $rows;
    };

    if ($recordType === 'nameplate') {
        $activeRecordRows = $enrichRecordPrintQuantities($koneksi, $nameplateRecordRows, 'nameplate_nomor_barcode');
        $activeRecordLabel = 'Nameplate';
    } elseif ($recordType === 'ev_charger') {
        $activeRecordRows = $enrichRecordPrintQuantities($koneksi, $evChargerRecordRows, 'ev_charger_nomor_barcode');
        $activeRecordLabel = 'EV Charger';
    } elseif ($recordType === 'ev_charger_sn') {
        $activeRecordRows = $evSnRecordRows;
        $activeRecordLabel = 'SN EV Charger';
    } elseif ($recordType === 'machine_id') {
        $activeRecordRows = $machineIdRecordRows;
        $activeRecordLabel = 'ID Mesin';
    } else {
        $activeRecordRows = $enrichRecordPrintQuantities($koneksi, $pcbRecordRows, 'nomor_barcode');
        $activeRecordLabel = 'PCB';
    }
}
} else {
    $woList = false;
    $selectedWO = '';
    $selectedWONameplate = '';
    $selectedBatchIdNameplate = null;
    $productionDateNameplate = date('Y-m-d');
    $nameplatePrintScript = '';
    $printScript = '';
    $batches = [];
    $activeRecordRows = [];
    $activeRecordLabel = 'Custom';
}
?>
<!DOCTYPE html>
<html lang="en" translate="no" class="notranslate">
<head>
  <meta charset="UTF-8">
  <meta name="google" content="notranslate">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>PCB Barcode Print Generator</title>
  <link rel="stylesheet" href="loading-swirling.css?v=<?= file_exists(__DIR__ . '/loading-swirling.css') ? filemtime(__DIR__ . '/loading-swirling.css') : time() ?>">
  <link rel="stylesheet" href="CSS/app-print-modal.css?v=<?= file_exists(__DIR__ . '/CSS/app-print-modal.css') ? filemtime(__DIR__ . '/CSS/app-print-modal.css') : time() ?>">
  <link rel="stylesheet" href="CSS/studio-ui.css?v=<?= file_exists(__DIR__ . '/CSS/studio-ui.css') ? filemtime(__DIR__ . '/CSS/studio-ui.css') : time() ?>">
  <?php if ($menu === 'canvas'): ?>
  <link rel="stylesheet" href="CSS/free-canvas.css?v=<?= file_exists(__DIR__ . '/CSS/free-canvas.css') ? filemtime(__DIR__ . '/CSS/free-canvas.css') : time() ?>">
  <?php endif; ?>
  <script src="JS2/app-print-modal.js?v=<?= file_exists(__DIR__ . '/JS2/app-print-modal.js') ? filemtime(__DIR__ . '/JS2/app-print-modal.js') : time() ?>"></script>
  <script src="JS2/studio-ui.js?v=<?= file_exists(__DIR__ . '/JS2/studio-ui.js') ? filemtime(__DIR__ . '/JS2/studio-ui.js') : time() ?>"></script>
  <style>
    .mode-badge-wrap {
      padding: 7px 10px;
      margin: 4px 10px 12px 10px;
      border-radius: 8px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      font-size: 11px;
      font-weight: 600;
    }
    .mode-badge-wrap.offline {
      background: rgba(6, 182, 212, 0.12);
      border: 1px solid rgba(6, 182, 212, 0.3);
      color: #22d3ee;
    }
    .mode-badge-wrap.online {
      background: rgba(34, 197, 94, 0.12);
      border: 1px solid rgba(34, 197, 94, 0.3);
      color: #4ade80;
    }
    .mode-switch-link {
      color: #94a3b8;
      text-decoration: underline;
      font-size: 10.5px;
      cursor: pointer;
    }
    .mode-switch-link:hover {
      color: #ffffff;
    }
    .nav-link.offline-disabled, .nav-sub-link.offline-disabled {
      opacity: 0.45;
      cursor: not-allowed !important;
    }
    .offline-lock-pill {
      margin-left: auto;
      font-size: 10px;
      background: rgba(239, 68, 68, 0.2);
      color: #fca5a5;
      padding: 1px 5px;
      border-radius: 4px;
    }
  </style>
  <link rel="icon" type="image/png" sizes="32x32" href="IMG/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="IMG/favicon-16x16.png">
  <link rel="shortcut icon" href="IMG/favicon.ico">
  <link rel="apple-touch-icon" sizes="180x180" href="IMG/apple-touch-icon.png">
  <script src="JS2/JsBarcode.all.min.js"></script>
  <script src="JS2/qrcode-generator.min.js"></script>
  <script src="JS2/qrcode-offline.js"></script>
  <script src="JS2/text-hd-offline.js?v=<?= file_exists(__DIR__ . '/JS2/text-hd-offline.js') ? filemtime(__DIR__ . '/JS2/text-hd-offline.js') : time() ?>"></script>
  <script>
    window.QRCodeRuntime = window.QRCodeRuntime || (function () {
      function resolveMode(text) {
        if (/^\d+$/.test(text)) {
          return "Numeric";
        }

        if (/^[0-9A-Z $%*+\-./:]+$/.test(text)) {
          return "Alphanumeric";
        }

        return "Byte";
      }

      function buildSvgMarkup(payload) {
        if (typeof window.qrcode !== "function") {
          return "";
        }

        var qr = window.qrcode(0, "L");
        qr.addData(payload, resolveMode(payload));
        qr.make();

        return qr.createSvgTag({
          cellSize: 1,
          margin: 1,
          scalable: true
        });
      }

      function render(target, payload) {
        if (!target) {
          return;
        }

        var value = payload || target.getAttribute("data-qr") || "";
        if (!value) {
          return;
        }

        var markup = buildSvgMarkup(value);
        if (!markup) {
          return;
        }

        var doc = target.ownerDocument || document;
        var holder = doc.createElement("div");
        holder.innerHTML = markup;

        var svg = holder.firstElementChild;
        if (!svg) {
          return;
        }

        var className = target.getAttribute("class");
        if (className) {
          svg.setAttribute("class", className);
        }

        var ariaLabel = target.getAttribute("aria-label");
        if (ariaLabel) {
          svg.setAttribute("aria-label", ariaLabel);
        }

        svg.setAttribute("data-qr", value);
        svg.setAttribute("shape-rendering", "crispEdges");

        if (target.parentNode) {
          target.parentNode.replaceChild(svg, target);
        }
      }

      function renderAll(doc, selector) {
        var targetDoc = doc && typeof doc.querySelectorAll === "function" ? doc : document;
        var query = selector || ".np-qr[data-qr]";
        var targets = targetDoc.querySelectorAll(query);

        Array.prototype.forEach.call(targets, function (target) {
          try {
            render(target, target.getAttribute("data-qr"));
          } catch (e) {
            console.warn("QR render error:", e);
          }
        });
      }

      return {
        render: render,
        renderAll: renderAll
      };
    })();
  </script>
  <style>
    :root {
      --bg: #091426;
      --panel: #11223b;
      --panel-soft: #172d4c;
      --text: #f1f5f9;
      --muted: #94a3b8;
      --line: #1d3558;
      --line-strong: #2c5082;
      --accent: #38bdf8;
      --accent-text: #091426;
      --sidebar: #091322;
      --button: #163660;
      --button-hover: #1f4a82;
      --content-bg: linear-gradient(180deg, #0b172a 0%, #0d1e36 100%);
      --content-panel: #11223b;
      --content-panel-soft: #162c4c;
      --content-text: #f1f5f9;
      --content-muted: #94a3b8;
      --content-line: #1d385e;
      --content-line-strong: #2a5084;
      --content-button: #0284c7;
      --content-button-hover: #0369a1;
      --content-button-text: #ffffff;
      --card-shadow: 0 12px 32px rgba(0, 0, 0, 0.35);
      --table-header-bg: #173863;
      --table-header-text: #f8fafc;
      --table-row-even: #142844;
      --table-row-hover: #1c365c;
      --table-border: #1d385e;
      --badge-admin-bg: rgba(56, 189, 248, 0.15);
      --badge-admin-text: #38bdf8;
      --badge-admin-border: rgba(56, 189, 248, 0.35);
      --badge-user-bg: rgba(148, 163, 184, 0.15);
      --badge-user-text: #cbd5e1;
      --badge-user-border: rgba(148, 163, 184, 0.3);
    }

    * {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      font-family: Arial, sans-serif;
      background: var(--bg);
      color: var(--text);
    }

    body.light-theme {
      --bg: #f8fafc;
      --panel: #ffffff;
      --panel-soft: #f1f5f9;
      --text: #0f172a;
      --muted: #64748b;
      --line: #e2e8f0;
      --line-strong: #cbd5e1;
      --accent: #0284c7;
      --accent-text: #ffffff;
      --sidebar: #ffffff;
      --button: #f1f5f9;
      --button-hover: #e2e8f0;
      --content-bg: linear-gradient(180deg, #f8fafc 0%, #edf2f7 100%);
      --content-panel: #ffffff;
      --content-panel-soft: #f8fafc;
      --content-text: #0f172a;
      --content-muted: #64748b;
      --content-line: #e2e8f0;
      --content-line-strong: #cbd5e1;
      --content-button: #0284c7;
      --content-button-hover: #0369a1;
      --content-button-text: #ffffff;
      --card-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
      --table-header-bg: #0f2d59;
      --table-header-text: #ffffff;
      --table-row-even: #f8fafc;
      --table-row-hover: #f1f5f9;
      --table-border: #e2e8f0;
      --badge-admin-bg: rgba(2, 132, 199, 0.12);
      --badge-admin-text: #0284c7;
      --badge-admin-border: rgba(2, 132, 199, 0.3);
      --badge-user-bg: rgba(100, 116, 139, 0.12);
      --badge-user-text: #475569;
      --badge-user-border: rgba(100, 116, 139, 0.25);
    }

    .theme-toggle {
      position: fixed;
      right: 18px;
      top: 14px;
      z-index: 1200;
      border: 1px solid var(--line-strong);
      background: var(--button);
      color: var(--text);
      padding: 8px 14px;
      font-size: 12.5px;
      font-weight: 600;
      cursor: pointer;
      letter-spacing: 0.02em;
      border-radius: 999px;
      box-shadow: 0 4px 14px rgba(0, 0, 0, 0.16);
      transition: all 0.2s ease;
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }

    .theme-toggle:hover {
      background: var(--button-hover);
      transform: translateY(-1px);
    }

    .app-shell {
      min-height: 100vh;
      display: grid;
      grid-template-columns: 260px 1fr;
      transition: grid-template-columns 0.25s ease;
    }

    .sidebar {
      position: sticky;
      top: 0;
      height: 100vh;
      overflow-y: auto;
      overflow-x: hidden;
      background: var(--sidebar);
      border-right: 1px solid var(--line);
      padding: 24px 16px;
      display: flex;
      flex-direction: column;
      gap: 18px;
      z-index: 100;
      scrollbar-width: thin;
      scrollbar-color: var(--line-strong) transparent;
    }

    .sidebar::-webkit-scrollbar {
      width: 6px;
    }
    .sidebar::-webkit-scrollbar-thumb {
      background: var(--line-strong);
      border-radius: 4px;
    }
    .sidebar::-webkit-scrollbar-track {
      background: transparent;
    }

    .sidebar-header {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px;
    }

    .brand {
      border: none;
      padding: 4px 2px;
      flex: 1;
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 74px;
    }

    .brand-mini {
      display: none;
      width: 48px;
      height: 48px;
    }

    .brand-logo {
      width: 100%;
      max-width: 300px;
      height: auto;
      display: block;
      transform: translateY(-3mm);
      filter: drop-shadow(0 8px 18px rgba(0, 0, 0, 0.28));
    }

    .brand-mini img {
      width: 100%;
      height: 100%;
      display: block;
    }

    .sidebar-toggle {
      width: 42px;
      height: 42px;
      padding: 0;
      border: 1px solid var(--line-strong);
      background: var(--button);
      color: var(--text);
      font-size: 22px;
      line-height: 1;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      flex-shrink: 0;
    }

    .sidebar-toggle:hover {
      background: var(--button-hover);
    }

    nav {
      display: flex;
      flex-direction: column;
      gap: 4px;
    }

    .nav-link {
      display: flex;
      align-items: center;
      gap: 11px;
      padding: 10px 14px;
      border: none;
      border-radius: 8px;
      text-decoration: none;
      color: #94a3b8;
      font-size: 13.5px;
      font-weight: 500;
      line-height: 1.3;
      background: transparent;
      transition: all 0.18s ease;
      cursor: pointer;
      box-sizing: border-box;
    }

    .nav-link:hover {
      background: rgba(255, 255, 255, 0.06);
      color: #f8fafc;
    }

    .nav-link.active {
      background: #199bf1;
      color: #071b2d;
      font-weight: 600;
      box-shadow: 0 4px 14px rgba(25, 155, 241, 0.35);
    }

    .nav-link.active::after {
      content: "";
      width: 6px;
      height: 6px;
      border-radius: 50%;
      background: #071b2d;
      margin-left: auto;
      flex-shrink: 0;
    }

    .nav-icon {
      width: 18px;
      height: 18px;
      flex-shrink: 0;
      stroke-width: 2;
    }

    .nav-link-text {
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .nav-dropdown {
      display: flex;
      flex-direction: column;
      margin: 0;
    }

    .nav-dropdown-toggle {
      display: flex;
      align-items: center;
      gap: 11px;
      width: 100%;
      padding: 10px 14px;
      border: none;
      border-radius: 8px;
      background: transparent;
      color: #94a3b8;
      font-size: 13.5px;
      font-weight: 500;
      line-height: 1.3;
      font-family: inherit;
      cursor: pointer;
      text-align: left;
      transition: all 0.18s ease;
      box-sizing: border-box;
    }

    .nav-dropdown-toggle:hover {
      background: rgba(255, 255, 255, 0.06);
      color: #f8fafc;
    }

    .nav-dropdown.open > .nav-dropdown-toggle {
      color: #f8fafc;
    }

    .nav-dropdown-caret {
      width: 14px;
      height: 14px;
      margin-left: auto;
      flex-shrink: 0;
      stroke-width: 2.2;
      color: #64748b;
      transition: transform 0.2s ease, color 0.18s ease;
    }

    .nav-dropdown.open .nav-dropdown-caret {
      transform: rotate(90deg);
      color: #cbd5e1;
    }

    .nav-dropdown-menu {
      display: none;
      flex-direction: column;
      gap: 2px;
      margin: 4px 0 6px 18px;
      padding: 2px 0 2px 14px;
      border-left: 1.5px solid rgba(148, 163, 184, 0.22);
    }

    .nav-dropdown.open .nav-dropdown-menu {
      display: flex;
    }

    .nav-sub-link {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 8px 12px;
      border: none;
      border-radius: 6px;
      text-decoration: none;
      color: #8fa0b5;
      font-size: 13px;
      font-weight: 500;
      line-height: 1.3;
      background: transparent;
      transition: all 0.18s ease;
      box-sizing: border-box;
    }

    .nav-sub-link:hover {
      background: rgba(255, 255, 255, 0.06);
      color: #f8fafc;
    }

    .nav-sub-link.active {
      background: #199bf1;
      color: #071b2d;
      font-weight: 600;
      box-shadow: 0 4px 12px rgba(25, 155, 241, 0.28);
    }

    .nav-sub-link.active::after {
      content: "";
      width: 5px;
      height: 5px;
      border-radius: 50%;
      background: #071b2d;
      margin-left: auto;
      flex-shrink: 0;
    }

    .sub-icon {
      width: 15px;
      height: 15px;
      flex-shrink: 0;
      stroke-width: 2;
      opacity: 0.85;
    }

    .nav-divider {
      height: 1px;
      background: var(--line);
      margin: 8px 4px;
      opacity: 0.6;
    }

    .logout-link {
      display: flex;
      align-items: center;
      gap: 11px;
      padding: 10px 14px;
      border-radius: 8px;
      border: 1px solid rgba(239, 68, 68, 0.25);
      background: rgba(239, 68, 68, 0.08);
      text-decoration: none;
      color: #f87171;
      font-size: 13.5px;
      font-weight: 600;
      line-height: 1.3;
      transition: all 0.18s ease;
      box-sizing: border-box;
      cursor: pointer;
    }

    .logout-link:hover {
      background: rgba(239, 68, 68, 0.2);
      border-color: rgba(239, 68, 68, 0.5);
      color: #ffffff;
      transform: translateY(-1px);
    }

    .logout-link .nav-icon {
      width: 18px;
      height: 18px;
      flex-shrink: 0;
    }

    body.light-theme .sidebar {
      background: #ffffff;
      border-right-color: #e2e8f0;
    }

    body.light-theme .sidebar-header .brand {
      border-color: transparent;
    }

    body.light-theme .sidebar-toggle {
      border-color: #cbd5e1;
      background: #f1f5f9;
      color: #0f172a;
    }

    body.light-theme .sidebar-toggle:hover {
      background: #e2e8f0;
    }

    body.light-theme .nav-divider {
      background: #e2e8f0;
    }

    body.light-theme .nav-link,
    body.light-theme .nav-dropdown-toggle {
      color: #475569;
    }

    body.light-theme .nav-link:hover,
    body.light-theme .nav-dropdown-toggle:hover {
      background: #f1f5f9;
      color: #0f172a;
    }

    body.light-theme .nav-dropdown.open > .nav-dropdown-toggle {
      color: #0f172a;
    }

    body.light-theme .nav-dropdown-caret {
      color: #94a3b8;
    }

    body.light-theme .nav-dropdown.open .nav-dropdown-caret {
      color: #334155;
    }

    body.light-theme .nav-dropdown-menu {
      border-left-color: #cbd5e1;
    }

    body.light-theme .nav-sub-link {
      color: #64748b;
    }

    body.light-theme .nav-sub-link:hover {
      background: #f1f5f9;
      color: #0f172a;
    }

    body.light-theme .nav-link.active,
    body.light-theme .nav-sub-link.active {
      background: linear-gradient(135deg, #0284c7, #0369a1);
      color: #ffffff;
      box-shadow: 0 4px 12px rgba(2, 132, 199, 0.28);
    }

    body.light-theme .nav-link.active::after,
    body.light-theme .nav-sub-link.active::after {
      background: #ffffff;
    }

    body.light-theme .logout-link {
      border-color: rgba(220, 38, 38, 0.25);
      background: rgba(220, 38, 38, 0.06);
      color: #dc2626;
    }

    body.light-theme .logout-link:hover {
      background: rgba(220, 38, 38, 0.14);
      border-color: rgba(220, 38, 38, 0.45);
      color: #b91c1c;
      transform: translateY(-1px);
    }

    .main-content {
      padding: 24px;
      background: var(--content-bg);
      color: var(--content-text);
    }

    .app-shell.sidebar-collapsed {
      grid-template-columns: 82px 1fr;
    }

    .app-shell.sidebar-collapsed .sidebar {
      padding: 24px 10px;
    }

    .app-shell.sidebar-collapsed .sidebar-header {
      flex-direction: column;
      align-items: center;
    }

    .app-shell.sidebar-collapsed .brand {
      padding: 0;
      flex: 0 0 auto;
      width: 100%;
      min-height: auto;
    }

    .app-shell.sidebar-collapsed .brand-text {
      display: none;
    }

    .app-shell.sidebar-collapsed .brand-mini {
      display: block;
    }

    .app-shell.sidebar-collapsed nav,
    .app-shell.sidebar-collapsed .sidebar-footer {
      display: none;
    }

    .topbar {
      margin-bottom: 20px;
      padding-bottom: 14px;
      border-bottom: 1px solid var(--content-line);
    }

    .topbar h1 {
      margin: 0 0 6px;
      font-size: 24px;
      color: var(--content-text);
    }

    .topbar p {
      margin: 0;
      color: var(--content-muted);
      font-size: 14px;
    }

    .card {
      background: var(--content-panel);
      border: 1px solid var(--content-line);
      border-radius: 18px;
      box-shadow: 0 12px 30px rgba(16, 40, 71, 0.08);
      padding: 18px;
      margin-bottom: 16px;
    }

    .step-title {
      display: flex;
      align-items: center;
      gap: 10px;
      margin-bottom: 10px;
      font-size: 14px;
      color: var(--content-muted);
      text-transform: uppercase;
      letter-spacing: 0.06em;
    }

    .icon {
      width: 22px;
      height: 22px;
      border: 1px solid var(--content-line-strong);
      background: var(--content-panel-soft);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 12px;
      color: var(--content-text);
      border-radius: 999px;
    }

    label {
      display: block;
      margin-bottom: 6px;
      font-size: 13px;
      color: var(--content-muted);
    }

    input[type="text"],
    input[type="date"],
    select {
      width: 100%;
      padding: 11px 14px;
      border: 1px solid var(--content-line-strong);
      background: var(--content-panel-soft);
      color: var(--content-text);
      margin-bottom: 12px;
      border-radius: 12px;
    }

    input[type="text"],
    input[type="date"],
    select,
    button {
      transition: border-color 0.22s ease, box-shadow 0.22s ease, transform 0.22s ease, background-color 0.22s ease;
    }

    input[type="text"]:focus,
    input[type="date"]:focus,
    select:focus {
      outline: none;
      border-color: var(--content-button-hover);
      box-shadow: 0 0 0 4px rgba(26, 75, 132, 0.14), 0 10px 22px rgba(18, 57, 104, 0.08);
      transform: translateY(-1px);
    }

    select {
      appearance: none;
      -webkit-appearance: none;
      -moz-appearance: none;
      padding-right: 42px;
      background-image:
        linear-gradient(45deg, transparent 50%, var(--content-button) 50%),
        linear-gradient(135deg, var(--content-button) 50%, transparent 50%);
      background-position:
        calc(100% - 22px) calc(50% - 3px),
        calc(100% - 16px) calc(50% - 3px);
      background-size: 6px 6px, 6px 6px;
      background-repeat: no-repeat;
    }

    select:hover {
      transform: translateY(-1px);
      box-shadow: 0 10px 24px rgba(18, 57, 104, 0.08);
    }

    select:focus {
      animation: dropdownLift 180ms ease-out;
    }

    @keyframes dropdownLift {
      0% {
        transform: translateY(4px);
        opacity: 0.88;
      }

      100% {
        transform: translateY(-1px);
        opacity: 1;
      }
    }

    .custom-select {
      position: relative;
      width: 100%;
      margin-bottom: 12px;
      overflow: visible;
    }

    .custom-select.is-open {
      z-index: 50;
    }

    .custom-select select {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      margin: 0;
      opacity: 0;
      pointer-events: none;
      border: 0;
      padding: 0;
      background: transparent;
      box-shadow: none;
      transform: none;
    }

    .custom-select-button {
      width: 100%;
      min-height: 48px;
      padding: 11px 42px 11px 14px;
      border: 1px solid var(--content-line-strong);
      background: var(--content-panel-soft);
      color: var(--content-text);
      border-radius: 12px;
      text-align: left;
      font-weight: 500;
      position: relative;
      box-shadow: 0 0 0 rgba(0, 0, 0, 0);
    }

    .custom-select-button::after {
      content: "";
      position: absolute;
      right: 16px;
      top: 50%;
      width: 8px;
      height: 8px;
      border-right: 2px solid var(--content-button);
      border-bottom: 2px solid var(--content-button);
      transform: translateY(-65%) rotate(45deg);
      transition: transform 0.5s ease;
    }

    .custom-select.is-open .custom-select-button {
      border-color: var(--content-button-hover);
      box-shadow: 0 0 0 4px rgba(26, 75, 132, 0.14), 0 12px 28px rgba(18, 57, 104, 0.12);
      transform: translateY(-1px);
    }

    .custom-select.is-open .custom-select-button::after {
      transform: translateY(-35%) rotate(225deg);
    }

    .custom-select-button.is-placeholder {
      color: var(--content-muted);
    }

    .custom-select-panel {
      display: none;
      position: relative;
      width: 100%;
      margin-top: 8px;
      background: var(--content-panel);
      border: 1px solid var(--content-line-strong);
      border-radius: 16px;
      box-shadow: 0 18px 34px rgba(14, 34, 60, 0.16);
      max-height: 320px;
      overflow: hidden;
    }

    .custom-select.is-open .custom-select-panel {
      display: block;
    }

    .custom-select-list {
      max-height: 290px;
      overflow-y: auto;
      padding: 8px;
    }

    .custom-select-option {
      display: block;
      width: 100%;
      border: 0;
      background: transparent;
      color: var(--content-text);
      padding: 10px 12px;
      text-align: left;
      border-radius: 10px;
      font-weight: 500;
      opacity: 1;
      visibility: visible;
      cursor: pointer;
      transition: background-color 0.24s ease, transform 0.24s ease, color 0.24s ease;
      box-shadow: none;
    }

    .custom-select-option:hover {
      background: var(--content-panel-soft);
      transform: translateX(3px);
    }

    .custom-select-option.is-selected {
      background: linear-gradient(135deg, var(--content-button), var(--content-button-hover));
      color: var(--content-button-text);
    }

    .custom-select-option.is-disabled {
      color: var(--content-muted);
      opacity: 0.65;
      cursor: not-allowed;
    }

    .custom-select-option.is-disabled:hover {
      background: transparent;
      transform: none;
    }

    button {
      border: 1px solid var(--content-button);
      background: var(--content-button);
      color: var(--content-button-text);
      padding: 10px 16px;
      border-radius: 999px;
      font-weight: 600;
      cursor: pointer;
    }

    button:hover {
      background: var(--content-button-hover);
      border-color: var(--content-button-hover);
    }

    button.primary {
      background: linear-gradient(135deg, var(--content-button), var(--content-button-hover));
      color: var(--content-button-text);
      border-color: var(--content-button);
      font-weight: bold;
      box-shadow: 0 10px 24px rgba(18, 57, 104, 0.22);
    }

    .warning-msg {
      margin-top: 12px;
      padding: 10px;
      border: 1px solid var(--content-line-strong);
      background: var(--content-panel-soft);
      color: var(--content-text);
      border-radius: 14px;
      font-weight: bold;
    }

    .preview-wrap {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 18px;
    }

    .col h2 {
      margin: 0 0 10px;
      text-align: center;
      font-size: 15px;
      letter-spacing: 0.05em;
      color: var(--content-text);
    }

    .grid9 {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 12px;
    }

    .label {
      background: #ffffff;
      border: 1px solid var(--content-line-strong);
      padding: 8px;
      text-align: center;
      color: #111111;
      overflow: hidden;
      border-radius: 14px;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    }

    .label svg {
      width: 100%;
      max-width: 100%;
      height: 42px;
      display: block;
      margin: 0 auto;
      shape-rendering: crispEdges;
      overflow: visible;
    }

	    .pcb-preview-text {
	      display: block;
	      width: 100%;
	      height: 16px;
	      margin-top: 4px;
	      font-size: 13px;
	      font-family: Arial, sans-serif;
	      font-weight: 550;
	      letter-spacing: 0.02em;
	    }
	    .ev-pcb-preview-code-line {
	      display: flex;
	      align-items: flex-end;
	      justify-content: space-between;
	      width: 100%;
	      height: 16px;
	      margin-top: 4px;
	      gap: 8px;
	    }
		    .ev-pcb-preview-code-text {
		      flex: 1 1 auto;
		      min-width: 0;
		      height: 100%;
		      font-size: 13px;
		      font-family: Calibri, Arial, sans-serif;
		      font-weight: 600;
		      letter-spacing: 0.02em;
		      transform: translateX(1.7mm);
		    }
		    .ev-pcb-preview-batch-text {
		      flex: 0 0 38px;
		      height: 100%;
		      font-size: 11px;
		      font-family: Calibri, Arial, sans-serif;
		      font-weight: 600;
		      letter-spacing: 0.02em;
		      transform: translateX(-2.1mm);
		    }

	    .pcb-preview-text svg {
	      width: 100%;
      height: 100%;
	      display: block;
	      overflow: visible;
	    }
	    .ev-pcb-preview-code-text svg,
	    .ev-pcb-preview-batch-text svg {
	      width: 100%;
	      height: 100%;
	      display: block;
	      overflow: visible;
	    }

    .custom-fields {
      display: flex;
      gap: 10px;
      flex-wrap: wrap;
    }

    .custom-fields .custom-select,
    .custom-fields select,
    .custom-fields input {
      flex: 1;
      min-width: 150px;
    }

    .modal {
      display: none;
      position: fixed;
      z-index: 999;
      left: 0;
      top: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.8);
    }

    .modal-content {
      background: var(--content-panel);
      margin: 13% auto;
      padding: 18px;
      width: 380px;
      border: 1px solid var(--content-line-strong);
      text-align: center;
      color: var(--content-text);
      border-radius: 18px;
    }

    .modal-actions {
      display: flex;
      justify-content: center;
      gap: 10px;
      margin-top: 12px;
    }

    .placeholder {
      border: 1px dashed var(--content-line-strong);
      padding: 18px;
      background: var(--content-panel-soft);
      color: var(--content-muted);
      line-height: 1.6;
      border-radius: 16px;
    }

    .nameplate-controls {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 10px;
      align-items: end;
    }

    .dropdown-overlay-card,
    .dropdown-overlay-card .nameplate-controls,
    .dropdown-overlay-card .nameplate-controls > div {
      overflow: visible;
    }

    .dropdown-overlay-card .custom-select {
      z-index: 40;
    }

    .dropdown-overlay-card .custom-select-panel {
      position: absolute;
      top: calc(100% + 8px);
      left: 0;
      right: 0;
      width: auto;
      margin-top: 0;
    }

    .nameplate-preview-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(280px, 1fr));
      gap: 14px;
      margin-top: 12px;
    }

    .nameplate-card {
      background: #ffffff;
      border: 1px solid var(--content-line-strong);
      padding: 8px 10px;
      color: #111111;
      min-height: 122px;
      border-radius: 16px;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    }

		    .np-body {
		      display: grid;
		      grid-template-columns: 1fr 100px;
		      gap: 8px;
		      align-items: start;
		      transform: translateY(-0.8mm);
		    }

			    .np-barcode {
			      width: 100%;
			      transform: translateY(0.3px);
			    }

		    .np-barcode > svg {
		      width: 100%;
		      height: 42px;
		      display: block;
		      margin: 6px 0 -2px 0;
		      shape-rendering: crispEdges;
		      overflow: visible;
		    }

		    .np-meta {
		      display: flex;
		      justify-content: space-between;
		      align-items: center;
		      font-size: 12px;
		      font-weight: bold;
		      margin-bottom: 6px;
		      color: #111111;
		      line-height: 1;
		      transform: translateY(2px);
		    }

		    .np-meta-text {
		      display: block;
		      width: 100%;
		      height: 12px;
						      font-family: Calibri, Arial, sans-serif;
		      font-weight: 420;
		      letter-spacing: 0.01em;
		      line-height: 1;
				      transform: translate(-0.28mm, 2mm);
		    }

	    .np-meta-text svg,
	    .np-qr-label svg {
	      display: block;
	      width: 100%;
	      height: 100%;
	      overflow: visible;
	    }

		    .np-number {
		      font-size: 30px;
		      line-height: 1;
		      width: 100%;
      display: flex;
      justify-content: space-between;
		      align-items: baseline;
		      font-family: "Century Gothic", Arial, sans-serif;
		      font-weight: 600;
		      letter-spacing: 0;
		      color: #111111;
		      margin-top: 8px;
		    }

	    .np-number span {
	      white-space: nowrap;
	    }

		    .np-qr-wrap {
		      display: flex;
		      flex-direction: column;
		      align-items: flex-end;
		      justify-content: flex-start;
		      gap: 6px;
		      padding-top: 2px;
		      position: relative;
		      transform: translateX(-2mm);
		    }

				    .np-qr-label {
				      display: block;
				      position: absolute;
				      top: 6px;
				      right: 0;
				      z-index: 2;
				      font-size: 31px;
					      font-family: "Century Gothic", Arial, sans-serif;
				      font-weight: 440;
				      height: 31px;
		      width: 132px;
		      color: #111111;
		      line-height: 1;
			      letter-spacing: 0.01em;
			      white-space: nowrap;
			      text-align: right;
			      pointer-events: none;
						      transform: translate(-0.9mm, -1.2mm);
				    }

		    .np-qr {
		      width: 100.5px;
		      height: 100.5px;
	      display: block;
	      background: #fff;
	      overflow: visible;
			      shape-rendering: crispEdges;
			      flex: 0 0 auto;
			      margin-top: 14px;
				      transform: translate(16px, -3.4mm);
			      position: relative;
			      z-index: 1;
			    }

    .np-hint {
      margin-top: 10px;
      font-size: 13px;
      color: var(--content-muted);
    }

    .main-content {
      padding: clamp(16px, 2vw, 24px);
      overflow-x: hidden;
    }

    .modal-content {
      width: min(380px, calc(100vw - 32px));
      margin: max(48px, 10vh) auto;
    }

    .nameplate-preview-grid {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    #customPreviewContainer .np-number {
      justify-content: center;
      gap: 8px;
    }

    .nameplate-card {
      padding: clamp(8px, 1.2vw, 12px);
      min-height: 0;
    }

    /* Custom Print Centering overrides for text-only (no-barcode/no-qr) label previews */
    .label.no-barcode {
      display: flex;
      flex-direction: column;
      justify-content: center;
      align-items: center;
      height: 98px;
      box-sizing: border-box;
    }
    .label.no-barcode .pcb-preview-text {
      margin-top: 0;
      line-height: 1.2;
      height: auto;
    }
    .nameplate-card.no-barcode.no-qr .np-body {
      display: flex !important;
      flex-direction: column !important;
      justify-content: center !important;
      align-items: center !important;
      height: 100% !important;
      min-height: 104px;
      transform: none !important;
    }
    .nameplate-card.no-barcode.no-qr .np-barcode {
      display: flex !important;
      flex-direction: column !important;
      justify-content: center !important;
      align-items: center !important;
      width: 100% !important;
      height: 100% !important;
      transform: none !important;
    }
    .nameplate-card.no-barcode.no-qr .np-meta {
      display: block !important;
      width: 100% !important;
      text-align: center !important;
      margin: 0 !important;
      transform: none !important;
      order: 2;
    }
    .nameplate-card.no-barcode.no-qr .np-meta-text {
      font-size: 11px !important;
      height: auto !important;
      transform: none !important;
      margin-top: 4px !important;
    }
    .nameplate-card.no-barcode.no-qr .np-number {
      font-size: 24px !important;
      justify-content: center !important;
      width: 100% !important;
      margin-top: 0 !important;
      order: 1;
    }
    .nameplate-card.no-barcode:not(.no-qr) .np-barcode {
      display: flex !important;
      flex-direction: column !important;
      justify-content: center !important;
      height: 100% !important;
      min-height: 104px;
      transform: none !important;
    }
    .nameplate-card.no-barcode:not(.no-qr) .np-meta {
      transform: none !important;
      margin-bottom: 8px !important;
    }
    .nameplate-card.no-barcode:not(.no-qr) .np-meta-text {
      transform: none !important;
    }
    .nameplate-card.no-barcode:not(.no-qr) .np-number {
      margin-top: 0 !important;
    }

    .np-body {
      grid-template-columns: minmax(0, 1fr) minmax(78px, 100px);
      gap: clamp(6px, 1vw, 10px);
    }

	    .np-meta {
	      font-size: clamp(10px, 0.95vw, 12px);
	      margin-bottom: 4px;
	      min-height: 14px;
	      transform: none;
	    }

	    .np-meta-text,
	    .np-qr-label {
	      height: clamp(10px, 0.95vw, 12px);
	    }

    .np-barcode svg {
      height: clamp(34px, 3.1vw, 42px);
      margin: 4px 0 0 0;
    }

    .np-number {
      font-size: clamp(19px, 2.1vw, 30px);
      gap: clamp(6px, 0.8vw, 12px);
      flex-wrap: wrap;
      margin-top: 6px;
    }

    .np-qr-wrap {
      width: 100%;
      max-width: 100px;
      gap: 4px;
      padding-top: 0;
      justify-self: end;
    }

			    .np-qr-label {
			      position: static;
			      font-size: clamp(24px, 2vw, 26px);
			      line-height: 1.1;
			      white-space: normal;
			      width: 100%;
			      max-width: 132px;
			      margin-left: auto;
			      transform: translate(-0.9mm, -2mm);
		    }

	    .np-qr {
	      width: clamp(66.5px, 7vw, 100.5px);
	      height: clamp(66.5px, 7vw, 100.5px);
	      margin-top: 0;
	      transform: translateY(-3mm);
	    }

    @media (max-width: 1400px), (max-height: 820px) {
      .app-shell {
        grid-template-columns: 220px 1fr;
      }

      .app-shell.sidebar-collapsed {
        grid-template-columns: 76px 1fr;
      }

      .sidebar {
        padding: 18px 14px;
      }

      .main-content {
        padding: 16px;
      }

      .theme-toggle {
        right: 12px;
        top: 10px;
      }

      .preview-wrap {
        grid-template-columns: 1fr;
      }

      .nameplate-controls {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }

      .nameplate-controls > div:last-child {
        grid-column: 1 / -1;
      }

      .nameplate-preview-grid {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 1100px) {
      .nameplate-controls {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 900px) {
      .app-shell {
        grid-template-columns: 1fr;
      }

      .sidebar {
        position: static;
        height: auto;
        overflow-y: visible;
        border-right: none;
        border-bottom: 1px solid var(--line);
      }

      .app-shell.sidebar-collapsed {
        grid-template-columns: 1fr;
      }

      .app-shell.sidebar-collapsed .sidebar {
        padding: 14px 16px;
      }

      .app-shell.sidebar-collapsed .sidebar-header {
        flex-direction: row;
        align-items: center;
      }

      .app-shell.sidebar-collapsed .brand {
        border: none;
        padding: 6px 4px;
        min-height: 58px;
      }

      .app-shell.sidebar-collapsed .brand-mini {
        display: none;
      }

      .app-shell.sidebar-collapsed .brand-text {
        display: block;
      }

      .preview-wrap {
        grid-template-columns: 1fr;
      }

      .nameplate-controls {
        grid-template-columns: 1fr;
      }

      .nameplate-preview-grid {
        grid-template-columns: 1fr;
      }
    }

    /* RECORD PRINT STYLES */
    .record-group h3 {
      margin: 0 0 8px;
      font-size: 14px;
      letter-spacing: 0.03em;
      color: var(--content-muted);
      text-transform: uppercase;
    }
    .record-table {
      width: 100%;
      border-collapse: collapse;
      background: var(--content-panel);
      border: 1px solid var(--table-border);
      color: var(--content-text);
      border-radius: 12px;
      overflow: hidden;
    }
    .record-table th,
    .record-table td {
      border: 1px solid var(--table-border);
      padding: 9px 10px;
      font-size: 12.5px;
      text-align: left;
      vertical-align: middle;
    }
    .record-table th {
      background: var(--table-header-bg);
      color: var(--table-header-text);
      font-size: 11px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.05em;
    }
    .record-table tbody tr:nth-child(even) td {
      background: var(--table-row-even);
    }
    .record-table tbody tr:hover td {
      background: var(--table-row-hover);
    }
    .record-empty {
      border: 1px dashed var(--content-line-strong);
      padding: 10px;
      background: var(--content-panel-soft);
      font-size: 12px;
      color: var(--content-muted);
      border-radius: 14px;
    }
    .record-filter {
      display: flex;
      align-items: end;
      gap: 10px;
      margin-bottom: 12px;
      max-width: 340px;
    }
    .record-action-group {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      flex-wrap: nowrap;
    }
    .record-action-btn {
      padding: 5px 10px;
      font-size: 11.5px;
      font-weight: 600;
      border-radius: 8px;
      border: 1px solid var(--content-line-strong);
      background: var(--content-panel-soft);
      color: var(--content-text);
      cursor: pointer;
      white-space: nowrap;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      transition: background 0.15s ease, border-color 0.15s ease, opacity 0.15s ease;
    }
    .record-action-btn:hover {
      filter: brightness(1.08);
    }
    .record-btn-download {
      border-color: rgba(16, 185, 129, 0.45);
      background: rgba(16, 185, 129, 0.14);
      color: #059669;
    }
    [data-theme="dark"] .record-btn-download {
      color: #34d399;
    }
    .ev-check-col {
      width: 38px;
      text-align: center !important;
      padding: 6px !important;
    }
    .ev-row-check,
    #evSelectAllVisible {
      width: 16px;
      height: 16px;
      cursor: pointer;
      accent-color: #10b981;
      vertical-align: middle;
    }
    .ev-bulk-actions {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      margin-left: auto;
      flex-wrap: wrap;
    }
    .ev-bulk-download-btn {
      background: #10b981;
      border: 1px solid #10b981;
      color: #fff;
      padding: 0 14px;
      height: 38px;
      border-radius: 10px;
      font-weight: 600;
      font-size: 12.5px;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      transition: opacity 0.15s ease, filter 0.15s ease;
    }
    .ev-bulk-download-btn:hover:not(:disabled) {
      filter: brightness(1.06);
    }
    .ev-bulk-download-btn:disabled {
      opacity: 0.45;
      cursor: not-allowed;
    }
    .ev-bulk-clear-btn {
      height: 38px;
      padding: 0 12px;
      border-radius: 10px;
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
    }
    .record-toolbar {
      display: flex;
      align-items: end;
      gap: 10px;
      flex-wrap: wrap;
      margin-bottom: 12px;
    }
    .record-search {
      flex: 1 1 320px;
      max-width: 420px;
    }
    .record-date-filter {
      display: flex;
      align-items: end;
      gap: 8px;
      flex-wrap: wrap;
      max-height: 0;
      opacity: 0;
      overflow: hidden;
      transform: translateY(-8px);
      pointer-events: none;
      transition: max-height 0.24s ease, opacity 0.24s ease, transform 0.24s ease;
    }
    .record-date-filter.active {
      max-height: 120px;
      opacity: 1;
      transform: translateY(0);
      pointer-events: auto;
    }
    .record-date-filter input {
      margin-bottom: 0;
      min-width: 170px;
    }
    .record-date-toggle,
    .record-date-clear {
      align-self: end;
      white-space: nowrap;
    }
    .record-pagination {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      margin-top: 12px;
      flex-wrap: wrap;
    }
    .record-pagination-info {
      font-size: 12px;
      color: var(--content-muted);
    }
    .record-pagination-actions {
      display: flex;
      gap: 8px;
      align-items: center;
      flex-wrap: wrap;
    }
    .record-pagination button[disabled] {
      cursor: not-allowed;
      opacity: 0.5;
    }
    .record-page-jump {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 12px;
      color: var(--content-muted);
    }
    .record-page-jump input {
      width: 72px;
      margin-bottom: 0;
      padding: 8px 10px;
    }
  </style>
</head>
<body>
  <?php
  $isPendingPrintPreview = !empty($printScript) || !empty($nameplatePrintScript);
  $loadingId = 'appGlobalLoadingScreen';
  $loadingLabel = $isPendingPrintPreview ? 'Menyiapkan pratinjau cetak...' : 'Memuat...';
  $autoHideOnLoad = false;
  $loadingHidden = !$isPendingPrintPreview;
  $loadingDataPendingPrint = $isPendingPrintPreview;
  include __DIR__ . '/loading-swirling.php';
  ?>
  <script>
    (function () {
      var el = document.getElementById("appGlobalLoadingScreen");
      if (!el) return;
      try {
        var pending = sessionStorage.getItem("app_pending_swirl_loading");
        if (pending === "batch" || pending === "print") {
          el.classList.remove("is-hidden");
        }
      } catch (e) {}
    })();
  </script>
  <header class="studio-header">
    <!-- Row 1: Brand & Printer status -->
    <div class="studio-header-top">
      <a href="userview.php?menu=<?= $isOfflineMode ? 'custom' : 'pcb' ?>" class="studio-brand">
        <div class="studio-brand-icon">
          <img src="IMG/Print%20Barcode%20Studio.svg" alt="Print Barcode Studio" class="studio-brand-icon-img">
        </div>
        <span class="studio-brand-version">v2.4</span>
      </a>

      <!-- Header Right: Printer status & Theme Toggle -->
      <div class="studio-header-right">
        <div id="headerPrinterStatusBox" class="studio-printer-status-bar" title="Klik untuk Buka Pengaturan Printer">
          <div id="headerPrinterDot" class="studio-printer-dot"></div>
          <span id="headerPrinterStatusText">Printer: Zebra ZD420 (Ready) | Port: USB001</span>
        </div>
        <button type="button" id="themeToggleBtn" class="studio-theme-toggle" aria-label="Toggle Theme">
          <span id="themeToggleIcon">&#9728;&#65039;</span>
          <span id="themeToggleText">Light Mode</span>
        </button>
        <?php if ($isOfflineMode): ?>
        <a href="Logout1.php" class="studio-theme-toggle" style="text-decoration:none; border-color:rgba(248,113,113,0.45); color:#fecaca;" title="Keluar dari Mode Offline">
          <span>Keluar</span>
        </a>
        <?php endif; ?>
      </div>
    </div>

    <!-- Row 2: Horizontal Navigation Tabs Bar (Full Width Row) -->
    <div class="studio-nav-bar">
      <?php if ($isOfflineMode): ?>
      <a class="studio-nav-tab <?= ($menu === 'custom') ? 'active' : '' ?>" href="userview.php?menu=custom">Custom Print</a>
      <a class="studio-nav-tab <?= ($menu === 'canvas') ? 'active' : '' ?>" href="userview.php?menu=canvas">Canvas</a>
      <?php else: ?>
      <a class="studio-nav-tab <?= ($menu === 'pcb') ? 'active' : '' ?>" href="userview.php?menu=pcb">Print PCB Barcode</a>
      <a class="studio-nav-tab <?= ($menu === 'ev_charger') ? 'active' : '' ?>" href="userview.php?menu=ev_charger">EV Charge</a>
      <a class="studio-nav-tab <?= ($menu === 'ev_charger_sn') ? 'active' : '' ?>" href="userview.php?menu=ev_charger_sn">Print SN EV Charge</a>
      <a class="studio-nav-tab <?= ($menu === 'machine_id') ? 'active' : '' ?>" href="userview.php?menu=machine_id">Print ID Mesin</a>
      <a class="studio-nav-tab <?= ($menu === 'nameplate') ? 'active' : '' ?>" href="userview.php?menu=nameplate">Print Nameplate</a>
      <a class="studio-nav-tab <?= ($menu === 'record') ? 'active' : '' ?>" href="userview.php?menu=record">Record Print</a>
      <a class="studio-nav-tab <?= ($menu === 'custom') ? 'active' : '' ?>" href="userview.php?menu=custom">Custom Print</a>
      <a class="studio-nav-tab" href="db_setup.php">Database</a>
      <a class="studio-nav-tab studio-logout-tab" href="Logout1.php">Logout</a>
      <?php endif; ?>
    </div>

    <!-- Row 3: Printer & Mode Subbar -->
    <div class="studio-subbar">
      <div class="studio-subbar-left">
        <div id="headerPrinterSubDot" class="studio-printer-dot"></div>
        <span id="headerPrinterSubText">● Printer: Zebra ZD420 | Status: Connected | Port: USB001</span>
      </div>
      <div>
        <span class="studio-subbar-mode"><?= $isOfflineMode ? 'Offline Mode' : 'Operator Mode' ?></span>
      </div>
    </div>
  </header>
  <div class="app-shell studio-app-shell">
    <main class="main-content studio-main-wrap">
<?php if ($menu === 'pcb' || $menu === 'ev_charger'): ?>
        <?php
          $displayList = [];
          if (!empty($numbers)) {
              $displayList = $numbers;
          } elseif (!empty($unprintedNumbers)) {
              $displayList = $unprintedNumbers;
          } elseif (!empty($allNumbers)) {
              $displayList = $allNumbers;
          }
          $totalDisplayLabels = count($displayList);
          $displayWo = !empty($woBatch) ? $woBatch : ($selectedWO ?? '');
        ?>

        <div class="studio-grid-layout">
          <!-- LEFT COLUMN: Work Order & Batch Selection -->
          <div class="studio-col-left">

            <div class="studio-card">
              <div class="studio-card-title">
                <span>[1] SELEKSI WORK ORDER & BATCH</span>
              </div>

              <!-- Select Work Order -->
              <div class="studio-form-group">
                <label class="studio-label">Select Work Order</label>
                <select id="studioWoSelect" name="wo" class="studio-select" required>
                  <option value="">Choose a work order</option>
                  <?php
                  if ($woList) {
                      $woList->data_seek(0);
                      while ($wo = $woList->fetch_assoc()) {
                          $selWo = ($selectedWO === $wo['wo']) ? 'selected' : '';
                          echo "<option value='{$wo['wo']}' {$selWo}>{$wo['wo']}</option>";
                      }
                  }
                  ?>
                </select>
              </div>

              <!-- Select Batch -->
              <div class="studio-form-group" style="margin-top: 14px; margin-bottom: 0;">
                <label class="studio-label">Select Batch</label>
                <select id="studioBatchSelect" name="batch_id" class="studio-select" <?= empty($selectedWO) ? 'disabled' : '' ?>>
                  <option value=""><?= empty($selectedWO) ? 'Select Batch' : '-- Select Batch --' ?></option>
                  <?php
                  if (!empty($selectedWO)) {
                      $batchQuery = "SELECT * FROM {$pcbBatchTable} WHERE wo='" . $koneksi->real_escape_string($selectedWO) . "' ORDER BY id ASC";
                      $batchList = $koneksi->query($batchQuery);
                      while ($batchList && $batch = $batchList->fetch_assoc()) {
                          $id = (int) $batch['id'];
                          $sel = ($selectedBatchId == $id) ? 'selected' : '';
                          $label = htmlspecialchars($batch['nama_batch']);

                          if ($isEvChargerMenu) {
                              $statRes = $koneksi->query("SELECT COUNT(*) AS total_cnt, SUM(CASE WHEN is_printed = 1 THEN 1 ELSE 0 END) AS printed_cnt, SUM(CASE WHEN is_printed = 0 THEN 1 ELSE 0 END) AS unprinted_cnt FROM ev_charger_nomor_barcode WHERE batch_id=$id");
                              $statRow = $statRes ? $statRes->fetch_assoc() : null;
                              $tCnt = (int) ($statRow['total_cnt'] ?? 0);
                              $pCnt = (int) ($statRow['printed_cnt'] ?? 0);
                              $uCnt = (int) ($statRow['unprinted_cnt'] ?? 0);
                              if ($tCnt > 0 && $uCnt === 0) {
                                  $label .= ' (Selesai - Sudah Di-Record)';
                              } elseif ($pCnt > 0) {
                                  $label .= " (Sisa {$uCnt}/{$tCnt})";
                              } else {
                                  $label .= " ({$tCnt} nomor)";
                              }
                          } else {
                              $checkBatchPrint = $koneksi->query("SELECT COUNT(*) as cnt FROM {$pcbPrintLogTable} WHERE batch_id=$id");
                              $batchPrintRow = $checkBatchPrint ? $checkBatchPrint->fetch_assoc() : null;
                              if ($batchPrintRow && $batchPrintRow['cnt'] > 0) {
                                  $label .= ' (Sudah Di-Record)';
                              }
                          }
                          echo "<option value='{$id}' {$sel}>{$label}</option>";
                      }
                  }
                  ?>
                </select>
              </div>

              <?php if (!empty($selectedWO)): ?>
                <div style="margin-top: 14px; display: flex; justify-content: flex-end;">
                  <button type="button" onclick="openExcelExportModal('<?= $isEvChargerMenu ? 'ev_charger' : 'pcb' ?>', '<?= htmlspecialchars($selectedWO) ?>')" style="font-size: 11px; background: transparent; border: 1px solid var(--studio-card-border); color: var(--studio-text-muted); border-radius: 4px; padding: 4px 8px; cursor: pointer;">
                    &#128196; Download Excel WO
                  </button>
                </div>
              <?php endif; ?>
            </div>

            <!-- Operator Notice / Info Card -->
            <div class="studio-card" style="font-size: 12px; color: var(--studio-text-muted); line-height: 1.5;">
              <strong style="color: var(--studio-text); display: block; margin-bottom: 4px;">Informasi Operator:</strong>
              Pilih nomor Work Order dan Batch untuk memuat daftar barcode yang siap dicetak. Klik tombol <strong>CETAK SEKARANG [Enter]</strong> atau tekan tombol Enter untuk langsung mencetak label.
            </div>

          </div>

          <!-- RIGHT COLUMN: PREVIEW BARCODE CANVAS & ACTIONS -->
          <div class="studio-col-right">
            <div class="studio-card studio-preview-card">
              <div class="studio-preview-header">
                <div class="studio-preview-title">PREVIEW BARCODE</div>
                <div class="studio-preview-total" id="studioPreviewTotalText">
                  <?php if (!empty($isPrinted)): ?>
                    <span style="color: #f87171; font-weight: 700;">&#128274; Sudah Di-Record (Hanya Admin)</span>
                  <?php else: ?>
                    Total: <?= $totalDisplayLabels ?> Labels (<?= $totalDisplayLabels > 0 ? 'Ready' : 'Pilih Batch' ?>)
                  <?php endif; ?>
                </div>
              </div>

              <!-- Scrollable Canvas (3x3 Sticker Sheet Preview: 9 Awal & 9 Akhir) -->
              <div class="studio-preview-canvas" id="studioPreviewCanvas"></div>

              <?php if (!empty($isPrinted)): ?>
                <div class="warning-msg" style="margin-top: 12px; padding: 12px 14px; border-radius: 8px; background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.45); color: #f87171; font-size: 13px; font-weight: 600;">
                  &#128274; <?= $isEvChargerMenu
                    ? 'Batch EV Charger ini sudah selesai di-print &amp; di-record ke database seluruhnya. User biasa tidak dapat mencetak ulang (hanya Admin).'
                    : 'Batch ini sudah di-record ke database dan tidak dapat di-print ulang oleh user biasa. Hanya Admin yang dapat mencetak ulang.' ?>
                </div>
                <div class="studio-preview-actions">
                  <button type="button" id="btnStudioPrintNow" class="studio-btn-execute" disabled style="opacity: 0.45; cursor: not-allowed; filter: grayscale(0.6);" title="Sudah di-record ke database — Hanya Admin yang bisa cetak ulang">
                    &#128274; SUDAH DI-RECORD (TERKUNCI)
                  </button>
                  <button type="button" id="btnStudioCancel" class="studio-btn-action">
                    Batal
                  </button>
                  <button type="button" id="btnStudioPrinterSettings" class="studio-btn-action">
                    Pengaturan Printer [F12]
                  </button>
                </div>
              <?php else: ?>
              <!-- Form Print & Custom Text Section -->
              <form id="printForm" method="POST" data-is-printed="0" data-is-ev="<?= $isEvChargerMenu ? '1' : '0' ?>" style="margin-top: 12px;">
                <input type="hidden" name="menu" value="<?= htmlspecialchars($menu) ?>">
                <input type="hidden" name="batch_id" value="<?= (int)($selectedBatchId ?? 0) ?>">
                <input type="hidden" name="wo" value="<?= htmlspecialchars($woBatch ?? '') ?>">
                <input type="hidden" name="start" value="<?= htmlspecialchars($start ?? '') ?>">
                <input type="hidden" name="end" value="<?= htmlspecialchars($end ?? '') ?>">
                <input type="hidden" name="<?= $isEvChargerMenu ? 'print_ev_charger' : 'print' ?>" value="1">
                <input type="hidden" name="record_batch" id="recordBatchChoice" value="0">

                <?php if ($isEvChargerMenu && $selectedBatchId): ?>
                  <!-- Custom Range for EV Charger -->
                  <div style="margin-bottom: 12px; padding: 10px 14px; border-radius: 6px; background: var(--studio-inner-bg); border: 1px solid var(--studio-inner-border);">
                    <label style="font-weight: 600; font-size: 12.5px; margin-bottom: 6px; display: block; color: var(--studio-text);">Custom Range Print EV Charger</label>
                    <?php if (!empty($printedCount) && $printedCount > 0): ?>
                      <div style="margin-bottom: 8px; padding: 6px 10px; border-radius: 5px; background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.35); color: #fbbf24; font-size: 11.5px;">
                        &#9888;&#65039; <strong><?= (int) $printedCount ?></strong> nomor sudah di-record (terkunci untuk user biasa). Sisa tersedia: <strong><?= (int) $unprintedCount ?></strong> nomor (<?= htmlspecialchars($defaultEvStart ?? '') ?> s/d <?= htmlspecialchars($defaultEvEnd ?? '') ?>).
                      </div>
                    <?php endif; ?>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 8px;">
                      <div>
                        <label class="studio-label" style="font-size: 11px;">Nomor Awal Print</label>
                        <input type="text" name="ev_start_number" id="evStartNumber" class="studio-input" value="<?= htmlspecialchars($defaultEvStart ?? '') ?>" required>
                      </div>
                      <div>
                        <label class="studio-label" style="font-size: 11px;">Nomor Akhir Print</label>
                        <input type="text" name="ev_end_number" id="evEndNumber" class="studio-input" value="<?= htmlspecialchars($defaultEvEnd ?? '') ?>" required>
                      </div>
                      <div>
                        <label class="studio-label" style="font-size: 11px;">Quantity</label>
                        <input type="number" name="ev_print_qty" id="evPrintQty" class="studio-input" min="1" max="<?= max(1, $unprintedCount ?? 1) ?>" value="<?= $defaultEvQty ?? 1 ?>" required>
                      </div>
                    </div>
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 6px; margin-top: 8px;">
                      <div style="font-size: 11px; color: var(--studio-text-muted);">
                        Estimasi: <strong id="evSheetsEstimate" style="color: var(--studio-accent-cyan);"><?= (int) ceil(($defaultEvQty ?? 1) / 9) ?> Lembar</strong> (9 barcode/lembar)
                      </div>
                      <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                        <?php if (!empty($unprintedCount) && $unprintedCount > 0): ?>
                          <button type="button" id="btnEvQuickAll" class="studio-btn" style="height: 26px; padding: 0 8px; font-size: 11px;">Cetak Sisa (<?= $unprintedCount ?>)</button>
                        <?php endif; ?>
                        <button type="button" id="btnEvQuickHalfSet" class="studio-btn" style="height: 26px; padding: 0 8px; font-size: 11px;">Setengah Set (20 Pcs)</button>
                        <button type="button" id="btnEvQuickSet" class="studio-btn" style="height: 26px; padding: 0 8px; font-size: 11px;">1 Set (40 Pcs)</button>
                        <button type="button" id="btnEvQuick2Set" class="studio-btn" style="height: 26px; padding: 0 8px; font-size: 11px;">2 Set (80 Pcs)</button>
                      </div>
                    </div>
                  </div>
                <?php endif; ?>

                <!-- Custom Text Selection Row (Type Meter & Date) -->
                <?php if ($isEvChargerMenu): ?>
                  <div class="studio-custom-text-wo-wrap">
                <?php endif; ?>
                <div class="studio-custom-text-box">
                  <label class="studio-label" for="<?= $isEvChargerMenu ? 'evTypeNameSelect' : 'typeMeterSelect' ?>" style="font-weight: 600; font-size: 12.5px; margin-bottom: 6px; color: var(--studio-text);">Custom Text</label>
                  <div class="studio-custom-text-row">
                    <?php if ($isEvChargerMenu): ?>
                      <select id="evTypeNameSelect" name="ev_type_name" class="studio-select" required>
                        <option value=""><?= empty($evTypeOptions) ? 'Belum ada custom text EV' : 'Pilih Custom Text EV' ?></option>
                        <?php foreach ($evTypeOptions as $evTypeOption): ?>
                          <option value="<?= htmlspecialchars($evTypeOption) ?>" <?= (isset($woBatch) && $woBatch === $evTypeOption) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($evTypeOption) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    <?php else: ?>
                      <select id="typeMeterSelect" name="type_meter" class="studio-select" required>
                        <option value=""><?= empty($typeMeterOptions) ? 'Belum ada Type Meter' : 'Pilih Type Meter' ?></option>
                        <?php foreach ($typeMeterOptions as $typeMeterOption): ?>
                          <option value="<?= htmlspecialchars($typeMeterOption) ?>">
                            <?= htmlspecialchars($typeMeterOption) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    <?php endif; ?>
                    <input type="date" id="printDateInput" name="date" class="studio-input" value="<?= date('Y-m-d') ?>" required>
                  </div>
                </div>
                <?php if ($isEvChargerMenu): ?>
                  <div class="studio-custom-text-box studio-manual-wo-box">
                    <label class="studio-label" for="evManualWoInput" style="font-weight: 600; font-size: 12.5px; margin-bottom: 6px; color: var(--studio-text);">No. Work Order</label>
                    <input type="text" id="evManualWoInput" name="ev_manual_wo" class="studio-input" placeholder="Masukkan No. Work Order" maxlength="100" autocomplete="off">
                  </div>
                  </div>
                <?php endif; ?>

                <!-- Bottom Actions Bar -->
                <div class="studio-preview-actions">
                  <button type="submit" id="btnStudioPrintNow" class="studio-btn-execute" <?= empty($selectedBatchId) ? 'title="Pilih Batch Terlebih Dahulu"' : '' ?>>
                    CETAK SEKARANG [Enter]
                  </button>
                  <button type="button" id="btnStudioCancel" class="studio-btn-action">
                    Batal
                  </button>
                  <button type="button" id="btnStudioPrinterSettings" class="studio-btn-action">
                    Pengaturan Printer [F12]
                  </button>
                </div>

                <!-- Hidden trigger button for JS -->
                <button type="button" id="printBtn" style="display: none;">Print</button>
              </form>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div id="recordConfirmModal" class="modal" style="display: none;">
          <div class="modal-content">
            <h3 id="recordConfirmTitle">Konfirmasi Record</h3>
            <p id="recordConfirmMessage">Record batch ini ke database sebelum cetak?</p>
            <div class="modal-actions">
              <button type="button" id="recordConfirmYes">Ya</button>
              <button type="button" id="recordConfirmNo">Tidak</button>
            </div>
          </div>
        </div>

        <script>
          (function () {
            // 1. Render Sticker-Sheet Preview (First 9 & Last 9)
            var actualList = <?= json_encode(array_values($displayList ?? [])) ?>;
            var studioPreviewCtrl = null;
            if (typeof window.bindStudioStickerPreview === "function") {
              studioPreviewCtrl = window.bindStudioStickerPreview({
                numbers: actualList,
                isEv: <?= $isEvChargerMenu ? 'true' : 'false' ?>,
                batchLabel: <?= json_encode((string) ($pcbBatchLabel ?? 'Batch')) ?>,
                isLocked: <?= !empty($isPrinted) ? 'true' : 'false' ?>
              });
            }

            // 2. Print Dialog Flow
            var printForm = document.getElementById("printForm");
            var printBtn = document.getElementById("printBtn");
            var studioPrintBtn = document.getElementById("btnStudioPrintNow");
            var recordModal = document.getElementById("recordConfirmModal");
            var recordField = document.getElementById("recordBatchChoice");
            var yesBtn = document.getElementById("recordConfirmYes");
            var noBtn = document.getElementById("recordConfirmNo");

            function triggerPrintFlow(e) {
              if (e && e.preventDefault) e.preventDefault();
              if (!printForm) return;
              if (printForm.dataset.isPrinted === "1") {
                alert("Batch ini sudah di-record ke database dan tidak dapat di-print ulang oleh user biasa. Hanya Admin yang dapat mencetak ulang.");
                return;
              }
              var batchId = printForm.querySelector("input[name='batch_id']").value;
              if (!batchId || batchId === "0") {
                alert("Silakan pilih Work Order dan Batch terlebih dahulu sebelum mencetak.");
                var batchSelect = document.getElementById("studioBatchSelect");
                if (batchSelect) batchSelect.focus();
                return;
              }
              var isEv = printForm.dataset.isEv === "1";
              if (isEv) {
                var evSel = document.getElementById("evTypeNameSelect");
                if (evSel && !evSel.value) {
                  alert("Silakan pilih Custom Text EV terlebih dahulu.");
                  evSel.focus();
                  return;
                }
              } else {
                var tmSel = document.getElementById("typeMeterSelect");
                if (tmSel && !tmSel.value) {
                  alert("Silakan pilih Type Meter pada Custom Text terlebih dahulu.");
                  tmSel.focus();
                  return;
                }
              }
              if (recordModal) {
                recordModal.style.display = "block";
              } else {
                if (typeof window.showAppLoadingScreen === "function") {
                  window.showAppLoadingScreen("Menyiapkan pratinjau cetak...", "print");
                }
                printForm.submit();
              }
            }

            if (studioPrintBtn) {
              studioPrintBtn.addEventListener("click", triggerPrintFlow);
            }
            if (printBtn) {
              printBtn.addEventListener("click", triggerPrintFlow);
            }

            if (yesBtn && recordField && printForm) {
              yesBtn.addEventListener("click", function () {
                recordField.value = "1";
                recordModal.style.display = "none";
                if (typeof window.showAppLoadingScreen === "function") {
                  window.showAppLoadingScreen("Menyiapkan pratinjau cetak...", "print");
                }
                printForm.submit();
              });
            }
            if (noBtn && recordField && printForm) {
              noBtn.addEventListener("click", function () {
                recordField.value = "0";
                recordModal.style.display = "none";
                if (typeof window.showAppLoadingScreen === "function") {
                  window.showAppLoadingScreen("Menyiapkan pratinjau cetak...", "print");
                }
                printForm.submit();
              });
            }
            <?php if ($isEvChargerMenu && $selectedBatchId): ?>
            if (typeof window.initEvChargerRange === "function") {
              window.initEvChargerRange({
                allNumbers: <?= json_encode(array_values($allNumbers ?? [])) ?>,
                unprintedNumbers: <?= json_encode(array_values($unprintedNumbers ?? [])) ?>,
                allowPrinted: false,
                onRangeChange: function (selectedNumbers) {
                  if (studioPreviewCtrl) {
                    studioPreviewCtrl.updateNumbers(selectedNumbers);
                  }
                }
              });
            }
            <?php endif; ?>
          })();
        </script>
      <?php elseif ($menu === 'nameplate'): ?>
        <?php
          $totalNpDisplayLabels = count($nameplateNumbers);
        ?>

        <div class="studio-grid-layout">
          <!-- LEFT COLUMN: Work Order & Batch Selection (Matching Print PCB Barcode Operator UI) -->
          <div class="studio-col-left">

            <div class="studio-card">
              <div class="studio-card-title">
                <span>[1] SELEKSI WORK ORDER &amp; BATCH</span>
              </div>

              <!-- Select Work Order -->
              <div class="studio-form-group">
                <label class="studio-label">Select Work Order</label>
                <select id="studioNpWoSelect" name="wo_np" class="studio-select" required>
                  <option value="">Choose a work order</option>
                  <?php
                  $woListNameplatePrint = $koneksi->query("SELECT DISTINCT wo FROM nameplate_batch ORDER BY wo ASC");
                  while ($woListNameplatePrint && $woNp = $woListNameplatePrint->fetch_assoc()) {
                      $woNpVal = htmlspecialchars($woNp['wo']);
                      $selWoNp = ($selectedWONameplate === $woNp['wo']) ? 'selected' : '';
                      echo "<option value='{$woNpVal}' {$selWoNp}>{$woNpVal}</option>";
                  }
                  ?>
                </select>
              </div>

              <!-- Select Batch -->
              <div class="studio-form-group" style="margin-top: 14px; margin-bottom: 0;">
                <label class="studio-label">Select Batch</label>
                <select id="studioNpBatchSelect" name="batch_id_np" class="studio-select" <?= empty($selectedWONameplate) ? 'disabled' : '' ?>>
                  <option value=""><?= empty($selectedWONameplate) ? 'Select Batch' : '-- Select Batch --' ?></option>
                  <?php
                  if (!empty($selectedWONameplate)) {
                      $safeWoNp = $koneksi->real_escape_string($selectedWONameplate);
                      $batchNameplateList = $koneksi->query("SELECT * FROM nameplate_batch WHERE wo='$safeWoNp' ORDER BY id ASC");
                      while ($batchNameplateList && $batchNp = $batchNameplateList->fetch_assoc()) {
                          $idNp = (int) $batchNp['id'];
                          $selNp = ($selectedBatchIdNameplate === $idNp) ? 'selected' : '';
                          $labelNp = htmlspecialchars($batchNp['nama_batch']);
                          $checkNpPrinted = $koneksi->query("SELECT COUNT(*) AS cnt FROM nameplate_log_print WHERE batch_id=$idNp");
                          $rowNpPrinted = $checkNpPrinted ? $checkNpPrinted->fetch_assoc() : ['cnt' => 0];
                          if ((int) ($rowNpPrinted['cnt'] ?? 0) > 0) {
                              $labelNp .= ' (Sudah Di-Record)';
                          }
                          echo "<option value='{$idNp}' {$selNp}>{$labelNp}</option>";
                      }
                  }
                  ?>
                </select>
              </div>

              <?php if (!empty($selectedWONameplate)): ?>
                <div style="margin-top: 14px; display: flex; justify-content: flex-end;">
                  <button type="button" onclick="openExcelExportModal('nameplate', '<?= htmlspecialchars($selectedWONameplate) ?>')" style="font-size: 11px; background: transparent; border: 1px solid var(--studio-card-border); color: var(--studio-text-muted); border-radius: 4px; padding: 4px 8px; cursor: pointer;">
                    &#128196; Download Excel WO
                  </button>
                </div>
              <?php endif; ?>
            </div>

            <!-- Operator Notice / Info Card -->
            <div class="studio-card" style="font-size: 12px; color: var(--studio-text-muted); line-height: 1.5;">
              <strong style="color: var(--studio-text); display: block; margin-bottom: 4px;">Informasi Operator:</strong>
              Pilih nomor Work Order dan Batch untuk memuat daftar barcode nameplate yang siap dicetak. Klik tombol <strong>CETAK SEKARANG [Enter]</strong> atau tekan tombol Enter untuk langsung mencetak label.
            </div>

          </div>

          <!-- RIGHT COLUMN: PREVIEW BARCODE CANVAS & ACTIONS -->
          <div class="studio-col-right">
            <div class="studio-card studio-preview-card">
              <div class="studio-preview-header">
                <div class="studio-preview-title">PREVIEW BARCODE</div>
                <div class="studio-preview-total" id="studioNpPreviewTotalText">
                  <?php if (!empty($isNameplateRecorded)): ?>
                    <span style="color: #f87171; font-weight: 700;">&#128274; Sudah Di-Record (Hanya Admin)</span>
                  <?php else: ?>
                    Total: <?= $totalNpDisplayLabels > 0 ? $totalNpDisplayLabels : 1000 ?> Labels (Ready)
                  <?php endif; ?>
                </div>
              </div>

              <!-- Scrollable Canvas -->
              <div class="studio-preview-canvas" id="studioPreviewCanvas">
                <div class="nameplate-preview-grid studio-np-grid" id="studioNameplateGrid"></div>
              </div>

              <?php if (!empty($isNameplateRecorded)): ?>
                <div class="warning-msg" style="margin-top: 12px; padding: 12px 14px; border-radius: 8px; background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.45); color: #f87171; font-size: 13px; font-weight: 600;">
                  &#128274; Batch nameplate ini sudah di-record ke database dan tidak dapat di-print ulang oleh user biasa. Hanya Admin yang dapat mencetak ulang.
                </div>
                <div class="studio-preview-actions">
                  <button type="button" id="btnStudioPrintNow" class="studio-btn-execute" disabled style="opacity: 0.45; cursor: not-allowed; filter: grayscale(0.6);" title="Sudah di-record ke database — Hanya Admin yang bisa cetak ulang">
                    &#128274; SUDAH DI-RECORD (TERKUNCI)
                  </button>
                  <button type="button" id="btnStudioCancel" class="studio-btn-action">
                    Batal
                  </button>
                  <button type="button" id="btnStudioPrinterSettings" class="studio-btn-action">
                    Pengaturan Printer [F12]
                  </button>
                </div>
              <?php else: ?>
                <!-- Form Print & Production Date Section -->
                <form id="nameplatePrintForm" method="POST" data-is-recorded="0" style="margin-top: 12px;">
                  <input type="hidden" name="menu" value="nameplate">
                  <input type="hidden" name="wo_np" value="<?= htmlspecialchars($selectedWONameplate) ?>">
                  <input type="hidden" name="batch_id_np" value="<?= (int) ($selectedBatchIdNameplate ?? 0) ?>">
                  <input type="hidden" name="print_nameplate" value="1">
                  <input type="hidden" name="record_nameplate" id="nameplateRecordChoice" value="0">

                  <!-- Production Date Selection Row -->
                  <div class="studio-custom-text-box">
                    <label class="studio-label" for="npProdDateInput" style="font-weight: 600; font-size: 12.5px; margin-bottom: 6px; color: var(--studio-text);">Tanggal Produksi</label>
                    <div class="studio-custom-text-row">
                      <div class="studio-np-prod-info">
                        <span>Label: <strong id="npLiveProdLabel">Produksi : <?= htmlspecialchars($nameplateProductionLabel) ?></strong></span>
                        <span>QR: <strong id="npLiveQrPrefix">PLN021900005020<?= htmlspecialchars($nameplateYear2) ?>...</strong></span>
                      </div>
                      <input type="date" id="npProdDateInput" name="prod_date_np" class="studio-input" value="<?= htmlspecialchars($productionDateNameplate) ?>" required>
                    </div>
                  </div>

                  <!-- Bottom Actions Bar -->
                  <div class="studio-preview-actions">
                    <button type="submit" id="btnStudioPrintNow" class="studio-btn-execute" <?= empty($selectedBatchIdNameplate) ? 'title="Pilih Batch Terlebih Dahulu"' : '' ?>>
                      CETAK SEKARANG [Enter]
                    </button>
                    <button type="button" id="btnStudioCancel" class="studio-btn-action">
                      Batal
                    </button>
                    <button type="button" id="btnStudioPrinterSettings" class="studio-btn-action">
                      Pengaturan Printer [F12]
                    </button>
                  </div>

                  <!-- Hidden trigger button for studio-ui.js Enter shortcut -->
                  <button type="button" id="printBtn" style="display: none;">Print</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div id="nameplateConfirmModal" class="modal" style="display: none;">
          <div class="modal-content">
            <h3>Konfirmasi Record</h3>
            <p>Record batch ini ke database sebelum cetak?</p>
            <div class="modal-actions">
              <button type="button" id="nameplateConfirmYes">Ya</button>
              <button type="button" id="nameplateConfirmNo">Tidak</button>
            </div>
          </div>
        </div>

        <script>
          (function () {
            // 1. Progressive Nameplate Preview Rendering & Live Production Date Sync
            var npActualList = <?= json_encode(array_values($nameplateNumbers)) ?>;
            var sampleNpList = [
              "86021800001", "86021800002", "86021800003", "86021800004",
              "86021800005", "86021800006", "86021800007", "86021800008"
            ];
            var activeNpSource = (npActualList && npActualList.length > 0) ? npActualList : sampleNpList;
            var gridEl = document.getElementById("studioNameplateGrid");
            var canvasEl = document.getElementById("studioPreviewCanvas");
            var prodDateInput = document.getElementById("npProdDateInput");
            var liveProdLabelEl = document.getElementById("npLiveProdLabel");
            var liveQrPrefixEl = document.getElementById("npLiveQrPrefix");
            var renderedCount = 0;
            var chunkSize = 24;

            function escapeNpHtml(s) {
              return String(s == null ? "" : s)
                .replace(/&/g, "&amp;")
                .replace(/</g, "&lt;")
                .replace(/>/g, "&gt;")
                .replace(/"/g, "&quot;");
            }

            function formatSerialSpans(raw) {
              var digits = String(raw || "").replace(/\D+/g, "");
              if (!digits) return "<span>" + escapeNpHtml(raw) + "</span>";
              var groups = [2, 4, 4];
              var parts = [];
              var cursor = 0;
              for (var g = 0; g < groups.length; g++) {
                if (digits.length <= cursor) break;
                parts.push(digits.substr(cursor, groups[g]));
                cursor += groups[g];
              }
              if (digits.length > cursor) {
                parts.push(digits.substr(cursor));
              }
              return parts.map(function (p) { return "<span>" + escapeNpHtml(p) + "</span>"; }).join("");
            }

            function getProdMeta() {
              var val = (prodDateInput && prodDateInput.value) ? prodDateInput.value : "<?= htmlspecialchars($productionDateNameplate) ?>";
              var m = val.match(/^(\d{4})-(\d{2})-(\d{2})$/);
              if (m) {
                return { label: m[2] + "-" + m[1].slice(-2), year2: m[1].slice(-2) };
              }
              return { label: "<?= htmlspecialchars($nameplateProductionLabel) ?>", year2: "<?= htmlspecialchars($nameplateYear2) ?>" };
            }

            function appendNpChunk() {
              if (!gridEl || renderedCount >= activeNpSource.length) return;
              var meta = getProdMeta();
              var endIdx = Math.min(renderedCount + chunkSize, activeNpSource.length);
              var frag = document.createDocumentFragment();
              var newCards = [];

              for (var i = renderedCount; i < endIdx; i++) {
                var num = String(activeNpSource[i]);
                var qrPayload = "PLN021900005020" + meta.year2 + num;
                var card = document.createElement("div");
                card.className = "nameplate-card";
                card.setAttribute("data-np-num", num);
                card.innerHTML =
                  '<div class="np-body">' +
                    '<div class="np-barcode">' +
                      '<div class="np-meta">' +
                        '<div class="np-meta-text hd-text" data-align="left" data-text="Produksi : ' + escapeNpHtml(meta.label) + '"></div>' +
                      '</div>' +
                      '<svg id="np_studio_bc_' + i + '"></svg>' +
                      '<div class="np-number">' + formatSerialSpans(num) + '</div>' +
                    '</div>' +
                    '<div class="np-qr-wrap">' +
                      '<div class="np-qr-label hd-text" data-align="right" data-text="Garansi 5 Tahun"></div>' +
                      '<svg class="np-qr" data-qr="' + escapeNpHtml(qrPayload) + '" aria-label="QR"></svg>' +
                    '</div>' +
                  '</div>';
                frag.appendChild(card);
                newCards.push({ idx: i, num: num, el: card });
              }

              gridEl.appendChild(frag);
              renderedCount = endIdx;

              for (var k = 0; k < newCards.length; k++) {
                var item = newCards[k];
                try {
                  JsBarcode("#np_studio_bc_" + item.idx, item.num, {
                    format: "CODE128",
                    displayValue: false,
                    height: 42,
                    width: 3.0,
                    margin: 0
                  });
                  var svgEl = document.getElementById("np_studio_bc_" + item.idx);
                  if (svgEl) {
                    svgEl.setAttribute("shape-rendering", "crispEdges");
                    svgEl.setAttribute("vector-effect", "non-scaling-stroke");
                  }
                } catch (e) {}

                if (window.OfflineTextRenderer && typeof window.OfflineTextRenderer.renderAll === "function") {
                  window.OfflineTextRenderer.renderAll(item.el, ".hd-text[data-text]");
                }
                if (window.QRCodeRuntime && typeof window.QRCodeRuntime.renderAll === "function") {
                  window.QRCodeRuntime.renderAll(item.el, ".np-qr[data-qr]");
                } else if (window.OfflineQRCode && typeof window.OfflineQRCode.renderAll === "function") {
                  window.OfflineQRCode.renderAll(".np-qr[data-qr]");
                }
              }
            }

            appendNpChunk();

            if (canvasEl) {
              canvasEl.addEventListener("scroll", function () {
                if (renderedCount >= activeNpSource.length) return;
                if (canvasEl.scrollTop + canvasEl.clientHeight >= canvasEl.scrollHeight - 180) {
                  appendNpChunk();
                }
              });
            }

            if (prodDateInput) {
              prodDateInput.addEventListener("change", function () {
                var meta = getProdMeta();
                if (liveProdLabelEl) liveProdLabelEl.textContent = "Produksi : " + meta.label;
                if (liveQrPrefixEl) liveQrPrefixEl.textContent = "PLN021900005020" + meta.year2 + "...";
                if (!gridEl) return;
                gridEl.querySelectorAll(".nameplate-card").forEach(function (card) {
                  var num = card.getAttribute("data-np-num") || "";
                  var metaTextEl = card.querySelector(".np-meta-text");
                  if (metaTextEl) {
                    metaTextEl.setAttribute("data-text", "Produksi : " + meta.label);
                  }
                  var qrEl = card.querySelector(".np-qr");
                  if (qrEl) {
                    qrEl.setAttribute("data-qr", "PLN021900005020" + meta.year2 + num);
                  }
                });
                if (window.OfflineTextRenderer && typeof window.OfflineTextRenderer.renderAll === "function") {
                  window.OfflineTextRenderer.renderAll(gridEl, ".np-meta-text[data-text]");
                }
                if (window.QRCodeRuntime && typeof window.QRCodeRuntime.renderAll === "function") {
                  window.QRCodeRuntime.renderAll(gridEl, ".np-qr[data-qr]");
                }
              });
            }

            // 2. Print Dialog & Record Modal Flow
            var printForm = document.getElementById("nameplatePrintForm");
            var printBtn = document.getElementById("printBtn");
            var studioPrintBtn = document.getElementById("btnStudioPrintNow");
            var modal = document.getElementById("nameplateConfirmModal");
            var recordField = document.getElementById("nameplateRecordChoice");
            var yesBtn = document.getElementById("nameplateConfirmYes");
            var noBtn = document.getElementById("nameplateConfirmNo");

            function triggerNpPrintFlow(e) {
              if (e && e.preventDefault) e.preventDefault();
              if (!printForm) return;
              if (printForm.dataset.isRecorded === "1") {
                alert("Batch nameplate ini sudah di-record ke database dan tidak dapat di-print ulang oleh user biasa. Hanya Admin yang dapat mencetak ulang.");
                return;
              }
              var batchId = printForm.querySelector("input[name='batch_id_np']").value;
              if (!batchId || batchId === "0") {
                alert("Silakan pilih Work Order dan Batch Nameplate terlebih dahulu sebelum mencetak.");
                var batchSelect = document.getElementById("studioNpBatchSelect");
                if (batchSelect) batchSelect.focus();
                return;
              }
              if (typeof printForm.reportValidity === "function" && !printForm.reportValidity()) {
                return;
              }
              if (modal) {
                modal.style.display = "block";
              } else {
                if (typeof window.showAppLoadingScreen === "function") {
                  window.showAppLoadingScreen("Menyiapkan pratinjau cetak...", "print");
                }
                printForm.submit();
              }
            }

            if (studioPrintBtn) studioPrintBtn.addEventListener("click", triggerNpPrintFlow);
            if (printBtn) printBtn.addEventListener("click", triggerNpPrintFlow);

            if (yesBtn && recordField && printForm) {
              yesBtn.addEventListener("click", function () {
                recordField.value = "1";
                modal.style.display = "none";
                if (typeof window.showAppLoadingScreen === "function") {
                  window.showAppLoadingScreen("Menyiapkan pratinjau cetak...", "print");
                }
                printForm.submit();
              });
            }

            if (noBtn && recordField && printForm) {
              noBtn.addEventListener("click", function () {
                recordField.value = "0";
                modal.style.display = "none";
                if (typeof window.showAppLoadingScreen === "function") {
                  window.showAppLoadingScreen("Menyiapkan pratinjau cetak...", "print");
                }
                printForm.submit();
              });
            }
          })();
        </script>
      <?php elseif ($menu === 'custom'): ?>
        <div class="topbar">
          <h1>Custom Print</h1>
          <p>Halaman untuk mencetak barcode atau teks dengan format kustom secara bebas.</p>
        </div>

        <div class="card">
          <div class="step-title">
            <span class="icon">1</span>
            Konfigurasi Label Kustom
          </div>
          <form id="customPrintForm" method="POST" style="margin-bottom: 0;">
            <input type="hidden" name="menu" value="custom">
            
            <div style="margin-bottom: 20px;">
              <label for="customLabelType" style="display:block; margin-bottom:8px; font-weight:500;">Pilih Format Layout</label>
              <select id="customLabelType" name="custom_layout" onchange="updateCopyCountConstraint()">
                <option value="pcb">Layout PCB / EV Charger (Grid 3x3, Size 79.95 x 34.03 mm)</option>
                <option value="nameplate">Layout Nameplate (Grid 1x2, Size 97.97 x 16.02 mm)</option>
                <option value="ke_modem">Layout Ke Modem (Grid 1x2 @ 3 Sub-label, Size 97.97 x 16.02 mm)</option>
                <option value="custom_size">Layout Kustom (Ukuran Kustom dalam mm)</option>
              </select>
            </div>

            <div id="customSizeInputs" style="display: none; margin-bottom: 20px; border: 1px solid var(--line-strong); padding: 16px; border-radius: 8px; background: rgba(0,0,0,0.02);">
              <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; margin-bottom: 12px;">
                <div>
                  <label for="customLabelWidth" style="display:block; margin-bottom:6px; font-weight:500;">Lebar Label (mm)</label>
                  <input type="number" id="customLabelWidth" name="custom_width" value="50" min="5" step="0.1" oninput="updateCustomPreview()" style="width:100%; border:1px solid var(--line-strong); border-radius:6px; padding:8px 12px; background:var(--card);">
                </div>
                <div>
                  <label for="customLabelHeight" style="display:block; margin-bottom:6px; font-weight:500;">Tinggi Label (mm)</label>
                  <input type="number" id="customLabelHeight" name="custom_height" value="25" min="5" step="0.1" oninput="updateCustomPreview()" style="width:100%; border:1px solid var(--line-strong); border-radius:6px; padding:8px 12px; background:var(--card);">
                </div>
              </div>
              <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px;">
                <div>
                  <label for="customLabelCols" style="display:block; margin-bottom:6px; font-weight:500;">Jumlah Kolom</label>
                  <input type="number" id="customLabelCols" name="custom_cols" value="1" min="1" step="1" oninput="updateCustomPreview()" style="width:100%; border:1px solid var(--line-strong); border-radius:6px; padding:8px 12px; background:var(--card);">
                </div>
                <div>
                  <label for="customLabelRows" style="display:block; margin-bottom:6px; font-weight:500;">Jumlah Baris</label>
                  <input type="number" id="customLabelRows" name="custom_rows" value="1" min="1" step="1" oninput="updateCustomPreview()" style="width:100%; border:1px solid var(--line-strong); border-radius:6px; padding:8px 12px; background:var(--card);">
                </div>
              </div>
            </div>

            <div style="margin-bottom: 20px; display: flex; align-items: center;">
              <input type="checkbox" id="customGenerateBarcode" name="generate_barcode" checked onchange="updateCustomPreview()" style="width: auto; height: auto; margin-right: 8px; cursor: pointer;">
              <label for="customGenerateBarcode" style="margin-bottom: 0; display: inline-block; cursor: pointer; font-weight:500;">Generate Barcode dari teks utama</label>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin-bottom: 16px;">
              <div>
                <label for="customMainTextarea" style="display:block; margin-bottom:8px; font-weight:500;">Generate Barcode / Teks Utama</label>
                <textarea id="customMainTextarea" name="custom_main_data" placeholder="Satu baris per label&#10;&#10;Contoh:&#10;HXE3100001&#10;HXE3100002&#10;PLN0219000050202600001" style="width:100%; height:140px; border-radius:8px; padding:12px; border:1px solid var(--line-strong); font-family:monospace; font-size: 0.95rem; resize:vertical; background-color: var(--card); color: var(--content-text); box-sizing: border-box;" oninput="updateCustomPreview()"></textarea>
                <span style="display:block; font-size:11px; color:var(--content-muted); margin-top:6px; line-height:1.3;">Nomor barcode / teks utama (1 baris per label).</span>
              </div>
              <div>
                <label for="customSubtitleTextarea" style="display:block; margin-bottom:8px; font-weight:500;">Subtitle <span style="font-weight:400; color:var(--content-muted);">(Opsional)</span></label>
                <textarea id="customSubtitleTextarea" name="custom_subtitle_data" placeholder="Satu baris per label (atau 1 baris untuk semua)&#10;&#10;Contoh:&#10;HXE310 26-06-2026 Batch 1&#10;Produksi : 26 Juni 2026" style="width:100%; height:140px; border-radius:8px; padding:12px; border:1px solid var(--line-strong); font-family:monospace; font-size: 0.95rem; resize:vertical; background-color: var(--card); color: var(--content-text); box-sizing: border-box;" oninput="updateCustomPreview()"></textarea>
                <span style="display:block; font-size:11px; color:var(--content-muted); margin-top:6px; line-height:1.3;">Teks bawah; jika diisi 1 baris, otomatis dipakai ke semua label.</span>
              </div>
              <div id="customQrFieldWrap">
                <label for="customQrTextarea" style="display:block; margin-bottom:8px; font-weight:500;">QR Payload <span style="font-weight:400; color:var(--content-muted);">(Opsional - Nameplate)</span></label>
                <textarea id="customQrTextarea" name="custom_qr_data" placeholder="Khusus Nameplate (1 baris per label)&#10;&#10;Contoh:&#10;PLN0219000050202600001" style="width:100%; height:140px; border-radius:8px; padding:12px; border:1px solid var(--line-strong); font-family:monospace; font-size: 0.95rem; resize:vertical; background-color: var(--card); color: var(--content-text); box-sizing: border-box;" oninput="updateCustomPreview()"></textarea>
                <span style="display:block; font-size:11px; color:var(--content-muted); margin-top:6px; line-height:1.3;">Dipasangkan per baris untuk QR Code pada layout Nameplate.</span>
              </div>
            </div>

            <div style="display: flex; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 20px;">
              <div style="width: 140px;">
                <label for="customCopyCount" style="display:block; margin-bottom:8px; font-weight:500;">Jumlah Copy</label>
                <input type="number" id="customCopyCount" name="copy_count" value="1" min="1" oninput="updateCopyCountConstraint()" style="width:100%; border:1px solid var(--line-strong); border-radius:6px; padding:8px 12px; background:var(--content-panel-soft); color:var(--content-text); font-size:1.1rem; box-sizing:border-box; height: 42px; font-weight: bold; text-align: center;">
              </div>
              <span id="customCopyHelp" style="display:block; font-size:12px; color:var(--content-muted); padding-bottom: 10px; line-height:1.3;"></span>
            </div>

            <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
              <button class="primary" type="button" id="customPrintBtn">Print Label Kustom</button>
              <?php if ($isOfflineMode): ?>
              <button class="studio-btn" type="button" id="customOpenInCanvasBtn" style="height:40px; padding:0 18px; border-radius:8px; display:inline-flex; align-items:center; gap:7px; font-weight:600; cursor:pointer;">
                &#9998; Atur Posisi di Canvas
              </button>
              <?php endif; ?>
            </div>
          </form>
        </div>

        <div class="card" id="customPreviewCard" style="display:none;">
          <div class="step-title">
            <span class="icon">2</span>
            Preview Label Kustom
          </div>
          <div id="customPreviewContainer"></div>
        </div>
      <?php elseif ($menu === 'canvas'): include __DIR__ . '/free_canvas_page.php'; ?>
      <?php elseif ($menu === 'ev_charger_sn'): ?>
        <?php
        $indonesianMonths = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];
        $currentMonthNum = (int) date('n');
        $currentYear = (int) date('Y');
        ?>
        <div class="studio-grid-layout">
          <!-- LEFT COLUMN: Card 1 (Konfigurasi Data SN) & Card 2 (Pengaturan Cetak & Label) -->
          <div class="studio-col-left">

            <!-- CARD [1]: KONFIGURASI DATA SERIAL NUMBER -->
            <div class="studio-card">
              <div class="studio-card-title">
                <span>[1] KONFIGURASI DATA SERIAL NUMBER</span>
              </div>

              <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 14px;">
                <button type="button" id="tabBtnRange" class="studio-btn" style="background: var(--studio-primary) !important; border-color: var(--studio-primary) !important; color: #ffffff !important;">Generate Range</button>
                <button type="button" id="tabBtnManual" class="studio-btn">Input Manual</button>
              </div>

              <!-- Panel 1: Mode Range -->
              <div id="panelRangeMode">
                <div class="studio-row-2col">
                  <div class="studio-form-group">
                    <label class="studio-label" for="snPrefix1">Prefix Baris 1 (Model)</label>
                    <input type="text" id="snPrefix1" class="studio-input" value="M06012EF" placeholder="M06012EF" style="font-family: monospace; font-weight: bold;">
                  </div>
                  <div class="studio-form-group">
                    <label class="studio-label" for="snPrefix2">Prefix Baris 2 (Kode)</label>
                    <input type="text" id="snPrefix2" class="studio-input" value="OHDE" placeholder="OHDE" style="font-family: monospace; font-weight: bold;">
                  </div>
                </div>
                <div class="studio-row-2col">
                  <div class="studio-form-group">
                    <label class="studio-label" for="snStartNum">Nomor Awal</label>
                    <input type="number" id="snStartNum" class="studio-input" value="5" min="0" placeholder="5">
                  </div>
                  <div class="studio-form-group">
                    <label class="studio-label" for="snEndNum">Nomor Akhir</label>
                    <input type="number" id="snEndNum" class="studio-input" value="10" min="0" placeholder="10">
                  </div>
                </div>
                <div class="studio-form-group">
                  <label class="studio-label" for="snDigits">Panjang Digit Counter</label>
                  <input type="number" id="snDigits" class="studio-input" value="4" min="1" max="10" placeholder="4">
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 6px;">
                  <button type="button" id="btnApplyRange" class="studio-btn">&#8635; Terapkan Range</button>
                  <button type="button" id="btnLoadExample" class="studio-btn">Contoh (0005, 0009, 0010)</button>
                </div>
              </div>

              <!-- Panel 2: Mode Manual Textarea -->
              <div id="panelManualMode" style="display: none;">
                <div class="studio-form-group" style="margin-bottom: 6px;">
                  <label class="studio-label" for="snManualTextarea">Daftar Serial Number (Satu per baris - paste dari Excel)</label>
                  <textarea id="snManualTextarea" class="studio-input" rows="6" style="height: 150px !important; padding: 10px 12px !important; font-family: monospace; font-size: 13px; resize: vertical; line-height: 1.4;" placeholder="M06012EFOHDE0005&#10;M06012EFOHDE0009&#10;M06012EFOHDE0010">M06012EFOHDE0005&#10;M06012EFOHDE0009&#10;M06012EFOHDE0010</textarea>
                </div>
                <div style="font-size: 11px; color: var(--studio-text-muted); line-height: 1.4;">
                  Otomatis dipecah 8 karakter baris pertama &amp; 8 karakter baris kedua jika 16 karakter tanpa spasi (atau pisah spasi: <code>M06012EF OHDE0005</code>).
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
                  <label class="studio-label" for="snMonth">Bulan Produksi</label>
                  <select id="snMonth" class="studio-select">
                    <?php foreach ($indonesianMonths as $num => $name): ?>
                      <option value="<?= $name ?>" <?= ($num === $currentMonthNum || $name === 'Agustus') ? ($name === 'Agustus' ? 'selected' : '') : '' ?>><?= $name ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="studio-form-group">
                  <label class="studio-label" for="snYear">Tahun Produksi</label>
                  <input type="number" id="snYear" class="studio-input" value="<?= $currentYear ?>" min="2020" max="2050">
                </div>
              </div>

              <div class="studio-row-2col">
                <div class="studio-form-group">
                  <label class="studio-label" for="snCopies">Jumlah Copy per SN</label>
                  <input type="number" id="snCopies" class="studio-input" value="1" min="1" max="50">
                </div>
                <div class="studio-form-group">
                  <label class="studio-label" for="snOffsetY">Geser Vertikal (mm)</label>
                  <input type="number" id="snOffsetY" class="studio-input" value="5" step="0.5" min="-10" max="20" title="0.5 cm = 5 mm">
                </div>
              </div>

              <div class="studio-form-group" style="margin-bottom: 0;">
                <label class="studio-label" for="snPrinterMode">Mode Halaman Printer</label>
                <select id="snPrinterMode" class="studio-select">
                  <option value="gap_sensor">Thermal Roll (80 x 28 mm, Sensor Gap 4mm)</option>
                  <option value="continuous">Continuous Feed (80 x 32 mm include Gap 4mm)</option>
                </select>
              </div>
            </div>

          </div>

          <!-- RIGHT COLUMN: PREVIEW STIKER SN EV CHARGE & ACTIONS -->
          <div class="studio-col-right">
            <div class="studio-card studio-preview-card">
              <div class="studio-preview-header">
                <div class="studio-preview-title">PREVIEW STIKER SN EV CHARGE</div>
                <div class="studio-preview-total" id="snSummaryBadge">
                  Total: <span id="snCountLabel" style="color: var(--studio-accent-cyan); font-weight: 700;">6</span> Stiker SN (<span id="snSizeLabel">80mm x 28mm, Gap 4mm</span>)
                </div>
              </div>

              <!-- Scrollable Canvas -->
              <div class="studio-preview-canvas" id="snPreviewScrollArea" style="display: flex; flex-wrap: wrap; justify-content: center; align-content: flex-start; gap: 14px; padding: 20px !important;">
                <!-- Stickers are dynamically injected here -->
              </div>

              <!-- Info Strip -->
              <div class="studio-custom-text-box" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                <span style="font-size: 12px; color: var(--studio-text-muted);">
                  Ukuran fisik stiker: <strong style="color: var(--studio-text);">8cm x 2.8cm</strong> &bull; Gap antar stiker: <strong style="color: var(--studio-text);">0.4cm</strong>
                </span>
                <span style="font-size: 11.5px; color: var(--studio-accent-cyan); font-weight: 600;">
                  QR Code + Serial Number (Siap Cetak)
                </span>
              </div>

              <!-- Bottom Actions Bar -->
              <div class="studio-preview-actions">
                <button type="button" id="btnStudioPrintNow" class="studio-btn-execute">
                  CETAK SEKARANG [Enter]
                </button>
                <button type="button" id="btnSnReset" class="studio-btn-action">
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
      <?php elseif ($menu === 'machine_id'): include __DIR__ . '/machine_id_page.php'; ?>
      <?php elseif ($menu === 'record'): ?>
        <div class="topbar">
          <h1>Record Print</h1>
          <p>Pilih jenis record yang ingin dilihat: PCB, Nameplate, atau EV Charger.</p>
        </div>

        <!-- CARD DOWNLOAD RECORD EXCEL (20 BATCH / RANGE) -->
        <div class="card" style="border: 1px solid rgba(16, 185, 129, 0.35); background: linear-gradient(135deg, rgba(16, 185, 129, 0.05) 0%, rgba(18, 57, 104, 0.08) 100%);">
          <div class="step-title" style="color: #10b981;">
            <span class="icon" style="background: #10b981; color: #fff;">&#128196;</span>
            Download Record Range Excel (20 Batch / 20.000 Nomor)
          </div>
          <p style="margin-top: 6px; margin-bottom: 14px; color: var(--content-muted); font-size: 13px; line-height: 1.5;">
            Unduh laporan cetak barcode format Excel per 20 Batch (~20.000 barcode) atau rentang kustom sesuai format lembar QC fisik produksi. Anda dapat memilih rentang Batch Awal s/d Batch Akhir sebelum mengunduh.
          </p>
          <div>
            <button type="button" onclick="openExcelExportModal('pcb')" class="primary" style="background: #10b981; border: 1px solid #10b981; color: #fff; padding: 10px 22px; border-radius: 999px; font-weight: bold; cursor: pointer; display: inline-flex; align-items: center; gap: 8px;">
              &#128196; Buka Form Download Excel (20 Batch)
            </button>
          </div>
        </div>

        <div class="card">
          <div class="step-title">
            <span class="icon">1</span>
            Filter Record
          </div>
          <form method="GET" class="record-filter">
            <input type="hidden" name="menu" value="record">
            <div style="flex:1;">
              <label>Jenis Record</label>
              <select name="record_type" onchange="this.form.submit()">
                <option value="pcb" <?= $recordType === 'pcb' ? 'selected' : '' ?>>Record PCB</option>
                <option value="nameplate" <?= $recordType === 'nameplate' ? 'selected' : '' ?>>Record Nameplate</option>
                <option value="ev_charger" <?= $recordType === 'ev_charger' ? 'selected' : '' ?>>Record EV Charger</option>
                <option value="ev_charger_sn" <?= $recordType === 'ev_charger_sn' ? 'selected' : '' ?>>Record SN EV Charger</option>
                <option value="machine_id" <?= $recordType === 'machine_id' ? 'selected' : '' ?>>Record ID Mesin</option>
              </select>
            </div>
          </form>

          <div class="record-group">
            <h3>Tabel Record <?= htmlspecialchars($activeRecordLabel) ?></h3>
            <?php if (empty($activeRecordRows)): ?>
              <div class="record-empty">Belum ada record print <?= htmlspecialchars($activeRecordLabel) ?>.</div>
            <?php else: ?>
              <div class="record-toolbar">
                <div class="record-search">
                  <label for="recordNumberSearch">Search Number</label>
                  <input type="text" id="recordNumberSearch" placeholder="Ketik nomor awal/akhir, auto search...">
                </div>
                <button type="button" id="recordDateToggle" class="record-date-toggle">Filter Tanggal</button>
                <div id="recordDateFilterWrap" class="record-date-filter">
                  <div>
                    <label for="recordDateFilter">Tanggal Print</label>
                    <input type="date" id="recordDateFilter">
                  </div>
                  <button type="button" id="recordDateClear" class="record-date-clear">Reset</button>
                </div>
                <?php if ($recordType === 'ev_charger'): ?>
                  <div class="ev-bulk-actions">
                    <button type="button" id="evClearSelectedBtn" class="ev-bulk-clear-btn" style="display: none;">Batal Pilih</button>
                    <button type="button" id="evDownloadSelectedBtn" class="ev-bulk-download-btn" disabled>
                      &#128229; Download Terpilih (<span id="evSelectedCount">0</span>)
                    </button>
                  </div>
                <?php endif; ?>
              </div>
              <table class="record-table">
                <thead>
                  <tr>
                    <?php if ($recordType === 'ev_charger'): ?>
                      <th class="ev-check-col">
                        <input type="checkbox" id="evSelectAllVisible" title="Pilih semua baris di halaman ini">
                      </th>
                    <?php endif; ?>
                    <th>Record Batch</th>
                    <?php if ($recordType === 'ev_charger'): ?>
                      <th>No. Work Order</th>
                    <?php endif; ?>
                    <th>Tanggal Print</th>
                    <th>Nomor Awal</th>
                    <th>Nomor Akhir</th>
                    <th style="text-align: center; white-space: nowrap;">Quantity</th>
                    <th>User</th>
                    <?php if ($recordType === 'ev_charger'): ?>
                      <th style="width: 110px; text-align: center;">Aksi</th>
                    <?php endif; ?>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($activeRecordRows as $recordItem): ?>
                    <?php
                    $evRecId = (int) ($recordItem['id'] ?? 0);
                    $rawQty = $recordItem['quantity'] ?? null;
                    $recordQtyDisplay = ($rawQty !== null && $rawQty !== '')
                        ? number_format((float) $rawQty, 0, ',', '.')
                        : '-';
                    ?>
                    <tr
                      data-printed-date="<?= htmlspecialchars(date('Y-m-d', strtotime($recordItem['printed_at']))) ?>"
                      data-start-number="<?= htmlspecialchars($recordItem['start_number']) ?>"
                      data-end-number="<?= htmlspecialchars($recordItem['end_number']) ?>"
                      data-manual-wo="<?= htmlspecialchars($recordItem['manual_wo'] ?? '') ?>"
                    >
                      <?php if ($recordType === 'ev_charger'): ?>
                        <td class="ev-check-col">
                          <input type="checkbox" class="ev-row-check" value="<?= $evRecId ?>" aria-label="Pilih record <?= $evRecId ?>">
                        </td>
                      <?php endif; ?>
                      <td><?= htmlspecialchars($recordItem['nama_batch']) ?></td>
                      <?php if ($recordType === 'ev_charger'): ?>
                        <td><?= htmlspecialchars(($recordItem['manual_wo'] ?? '') !== '' ? $recordItem['manual_wo'] : '-') ?></td>
                      <?php endif; ?>
                      <td><?= htmlspecialchars(date('Y-m-d H:i:s', strtotime($recordItem['printed_at']))) ?></td>
                      <td><?= htmlspecialchars($recordItem['start_number']) ?></td>
                      <td><?= htmlspecialchars($recordItem['end_number']) ?></td>
                      <td style="text-align: center; white-space: nowrap; font-variant-numeric: tabular-nums; font-weight: 600;"><?= htmlspecialchars($recordQtyDisplay) ?></td>
                      <td><?= htmlspecialchars($recordItem['username'] ?? '-') ?></td>
                      <?php if ($recordType === 'ev_charger'): ?>
                        <td style="text-align: center;">
                          <div class="record-action-group">
                            <a
                              href="export_ev_printed_range.php?ids=<?= $evRecId ?>"
                              class="record-action-btn record-btn-download"
                              title="Download Excel record ini saja"
                            >Download</a>
                          </div>
                        </td>
                      <?php endif; ?>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
              <div id="recordSearchEmpty" class="record-empty" style="display:none; margin-top:10px;">Nomor tidak ditemukan.</div>
              <div id="recordPagination" class="record-pagination">
                <div id="recordPaginationInfo" class="record-pagination-info"></div>
                <div class="record-pagination-actions">
                  <button type="button" id="recordPrevPage">Prev</button>
                  <div class="record-page-jump">
                    <label for="recordJumpPage">Page</label>
                    <input type="number" id="recordJumpPage" min="1" step="1">
                    <button type="button" id="recordJumpBtn">Go</button>
                  </div>
                  <button type="button" id="recordNextPage">Next</button>
                </div>
              </div>
              <script>
                (function () {
                  var searchInput = document.getElementById("recordNumberSearch");
                  var dateToggle = document.getElementById("recordDateToggle");
                  var dateWrap = document.getElementById("recordDateFilterWrap");
                  var dateInput = document.getElementById("recordDateFilter");
                  var dateClear = document.getElementById("recordDateClear");
                  var table = document.querySelector(".record-table");
                  var emptyInfo = document.getElementById("recordSearchEmpty");
                  var paginationWrap = document.getElementById("recordPagination");
                  var paginationInfo = document.getElementById("recordPaginationInfo");
                  var prevBtn = document.getElementById("recordPrevPage");
                  var nextBtn = document.getElementById("recordNextPage");
                  var jumpInput = document.getElementById("recordJumpPage");
                  var jumpBtn = document.getElementById("recordJumpBtn");
                  if (!searchInput || !table) {
                    return;
                  }
                  var rows = Array.prototype.slice.call(table.querySelectorAll("tbody tr"));
                  var pageSize = 15;
                  var currentPage = 1;
                  var filteredRows = rows.slice();
                  var totalPages = 1;
                  function normalize(value) {
                    return String(value || "").replace(/\s+/g, "").toLowerCase();
                  }
                  function renderPage() {
                    var totalRows = filteredRows.length;
                    totalPages = Math.max(1, Math.ceil(totalRows / pageSize));
                    if (currentPage > totalPages) {
                      currentPage = totalPages;
                    }
                    var startIndex = (currentPage - 1) * pageSize;
                    var endIndex = startIndex + pageSize;
                    rows.forEach(function (row) {
                      row.style.display = "none";
                    });
                    filteredRows.slice(startIndex, endIndex).forEach(function (row) {
                      row.style.display = "";
                    });
                    if (paginationInfo) {
                      if (totalRows === 0) {
                        paginationInfo.textContent = "";
                      } else {
                        paginationInfo.textContent = "Page " + currentPage + " / " + totalPages + " (" + totalRows + " record)";
                      }
                    }
                    if (prevBtn) {
                      prevBtn.disabled = currentPage <= 1 || totalRows === 0;
                    }
                    if (nextBtn) {
                      nextBtn.disabled = currentPage >= totalPages || totalRows === 0;
                    }
                    if (jumpInput) {
                      jumpInput.min = totalRows === 0 ? "0" : "1";
                      jumpInput.max = String(totalPages);
                      jumpInput.value = totalRows === 0 ? "" : String(currentPage);
                      jumpInput.disabled = totalRows === 0;
                    }
                    if (jumpBtn) {
                      jumpBtn.disabled = totalRows === 0;
                    }
                    if (paginationWrap) {
                      paginationWrap.style.display = totalRows > 0 ? "flex" : "none";
                    }
                    if (emptyInfo) {
                      emptyInfo.style.display = totalRows === 0 ? "block" : "none";
                    }
                  }
                  function applySearch(resetPage) {
                    var query = normalize(searchInput.value);
                    var dateQuery = dateInput ? normalize(dateInput.value) : "";
                    filteredRows = rows.filter(function (row) {
                      var cells = row.querySelectorAll("td");
                      var printedDate = row.dataset.printedDate ? normalize(row.dataset.printedDate) : (cells[1] ? normalize(cells[1].textContent).slice(0, 10) : "");
                      var startNumber = row.dataset.startNumber ? normalize(row.dataset.startNumber) : (cells[2] ? normalize(cells[2].textContent) : "");
                      var endNumber = row.dataset.endNumber ? normalize(row.dataset.endNumber) : (cells[3] ? normalize(cells[3].textContent) : "");
                      var manualWo = row.dataset.manualWo ? normalize(row.dataset.manualWo) : "";
                      var matchNumber = query === "" || startNumber.indexOf(query) !== -1 || endNumber.indexOf(query) !== -1 || (manualWo !== "" && manualWo.indexOf(query) !== -1);
                      var matchDate = dateQuery === "" || printedDate === dateQuery;
                      return matchNumber && matchDate;
                    });
                    if (resetPage !== false) {
                      currentPage = 1;
                    }
                    renderPage();
                  }
                  if (dateToggle && dateWrap) {
                    dateToggle.addEventListener("click", function () {
                      dateWrap.classList.toggle("active");
                      if (dateWrap.classList.contains("active") && dateInput) {
                        dateInput.focus();
                      }
                    });
                  }
                  if (dateInput) {
                    dateInput.addEventListener("input", function () {
                      applySearch(true);
                    });
                    dateInput.addEventListener("change", function () {
                      applySearch(true);
                    });
                  }
                  if (dateClear) {
                    dateClear.addEventListener("click", function () {
                      if (dateInput) {
                        dateInput.value = "";
                      }
                      applySearch(true);
                    });
                  }
                  if (prevBtn) {
                    prevBtn.addEventListener("click", function () {
                      if (currentPage > 1) {
                        currentPage -= 1;
                        renderPage();
                      }
                    });
                  }
                  if (nextBtn) {
                    nextBtn.addEventListener("click", function () {
                      if (currentPage < totalPages) {
                        currentPage += 1;
                        renderPage();
                      }
                    });
                  }
                  if (jumpBtn && jumpInput) {
                    jumpBtn.addEventListener("click", function () {
                      var targetPage = parseInt(jumpInput.value, 10);
                      if (!isNaN(targetPage) && targetPage >= 1 && targetPage <= totalPages) {
                        currentPage = targetPage;
                        renderPage();
                      }
                    });
                  }
                  if (searchInput) {
                    searchInput.addEventListener("input", function () {
                      applySearch(true);
                    });
                  }
                  applySearch(true);
                })();
              </script>
              <?php if ($recordType === 'ev_charger'): ?>
                <script>
                  (function () {
                    var selectAll = document.getElementById("evSelectAllVisible");
                    var downloadBtn = document.getElementById("evDownloadSelectedBtn");
                    var clearBtn = document.getElementById("evClearSelectedBtn");
                    var countEl = document.getElementById("evSelectedCount");
                    var table = document.querySelector(".record-table");
                    if (!table || !downloadBtn) return;

                    function getAllChecks() {
                      return Array.prototype.slice.call(table.querySelectorAll(".ev-row-check"));
                    }
                    function getVisibleChecks() {
                      return getAllChecks().filter(function (cb) {
                        var tr = cb.closest("tr");
                        return tr && tr.style.display !== "none";
                      });
                    }
                    function getSelectedIds() {
                      return getAllChecks().filter(function (cb) { return cb.checked && Number(cb.value) > 0; }).map(function (cb) { return cb.value; });
                    }
                    function syncUi() {
                      var selectedIds = getSelectedIds();
                      var total = selectedIds.length;
                      if (countEl) countEl.textContent = String(total);
                      downloadBtn.disabled = total === 0;
                      if (clearBtn) clearBtn.style.display = total > 0 ? "" : "none";

                      if (selectAll) {
                        var vis = getVisibleChecks();
                        if (vis.length === 0) {
                          selectAll.checked = false;
                          selectAll.indeterminate = false;
                          selectAll.disabled = true;
                        } else {
                          selectAll.disabled = false;
                          var visChecked = vis.filter(function (cb) { return cb.checked; }).length;
                          selectAll.checked = visChecked === vis.length;
                          selectAll.indeterminate = visChecked > 0 && visChecked < vis.length;
                        }
                      }
                    }

                    table.addEventListener("change", function (event) {
                      if (event.target && event.target.classList.contains("ev-row-check")) {
                        syncUi();
                      }
                    });
                    if (selectAll) {
                      selectAll.addEventListener("change", function () {
                        var targetState = selectAll.checked;
                        getVisibleChecks().forEach(function (cb) {
                          cb.checked = targetState;
                        });
                        syncUi();
                      });
                    }
                    if (clearBtn) {
                      clearBtn.addEventListener("click", function () {
                        getAllChecks().forEach(function (cb) { cb.checked = false; });
                        syncUi();
                      });
                    }
                    downloadBtn.addEventListener("click", function () {
                      var ids = getSelectedIds();
                      if (ids.length === 0) return;
                      window.location.href = "export_ev_printed_range.php?ids=" + encodeURIComponent(ids.join(","));
                    });

                    ["recordPrevPage", "recordNextPage", "recordJumpBtn", "recordDateClear"].forEach(function (id) {
                      var el = document.getElementById(id);
                      if (el) el.addEventListener("click", function () { setTimeout(syncUi, 0); });
                    });
                    ["recordNumberSearch", "recordDateFilter"].forEach(function (id) {
                      var el = document.getElementById(id);
                      if (el) {
                        el.addEventListener("input", function () { setTimeout(syncUi, 0); });
                        el.addEventListener("change", function () { setTimeout(syncUi, 0); });
                      }
                    });
                    syncUi();
                  })();
                </script>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
      <?php endif; ?>

      <?php if (!empty($printScript)) {
          echo $printScript;
      } ?>
      <?php if (!empty($nameplatePrintScript)) {
          echo $nameplatePrintScript;
      } ?>
      <script>
        (function () {
          function closeAllCustomSelects(except) {
            var items = document.querySelectorAll(".custom-select.is-open");
            items.forEach(function (item) {
              if (item !== except) {
                item.classList.remove("is-open");
                var button = item.querySelector(".custom-select-button");
                if (button) {
                  button.setAttribute("aria-expanded", "false");
                }
              }
            });
          }

          function enhanceSelect(select) {
            if (!select || select.dataset.enhancedSelect === "1" || select.dataset.nativeSelect === "1" || (select.closest && select.closest(".fc-workspace")) || select.multiple) {
              return;
            }

            var wrapper = document.createElement("div");
            wrapper.className = "custom-select";
            select.parentNode.insertBefore(wrapper, select);
            wrapper.appendChild(select);

            var button = document.createElement("button");
            button.type = "button";
            button.className = "custom-select-button";
            button.setAttribute("aria-haspopup", "listbox");
            button.setAttribute("aria-expanded", "false");

            var panel = document.createElement("div");
            panel.className = "custom-select-panel";

            var list = document.createElement("div");
            list.className = "custom-select-list";
            list.setAttribute("role", "listbox");

            panel.appendChild(list);
            wrapper.appendChild(button);
            wrapper.appendChild(panel);
            select.dataset.enhancedSelect = "1";

            function syncFromSelect() {
              var selectedOption = select.options[select.selectedIndex] || select.options[0];
              var selectedText = selectedOption ? selectedOption.text : "Choose an option";
              button.textContent = selectedText;
              button.classList.toggle("is-placeholder", !select.value);
              button.disabled = !!select.disabled;
              list.innerHTML = "";

              Array.prototype.forEach.call(select.options, function (option, index) {
                var item = document.createElement("button");
                item.type = "button";
                item.className = "custom-select-option";
                item.textContent = option.text;
                item.setAttribute("role", "option");

                if (option.disabled) {
                  item.disabled = true;
                  item.classList.add("is-disabled");
                }

                if (index === select.selectedIndex) {
                  item.classList.add("is-selected");
                  item.setAttribute("aria-selected", "true");
                } else {
                  item.setAttribute("aria-selected", "false");
                }

                item.addEventListener("click", function () {
                  if (option.disabled) {
                    return;
                  }

                  var previousValue = select.value;
                  select.selectedIndex = index;
                  syncFromSelect();
                  wrapper.classList.remove("is-open");
                  button.setAttribute("aria-expanded", "false");

                  if (previousValue !== select.value) {
                    select.dispatchEvent(new Event("change", { bubbles: true }));
                    select.dispatchEvent(new Event("input", { bubbles: true }));
                  }
                });

                list.appendChild(item);
              });
            }

            button.addEventListener("click", function () {
              var willOpen = !wrapper.classList.contains("is-open");
              closeAllCustomSelects(wrapper);
              wrapper.classList.toggle("is-open", willOpen);
              button.setAttribute("aria-expanded", willOpen ? "true" : "false");
              if (willOpen) {
                void list.offsetHeight;
                list.scrollTop = list.scrollTop;
              }
            });

            wrapper.addEventListener("keydown", function (event) {
              if (event.key === "Escape") {
                wrapper.classList.remove("is-open");
                button.setAttribute("aria-expanded", "false");
                button.focus();
              }
            });

            select.addEventListener("change", syncFromSelect);

            if (select.form) {
              select.form.addEventListener("reset", function () {
                window.setTimeout(syncFromSelect, 0);
              });
            }

            syncFromSelect();
          }

          document.querySelectorAll("select").forEach(enhanceSelect);

          document.addEventListener("click", function (event) {
            if (!event.target.closest(".custom-select")) {
              closeAllCustomSelects();
            }
          });
        })();
      </script>
      <script>
        (function () {
          var shell = document.querySelector(".app-shell");
          var toggle = document.getElementById("sidebarToggle");
          if (!shell || !toggle) {
            return;
          }
          var storageKey = "sidebarCollapsedState";
          try {
            if (window.localStorage && window.localStorage.getItem(storageKey) === "1") {
              shell.classList.add("sidebar-collapsed");
              toggle.setAttribute("aria-expanded", "false");
            }
          } catch (err) {
          }
          toggle.addEventListener("click", function () {
            var collapsed = shell.classList.toggle("sidebar-collapsed");
            toggle.setAttribute("aria-expanded", collapsed ? "false" : "true");
            try {
              if (window.localStorage) {
                window.localStorage.setItem(storageKey, collapsed ? "1" : "0");
              }
            } catch (err) {
            }
          });
        })();
      </script>
      <script>
        try {
          if (window.localStorage && window.localStorage.getItem("uiThemeMode") === "light") {
            document.body.classList.add("light-theme");
          }
        } catch (err) {}
      </script>
    </main>
  </div>

  <script>
    function splitCustomFieldLines(value) {
      var lines = String(value || '')
        .replace(/[\u200B-\u200D\u2060\uFEFF]/g, '')
        .replace(/\r\n/g, '\n')
        .replace(/\r/g, '\n')
        .split('\n')
        .map(function (line) { return line.trim(); });
      while (lines.length > 0 && lines[lines.length - 1] === '') {
        lines.pop();
      }
      return lines;
    }

    function parseCustomData() {
      var mainEl = document.getElementById("customMainTextarea");
      var subEl = document.getElementById("customSubtitleTextarea");
      var qrEl = document.getElementById("customQrTextarea");

      var mainLines = splitCustomFieldLines(mainEl ? mainEl.value : '');
      var subLines = splitCustomFieldLines(subEl ? subEl.value : '');
      var qrLines = splitCustomFieldLines(qrEl ? qrEl.value : '');
      var result = [];

      var copyInput = document.getElementById("customCopyCount");
      var copyCount = copyInput ? parseInt(copyInput.value) : 1;
      if (isNaN(copyCount) || copyCount < 1) {
        copyCount = 1;
      }

      var layout = document.getElementById("customLabelType").value;
      if (layout === 'pcb' && copyCount > 9) {
        copyCount = 9;
      }

      var rowCount = Math.max(mainLines.length, subLines.length, qrLines.length);

      if (layout === 'ke_modem' && rowCount === 0) {
        for (var c = 0; c < copyCount; c++) {
          for (var s = 0; s < 6; s++) {
            result.push({ main: 'KE', subtitle: 'MODEM', qr: '' });
          }
        }
        return result;
      }

      var broadcastSubtitle = (subLines.length === 1 && rowCount > 1) ? subLines[0] : null;

      for (var i = 0; i < rowCount; i++) {
        var main = i < mainLines.length ? mainLines[i] : '';
        var subtitle = broadcastSubtitle !== null
          ? broadcastSubtitle
          : (i < subLines.length ? subLines[i] : '');
        var qr = i < qrLines.length ? qrLines[i] : '';

        if (!main && !subtitle && !qr) continue;

        if (layout === 'ke_modem') {
          if (!subtitle && main) {
            var wordParts = main.split(/\s+/);
            if (wordParts.length >= 2) {
              main = wordParts[0];
              subtitle = wordParts.slice(1).join(" ");
            } else {
              subtitle = 'MODEM';
            }
          }
          if (!main) main = 'KE';
          if (!subtitle) subtitle = 'MODEM';
        }

        for (var c = 0; c < copyCount; c++) {
          result.push({ main: main, subtitle: subtitle, qr: qr });
        }
      }
      return result;
    }

    function printCustomLabels() {
      var layout = document.getElementById("customLabelType").value;
      var generateBarcode = document.getElementById("customGenerateBarcode").checked;
      var items = parseCustomData();
      if (items.length === 0) {
        alert("Masukkan data untuk diprint terlebih dahulu.");
        return;
      }

      if (layout === 'ke_modem' && window.CUSTOM_KE_MODEM_TEMPLATE && typeof window.printKeModemFromCanvasTemplate === 'function') {
        if (window.printKeModemFromCanvasTemplate(window.CUSTOM_KE_MODEM_TEMPLATE, items)) {
          return;
        }
      }

      var w = window.open('', '_blank');
      w.document.write('<html><head><title>Print Custom Label</title>');
      w.document.write('<style>');
      
      if (layout === 'pcb') {
        w.document.write(`
          @page {
            size: 79.95mm 34.03mm;
            margin: 0;
          }
          body {
            margin: 0;
            padding: 0;
          }
          .page {
            width: 79.95mm;
            height: 34.03mm;
            max-height: 34.03mm;
            margin-top: 0;
            overflow: hidden;
            box-sizing: border-box;
            page-break-inside: avoid;
            break-inside: avoid;
            page-break-after: always;
            break-after: page;
            position: relative;
          }
          .page:last-child {
            page-break-after: auto;
            break-after: auto;
          }
          .page table {
            width: 100%;
            height: 100%;
            table-layout: fixed;
            border-collapse: separate;
            border-spacing: 0 0.5mm;
            margin-top: 0;
            position: relative;
            top: -2.35mm;
          }
          .label {
            text-align: center;
            vertical-align: top;
            font-size: 8pt;
            height: 100%;
            padding-top: 0.2mm;
            transform: translateY(1.2mm);
          }
          .page table tr:first-child .label {
            transform: translateY(1.9mm);
          }
          .page table tr td.label:nth-child(2),
          .page table tr td.label:nth-child(3) {
            transform: translate(-0.2mm, 1.2mm);
          }
          .page table tr:first-child td.label:nth-child(2),
          .page table tr:first-child td.label:nth-child(3) {
            transform: translate(-0.2mm, 1.9mm);
          }
          .label svg {
            width: 23.27mm;
            height: 5.96mm;
            margin-bottom: 0px;
            shape-rendering: crispEdges;
            overflow: visible;
          }
          .pcb-code-text {
            width: 100%;
            height: 9px;
            margin-top: calc(-3.4px - 0.2mm);
            font-family: Calibri, Arial, sans-serif;
            font-size: 6pt;
            font-weight: 400;
            letter-spacing: 0.01em;
            display: block;
          }
          .pcb-custom-text {
            width: 100%;
            height: 7px;
            margin-top: -0.4px;
            font-family: Calibri, Arial, sans-serif;
            font-size: 7px;
            font-weight: 1000;
            letter-spacing: 0.01em;
            display: block;
          }
          .pcb-code-text svg,
          .pcb-custom-text svg {
            width: 100%;
            height: 100%;
            display: block;
            overflow: visible;
          }
          .page-number {
            position: absolute;
            left: 81.22mm;
            top: 2.8cm;
            font-family: Arial, sans-serif;
            font-size: 8pt;
            color: #333;
            white-space: nowrap;
          }
          .arrow {
            color: #0b1f3a;
            font-weight: bold;
          }
          @media print {
            .page-number {
              display: none;
            }
          }
          td:empty {
            height: 1.133cm;
          }
          /* Centering for no-barcode text-only labels */
          .label.no-barcode {
            vertical-align: middle !important;
            padding-top: 0 !important;
            transform: none !important;
          }
          .page table tr:first-child .label.no-barcode {
            transform: none !important;
          }
          .page table tr td.label.no-barcode:nth-child(2),
          .page table tr td.label.no-barcode:nth-child(3) {
            transform: translateX(-0.2mm) !important;
          }
          .label.no-barcode .pcb-code-text {
            height: 14px;
            font-size: 9pt;
            margin-top: 0;
            margin-bottom: 2px;
          }
          .label.no-barcode .pcb-custom-text {
            height: 12px;
            font-size: 8pt;
            margin-top: 0;
          }
        `);
      } else if (layout === 'custom_size') {
        var widthVal = parseFloat(document.getElementById("customLabelWidth").value) || 50;
        var heightVal = parseFloat(document.getElementById("customLabelHeight").value) || 25;
        var colsVal = parseInt(document.getElementById("customLabelCols").value) || 1;
        var rowsVal = parseInt(document.getElementById("customLabelRows").value) || 1;
        var totalPageWidth = widthVal * colsVal;
        var totalPageHeight = heightVal * rowsVal;
        
        w.document.write(`
          @page {
            size: ${totalPageWidth}mm ${totalPageHeight}mm;
            margin: 0 !important;
          }
          * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
          }
          html, body {
            margin: 0;
            padding: 0;
          }
          body {
            font-family: Arial, sans-serif;
            color: #000;
            background: #55657c;
            display: block;
          }
          .print-page {
            width: ${totalPageWidth}mm;
            height: ${totalPageHeight}mm;
            margin: 0;
            padding: 0;
            overflow: hidden;
            position: relative;
          }
          .print-page + .print-page {
            margin-top: 0;
          }
          .page-cut {
            display: none;
            width: 0;
            height: 0;
            margin: 0;
            padding: 0;
          }
          .page-number {
            position: absolute;
            left: calc(100% + 6px);
            top: 50%;
            transform: translateY(-50%);
            font-family: Arial, sans-serif;
            font-size: 8pt;
            color: #333;
            white-space: nowrap;
            z-index: 5;
          }
          .page-number .arrow {
            color: #0b1f3a;
            font-weight: bold;
          }
          .sheet {
            width: ${totalPageWidth}mm;
            height: ${totalPageHeight}mm;
            margin: 0;
            padding: 0;
            display: grid;
            grid-template-columns: repeat(${colsVal}, ${widthVal}mm);
            grid-template-rows: repeat(${rowsVal}, ${heightVal}mm);
            background: #fff;
            overflow: hidden;
          }
          .sticker {
            width: ${widthVal}mm;
            height: ${heightVal}mm;
            padding: 2mm;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            overflow: hidden;
            box-sizing: border-box;
            border: 0;
          }
          .sticker svg {
            max-width: 100%;
            height: auto;
            max-height: 45%;
          }
          .sticker .main-text {
            font-size: 11pt;
            font-weight: bold;
            text-align: center;
            margin-top: 2mm;
            width: 100%;
          }
          .sticker .sub-text {
            font-size: 9pt;
            text-align: center;
            color: #555;
            margin-top: 1mm;
            width: 100%;
          }
          @media screen {
            html {
              background: #55657c;
            }
            body {
              display: block;
              width: fit-content;
              min-width: calc(${totalPageWidth}mm + 96px);
              padding: 8px 72px 8px 8px;
            }
            .print-page + .print-page {
              margin-top: 6px;
            }
            .page-cut {
              display: none !important;
            }
            .print-page {
              overflow: visible;
            }
            .sheet {
              box-shadow: 0 8px 18px rgba(0, 0, 0, 0.2);
            }
          }
          @media print {
            html,
            body {
              width: ${totalPageWidth}mm !important;
              min-width: ${totalPageWidth}mm !important;
              max-width: ${totalPageWidth}mm !important;
              background: #fff;
            }
            body {
              display: block !important;
              padding: 0 !important;
              line-height: 1 !important;
            }
            .print-page {
              width: ${totalPageWidth}mm !important;
              height: ${totalPageHeight}mm !important;
              margin: 0 !important;
              break-inside: avoid;
              page-break-inside: avoid;
            }
            .page-cut {
              display: block !important;
              width: 0 !important;
              height: 0 !important;
              margin: 0 !important;
              padding: 0 !important;
              break-before: page;
              page-break-before: always;
            }
            .sheet {
              height: ${totalPageHeight}mm;
              min-height: ${totalPageHeight}mm;
              margin: 0 !important;
              box-shadow: none;
              break-after: auto;
              page-break-after: auto;
            }
            .print-page + .print-page {
              margin-top: 0 !important;
            }
            .page-number {
              display: none !important;
            }
          }
          /* Centering for no-barcode text-only labels */
          .sticker.no-barcode .main-text {
            margin-top: 0 !important;
            font-size: 14pt;
          }
          .sticker.no-barcode .sub-text {
            margin-top: 1.5mm;
            font-size: 11pt;
          }
        `);
      } else if (layout === 'ke_modem') {
        w.document.write(`
          @page {
            size: 97.97mm 16.02mm;
            margin: 0 !important;
          }
          * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
          }
          html, body {
            margin: 0;
            padding: 0;
          }
          body {
            font-family: Arial, sans-serif;
            color: #000;
            background: #55657c;
            display: block;
          }
          .print-page {
            width: 97.97mm;
            height: 16.02mm;
            margin: 0;
            padding: 0;
            overflow: hidden;
            position: relative;
          }
          .print-page + .print-page {
            margin-top: 0;
          }
          .page-cut {
            display: none;
            width: 0;
            height: 0;
            margin: 0;
            padding: 0;
          }
          .page-number {
            position: absolute;
            left: calc(100% + 6px);
            top: 50%;
            transform: translateY(-50%);
            font-family: Arial, sans-serif;
            font-size: 8pt;
            color: #333;
            white-space: nowrap;
            z-index: 5;
          }
          .page-number .arrow {
            color: #0b1f3a;
            font-weight: bold;
          }
          .sheet {
            width: 97.97mm;
            margin: 0;
            padding: 0 2mm;
            box-sizing: border-box;
            display: block;
            height: 16.02mm;
            min-height: 16.02mm;
            background: #fff;
            overflow: hidden;
            white-space: nowrap;
            font-size: 0;
          }
          .sheet + .sheet {
            margin-top: 0;
          }
          .km-group {
            display: inline-block;
            vertical-align: top;
            width: 45.05mm;
            height: 13.01mm;
            border-top: 1px dashed #000;
            border-bottom: 1px dashed #000;
            border-left: 1px dashed #000;
            border-right: 1px dashed #000;
            overflow: hidden;
            font-size: 0;
            box-sizing: border-box;
          }
          .sheet .km-group:first-child {
            transform: translate(1.5mm, 0.3mm);
          }
          .sheet .km-group + .km-group {
            margin-left: 4mm;
            transform: translate(3mm, 0.3mm);
          }
          .km-sublabel {
            display: inline-block;
            vertical-align: top;
            width: 14.3mm;
            height: 100%;
            box-sizing: border-box;
            text-align: center;
            font-size: 10px;
            position: relative;
            padding: 0.5mm 0;
          }
          .km-sublabel:not(:last-child) {
            border-right: 1px solid #000;
          }
          .km-content {
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            height: 100%;
            width: 100%;
          }
          .km-line1, .km-line2 {
            font-family: Arial, sans-serif;
            font-size: 8.5pt;
            font-weight: bold;
            line-height: 1.1;
            color: #000;
            text-transform: uppercase;
            letter-spacing: 0.02em;
            text-align: center;
          }
          @media screen {
            html {
              background: #55657c;
            }
            body {
              display: block;
              width: fit-content;
              min-width: calc(97.97mm + 96px);
              padding: 8px 72px 8px 8px;
            }
            .print-page + .print-page {
              margin-top: 6px;
            }
            .page-cut {
              display: none !important;
            }
            .print-page {
              overflow: visible;
            }
            .sheet {
              box-shadow: 0 8px 18px rgba(0, 0, 0, 0.2);
            }
          }
          @media print {
            html, body {
              width: 97.97mm !important;
              min-width: 97.97mm !important;
              max-width: 97.97mm !important;
              background: #fff;
            }
            body {
              display: block !important;
              padding: 0 !important;
              line-height: 1 !important;
              margin: 0 0 0 -2.5mm !important;
            }
            .print-page {
              width: 97.97mm !important;
              height: 16.02mm !important;
              margin: 0 !important;
              break-inside: avoid;
              page-break-inside: avoid;
            }
            .page-cut {
              display: block !important;
              width: 0 !important;
              height: 0 !important;
              margin: 0 !important;
              padding: 0 !important;
              break-before: page;
              page-break-before: always;
            }
            .sheet {
              height: 16.02mm;
              min-height: 16.02mm;
              margin: 0 !important;
              box-shadow: none;
              break-after: auto;
              page-break-after: auto;
            }
            .sheet .km-group:first-child {
              transform: translate(1.5mm, 0.3mm) !important;
            }
            .sheet .km-group + .km-group {
              transform: translate(3mm, 0.3mm) !important;
            }
            .km-group {
              height: 13mm;
            }
            .print-page + .print-page {
              margin-top: 0 !important;
            }
            .page-number {
              display: none !important;
            }
          }
        `);
      } else {
        w.document.write(`
          @page {
            size: 97.97mm 16.02mm;
            margin: 0 !important;
          }
          * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
          }
          html, body {
            margin: 0;
            padding: 0;
          }
          body {
            font-family: Arial, sans-serif;
            color: #000;
            background: #55657c;
            display: block;
          }
          .print-page {
            width: 97.97mm;
            height: 16.02mm;
            margin: 0;
            padding: 0;
            overflow: hidden;
            position: relative;
          }
          .print-page + .print-page {
            margin-top: 0;
          }
          .page-cut {
            display: none;
            width: 0;
            height: 0;
            margin: 0;
            padding: 0;
          }
          .page-number {
            position: absolute;
            left: calc(100% + 6px);
            top: 50%;
            transform: translateY(-50%);
            font-family: Arial, sans-serif;
            font-size: 8pt;
            color: #333;
            white-space: nowrap;
            z-index: 5;
          }
          .page-number .arrow {
            color: #0b1f3a;
            font-weight: bold;
          }
          .sheet {
            width: 97.97mm;
            margin: 0;
            padding: 0 2mm;
            box-sizing: border-box;
            display: block;
            height: 16.02mm;
            min-height: 16.02mm;
            background: #fff;
            overflow: hidden;
            white-space: nowrap;
            font-size: 0;
          }
          .sheet + .sheet {
            margin-top: 0;
          }
          .sticker {
            display: inline-block;
            vertical-align: top;
            width: 45.05mm;
            height: 13.01mm;
            border: 0;
            padding: 0.3mm 0.6mm 0;
            overflow: hidden;
            font-size: 12px;
          }
          .sheet .sticker:first-child {
            transform: translate(0mm, 0.3mm);
          }
          .sheet .sticker + .sticker {
            margin-left: 4mm;
            transform: translate(1mm, 0.3mm);
          }
          .sticker-layout {
            width: 100%;
            height: 100%;
            display: table;
            table-layout: fixed;
            border-collapse: collapse;
            transform: translateY(-0.8mm);
          }
          .barcode-wrap {
            display: table-cell;
            vertical-align: top;
            min-width: 0;
            width: 100%;
            transform: translate(1mm, -0.3mm);
          }
          .prod-line {
            width: 100%;
            height: 2.5mm;
            font-size: 5.5pt;
            font-family: "Century Gothic", Arial, sans-serif;
            font-weight: 420;
            letter-spacing: 0.01em;
            line-height: 1;
            margin: 0 0 0.8mm 0;
            white-space: nowrap;
            transform: translate(-0.28mm, 2.2mm);
          }
          .prod-line svg,
          .qr-label svg {
            display: block;
            width: 100%;
            height: 100%;
            overflow: visible;
          }
          .barcode-wrap > svg {
            width: 30mm;
            max-width: 30mm;
            height: 5.26mm;
            display: block;
            margin: 1.4mm 0 0 0;
            shape-rendering: crispEdges;
          }
          .serial {
            margin-top: 1.1mm;
            font-size: 9.4pt;
            width: 30mm;
            max-width: 30mm;
            display: flex;
            justify-content: center;
            gap: 1.1mm;
            align-items: baseline;
            font-family: "Century Gothic", Arial, sans-serif;
            font-weight: 600;
            letter-spacing: 0;
            line-height: 1;
            transform: translateY(-0.9mm);
          }
          .serial span {
            white-space: nowrap;
          }
          .qr-wrap {
            display: table-cell;
            vertical-align: top;
            width: 12.64mm;
            text-align: right;
            transform: translateX(-2.5mm);
          }
          .qr-label {
            display: block;
            position: static;
            width: 13.51mm;
            height: 6.8mm;
            font-size: 18.3pt;
            font-family: Calibri, Arial, sans-serif;
            font-weight: 440;
            letter-spacing: 0.01em;
            line-height: 1;
            white-space: nowrap;
            text-align: right;
            pointer-events: none;
            margin: 0 0 0.4mm auto;
            transform: translate(-0.9mm, -0.4mm);
          }
          .qr {
            width: 8.51mm;
            height: 8.51mm;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #fff;
            padding: 0.1mm;
            overflow: hidden;
            margin-top: 0;
            margin-left: auto;
            transform: translateY(-3.2mm);
          }
          .qr svg {
            width: 100%;
            height: 100%;
            display: block;
            background: #fff;
          }
          .page-break {
            display: none;
          }
          @media screen {
            html {
              background: #55657c;
            }
            body {
              display: block;
              width: fit-content;
              min-width: calc(97.97mm + 96px);
              padding: 8px 72px 8px 8px;
            }
            .print-page + .print-page {
              margin-top: 6px;
            }
            .page-cut {
              display: none !important;
            }
            .print-page {
              overflow: visible;
            }
            .sheet {
              box-shadow: 0 8px 18px rgba(0, 0, 0, 0.2);
            }
          }
          @media print {
            html,
            body {
              width: 97.97mm !important;
              min-width: 97.97mm !important;
              max-width: 97.97mm !important;
              background: #fff;
            }
            body {
              display: block !important;
              padding: 0 !important;
              line-height: 1 !important;
            }
            body.no-barcode {
              margin: 0 0 0 -2.5mm !important;
            }
            body:not(.no-barcode) {
              margin: 0 0 0 4.5mm !important;
            }
            .print-page {
              width: 97.97mm !important;
              height: 16.02mm !important;
              margin: 0 !important;
              break-inside: avoid;
              page-break-inside: avoid;
            }
            .page-cut {
              display: block !important;
              width: 0 !important;
              height: 0 !important;
              margin: 0 !important;
              padding: 0 !important;
              break-before: page;
              page-break-before: always;
            }
            .sheet {
              height: 16.02mm;
              min-height: 16.02mm;
              margin: 0 !important;
              box-shadow: none;
              break-after: auto;
              page-break-after: auto;
            }
            .sheet .sticker:first-child {
              transform: translate(0mm, 0.3mm) !important;
            }
            .sheet .sticker + .sticker {
              transform: translate(5mm, 0.3mm) !important;
            }
            .sticker {
              height: 13mm;
            }
            .print-page + .print-page {
              margin-top: 0 !important;
            }
            .page-number {
              display: none !important;
            }
          }
          /* Centering for no-barcode text-only labels */
          .sticker.no-barcode.no-qr .sticker-layout {
            display: flex !important;
            flex-direction: column !important;
            justify-content: center !important;
            align-items: center !important;
            height: 100% !important;
            width: 100% !important;
            transform: none !important;
          }
          .sticker.no-barcode.no-qr .barcode-wrap {
            display: flex !important;
            flex-direction: column !important;
            justify-content: center !important;
            align-items: center !important;
            width: 100% !important;
            height: 100% !important;
            transform: none !important;
            padding: 0 !important;
          }
          .sticker.no-barcode.no-qr .prod-line {
            display: block !important;
            width: 100% !important;
            height: auto !important;
            font-size: 8pt !important;
            text-align: center !important;
            margin: 0 !important;
            transform: none !important;
            order: 2;
          }
          .sticker.no-barcode.no-qr .serial {
            display: flex !important;
            justify-content: center !important;
            align-items: center !important;
            width: 100% !important;
            max-width: 100% !important;
            font-size: 13pt !important;
            font-weight: bold !important;
            margin: 0 !important;
            transform: none !important;
            order: 1;
          }
          .sticker.no-barcode.no-qr .serial span {
            white-space: nowrap !important;
          }
          .sticker.no-barcode:not(.no-qr) .barcode-wrap {
            vertical-align: middle !important;
            transform: translate(1mm, 0) !important;
          }
          .sticker.no-barcode:not(.no-qr) .prod-line {
            transform: translate(-0.28mm, 0) !important;
            margin-bottom: 1mm !important;
          }
          .sticker.no-barcode:not(.no-qr) .serial {
            transform: none !important;
          }
        `);
      }
      
      w.document.write('</style></head><body class="' + (generateBarcode ? '' : 'no-barcode') + '" onload="setTimeout(function(){window.print();}, 300);">');

      if (layout === 'pcb') {
        var chunks = [];
        for (var i = 0; i < items.length; i += 9) {
          chunks.push(items.slice(i, i + 9));
        }
        
        chunks.forEach(function(chunk, pageIndex) {
          w.document.write('<div class="page"><table>');
          for (var row = 0; row < 3; row++) {
            w.document.write('<tr>');
            for (var col = 0; col < 3; col++) {
              var idx = row * 3 + col;
              if (idx < chunk.length) {
                var item = chunk[idx];
                var id = "code_" + pageIndex + "_" + idx;
                var tdClasses = ["label"];
                if (!generateBarcode) tdClasses.push("no-barcode");
                w.document.write('<td class="' + tdClasses.join(' ') + '">');
                if (generateBarcode && item.main) {
                  w.document.write('<svg id="' + id + '"></svg>');
                }
                w.document.write('<div class="pcb-code-text hd-text" data-align="center" data-text="' + escapeHtml(item.main) + '"></div>');
                w.document.write('<div class="pcb-custom-text hd-text" data-align="center" data-text="' + escapeHtml(item.subtitle) + '"></div>');
                w.document.write('</td>');
              } else {
                w.document.write('<td></td>');
              }
            }
            w.document.write('</tr>');
          }
          w.document.write('</table>');
          w.document.write('<div class="page-number"><span class="arrow">&larr;</span> Page ke ' + (pageIndex + 1) + '</div>');
          w.document.write('</div>');
        });
        
      } else if (layout === 'custom_size') {
        var widthVal = parseFloat(document.getElementById("customLabelWidth").value) || 50;
        var heightVal = parseFloat(document.getElementById("customLabelHeight").value) || 25;
        var colsVal = parseInt(document.getElementById("customLabelCols").value) || 1;
        var rowsVal = parseInt(document.getElementById("customLabelRows").value) || 1;
        var itemsPerPage = colsVal * rowsVal;

        var pages = [];
        for (var i = 0; i < items.length; i += itemsPerPage) {
          pages.push(items.slice(i, i + itemsPerPage));
        }

        pages.forEach(function(pageItems, pageIndex) {
          w.document.write('<div class="print-page"><div class="sheet">');
          pageItems.forEach(function(item, idx) {
            var svgId = "custom_barcode_" + pageIndex + "_" + idx;
            var stickerClasses = ["sticker"];
            if (!generateBarcode) stickerClasses.push("no-barcode");
            w.document.write('<div class="' + stickerClasses.join(' ') + '">');
            if (generateBarcode && item.main) {
              w.document.write('<svg id="' + svgId + '"></svg>');
            }
            w.document.write('<div class="main-text hd-text" data-align="center" data-text="' + escapeHtml(item.main) + '"></div>');
            w.document.write('<div class="sub-text hd-text" data-align="center" data-text="' + escapeHtml(item.subtitle) + '"></div>');
            w.document.write('</div>');
          });
          w.document.write('</div><div class="page-number"><span class="arrow">&larr;</span> Page ke ' + (pageIndex + 1) + '</div></div>');
          if (pageIndex < pages.length - 1) {
            w.document.write('<div class="page-cut"></div>');
          }
        });

      } else if (layout === 'ke_modem') {
        var pages = [];
        for (var i = 0; i < items.length; i += 6) {
          pages.push(items.slice(i, i + 6));
        }

        pages.forEach(function(pageItems, pageIndex) {
          w.document.write('<div class="print-page"><div class="sheet">');
          
          for (var g = 0; g < 2; g++) {
            w.document.write('<div class="km-group">');
            for (var s = 0; s < 3; s++) {
              var idx = g * 3 + s;
              var item = pageItems[idx] || { main: "KE", subtitle: "MODEM" };
              var line1 = escapeHtml(item.main || "KE");
              var line2 = escapeHtml(item.subtitle || "MODEM");

              w.document.write('<div class="km-sublabel"><div class="km-content">');
              w.document.write('<div class="km-line1">' + line1 + '</div>');
              w.document.write('<div class="km-line2">' + line2 + '</div>');
              w.document.write('</div></div>');
            }
            w.document.write('</div>');
          }

          w.document.write('</div><div class="page-number"><span class="arrow">&larr;</span> Page ke ' + (pageIndex + 1) + '</div></div>');
          if (pageIndex < pages.length - 1) {
            w.document.write('<div class="page-cut"></div>');
          }
        });

      } else {
        var pages = [];
        for (var i = 0; i < items.length; i += 2) {
          pages.push(items.slice(i, i + 2));
        }
        
        pages.forEach(function(pageItems, pageIndex) {
          w.document.write('<div class="print-page"><div class="sheet">');
          for (var col = 0; col < 2; col++) {
            if (col < pageItems.length) {
              var item = pageItems[col];
              var svgId = "np_barcode_" + pageIndex + "_" + col;
              
              var mainParts = item.main.split(/\s+/).filter(Boolean);
              var serialSpansHtml = '';
              mainParts.forEach(function(part) {
                serialSpansHtml += '<span>' + escapeHtml(part) + '</span> ';
              });
              
              var qrLabelHtml = item.qr ? '<div class="qr-label hd-text" data-align="right" data-text="Garansi 5 Tahun"></div>' : '';
              var qrCodeHtml = item.qr ? '<div class="qr"><svg class="np-qr" data-qr="' + escapeHtml(item.qr) + '" aria-label="QR"></svg></div>' : '';
              
              var stickerClasses = ["sticker"];
              if (!generateBarcode) stickerClasses.push("no-barcode");
              if (!item.qr) stickerClasses.push("no-qr");
              w.document.write('<div class="' + stickerClasses.join(' ') + '">');
              w.document.write('<div class="sticker-layout">');
              w.document.write('<div class="barcode-wrap">');
              w.document.write('<div class="prod-line hd-text" data-align="center" data-text="' + escapeHtml(item.subtitle) + '"></div>');
              if (generateBarcode && item.main) {
                w.document.write('<svg id="' + svgId + '" data-barcode-value="' + escapeHtml(item.main) + '"></svg>');
              }
              w.document.write('<div class="serial">' + serialSpansHtml + '</div>');
              w.document.write('</div>');
              w.document.write('<div class="qr-wrap">' + qrLabelHtml + qrCodeHtml + '</div>');
              w.document.write('</div>');
              w.document.write('</div>');
            } else {
              w.document.write('<div class="sticker"></div>');
            }
          }
          w.document.write('</div><div class="page-number"><span class="arrow">&larr;</span> Page ke ' + (pageIndex + 1) + '</div></div>');
          if (pageIndex < pages.length - 1) {
            w.document.write('<div class="page-cut"></div>');
          }
        });
      }

      w.document.write('<script src="JS2/JsBarcode.all.min.js"><\/script>');
      w.document.write('<script src="JS2/qrcode-generator.min.js"><\/script>');
      w.document.write('<script src="JS2/qrcode-offline.js"><\/script>');
      w.document.write('<script src="JS2/text-hd-offline.js?v=<?= file_exists(__DIR__ . '/JS2/text-hd-offline.js') ? filemtime(__DIR__ . '/JS2/text-hd-offline.js') : time() ?>"><\/script>');
      w.document.write('<script>');
      w.document.write('(function(){');
      
      if (layout === 'pcb') {
        var chunks = [];
        for (var i = 0; i < items.length; i += 9) {
          chunks.push(items.slice(i, i + 9));
        }
        chunks.forEach(function(chunk, pageIndex) {
          chunk.forEach(function(item, idx) {
            if (generateBarcode && item.main) {
              var id = "code_" + pageIndex + "_" + idx;
              w.document.write('try{JsBarcode("#' + id + '", "' + escapeJs(item.main) + '", {format:"CODE128", displayValue:false, fontSize:11, height:54.5, width:3, margin:0, marginLeft:12, marginRight:12, marginTop:0, marginBottom:0});}catch(e){}');
            }
          });
        });
        w.document.write('Array.prototype.forEach.call(document.querySelectorAll("svg[id^=code_]"), function(svg) { var vb = (svg.getAttribute("viewBox") || "").trim().split(/\\s+/); var vbW = parseFloat(vb[2]), vbH = parseFloat(vb[3]); if (isFinite(vbW) && vbW > 0 && isFinite(vbH) && vbH > 0) { var barW = Math.max(1, vbW - 24); var beforeMm = Math.min(6.96, 23.27 * (vbH / barW)); var targetMm = Math.max(2.0, beforeMm - 1.0); var newH = targetMm * vbW / 23.27; var sy = newH / vbH; Array.prototype.forEach.call(svg.querySelectorAll("rect"), function(r) { var rh = parseFloat(r.getAttribute("height")); if (isFinite(rh)) r.setAttribute("height", (rh * sy).toFixed(3)); }); svg.setAttribute("height", newH.toFixed(3) + "px"); svg.setAttribute("viewBox", "0 0 " + vbW + " " + newH.toFixed(3)); } svg.setAttribute("shape-rendering", "crispEdges"); svg.setAttribute("vector-effect", "non-scaling-stroke"); });');
      } else if (layout === 'custom_size') {
        var widthVal = parseFloat(document.getElementById("customLabelWidth").value) || 50;
        var heightVal = parseFloat(document.getElementById("customLabelHeight").value) || 25;
        var colsVal = parseInt(document.getElementById("customLabelCols").value) || 1;
        var rowsVal = parseInt(document.getElementById("customLabelRows").value) || 1;
        var itemsPerPage = colsVal * rowsVal;

        var pages = [];
        for (var i = 0; i < items.length; i += itemsPerPage) {
          pages.push(items.slice(i, i + itemsPerPage));
        }
        pages.forEach(function(pageItems, pageIndex) {
          pageItems.forEach(function(item, idx) {
            if (generateBarcode && item.main) {
              var svgId = "custom_barcode_" + pageIndex + "_" + idx;
              var bcHeight = Math.max(15, Math.round(heightVal * 1.2));
              w.document.write('try{JsBarcode("#' + svgId + '", "' + escapeJs(item.main) + '", {format:"CODE128", displayValue:false, height:' + bcHeight + ', width:1.5, margin:0});}catch(e){}');
            }
          });
        });
        w.document.write('Array.prototype.forEach.call(document.querySelectorAll("svg[id^=\\\"custom_barcode_\\\"]"), function(svg) { svg.setAttribute("shape-rendering", "crispEdges"); svg.setAttribute("vector-effect", "non-scaling-stroke"); });');
      } else {
        var pages = [];
        for (var i = 0; i < items.length; i += 2) {
          pages.push(items.slice(i, i + 2));
        }
        pages.forEach(function(pageItems, pageIndex) {
          pageItems.forEach(function(item, idx) {
            if (generateBarcode && item.main) {
              var svgId = "np_barcode_" + pageIndex + "_" + idx;
              w.document.write('try{JsBarcode("#' + svgId + '", "' + escapeJs(item.main) + '", {format:"CODE128", displayValue:false, height:26, width:1.8, margin:0});}catch(e){}');
            }
          });
        });
        w.document.write('Array.prototype.forEach.call(document.querySelectorAll("svg[id^=\\\"np_barcode_\\\"]"), function(svg) { svg.setAttribute("shape-rendering", "crispEdges"); svg.setAttribute("vector-effect", "non-scaling-stroke"); });');
      }

      w.document.write('if (window.OfflineTextRenderer && typeof window.OfflineTextRenderer.renderAll === "function") { window.OfflineTextRenderer.renderAll(document, ".hd-text[data-text]"); } else if (window.opener && window.opener.OfflineTextRenderer && typeof window.opener.OfflineTextRenderer.renderAll === "function") { window.opener.OfflineTextRenderer.renderAll(document, ".hd-text[data-text]"); }');
      w.document.write('if (window.QRCodeRuntime && typeof window.QRCodeRuntime.renderAll === "function") { window.QRCodeRuntime.renderAll(document, ".np-qr[data-qr]"); } else if (window.opener && window.opener.QRCodeRuntime && typeof window.opener.QRCodeRuntime.renderAll === "function") { window.opener.QRCodeRuntime.renderAll(document, ".np-qr[data-qr]"); }');
      w.document.write('})();');
      w.document.write('<\/script>');
      w.document.write('</body></html>');
      w.document.close();
    }

    function escapeHtml(text) {
      return String(text)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
    }

    function escapeJs(text) {
      return String(text)
        .replace(/\\/g, '\\\\')
        .replace(/"/g, '\\"')
        .replace(/'/g, "\\'")
        .replace(/\n/g, '\\n')
        .replace(/\r/g, '\\r');
    }

    function updateCustomPreview() {
      var layout = document.getElementById("customLabelType").value;
      var generateBarcode = document.getElementById("customGenerateBarcode").checked;
      var items = parseCustomData();
      var container = document.getElementById("customPreviewContainer");
      var previewCard = document.getElementById("customPreviewCard");

      var sizeInputs = document.getElementById("customSizeInputs");
      if (sizeInputs) {
        sizeInputs.style.display = (layout === 'custom_size') ? 'block' : 'none';
      }

      if (items.length === 0) {
        previewCard.style.display = "none";
        container.innerHTML = "";
        return;
      }

      previewCard.style.display = "block";
      container.innerHTML = "";

      if (layout === 'pcb') {
        var grid = document.createElement("div");
        grid.className = "grid9";
        container.appendChild(grid);

        items.forEach(function(item, idx) {
          var label = document.createElement("div");
          label.className = "label";
          if (!generateBarcode) {
            label.classList.add("no-barcode");
          }
          
          var svgId = "custom_pcb_preview_" + idx;
          if (generateBarcode && item.main) {
            var svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
            svg.id = svgId;
            label.appendChild(svg);
          }
          
          var mainDiv = document.createElement("div");
          mainDiv.className = "pcb-preview-text hd-text";
          mainDiv.setAttribute("data-align", "center");
          mainDiv.setAttribute("data-text", item.main);
          label.appendChild(mainDiv);

          var subtitleDiv = document.createElement("div");
          subtitleDiv.className = "pcb-preview-text hd-text";
          subtitleDiv.setAttribute("data-align", "center");
          subtitleDiv.setAttribute("data-text", item.subtitle);
          label.appendChild(subtitleDiv);

          grid.appendChild(label);

          if (generateBarcode && item.main) {
            try {
              JsBarcode("#" + svgId, String(item.main), {
                format: "CODE128",
                displayValue: false,
                height: 36,
                width: 1.25,
                margin: 0
              });
            } catch (e) {
              console.error("Barcode error:", e);
            }
          }
        });

      } else if (layout === 'custom_size') {
        var widthVal = parseFloat(document.getElementById("customLabelWidth").value) || 50;
        var heightVal = parseFloat(document.getElementById("customLabelHeight").value) || 25;
        var colsVal = parseInt(document.getElementById("customLabelCols").value) || 1;
        var rowsVal = parseInt(document.getElementById("customLabelRows").value) || 1;

        var grid = document.createElement("div");
        grid.style.display = "grid";
        grid.style.gridTemplateColumns = "repeat(" + colsVal + ", " + widthVal + "mm)";
        grid.style.gap = "4mm";
        grid.style.justifyContent = "center";
        container.appendChild(grid);

        items.forEach(function(item, idx) {
          var label = document.createElement("div");
          label.style.width = widthVal + "mm";
          label.style.height = heightVal + "mm";
          label.style.border = "1px dashed var(--line-strong)";
          label.style.padding = "2mm";
          label.style.display = "flex";
          label.style.flexDirection = "column";
          label.style.justifyContent = "center";
          label.style.alignItems = "center";
          label.style.backgroundColor = "var(--card)";
          label.style.boxSizing = "border-box";
          label.style.overflow = "hidden";
          
          var svgId = "custom_size_preview_" + idx;
          if (generateBarcode && item.main) {
            var svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
            svg.id = svgId;
            svg.style.maxWidth = "100%";
            svg.style.height = "auto";
            svg.style.maxHeight = "45%";
            label.appendChild(svg);
          }
          
          var mainDiv = document.createElement("div");
          mainDiv.className = "hd-text";
          mainDiv.style.fontSize = "11px";
          mainDiv.style.fontWeight = "bold";
          mainDiv.style.marginTop = "2px";
          mainDiv.style.textAlign = "center";
          mainDiv.setAttribute("data-align", "center");
          mainDiv.setAttribute("data-text", item.main);
          label.appendChild(mainDiv);

          var subtitleDiv = document.createElement("div");
          subtitleDiv.className = "hd-text";
          subtitleDiv.style.fontSize = "9px";
          subtitleDiv.style.color = "var(--content-muted)";
          subtitleDiv.style.marginTop = "1px";
          subtitleDiv.style.textAlign = "center";
          subtitleDiv.setAttribute("data-align", "center");
          subtitleDiv.setAttribute("data-text", item.subtitle);
          label.appendChild(subtitleDiv);

          if (!generateBarcode) {
            mainDiv.style.marginTop = "0";
            mainDiv.style.fontSize = "13px";
            subtitleDiv.style.fontSize = "10px";
            subtitleDiv.style.marginTop = "2px";
          }

          grid.appendChild(label);

          if (generateBarcode && item.main) {
            try {
              var bcHeight = Math.max(15, Math.round(heightVal * 1.2));
              JsBarcode("#" + svgId, String(item.main), {
                format: "CODE128",
                displayValue: false,
                height: bcHeight,
                width: 1.5,
                margin: 0
              });
            } catch (e) {
              console.error("Barcode error:", e);
            }
          }
        });

      } else if (layout === 'ke_modem') {
        var grid = document.createElement("div");
        grid.style.display = "flex";
        grid.style.flexDirection = "column";
        grid.style.gap = "16px";
        container.appendChild(grid);

        var effectiveItems = items.length > 0 ? items : [
          { main: "KE", subtitle: "MODEM" },
          { main: "KE", subtitle: "MODEM" },
          { main: "KE", subtitle: "MODEM" },
          { main: "KE", subtitle: "MODEM" },
          { main: "KE", subtitle: "MODEM" },
          { main: "KE", subtitle: "MODEM" }
        ];

        var pages = [];
        for (var i = 0; i < effectiveItems.length; i += 6) {
          pages.push(effectiveItems.slice(i, i + 6));
        }

        pages.forEach(function(pageItems, pageIdx) {
          var card = document.createElement("div");
          card.style.background = "#ffffff";
          card.style.border = "1px solid var(--line-strong, #ccc)";
          card.style.borderRadius = "12px";
          card.style.padding = "14px";
          card.style.boxShadow = "0 2px 8px rgba(0,0,0,0.05)";

          var labelHeader = document.createElement("div");
          labelHeader.style.fontSize = "12px";
          labelHeader.style.fontWeight = "bold";
          labelHeader.style.color = "var(--content-muted, #666)";
          labelHeader.style.marginBottom = "10px";
          labelHeader.textContent = "Lembar " + (pageIdx + 1) + " (Layout Ke Modem - 6 Sub-label)";
          card.appendChild(labelHeader);

          var sheetFlex = document.createElement("div");
          sheetFlex.style.display = "grid";
          sheetFlex.style.gridTemplateColumns = "repeat(auto-fit, minmax(240px, 1fr))";
          sheetFlex.style.gap = "16px";
          card.appendChild(sheetFlex);

          for (var g = 0; g < 2; g++) {
            var groupDiv = document.createElement("div");
            groupDiv.style.display = "grid";
            groupDiv.style.gridTemplateColumns = "repeat(3, 1fr)";
            groupDiv.style.border = "1.5px dashed #333";
            groupDiv.style.borderRadius = "3px";
            groupDiv.style.overflow = "hidden";
            groupDiv.style.background = "#fff";

            for (var s = 0; s < 3; s++) {
              var idx = g * 3 + s;
              var item = pageItems[idx] || { main: "KE", subtitle: "MODEM" };
              var sub = document.createElement("div");
              sub.style.padding = "12px 4px";
              sub.style.textAlign = "center";
              sub.style.display = "flex";
              sub.style.flexDirection = "column";
              sub.style.justifyContent = "center";
              sub.style.alignItems = "center";
              sub.style.minHeight = "64px";
              if (s < 2) {
                sub.style.borderRight = "1px solid #333";
              }

              var line1 = document.createElement("div");
              line1.style.fontSize = "13px";
              line1.style.fontWeight = "bold";
              line1.style.lineHeight = "1.1";
              line1.style.color = "#000";
              line1.style.fontFamily = "Arial, sans-serif";
              line1.style.letterSpacing = "0.02em";
              line1.textContent = (item.main || "KE").toUpperCase();
              sub.appendChild(line1);

              var line2 = document.createElement("div");
              line2.style.fontSize = "13px";
              line2.style.fontWeight = "bold";
              line2.style.lineHeight = "1.1";
              line2.style.color = "#000";
              line2.style.fontFamily = "Arial, sans-serif";
              line2.style.letterSpacing = "0.02em";
              line2.textContent = (item.subtitle || "MODEM").toUpperCase();
              sub.appendChild(line2);

              groupDiv.appendChild(sub);
            }
            sheetFlex.appendChild(groupDiv);
          }
          grid.appendChild(card);
        });

      } else {
        var grid = document.createElement("div");
        grid.className = "nameplate-preview-grid";
        container.appendChild(grid);

        items.forEach(function(item, idx) {
          var card = document.createElement("div");
          card.className = "nameplate-card";
          if (!generateBarcode) card.classList.add("no-barcode");
          if (!item.qr) card.classList.add("no-qr");
          
          var body = document.createElement("div");
          body.className = "np-body";
          card.appendChild(body);

          var npBarcode = document.createElement("div");
          npBarcode.className = "np-barcode";
          body.appendChild(npBarcode);

          var meta = document.createElement("div");
          meta.className = "np-meta";
          npBarcode.appendChild(meta);

          var metaText = document.createElement("div");
          metaText.className = "np-meta-text hd-text";
          metaText.setAttribute("data-align", "center");
          metaText.setAttribute("data-text", item.subtitle);
          meta.appendChild(metaText);

          var svgId = "custom_np_preview_" + idx;
          if (generateBarcode && item.main) {
            var svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
            svg.id = svgId;
            npBarcode.appendChild(svg);
          }

          var numDiv = document.createElement("div");
          numDiv.className = "np-number";
          var mainParts = item.main.split(/\s+/).filter(Boolean);
          mainParts.forEach(function(part) {
            var span = document.createElement("span");
            span.textContent = part;
            numDiv.appendChild(span);
            numDiv.appendChild(document.createTextNode(" "));
          });
          npBarcode.appendChild(numDiv);

          var qrWrap = document.createElement("div");
          qrWrap.className = "np-qr-wrap";
          body.appendChild(qrWrap);

          if (item.qr) {
            var qrLabel = document.createElement("div");
            qrLabel.className = "np-qr-label hd-text";
            qrLabel.setAttribute("data-align", "right");
            qrLabel.setAttribute("data-text", "Garansi 5 Tahun");
            qrWrap.appendChild(qrLabel);

            var qrSvg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
            qrSvg.setAttribute("class", "np-qr");
            qrSvg.setAttribute("data-qr", item.qr);
            qrWrap.appendChild(qrSvg);
          }

          grid.appendChild(card);

          if (generateBarcode && item.main) {
            try {
              JsBarcode("#" + svgId, String(item.main), {
                format: "CODE128",
                displayValue: false,
                height: 42,
                width: 3.0,
                margin: 0
              });
            } catch (e) {
              console.error("Barcode error:", e);
            }
          }
        });

        if (window.QRCodeRuntime && typeof window.QRCodeRuntime.renderAll === "function") {
          window.QRCodeRuntime.renderAll(container, ".np-qr[data-qr]");
        } else if (window.OfflineQRCode && typeof window.OfflineQRCode.renderAll === "function") {
          window.OfflineQRCode.renderAll(".np-qr[data-qr]");
        }
      }

      if (window.OfflineTextRenderer && typeof window.OfflineTextRenderer.renderAll === "function") {
        window.OfflineTextRenderer.renderAll(container, ".hd-text[data-text]");
      }
    }

    function updateCopyCountConstraint() {
      var layout = document.getElementById("customLabelType").value;
      var copyInput = document.getElementById("customCopyCount");
      var helpText = document.getElementById("customCopyHelp");
      if (!copyInput) return;
      
      var val = parseInt(copyInput.value);
      
      if (layout === 'pcb') {
        copyInput.max = "9";
        if (val > 9) {
          copyInput.value = 9;
          val = 9;
        }
        if (helpText) {
          helpText.textContent = "Maksimal 9 copy.";
        }
      } else if (layout === 'nameplate') {
        copyInput.removeAttribute("max");
        if (helpText) {
          helpText.textContent = "Bebas/unlimited.";
        }
      } else if (layout === 'ke_modem') {
        copyInput.removeAttribute("max");
        if (helpText) {
          helpText.textContent = "1 copy = 6 sub-label (1 lembar nameplate). Bebas/unlimited.";
        }
      } else {
        copyInput.removeAttribute("max");
        if (helpText) {
          helpText.textContent = "Bebas/unlimited.";
        }
      }
      
      updateCustomPreview();
    }

    function initSidebarDropdowns() {
      document.querySelectorAll(".nav-dropdown-toggle").forEach(function (btn) {
        btn.addEventListener("click", function (e) {
          e.preventDefault();
          var parent = btn.closest(".nav-dropdown");
          if (parent) {
            parent.classList.toggle("open");
          }
        });
      });
    }

    function initEvSnPrint() {
      var tabBtnRange = document.getElementById("tabBtnRange");
      var tabBtnManual = document.getElementById("tabBtnManual");
      var panelRange = document.getElementById("panelRangeMode");
      var panelManual = document.getElementById("panelManualMode");

      var snPrefix1 = document.getElementById("snPrefix1");
      var snPrefix2 = document.getElementById("snPrefix2");
      var snStartNum = document.getElementById("snStartNum");
      var snEndNum = document.getElementById("snEndNum");
      var snDigits = document.getElementById("snDigits");
      var btnApplyRange = document.getElementById("btnApplyRange");
      var btnLoadExample = document.getElementById("btnLoadExample");

      var snManualTextarea = document.getElementById("snManualTextarea");
      var snMonth = document.getElementById("snMonth");
      var snYear = document.getElementById("snYear");
      var snCopies = document.getElementById("snCopies");
      var snOffsetY = document.getElementById("snOffsetY");
      var snPrinterMode = document.getElementById("snPrinterMode");
      var btnPrintSn = document.getElementById("printBtn");
      var btnSnReset = document.getElementById("btnSnReset");
      var snSizeLabel = document.getElementById("snSizeLabel");

      var snPreviewScrollArea = document.getElementById("snPreviewScrollArea");
      var snCountLabel = document.getElementById("snCountLabel");

      if (!btnPrintSn || !snPreviewScrollArea) {
        return;
      }

      var currentMode = "range";

      function setModeTabActive(mode) {
        currentMode = mode;
        var isRange = (mode === "range");
        if (tabBtnRange) {
          tabBtnRange.style.cssText = isRange
            ? "background: var(--studio-primary) !important; border-color: var(--studio-primary) !important; color: #ffffff !important;"
            : "";
        }
        if (tabBtnManual) {
          tabBtnManual.style.cssText = !isRange
            ? "background: var(--studio-primary) !important; border-color: var(--studio-primary) !important; color: #ffffff !important;"
            : "";
        }
        if (panelRange) panelRange.style.display = isRange ? "block" : "none";
        if (panelManual) panelManual.style.display = !isRange ? "block" : "none";
        updateSnPreview();
      }

      if (tabBtnRange && tabBtnManual) {
        tabBtnRange.addEventListener("click", function () {
          setModeTabActive("range");
        });

        tabBtnManual.addEventListener("click", function () {
          setModeTabActive("manual");
        });
      }

      if (snPrinterMode && snSizeLabel) {
        snPrinterMode.addEventListener("change", function () {
          snSizeLabel.textContent = (snPrinterMode.value === "continuous")
            ? "80mm x 32mm include Gap 4mm"
            : "80mm x 28mm, Gap 4mm";
        });
      }

      if (btnSnReset) {
        btnSnReset.addEventListener("click", function () {
          if (snPrefix1) snPrefix1.value = "M06012EF";
          if (snPrefix2) snPrefix2.value = "OHDE";
          if (snStartNum) snStartNum.value = "5";
          if (snEndNum) snEndNum.value = "10";
          if (snDigits) snDigits.value = "4";
          if (snCopies) snCopies.value = "1";
          if (snOffsetY) snOffsetY.value = "5";
          if (snManualTextarea) snManualTextarea.value = "M06012EFOHDE0005\nM06012EFOHDE0009\nM06012EFOHDE0010";
          setModeTabActive("range");
        });
      }

      function padZero(num, size) {
        var s = String(num);
        while (s.length < size) s = "0" + s;
        return s;
      }

      function parseSnItem(raw) {
        var clean = String(raw || "").replace(/^\uFEFF/, "").trim();
        if (!clean) return null;

        var line1 = "";
        var line2 = "";
        var qrPayload = clean.replace(/[\s|]+/g, "");

        if (/[\s|]/.test(clean)) {
          var parts = clean.split(/[\s|]+/).filter(Boolean);
          if (parts.length >= 2) {
            line1 = parts[0];
            line2 = parts[1];
          } else {
            line1 = parts[0];
            line2 = "";
          }
        } else if (clean.length === 16) {
          line1 = clean.substring(0, 8);
          line2 = clean.substring(8);
        } else if (clean.length > 8) {
          line1 = clean.substring(0, 8);
          line2 = clean.substring(8);
        } else {
          line1 = clean;
          line2 = "";
        }

        return {
          raw: clean,
          line1: line1,
          line2: line2,
          qr: qrPayload
        };
      }

      function getSnItems() {
        var items = [];
        if (currentMode === "range") {
          var p1 = (snPrefix1 ? snPrefix1.value.trim() : "") || "M06012EF";
          var p2 = (snPrefix2 ? snPrefix2.value.trim() : "") || "OHDE";
          var sNum = parseInt(snStartNum ? snStartNum.value : 0, 10);
          var eNum = parseInt(snEndNum ? snEndNum.value : 0, 10);
          var digits = parseInt(snDigits ? snDigits.value : 4, 10) || 4;

          if (isNaN(sNum)) sNum = 0;
          if (isNaN(eNum)) eNum = 0;
          if (sNum > eNum) {
            var temp = sNum; sNum = eNum; eNum = temp;
          }

          var limit = Math.min(eNum - sNum + 1, 500);
          for (var i = 0; i < limit; i++) {
            var counter = sNum + i;
            var counterStr = padZero(counter, digits);
            var fullRaw = p1 + p2 + counterStr;
            items.push({
              raw: fullRaw,
              line1: p1,
              line2: p2 + counterStr,
              qr: fullRaw
            });
          }
        } else {
          var text = snManualTextarea ? snManualTextarea.value : "";
          var lines = text.replace(/\r\n/g, "\n").replace(/\r/g, "\n").split("\n");
          for (var j = 0; j < lines.length; j++) {
            var parsed = parseSnItem(lines[j]);
            if (parsed) {
              items.push(parsed);
            }
          }
        }
        return items;
      }

      function updateSnPreview() {
        var items = getSnItems();
        var copies = parseInt(snCopies ? snCopies.value : 1, 10) || 1;
        var month = snMonth ? snMonth.value : "Agustus";
        var year = snYear ? snYear.value : "2026";
        var prodText = "Produksi : " + month + " - " + year;
        var offsetY = parseFloat(snOffsetY ? snOffsetY.value : 5);
        if (isNaN(offsetY)) offsetY = 5;

        if (snCountLabel) {
          snCountLabel.textContent = items.length * copies;
        }

        if (items.length === 0) {
          snPreviewScrollArea.innerHTML = '<div style="color: #9ca3af; font-size: 14px; padding: 30px; text-align: center;">Tidak ada data Serial Number untuk ditampilkan.</div>';
          return;
        }

        var html = '';
        var previewLimit = Math.min(items.length, 300);
        for (var idx = 0; idx < previewLimit; idx++) {
          var item = items[idx];
          for (var c = 0; c < Math.min(copies, 2); c++) {
            html += '<div class="ev-sn-preview-item" style="width: 80mm; height: 28mm; background: #ffffff; border-radius: 3.5mm; padding: 0 3.2mm; display: flex; flex-direction: row; align-items: flex-start; box-sizing: border-box; overflow: hidden; position: relative; box-shadow: 0 4px 10px rgba(0,0,0,0.3); flex-shrink: 0;">';
            html += '  <div class="ev-sn-content-row" style="display: flex; flex-direction: row; align-items: center; width: 100%; height: 21mm; margin-top: ' + offsetY + 'mm;">';
            html += '    <div class="ev-sn-qr-box" style="width: 20mm; height: 20mm; flex-shrink: 0; display: flex; align-items: center; justify-content: center;">';
            html += '      <svg class="np-qr" data-qr="' + escapeHtml(item.qr) + '" style="width:100%; height:100%; display:block;"></svg>';
            html += '    </div>';
            html += '    <div style="flex: 1; height: 100%; display: flex; flex-direction: column; justify-content: space-between; padding-left: 3.5mm; overflow: hidden; box-sizing: border-box;">';
            html += '      <div style="font-family: Arial, sans-serif; font-size: 8pt; font-weight: 700; color: #111; line-height: 1; margin: 0;">Nomor Serial:</div>';
            html += '      <div style="display: flex; flex-direction: column; justify-content: center; line-height: 0.92; margin: 0.4mm 0;">';
            html += '        <div style="font-family: Arial, \'Arial Black\', sans-serif; font-size: 18pt; font-weight: 900; color: #000; letter-spacing: 0.025em; white-space: nowrap;">' + escapeHtml(item.line1) + '</div>';
            html += '        <div style="font-family: Arial, \'Arial Black\', sans-serif; font-size: 18pt; font-weight: 900; color: #000; letter-spacing: 0.025em; white-space: nowrap;">' + escapeHtml(item.line2) + '</div>';
            html += '      </div>';
            html += '      <div style="font-family: Arial, sans-serif; font-size: 8.5pt; font-weight: 700; color: #111; line-height: 1; margin: 0;">' + escapeHtml(prodText) + '</div>';
            html += '    </div>';
            html += '  </div>';
            html += '</div>';
          }
        }
        if (items.length > previewLimit) {
          html += '<div style="color: #cbd5e1; font-size: 12px; margin-top: 8px;">(Menampilkan preview ' + previewLimit + ' dari ' + items.length + ' nomor serial)</div>';
        }

        snPreviewScrollArea.innerHTML = html;

        if (window.QRCodeRuntime && typeof window.QRCodeRuntime.renderAll === "function") {
          window.QRCodeRuntime.renderAll(snPreviewScrollArea, ".np-qr[data-qr]");
        }
      }

      if (btnApplyRange) {
        btnApplyRange.addEventListener("click", updateSnPreview);
      }
      if (btnLoadExample) {
        btnLoadExample.addEventListener("click", function () {
          currentMode = "manual";
          if (tabBtnManual) tabBtnManual.click();
          if (snManualTextarea) {
            snManualTextarea.value = "M06012EFOHDE0005\nM06012EFOHDE0009\nM06012EFOHDE0010";
          }
          if (snMonth) snMonth.value = "Agustus";
          if (snYear) snYear.value = "2026";
          if (snOffsetY) snOffsetY.value = "5";
          updateSnPreview();
        });
      }

      [snPrefix1, snPrefix2, snStartNum, snEndNum, snDigits, snMonth, snYear, snCopies, snOffsetY].forEach(function (el) {
        if (el) el.addEventListener("input", updateSnPreview);
      });
      if (snManualTextarea) {
        snManualTextarea.addEventListener("input", updateSnPreview);
      }

      function printSnLabels() {
        var items = getSnItems();
        if (items.length === 0) {
          alert("Tidak ada nomor serial untuk dicetak.");
          return;
        }

        var copies = parseInt(snCopies ? snCopies.value : 1, 10) || 1;
        var month = snMonth ? snMonth.value : "Agustus";
        var year = snYear ? snYear.value : "2026";
        var prodText = "Produksi : " + month + " - " + year;
        var mode = snPrinterMode ? snPrinterMode.value : "gap_sensor";
        var offsetY = parseFloat(snOffsetY ? snOffsetY.value : 5);
        if (isNaN(offsetY)) offsetY = 5;

        var pageHeightMm = (mode === "continuous") ? 32 : 28;
        var pageHeight = pageHeightMm + "mm";
        var maxSnRowMm = Math.max(16, pageHeightMm - Math.max(0, offsetY) - 0.2).toFixed(2);
        var totalPrinted = items.length * copies;

        // AJAX log save
        try {
          var fd = new FormData();
          fd.append("action", "save_ev_sn_log");
          fd.append("total_printed", totalPrinted);
          fd.append("start_sn", items[0].raw);
          fd.append("end_sn", items[items.length - 1].raw);
          fd.append("prod_date", prodText);
          fetch(window.location.href, { method: "POST", body: fd });
        } catch (e) {}

        var w = window.open("", "_blank");
        if (!w) {
          alert("Pop-up window diblokir oleh browser. Harap izinkan pop-up untuk mencetak.");
          return;
        }

        w.document.write('<!DOCTYPE html><html lang="en" translate="no" class="notranslate"><head><meta charset="UTF-8"><meta name="google" content="notranslate"><title>Print SN EV Charge</title>');
        w.document.write('<style>');
        w.document.write('@page { size: 80mm ' + pageHeight + '; margin: 0 !important; }');
        w.document.write('* { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }');
        w.document.write('@media print { html, body { background: #fff !important; width: 80mm; margin: 0 !important; padding: 0 !important; } .ev-sn-sticker { page-break-inside: avoid; break-inside: avoid; page-break-after: always; break-after: page; box-shadow: none !important; border: none !important; } .ev-sn-sticker:last-of-type { page-break-after: auto !important; break-after: auto !important; } .screen-btn-bar { display: none !important; } }');
        w.document.write('.ev-sn-sticker { width: 80mm; height: ' + pageHeight + '; max-height: ' + pageHeight + '; background: #ffffff; color: #000000; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif; padding: 0 3.2mm; display: flex; flex-direction: row; align-items: flex-start; overflow: hidden; box-sizing: border-box; }');
        w.document.write('.ev-sn-content-row { display: flex; flex-direction: row; align-items: center; width: 100%; height: 21mm; max-height: ' + maxSnRowMm + 'mm; margin-top: ' + offsetY + 'mm; overflow: hidden; }');
        w.document.write('.ev-sn-qr { width: 20mm; height: 20mm; flex-shrink: 0; display: flex; align-items: center; justify-content: center; }');
        w.document.write('.ev-sn-qr svg { width: 100%; height: 100%; display: block; }');
        w.document.write('.ev-sn-info { flex: 1; height: 100%; display: flex; flex-direction: column; justify-content: space-between; padding-left: 3.5mm; overflow: hidden; box-sizing: border-box; text-align: left; }');
        w.document.write('.ev-sn-title { font-size: 8pt; font-weight: 700; color: #111; line-height: 1; margin: 0; }');
        w.document.write('.ev-sn-code-box { display: flex; flex-direction: column; justify-content: center; line-height: 0.92; margin: 0.4mm 0; }');
        w.document.write('.ev-sn-code-line { font-family: Arial, "Arial Black", sans-serif; font-size: 18pt; font-weight: 900; color: #000; letter-spacing: 0.025em; white-space: nowrap; }');
        w.document.write('.ev-sn-date { font-size: 8.5pt; font-weight: 700; color: #111; line-height: 1; margin: 0; }');
        w.document.write('</style></head><body>');
        w.document.write('<div class="screen-btn-bar"><button class="screen-btn" onclick="window.print()">&#128438; Cetak Sekarang (Print)</button></div>');

        for (var i = 0; i < items.length; i++) {
          var it = items[i];
          for (var c = 0; c < copies; c++) {
            w.document.write('<div class="ev-sn-sticker">');
            w.document.write('  <div class="ev-sn-content-row">');
            w.document.write('    <div class="ev-sn-qr">');
            w.document.write('      <svg class="np-qr" data-qr="' + escapeHtml(it.qr) + '"></svg>');
            w.document.write('    </div>');
            w.document.write('    <div class="ev-sn-info">');
            w.document.write('      <div class="ev-sn-title">Nomor Serial:</div>');
            w.document.write('      <div class="ev-sn-code-box">');
            w.document.write('        <div class="ev-sn-code-line">' + escapeHtml(it.line1) + '</div>');
            w.document.write('        <div class="ev-sn-code-line">' + escapeHtml(it.line2) + '</div>');
            w.document.write('      </div>');
            w.document.write('      <div class="ev-sn-date">' + escapeHtml(prodText) + '</div>');
            w.document.write('    </div>');
            w.document.write('  </div>');
            w.document.write('</div>');
          }
        }

        w.document.write('<script src="JS2/qrcode-generator.min.js"><\/script>');
        w.document.write('<script src="JS2/qrcode-offline.js"><\/script>');
        w.document.write('<script>');
        w.document.write('if (window.QRCodeRuntime && typeof window.QRCodeRuntime.renderAll === "function") { window.QRCodeRuntime.renderAll(document, ".np-qr[data-qr]"); } else if (window.opener && window.opener.QRCodeRuntime) { window.opener.QRCodeRuntime.renderAll(document, ".np-qr[data-qr]"); }');
        w.document.write('setTimeout(function() { window.print(); }, 250);');
        w.document.write('<\/script>');
        w.document.write('</body></html>');
        w.document.close();
      }

      if (btnPrintSn) {
        btnPrintSn.addEventListener("click", printSnLabels);
      }

      updateSnPreview();
    }

    function initCustomPrint() {
      var printBtn = document.getElementById("customPrintBtn");
      if (printBtn) {
        printBtn.addEventListener("click", printCustomLabels);
      }

      var openCanvasBtn = document.getElementById("customOpenInCanvasBtn");
      if (openCanvasBtn) {
        openCanvasBtn.addEventListener("click", function () {
          var layoutEl = document.getElementById("customLabelType");
          var layout = layoutEl ? layoutEl.value : "custom_size";
          var generateBarcode = !!(document.getElementById("customGenerateBarcode") && document.getElementById("customGenerateBarcode").checked);
          var widthVal = parseFloat((document.getElementById("customLabelWidth") || {}).value) || 50;
          var heightVal = parseFloat((document.getElementById("customLabelHeight") || {}).value) || 25;
          var colsVal = parseInt((document.getElementById("customLabelCols") || {}).value, 10) || 1;
          var rowsVal = parseInt((document.getElementById("customLabelRows") || {}).value, 10) || 1;
          var copyCount = parseInt((document.getElementById("customCopyCount") || {}).value, 10) || 1;
          var mainText = (document.getElementById("customMainTextarea") || {}).value || "";
          var subText = (document.getElementById("customSubtitleTextarea") || {}).value || "";
          var qrText = (document.getElementById("customQrTextarea") || {}).value || "";
          var items = [];
          try { items = parseCustomData(); } catch (e) {}

          var payload = {
            source: "custom_print",
            layout: layout,
            generateBarcode: generateBarcode,
            widthMm: widthVal,
            heightMm: heightVal,
            cols: colsVal,
            rows: rowsVal,
            copyCount: copyCount,
            mainText: mainText,
            subText: subText,
            qrText: qrText,
            items: items,
            ts: Date.now()
          };
          try {
            localStorage.setItem("fc_import_payload", JSON.stringify(payload));
          } catch (e) {
            alert("Gagal mengirim data ke Canvas: " + e.message);
            return;
          }
          window.location.href = "userview.php?menu=canvas&from=custom";
        });
      }
      
      var copyInput = document.getElementById("customCopyCount");
      if (copyInput) {
        copyInput.addEventListener("wheel", function(e) {
          e.preventDefault();
          var step = parseInt(copyInput.step) || 1;
          var val = parseInt(copyInput.value) || 1;
          if (e.deltaY < 0) {
            var maxVal = copyInput.max ? parseInt(copyInput.max) : Infinity;
            if (val + step <= maxVal) {
              copyInput.value = val + step;
              copyInput.dispatchEvent(new Event("input"));
            }
          } else {
            var minVal = copyInput.min ? parseInt(copyInput.min) : 1;
            if (val - step >= minVal) {
              copyInput.value = val - step;
              copyInput.dispatchEvent(new Event("input"));
            }
          }
        }, { passive: false });
      }
      
      updateCopyCountConstraint();
    }
    function initAllModules() {
      initSidebarDropdowns();
      initEvSnPrint();
      initCustomPrint();
    }
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", initAllModules);
    } else {
      initAllModules();
    }
  </script>
  <?php require_once __DIR__ . '/print_template_helper.php'; echo renderCustomKeModemTemplateJsHelper(); ?>
  <script src="JS2/machine-id-print.js?v=<?= file_exists(__DIR__ . '/JS2/machine-id-print.js') ? filemtime(__DIR__ . '/JS2/machine-id-print.js') : time() ?>"></script>
  <?php if ($menu === 'canvas'): ?>
  <script src="JS2/free-canvas.js?v=<?= file_exists(__DIR__ . '/JS2/free-canvas.js') ? filemtime(__DIR__ . '/JS2/free-canvas.js') : time() ?>"></script>
  <?php endif; ?>
  <?php include 'export_record_modal.php'; ?>
</body>
</html>




