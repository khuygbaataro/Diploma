PdfParser for local_darimaa
===========================

Source:  https://github.com/smalot/pdfparser
Version: 2.13.1 (released 2026-10-13)
Licence: LGPL-3.0 (LICENSE.txt), compatible with the plugin's GPL-3.0-or-later.

Why this library: pure PHP (no external program), maintained, and reads the text layer of PDF
files, including ToUnicode maps, so Cyrillic text comes out as written.

What is here: the library's src/ folder and LICENSE.txt, unchanged. Nothing else from the
release is needed. The library's composer dependency symfony/polyfill-mbstring is not bundled:
Moodle already requires the mbstring extension. ext-zlib and ext-iconv are also required by
Moodle.

Loading: classes/local/lecture_text.php registers an autoloader for the Smalot\PdfParser
namespace that reads from src/.

To update:
1. Download the release zip from https://github.com/smalot/pdfparser/releases.
2. Replace src/ and LICENSE.txt here with the ones from the release.
3. Update the version in this file and in ../../thirdpartylibs.xml.
4. Run the plugin's PHPUnit tests (tests/local/lecture_text_test.php).
