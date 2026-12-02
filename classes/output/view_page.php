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

namespace mod_interactivebook\output;

use cm_info;
use mod_interactivebook\local\chapters;
use moodle_url;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * The reading page of an interactive book: table of contents, the current chapter and navigation.
 *
 * @package    mod_interactivebook
 * @copyright  2026 miraclechris
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class view_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param cm_info $cm The course module.
     * @param stdClass[] $chapters The chapters this user may see, in reading order, keyed by id.
     * @param stdClass|null $current The chapter being read, or null if there are none.
     * @param bool $editing True when the user can edit and edit mode is on.
     * @param bool $canedit True when the user can edit, even if edit mode is off.
     * @param stdClass[] $items Items of the current chapter in order, each with id, type and
     *     html (already formatted with format_text()).
     */
    public function __construct(
        /** @var cm_info The course module. */
        protected cm_info $cm,
        /** @var stdClass[] The visible chapters keyed by id. */
        protected array $chapters,
        /** @var stdClass|null The current chapter. */
        protected ?stdClass $current,
        /** @var bool Whether edit controls are shown. */
        protected bool $editing,
        /** @var bool Whether the user may edit. */
        protected bool $canedit,
        /** @var stdClass[] Items of the current chapter in order, each with id, type and html. */
        protected array $items = [],
    ) {
    }

    /**
     * Exports the data for templates/view_page.mustache.
     *
     * @param renderer_base $output The renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $context = $this->cm->context;
        $numbers = chapters::get_numbers($this->chapters);
        $ids = array_keys($this->chapters);
        $currentid = $this->current->id ?? 0;

        $toc = [];
        foreach ($this->chapters as $id => $chapter) {
            $item = [
                'id' => $id,
                'number' => $numbers[$id],
                'title' => format_string($chapter->title, true, ['context' => $context]),
                'url' => $this->chapter_url($id)->out(false),
                'current' => $id == $currentid,
                'hidden' => (bool) $chapter->hidden,
                'subchapter' => (bool) $chapter->subchapter,
            ];
            if ($this->editing) {
                $item['actions'] = $this->get_actions($chapter);
                $item['hasactions'] = true;
            }
            $toc[] = $item;
        }

        $data = [
            'cmid' => $this->cm->id,
            'haschapters' => !empty($toc),
            'toc' => $toc,
            'editing' => $this->editing,
            'canedit' => $this->canedit,
            'addurl' => (new moodle_url('/mod/interactivebook/edit.php', ['cmid' => $this->cm->id]))->out(false),
        ];

        if ($this->current) {
            $pos = array_search($currentid, $ids);
            $data['chapter'] = [
                'number' => $numbers[$currentid],
                'title' => format_string($this->current->title, true, ['context' => $context]),
                'hidden' => (bool) $this->current->hidden,
            ];
            if ($pos > 0) {
                $data['previous'] = $this->nav_link($ids[$pos - 1], $numbers);
            }
            if ($pos < count($ids) - 1) {
                $data['next'] = $this->nav_link($ids[$pos + 1], $numbers);
            }

            $data['items'] = [];
            foreach ($this->items as $item) {
                $entry = ['id' => $item->id, 'type' => $item->type, 'html' => $item->html];
                if ($this->editing) {
                    $entry['actions'] = $this->get_item_actions($item);
                    $entry['hasactions'] = true;
                }
                $data['items'][] = $entry;
            }
            $data['hasitems'] = !empty($data['items']);
            $additem = fn(string $type) => (new moodle_url('/mod/interactivebook/item.php', [
                'cmid' => $this->cm->id,
                'chapterid' => $currentid,
                'type' => $type,
            ]))->out(false);
            $data['addtexturl'] = $additem('text');
            $data['addh5purl'] = $additem('h5p');
            $data['addlinkurl'] = $additem('link');
            $data['addquizurl'] = $additem('quiz');
        }

        return $data;
    }

    /**
     * Returns the URL that shows a chapter.
     *
     * @param int $chapterid The chapter id.
     * @return moodle_url
     */
    protected function chapter_url(int $chapterid): moodle_url {
        return new moodle_url('/mod/interactivebook/view.php', ['id' => $this->cm->id, 'chapterid' => $chapterid]);
    }

    /**
     * Returns the data for a previous or next link.
     *
     * @param int $chapterid The chapter to link to.
     * @param string[] $numbers Chapter numbers keyed by id.
     * @return array
     */
    protected function nav_link(int $chapterid, array $numbers): array {
        return [
            'url' => $this->chapter_url($chapterid)->out(false),
            'title' => format_string($this->chapters[$chapterid]->title, true, ['context' => $this->cm->context]),
            'number' => $numbers[$chapterid],
        ];
    }

    /**
     * Returns the edit controls for one chapter.
     *
     * @param stdClass $chapter The chapter.
     * @return array List of controls with url, icon and label.
     */
    protected function get_actions(stdClass $chapter): array {
        // Labels are escaped by the template, so the title must not be escaped twice.
        $title = format_string($chapter->title, true, ['context' => $this->cm->context, 'escape' => false]);
        $action = fn(string $name) => new moodle_url('/mod/interactivebook/action.php', [
            'cmid' => $this->cm->id,
            'id' => $chapter->id,
            'action' => $name,
            'sesskey' => sesskey(),
        ]);

        $actions = [
            [
                'url' => (new moodle_url('/mod/interactivebook/edit.php', [
                    'cmid' => $this->cm->id,
                    'id' => $chapter->id,
                ]))->out(false),
                'icon' => 't/edit',
                'label' => get_string('editchapterx', 'mod_interactivebook', $title),
            ],
            [
                'url' => $action('moveup')->out(false),
                'icon' => 't/up',
                'label' => get_string('movechapterupx', 'mod_interactivebook', $title),
            ],
            [
                'url' => $action('movedown')->out(false),
                'icon' => 't/down',
                'label' => get_string('movechapterdownx', 'mod_interactivebook', $title),
            ],
            [
                'url' => $action($chapter->hidden ? 'show' : 'hide')->out(false),
                'icon' => $chapter->hidden ? 't/show' : 't/hide',
                'label' => get_string($chapter->hidden ? 'showchapterx' : 'hidechapterx', 'mod_interactivebook', $title),
            ],
            [
                // Delete asks for confirmation first, so it carries no sesskey.
                'url' => (new moodle_url('/mod/interactivebook/action.php', [
                    'cmid' => $this->cm->id,
                    'id' => $chapter->id,
                    'action' => 'delete',
                ]))->out(false),
                'icon' => 't/delete',
                'label' => get_string('deletechapterx', 'mod_interactivebook', $title),
            ],
        ];
        return $actions;
    }

    /**
     * Returns the edit controls for one content item.
     *
     * @param stdClass $item The item, with id and type.
     * @return array List of controls with url, icon and label.
     */
    protected function get_item_actions(stdClass $item): array {
        $action = fn(string $name, bool $withsesskey = true) => new moodle_url('/mod/interactivebook/item_action.php', [
            'cmid' => $this->cm->id,
            'id' => $item->id,
            'action' => $name,
        ] + ($withsesskey ? ['sesskey' => sesskey()] : []));

        $actions = [
            [
                'url' => (new moodle_url('/mod/interactivebook/item.php', [
                    'cmid' => $this->cm->id,
                    'chapterid' => $this->current->id,
                    'id' => $item->id,
                ]))->out(false),
                'icon' => 't/edit',
                'label' => get_string('edit' . $item->type, 'mod_interactivebook'),
            ],
            [
                'url' => $action('moveup')->out(false),
                'icon' => 't/up',
                'label' => get_string('moveitemup', 'mod_interactivebook'),
            ],
            [
                'url' => $action('movedown')->out(false),
                'icon' => 't/down',
                'label' => get_string('moveitemdown', 'mod_interactivebook'),
            ],
            [
                // Delete asks for confirmation first, so it carries no sesskey.
                'url' => $action('delete', false)->out(false),
                'icon' => 't/delete',
                'label' => get_string('deleteitem', 'mod_interactivebook'),
            ],
        ];
        if ($item->type === 'quiz') {
            array_splice($actions, 1, 0, [[
                'url' => (new moodle_url('/mod/interactivebook/questions.php', [
                    'cmid' => $this->cm->id,
                    'itemid' => $item->id,
                ]))->out(false),
                'icon' => 'i/questions',
                'label' => get_string('managequestions', 'mod_interactivebook'),
            ]]);
        }
        return $actions;
    }
}
