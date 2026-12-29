<?php
/**
 * Shared Print Template Helper
 * Reads/writes custom canvas designs in data/print_templates.json and
 * emits exact mm-positioned HTML + JS barcode/QR rendering scripts
 * for PCB Barcode, EV Charge Barcode, and Nameplate 12FR printouts.
 */

function getPrintTemplatesFilePath() {
    $dataDir = __DIR__ . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($dataDir)) {
        @mkdir($dataDir, 0777, true);
    }
    return $dataDir . DIRECTORY_SEPARATOR . 'print_templates.json';
}

function loadAllCustomPrintTemplates() {
    $file = getPrintTemplatesFilePath();
    if (!is_file($file)) {
        return [];
    }
    $raw = @file_get_contents($file);
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = @json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function saveAllCustomPrintTemplates(array $all) {
    $file = getPrintTemplatesFilePath();
    $json = json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }
    return @file_put_contents($file, $json, LOCK_EX) !== false;
}

function loadCustomPrintTemplate($type) {
    $all = loadAllCustomPrintTemplates();
    if (!isset($all[$type]) || !is_array($all[$type])) {
        return null;
    }
    $tpl = $all[$type];
    if (!isset($tpl['canvas']) || !is_array($tpl['canvas']) || !isset($tpl['elements']) || !is_array($tpl['elements'])) {
        return null;
    }
    if (empty($tpl['elements'])) {
        return null;
    }
    return $tpl;
}

function ptResolveTokens($raw, array $tokens) {
    $text = (string) $raw;
    return preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', function ($m) use ($tokens) {
        $key = strtolower($m[1]);
        if (array_key_exists($key, $tokens)) {
            return (string) $tokens[$key];
        }
        return '';
    }, $text);
}

function ptEscHtml($s) {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/**
 * Generates a full standalone HTML print document (intercepted automatically by AppPrinter)
 * from a saved Free Canvas template and a list of per-label token arrays.
 *
 * @param array  $template  Saved template { canvas: {...}, elements: [...] }
 * @param array  $items     Array of token maps, e.g. [['barcode'=>'...','nomor'=>'...','batch'=>'...','custom_text'=>'...']]
 * @param string $title     Window/preview title
 * @param string $assetBase Optional base URL prefix for JS2/ assets
 * @return string Complete HTML string
 */
function buildCustomTemplatePrintHtml(array $template, array $items, $title = 'Cetak Barcode', $assetBase = '') {
    $canvas = $template['canvas'];
    $elements = $template['elements'];

    $slotW = max(5.0, (float) ($canvas['widthMm'] ?? 26.65));
    $slotH = max(5.0, (float) ($canvas['heightMm'] ?? 11.34));
    $cols = max(1, (int) ($canvas['printCols'] ?? 1));
    $rows = max(1, (int) ($canvas['printRows'] ?? 1));
    $gapX = max(0.0, (float) ($canvas['printGapXMm'] ?? 0));
    $gapY = max(0.0, (float) ($canvas['printGapYMm'] ?? 0));
    $offsetX = (float) ($canvas['printOffsetXMm'] ?? 0);
    $offsetY = (float) ($canvas['printOffsetYMm'] ?? 0);
    $pageW = !empty($canvas['printPageWMm']) ? (float) $canvas['printPageWMm'] : ($cols * $slotW + max(0, $cols - 1) * $gapX);
    $pageH = !empty($canvas['printPageHMm']) ? (float) $canvas['printPageHMm'] : ($rows * $slotH + max(0, $rows - 1) * $gapY);
    $bg = isset($canvas['bg']) && is_string($canvas['bg']) ? $canvas['bg'] : '#ffffff';

    $perPage = $cols * $rows;
    $chunks = array_chunk($items, $perPage);
    $barcodeJobs = [];
    $jobIdx = 0;

    $pagesHtml = '';
    foreach ($chunks as $pageIndex => $chunk) {
        $pagesHtml .= '<div class="page" style="position:relative;width:' . $pageW . 'mm;height:' . $pageH . 'mm;background:#fff;overflow:hidden;box-sizing:border-box;page-break-inside:avoid;break-inside:avoid;page-break-after:always;break-after:page;">';
        $pagesHtml .= '<div style="position:absolute;left:' . $offsetX . 'mm;top:' . $offsetY . 'mm;display:grid;grid-template-columns:repeat(' . $cols . ',' . $slotW . 'mm);grid-auto-rows:' . $slotH . 'mm;column-gap:' . $gapX . 'mm;row-gap:' . $gapY . 'mm;">';

        for ($s = 0; $s < $perPage; $s++) {
            if (!isset($chunk[$s])) {
                $pagesHtml .= '<div style="width:' . $slotW . 'mm;height:' . $slotH . 'mm;"></div>';
                continue;
            }
            $tokens = is_array($chunk[$s]) ? $chunk[$s] : [];
            $lowerTokens = [];
            foreach ($tokens as $tk => $tv) {
                $lowerTokens[strtolower((string) $tk)] = (string) $tv;
            }
            $lowerTokens['index'] = (string) ($pageIndex * $perPage + $s + 1);

            $pagesHtml .= '<div class="label" style="position:relative;width:' . $slotW . 'mm;height:' . $slotH . 'mm;background:' . ptEscHtml($bg) . ';overflow:hidden;box-sizing:border-box;">';

            foreach ($elements as $el) {
                if (!is_array($el) || (isset($el['visible']) && !$el['visible'])) {
                    continue;
                }
                $type = (string) ($el['type'] ?? '');
                $x = (float) ($el['x'] ?? 0);
                $y = (float) ($el['y'] ?? 0);
                $w = max(0.2, (float) ($el['w'] ?? 10));
                $h = max(0.2, (float) ($el['h'] ?? 5));
                $rot = (float) ($el['rotation'] ?? 0);
                $opacity = isset($el['opacity']) ? (float) $el['opacity'] : 1;

                $wrapStyle = "position:absolute;left:{$x}mm;top:{$y}mm;width:{$w}mm;height:{$h}mm;opacity:{$opacity};transform:rotate({$rot}deg);transform-origin:center center;box-sizing:border-box;overflow:hidden;";
                $inner = '';

                if ($type === 'text') {
                    $resolved = ptResolveTokens($el['text'] ?? '', $lowerTokens);
                    $fontFamily = ptEscHtml($el['fontFamily'] ?? 'Arial');
                    $fontSizePt = (float) ($el['fontSizePt'] ?? 8);
                    $fontWeight = ptEscHtml($el['fontWeight'] ?? 'normal');
                    $fontStyle = ptEscHtml($el['fontStyle'] ?? 'normal');
                    $textDec = ptEscHtml($el['textDecoration'] ?? 'none');
                    $textAlign = ptEscHtml($el['textAlign'] ?? 'left');
                    $vAlign = (string) ($el['verticalAlign'] ?? 'middle');
                    $jc = $vAlign === 'top' ? 'flex-start' : ($vAlign === 'bottom' ? 'flex-end' : 'center');
                    $lineHeight = (float) ($el['lineHeight'] ?? 1.15);
                    $letterSpacing = (float) ($el['letterSpacing'] ?? 0);
                    $color = ptEscHtml($el['color'] ?? '#000000');

                    if (!empty($el['singleLine'])) {
                        $inner = '<div class="fc-tpl-text hd-text" data-align="' . $textAlign . '" data-text="' . ptEscHtml($resolved) . '" style="'
                            . "width:100%;height:100%;display:block;"
                            . "font-family:{$fontFamily},sans-serif;font-size:{$fontSizePt}pt;font-weight:{$fontWeight};"
                            . "font-style:{$fontStyle};text-decoration:{$textDec};text-align:{$textAlign};"
                            . "line-height:1;letter-spacing:{$letterSpacing}pt;color:{$color};"
                            . 'white-space:nowrap;overflow:hidden;margin:0;padding:0;box-sizing:border-box;">'
                            . ptEscHtml($resolved) . '</div>';
                    } else {
                        $inner = '<div class="fc-tpl-text" style="'
                            . "width:100%;height:100%;display:flex;flex-direction:column;justify-content:{$jc};"
                            . "font-family:{$fontFamily},sans-serif;font-size:{$fontSizePt}pt;font-weight:{$fontWeight};"
                            . "font-style:{$fontStyle};text-decoration:{$textDec};text-align:{$textAlign};"
                            . "line-height:{$lineHeight};letter-spacing:{$letterSpacing}pt;color:{$color};"
                            . 'white-space:pre-wrap;word-break:break-word;margin:0;padding:0;box-sizing:border-box;">'
                            . ptEscHtml($resolved) . '</div>';
                    }
                } elseif ($type === 'barcode') {
                    $val = trim(ptResolveTokens($el['value'] ?? '', $lowerTokens));
                    if ($val !== '') {
                        $jobIdx++;
                        $svgId = 'tpl_bc_' . $jobIdx;
                        $barcodeJobs[] = [
                            'id' => $svgId,
                            'value' => $val,
                            'format' => (string) ($el['format'] ?? 'CODE128'),
                            'displayValue' => !empty($el['displayValue']),
                            'fontSize' => (float) ($el['fontSize'] ?? 12),
                            'width' => (float) ($el['barWidth'] ?? 2),
                            'margin' => isset($el['margin']) ? (float) $el['margin'] : 0,
                            'lineColor' => (string) ($el['color'] ?? '#000000'),
                            'background' => (empty($el['bg']) || $el['bg'] === 'transparent') ? 'transparent' : (string) $el['bg']
                        ];
                        $inner = '<svg id="' . $svgId . '" preserveAspectRatio="none" shape-rendering="crispEdges" style="width:100%;height:100%;display:block;"></svg>';
                    }
                } elseif ($type === 'qr') {
                    $val = trim(ptResolveTokens($el['value'] ?? '', $lowerTokens));
                    if ($val !== '') {
                        $qColor = ptEscHtml($el['color'] ?? '#000000');
                        $qBg = (!empty($el['bg']) && $el['bg'] !== 'transparent') ? ptEscHtml($el['bg']) : '#ffffff';
                        $qEcc = in_array(strtoupper((string) ($el['ecc'] ?? 'M')), ['L', 'M', 'Q', 'H'], true)
                            ? strtoupper((string) $el['ecc'])
                            : 'M';
                        $qMargin = isset($el['margin']) ? max(0, (int) $el['margin']) : 1;
                        $inner = '<svg class="np-qr" data-qr="' . ptEscHtml($val) . '" data-qr-ecc="' . $qEcc . '" data-qr-margin="' . $qMargin . '" data-qr-color="' . $qColor . '" style="width:100%;height:100%;display:block;background:' . $qBg . ';"></svg>';
                    }
                } elseif ($type === 'line') {
                    $isVert = (($el['orientation'] ?? 'horizontal') === 'vertical');
                    $thick = max(0.1, (float) ($el['strokeWidthMm'] ?? 0.4));
                    $style = (($el['strokeStyle'] ?? 'solid') === 'dashed') ? 'dashed' : 'solid';
                    $col = ptEscHtml($el['strokeColor'] ?? '#000000');
                    if ($isVert) {
                        $inner = "<div style=\"width:100%;height:100%;display:flex;justify-content:center;\"><div style=\"height:100%;border-left:{$thick}mm {$style} {$col};\"></div></div>";
                    } else {
                        $inner = "<div style=\"width:100%;height:100%;display:flex;align-items:center;\"><div style=\"width:100%;border-top:{$thick}mm {$style} {$col};\"></div></div>";
                    }
                } elseif ($type === 'rect' || $type === 'ellipse') {
                    $fill = ptEscHtml((!empty($el['fillColor']) ? $el['fillColor'] : 'transparent'));
                    $stroke = ptEscHtml($el['strokeColor'] ?? '#000000');
                    $sw = max(0.0, (float) ($el['strokeWidthMm'] ?? 0.35));
                    $sStyle = (($el['strokeStyle'] ?? 'solid') === 'dashed') ? 'dashed' : 'solid';
                    $br = ($type === 'ellipse') ? '50%' : (max(0.0, (float) ($el['borderRadiusMm'] ?? 0)) . 'mm');
                    $inner = "<div style=\"width:100%;height:100%;box-sizing:border-box;background:{$fill};border:{$sw}mm {$sStyle} {$stroke};border-radius:{$br};\"></div>";
                } elseif ($type === 'image') {
                    $src = (string) ($el['src'] ?? '');
                    if ($src !== '') {
                        $fit = ptEscHtml($el['fit'] ?? 'contain');
                        $filter = !empty($el['grayscale']) ? 'grayscale(100%) contrast(1.2)' : 'none';
                        $inner = '<img src="' . ptEscHtml($src) . '" alt="" style="width:100%;height:100%;object-fit:' . $fit . ';filter:' . $filter . ';display:block;">';
                    }
                }

                $pagesHtml .= '<div style="' . $wrapStyle . '">' . $inner . '</div>';
            }

            $pagesHtml .= '</div>';
        }

        $pagesHtml .= '</div>';
        $pagesHtml .= '<div class="page-number"><span class="arrow">&larr;</span> Page ke ' . ($pageIndex + 1) . '</div>';
        $pagesHtml .= '</div>';
    }

    $jobsJson = json_encode($barcodeJobs, JSON_UNESCAPED_UNICODE);
    if ($jobsJson === false) {
        $jobsJson = '[]';
    }
    $jobsJson = str_replace('</', '<\\/', $jobsJson);

    $baseTag = $assetBase !== '' ? ('<base href="' . ptEscHtml($assetBase) . '">') : '';

    $html = '<!DOCTYPE html><html lang="id" translate="no"><head><meta charset="UTF-8">' . $baseTag . '<title>' . ptEscHtml($title) . '</title>';
    $html .= '<style>';
    $html .= "@page { size: {$pageW}mm {$pageH}mm; margin: 0 !important; }\n";
    $html .= "* { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }\n";
    $html .= "html, body { margin: 0 !important; padding: 0 !important; background: #fff; }\n";
    $html .= ".page:last-of-type { page-break-after: auto !important; break-after: auto !important; }\n";
    $html .= ".page-number { position: absolute; left: calc(100% + 6px); top: 50%; transform: translateY(-50%); font-family: Arial, sans-serif; font-size: 8pt; color: #333; white-space: nowrap; }\n";
    $html .= ".page-number .arrow { color: #0b1f3a; font-weight: bold; }\n";
    $html .= "@media print { .page-number { display: none !important; } }\n";
    $html .= '</style></head><body onload="window.print();">';
    $html .= $pagesHtml;
    $html .= '<script src="' . ptEscHtml($assetBase) . 'JS2/JsBarcode.all.min.js"></script>';
    $html .= '<script src="' . ptEscHtml($assetBase) . 'JS2/qrcode-generator.min.js"></script>';
    $html .= '<script src="' . ptEscHtml($assetBase) . 'JS2/qrcode-offline.js"></script>';
    $html .= '<script src="' . ptEscHtml($assetBase) . 'JS2/text-hd-offline.js"></script>';
    $html .= '<script>';
    $html .= '(function(){';
    $html .= 'var jobs = ' . $jobsJson . ';';
    $html .= 'for (var i = 0; i < jobs.length; i++) { var j = jobs[i]; try { JsBarcode("#" + j.id, j.value, { format: j.format, displayValue: j.displayValue, fontSize: j.fontSize, width: j.width, height: 50, margin: j.margin, lineColor: j.lineColor, background: j.background }); var s = document.getElementById(j.id); if (s) { s.setAttribute("preserveAspectRatio", "none"); s.setAttribute("shape-rendering", "crispEdges"); } } catch (e) {} }';
    $html .= 'if (window.OfflineTextRenderer && typeof window.OfflineTextRenderer.renderAll === "function") { window.OfflineTextRenderer.renderAll(document, ".hd-text[data-text]"); } else if (window.opener && window.opener.OfflineTextRenderer && typeof window.opener.OfflineTextRenderer.renderAll === "function") { window.opener.OfflineTextRenderer.renderAll(document, ".hd-text[data-text]"); }';
    $html .= 'if (window.QRCodeRuntime && typeof window.QRCodeRuntime.renderAll === "function") { window.QRCodeRuntime.renderAll(document, ".np-qr[data-qr]"); } else if (window.OfflineQRCode && typeof window.OfflineQRCode.renderAll === "function") { window.OfflineQRCode.renderAll(".np-qr[data-qr]"); }';
    $html .= '})();';
    $html .= '</script></body></html>';

    return $html;
}

/**
 * Outputs a small JS helper + window.CUSTOM_KE_MODEM_TEMPLATE so Custom Print
 * ("Layout Ke Modem") immediately applies edits saved from Free Canvas.
 */
function renderCustomKeModemTemplateJsHelper() {
    $tpl = loadCustomPrintTemplate('ke_modem');
    $json = $tpl ? json_encode($tpl, JSON_UNESCAPED_UNICODE) : 'null';
    if ($json === false) {
        $json = 'null';
    }
    $json = str_replace('</', '<\\/', $json);
    return '<script>'
        . 'window.CUSTOM_KE_MODEM_TEMPLATE = ' . $json . ';'
        . 'window.printKeModemFromCanvasTemplate = function(tpl, items) {'
        . '  if (!tpl || !tpl.canvas || !Array.isArray(tpl.elements) || !tpl.elements.length) return false;'
        . '  var c = tpl.canvas;'
        . '  var slotW = Math.max(5, parseFloat(c.widthMm) || 45.05);'
        . '  var slotH = Math.max(5, parseFloat(c.heightMm) || 13.01);'
        . '  var cols = Math.max(1, parseInt(c.printCols, 10) || 2);'
        . '  var rows = Math.max(1, parseInt(c.printRows, 10) || 1);'
        . '  var gapX = Math.max(0, parseFloat(c.printGapXMm) || 0);'
        . '  var gapY = Math.max(0, parseFloat(c.printGapYMm) || 0);'
        . '  var offX = parseFloat(c.printOffsetXMm) || 0;'
        . '  var offY = parseFloat(c.printOffsetYMm) || 0;'
        . '  var pageW = parseFloat(c.printPageWMm) > 0 ? parseFloat(c.printPageWMm) : (cols * slotW + (cols - 1) * gapX);'
        . '  var pageH = parseFloat(c.printPageHMm) > 0 ? parseFloat(c.printPageHMm) : (rows * slotH + (rows - 1) * gapY);'
        . '  var esc = function(s){ return String(s == null ? "" : s).replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;"); };'
        . '  var tok = function(raw, map){ return String(raw == null ? "" : raw).replace(/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/g, function(_, k){ k = k.toLowerCase(); return map[k] != null ? String(map[k]) : ""; }); };'
        . '  var groups = [];'
        . '  for (var i = 0; i < items.length; i += 3) {'
        . '    var i1 = items[i] || { main: "KE", subtitle: "MODEM" };'
        . '    var i2 = items[i + 1] || { main: "KE", subtitle: "MODEM" };'
        . '    var i3 = items[i + 2] || { main: "KE", subtitle: "MODEM" };'
        . '    groups.push({ main1: i1.main || "KE", sub1: i1.subtitle || "MODEM", main2: i2.main || "KE", sub2: i2.subtitle || "MODEM", main3: i3.main || "KE", sub3: i3.subtitle || "MODEM", main: i1.main || "KE", subtitle: i1.subtitle || "MODEM" });'
        . '  }'
        . '  var perPage = cols * rows;'
        . '  var pagesHtml = "";'
        . '  var bcJobs = [];'
        . '  var bcSeq = 0;'
        . '  for (var p = 0; p < groups.length; p += perPage) {'
        . '    pagesHtml += "<div class=\"page\" style=\"position:relative;width:" + pageW + "mm;height:" + pageH + "mm;background:#fff;overflow:hidden;box-sizing:border-box;page-break-after:always;\">";'
        . '    pagesHtml += "<div style=\"position:absolute;left:" + offX + "mm;top:" + offY + "mm;display:grid;grid-template-columns:repeat(" + cols + "," + slotW + "mm);grid-auto-rows:" + slotH + "mm;column-gap:" + gapX + "mm;row-gap:" + gapY + "mm;\">";'
        . '    for (var s = 0; s < perPage; s++) {'
        . '      var g = groups[p + s];'
        . '      if (!g) { pagesHtml += "<div style=\"width:" + slotW + "mm;height:" + slotH + "mm;\"></div>"; continue; }'
        . '      pagesHtml += "<div class=\"label\" style=\"position:relative;width:" + slotW + "mm;height:" + slotH + "mm;background:" + esc(c.bg || "#ffffff") + ";overflow:hidden;box-sizing:border-box;\">";'
        . '      for (var e = 0; e < tpl.elements.length; e++) {'
        . '        var el = tpl.elements[e];'
        . '        if (!el || el.visible === false) continue;'
        . '        var ws = "position:absolute;left:" + (el.x || 0) + "mm;top:" + (el.y || 0) + "mm;width:" + (el.w || 10) + "mm;height:" + (el.h || 5) + "mm;opacity:" + (el.opacity != null ? el.opacity : 1) + ";transform:rotate(" + (el.rotation || 0) + "deg);transform-origin:center center;box-sizing:border-box;overflow:hidden;";'
        . '        var inn = "";'
        . '        if (el.type === "text") {'
        . '          var txt = tok(el.text || "", g);'
        . '          var ta = el.textAlign || "left";'
        . '          if (el.singleLine) {'
        . '            inn = "<div class=\"hd-text\" data-align=\"" + esc(ta) + "\" data-text=\"" + esc(txt) + "\" style=\"width:100%;height:100%;display:block;font-family:" + esc(el.fontFamily || "Arial") + ",sans-serif;font-size:" + (el.fontSizePt || 8.5) + "pt;font-weight:" + esc(el.fontWeight || "bold") + ";font-style:" + esc(el.fontStyle || "normal") + ";text-align:" + esc(ta) + ";line-height:1;letter-spacing:" + (el.letterSpacing || 0) + "pt;color:" + esc(el.color || "#000") + ";white-space:nowrap;\">" + esc(txt) + "</div>";'
        . '          } else {'
        . '            var jc = el.verticalAlign === "top" ? "flex-start" : (el.verticalAlign === "bottom" ? "flex-end" : "center");'
        . '            inn = "<div style=\"width:100%;height:100%;display:flex;flex-direction:column;justify-content:" + jc + ";font-family:" + esc(el.fontFamily || "Arial") + ",sans-serif;font-size:" + (el.fontSizePt || 8.5) + "pt;font-weight:" + esc(el.fontWeight || "bold") + ";font-style:" + esc(el.fontStyle || "normal") + ";text-align:" + esc(ta) + ";line-height:" + (el.lineHeight || 1.1) + ";letter-spacing:" + (el.letterSpacing || 0) + "pt;color:" + esc(el.color || "#000") + ";white-space:pre-wrap;\">" + esc(txt) + "</div>";'
        . '          }'
        . '        } else if (el.type === "line") {'
        . '          var ls = el.strokeStyle === "dashed" ? "dashed" : "solid";'
        . '          var lt = Math.max(0.1, parseFloat(el.strokeWidthMm) || 0.25);'
        . '          var lc = esc(el.strokeColor || "#000");'
        . '          inn = el.orientation === "vertical" ? "<div style=\"width:100%;height:100%;display:flex;justify-content:center;\"><div style=\"height:100%;border-left:" + lt + "mm " + ls + " " + lc + ";\"></div></div>" : "<div style=\"width:100%;height:100%;display:flex;align-items:center;\"><div style=\"width:100%;border-top:" + lt + "mm " + ls + " " + lc + ";\"></div></div>";'
        . '        } else if (el.type === "rect" || el.type === "ellipse") {'
        . '          var ss = el.strokeStyle === "dashed" ? "dashed" : "solid";'
        . '          var br = el.type === "ellipse" ? "50%" : ((el.borderRadiusMm || 0) + "mm");'
        . '          inn = "<div style=\"width:100%;height:100%;box-sizing:border-box;background:" + esc(el.fillColor || "transparent") + ";border:" + (el.strokeWidthMm != null ? el.strokeWidthMm : 0.25) + "mm " + ss + " " + esc(el.strokeColor || "#000") + ";border-radius:" + br + ";\"></div>";'
        . '        } else if (el.type === "barcode") {'
        . '          var bv = tok(el.value || "", g).trim();'
        . '          if (bv) { bcSeq++; var bid = "km_bc_" + bcSeq; bcJobs.push({ id: bid, v: bv, fmt: el.format || "CODE128", dv: !!el.displayValue, w: el.barWidth || 2, m: el.margin != null ? el.margin : 0, lc: el.color || "#000" }); inn = "<svg id=\"" + bid + "\" preserveAspectRatio=\"none\" shape-rendering=\"crispEdges\" style=\"width:100%;height:100%;display:block;\"></svg>"; }'
        . '        } else if (el.type === "qr") {'
        . '          var qv = tok(el.value || "", g).trim();'
        . '          if (qv) { inn = "<svg class=\"np-qr\" data-qr=\"" + esc(qv) + "\" style=\"width:100%;height:100%;display:block;\"></svg>"; }'
        . '        } else if (el.type === "image" && el.src) {'
        . '          inn = "<img src=\"" + esc(el.src) + "\" style=\"width:100%;height:100%;object-fit:" + esc(el.fit || "contain") + ";display:block;" + (el.grayscale ? "filter:grayscale(100%) contrast(1.2);" : "") + "\">";'
        . '        }'
        . '        pagesHtml += "<div style=\"" + ws + "\">" + inn + "</div>";'
        . '      }'
        . '      pagesHtml += "</div>";'
        . '    }'
        . '    pagesHtml += "</div></div>";'
        . '  }'
        . '  var w = window.open("", "_blank");'
        . '  if (!w) { alert("Pop-up diblokir. Harap izinkan pop-up untuk mencetak."); return true; }'
        . '  w.document.open();'
        . '  w.document.write("<!DOCTYPE html><html><head><meta charset=\"UTF-8\"><title>Print Ke Modem</title><style>@page{size:" + pageW + "mm " + pageH + "mm;margin:0 !important;}*{box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact;}html,body{margin:0;padding:0;background:#fff;}.page:last-of-type{page-break-after:auto !important;}</style></head><body onload=\"window.print();\">" + pagesHtml + "<script src=\"JS2/JsBarcode.all.min.js\"><\\/script><script src=\"JS2/qrcode-generator.min.js\"><\\/script><script src=\"JS2/qrcode-offline.js\"><\\/script><script src=\"JS2/text-hd-offline.js\"><\\/script><script>(function(){var jobs=" + JSON.stringify(bcJobs).replace(/<\//g, "<\\/") + ";for(var i=0;i<jobs.length;i++){var j=jobs[i];try{JsBarcode(\"#\"+j.id,j.v,{format:j.fmt,displayValue:j.dv,width:j.w,height:50,margin:j.m,lineColor:j.lc});}catch(e){}}if(window.OfflineTextRenderer&&OfflineTextRenderer.renderAll)OfflineTextRenderer.renderAll(document,\".hd-text[data-text]\");if(window.QRCodeRuntime&&QRCodeRuntime.renderAll)QRCodeRuntime.renderAll(document,\".np-qr[data-qr]\");})();<\\/script></body></html>");'
        . '  w.document.close();'
        . '  return true;'
        . '};'
        . '</script>';
}
