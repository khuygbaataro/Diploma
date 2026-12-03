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

/**
 * Reads the text of a lecture (PDF or PowerPoint .pptx) and splits it into sections.
 *
 * A section is one slide, with its speaker notes, or one PDF page. Nothing is stored. A file that
 * cannot be read gives a reason instead of text: an old .ppt file, a password-protected file, a
 * scanned PDF without a text layer, a file over the size limit.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lecture_text {
    /** @var int Default largest file, in megabytes. */
    public const DEFAULT_MAX_MB = 20;

    /** @var int Default most characters of one lecture. */
    public const DEFAULT_MAX_CHARS = 60000;

    /** @var string The file is larger than the limit. */
    public const REASON_TOO_LARGE = 'toolarge';

    /** @var string An old PowerPoint file (.ppt). */
    public const REASON_OLD_FORMAT = 'oldformat';

    /** @var string The file is protected with a password. */
    public const REASON_PROTECTED = 'protected';

    /** @var string A PDF without a text layer, for example a scanned one. */
    public const REASON_NO_TEXT = 'notext';

    /** @var string The file is damaged or not what its name says. */
    public const REASON_UNREADABLE = 'unreadable';

    /** @var string Not a PDF or PowerPoint file. */
    public const REASON_UNSUPPORTED = 'unsupported';

    /** @var string[] File name endings that can be offered on the lecture page. */
    public const EXTENSIONS = ['pdf', 'pptx', 'ppt'];

    /** @var int Largest uncompressed part of a .pptx that is read, against zip bombs. */
    private const MAX_PART_BYTES = 20 * 1024 * 1024;

    /** @var string DrawingML namespace, where slide text lives. */
    private const NS_A = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    /** @var string PresentationML namespace. */
    private const NS_P = 'http://schemas.openxmlformats.org/presentationml/2006/main';

    /** @var string Relationships namespace of the presentation part. */
    private const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** @var string Package relationships namespace. */
    private const NS_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /**
     * The largest file that is read, in bytes, from the plugin settings.
     *
     * @return int
     */
    public static function get_max_bytes(): int {
        $mb = (int) get_config('local_darimaa', 'lecturemaxmb');
        return ($mb > 0 ? $mb : self::DEFAULT_MAX_MB) * 1024 * 1024;
    }

    /**
     * The most characters of one lecture, from the plugin settings.
     *
     * @return int
     */
    public static function get_max_chars(): int {
        $chars = (int) get_config('local_darimaa', 'lecturemaxchars');
        return $chars > 0 ? $chars : self::DEFAULT_MAX_CHARS;
    }

    /**
     * Reads a lecture file.
     *
     * @param \stored_file $file A PDF or .pptx file.
     * @return array With 'sections' (each with label, text and notes), 'reason' (null, or why
     *               nothing could be read), 'truncated' (whether text was cut at the limit) and 'chars'.
     */
    public static function from_file(\stored_file $file): array {
        if ($file->get_filesize() > self::get_max_bytes()) {
            return self::failed(self::REASON_TOO_LARGE);
        }

        $extension = \core_text::strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        if (!in_array($extension, self::EXTENSIONS, true)) {
            return self::failed(self::REASON_UNSUPPORTED);
        }

        $start = $file->get_content_file_handle();
        $signature = $start ? (string) fread($start, 8) : '';
        if ($start) {
            fclose($start);
        }
        // Old Office files, and Office files encrypted with a password, are OLE compound files.
        $ole = str_starts_with($signature, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1");

        if ($extension === 'ppt') {
            return self::failed(self::REASON_OLD_FORMAT);
        }
        if ($extension === 'pptx') {
            if ($ole) {
                return self::failed(self::REASON_PROTECTED);
            }
            if (!str_starts_with($signature, "PK\x03\x04")) {
                return self::failed(self::REASON_UNREADABLE);
            }
            $sections = self::read_pptx($file);
        } else {
            if (!str_starts_with($signature, '%PDF')) {
                return self::failed(self::REASON_UNREADABLE);
            }
            $sections = self::read_pdf($file);
        }

        if (is_string($sections)) {
            return self::failed($sections);
        }
        return self::limit($sections);
    }

    /**
     * Splits pasted text into parts, at empty lines, so that it can be used like a lecture.
     *
     * @param string $text The pasted text.
     * @return array The same shape as from_file().
     */
    public static function from_text(string $text): array {
        $sections = [];
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        foreach (preg_split('/\n\s*\n/u', $text) as $part) {
            $part = self::tidy($part);
            if ($part !== '') {
                $sections[] = ['label' => '', 'text' => $part, 'notes' => ''];
            }
        }
        foreach ($sections as $i => $section) {
            $sections[$i]['label'] = get_string('lecture_part', 'local_darimaa', $i + 1);
        }
        if (!$sections) {
            return self::failed(self::REASON_NO_TEXT);
        }
        return self::limit($sections);
    }

    /**
     * Reads the slides of a .pptx file in presentation order, each with its speaker notes.
     *
     * @param \stored_file $file The file.
     * @return array[]|string The sections, or a reason.
     */
    private static function read_pptx(\stored_file $file) {
        $path = $file->copy_content_to_temp('local_darimaa', 'lecture_');
        if (!$path) {
            return self::REASON_UNREADABLE;
        }
        $zip = new \ZipArchive();
        try {
            if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
                return self::REASON_UNREADABLE;
            }
            $presentation = self::xml($zip, 'ppt/presentation.xml');
            $relations = self::relations($zip, 'ppt/presentation.xml');
            if (!$presentation) {
                return self::REASON_UNREADABLE;
            }

            $xpath = self::xpath($presentation);
            $sections = [];
            foreach ($xpath->query('/p:presentation/p:sldIdLst/p:sldId') as $number => $slideid) {
                $target = $relations[$slideid->getAttributeNS(self::NS_R, 'id')] ?? null;
                $slide = $target ? self::xml($zip, $target) : null;
                if (!$slide) {
                    continue;
                }
                $notes = '';
                $notespart = self::related($zip, $target, '/notesSlide');
                if ($notespart && ($notesxml = self::xml($zip, $notespart))) {
                    $notes = self::slide_text($notesxml, true);
                }
                $sections[] = [
                    'label' => get_string('lecture_slide', 'local_darimaa', $number + 1),
                    'text' => self::slide_text($slide, false),
                    'notes' => $notes,
                ];
            }
            $zip->close();
        } finally {
            if (file_exists($path)) {
                unlink($path);
            }
        }

        $sections = array_values(array_filter($sections, static fn(array $s): bool => $s['text'] !== '' || $s['notes'] !== ''));
        return $sections ?: self::REASON_NO_TEXT;
    }

    /**
     * Reads the pages of a PDF file.
     *
     * @param \stored_file $file The file.
     * @return array[]|string The sections, or a reason.
     */
    private static function read_pdf(\stored_file $file) {
        self::load_pdfparser();
        $config = new \Smalot\PdfParser\Config();
        $config->setRetainImageContent(false);
        $parser = new \Smalot\PdfParser\Parser([], $config);

        try {
            $pdf = $parser->parseContent($file->get_content());
            $sections = [];
            foreach ($pdf->getPages() as $number => $page) {
                $text = self::tidy(str_replace("\t", ' ', $page->getText()));
                if ($text !== '') {
                    $sections[] = [
                        'label' => get_string('lecture_page', 'local_darimaa', $number + 1),
                        'text' => $text,
                        'notes' => '',
                    ];
                }
            }
        } catch (\Throwable $exception) {
            // The library refuses encrypted files with the message that secured PDF files are not supported.
            return stripos($exception->getMessage(), 'secured pdf') !== false ? self::REASON_PROTECTED : self::REASON_UNREADABLE;
        }
        return $sections ?: self::REASON_NO_TEXT;
    }

    /**
     * The text of a slide or notes page: one line per paragraph, in reading order.
     *
     * @param \DOMDocument $document The slide XML.
     * @param bool $notes Whether it is a notes page: then only the notes placeholder counts, not the
     *                    slide picture or the slide number.
     * @return string
     */
    private static function slide_text(\DOMDocument $document, bool $notes): string {
        $xpath = self::xpath($document);
        $shapes = $notes
            ? $xpath->query('//p:sp[p:nvSpPr/p:nvPr/p:ph[@type="body"]]')
            : $xpath->query('//p:cSld');
        $lines = [];
        foreach ($shapes as $shape) {
            foreach ($xpath->query('.//a:p', $shape) as $paragraph) {
                $line = '';
                foreach ($xpath->query('.//a:t | .//a:br', $paragraph) as $part) {
                    $line .= $part->localName === 'br' ? "\n" : $part->textContent;
                }
                $lines[] = $line;
            }
        }
        return self::tidy(implode("\n", $lines));
    }

    /**
     * Loads one XML part of the package, refusing parts that are too large.
     *
     * @param \ZipArchive $zip The package.
     * @param string $name The part name.
     * @return \DOMDocument|null
     */
    private static function xml(\ZipArchive $zip, string $name): ?\DOMDocument {
        $stat = $zip->statName($name);
        if (!$stat || $stat['size'] > self::MAX_PART_BYTES) {
            return null;
        }
        $content = $zip->getFromName($name);
        if ($content === false) {
            return null;
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($content, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return $loaded ? $document : null;
    }

    /**
     * The relations of a part, as target part names keyed by relation id.
     *
     * @param \ZipArchive $zip The package.
     * @param string $part The part name, for example ppt/presentation.xml.
     * @return string[]
     */
    private static function relations(\ZipArchive $zip, string $part): array {
        $targets = [];
        foreach (self::relation_nodes($zip, $part) as $relation) {
            $targets[$relation->getAttribute('Id')] = self::resolve($part, $relation->getAttribute('Target'));
        }
        return $targets;
    }

    /**
     * The target of the first relation of a part whose type ends with the given text.
     *
     * @param \ZipArchive $zip The package.
     * @param string $part The part name.
     * @param string $typeending For example /notesSlide.
     * @return string|null
     */
    private static function related(\ZipArchive $zip, string $part, string $typeending): ?string {
        foreach (self::relation_nodes($zip, $part) as $relation) {
            if (str_ends_with($relation->getAttribute('Type'), $typeending)) {
                return self::resolve($part, $relation->getAttribute('Target'));
            }
        }
        return null;
    }

    /**
     * The relation elements of a part.
     *
     * @param \ZipArchive $zip The package.
     * @param string $part The part name.
     * @return \DOMElement[]
     */
    private static function relation_nodes(\ZipArchive $zip, string $part): array {
        $name = dirname($part) . '/_rels/' . basename($part) . '.rels';
        $document = self::xml($zip, $name);
        if (!$document) {
            return [];
        }
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('rel', self::NS_REL);
        return iterator_to_array($xpath->query('/rel:Relationships/rel:Relationship'));
    }

    /**
     * Turns a relation target, relative to its part, into a part name.
     *
     * @param string $part The part the relation belongs to.
     * @param string $target The target, for example slides/slide1.xml or ../notesSlides/notesSlide1.xml.
     * @return string
     */
    private static function resolve(string $part, string $target): string {
        $path = str_starts_with($target, '/') ? ltrim($target, '/') : dirname($part) . '/' . $target;
        $parts = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                array_pop($parts);
            } else if ($segment !== '.' && $segment !== '') {
                $parts[] = $segment;
            }
        }
        return implode('/', $parts);
    }

    /**
     * An XPath object with the PresentationML and DrawingML prefixes.
     *
     * @param \DOMDocument $document The document.
     * @return \DOMXPath
     */
    private static function xpath(\DOMDocument $document): \DOMXPath {
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('a', self::NS_A);
        $xpath->registerNamespace('p', self::NS_P);
        $xpath->registerNamespace('r', self::NS_R);
        return $xpath;
    }

    /**
     * Makes the bundled PDF library's classes loadable.
     */
    private static function load_pdfparser(): void {
        static $registered = false;
        if ($registered) {
            return;
        }
        $base = __DIR__ . '/../../lib/pdfparser/src/';
        spl_autoload_register(static function (string $class) use ($base): void {
            if (str_starts_with($class, 'Smalot\\PdfParser\\')) {
                $file = $base . str_replace('\\', '/', $class) . '.php';
                if (is_readable($file)) {
                    require_once($file);
                }
            }
        });
        $registered = true;
    }

    /**
     * Trims each line, drops spaces at line ends and keeps at most one empty line in a row.
     *
     * @param string $text The text.
     * @return string
     */
    private static function tidy(string $text): string {
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
        $lines = array_map(static fn(string $line): string => trim(preg_replace('/[ \t]+/u', ' ', $line)), explode("\n", $text));
        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }

    /**
     * Cuts the sections at the character limit.
     *
     * @param array[] $sections The sections.
     * @return array The result of from_file().
     */
    private static function limit(array $sections): array {
        $left = self::get_max_chars();
        $kept = [];
        $truncated = false;
        foreach ($sections as $section) {
            $length = \core_text::strlen($section['text']) + \core_text::strlen($section['notes']);
            if ($length <= $left) {
                $kept[] = $section;
                $left -= $length;
                continue;
            }
            $truncated = true;
            if ($left > 0) {
                $section['text'] = \core_text::substr($section['text'], 0, $left);
                $section['notes'] = \core_text::substr($section['notes'], 0, max(0, $left - \core_text::strlen($section['text'])));
                $kept[] = $section;
            }
            break;
        }
        $chars = array_sum(array_map(
            static fn(array $s): int => \core_text::strlen($s['text']) + \core_text::strlen($s['notes']),
            $kept
        ));
        return ['sections' => $kept, 'reason' => null, 'truncated' => $truncated, 'chars' => $chars];
    }

    /**
     * A result without text.
     *
     * @param string $reason Why nothing could be read.
     * @return array
     */
    private static function failed(string $reason): array {
        return ['sections' => [], 'reason' => $reason, 'truncated' => false, 'chars' => 0];
    }
}
