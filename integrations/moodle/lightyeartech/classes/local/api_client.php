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

namespace repository_lightyeartech\local;

/**
 * Talks to the LightYearTech Library API.
 *
 * @package    repository_lightyeartech
 * @copyright  2026 ZIMSOFT STUDIOS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api_client {

    /** @var string */
    private $base;

    /** @var string */
    private $key;

    /**
     * Constructor.
     *
     * @param string $siteurl Library address, e.g. https://library.lightyears.tech
     * @param string $key API key issued by the library
     */
    public function __construct(string $siteurl, string $key) {
        $this->base = rtrim(trim($siteurl), '/') . '/api/v1';
        $this->key = trim($key);
    }

    /**
     * GET a JSON endpoint.
     *
     * @param string $path Path under /api/v1
     * @param array $params Query parameters
     * @return array Decoded response
     * @throws \moodle_exception
     */
    public function get(string $path, array $params = []): array {
        $curl = $this->curl();
        $url = $this->base . $path;
        $params = array_filter($params, static function($v) {
            return $v !== null && $v !== '';
        });
        if ($params) {
            $url .= '?' . http_build_query($params, '', '&');
        }
        $body = $curl->get($url);
        $info = $curl->get_info();
        $status = (int)($info['http_code'] ?? 0);
        $data = json_decode((string)$body, true);
        if ($curl->get_errno() || $status === 0) {
            throw new \moodle_exception('errorconnect', 'repository_lightyeartech', '', $curl->error);
        }
        if ($status >= 400 || !is_array($data)) {
            $message = is_array($data) && isset($data['error']['message']) ? $data['error']['message'] : 'HTTP ' . $status;
            throw new \moodle_exception('errorapi', 'repository_lightyeartech', '', $message);
        }
        return $data;
    }

    /**
     * Download a document into a local file.
     *
     * @param string $id Document id
     * @param string $filepath Where to write it
     * @return int Bytes written
     * @throws \moodle_exception
     */
    public function download(string $id, string $filepath): int {
        $curl = $this->curl();
        $result = $curl->download_one($this->base . '/resources/' . rawurlencode($id) . '/download', null,
            ['filepath' => $filepath, 'timeout' => 600]);
        if ($result !== true && !file_exists($filepath)) {
            throw new \moodle_exception('errordownload', 'repository_lightyeartech', '', (string)$result);
        }
        $status = (int)($curl->get_info()['http_code'] ?? 0);
        if ($curl->get_errno() || $status !== 200) {
            $detail = json_decode((string)@file_get_contents($filepath, false, null, 0, 2000), true);
            @unlink($filepath);
            $message = is_array($detail) && isset($detail['error']['message']) ? $detail['error']['message'] : 'HTTP ' . $status;
            throw new \moodle_exception('errordownload', 'repository_lightyeartech', '', $message);
        }
        return (int)filesize($filepath);
    }

    /**
     * A curl object with the key attached.
     *
     * @return \curl
     */
    private function curl(): \curl {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl(['ignoresecurity' => false]);
        $curl->setHeader([
            'Authorization: Bearer ' . $this->key,
            'Accept: application/json',
        ]);
        $curl->setopt(['CURLOPT_CONNECTTIMEOUT' => 15, 'CURLOPT_TIMEOUT' => 60]);
        return $curl;
    }
}
