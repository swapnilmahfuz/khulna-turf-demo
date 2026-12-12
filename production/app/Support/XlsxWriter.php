<?php

namespace App\Support;

/**
 * A small, dependency-free .xlsx writer (the file Excel, LibreOffice, Google Sheets and phones open).
 * It needs no PHP zip extension: the zip container is written here. Pretty on purpose: green header row, light stripes,
 * frozen header, filter buttons, tidy column widths, thousands separators. Cells are plain text or whole numbers.
 *
 * Styles: 0 plain, H header, T text, t text (stripe), M money, m money (stripe), C centered, c centered (stripe),
 *         X red text, x red text (stripe), TITLE, NOTE, LABEL, BOLDMONEY
 */
final class XlsxWriter
{
    public const H = 1;

    public const T = 2;

    public const T2 = 3;

    public const M = 4;

    public const M2 = 5;

    public const TITLE = 6;

    public const NOTE = 7;

    public const LABEL = 8;

    public const BOLDMONEY = 9;

    public const C = 10;

    public const C2 = 11;

    public const X = 12;

    public const X2 = 13;

    public const TOTALT = 14;

    /** Day band of the register (white bold on green, left). */
    public const DAYH = 15;

    /** Real dates (sortable in Excel) shown as 13.12.2026, and date-times as 13.12.2026 7:30 pm (R67). */
    public const D = 16;

    public const D2 = 17;

    public const DT = 18;

    public const DT2 = 19;

    /** @var array<int,array{name:string,rows:array<int,string>,widths:array<int,float>,freeze:int,filter:?string,rowHeights:array<int,float>}> */
    private array $sheets = [];

    private int $cur = -1;

    private int $row = 0;

    public function sheet(string $name): self
    {
        $name = preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $name) ?? 'Sheet';
        $this->sheets[] = ['name' => mb_substr($name, 0, 31), 'rows' => [], 'widths' => [], 'freeze' => 0, 'filter' => null, 'rowHeights' => []];
        $this->cur = count($this->sheets) - 1;
        $this->row = 0;

        return $this;
    }

    /** @param array<int,float> $w characters */
    public function widths(array $w): self
    {
        $this->sheets[$this->cur]['widths'] = $w;

        return $this;
    }

    /** Add one row. Each cell is a value or [value, style]. Integers become numbers, everything else text. */
    public function row(array $cells, ?float $height = null): self
    {
        $this->row++;
        $xml = '';
        foreach (array_values($cells) as $i => $cell) {
            [$v, $s] = is_array($cell) ? [$cell[0], $cell[1] ?? 0] : [$cell, 0];
            $ref = self::col($i).$this->row;
            if ($v === null || $v === '') {
                $xml .= '<c r="'.$ref.'" s="'.$s.'"/>';
            } elseif ($v instanceof \DateTimeInterface) {
                // an Excel date: days since 1899-12-30, the time of day as the fraction (the clock time is kept exactly as shown in Dhaka)
                $serial = strtotime($v->format('Y-m-d H:i:s').' UTC') / 86400 + 25569;
                $xml .= '<c r="'.$ref.'" s="'.$s.'"><v>'.number_format($serial, 6, '.', '').'</v></c>';
            } elseif (is_int($v)) {
                $xml .= '<c r="'.$ref.'" s="'.$s.'"><v>'.$v.'</v></c>';
            } else {
                $xml .= '<c r="'.$ref.'" s="'.$s.'" t="inlineStr"><is><t xml:space="preserve">'.self::esc((string) $v).'</t></is></c>';
            }
        }
        $attr = $height !== null ? ' ht="'.$height.'" customHeight="1"' : '';
        $this->sheets[$this->cur]['rows'][] = '<row r="'.$this->row.'"'.$attr.'>'.$xml.'</row>';

        return $this;
    }

    /** A header row then data rows with stripes. $types: 't' text, 'm' money, 'c' centered, 'x' red text. Freezes the header and adds filter buttons. */
    public function table(array $headers, iterable $rows, array $types, int $freezeAbove = 0): self
    {
        $this->row($this->cellsOf($headers, fn ($h) => [$h, self::H]), 30);
        $headerRow = $this->row;
        $this->sheets[$this->cur]['freeze'] = $headerRow;
        $n = 0;
        $maxLen = array_map(fn ($h) => mb_strlen((string) $h) + 3, $headers);
        foreach ($rows as $r) {
            $stripe = $n % 2 === 1;
            $cells = [];
            foreach (array_values($r) as $i => $v) {
                $t = $types[$i] ?? 't';
                $style = match ($t) {
                    'm' => $stripe ? self::M2 : self::M,
                    'c' => $stripe ? self::C2 : self::C,
                    'x' => $stripe ? self::X2 : self::X,
                    'd' => $stripe ? self::D2 : self::D,
                    'g' => $stripe ? self::DT2 : self::DT,
                    default => $stripe ? self::T2 : self::T,
                };
                $cells[] = [$v, $style];
                $maxLen[$i] = max($maxLen[$i] ?? 0, $v instanceof \DateTimeInterface ? ($t === 'g' ? 19 : 10) : mb_strlen(is_int($v) ? number_format($v) : (string) $v));
            }
            $this->row($cells);
            $n++;
        }
        $w = [];
        foreach ($headers as $i => $_) {
            $w[$i] = (float) max(9, min(46, ($maxLen[$i] ?? 9) + 2));
        }
        $this->sheets[$this->cur]['widths'] = $w;
        $this->sheets[$this->cur]['filter'] = 'A'.$headerRow.':'.self::col(count($headers) - 1).max($headerRow, $this->row);

        return $this;
    }

    private function cellsOf(array $items, callable $f): array
    {
        return array_map($f, $items);
    }

    public static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }

    public static function esc(string $v): string
    {
        $v = (string) preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $v);

        return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** The whole file as a string. */
    public function build(): string
    {
        $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $files = [];
        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook '.$ns.' xmlns:r="'.$rel.'"><bookViews><workbookView activeTab="0"/></bookViews><sheets>';
        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($this->sheets as $i => $s) {
            $n = $i + 1;
            $ct .= '<Override PartName="/xl/worksheets/sheet'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $wb .= '<sheet name="'.self::esc($s['name']).'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';
            $wbRels .= '<Relationship Id="rId'.$n.'" Type="'.$rel.'/worksheet" Target="worksheets/sheet'.$n.'.xml"/>';
            $files['xl/worksheets/sheet'.$n.'.xml'] = $this->sheetXml($s, $ns);
        }
        $n = count($this->sheets) + 1;
        $wbRels .= '<Relationship Id="rId'.$n.'" Type="'.$rel.'/styles" Target="styles.xml"/></Relationships>';
        $files['[Content_Types].xml'] = $ct.'</Types>';
        $files['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/></Relationships>';
        $files['xl/workbook.xml'] = $wb.'</sheets></workbook>';
        $files['xl/_rels/workbook.xml.rels'] = $wbRels;
        $files['xl/styles.xml'] = $this->styles($ns);

        return $this->zip($files);
    }

    private function sheetXml(array $s, string $ns): string
    {
        $pane = $s['freeze'] > 0 ? '<pane ySplit="'.$s['freeze'].'" topLeftCell="A'.($s['freeze'] + 1).'" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft"/>' : '';
        $cols = '';
        foreach ($s['widths'] as $i => $w) {
            $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$w.'" customWidth="1"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet '.$ns.'><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><sheetViews><sheetView workbookViewId="0" showGridLines="0">'.$pane.'</sheetView></sheetViews><sheetFormatPr defaultRowHeight="18"/>'
            .($cols !== '' ? '<cols>'.$cols.'</cols>' : '').'<sheetData>'.implode('', $s['rows']).'</sheetData>'
            .($s['filter'] ? '<autoFilter ref="'.$s['filter'].'"/>' : '').'<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/><pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>';
    }

    private function styles(string $ns): string
    {
        // fonts: 0 normal, 1 bold white, 2 title, 3 italic grey, 4 bold, 5 red
        $fonts = '<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="18"/><color rgb="FF153F32"/><name val="Calibri"/></font>'
            .'<font><i/><sz val="10"/><color rgb="FF5F6F66"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><name val="Calibri"/></font>'
            .'<font><sz val="11"/><color rgb="FFB3261E"/><name val="Calibri"/></font>';
        // fills: 0 none, 1 gray125 (required), 2 header green, 3 stripe, 4 label
        $fills = '<fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF153F32"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF2F7F1"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE3EFDD"/></patternFill></fill>';
        $b = '<left style="thin"><color rgb="FFD5DDD3"/></left><right style="thin"><color rgb="FFD5DDD3"/></right><top style="thin"><color rgb="FFD5DDD3"/></top><bottom style="thin"><color rgb="FFD5DDD3"/></bottom><diagonal/>';
        $borders = '<border><left/><right/><top/><bottom/><diagonal/></border><border>'.$b.'</border>';
        $xf = fn (int $num, int $font, int $fill, int $border, string $align = '') => '<xf numFmtId="'.$num.'" fontId="'.$font.'" fillId="'.$fill.'" borderId="'.$border.'" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1"'.($align !== '' ? ' applyAlignment="1">'.$align.'</xf>' : '/>');
        $left = '<alignment vertical="center"/>';
        $center = '<alignment horizontal="center" vertical="center"/>';
        $right = '<alignment horizontal="right" vertical="center"/>';
        $xfs = [
            $xf(0, 0, 0, 0),                                                                  // 0
            $xf(0, 1, 2, 1, '<alignment horizontal="center" vertical="center" wrapText="1"/>'), // 1 header
            $xf(0, 0, 0, 1, $left), $xf(0, 0, 3, 1, $left),                                   // 2 text, 3 text stripe
            $xf(3, 0, 0, 1, $right), $xf(3, 0, 3, 1, $right),                                 // 4 money, 5 stripe
            $xf(0, 2, 0, 0), $xf(0, 3, 0, 0),                                                 // 6 title, 7 note
            $xf(0, 4, 4, 1, $left), $xf(3, 4, 4, 1, $right),                                  // 8 label, 9 bold money
            $xf(0, 0, 0, 1, $center), $xf(0, 0, 3, 1, $center),                               // 10 centered, 11 stripe
            $xf(0, 5, 0, 1, $center), $xf(0, 5, 3, 1, $center),                               // 12 red, 13 stripe
            $xf(0, 4, 4, 1, $left),                                                            // 14 bold label
            $xf(0, 1, 2, 1, $left),                                                            // 15 day band
            $xf(164, 0, 0, 1, $center), $xf(164, 0, 3, 1, $center),                            // 16 date, 17 stripe
            $xf(165, 0, 0, 1, $center), $xf(165, 0, 3, 1, $center),                            // 18 date-time, 19 stripe
        ];

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet '.$ns.'><numFmts count="2"><numFmt numFmtId="164" formatCode="dd\\.mm\\.yyyy"/><numFmt numFmtId="165" formatCode="dd\\.mm\\.yyyy\\ h:mm\\ am/pm"/></numFmts><fonts count="6">'.$fonts.'</fonts><fills count="5">'.$fills.'</fills><borders count="2">'.$borders.'</borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="'.count($xfs).'">'.implode('', $xfs).'</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    /** A zip file written by hand (deflate when zlib is there, otherwise stored). */
    private function zip(array $files): string
    {
        $out = '';
        $central = '';
        $n = 0;
        $time = 0;
        $date = (1980 - 1980) << 9 | 1 << 5 | 1;   // 1980-01-01, a fixed date keeps the file reproducible
        foreach ($files as $name => $data) {
            $crc = crc32($data);
            $size = strlen($data);
            $packed = function_exists('gzdeflate') ? gzdeflate($data, 6) : false;
            $method = $packed !== false && strlen($packed) < $size ? 8 : 0;
            $body = $method === 8 ? $packed : $data;
            $csize = strlen($body);
            $local = pack('VvvvvvVVVvv', 0x04034B50, 20, 0x0800, $method, $time, $date, $crc, $csize, $size, strlen($name), 0);
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014B50, 20, 20, 0x0800, $method, $time, $date, $crc, $csize, $size, strlen($name), 0, 0, 0, 0, 0, strlen($out)).$name;
            $out .= $local.$name.$body;
            $n++;
        }

        return $out.$central.pack('VvvvvVVv', 0x06054B50, 0, 0, $n, $n, strlen($central), strlen($out), 0);
    }
}
