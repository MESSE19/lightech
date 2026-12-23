<?php
// Part of the LightYears school portal.
// Bridge to LightYears Course Studio (a separate service). Moodle signs short-lived tokens with a shared secret.
defined('MOODLE_INTERNAL') || die();

/** Studio base address without a trailing slash, or '' when not configured. */
function ly_studio_url(): string {
    $url = rtrim(trim((string)get_config('local_lightyears', 'studiourl')), '/');
    return preg_match('#^https://[a-z0-9.-]+(:\d+)?$#i', $url) ? $url : '';
}

function ly_studio_secret(): string {
    $secret = (string)get_config('local_lightyears', 'studiosecret');
    return strlen($secret) >= 32 ? $secret : '';
}

function ly_studio_ready(): bool {
    return ly_studio_url() !== '' && ly_studio_secret() !== '';
}

function ly_b64url(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/** Studio role for a person, by default the current user. Moodle decides; the studio follows. */
function ly_studio_role(?stdClass $user = null): string {
    global $USER;
    $user = $user ?? $USER;
    if (is_siteadmin($user)) {
        return 'admin';
    }
    foreach (enrol_get_all_users_courses($user->id, true, 'id', 'id ASC') as $course) {
        if (has_capability('moodle/course:manageactivities', context_course::instance($course->id), $user)) {
            return 'instructor';
        }
    }
    return 'learner';
}

/** A one-use sign-in link for the current user, valid for 60 seconds. */
function ly_studio_signin_url(string $next = '/', ?string $enrol = null, ?string $role = null, int $moodlecourse = 0): string {
    global $USER;
    $claims = [
        'v' => 1,
        'uid' => (int)$USER->id,
        'name' => core_text::substr(fullname($USER), 0, 250),
        'email' => (string)$USER->email,
        'role' => $role ?? ly_studio_role(),
        'exp' => time() + 60,
        'nonce' => ly_b64url(random_bytes(24)),
        'next' => $next,
    ];
    if ($enrol !== null) {
        $claims['enrol'] = $enrol;
    }
    if ($moodlecourse > 0) {
        $claims['course'] = $moodlecourse; // New studio courses are added to this Moodle course when published.
    }
    $body = ly_b64url(json_encode($claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $mac = ly_b64url(hash_hmac('sha256', $body, ly_studio_secret(), true));
    return ly_studio_url() . '/sso?token=' . rawurlencode($body . '.' . $mac);
}

/**
 * Signed server-to-server GET to the studio's integration API.
 *
 * @return array decoded JSON
 */
function ly_studio_get(string $path): array {
    global $CFG;
    require_once($CFG->libdir . '/filelib.php');
    $full = '/api/integration' . $path;
    $stamp = time();
    $mac = ly_b64url(hash_hmac('sha256', $stamp . '.GET.' . $full, ly_studio_secret(), true));
    $curl = new curl(['ignoresecurity' => true]);
    $curl->setHeader(['X-LY-Timestamp: ' . $stamp, 'X-LY-Signature: ' . $mac, 'Accept: application/json']);
    $body = $curl->get(ly_studio_url() . $full, [], ['CURLOPT_TIMEOUT' => 10, 'CURLOPT_CONNECTTIMEOUT' => 5]);
    $code = (int)($curl->get_info()['http_code'] ?? 0);
    $data = json_decode((string)$body, true);
    if ($code !== 200 || !is_array($data)) {
        throw new moodle_exception('portalmessage', 'local_lightyears', '', 'Course Studio did not respond (' . $code . '). Try again shortly.');
    }
    return $data;
}

/** Launch address stored in the Moodle URL activity. Sign-in happens on click, never in the stored link. */
function ly_studio_launch_url(int $courseid, string $studioid): moodle_url {
    return new moodle_url('/local/lightyears/studio.php', ['courseid' => $courseid, 'launch' => $studioid]);
}

/** Studio launch activities already in a course, keyed by studio course id. */
function ly_studio_linked_activities(stdClass $course): array {
    global $DB;
    $linked = [];
    foreach (get_fast_modinfo($course)->get_instances_of('url') as $cm) {
        if ($cm->deletioninprogress) {
            continue;
        }
        $external = $DB->get_field('url', 'externalurl', ['id' => $cm->instance]);
        if ($external && preg_match('#/local/lightyears/studio\.php\?.*launch=([A-Za-z0-9_-]+)#', $external, $m)) {
            $linked[$m[1]] = $cm;
        }
    }
    return $linked;
}

/** Add a published studio course to a Moodle course as a URL activity. Caller checks permissions. */
function ly_studio_add_activity(stdClass $course, string $studioid, array $item, int $sectionnum = 0): stdClass {
    global $CFG;
    require_once($CFG->dirroot . '/course/lib.php');
    require_once($CFG->dirroot . '/course/modlib.php');
    require_once($CFG->libdir . '/resourcelib.php');
    [, , , , $data] = prepare_new_moduleinfo_data($course, 'url', $sectionnum);
    $data->name = core_text::substr(clean_param($item['title'] ?? 'Course Studio lessons', PARAM_TEXT), 0, 250);
    $summary = trim(clean_param($item['summary'] ?? '', PARAM_TEXT));
    $data->introeditor = ['text' => html_writer::tag('p', s($summary !== '' ? $summary : 'Interactive lessons in LightYears Course Studio.')),
        'format' => FORMAT_HTML, 'itemid' => 0];
    $data->showdescription = 1;
    $data->externalurl = ly_studio_launch_url($course->id, $studioid)->out(false);
    $data->display = RESOURCELIB_DISPLAY_OPEN;
    $data->printintro = 1;
    $data->visible = 1;
    return add_moduleinfo($data, $course);
}

/**
 * The Moodle course for a studio course that was not started from one. It is made once, hidden from learners,
 * with the author as its teacher, who makes it visible after checking it.
 */
function ly_studio_home(string $studioid, string $title, stdClass $owner): ?stdClass {
    global $CFG, $DB;
    if (ly_studio_role($owner) === 'learner') {
        return null;
    }
    $idnumber = 'lystudio_' . $studioid;
    $course = $DB->get_record('course', ['idnumber' => $idnumber]);
    if (!$course) {
        require_once($CFG->dirroot . '/course/lib.php');
        $title = trim(clean_param($title, PARAM_TEXT)) ?: 'Course Studio course';
        $course = create_course((object)['fullname' => core_text::substr($title, 0, 250),
            'shortname' => core_text::substr($title, 0, 60) . ' ' . substr(sha1($studioid), 0, 6), 'idnumber' => $idnumber,
            'category' => core_course_category::get_default()->id, 'visible' => 0, 'numsections' => 0]);
    }
    if (!is_siteadmin($owner) && !is_enrolled(context_course::instance($course->id), $owner)) {
        require_once($CFG->libdir . '/enrollib.php');
        enrol_try_internal_enrol($course->id, $owner->id, $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST));
    }
    return $course;
}

/**
 * Add every newly published studio course to its Moodle course.
 * Runs from the scheduled task and (throttled) when teachers open their workspace.
 *
 * @return int activities added
 */
function ly_studio_sync(bool $throttle = false): int {
    global $DB;
    if (!ly_studio_ready()) {
        return 0;
    }
    if ($throttle) {
        $last = (int)get_config('local_lightyears', 'studiosynced');
        if ($last > time() - 60) {
            return 0;
        }
    }
    set_config('studiosynced', time(), 'local_lightyears');
    $done = array_flip(array_filter(explode(',', (string)get_config('local_lightyears', 'studiosyncdone'))));
    $added = 0;
    require_once(__DIR__ . '/studiobuild.php');
    $built = [];
    foreach (ly_studio_builds() as $list) {
        $built += $list;
    }
    foreach (ly_studio_get('/linked') as $item) {
        $studioid = (string)($item['id'] ?? '');
        $courseid = (int)($item['moodlecourse'] ?? 0);
        $owner = (int)($item['ownermoodleuid'] ?? 0);
        $mark = $courseid . ':' . $studioid;
        if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/', $studioid) || !$owner || isset($done[$mark])
                || (!$courseid && isset($built[$studioid]))) {
            // Already built here: the rebuild loop below keeps it current.
            continue;
        }
        $user = $DB->get_record('user', ['id' => $owner, 'deleted' => 0, 'suspended' => 0]);
        $course = $courseid ? $DB->get_record('course', ['id' => $courseid])
            : ($user ? ly_studio_home($studioid, (string)($item['title'] ?? ''), $user) : null);
        if (!$course || !$user) {
            continue;
        }
        // Only add it where the author may still add activities.
        $context = context_course::instance($course->id);
        if (!has_capability('moodle/course:manageactivities', $context, $user) || !has_capability('mod/url:addinstance', $context, $user)) {
            continue;
        }
        // Native Moodle sections, pages, quizzes and assignments (updated on later sync runs).
        [$made] = ly_studio_build($course, $studioid);
        $added += $made;
        $done[$mark] = true;
    }
    set_config('studiosyncdone', implode(',', array_slice(array_keys($done), -2000)), 'local_lightyears');
    // Republished courses: refresh everything built before, including courses added by hand.
    require_once(__DIR__ . '/studiobuild.php');
    foreach (ly_studio_builds() as $courseid => $studioids) {
        $course = $DB->get_record('course', ['id' => $courseid]);
        foreach ($course ? array_keys($studioids) : [] as $studioid) {
            try {
                ly_studio_build($course, (string)$studioid);
            } catch (Throwable $e) {
                debugging('Course Studio rebuild ' . $studioid . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
    }
    ly_studio_sync_grades();
    return $added;
}

/**
 * Copy Course Studio marks into the Moodle gradebook: one column per studio course, in every
 * Moodle course that has an activity for it, for learners enrolled there. Marks are percentages.
 */
function ly_studio_sync_grades(): int {
    global $DB, $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    require_once($CFG->dirroot . '/grade/lib.php');
    // Moodle courses showing each studio course (added automatically or by hand).
    $places = [];
    $like = $DB->sql_like('externalurl', ':pattern');
    foreach ($DB->get_records_select('url', $like, ['pattern' => '%/local/lightyears/studio.php%launch=%'], '', 'id,course,name,externalurl') as $url) {
        if (preg_match('#launch=([A-Za-z0-9_-]+)#', $url->externalurl, $m)) {
            $places[$m[1]][$url->course] = $url->name;
        }
    }
    if (!$places) {
        return 0;
    }
    $written = 0;
    $items = [];
    foreach (ly_studio_get('/grades') as $row) {
        $studioid = (string)($row['course'] ?? '');
        $userid = (int)($row['moodleuid'] ?? 0);
        $percent = (float)($row['percent'] ?? -1);
        if (!isset($places[$studioid]) || !$userid || $percent < 0 || $percent > 100) {
            continue;
        }
        foreach ($places[$studioid] as $courseid => $name) {
            $context = context_course::instance($courseid, IGNORE_MISSING);
            if (!$context || !is_enrolled($context, $userid, '', true)) {
                continue;
            }
            $key = $courseid . ':' . $studioid;
            if (!isset($items[$key])) {
                $idnumber = 'lystudio_' . $studioid;
                $item = grade_item::fetch(['courseid' => $courseid, 'idnumber' => $idnumber]);
                if (!$item) {
                    $item = new grade_item(['courseid' => $courseid, 'itemtype' => 'manual', 'idnumber' => $idnumber,
                        'itemname' => core_text::substr($name . ' (Course Studio)', 0, 250), 'gradetype' => GRADE_TYPE_VALUE,
                        'grademax' => 100, 'grademin' => 0], false);
                    $item->insert('local_lightyears');
                }
                $items[$key] = $item;
            }
            $current = $items[$key]->get_grade($userid, false);
            if (!$current || !$current->id || $current->overridden || (float)$current->finalgrade !== $percent) {
                if ($current && $current->overridden) {
                    continue; // A teacher's override in Moodle wins.
                }
                $items[$key]->update_final_grade($userid, $percent, 'local_lightyears');
                $written++;
            }
        }
    }
    return $written;
}
