(function (global) {
  "use strict";

  function escapeHtml(str) {
    return String(str == null ? "" : str)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  function padZero(num, size) {
    var s = String(num);
    while (s.length < size) s = "0" + s;
    return s;
  }

  function computeDisplayFontPt(text, basePt, minPt) {
    var len = String(text || "").trim().length;
    if (len <= 8) return basePt;
    if (len <= 10) return Math.max(minPt, basePt - 1.5);
    if (len <= 13) return Math.max(minPt, basePt - 2.5);
    if (len <= 17) return Math.max(minPt, basePt - 3.5);
    if (len <= 22) return Math.max(minPt, basePt - 5.5);
    return minPt;
  }

  var measureCtx = null;
  function getMeasureContext() {
    if (measureCtx) return measureCtx;
    if (typeof document !== "undefined" && typeof document.createElement === "function") {
      try {
        var canvas = document.createElement("canvas");
        if (canvas && typeof canvas.getContext === "function") {
          measureCtx = canvas.getContext("2d");
        }
      } catch (e) {}
    }
    return measureCtx;
  }

  function computeFittedFontPt(text, fontFamily, fontWeight, maxWidthMm, maxPt, minPt, letterSpacingEm) {
    var raw = String(text || "").trim();
    if (!raw) return maxPt;

    var ctx = getMeasureContext();
    if (!ctx || typeof ctx.measureText !== "function") {
      return computeDisplayFontPt(raw, maxPt, minPt);
    }

    // Standard CSS invariant: 1in = 25.4mm = 96px = 72pt
    var maxWidthPx = maxWidthMm * (96 / 25.4) * 0.985;
    var lo = minPt;
    var hi = maxPt;
    var best = minPt;
    var spacingFactor = letterSpacingEm || 0;

    for (var iter = 0; iter < 12; iter++) {
      var mid = (lo + hi) / 2;
      var pxSize = mid * (96 / 72);
      ctx.font = fontWeight + " " + pxSize.toFixed(2) + "px " + fontFamily;
      var textWidthPx = ctx.measureText(raw).width + (raw.length * spacingFactor * pxSize);
      if (textWidthPx <= maxWidthPx) {
        best = mid;
        lo = mid;
      } else {
        hi = mid;
      }
    }

    return Math.max(minPt, Math.min(maxPt, Math.floor(best * 4) / 4));
  }

  /**
   * Parser fleksibel untuk mode Daftar / Paste (mendukung pemisah '|', Tab Excel, atau ';').
   * Memprioritaskan '|' terlebih dahulu agar karakter Tab tidak sengaja di Notepad tidak merusak kolom.
   */
  function parseListLine(rawLine) {
    var clean = String(rawLine || "").replace(/^\uFEFF/, "").trim();
    if (!clean) return null;

    var cols;
    if (clean.indexOf("|") !== -1) {
      cols = clean.split("|");
      return {
        machineId: String(cols[0] || "").trim(),
        machineType: String(cols[1] || "").trim() || "-",
        machineBrand: String(cols[2] || "").trim() || "-",
        qrLink: cols.length > 3 ? String(cols.slice(3).join("|")).trim() : ""
      };
    }

    if (clean.indexOf("\t") !== -1) {
      cols = clean.split("\t");
      return {
        machineId: String(cols[0] || "").trim(),
        machineType: String(cols[1] || "").trim() || "-",
        machineBrand: String(cols[2] || "").trim() || "-",
        qrLink: cols.length > 3 ? String(cols.slice(3).join("\t")).trim() : ""
      };
    }

    var urlIdx = clean.search(/https?:\/\//i);
    var prefixPart = urlIdx >= 0 ? clean.substring(0, urlIdx) : clean;
    if (prefixPart.indexOf(";") !== -1) {
      cols = clean.split(";");
      return {
        machineId: String(cols[0] || "").trim(),
        machineType: String(cols[1] || "").trim() || "-",
        machineBrand: String(cols[2] || "").trim() || "-",
        qrLink: cols.length > 3 ? String(cols.slice(3).join(";")).trim() : ""
      };
    }

    return {
      machineId: clean,
      machineType: "-",
      machineBrand: "-",
      qrLink: ""
    };
  }

  /**
   * Parser ketat khusus Import File .TXT sesuai standar format:
   * ID | Tipe Mesin | Brand | http://... (atau https://...)
   * Contoh: AC1 | AC Stand | Changhong CFS-45KA | http://192.168.89.16:4000/machine-info?id=machine-6072d636-...
   */
  function parseTxtFileContent(rawText) {
    var normalized = String(rawText || "").replace(/^\uFEFF/, "").replace(/\r\n/g, "\n").replace(/\r/g, "\n");
    var lines = normalized.split("\n");
    var validItems = [];
    var invalidLines = [];

    for (var i = 0; i < lines.length; i++) {
      var line = lines[i].trim();
      if (!line) continue;

      if (line.indexOf("|") === -1) {
        invalidLines.push({
          lineNumber: i + 1,
          raw: line,
          reason: "Tidak menggunakan pemisah '|'"
        });
        continue;
      }

      var parts = line.split("|");
      if (parts.length < 4) {
        invalidLines.push({
          lineNumber: i + 1,
          raw: line,
          reason: "Jumlah kolom kurang dari 4 (harus: ID | Tipe | Brand | Link)"
        });
        continue;
      }

      var idVal = String(parts[0] || "").trim();
      var typeVal = String(parts[1] || "").trim();
      var brandVal = String(parts[2] || "").trim();
      var linkVal = String(parts.slice(3).join("|") || "").trim();

      if (!idVal || !typeVal || !brandVal || !linkVal) {
        invalidLines.push({
          lineNumber: i + 1,
          raw: line,
          reason: "Ada kolom yang kosong"
        });
        continue;
      }

      if (!/^https?:\/\/\S+/i.test(linkVal)) {
        invalidLines.push({
          lineNumber: i + 1,
          raw: line,
          reason: "Kolom ke-4 harus berupa link http:// atau https://"
        });
        continue;
      }

      validItems.push({
        machineId: idVal,
        machineType: typeVal,
        machineBrand: brandVal,
        qrLink: linkVal
      });
    }

    return {
      validItems: validItems,
      invalidLines: invalidLines
    };
  }

  function initMachineIdPrint() {
    var previewScrollArea = document.getElementById("mchPreviewScrollArea");
    var btnPrint = document.getElementById("printBtn");
    if (!previewScrollArea || !btnPrint) {
      return;
    }
    if (previewScrollArea.dataset.mchInitialized === "1") {
      return;
    }
    previewScrollArea.dataset.mchInitialized = "1";

    var tabBtnForm = document.getElementById("mchTabBtnForm");
    var tabBtnList = document.getElementById("mchTabBtnList");
    var tabBtnTxt = document.getElementById("mchTabBtnTxt");
    var panelFormMode = document.getElementById("mchPanelFormMode");
    var panelListMode = document.getElementById("mchPanelListMode");
    var panelTxtMode = document.getElementById("mchPanelTxtMode");

    var mchIdInput = document.getElementById("mchIdInput");
    var mchTypeInput = document.getElementById("mchTypeInput");
    var mchBrandInput = document.getElementById("mchBrandInput");
    var mchQrLinkInput = document.getElementById("mchQrLinkInput");
    var mchUseRangeChk = document.getElementById("mchUseRangeChk");
    var mchRangeBox = document.getElementById("mchRangeBox");
    var mchStartNum = document.getElementById("mchStartNum");
    var mchEndNum = document.getElementById("mchEndNum");
    var mchDigits = document.getElementById("mchDigits");
    var mchBtnApplyForm = document.getElementById("mchBtnApplyForm");

    var mchListTextarea = document.getElementById("mchListTextarea");
    var mchBtnLoadExample = document.getElementById("mchBtnLoadExample");
    var mchBtnQuickImportTxt = document.getElementById("mchBtnQuickImportTxt");

    var mchTxtFileInput = document.getElementById("mchTxtFileInput");
    var mchTxtDropzone = document.getElementById("mchTxtDropzone");
    var mchTxtDropTitle = document.getElementById("mchTxtDropTitle");
    var mchTxtStatusBox = document.getElementById("mchTxtStatusBox");
    var mchBtnBrowseTxt = document.getElementById("mchBtnBrowseTxt");
    var mchBtnDownloadSampleTxt = document.getElementById("mchBtnDownloadSampleTxt");
    var mchTxtEditActions = document.getElementById("mchTxtEditActions");
    var mchBtnViewImportedList = document.getElementById("mchBtnViewImportedList");
    var mchBtnClearTxt = document.getElementById("mchBtnClearTxt");

    var mchHeaderText = document.getElementById("mchHeaderText");
    var mchIdPrefix = document.getElementById("mchIdPrefix");
    var mchCopies = document.getElementById("mchCopies");
    var mchOffsetY = document.getElementById("mchOffsetY");
    var mchPrinterMode = document.getElementById("mchPrinterMode");
    var mchBtnReset = document.getElementById("mchBtnReset");

    var mchCountLabel = document.getElementById("mchCountLabel");
    var mchSizeLabel = document.getElementById("mchSizeLabel");

    var currentMode = "form";
    var importedTxtItems = [];
    var importedTxtFileName = "";

    var ACTIVE_TAB_STYLE = "padding: 8px 6px !important; font-size: 12px !important; background: var(--studio-primary) !important; border-color: var(--studio-primary) !important; color: #ffffff !important;";
    var INACTIVE_TAB_STYLE = "padding: 8px 6px !important; font-size: 12px !important;";

    function setModeTabActive(mode) {
      currentMode = mode;
      if (tabBtnForm) tabBtnForm.style.cssText = (mode === "form") ? ACTIVE_TAB_STYLE : INACTIVE_TAB_STYLE;
      if (tabBtnList) tabBtnList.style.cssText = (mode === "list") ? ACTIVE_TAB_STYLE : INACTIVE_TAB_STYLE;
      if (tabBtnTxt) tabBtnTxt.style.cssText = (mode === "txt") ? ACTIVE_TAB_STYLE : INACTIVE_TAB_STYLE;

      if (panelFormMode) panelFormMode.style.display = (mode === "form") ? "block" : "none";
      if (panelListMode) panelListMode.style.display = (mode === "list") ? "block" : "none";
      if (panelTxtMode) panelTxtMode.style.display = (mode === "txt") ? "block" : "none";
      updatePreview();
    }

    function syncRangeToggle() {
      var useRange = !!(mchUseRangeChk && mchUseRangeChk.checked);
      if (mchRangeBox) {
        mchRangeBox.style.display = useRange ? "block" : "none";
      }
      updatePreview();
    }

    function resolveQrLink(templateOrUrl, machineId) {
      var rawLink = String(templateOrUrl || "").trim();
      if (!rawLink) {
        return "";
      }
      return rawLink.replace(/\{id\}/gi, machineId);
    }

    function showTxtStatus(type, htmlMsg) {
      if (!mchTxtStatusBox) return;
      if (!type || !htmlMsg) {
        mchTxtStatusBox.className = "mch-txt-status";
        mchTxtStatusBox.innerHTML = "";
        mchTxtStatusBox.style.display = "none";
        return;
      }
      mchTxtStatusBox.style.display = "block";
      mchTxtStatusBox.className = "mch-txt-status is-" + type;
      mchTxtStatusBox.innerHTML = htmlMsg;
    }

    function handleTxtFileObject(file) {
      if (!file) return;
      var fileName = String(file.name || "daftar_mesin.txt");
      if (!/\.txt$/i.test(fileName) && file.type && file.type.indexOf("text") === -1) {
        setModeTabActive("txt");
        showTxtStatus("err", "&#10060; File <strong>" + escapeHtml(fileName) + "</strong> bukan file <code>.txt</code>. Harap pilih file teks (<code>.txt</code>).");
        return;
      }

      var reader = new FileReader();
      reader.onload = function (evt) {
        var content = evt && evt.target ? String(evt.target.result || "") : "";
        var result = parseTxtFileContent(content);

        if (result.validItems.length === 0) {
          importedTxtItems = [];
          importedTxtFileName = "";
          if (mchTxtDropTitle) {
            mchTxtDropTitle.textContent = "Klik untuk Pilih File .TXT atau Tarik File ke Sini";
          }
          if (mchTxtEditActions) {
            mchTxtEditActions.style.display = "none";
          }
          setModeTabActive("txt");

          var firstBad = result.invalidLines.length > 0
            ? ("<br>Contoh baris tidak sesuai (Baris " + result.invalidLines[0].lineNumber + "): <code>" + escapeHtml(result.invalidLines[0].raw.substring(0, 70)) + "</code> — " + escapeHtml(result.invalidLines[0].reason))
            : "";

          showTxtStatus(
            "err",
            "&#10060; <strong>Format file .txt tidak sesuai!</strong> Tidak ditemukan baris valid di <strong>" + escapeHtml(fileName) + "</strong>.<br>" +
            "Pastikan setiap baris berformat: <code>ID | Tipe Mesin | Brand | http://...</code>" + firstBad
          );
          alert(
            "Format file .txt tidak sesuai!\n\n" +
            "Format wajib per baris:\n" +
            "ID | Tipe Mesin | Brand | http://...\n\n" +
            "Contoh:\n" +
            "AC1 | AC Stand | Changhong CFS-45KA | http://192.168.89.16:4000/machine-info?id=machine-6072d636-3168-4f21-8ed0-94eaee36b3bd"
          );
          return;
        }

        importedTxtItems = result.validItems;
        importedTxtFileName = fileName;

        // Sinkronkan juga ke textarea Daftar agar operator dapat memeriksa / mengedit bila perlu
        if (mchListTextarea) {
          mchListTextarea.value = importedTxtItems.map(function (it) {
            return it.machineId + " | " + it.machineType + " | " + it.machineBrand + " | " + it.qrLink;
          }).join("\n");
        }

        if (mchTxtDropTitle) {
          mchTxtDropTitle.textContent = "File Aktif: " + fileName + " (" + importedTxtItems.length + " Mesin)";
        }
        if (mchTxtEditActions) {
          mchTxtEditActions.style.display = "grid";
        }

        if (result.invalidLines.length > 0) {
          var skippedPreview = result.invalidLines.slice(0, 4).map(function (b) {
            return "Baris " + b.lineNumber + " (" + b.reason + ")";
          }).join(", ");
          if (result.invalidLines.length > 4) {
            skippedPreview += ", +" + (result.invalidLines.length - 4) + " baris lainnya";
          }
          showTxtStatus(
            "warn",
            "&#9888; Berhasil memuat <strong>" + importedTxtItems.length + " data mesin</strong> dari <strong>" + escapeHtml(fileName) + "</strong>.<br>" +
            "Ada <strong>" + result.invalidLines.length + " baris dilewati</strong> karena format tidak sesuai: " + escapeHtml(skippedPreview) + "."
          );
        } else {
          showTxtStatus(
            "ok",
            "&#10004; Berhasil mengimpor <strong>" + importedTxtItems.length + " data mesin</strong> dari <strong>" + escapeHtml(fileName) + "</strong>. Seluruh data siap dicetak berurutan tanpa skip."
          );
        }

        setModeTabActive("txt");
      };

      reader.onerror = function () {
        setModeTabActive("txt");
        showTxtStatus("err", "&#10060; Gagal membaca file <strong>" + escapeHtml(fileName) + "</strong>.");
      };

      reader.readAsText(file, "UTF-8");
    }

    function getMachineItems() {
      var items = [];
      if (currentMode === "form") {
        var rawId = mchIdInput ? mchIdInput.value.trim() : "";
        var mType = (mchTypeInput ? mchTypeInput.value.trim() : "") || "-";
        var mBrand = (mchBrandInput ? mchBrandInput.value.trim() : "") || "-";
        var rawLink = mchQrLinkInput ? mchQrLinkInput.value.trim() : "";
        var useRange = !!(mchUseRangeChk && mchUseRangeChk.checked);

        if (!rawId) {
          return items;
        }

        if (!useRange) {
          items.push({
            machineId: rawId,
            machineType: mType,
            machineBrand: mBrand,
            qrLink: resolveQrLink(rawLink, rawId)
          });
        } else {
          var sNum = parseInt(mchStartNum ? mchStartNum.value : 1, 10);
          var eNum = parseInt(mchEndNum ? mchEndNum.value : 1, 10);
          var digits = parseInt(mchDigits ? mchDigits.value : 3, 10) || 3;
          if (isNaN(sNum)) sNum = 1;
          if (isNaN(eNum)) eNum = 1;
          if (sNum > eNum) {
            var tmp = sNum; sNum = eNum; eNum = tmp;
          }

          var limit = Math.min(eNum - sNum + 1, 1000);
          for (var i = 0; i < limit; i++) {
            var fullId = rawId + padZero(sNum + i, digits);
            items.push({
              machineId: fullId,
              machineType: mType,
              machineBrand: mBrand,
              qrLink: resolveQrLink(rawLink, fullId)
            });
          }
        }
      } else if (currentMode === "txt") {
        for (var k = 0; k < importedTxtItems.length; k++) {
          items.push(importedTxtItems[k]);
        }
      } else {
        var text = mchListTextarea ? mchListTextarea.value : "";
        var lines = text.replace(/\r\n/g, "\n").replace(/\r/g, "\n").split("\n");
        for (var j = 0; j < lines.length; j++) {
          var parsed = parseListLine(lines[j]);
          if (parsed && parsed.machineId) {
            items.push(parsed);
          }
        }
      }
      return items;
    }

    function buildStickerHtml(item, isPrintDoc, offsetY, headerText, idPrefix) {
      var textMaxWidthMm = 47.6;
      var contentHeightPt = 22.8 * (72 / 25.4);
      var rowGapMm = 1.0;
      var rowGapsPt = (rowGapMm * 3) * (72 / 25.4);
      var topHeaderText = String(headerText == null ? "PT. Hexing Technology" : headerText).trim();
      var headerFontPt = topHeaderText
        ? computeFittedFontPt(topHeaderText, "Arial, sans-serif", "700", textMaxWidthMm, 11.5, 6.5, 0)
        : 0;
      var fullIdText = (idPrefix || "") + item.machineId;
      var idFontPt = computeFittedFontPt(fullIdText, "Arial, sans-serif", "700", textMaxWidthMm, 11.5, 6.5, 0);
      var usedOuterPt = (topHeaderText ? (headerFontPt * 1.1) : 1.5) + (idFontPt * 1.1) + rowGapsPt + 1.2;
      var maxMiddleByHeightPt = Math.max(11.0, Math.min(15.0, Math.floor((((contentHeightPt - usedOuterPt) / 2) / 1.13) * 4) / 4));
      var typeFontPt = computeFittedFontPt(item.machineType, "Arial, 'Arial Black', sans-serif", "900", textMaxWidthMm, maxMiddleByHeightPt, 6.0, 0.005);
      var brandFontPt = computeFittedFontPt(item.machineBrand, "Arial, 'Arial Black', sans-serif", "900", textMaxWidthMm, maxMiddleByHeightPt, 6.0, 0.005);
      var qrPayload = item.qrLink || ("https://spec.hexing.local/machine/" + item.machineId);
      var qrEmptyNotice = !item.qrLink;

      var outerClass = isPrintDoc ? "ev-sn-sticker machine-id-sticker" : "ev-sn-preview-item machine-id-preview-item";
      var outerStyle = isPrintDoc
        ? ""
        : "width: 80mm; height: 28mm; background: #ffffff; border-radius: 3.5mm; padding: 0 1.8mm 0 2.0mm; display: flex; flex-direction: row; align-items: flex-start; box-sizing: border-box; overflow: hidden; position: relative; box-shadow: 0 4px 10px rgba(0,0,0,0.3); flex-shrink: 0;";

      var rowStyle = isPrintDoc
        ? ""
        : "display: flex; flex-direction: row; align-items: center; width: 100%; height: auto; min-height: 23mm; margin-top: " + offsetY + "mm;";

      var qrBoxStyle = isPrintDoc
        ? ""
        : "width: 23mm; height: 23mm; flex-shrink: 0; display: flex; align-items: center; justify-content: center; position: relative; overflow: hidden;";

      var rightWrapStyle = isPrintDoc
        ? ""
        : "flex: 1; min-width: 0; display: flex; flex-direction: row; align-items: stretch;";

      var dividerStyle = isPrintDoc
        ? ""
        : "width: 0; height: auto; align-self: stretch; border-left: 1.45mm solid #000000; flex-shrink: 0; margin: 0 1.7mm;";

      var infoStyle = isPrintDoc
        ? ""
        : "flex: 1; min-width: 0; height: auto; display: flex; flex-direction: column; justify-content: center; gap: " + rowGapMm + "mm; box-sizing: border-box; text-align: left;";

      var html = "";
      html += '<div class="' + outerClass + '"' + (outerStyle ? ' style="' + outerStyle + '"' : "") + ">";
      html += '  <div class="mch-content-row"' + (rowStyle ? ' style="' + rowStyle + '"' : "") + ">";
      html += '    <div class="mch-qr-box"' + (qrBoxStyle ? ' style="' + qrBoxStyle + '"' : "") + ">";
      html += '      <svg class="np-qr" data-qr="' + escapeHtml(qrPayload) + '" style="width:100%; height:100%; display:block; transform:scale(1.055); transform-origin:center center;"></svg>';
      if (!isPrintDoc && qrEmptyNotice) {
        html += '      <span style="position:absolute;bottom:0;left:0;right:0;background:rgba(253,103,26,0.9);color:#fff;font-size:6pt;font-weight:700;text-align:center;padding:1px;">Link QR kosong</span>';
      }
      html += "    </div>";
      html += '    <div class="mch-right-wrap"' + (rightWrapStyle ? ' style="' + rightWrapStyle + '"' : "") + ">";
      html += '      <div class="mch-divider"' + (dividerStyle ? ' style="' + dividerStyle + '"' : "") + "></div>";
      html += '      <div class="mch-info"' + (infoStyle ? ' style="' + infoStyle + '"' : "") + ">";
      if (topHeaderText) {
        html += '        <div class="mch-header-line" style="font-family: Arial, sans-serif; font-size: ' + headerFontPt + 'pt; font-weight: 700; color: #111; line-height: 1.1; margin: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">' + escapeHtml(topHeaderText) + "</div>";
      } else {
        html += '        <div class="mch-header-spacer" style="height: 0.5mm;"></div>';
      }
      html += '        <div class="mch-main-box" style="display: flex; flex-direction: column; justify-content: center; gap: ' + rowGapMm + 'mm; margin: 0;">';
      html += '          <div class="mch-type-line" style="font-family: Arial, \'Arial Black\', sans-serif; font-size: ' + typeFontPt + 'pt; font-weight: 900; color: #000; letter-spacing: 0.005em; line-height: 1.13; padding-bottom: 0.1mm; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">' + escapeHtml(item.machineType) + "</div>";
      html += '          <div class="mch-brand-line" style="font-family: Arial, \'Arial Black\', sans-serif; font-size: ' + brandFontPt + 'pt; font-weight: 900; color: #000; letter-spacing: 0.005em; line-height: 1.13; padding-bottom: 0.1mm; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">' + escapeHtml(item.machineBrand) + "</div>";
      html += "        </div>";
      html += '        <div class="mch-footer-line" style="font-family: Arial, sans-serif; font-size: ' + idFontPt + 'pt; font-weight: 700; color: #111; line-height: 1.1; margin: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">' + escapeHtml(fullIdText) + "</div>";
      html += "      </div>";
      html += "    </div>";
      html += "  </div>";
      html += "</div>";
      return html;
    }

    function updatePreview() {
      var items = getMachineItems();
      var copies = parseInt(mchCopies ? mchCopies.value : 1, 10) || 1;
      var headerText = mchHeaderText ? mchHeaderText.value : "PT. Hexing Technology";
      var idPrefix = mchIdPrefix ? mchIdPrefix.value : "Machine ID: ";
      var offsetY = parseFloat(mchOffsetY ? mchOffsetY.value : 5);
      if (isNaN(offsetY)) offsetY = 5;

      if (mchCountLabel) {
        mchCountLabel.textContent = items.length * copies;
      }

      if (items.length === 0) {
        var emptyHint = (currentMode === "txt")
          ? "Silakan pilih atau tarik file <strong>.txt</strong> dengan format:<br><code>ID | Tipe Mesin | Brand | http://...</code>"
          : "Tidak ada data ID Mesin untuk ditampilkan.";
        previewScrollArea.innerHTML = '<div style="color: #9ca3af; font-size: 13.5px; padding: 30px; text-align: center; line-height: 1.6;">' + emptyHint + "</div>";
        return;
      }

      var html = "";
      var previewLimit = Math.min(items.length, 300);
      for (var idx = 0; idx < previewLimit; idx++) {
        var item = items[idx];
        for (var c = 0; c < Math.min(copies, 2); c++) {
          html += buildStickerHtml(item, false, offsetY, headerText, idPrefix);
        }
      }
      if (items.length > previewLimit) {
        html += '<div style="color: #cbd5e1; font-size: 12px; margin-top: 8px; width: 100%; text-align: center;">(Menampilkan preview ' + previewLimit + " dari " + items.length + " ID Mesin — seluruh " + items.length + " data tetap akan dicetak lengkap)</div>";
      }

      previewScrollArea.innerHTML = html;

      if (global.QRCodeRuntime && typeof global.QRCodeRuntime.renderAll === "function") {
        global.QRCodeRuntime.renderAll(previewScrollArea, ".np-qr[data-qr]");
      }
    }

    function printMachineLabels() {
      var items = getMachineItems();
      if (items.length === 0) {
        alert(currentMode === "txt"
          ? "Belum ada file .txt yang diimpor. Silakan pilih file .txt terlebih dahulu."
          : "Tidak ada data ID Mesin untuk dicetak.");
        return;
      }

      var missingLinks = 0;
      for (var m = 0; m < items.length; m++) {
        if (!items[m].qrLink) missingLinks++;
      }
      if (missingLinks > 0) {
        var proceed = global.confirm(
          missingLinks + " stiker belum memiliki Link Spesifikasi QR dan akan memakai link placeholder sementara.\nLanjutkan cetak?"
        );
        if (!proceed) return;
      }

      var copies = parseInt(mchCopies ? mchCopies.value : 1, 10) || 1;
      var headerText = mchHeaderText ? mchHeaderText.value : "PT. Hexing Technology";
      var idPrefix = mchIdPrefix ? mchIdPrefix.value : "Machine ID: ";
      var mode = mchPrinterMode ? mchPrinterMode.value : "gap_sensor";
      var offsetY = parseFloat(mchOffsetY ? mchOffsetY.value : 5);
      if (isNaN(offsetY)) offsetY = 5;

      var pageHeightMm = (mode === "continuous") ? 32 : 28;
      var pageHeight = pageHeightMm + "mm";
      var maxRowHeightMm = Math.max(16, pageHeightMm - Math.max(0, offsetY) - 0.2).toFixed(2);
      var totalPrinted = items.length * copies;

      try {
        var fd = new FormData();
        fd.append("action", "save_machine_id_log");
        fd.append("total_printed", totalPrinted);
        fd.append("start_id", items[0].machineId);
        fd.append("end_id", items[items.length - 1].machineId);
        fd.append("machine_type", items[0].machineType);
        fd.append("machine_brand", items[0].machineBrand);
        fd.append("prod_date", headerText || "-");
        fetch(window.location.href, { method: "POST", body: fd }).catch(function () {});
      } catch (e) {}

      var w = window.open("", "_blank");
      if (!w) {
        alert("Pop-up window diblokir oleh browser. Harap izinkan pop-up untuk mencetak.");
        return;
      }

      w.document.write('<!DOCTYPE html><html lang="en" translate="no" class="notranslate"><head><meta charset="UTF-8"><meta name="google" content="notranslate"><title>Print ID Mesin</title>');
      w.document.write("<style>");
      w.document.write("@page { size: 80mm " + pageHeight + "; margin: 0 !important; }");
      w.document.write("* { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }");
      w.document.write("@media print { html, body { background: #fff !important; width: 80mm; margin: 0 !important; padding: 0 !important; } .ev-sn-sticker { page-break-inside: avoid; break-inside: avoid; page-break-after: always; break-after: page; box-shadow: none !important; border: none !important; } .ev-sn-sticker:last-of-type { page-break-after: auto !important; break-after: auto !important; } .screen-btn-bar { display: none !important; } }");
      w.document.write('.ev-sn-sticker { width: 80mm; height: ' + pageHeight + '; max-height: ' + pageHeight + '; background: #ffffff; color: #000000; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif; padding: 0 1.8mm 0 2.0mm; display: flex; flex-direction: row; align-items: flex-start; overflow: hidden; box-sizing: border-box; }');
      w.document.write(".mch-content-row { display: flex; flex-direction: row; align-items: center; width: 100%; height: 23mm; max-height: " + maxRowHeightMm + "mm; margin-top: " + offsetY + "mm; overflow: hidden; }");
      w.document.write(".mch-qr-box { width: 23mm; height: 23mm; flex-shrink: 0; display: flex; align-items: center; justify-content: center; overflow: hidden; }");
      w.document.write(".mch-qr-box svg { width: 100%; height: 100%; display: block; transform: scale(1.055); transform-origin: center center; }");
      w.document.write(".mch-right-wrap { flex: 1; min-width: 0; display: flex; flex-direction: row; align-items: stretch; }");
      w.document.write(".mch-divider { width: 0; height: auto; align-self: stretch; border-left: 1.45mm solid #000000; flex-shrink: 0; margin: 0 1.7mm; }");
      w.document.write(".mch-info { flex: 1; min-width: 0; height: auto; display: flex; flex-direction: column; justify-content: center; gap: 1.0mm; box-sizing: border-box; text-align: left; overflow: hidden; }");
      w.document.write("</style></head><body>");
      w.document.write('<div class="screen-btn-bar"><button class="screen-btn" onclick="window.print()">&#128438; Cetak Sekarang (Print)</button></div>');

      for (var i = 0; i < items.length; i++) {
        var it = items[i];
        for (var c = 0; c < copies; c++) {
          w.document.write(buildStickerHtml(it, true, offsetY, headerText, idPrefix));
        }
      }

      w.document.write('<script src="JS2/qrcode-generator.min.js"><\/script>');
      w.document.write('<script src="JS2/qrcode-offline.js"><\/script>');
      w.document.write("<script>");
      w.document.write('if (window.QRCodeRuntime && typeof window.QRCodeRuntime.renderAll === "function") { window.QRCodeRuntime.renderAll(container || document, ".np-qr[data-qr]"); } else if (window.opener && window.opener.QRCodeRuntime) { window.opener.QRCodeRuntime.renderAll(document, ".np-qr[data-qr]"); }');
      w.document.write("setTimeout(function() { window.print(); }, 250);");
      w.document.write("<\/script>");
      w.document.write("</body></html>");
      w.document.close();
    }

    if (tabBtnForm) {
      tabBtnForm.addEventListener("click", function () {
        setModeTabActive("form");
      });
    }
    if (tabBtnList) {
      tabBtnList.addEventListener("click", function () {
        setModeTabActive("list");
      });
    }
    if (tabBtnTxt) {
      tabBtnTxt.addEventListener("click", function () {
        setModeTabActive("txt");
      });
    }

    function openTxtFilePicker() {
      if (mchTxtFileInput) {
        mchTxtFileInput.value = "";
        mchTxtFileInput.click();
      }
    }

    if (mchBtnBrowseTxt) {
      mchBtnBrowseTxt.addEventListener("click", openTxtFilePicker);
    }
    if (mchBtnQuickImportTxt) {
      mchBtnQuickImportTxt.addEventListener("click", openTxtFilePicker);
    }
    if (mchTxtDropzone) {
      mchTxtDropzone.addEventListener("click", openTxtFilePicker);
      mchTxtDropzone.addEventListener("keydown", function (e) {
        if (e.key === "Enter" || e.key === " ") {
          e.preventDefault();
          openTxtFilePicker();
        }
      });
      mchTxtDropzone.addEventListener("dragover", function (e) {
        e.preventDefault();
        e.stopPropagation();
        mchTxtDropzone.classList.add("is-dragover");
      });
      mchTxtDropzone.addEventListener("dragleave", function (e) {
        e.preventDefault();
        e.stopPropagation();
        mchTxtDropzone.classList.remove("is-dragover");
      });
      mchTxtDropzone.addEventListener("drop", function (e) {
        e.preventDefault();
        e.stopPropagation();
        mchTxtDropzone.classList.remove("is-dragover");
        var files = e.dataTransfer && e.dataTransfer.files;
        if (files && files.length > 0) {
          handleTxtFileObject(files[0]);
        }
      });
    }

    if (mchTxtFileInput) {
      mchTxtFileInput.addEventListener("change", function () {
        if (mchTxtFileInput.files && mchTxtFileInput.files.length > 0) {
          handleTxtFileObject(mchTxtFileInput.files[0]);
        }
      });
    }

    if (mchBtnDownloadSampleTxt) {
      mchBtnDownloadSampleTxt.addEventListener("click", function () {
        var sampleLines = [
          "AC1 | AC Stand | Changhong CFS-45KA | http://192.168.89.16:4000/machine-info?id=machine-6072d636-3168-4f21-8ed0-94eaee36b3bd",
          "AC2 | AC Stand | Gree GVC-48TS(S)/I | http://192.168.89.16:4000/machine-info?id=machine-d8fdb1f5-3e75-4ebe-bbc9-49f1ebdaf1cc",
          "AC3 | AC Stand | Gree GVC-48TS(S)/I | http://192.168.89.16:4000/machine-info?id=machine-e5b39f91-3f0d-4ff1-b0d9-931632eb98ef",
          "AC4 | AC Stand | Changhong CFS-45KA | http://192.168.89.16:4000/machine-info?id=machine-2c4a7fcb-c4c0-4006-8182-6dc73056cab3",
          "AC5 | AC Stand | Gree GVC-48TS(S)/I | http://192.168.89.16:4000/machine-info?id=machine-82f78e32-3929-45ed-bf04-fe463e79bad4",
          "AC6 | AC Split | N/A | http://192.168.89.16:4000/machine-info?id=machine-dd1d94eb-0233-41e7-810d-9fa81102a2f3"
        ].join("\r\n");

        var blob = new Blob([sampleLines], { type: "text/plain;charset=utf-8" });
        var url = URL.createObjectURL(blob);
        var a = document.createElement("a");
        a.href = url;
        a.download = "contoh_import_id_mesin.txt";
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
      });
    }

    if (mchBtnViewImportedList) {
      mchBtnViewImportedList.addEventListener("click", function () {
        setModeTabActive("list");
      });
    }

    if (mchBtnClearTxt) {
      mchBtnClearTxt.addEventListener("click", function () {
        importedTxtItems = [];
        importedTxtFileName = "";
        if (mchTxtFileInput) mchTxtFileInput.value = "";
        if (mchTxtDropTitle) {
          mchTxtDropTitle.textContent = "Klik untuk Pilih File .TXT atau Tarik File ke Sini";
        }
        if (mchTxtEditActions) {
          mchTxtEditActions.style.display = "none";
        }
        showTxtStatus("", "");
        updatePreview();
      });
    }

    if (mchUseRangeChk) {
      mchUseRangeChk.addEventListener("change", syncRangeToggle);
    }

    if (mchPrinterMode && mchSizeLabel) {
      mchSizeLabel.textContent = (mchPrinterMode.value === "continuous")
        ? "80mm x 32mm include Gap 4mm"
        : "80mm x 28mm, Gap 4mm";
      mchPrinterMode.addEventListener("change", function () {
        mchSizeLabel.textContent = (mchPrinterMode.value === "continuous")
          ? "80mm x 32mm include Gap 4mm"
          : "80mm x 28mm, Gap 4mm";
        updatePreview();
      });
    }

    if (mchBtnApplyForm) {
      mchBtnApplyForm.addEventListener("click", updatePreview);
    }

    if (mchBtnLoadExample) {
      mchBtnLoadExample.addEventListener("click", function () {
        if (mchListTextarea) {
          mchListTextarea.value =
            "AC1 | AC Stand | Changhong CFS-45KA | http://192.168.89.16:4000/machine-info?id=machine-6072d636-3168-4f21-8ed0-94eaee36b3bd\n" +
            "AC2 | AC Stand | Gree GVC-48TS(S)/I | http://192.168.89.16:4000/machine-info?id=machine-d8fdb1f5-3e75-4ebe-bbc9-49f1ebdaf1cc\n" +
            "AC3 | AC Stand | Gree GVC-48TS(S)/I | http://192.168.89.16:4000/machine-info?id=machine-e5b39f91-3f0d-4ff1-b0d9-931632eb98ef";
        }
        setModeTabActive("list");
      });
    }

    if (mchBtnReset) {
      mchBtnReset.addEventListener("click", function () {
        if (mchIdInput) mchIdInput.value = "MCH-001";
        if (mchTypeInput) mchTypeInput.value = "GK420t";
        if (mchBrandInput) mchBrandInput.value = "ZEBRA";
        if (mchQrLinkInput) mchQrLinkInput.value = "https://spec.hexing.local/machine/MCH-001";
        if (mchUseRangeChk) mchUseRangeChk.checked = false;
        if (mchStartNum) mchStartNum.value = "1";
        if (mchEndNum) mchEndNum.value = "5";
        if (mchDigits) mchDigits.value = "3";
        if (mchHeaderText) mchHeaderText.value = "PT. Hexing Technology";
        if (mchIdPrefix) mchIdPrefix.value = "Machine ID: ";
        if (mchCopies) mchCopies.value = "1";
        if (mchOffsetY) mchOffsetY.value = "5";
        importedTxtItems = [];
        importedTxtFileName = "";
        if (mchTxtFileInput) mchTxtFileInput.value = "";
        if (mchTxtDropTitle) {
          mchTxtDropTitle.textContent = "Klik untuk Pilih File .TXT atau Tarik File ke Sini";
        }
        if (mchTxtEditActions) {
          mchTxtEditActions.style.display = "none";
        }
        showTxtStatus("", "");
        syncRangeToggle();
        setModeTabActive("form");
      });
    }

    [
      mchIdInput, mchTypeInput, mchBrandInput, mchQrLinkInput,
      mchStartNum, mchEndNum, mchDigits, mchHeaderText, mchIdPrefix,
      mchCopies, mchOffsetY, mchListTextarea
    ].forEach(function (el) {
      if (el) el.addEventListener("input", updatePreview);
    });

    btnPrint.addEventListener("click", printMachineLabels);

    syncRangeToggle();
  }

  global.initMachineIdPrint = initMachineIdPrint;

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initMachineIdPrint);
  } else {
    initMachineIdPrint();
  }
})(window);
