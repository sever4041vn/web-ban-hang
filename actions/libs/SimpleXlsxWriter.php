<?php
/**
 * SimpleXlsxWriter - Bộ tạo file Excel (.xlsx) thuần PHP (chỉ dùng zlib chuẩn, không cần php_zip hay Composer).
 * Hỗ trợ UTF-8 tiếng Việt, gộp ô (mergeCells), định dạng số tiền (#,##0), viền bảng, canh lề và căn trang in A4.
 */
class SimpleXlsxWriter
{
    public const STYLE_DEFAULT       = 0;
    public const STYLE_COMPANY_TITLE = 1;
    public const STYLE_SUBTITLE      = 2;
    public const STYLE_INFO_LEFT     = 3;
    public const STYLE_INFO_RIGHT    = 4;
    public const STYLE_DOC_TITLE     = 5;
    public const STYLE_META_CENTER   = 6;
    public const STYLE_CUSTOMER_INFO = 7;
    public const STYLE_TABLE_HEADER  = 8;
    public const STYLE_CELL_CENTER   = 9;
    public const STYLE_CELL_LEFT     = 10;
    public const STYLE_CELL_QTY      = 11;
    public const STYLE_CELL_MONEY    = 12;
    public const STYLE_SUMMARY_LABEL = 13;
    public const STYLE_SUMMARY_MONEY = 14;
    public const STYLE_DATE_RIGHT    = 15;
    public const STYLE_SIGN_CENTER   = 16;
    public const STYLE_CELL_QTY_DEC  = 17;

    private string $sheetName;
    /** @var array<int, float> */
    private array $colWidths = [];
    /** @var array<int, array{height: ?float, cells: array<int, array{type: string, value: mixed, style: int}>}> */
    private array $rows = [];
    /** @var array<int, string> */
    private array $merges = [];
    /** @var array<string, int> */
    private array $sharedStrings = [];
    /** @var array<int, string> */
    private array $sharedStringList = [];

    public function __construct(string $sheetName = 'PhieuBanHang')
    {
        $clean = preg_replace('/[\\\\\/?\*\[\]:]/', '', $sheetName);
        $clean = mb_substr(trim($clean ?: 'Sheet1'), 0, 31, 'UTF-8');
        $this->sheetName = $clean !== '' ? $clean : 'Sheet1';
    }

    /**
     * Đặt độ rộng các cột theo chỉ số 1-based (1 = A, 2 = B, ...)
     * @param array<int, float> $widths
     */
    public function setColumnWidths(array $widths): void
    {
        $this->colWidths = $widths;
    }

    /**
     * Gán giá trị cho một ô (row và col đều 1-based).
     * $type: 's' (chuỗi), 'n' (số), 'empty' (ô rỗng chỉ lấy style/viền)
     */
    public function setCell(int $row, int $col, $value, int $style = self::STYLE_DEFAULT, string $type = 's'): void
    {
        if (!isset($this->rows[$row])) {
            $this->rows[$row] = ['height' => null, 'cells' => []];
        }
        $this->rows[$row]['cells'][$col] = [
            'type'  => $type,
            'value' => $value,
            'style' => $style,
        ];
    }

    public function setRowHeight(int $row, float $height): void
    {
        if (!isset($this->rows[$row])) {
            $this->rows[$row] = ['height' => $height, 'cells' => []];
        } else {
            $this->rows[$row]['height'] = $height;
        }
    }

    /**
     * Gộp vùng ô và tùy chọn gán style (ví dụ viền) cho toàn bộ các ô trong vùng gộp
     */
    public function mergeCells(int $startRow, int $startCol, int $endRow, int $endCol, ?int $fillStyle = null): void
    {
        $ref = self::colName($startCol) . $startRow . ':' . self::colName($endCol) . $endRow;
        $this->merges[] = $ref;

        if ($fillStyle !== null) {
            for ($r = $startRow; $r <= $endRow; $r++) {
                for ($c = $startCol; $c <= $endCol; $c++) {
                    if ($r === $startRow && $c === $startCol) {
                        continue;
                    }
                    if (!isset($this->rows[$r]['cells'][$c])) {
                        $this->setCell($r, $c, '', $fillStyle, 'empty');
                    }
                }
            }
        }
    }

    /**
     * Xuất toàn bộ nội dung nhị phân của file .xlsx
     */
    public function toBinary(): string
    {
        $sheetXml = $this->buildSheetXml();
        $sharedStringsXml = $this->buildSharedStringsXml();

        $entries = [
            '[Content_Types].xml'        => $this->buildContentTypesXml(),
            '_rels/.rels'                => $this->buildRootRelsXml(),
            'xl/workbook.xml'            => $this->buildWorkbookXml(),
            'xl/_rels/workbook.xml.rels' => $this->buildWorkbookRelsXml(),
            'xl/styles.xml'              => $this->buildStylesXml(),
            'xl/sharedStrings.xml'       => $sharedStringsXml,
            'xl/worksheets/sheet1.xml'   => $sheetXml,
        ];

        return $this->buildZip($entries);
    }

    private function addSharedString(string $text): int
    {
        // Loại bỏ ký tự điều khiển không hợp lệ trong XML 1.0
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text);
        if ($clean === null) {
            $clean = $text;
        }
        if (isset($this->sharedStrings[$clean])) {
            return $this->sharedStrings[$clean];
        }
        $idx = count($this->sharedStringList);
        $this->sharedStrings[$clean] = $idx;
        $this->sharedStringList[] = $clean;
        return $idx;
    }

    private static function colName(int $colIndex): string
    {
        $name = '';
        while ($colIndex > 0) {
            $rem = ($colIndex - 1) % 26;
            $name = chr(65 + $rem) . $name;
            $colIndex = intdiv($colIndex - 1, 26);
        }
        return $name;
    }

    private static function xmlEscape(string $str): string
    {
        return htmlspecialchars($str, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function buildSheetXml(): string
    {
        ksort($this->rows);

        $colsXml = '';
        if (!empty($this->colWidths)) {
            ksort($this->colWidths);
            $colsXml .= '<cols>';
            foreach ($this->colWidths as $colIdx => $width) {
                $colsXml .= sprintf(
                    '<col min="%d" max="%d" width="%.2f" customWidth="1"/>',
                    $colIdx,
                    $colIdx,
                    $width
                );
            }
            $colsXml .= '</cols>';
        }

        $sheetDataXml = '<sheetData>';
        foreach ($this->rows as $rowNum => $rowData) {
            $htAttr = $rowData['height'] !== null
                ? sprintf(' ht="%.2f" customHeight="1"', $rowData['height'])
                : '';
            $sheetDataXml .= '<row r="' . $rowNum . '"' . $htAttr . '>';

            ksort($rowData['cells']);
            foreach ($rowData['cells'] as $colNum => $cell) {
                $cellRef = self::colName($colNum) . $rowNum;
                $styleId = (int)$cell['style'];
                if ($cell['type'] === 'empty') {
                    $sheetDataXml .= '<c r="' . $cellRef . '" s="' . $styleId . '"/>';
                } elseif ($cell['type'] === 'n') {
                    $numVal = is_numeric($cell['value']) ? (string)(0 + $cell['value']) : '0';
                    $sheetDataXml .= '<c r="' . $cellRef . '" s="' . $styleId . '"><v>' . $numVal . '</v></c>';
                } else {
                    $ssIdx = $this->addSharedString((string)$cell['value']);
                    $sheetDataXml .= '<c r="' . $cellRef . '" s="' . $styleId . '" t="s"><v>' . $ssIdx . '</v></c>';
                }
            }
            $sheetDataXml .= '</row>';
        }
        $sheetDataXml .= '</sheetData>';

        $mergeXml = '';
        if (!empty($this->merges)) {
            $mergeXml = '<mergeCells count="' . count($this->merges) . '">';
            foreach ($this->merges as $ref) {
                $mergeXml .= '<mergeCell ref="' . $ref . '"/>';
            }
            $mergeXml .= '</mergeCells>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . '<sheetViews><sheetView workbookViewId="0"/></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="18"/>'
            . $colsXml
            . $sheetDataXml
            . $mergeXml
            . '<pageMargins left="0.35" right="0.35" top="0.4" bottom="0.4" header="0.2" footer="0.2"/>'
            . '<pageSetup paperSize="9" orientation="portrait" fitToWidth="1" fitToHeight="0"/>'
            . '</worksheet>';
    }

    private function buildSharedStringsXml(): string
    {
        $count = count($this->sharedStringList);
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . $count . '" uniqueCount="' . $count . '">';
        foreach ($this->sharedStringList as $str) {
            $xml .= '<si><t xml:space="preserve">' . self::xmlEscape($str) . '</t></si>';
        }
        $xml .= '</sst>';
        return $xml;
    }

    private function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="2">'
            .   '<numFmt numFmtId="164" formatCode="#,##0"/>'
            .   '<numFmt numFmtId="165" formatCode="#,##0.##"/>'
            . '</numFmts>'
            . '<fonts count="6">'
            // 0: Regular 11pt
            .   '<font><sz val="11"/><name val="Times New Roman"/></font>'
            // 1: Bold 14pt (Company & Doc title)
            .   '<font><b/><sz val="14"/><name val="Times New Roman"/></font>'
            // 2: Bold Italic 11pt (Subtitle & Date)
            .   '<font><b/><i/><sz val="11"/><name val="Times New Roman"/></font>'
            // 3: Bold 10pt (Header info)
            .   '<font><b/><sz val="10"/><name val="Times New Roman"/></font>'
            // 4: Italic 10pt (Invoice meta)
            .   '<font><i/><sz val="10"/><name val="Times New Roman"/></font>'
            // 5: Bold 11pt (Table header, summary, customer, signature)
            .   '<font><b/><sz val="11"/><name val="Times New Roman"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            // 0 & 1 bắt buộc theo chuẩn OOXML của Excel
            .   '<fill><patternFill patternType="none"/></fill>'
            .   '<fill><patternFill patternType="gray125"/></fill>'
            // 2: Màu nền tiêu đề bảng (#EAEAEA)
            .   '<fill><patternFill patternType="solid"><fgColor rgb="FFEAEAEA"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            .   '<border><left/><right/><top/><bottom/><diagonal/></border>'
            .   '<border>'
            .     '<left style="thin"><color rgb="FF808080"/></left>'
            .     '<right style="thin"><color rgb="FF808080"/></right>'
            .     '<top style="thin"><color rgb="FF808080"/></top>'
            .     '<bottom style="thin"><color rgb="FF808080"/></bottom>'
            .     '<diagonal/>'
            .   '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="18">'
            // 0: STYLE_DEFAULT
            .   '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"><alignment vertical="center" wrapText="1"/></xf>'
            // 1: STYLE_COMPANY_TITLE
            .   '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 2: STYLE_SUBTITLE
            .   '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 3: STYLE_INFO_LEFT
            .   '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 4: STYLE_INFO_RIGHT
            .   '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 5: STYLE_DOC_TITLE
            .   '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 6: STYLE_META_CENTER
            .   '<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 7: STYLE_CUSTOMER_INFO
            .   '<xf numFmtId="0" fontId="5" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            // 8: STYLE_TABLE_HEADER
            .   '<xf numFmtId="0" fontId="5" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            // 9: STYLE_CELL_CENTER
            .   '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            // 10: STYLE_CELL_LEFT
            .   '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            // 11: STYLE_CELL_QTY (số nguyên: #,##0 - không hiện dấu phẩy thừa)
            .   '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 12: STYLE_CELL_MONEY
            .   '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 13: STYLE_SUMMARY_LABEL
            .   '<xf numFmtId="0" fontId="5" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 14: STYLE_SUMMARY_MONEY
            .   '<xf numFmtId="164" fontId="5" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 15: STYLE_DATE_RIGHT
            .   '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 16: STYLE_SIGN_CENTER
            .   '<xf numFmtId="0" fontId="5" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 17: STYLE_CELL_QTY_DEC (số thập phân: #,##0.##)
            .   '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private function buildContentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            . '</Types>';
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function buildWorkbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>'
            . '<sheet name="' . self::xmlEscape($this->sheetName) . '" sheetId="1" r:id="rId1"/>'
            . '</sheets>'
            . '</workbook>';
    }

    private function buildWorkbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
            . '</Relationships>';
    }

    /**
     * Đóng gói các file XML thành định dạng ZIP chuẩn cho .xlsx (dùng gzdeflate + crc32)
     * @param array<string, string> $entries
     */
    private function buildZip(array $entries): string
    {
        $now = getdate();
        $dosTime = (($now['hours'] << 11) | ($now['minutes'] << 5) | ($now['seconds'] >> 1)) & 0xFFFF;
        $dosDate = ((max(0, $now['year'] - 1980) << 9) | ($now['mon'] << 5) | $now['mday']) & 0xFFFF;

        $localData = '';
        $centralDir = '';
        $offset = 0;
        $canDeflate = function_exists('gzdeflate');

        foreach ($entries as $name => $content) {
            $uncompressedLen = strlen($content);
            $crc = crc32($content);
            if ($canDeflate && $uncompressedLen > 0) {
                $compressed = gzdeflate($content, 6);
                $method = 8;
            } else {
                $compressed = $content;
                $method = 0;
            }
            $compressedLen = strlen($compressed);
            $nameLen = strlen($name);

            // Local file header (30 bytes + name)
            $localHeader = pack(
                'VvvvvvVVVvv',
                0x04034b50,
                20,
                0,
                $method,
                $dosTime,
                $dosDate,
                $crc,
                $compressedLen,
                $uncompressedLen,
                $nameLen,
                0
            );
            $localData .= $localHeader . $name . $compressed;

            // Central directory header (46 bytes + name)
            $centralDir .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                20,
                20,
                0,
                $method,
                $dosTime,
                $dosDate,
                $crc,
                $compressedLen,
                $uncompressedLen,
                $nameLen,
                0,
                0,
                0,
                0,
                0,
                $offset
            ) . $name;

            $offset += strlen($localHeader) + $nameLen + $compressedLen;
        }

        $entryCount = count($entries);
        $eocd = pack(
            'VvvvvVVv',
            0x06054b50,
            0,
            0,
            $entryCount,
            $entryCount,
            strlen($centralDir),
            $offset,
            0
        );

        return $localData . $centralDir . $eocd;
    }
}
