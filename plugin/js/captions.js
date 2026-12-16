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

/**
 * Captions under lecture videos: the line being spoken in large letters, and the whole text.
 *
 * The page gives the videos with window.localDarimaaCaptions.init(). A video is found by its element id,
 * or by a part of its address and its file name (for the player of a File activity, which Moodle's
 * media player may build after this script runs).
 *
 * @copyright  2026 Khuygbaatar Ochirkhuyag
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
(function() {
    'use strict';

    var strings = {};

    /**
     * Writes a time in milliseconds as M:SS or H:MM:SS.
     *
     * @param {number} ms The time.
     * @returns {string}
     */
    function formatTime(ms) {
        var total = Math.floor(ms / 1000);
        var hours = Math.floor(total / 3600);
        var minutes = Math.floor(total / 60) % 60;
        var seconds = ('0' + (total % 60)).slice(-2);
        return hours ? hours + ':' + ('0' + minutes).slice(-2) + ':' + seconds : minutes + ':' + seconds;
    }

    /**
     * Finds the caption shown at a time, by binary search.
     *
     * @param {Array} cues The captions, sorted by start.
     * @param {number} ms The time.
     * @returns {number} Its index, or -1.
     */
    function findCue(cues, ms) {
        var low = 0;
        var high = cues.length - 1;
        var found = -1;
        while (low <= high) {
            var middle = (low + high) >> 1;
            if (cues[middle].s <= ms) {
                found = middle;
                low = middle + 1;
            } else {
                high = middle - 1;
            }
        }
        return found >= 0 && ms < cues[found].e ? found : -1;
    }

    /**
     * Whether a media element plays the given file.
     *
     * @param {HTMLMediaElement} media The element.
     * @param {Object} item The video.
     * @returns {boolean}
     */
    function plays(media, item) {
        var sources = [media.currentSrc, media.getAttribute('src')];
        media.querySelectorAll('source').forEach(function(source) {
            sources.push(source.getAttribute('src'));
        });
        return sources.some(function(src) {
            if (!src) {
                return false;
            }
            var path = src.split('?')[0];
            try {
                path = decodeURIComponent(path);
            } catch (e) {
                // Keep the address as it is.
            }
            return path.indexOf(item.match) !== -1 && path.slice(-(item.filename.length + 1)) === '/' + item.filename;
        });
    }

    /**
     * Adds the captions under a media element.
     *
     * @param {HTMLMediaElement} media The element.
     * @param {Object} item The video.
     */
    function attach(media, item) {
        if (media.dataset.localDarimaaCaptions) {
            return;
        }
        media.dataset.localDarimaaCaptions = String(item.id);
        var cues = item.cues;

        var panel = document.createElement('div');
        panel.className = 'local-darimaa-captions border rounded p-3 mt-2 mb-3';
        panel.lang = item.language;

        var label = document.createElement('div');
        label.className = 'small text-muted';
        label.textContent = strings.captions_now;

        var line = document.createElement('div');
        line.className = 'local-darimaa-captions-line';
        line.setAttribute('aria-live', 'polite');
        line.style.fontSize = '1.5rem';
        line.style.lineHeight = '1.4';
        line.style.minHeight = '4.2em';
        line.style.whiteSpace = 'pre-line';
        line.textContent = strings.captions_waiting;

        var toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'btn btn-secondary btn-sm mt-2';
        toggle.textContent = strings.captions_fulltext;
        toggle.setAttribute('aria-expanded', 'false');

        var list = document.createElement('ol');
        list.className = 'list-unstyled mt-2 mb-0';
        list.hidden = true;
        list.style.maxHeight = '50vh';
        list.style.overflowY = 'auto';
        var rows = cues.map(function(cue) {
            var row = document.createElement('li');
            var time = document.createElement('button');
            time.type = 'button';
            time.className = 'btn btn-link btn-sm p-0 mr-2 me-2 align-baseline';
            time.textContent = formatTime(cue.s);
            time.title = strings.captions_jump;
            time.addEventListener('click', function() {
                var current = document.querySelector('[data-local-darimaa-captions="' + item.id + '"]') || media;
                current.currentTime = cue.s / 1000;
                current.play();
            });
            var text = document.createElement('span');
            text.textContent = cue.t;
            row.appendChild(time);
            row.appendChild(text);
            list.appendChild(row);
            return row;
        });

        toggle.addEventListener('click', function() {
            list.hidden = !list.hidden;
            toggle.setAttribute('aria-expanded', String(!list.hidden));
            toggle.textContent = list.hidden ? strings.captions_fulltext : strings.captions_hidetext;
        });

        panel.appendChild(label);
        panel.appendChild(line);
        panel.appendChild(toggle);
        panel.appendChild(list);

        // Moodle's media player wraps the element; the panel goes under the whole player.
        var anchor = media.closest('.mediaplugin') || media.closest('.video-js') || media;
        anchor.parentNode.insertBefore(panel, anchor.nextSibling);

        var shown = -2;
        var update = function(event) {
            // The media player may put a copy of the element in its place: follow the one that plays.
            if (!event.target.dataset || event.target.dataset.localDarimaaCaptions !== String(item.id)) {
                return;
            }
            media = event.target;
            var index = findCue(cues, media.currentTime * 1000);
            if (index === shown) {
                return;
            }
            if (rows[shown]) {
                rows[shown].classList.remove('font-weight-bold', 'fw-bold');
            }
            shown = index;
            line.textContent = index >= 0 ? cues[index].t : '';
            if (rows[index]) {
                rows[index].classList.add('font-weight-bold', 'fw-bold');
                if (!list.hidden) {
                    list.scrollTop = rows[index].offsetTop - list.offsetTop - list.clientHeight / 3;
                }
            }
        };
        // Media events do not bubble, but they can be caught on the way down.
        document.addEventListener('timeupdate', update, true);
        document.addEventListener('seeked', update, true);
    }

    /**
     * Looks for the videos that are on the page now.
     *
     * @param {Array} items The videos not found yet.
     * @returns {Array} The videos still not found.
     */
    function findAll(items) {
        return items.filter(function(item) {
            if (item.element) {
                var element = document.getElementById(item.element);
                if (element) {
                    attach(element, item);
                    return false;
                }
                return true;
            }
            var found = false;
            document.querySelectorAll('video, audio').forEach(function(media) {
                if (plays(media, item)) {
                    attach(media, item);
                    found = true;
                }
            });
            return !found;
        });
    }

    window.localDarimaaCaptions = {
        /**
         * Starts the captions.
         *
         * @param {Object} data The videos (items) and the strings.
         */
        init: function(data) {
            strings = data.strings;
            var waiting = findAll(data.items);
            if (!waiting.length) {
                return;
            }
            // The media player may build the video later: look again for a while.
            var observer = new MutationObserver(function() {
                waiting = findAll(waiting);
                if (!waiting.length) {
                    observer.disconnect();
                }
            });
            observer.observe(document.body, {childList: true, subtree: true});
            setTimeout(function() {
                observer.disconnect();
            }, 30000);
        }
    };
})();
