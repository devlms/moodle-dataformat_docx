<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace dataformat_docx;

/**
 * Writes Moodle table data as a Word document (Office Open XML).
 *
 * Rows go to a temporary file as they arrive, so large exports use little memory. The document is zipped once,
 * in close_output() for downloads or close_output_to_file() for files saved on the server.
 *
 * @package    dataformat_docx
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class writer extends \core\dataformat\base {
    /** WordprocessingML namespace. */
    private const NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /** Tables wider than this many columns get landscape pages. */
    private const LANDSCAPE_FROM = 7;

    /** @var string MIME type of the download. */
    public $mimetype = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    /** @var string File extension. */
    public $extension = '.docx';

    /** @var string Heading printed above the next table. */
    protected $sheettitle = '';

    /** @var string Path of the temporary document.xml. */
    protected $bodypath;

    /** @var resource Handle on the temporary document.xml. */
    protected $body;

    /** @var int Widest table so far, in columns. */
    protected $maxcolumns = 0;

    /**
     * Remember the title for the next table.
     *
     * @param string $title
     */
    public function set_sheettitle($title) {
        $this->sheettitle = (string) $title;
    }

    /**
     * Downloads and files share one path: nothing is buffered in PHP output.
     */
    public function start_output_to_file(): void {
        $this->start_output();
    }

    /**
     * Open the temporary document body.
     */
    public function start_output() {
        $this->bodypath = make_request_directory() . '/document.xml';
        $this->body = fopen($this->bodypath, 'w');
        fwrite($this->body, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<w:document xmlns:w="' . self::NS . '"><w:body>');
    }

    /**
     * Start a table: optional heading, then a header row that repeats on every page.
     *
     * @param array $columns
     */
    public function start_sheet($columns) {
        $columns = array_values((array) $columns);
        $count = max(1, count($columns));
        $this->maxcolumns = max($this->maxcolumns, $count);

        if ($this->sheettitle !== '') {
            fwrite($this->body, $this->paragraph($this->sheettitle, '<w:pStyle w:val="Heading1"/>'));
        }

        // Schema order matters to Word: tblStyle, bidiVisual, tblW, tblLook.
        $tblpr = '<w:tblPr><w:tblStyle w:val="DevlmsTable"/>' . (right_to_left() ? '<w:bidiVisual/>' : '') .
            '<w:tblW w:w="5000" w:type="pct"/><w:tblLook w:val="04A0" w:firstRow="1"/></w:tblPr>';
        $grid = str_repeat('<w:gridCol w:w="' . intdiv(9638, $count) . '"/>', $count);
        $header = '<w:tr><w:trPr><w:tblHeader/><w:cantSplit/></w:trPr>';
        foreach ($columns as $column) {
            $header .= $this->cell($column, true);
        }
        fwrite($this->body, '<w:tbl>' . $tblpr . '<w:tblGrid>' . $grid . '</w:tblGrid>' . $header . '</w:tr>');
    }

    /**
     * Write one row.
     *
     * @param array|\stdClass $record
     * @param int $rownum
     */
    public function write_record($record, $rownum) {
        $row = '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
        foreach ($this->format_record($record) as $value) {
            $row .= $this->cell($value, false);
        }
        fwrite($this->body, $row . '</w:tr>');
    }

    /**
     * End the table, with an empty paragraph so two tables never merge.
     *
     * @param array $columns
     */
    public function close_sheet($columns) {
        fwrite($this->body, '</w:tbl><w:p/>');
        $this->sheettitle = '';
    }

    /**
     * Send the finished document to the browser.
     */
    public function close_output() {
        $zippath = make_request_directory() . '/export.docx';
        $this->package($zippath);
        readfile($zippath);
    }

    /**
     * Save the finished document to the path set with set_filepath().
     *
     * @return bool
     */
    public function close_output_to_file(): bool {
        return $this->package($this->filepath);
    }

    /**
     * Close the body and zip the document parts.
     *
     * @param string $path Where the .docx goes.
     * @return bool
     */
    protected function package(string $path): bool {
        fwrite($this->body, $this->section() . '</w:body></w:document>');
        fclose($this->body);

        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return false;
        }
        $zip->addFromString('[Content_Types].xml', $this->content_types());
        $zip->addFromString('_rels/.rels', $this->package_rels());
        $zip->addFromString('word/_rels/document.xml.rels', $this->document_rels());
        $zip->addFromString('word/styles.xml', $this->styles());
        $zip->addFile($this->bodypath, 'word/document.xml');
        return $zip->close();
    }

    /**
     * Page setup: A4, landscape when the widest table has many columns.
     *
     * @return string
     */
    protected function section(): string {
        if ($this->maxcolumns >= self::LANDSCAPE_FROM) {
            $size = '<w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/>';
        } else {
            $size = '<w:pgSz w:w="11906" w:h="16838"/>';
        }
        return '<w:sectPr>' . $size .
            '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="709" w:footer="709" w:gutter="0"/>' .
            (right_to_left() ? '<w:bidi/>' : '') . '</w:sectPr>';
    }

    /**
     * One table cell.
     *
     * @param mixed $value
     * @param bool $header
     * @return string
     */
    protected function cell($value, bool $header): string {
        $tcpr = $header ? '<w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="EDEDED"/></w:tcPr>' : '';
        return '<w:tc>' . $tcpr . $this->paragraph((string) $value, '', $header) . '</w:tc>';
    }

    /**
     * One paragraph, marked right-to-left when the text is in a right-to-left script.
     *
     * @param string $text
     * @param string $ppr Extra paragraph properties.
     * @param bool $bold
     * @return string
     */
    protected function paragraph(string $text, string $ppr = '', bool $bold = false): string {
        $text = self::clean($text);
        $rtl = (bool) preg_match('/[\p{Arabic}\p{Hebrew}\p{Syriac}\p{Thaana}\p{Nko}]/u', $text);
        $rpr = ($bold ? '<w:b/>' : '') . ($rtl ? '<w:rtl/>' : '');
        $ppr .= $rtl ? '<w:bidi/>' : '';

        $parts = [];
        foreach (explode("\n", $text) as $line) {
            $parts[] = '<w:t xml:space="preserve">' . htmlspecialchars($line, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t>';
        }
        return '<w:p>' . ($ppr !== '' ? '<w:pPr>' . $ppr . '</w:pPr>' : '') .
            '<w:r>' . ($rpr !== '' ? '<w:rPr>' . $rpr . '</w:rPr>' : '') . implode('<w:br/>', $parts) . '</w:r></w:p>';
    }

    /**
     * Make text safe for XML: valid UTF-8, one kind of line break, no control characters.
     *
     * @param string $text
     * @return string
     */
    public static function clean(string $text): string {
        $text = fix_utf8($text);
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        return preg_replace('/[^\x{9}\x{A}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);
    }

    /**
     * [Content_Types].xml
     *
     * @return string
     */
    protected function content_types(): string {
        $ct = 'application/vnd.openxmlformats-officedocument.wordprocessingml';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' .
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
            '<Default Extension="xml" ContentType="application/xml"/>' .
            '<Override PartName="/word/document.xml" ContentType="' . $ct . '.document.main+xml"/>' .
            '<Override PartName="/word/styles.xml" ContentType="' . $ct . '.styles+xml"/>' .
            '</Types>';
    }

    /**
     * _rels/.rels
     *
     * @return string
     */
    protected function package_rels(): string {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
            '<Relationship Id="rId1" Target="word/document.xml" ' .
            'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument"/>' .
            '</Relationships>';
    }

    /**
     * word/_rels/document.xml.rels
     *
     * @return string
     */
    protected function document_rels(): string {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
            '<Relationship Id="rId1" Target="styles.xml" ' .
            'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles"/>' .
            '</Relationships>';
    }

    /**
     * word/styles.xml: body text, a heading and a bordered table style.
     *
     * @return string
     */
    protected function styles(): string {
        $border = 'w:val="single" w:sz="4" w:space="0" w:color="A6A6A6"';
        $borders = '';
        foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $side) {
            $borders .= "<w:$side $border/>";
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<w:styles xmlns:w="' . self::NS . '">' .
            '<w:docDefaults><w:rPrDefault><w:rPr>' .
            '<w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Arial" w:eastAsia="Calibri"/>' .
            '<w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr></w:rPrDefault>' .
            '<w:pPrDefault><w:pPr><w:spacing w:after="0" w:line="252" w:lineRule="auto"/></w:pPr></w:pPrDefault>' .
            '</w:docDefaults>' .
            '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>' .
            '<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/>' .
            '<w:next w:val="Normal"/><w:qFormat/><w:pPr><w:keepNext/><w:spacing w:before="240" w:after="120"/>' .
            '<w:outlineLvl w:val="0"/></w:pPr><w:rPr><w:b/><w:sz w:val="28"/><w:szCs w:val="28"/></w:rPr></w:style>' .
            '<w:style w:type="table" w:styleId="DevlmsTable"><w:name w:val="DevLMS table"/>' .
            '<w:tblPr><w:tblBorders>' . $borders . '</w:tblBorders>' .
            '<w:tblCellMar><w:top w:w="40" w:type="dxa"/><w:left w:w="80" w:type="dxa"/>' .
            '<w:bottom w:w="40" w:type="dxa"/><w:right w:w="80" w:type="dxa"/></w:tblCellMar></w:tblPr></w:style>' .
            '</w:styles>';
    }
}
