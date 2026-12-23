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

/**
 * LightYearTech Library repository: browse, search and pick library documents in the Moodle file picker.
 *
 * @package    repository_lightyeartech
 * @copyright  2026 ZIMSOFT STUDIOS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/repository/lib.php');

use repository_lightyeartech\local\api_client;

/**
 * Repository class.
 *
 * @package    repository_lightyeartech
 * @copyright  2026 ZIMSOFT STUDIOS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class repository_lightyeartech extends repository {

    /** Documents per page in the picker. */
    const PER_PAGE = 40;

    /**
     * Settings stored for the repository type.
     *
     * @return string[]
     */
    public static function get_type_option_names() {
        return ['siteurl', 'apikey', 'reviewedonly', 'pluginname'];
    }

    /**
     * Site administration form.
     *
     * @param moodleform $mform
     * @param string $classname
     */
    public static function type_config_form($mform, $classname = 'repository') {
        parent::type_config_form($mform, $classname);
        $mform->addElement('text', 'siteurl', get_string('siteurl', 'repository_lightyeartech'), ['size' => 50]);
        $mform->setType('siteurl', PARAM_URL);
        $mform->setDefault('siteurl', 'https://library.lightyears.tech');
        $mform->addHelpButton('siteurl', 'siteurl', 'repository_lightyeartech');
        $mform->addRule('siteurl', get_string('required'), 'required', null, 'client');

        $mform->addElement('passwordunmask', 'apikey', get_string('apikey', 'repository_lightyeartech'), ['size' => 60]);
        $mform->setType('apikey', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('apikey', 'apikey', 'repository_lightyeartech');
        $mform->addRule('apikey', get_string('required'), 'required', null, 'client');

        $mform->addElement('advcheckbox', 'reviewedonly', get_string('reviewedonly', 'repository_lightyeartech'),
            get_string('reviewedonly_desc', 'repository_lightyeartech'));
        $mform->setDefault('reviewedonly', 0);
    }

    /**
     * Check the address and key work before saving.
     *
     * @param moodleform $mform
     * @param array $data
     * @param array $errors
     * @return array
     */
    public static function type_form_validation($mform, $data, $errors) {
        if (empty($data['siteurl']) || empty($data['apikey'])) {
            return $errors;
        }
        try {
            $client = new api_client($data['siteurl'], $data['apikey']);
            $info = $client->get('');
            if (empty($info['key']['can_download'])) {
                $errors['apikey'] = get_string('keycannotdownload', 'repository_lightyeartech');
            }
        } catch (moodle_exception $e) {
            $errors['apikey'] = $e->getMessage();
        }
        return $errors;
    }

    /**
     * Nothing to sign in to: the site key is used.
     *
     * @return bool
     */
    public function check_login() {
        return true;
    }

    /**
     * Copy files into Moodle, or link to the document page.
     *
     * @return int
     */
    public function supported_returntypes() {
        return FILE_INTERNAL | FILE_EXTERNAL;
    }

    /**
     * All file types the library holds.
     *
     * @return string
     */
    public function supported_filetypes() {
        return '*';
    }

    /**
     * Not part of the global search across repositories.
     *
     * @return bool
     */
    public function global_search() {
        return false;
    }

    /**
     * No personal data is stored.
     *
     * @return bool
     */
    public function contains_private_data() {
        return false;
    }

    /**
     * Folder and document listing.
     *
     * @param string $path Encoded location in the library
     * @param int|string $page
     * @return array
     */
    public function get_listing($path = '', $page = '') {
        $page = max(1, (int)$page);
        $crumbs = [['name' => get_string('pluginname', 'repository_lightyeartech'), 'path' => '']];
        $list = [];
        $pages = 1;
        try {
            $client = $this->client();
            if ($path === '' || $path === '/') {
                $tax = $client->get('/taxonomy')['data'];
                $list[] = $this->folder(get_string('recent', 'repository_lightyeartech'), 'recent');
                $collections = $client->get('/collections')['data'];
                if ($collections) {
                    $list[] = $this->folder(get_string('collections', 'repository_lightyeartech'), 'collections');
                }
                foreach ($tax['boards'] as $board) {
                    if (!empty($board['resource_count'])) {
                        $list[] = $this->folder($board['name'], 'board:' . $board['slug']);
                    }
                }
            } else if ($path === 'recent') {
                $crumbs[] = ['name' => get_string('recent', 'repository_lightyeartech'), 'path' => 'recent'];
                [$list, $pages] = $this->documents($client, ['sort' => 'recent'], $page);
            } else if ($path === 'collections') {
                $crumbs[] = ['name' => get_string('collections', 'repository_lightyeartech'), 'path' => 'collections'];
                foreach ($client->get('/collections')['data'] as $c) {
                    $list[] = $this->folder($c['name'] . ' (' . (int)$c['resource_count'] . ')', 'collection:' . $c['slug']);
                }
            } else if (strpos($path, 'collection:') === 0) {
                $slug = substr($path, 11);
                $crumbs[] = ['name' => get_string('collections', 'repository_lightyeartech'), 'path' => 'collections'];
                $crumbs[] = ['name' => $slug, 'path' => $path];
                [$list, $pages] = $this->documents($client, ['collection' => $slug, 'sort' => 'title'], $page);
            } else if (strpos($path, 'board:') === 0) {
                $slug = substr($path, 6);
                foreach ($client->get('/taxonomy')['data']['boards'] as $board) {
                    if ($board['slug'] === $slug) {
                        $crumbs[] = ['name' => $board['short_name'] ?: $board['name'], 'path' => $path];
                        foreach ($board['levels'] as $level) {
                            if (!empty($level['resource_count'])) {
                                $list[] = $this->folder($level['name'] . ' (' . (int)$level['resource_count'] . ')',
                                    'level:' . $slug . '/' . $level['slug']);
                            }
                        }
                    }
                }
            } else if (strpos($path, 'level:') === 0) {
                [$board, $level] = array_pad(explode('/', substr($path, 6), 2), 2, '');
                $crumbs[] = ['name' => $board, 'path' => 'board:' . $board];
                $crumbs[] = ['name' => $level, 'path' => $path];
                [$list, $pages] = $this->documents($client, ['board' => $board, 'level' => $level, 'sort' => 'title'], $page);
            }
        } catch (moodle_exception $e) {
            throw $e;
        }

        return [
            'list' => $list,
            'path' => $crumbs,
            'page' => $page,
            'pages' => $pages,
            'dynload' => true,
            'nologin' => true,
            'norefresh' => false,
            'manage' => $this->siteurl(),
        ];
    }

    /**
     * Search the library.
     *
     * @param string $text
     * @param int $page
     * @return array
     */
    public function search($text, $page = 0) {
        $page = max(1, (int)$page);
        try {
            [$list, $pages] = $this->documents($this->client(), ['q' => $text, 'sort' => 'relevance'], $page);
        } catch (moodle_exception $e) {
            throw $e;
        }
        return [
            'list' => $list,
            'page' => $page,
            'pages' => $pages,
            'dynload' => true,
            'nologin' => true,
            'issearchresult' => true,
        ];
    }

    /**
     * Copy a document into Moodle.
     *
     * @param string $source
     * @param string $filename
     * @return array
     */
    public function get_file($source, $filename = '') {
        $ref = $this->decode_source($source);
        $path = $this->prepare_file($filename);
        $this->client()->download($ref['id'], $path);
        return ['path' => $path, 'url' => $ref['page'] ?? ''];
    }

    /**
     * Link used when a teacher chooses "link to the file": the public document page.
     *
     * @param string $source
     * @return string
     */
    public function get_link($source) {
        $ref = $this->decode_source($source);
        return !empty($ref['page']) ? $ref['page'] : $this->siteurl() . '/api/v1/resources/' . rawurlencode($ref['id']);
    }

    /**
     * Shown in "File details".
     *
     * @param string $source
     * @return string
     */
    public function get_file_source_info($source) {
        $ref = $this->decode_source($source);
        return get_string('pluginname', 'repository_lightyeartech') . ': ' . ($ref['title'] ?? $ref['id']);
    }

    /**
     * Documents for a filter, as picker entries.
     *
     * @param api_client $client
     * @param array $filters
     * @param int $page
     * @return array [entries, total pages]
     */
    private function documents(api_client $client, array $filters, int $page): array {
        $filters['page'] = $page;
        $filters['per_page'] = self::PER_PAGE;
        if (get_config('lightyeartech', 'reviewedonly')) {
            $filters['review'] = 'reviewed';
        }
        $result = $client->get('/resources', $filters);
        $entries = [];
        foreach ($result['data'] as $doc) {
            $entries[] = $this->file_entry($doc);
        }
        return [$entries, (int)($result['meta']['total_pages'] ?? 1)];
    }

    /**
     * One document as a picker entry.
     *
     * @param array $doc
     * @return array
     */
    private function file_entry(array $doc): array {
        global $OUTPUT;
        $ext = $doc['file']['extension'] ?? '';
        $title = clean_filename($doc['title']) . ($ext !== '' ? '.' . $ext : '');
        $descr = array_filter([
            $doc['board']['short_name'] ?? null,
            $doc['level']['name'] ?? null,
            $doc['subject']['name'] ?? null,
            $doc['type']['name'] ?? null,
            $doc['review']['label'] ?? null,
        ]);
        $icon = $OUTPUT->image_url(file_extension_icon($title))->out(false);
        $entry = [
            'title' => $title,
            'shorttitle' => $doc['title'],
            'source' => $this->encode_source($doc),
            'size' => (int)($doc['file']['size'] ?? 0),
            'datemodified' => !empty($doc['updated_at']) ? strtotime($doc['updated_at']) : null,
            'datecreated' => !empty($doc['published_at']) ? strtotime($doc['published_at']) : null,
            'author' => $doc['author'] ?? '',
            'license' => 'allrightsreserved',
            'url' => $doc['links']['page'] ?? '',
            'icon' => $icon,
            'thumbnail' => $doc['links']['thumbnail'] ?: $icon,
            'thumbnail_title' => implode(' · ', $descr),
        ];
        if (!empty($doc['links']['thumbnail'])) {
            $entry['thumbnail_width'] = 90;
            $entry['thumbnail_height'] = 120;
        }
        return $entry;
    }

    /**
     * A folder entry.
     *
     * @param string $title
     * @param string $path
     * @return array
     */
    private function folder(string $title, string $path): array {
        global $OUTPUT;
        return [
            'title' => $title,
            'path' => $path,
            'children' => [],
            'thumbnail' => $OUTPUT->image_url(file_folder_icon())->out(false),
        ];
    }

    /**
     * Pack what get_file and get_link need into the source string.
     *
     * @param array $doc
     * @return string
     */
    private function encode_source(array $doc): string {
        return base64_encode(json_encode([
            'id' => $doc['id'],
            'page' => $doc['links']['page'] ?? '',
            'title' => $doc['title'],
        ]));
    }

    /**
     * Unpack a source string.
     *
     * @param string $source
     * @return array
     * @throws moodle_exception
     */
    private function decode_source($source): array {
        $ref = json_decode((string)base64_decode((string)$source, true), true);
        if (!is_array($ref) || empty($ref['id']) || !preg_match('/^[a-f0-9-]{36}$/i', $ref['id'])) {
            throw new moodle_exception('errorsource', 'repository_lightyeartech');
        }
        return $ref;
    }

    /**
     * API client from the site settings.
     *
     * @return api_client
     * @throws moodle_exception
     */
    private function client(): api_client {
        $key = (string)get_config('lightyeartech', 'apikey');
        if ($key === '' || $this->siteurl() === '') {
            throw new moodle_exception('errornotconfigured', 'repository_lightyeartech');
        }
        return new api_client($this->siteurl(), $key);
    }

    /**
     * Library address from the site settings.
     *
     * @return string
     */
    private function siteurl(): string {
        return rtrim((string)get_config('lightyeartech', 'siteurl'), '/');
    }
}
