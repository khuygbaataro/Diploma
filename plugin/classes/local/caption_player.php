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

use core\hook\output\before_footer_html_generation;
use core\output\html_writer;

/**
 * Shows captions under lecture videos: the line being spoken in large letters, and the whole text.
 *
 * On the page of a File activity the captions are added under Moodle's own player. A Folder activity
 * gets links to watch its videos with captions on a page of the plugin.
 *
 * @package    local_darimaa
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class caption_player {
    /** @var string[] The activity pages that get captions. */
    private const PAGETYPES = ['mod-resource-view', 'mod-folder-view'];

    /**
     * Adds the captions to the page of a File or Folder activity, for a student who needs them.
     *
     * @param before_footer_html_generation $hook The hook.
     */
    public static function before_footer(before_footer_html_generation $hook): void {
        global $PAGE, $USER;

        if (during_initial_install() || !isloggedin() || isguestuser()) {
            return;
        }
        if (!in_array($PAGE->pagetype, self::PAGETYPES, true) || !$PAGE->cm) {
            return;
        }
        if (!caption_access::needs_captions((int) $USER->id)) {
            return;
        }
        $published = caption_jobs::get_published($PAGE->cm);
        if (!$published) {
            return;
        }

        $items = [];
        $links = [];
        foreach ($published as $id => $row) {
            $file = $row['file'];
            $items[] = self::item($id, $row['caption'], [
                'match' => '/' . $file->get_contextid() . '/' . $file->get_component() . '/content/',
                'filename' => $file->get_filename(),
            ]);
            $links[] = html_writer::link(
                new \core\url('/local/darimaa/watch.php', ['id' => $id]),
                s($row['caption']->filename)
            );
        }
        self::require_js($items);

        $heading = html_writer::tag('strong', get_string('captions_watch_links', 'local_darimaa'));
        $hook->add_html(html_writer::div(
            $heading . html_writer::alist($links, ['class' => 'mb-0']),
            'local-darimaa-caption-links border rounded p-3 my-3'
        ));
    }

    /**
     * Writes a player for a video with captions under it.
     *
     * @param \stored_file $file The video.
     * @param \stdClass $caption The captions record.
     * @param array[]|null $cues The captions to show, or null for the saved ones.
     * @return string HTML.
     */
    public static function render(\stored_file $file, \stdClass $caption, ?array $cues = null): string {
        $elementid = 'local-darimaa-video-' . $caption->id;
        $url = \core\url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            0,
            $file->get_filepath(),
            $file->get_filename()
        );
        $tag = str_starts_with((string) $file->get_mimetype(), 'audio/') ? 'audio' : 'video';
        $player = html_writer::tag($tag, '', [
            'id' => $elementid,
            'src' => $url->out(false),
            'controls' => 'controls',
            'preload' => 'metadata',
            'class' => 'mw-100',
            'style' => $tag === 'video' ? 'width: 100%; max-height: 70vh; background: #000;' : 'width: 100%;',
        ]);
        self::require_js([self::item((int) $caption->id, $caption, ['element' => $elementid], $cues)]);
        return html_writer::div($player, 'local-darimaa-player');
    }

    /**
     * Builds what the script needs for one video.
     *
     * @param int $id The captions id.
     * @param \stdClass $caption The captions record.
     * @param array $find How the script finds the video: element (an id), or match and filename (part of its address).
     * @param array[]|null $cues The captions to show, or null for the saved ones.
     * @return array
     */
    private static function item(int $id, \stdClass $caption, array $find, ?array $cues = null): array {
        return $find + [
            'id' => $id,
            'language' => $caption->language,
            'cues' => $cues ?? caption_jobs::get_cues($caption),
        ];
    }

    /**
     * Loads the script and gives it the videos.
     *
     * @param array[] $items The videos, from item().
     */
    private static function require_js(array $items): void {
        global $PAGE;

        $strings = [];
        foreach (['captions_now', 'captions_fulltext', 'captions_hidetext', 'captions_waiting', 'captions_jump'] as $key) {
            $strings[$key] = get_string($key, 'local_darimaa');
        }
        $PAGE->requires->js(new \core\url('/local/darimaa/js/captions.js'));
        $PAGE->requires->js_init_code(
            'window.localDarimaaCaptions && window.localDarimaaCaptions.init(' .
                json_encode(['items' => $items, 'strings' => $strings], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) .
                ');',
            true
        );
    }
}
