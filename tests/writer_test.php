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

use core\dataformat;

/**
 * Tests for the Word writer.
 *
 * @package    dataformat_docx
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \dataformat_docx\writer
 */
final class writer_test extends \advanced_testcase {
    /**
     * Export rows to a file and return the parsed document.xml.
     *
     * @param array $columns
     * @param array $rows
     * @return \DOMXPath
     */
    private function export(array $columns, array $rows): \DOMXPath {
        $file = dataformat::write_data('Export', 'docx', $columns, $rows);
        $this->assertStringEndsWith('.docx', $file);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($file) === true);
        foreach (
            ['[Content_Types].xml', '_rels/.rels', 'word/document.xml', 'word/styles.xml',
                'word/_rels/document.xml.rels'] as $part
        ) {
            $this->assertNotFalse($zip->locateName($part), $part);
        }
        $doc = new \DOMDocument();
        $this->assertTrue($doc->loadXML($zip->getFromName('word/document.xml')));
        $zip->close();
        $xpath = new \DOMXPath($doc);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        return $xpath;
    }

    /**
     * Text of every cell in one table row.
     *
     * @param \DOMXPath $xpath
     * @param int $row 1-based
     * @return array
     */
    private function row(\DOMXPath $xpath, int $row): array {
        $cells = [];
        foreach ($xpath->query("//w:tbl/w:tr[$row]/w:tc") as $tc) {
            $cells[] = $tc->textContent;
        }
        return $cells;
    }

    public function test_header_and_rows_become_a_table(): void {
        $this->resetAfterTest();
        $xpath = $this->export(['Name', 'Grade'], [['Ana', '12'], ['Ben', '15']]);
        $this->assertSame(['Name', 'Grade'], $this->row($xpath, 1));
        $this->assertSame(['Ana', '12'], $this->row($xpath, 2));
        $this->assertSame(['Ben', '15'], $this->row($xpath, 3));
        // The header row repeats on every page.
        $this->assertSame(1, $xpath->query('//w:tbl/w:tr[1]/w:trPr/w:tblHeader')->length);
        $this->assertSame(0, $xpath->query('//w:tbl/w:tr[2]/w:trPr/w:tblHeader')->length);
    }

    public function test_special_characters_are_escaped(): void {
        $this->resetAfterTest();
        $xpath = $this->export(['A'], [['<b>Tom & "Jerry"</b>'], ["bad\x01char\x0B"]]);
        $this->assertSame(['<b>Tom & "Jerry"</b>'], $this->row($xpath, 2));
        $this->assertSame(['badchar'], $this->row($xpath, 3));
    }

    public function test_line_breaks_are_kept(): void {
        $this->resetAfterTest();
        $xpath = $this->export(['A'], [["one\r\ntwo\nthree"]]);
        $this->assertSame(2, $xpath->query('//w:tbl/w:tr[2]//w:br')->length);
        $this->assertSame(['onetwothree'], $this->row($xpath, 2));
    }

    public function test_object_records_and_null_cells(): void {
        $this->resetAfterTest();
        $xpath = $this->export(['a' => 'A', 'b' => 'B'], [(object) ['a' => 1.5, 'b' => null]]);
        $this->assertSame(['1.5', ''], $this->row($xpath, 2));
    }

    public function test_wide_tables_use_landscape_pages(): void {
        $this->resetAfterTest();
        $narrow = $this->export(['A', 'B'], [['1', '2']]);
        $this->assertSame(0, $narrow->query('//w:sectPr/w:pgSz[@w:orient="landscape"]')->length);
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G'];
        $wide = $this->export($cols, [$cols]);
        $this->assertSame(1, $wide->query('//w:sectPr/w:pgSz[@w:orient="landscape"]')->length);
    }

    public function test_right_to_left_text_is_marked(): void {
        $this->resetAfterTest();
        $xpath = $this->export(['Name'], [['مرحبا بكم'], ['Hello']]);
        $this->assertSame(1, $xpath->query('//w:tbl/w:tr[2]//w:pPr/w:bidi')->length);
        $this->assertSame(1, $xpath->query('//w:tbl/w:tr[2]//w:rPr/w:rtl')->length);
        $this->assertSame(0, $xpath->query('//w:tbl/w:tr[3]//w:bidi')->length);
    }

    public function test_sheet_title_becomes_a_heading(): void {
        $this->resetAfterTest();
        $writer = dataformat::get_format_instance('docx');
        $file = make_request_directory() . '/t.docx';
        $writer->set_filepath($file);
        $writer->set_sheettitle('Course grades');
        $writer->start_output_to_file();
        $writer->start_sheet(['A']);
        $writer->write_record(['x'], 0);
        $writer->close_sheet(['A']);
        $this->assertTrue($writer->close_output_to_file());
        $zip = new \ZipArchive();
        $zip->open($file);
        $xml = $zip->getFromName('word/document.xml');
        $this->assertStringContainsString('<w:pStyle w:val="Heading1"/>', $xml);
        $this->assertStringContainsString('Course grades', $xml);
    }

    public function test_download_sends_a_zip(): void {
        $this->resetAfterTest();
        $this->expectOutputRegex('/^PK/');
        dataformat::download_data('Export', 'docx', ['A'], [['1']]);
    }

    public function test_writer_identity(): void {
        $writer = dataformat::get_format_instance('docx');
        $this->assertSame('.docx', $writer->get_extension());
        $this->assertSame('application/vnd.openxmlformats-officedocument.wordprocessingml.document', $writer->mimetype);
        $this->assertFalse($writer->supports_html());
    }
}
