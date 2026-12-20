<?php
defined('MOODLE_INTERNAL') || die();

/** Page behind each portal role. "student" is an alias of "learn". */
function ly_portal_pages(): array {
    return ['teacher' => 'hub', 'family' => 'family', 'learn' => 'student', 'student' => 'student',
        'academy' => 'academy', 'director' => 'director'];
}

/** Base domain for the public portal subdomains, e.g. lightyears.tech. */
function ly_portal_domain(): string {
    $domain = strtolower(trim((string)get_config('local_lightyears', 'portaldomain')));
    return preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/D', $domain) ? $domain : 'lightyears.tech';
}

/** Keep sign-in, deep links and permissions on the canonical Moodle origin. */
function ly_portal_url(string $role): moodle_url {
    if ($role === 'library') {
        $library = trim((string)get_config('local_lightyears', 'libraryurl'));
        return new moodle_url(preg_match('#^https://[^\s]+$#', $library) ? $library : 'https://library.' . ly_portal_domain() . '/library');
    }
    $pages = ly_portal_pages();
    if (!isset($pages[$role])) {
        throw new coding_exception('Unknown LightYears portal');
    }
    if (get_config('local_lightyears', 'portalaliases')) {
        return new moodle_url('https://' . $role . '.' . ly_portal_domain() . '/');
    }
    return new moodle_url('/local/lightyears/' . $pages[$role] . '.php');
}

/** Descriptions shown on portal choices. */
function ly_portal_catalogue(): array {
    return [
        'learn' => ['Student', 'Your subjects, next tasks, writing practice and term results.', 'fa-graduation-cap'],
        'teacher' => ['Teacher', 'Your classes, work to mark, marking guides and term marks.', 'fa-chalkboard-user'],
        'family' => ['Family', 'Your child’s progress, released term reports and fee balances.', 'fa-people-roof'],
        'academy' => ['Teacher academy', 'Your development portfolio, coach feedback and next stage.', 'fa-award'],
        'director' => ['Director', 'Compare recorded results across schools, forms and subjects.', 'fa-chart-column'],
        'library' => ['Library', 'Worksheets, study guides and past papers.', 'fa-book-open'],
    ];
}

/**
 * Homepage, school directory and start page share these destinations.
 * Rendered as links (not GET forms) so they keep the query string, open in new tabs and read as links.
 *
 * @param array|null $roles result of ly_user_roles(); null shows the public set.
 */
function ly_portal_buttons(?array $roles = null): array {
    $buttons = [];
    foreach (ly_portal_catalogue() as $role => [$label, $description, $icon]) {
        if ($roles === null) {
            if (in_array($role, ['academy', 'director'], true)) {
                continue;
            }
        } else if ($role !== 'library' && empty($roles[$role])) {
            continue;
        }
        $buttons[] = ['label' => $label, 'description' => $description, 'role' => $role, 'icon' => $icon,
            'mine' => $roles !== null && !empty($roles[$role]),
            'destination' => ly_portal_url($role)->out(false)];
    }
    return $buttons;
}
