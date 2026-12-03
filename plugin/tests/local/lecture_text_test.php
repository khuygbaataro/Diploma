<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_darimaa\local;

use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/pdflib.php');

/**
 * Tests for reading lecture files. The fixtures are made here, from invented text.
 *
 * @package    local_darimaa
 * @category   test
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(lecture_text::class)]
#[CoversClass(lecture_files::class)]
final class lecture_text_test extends \advanced_testcase {
    /** @var string The start of an OLE compound file: old Office files and password-protected ones. */
    private const OLE = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

    /**
     * Stores a file in a test area.
     *
     * @param string $filename The file name.
     * @param string $content The content.
     * @return \stored_file
     */
    private function store(string $filename, string $content): \stored_file {
        return get_file_storage()->create_file_from_string([
            'contextid' => \core\context\system::instance()->id,
            'component' => 'local_darimaa',
            'filearea' => 'test',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
        ], $content);
    }

    /**
     * Makes a small .pptx file.
     *
     * The slides are stored as slide1.xml, slide2.xml... but listed in the presentation in the
     * order given by $order, as when slides were moved in PowerPoint.
     *
     * @param array[] $slides Each with 'paragraphs' (lines, a line may hold "\n" for a line break) and 'notes'.
     * @param int[] $order The slide numbers in presentation order.
     * @return string The file content.
     */
    private function pptx(array $slides, array $order): string {
        $a = 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"';
        $p = 'xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';
        $r = 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
        $rel = 'xmlns="http://schemas.openxmlformats.org/package/2006/relationships"';
        $type = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

        $paragraphs = static function (array $lines): string {
            $xml = '';
            foreach ($lines as $line) {
                $runs = [];
                foreach (explode("\n", $line) as $piece) {
                    $runs[] = '<a:r><a:t>' . htmlspecialchars($piece, ENT_XML1) . '</a:t></a:r>';
                }
                $xml .= '<a:p>' . implode('<a:br/>', $runs) . '</a:p>';
            }
            return $xml;
        };

        $path = make_request_directory() . '/lecture.pptx';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        $ids = '';
        $rels = '';
        foreach ($order as $i => $number) {
            $ids .= '<p:sldId id="' . (256 + $i) . '" r:id="rId' . $number . '"/>';
            $rels .= '<Relationship Id="rId' . $number . '" Type="' . $type . '/slide" Target="slides/slide' . $number . '.xml"/>';
        }
        $zip->addFromString('ppt/presentation.xml', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<p:presentation $a $p $r><p:sldIdLst>$ids</p:sldIdLst></p:presentation>");
        $zip->addFromString(
            'ppt/_rels/presentation.xml.rels',
            "<?xml version=\"1.0\"?>\n<Relationships $rel>$rels</Relationships>"
        );

        foreach ($slides as $number => $slide) {
            $zip->addFromString("ppt/slides/slide$number.xml", "<?xml version=\"1.0\"?>\n"
                . "<p:sld $a $p $r><p:cSld><p:spTree><p:sp><p:txBody>" . $paragraphs($slide['paragraphs'])
                . '</p:txBody></p:sp></p:spTree></p:cSld></p:sld>');
            if (!empty($slide['notes'])) {
                $zip->addFromString("ppt/slides/_rels/slide$number.xml.rels", "<?xml version=\"1.0\"?>\n<Relationships $rel>"
                    . "<Relationship Id=\"rId1\" Type=\"$type/notesSlide\" Target=\"../notesSlides/notesSlide$number.xml\"/>"
                    . '</Relationships>');
                // A notes page also holds a picture of the slide and its number: only the body counts.
                $zip->addFromString("ppt/notesSlides/notesSlide$number.xml", "<?xml version=\"1.0\"?>\n"
                    . "<p:notes $a $p><p:cSld><p:spTree>"
                    . '<p:sp><p:nvSpPr><p:cNvPr id="2" name="Slide Image"/><p:cNvSpPr/><p:nvPr><p:ph type="sldImg"/></p:nvPr>'
                    . '</p:nvSpPr></p:sp>'
                    . '<p:sp><p:nvSpPr><p:cNvPr id="3" name="Notes"/><p:cNvSpPr/><p:nvPr><p:ph type="body"/></p:nvPr></p:nvSpPr>'
                    . '<p:txBody>' . $paragraphs($slide['notes']) . '</p:txBody></p:sp>'
                    . '<p:sp><p:nvSpPr><p:cNvPr id="4" name="Number"/><p:cNvSpPr/><p:nvPr><p:ph type="sldNum"/></p:nvPr>'
                    . '</p:nvSpPr><p:txBody><a:p><a:r><a:t>99</a:t></a:r></a:p></p:txBody></p:sp>'
                    . '</p:spTree></p:cSld></p:notes>');
            }
        }
        $zip->close();
        return file_get_contents($path);
    }

    /**
     * Makes a PDF with text on each page, with Moodle's own PDF library.
     *
     * @param string[] $pages The text of each page; an empty text gives a page with only a drawing.
     * @return string The file content.
     */
    private function pdf(array $pages): string {
        $pdf = new \pdf();
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetFont('freesans', '', 14);
        foreach ($pages as $text) {
            $pdf->AddPage();
            if ($text === '') {
                // A scanned page has no text, only a picture: a drawing stands in for it.
                $pdf->Rect(20, 20, 100, 60, 'F', [], [120, 120, 120]);
            } else {
                $pdf->MultiCell(0, 0, $text, 0, 'L');
            }
        }
        return $pdf->Output('', 'S');
    }

    /**
     * Makes a two-page PDF that has only drawings, like a scanned lecture: no text layer at all.
     *
     * @return string The file content.
     */
    private function pdf_without_text(): string {
        $drawing = "0.5 g\n20 20 100 60 re f\n";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] /Contents 5 0 R /Resources << >> >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] /Contents 5 0 R /Resources << >> >>',
            '<< /Length ' . strlen($drawing) . " >>\nstream\n" . $drawing . "endstream",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $object . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        return $pdf . "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }

    /**
     * A .pptx gives its slides in presentation order, with line breaks and speaker notes, in Cyrillic as written.
     */
    public function test_pptx_slides_in_order_with_notes(): void {
        $this->resetAfterTest();
        $content = $this->pptx([
            1 => ['paragraphs' => ['Эсийн бүтэц', 'Эс бол амьд биеийн хамгийн жижиг нэгж.'], 'notes' => ['Эхлээд жишээ асуу.']],
            2 => ['paragraphs' => ['Митохондри', "Эрчим хүч үүсгэнэ.\nАТФ нийлэгжинэ."], 'notes' => []],
            3 => [
                'paragraphs' => ['Бүрхүүл', 'Эсийн мембран бодисыг сонгон нэвтрүүлнэ.'],
                'notes' => ['Зураг үзүүл.', 'Асуулт: яагаад?'],
            ],
        ], [1, 3, 2]);

        $result = lecture_text::from_file($this->store('Лекц 3.pptx', $content));

        $this->assertNull($result['reason']);
        $this->assertFalse($result['truncated']);
        $this->assertSame([
            [
                'label' => 'Slide 1',
                'text' => "Эсийн бүтэц\nЭс бол амьд биеийн хамгийн жижиг нэгж.",
                'notes' => 'Эхлээд жишээ асуу.',
            ],
            [
                'label' => 'Slide 2',
                'text' => "Бүрхүүл\nЭсийн мембран бодисыг сонгон нэвтрүүлнэ.",
                'notes' => "Зураг үзүүл.\nАсуулт: яагаад?",
            ],
            ['label' => 'Slide 3', 'text' => "Митохондри\nЭрчим хүч үүсгэнэ.\nАТФ нийлэгжинэ.", 'notes' => ''],
        ], $result['sections']);
        $this->assertSame(\core_text::strlen(implode('', array_merge(
            array_column($result['sections'], 'text'),
            array_column($result['sections'], 'notes')
        ))), $result['chars']);
    }

    /**
     * A PDF with a text layer gives one section per page, with the Cyrillic text as written.
     */
    public function test_pdf_pages_with_cyrillic_text(): void {
        $this->resetAfterTest();
        $content = $this->pdf(["Эсийн бүтэц\nЭс бол амьд биеийн нэгж.", '', "Митохондри эрчим хүч үүсгэнэ."]);

        $result = lecture_text::from_file($this->store('lecture.pdf', $content));

        $this->assertNull($result['reason']);
        // The empty second page is left out; the labels keep the page numbers.
        $this->assertSame(['Page 1', 'Page 3'], array_column($result['sections'], 'label'));
        $this->assertStringContainsString('Эсийн бүтэц', $result['sections'][0]['text']);
        $this->assertStringContainsString('Эс бол амьд биеийн нэгж.', $result['sections'][0]['text']);
        $this->assertStringContainsString('Митохондри эрчим хүч үүсгэнэ.', $result['sections'][1]['text']);
    }

    /**
     * Files that cannot be read give a clear reason instead of text.
     */
    public function test_files_that_cannot_be_read_give_a_reason(): void {
        $this->resetAfterTest();
        $cases = [
            lecture_text::REASON_NO_TEXT => $this->store('scanned.pdf', $this->pdf_without_text()),
            lecture_text::REASON_OLD_FORMAT => $this->store('old.ppt', self::OLE . str_repeat("\0", 504)),
            lecture_text::REASON_PROTECTED => $this->store('secret.pptx', self::OLE . str_repeat("\0", 504)),
            lecture_text::REASON_UNSUPPORTED => $this->store('notes.docx', "PK\x03\x04" . str_repeat("\0", 100)),
        ];
        foreach ($cases as $reason => $file) {
            $result = lecture_text::from_file($file);
            $message = $file->get_filename() . ' ' . json_encode($result, JSON_UNESCAPED_UNICODE);
            $this->assertSame($reason, $result['reason'], $message);
            $this->assertSame([], $result['sections']);
        }
        // A file whose content is not what its name says.
        $broken = ['broken.pdf' => 'not a pdf', 'broken.pptx' => 'not a zip', 'damaged.pdf' => "%PDF-1.4\ngarbage"];
        foreach ($broken as $name => $text) {
            $result = lecture_text::from_file($this->store($name, $text));
            $this->assertSame(lecture_text::REASON_UNREADABLE, $result['reason'], $name);
        }
        // A presentation with no text on any slide.
        $empty = $this->pptx([1 => ['paragraphs' => [], 'notes' => []]], [1]);
        $this->assertSame(lecture_text::REASON_NO_TEXT, lecture_text::from_file($this->store('empty.pptx', $empty))['reason']);
    }

    /**
     * A file over the size limit is not read, and text over the character limit is cut.
     */
    public function test_limits(): void {
        $this->resetAfterTest();
        set_config('lecturemaxmb', 1, 'local_darimaa');
        $big = $this->store('big.pdf', '%PDF-1.4' . str_repeat('x', 1024 * 1024 + 1));
        $this->assertSame(lecture_text::REASON_TOO_LARGE, lecture_text::from_file($big)['reason']);
        $this->assertSame(1024 * 1024, lecture_text::get_max_bytes());

        set_config('lecturemaxchars', 30, 'local_darimaa');
        $result = lecture_text::from_text("Нэгдүгээр хэсэг.\n\nХоёрдугаар хэсэг маш урт байна.\n\nГуравдугаар.");
        $this->assertTrue($result['truncated']);
        $this->assertSame(30, $result['chars']);
        $this->assertSame(['Part 1', 'Part 2'], array_column($result['sections'], 'label'));
        $this->assertSame('Нэгдүгээр хэсэг.', $result['sections'][0]['text']);
        $this->assertSame('Хоёрдугаар хэс', $result['sections'][1]['text']);

        // The defaults when nothing is set.
        unset_config('lecturemaxmb', 'local_darimaa');
        unset_config('lecturemaxchars', 'local_darimaa');
        $this->assertSame(lecture_text::DEFAULT_MAX_MB * 1024 * 1024, lecture_text::get_max_bytes());
        $this->assertSame(lecture_text::DEFAULT_MAX_CHARS, lecture_text::get_max_chars());
    }

    /**
     * Pasted text is split at empty lines; empty text has nothing to read.
     */
    public function test_pasted_text(): void {
        $this->resetAfterTest();
        $result = lecture_text::from_text("  Эсийн бүтэц  \r\nЭс бол нэгж.\r\n\r\n\r\n\r\nМитохондри.\n");
        $this->assertSame([
            ['label' => 'Part 1', 'text' => "Эсийн бүтэц\nЭс бол нэгж.", 'notes' => ''],
            ['label' => 'Part 2', 'text' => 'Митохондри.', 'notes' => ''],
        ], $result['sections']);
        $this->assertSame(lecture_text::REASON_NO_TEXT, lecture_text::from_text(" \n\n ")['reason']);
    }

    /**
     * Only PDF and PowerPoint files of File and Folder activities that the user can see are offered.
     */
    public function test_course_files(): void {
        $this->resetAfterTest();
        // Moodle's generators for File and Folder activities need a current user.
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $other = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student');
        $fs = get_file_storage();

        $add = function (\stdClass $module, string $component, string $filename) use ($fs): \stored_file {
            return $fs->create_file_from_string([
                'contextid' => \core\context\module::instance($module->cmid)->id,
                'component' => $component,
                'filearea' => 'content',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => $filename,
            ], 'content');
        };
        $resource = $generator->create_module('resource', ['course' => $course->id, 'name' => 'Лекц 1']);
        $add($resource, 'mod_resource', 'lecture1.pdf');
        $folder = $generator->create_module('folder', ['course' => $course->id, 'name' => 'Лекцүүд']);
        $add($folder, 'mod_folder', 'lecture2.pptx');
        $add($folder, 'mod_folder', 'readme.txt');
        $hidden = $generator->create_module('resource', ['course' => $course->id, 'name' => 'Draft', 'visible' => 0]);
        $add($hidden, 'mod_resource', 'draft.pdf');
        $elsewhere = $generator->create_module('resource', ['course' => $other->id]);
        $outside = $add($elsewhere, 'mod_resource', 'other.pdf');

        $rows = lecture_files::get_files($course, $teacher);
        $this->assertEqualsCanonicalizing(['lecture1.pdf', 'lecture2.pptx', 'draft.pdf'], array_column($rows, 'filename'));
        $byname = array_column($rows, null, 'filename');
        $this->assertSame('Лекцүүд', $byname['lecture2.pptx']['activity']);

        // A user who cannot see the hidden activity does not get its file.
        $this->assertEqualsCanonicalizing(
            ['lecture1.pdf', 'lecture2.pptx'],
            array_column(lecture_files::get_files($course, $student), 'filename')
        );

        // A file is given only when it is one of the course's lecture files.
        $found = lecture_files::get_file($course, $teacher, $byname['lecture1.pdf']['fileid']);
        $this->assertSame('lecture1.pdf', $found->get_filename());
        $this->assertNull(lecture_files::get_file($course, $teacher, (int) $outside->get_id()));
        $this->assertNull(lecture_files::get_file($course, $student, $byname['draft.pdf']['fileid']));
    }
}
