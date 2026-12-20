<?php
// Part of the LightYears school portal.
// Shared, accessible building blocks for the portal pages (start, teacher, student, family, director, academy).
defined('MOODLE_INTERNAL') || die();

/**
 * Page banner. The Moodle page heading stays the single <h1>; the banner uses <h2>.
 *
 * @param string $eyebrow short context label, e.g. "Teacher workspace"
 * @param string $title banner heading
 * @param string $lead one-sentence explanation
 * @param array $actions list of [label, moodle_url|string, primary(bool)]
 */
function ly_ui_banner(string $eyebrow, string $title, string $lead = '', array $actions = []): string {
    $id = 'ly-banner-' . substr(md5($title), 0, 6);
    $html = html_writer::start_tag('section', ['class' => 'ly-banner', 'aria-labelledby' => $id]);
    $html .= html_writer::start_div('ly-banner-text');
    $html .= html_writer::tag('p', s($eyebrow), ['class' => 'ly-eyebrow']);
    $html .= html_writer::tag('h2', s($title), ['id' => $id]);
    if ($lead !== '') {
        $html .= html_writer::tag('p', s($lead), ['class' => 'ly-lead']);
    }
    $html .= html_writer::end_div();
    if ($actions) {
        $html .= html_writer::start_div('ly-banner-actions');
        foreach ($actions as [$label, $target, $primary]) {
            $html .= html_writer::link($target, s($label), ['class' => $primary ? 'ly-btn ly-btn-gold' : 'ly-btn ly-btn-ghost']);
        }
        $html .= html_writer::end_div();
    }
    return $html . html_writer::end_tag('section');
}

/**
 * A row of key figures. Each stat: [value, label, optional hint].
 */
function ly_ui_stats(array $stats, string $label = 'Summary'): string {
    $html = html_writer::start_tag('dl', ['class' => 'ly-stats', 'aria-label' => $label]);
    foreach ($stats as $stat) {
        [$value, $name] = $stat;
        $hint = $stat[2] ?? '';
        $html .= html_writer::start_div('ly-stat');
        $html .= html_writer::tag('dt', s($name));
        $html .= html_writer::tag('dd', s((string)$value), ['class' => 'ly-stat-value']);
        if ($hint !== '') {
            $html .= html_writer::tag('dd', s($hint), ['class' => 'ly-stat-hint']);
        }
        $html .= html_writer::end_div();
    }
    return $html . html_writer::end_tag('dl');
}

/** Friendly empty state with an optional next action. */
function ly_ui_empty(string $title, string $text, ?moodle_url $action = null, string $actionlabel = ''): string {
    $html = html_writer::tag('h3', s($title), ['class' => 'ly-empty-title']) . html_writer::tag('p', s($text));
    if ($action && $actionlabel !== '') {
        $html .= html_writer::link($action, s($actionlabel), ['class' => 'ly-btn ly-btn-primary']);
    }
    return html_writer::div($html, 'ly-empty', ['role' => 'status']);
}

/** Small text badge. Tone: ok, warn, info, muted. */
function ly_ui_badge(string $text, string $tone = 'info'): string {
    return html_writer::span(s($text), 'ly-badge-pill ly-tone-' . $tone);
}

/**
 * Accessible progress bar: the numbers are always printed as text, the bar is decorative.
 */
function ly_ui_progress(int $done, int $total, string $label): string {
    $pct = $total > 0 ? (int)round(100 * $done / $total) : 0;
    $text = $total > 0 ? get_string('ly_progress_of', 'local_lightyears', (object)['done' => $done, 'total' => $total, 'pct' => $pct])
        : get_string('ly_progress_none', 'local_lightyears');
    return html_writer::div(
        html_writer::div(s($label), 'ly-progress-label') .
        html_writer::div(html_writer::div('', 'ly-progress-fill', ['style' => 'width:' . $pct . '%']), 'ly-progress-track',
            ['role' => 'progressbar', 'aria-valuemin' => 0, 'aria-valuemax' => 100, 'aria-valuenow' => $pct,
             'aria-label' => $label]) .
        html_writer::div(s($text), 'ly-progress-text'),
        'ly-progress');
}

/** Section heading with an optional short description. */
function ly_ui_section(string $title, string $description = '', string $id = ''): string {
    $id = $id ?: 'ly-s-' . substr(md5($title), 0, 8);
    $html = html_writer::tag('h3', s($title), ['class' => 'ly-section-title', 'id' => $id]);
    if ($description !== '') {
        $html .= html_writer::tag('p', s($description), ['class' => 'ly-section-desc']);
    }
    return $html;
}

/**
 * Accessible data table with caption and column scopes.
 *
 * @param string $caption visible caption (screen readers announce it)
 * @param array $head header labels
 * @param array $rows rows of already-escaped HTML cells
 * @param array $numeric indexes of columns to right-align
 */
function ly_ui_table(string $caption, array $head, array $rows, array $numeric = []): string {
    $html = html_writer::start_div('ly-table-wrap', ['tabindex' => 0, 'role' => 'region', 'aria-label' => $caption]);
    $html .= html_writer::start_tag('table', ['class' => 'ly-table']);
    $html .= html_writer::tag('caption', s($caption));
    $html .= '<thead><tr>';
    foreach ($head as $i => $h) {
        $html .= html_writer::tag('th', s($h), ['scope' => 'col', 'class' => in_array($i, $numeric, true) ? 'ly-num' : '']);
    }
    $html .= '</tr></thead><tbody>';
    foreach ($rows as $row) {
        $html .= '<tr>';
        foreach (array_values($row) as $i => $cell) {
            $html .= $i === 0 ? html_writer::tag('th', $cell, ['scope' => 'row'])
                : html_writer::tag('td', $cell, ['class' => in_array($i, $numeric, true) ? 'ly-num' : '']);
        }
        $html .= '</tr>';
    }
    return $html . '</tbody></table>' . html_writer::end_div();
}

/** Format a money amount stored as a decimal string. */
function ly_ui_money(string $currency, string $amount): string {
    if (!is_numeric($amount)) {
        return $currency . ' ' . $amount;
    }
    return $currency . ' ' . number_format((float)$amount, 2);
}

/**
 * Which portals the signed-in user can actually use. Drives the start page and the navigation.
 *
 * @return array role => bool
 */
function ly_user_roles(): array {
    global $DB, $USER;
    $roles = ['teacher' => false, 'learn' => false, 'family' => false, 'academy' => false, 'director' => false];
    if (!isloggedin() || isguestuser()) {
        return $roles;
    }
    foreach (enrol_get_my_courses('id,visible', 'id ASC') as $course) {
        $ctx = context_course::instance($course->id);
        if (has_capability('moodle/course:manageactivities', $ctx) || has_capability('mod/assign:grade', $ctx)) {
            $roles['teacher'] = true;
        } else if ($course->visible) {
            $roles['learn'] = true;
        }
    }
    $roles['family'] = $DB->record_exists('local_lightyears_invite', ['kind' => 'parent', 'userid' => $USER->id, 'revoked' => 0]);
    $academy = $DB->get_record('course', ['idnumber' => 'LY-STAFF-MARKING-V1'], 'id,visible');
    if ($academy) {
        $actx = context_course::instance($academy->id);
        $roles['academy'] = is_siteadmin() || (is_enrolled($actx, null, '', true)
            && ($academy->visible || has_capability('moodle/course:viewhiddencourses', $actx)));
    }
    $roles['director'] = has_capability('local/lightyears:groupreport', context_system::instance());
    if (is_siteadmin()) {
        $roles['teacher'] = true;
    }
    return $roles;
}
