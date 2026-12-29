<?php
/**
 * Local Offline/Online Print Template Storage API
 * Stores custom canvas layouts for PCB Barcode, EV Charge Barcode, and Nameplate 12FR
 * inside data/print_templates.json (no database required).
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/print_template_helper.php';

$allowedTypes = ['pcb', 'ev_charger', 'nameplate', 'ke_modem'];
$action = isset($_REQUEST['action']) ? trim((string) $_REQUEST['action']) : 'get_all';

if ($action === 'get_all') {
    $all = loadAllCustomPrintTemplates();
    $result = [];
    foreach ($allowedTypes as $t) {
        $result[$t] = isset($all[$t]) && is_array($all[$t]) ? $all[$t] : null;
    }
    echo json_encode(['success' => true, 'templates' => $result], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'get') {
    $type = isset($_REQUEST['type']) ? trim((string) $_REQUEST['type']) : '';
    if (!in_array($type, $allowedTypes, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Tipe template tidak valid.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $tpl = loadCustomPrintTemplate($type);
    echo json_encode(['success' => true, 'type' => $type, 'template' => $tpl], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'save') {
    $rawBody = file_get_contents('php://input');
    $payload = json_decode((string) $rawBody, true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }

    $type = isset($payload['type']) ? trim((string) $payload['type']) : '';
    if (!in_array($type, $allowedTypes, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Tipe template tidak valid.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $tpl = $payload['template'] ?? null;
    if (is_string($tpl)) {
        $tpl = json_decode($tpl, true);
    }
    if (!is_array($tpl) || !isset($tpl['canvas']) || !is_array($tpl['canvas']) || !isset($tpl['elements']) || !is_array($tpl['elements'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Format template canvas tidak valid.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $tpl['updated_at'] = date('Y-m-d H:i:s');
    $tpl['type'] = $type;

    $all = loadAllCustomPrintTemplates();
    $all[$type] = $tpl;
    if (!saveAllCustomPrintTemplates($all)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Gagal menyimpan file template ke data/print_templates.json.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'success' => true,
        'type' => $type,
        'message' => 'Desain berhasil diterapkan ke mode online.',
        'updated_at' => $tpl['updated_at']
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'reset') {
    $rawBody = file_get_contents('php://input');
    $payload = json_decode((string) $rawBody, true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }

    $type = isset($payload['type']) ? trim((string) $payload['type']) : '';
    if (!in_array($type, $allowedTypes, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Tipe template tidak valid.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $all = loadAllCustomPrintTemplates();
    unset($all[$type]);
    if (!saveAllCustomPrintTemplates($all)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Gagal mereset template.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'success' => true,
        'type' => $type,
        'message' => 'Desain dikembalikan ke bawaan pabrik.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'error' => 'Aksi tidak dikenal.'], JSON_UNESCAPED_UNICODE);
