<?php
// ─────────────────────────────────────────────────────────────
//  xlsx.php — เขียนไฟล์ Excel (.xlsx) แบบจัดรูปแบบ โดยไม่ต้องใช้ library / ZipArchive
//  หัวตารางตัวหนาพื้นน้ำเงิน · ตรึงแถวแรก · ตัวกรอง · ความกว้างคอลัมน์ · แถวสลับสี
//  ใช้: xlsx_send($filename, $sheetTitle, $headers, $rows, $widths)
// ─────────────────────────────────────────────────────────────

/** ชื่อคอลัมน์ Excel จากเลข 0-based: 0 → A, 26 → AA */
function xlsx_col(int $i): string {
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
    return $s;
}

function xlsx_esc(string $v): string {
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $v);   // อักขระที่ XML ไม่รับ
    return htmlspecialchars($v, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/** zip แบบไม่บีบอัด (STORE) — ใช้แค่ crc32 ที่มีใน PHP ทุกเครื่อง */
function xlsx_zip(array $files): string {
    $data = ''; $dir = ''; $n = 0;
    [$t, $d] = [0, (1 << 5) | 1];   // เวลา 00:00 วันที่ 1 ม.ค. 1980
    foreach ($files as $name => $body) {
        $crc = crc32($body); $len = strlen($body); $off = strlen($data);
        $data .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, $t, $d, $crc, $len, $len, strlen($name), 0) . $name . $body;
        $dir  .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, $t, $d, $crc, $len, $len, strlen($name), 0, 0, 0, 0, 0, $off) . $name;
        $n++;
    }
    return $data . $dir . pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, strlen($dir), strlen($data), 0);
}

/**
 * ส่งไฟล์ .xlsx ให้ดาวน์โหลด
 * @param array $rows   แถวข้อมูล — ค่า int/float เป็นตัวเลข นอกนั้นเป็นข้อความ
 * @param array $widths ความกว้างคอลัมน์ (หน่วยตัวอักษร) ตามลำดับ
 */
function xlsx_send(string $filename, string $sheetTitle, array $headers, iterable $rows, array $widths = []): void {
    $nc = count($headers); $last = xlsx_col($nc - 1);
    $xml = '';
    $cells = function (array $vals, int $r, int $style) {
        $o = '';
        foreach (array_values($vals) as $i => $v) {
            $ref = xlsx_col($i) . $r;
            if ($v === null || $v === '') { $o .= "<c r=\"$ref\" s=\"$style\"/>"; continue; }
            if (is_int($v) || is_float($v)) $o .= "<c r=\"$ref\" s=\"$style\"><v>$v</v></c>";
            else $o .= "<c r=\"$ref\" s=\"$style\" t=\"inlineStr\"><is><t xml:space=\"preserve\">" . xlsx_esc((string)$v) . '</t></is></c>';
        }
        return $o;
    };
    $xml .= '<row r="1" ht="24" customHeight="1">' . $cells($headers, 1, 1) . '</row>';
    $r = 1;
    foreach ($rows as $row) { $r++; $xml .= "<row r=\"$r\">" . $cells($row, $r, $r % 2 ? 3 : 2) . '</row>'; }

    $cols = '';
    foreach ($headers as $i => $_) { $w = $widths[$i] ?? 14; $c = $i + 1; $cols .= "<col min=\"$c\" max=\"$c\" width=\"$w\" customWidth=\"1\"/>"; }

    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="18"/>'
        . "<cols>$cols</cols><sheetData>$xml</sheetData>"
        . "<autoFilter ref=\"A1:$last$r\"/>"
        . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
        . '<pageSetup paperSize="9" orientation="landscape" fitToHeight="0"/>'
        . '</worksheet>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="2"><font><sz val="11"/><name val="Tahoma"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Tahoma"/></font></fonts>'
        . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF1F2257"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFF3F4FA"/></patternFill></fill></fills>'
        . '<borders count="2"><border/><border><left style="thin"><color rgb="FFD9DCE8"/></left><right style="thin"><color rgb="FFD9DCE8"/></right>'
        . '<top style="thin"><color rgb="FFD9DCE8"/></top><bottom style="thin"><color rgb="FFD9DCE8"/></bottom></border></borders>'
        . '<cellStyleXfs count="1"><xf/></cellStyleXfs>'
        . '<cellXfs count="4"><xf xfId="0"/>'
        . '<xf xfId="0" fontId="1" fillId="2" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf xfId="0" borderId="1" applyBorder="1" applyAlignment="1"><alignment vertical="top"/></xf>'
        . '<xf xfId="0" fillId="3" borderId="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="top"/></xf>'
        . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

    $title = xlsx_esc(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/u', ' ', $sheetTitle), 0, 31));
    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . "<sheets><sheet name=\"$title\" sheetId=\"1\" r:id=\"rId1\"/></sheets>"
            . "<definedNames><definedName name=\"_xlnm._FilterDatabase\" localSheetId=\"0\" hidden=\"1\">'$title'!\$A\$1:\$$last\$$r</definedName>"
            . "<definedName name=\"_xlnm.Print_Titles\" localSheetId=\"0\">'$title'!\$1:\$1</definedName></definedNames></workbook>",
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => $styles,
        'xl/worksheets/sheet1.xml' => $sheet,
    ];
    $bin = xlsx_zip($files);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($bin));
    header('Cache-Control: private, no-store');
    echo $bin;
}
