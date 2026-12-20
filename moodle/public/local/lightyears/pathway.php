<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/pathwaylib.php');
require_once($CFG->libdir . '/formslib.php');
require_once($CFG->dirroot . '/course/lib.php');

class ly_pathway_form extends moodleform {
    public function definition() {
        $form = $this->_form;
        $form->addElement('hidden', 'courseid', $this->_customdata['courseid']);
        $form->setType('courseid', PARAM_INT);
        $form->addElement('select', 'skill', 'Writing skill', $this->_customdata['skills']);
        $form->addElement('select', 'section', 'Course section', $this->_customdata['sections']);
        $form->addElement('select', 'target', 'Class target for this pilot', [2 => '2 out of 4', 3 => '3 out of 4', 4 => '4 out of 4']);
        $form->setDefault('target', 3);
        if ($this->_customdata['competencies']) {
            $form->addElement('select', 'competency', 'Link to a course competency',
                [0 => 'Leave unlinked'] + $this->_customdata['competencies']);
        }
        $form->addElement('text', 'resource', 'Library link for practice (optional)', ['size' => 50, 'maxlength' => 2000]);
        $form->setType('resource', PARAM_RAW_TRIMMED);
        $form->addElement('static', 'resourcehelp', '', 'Paste a public resource or collection link from the LightYears library. Leave this blank to use a search for this skill.');
        $this->add_action_buttons(false, 'Add these three activities');
    }

    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        try {
            ly_pilot_library_url($data['resource'] ?? '', '');
        } catch (InvalidArgumentException $e) {
            $errors['resource'] = $e->getMessage();
        }
        return $errors;
    }
}

$courseid = optional_param('courseid', 0, PARAM_INT);
$course = $courseid ? get_course($courseid) : null;
if ($course && $course->id == SITEID) {
    throw new invalid_parameter_exception('Choose a teaching course.');
}
require_login($course);
$url = new moodle_url('/local/lightyears/pathway.php', $course ? ['courseid' => $course->id] : []);
$PAGE->set_url($url);
$PAGE->set_context($course ? context_course::instance($course->id) : context_system::instance());
$PAGE->set_pagelayout($course ? 'incourse' : 'standard');
$PAGE->set_title('Writing pathways');
$PAGE->set_heading($course ? format_string($course->fullname) : 'Writing pathways');
if (!$course) {
    echo $OUTPUT->header(), $OUTPUT->heading('English composition pilot', 2);
    echo html_writer::tag('p', 'Choose a course to open its writing activities.');
    $courses = enrol_get_my_courses('fullname', 'fullname ASC');
    $links = [];
    foreach ($courses as $c) {
        $context = context_course::instance($c->id);
        if (!$c->visible && !has_capability('moodle/course:viewhiddencourses', $context)) {
            continue;
        }
        $links[] = html_writer::link(new moodle_url($url, ['courseid' => $c->id]), format_string($c->fullname, true, ['context' => $context]));
    }
    echo $links ? html_writer::alist($links) : html_writer::tag('p', 'Your class will appear here when your school enrols you.');
    echo html_writer::link(new moodle_url('https://library.lightyears.tech/library'), 'Browse the LightYears library'), $OUTPUT->footer();
    exit;
}

$context = $PAGE->context;
$canbuild = has_all_capabilities(['moodle/course:manageactivities', 'mod/assign:addinstance', 'mod/page:addinstance'], $context);
$skills = ly_writing_skills();
$available = $activities = [];
$info = get_fast_modinfo($course);
foreach ($skills as $key => $skill) {
    $used = false;
    foreach ($info->get_cms() as $cm) {
        if ($cm->deletioninprogress || !str_starts_with((string)$cm->idnumber, 'LY-ENG-V1-' . $key . '-')) {
            continue;
        }
        $used = true;
        if ($cm->uservisible && $cm->url) {
            $stage = substr($cm->idnumber, strlen('LY-ENG-V1-' . $key . '-'));
            $activities[$key][$stage] = $cm;
        }
    }
    if (!$used) {
        $available[$key] = $skill['title'];
    }
}
$form = null;
$notice = '';
if ($canbuild && $available) {
    $sections = [];
    foreach ($info->get_section_info_all() as $number => $section) {
        if ($section->uservisible && empty($section->component)) {
            $sections[$number] = get_section_name($course, $section);
        }
    }
    if ($sections) {
        $competencies = [];
        if (\core_competency\api::is_enabled() && has_capability('moodle/competency:coursecompetencymanage', $context)) {
            foreach (\core_competency\api::list_course_competencies($course) as $entry) {
                $competency = $entry['competency'];
                $competencies[$competency->get('id')] = $competency->get('shortname') . ' (' . $competency->get('idnumber') . ')';
            }
        }
        $form = new ly_pathway_form($url, ['courseid' => $course->id, 'skills' => $available,
            'sections' => $sections, 'competencies' => $competencies]);
        if ($data = $form->get_data()) {
            require_sesskey();
            if (!isset($available[$data->skill], $sections[$data->section])) {
                throw new invalid_parameter_exception('Reload and choose an available section and skill.');
            }
            try {
                ly_install_pathway($course, $data->skill, (int)$data->target, (int)$data->section,
                    $data->resource, (int)($data->competency ?? 0));
                redirect($url, 'The diagnostic, practice page and reassessment are ready.', null,
                    \core\output\notification::NOTIFY_SUCCESS);
            } catch (DomainException $e) {
                $notice = $e->getMessage();
            }
        }
    }
}

echo $OUTPUT->header(), $OUTPUT->heading('English composition pilot', 2);
if (\core_competency\api::is_enabled() && $DB->record_exists('competency_coursecomp', ['courseid' => $course->id])
        && has_all_capabilities(['moodle/competency:competencygrade', 'moodle/competency:usercompetencyview'], $context)
        && is_readable($CFG->dirroot . '/report/competency/index.php')) {
    echo html_writer::tag('p', 'Compare both pieces before recording proficiency. Add a note explaining the evidence for your decision.');
    echo $OUTPUT->single_button(new moodle_url('/report/competency/index.php', ['id' => $course->id]),
        'Review learner competencies', 'get');
}
if ($notice) {
    echo $OUTPUT->notification(s($notice));
}
if (!$activities) {
    echo html_writer::tag('p', $canbuild ? 'Choose a skill below to start this class’s pilot.' : 'Your teacher has not opened a writing activity here yet.');
}
foreach ($activities as $key => $modules) {
    echo $OUTPUT->heading(s($skills[$key]['title']), 3);
    if (!$canbuild && !has_capability('mod/assign:grade', $context)) {
        echo html_writer::tag('p', s(ly_writing_next_step($modules, (int)$USER->id)));
        $reviews = [];
        $table = new html_table();
        $table->head = ['Writing feature'];
        foreach (['diagnostic' => 'First piece', 'reassessment' => 'Independent piece'] as $stage => $label) {
            if (!isset($modules[$stage])) {
                continue;
            }
            $review = ly_writing_evidence($modules[$stage], $skills[$key]);
            if ($review) {
                $reviews[] = $review['scores'];
                $table->head[] = s($label . ' · ' . userdate($review['date'], get_string('strftimedate', 'langconfig')));
            }
        }
        if ($reviews) {
            $latest = end($reviews);
            foreach ($skills[$key]['criteria'] as $feature) {
                $row = [s($feature)];
                foreach ($reviews as $scores) {
                    $row[] = $scores[$feature] >= 1 ? 'Shown' : 'Practise';
                }
                $table->data[] = $row;
            }
            echo html_writer::div(html_writer::table($table), 'table-responsive');
            $next = array_key_first(array_filter($latest, static fn($score) => $score < 1));
            if ($next !== null) {
                echo html_writer::tag('p', s('Focus on this next. ' . $next . ' ' . $skills[$key]['practice']));
            } else {
                echo html_writer::tag('p', 'You showed all four features. Try using them together in a new story.');
            }
        }
    }
    foreach ($modules as $module) {
        echo html_writer::link($module->url, $module->get_formatted_name(), ['class' => 'btn btn-outline-primary me-2 mb-2']);
    }
}
if ($activities) {
    echo html_writer::tag('p', 'Begin with the diagnostic. When your teacher releases your mark, the independent writing task opens. If your score is below the class target, a practice page opens too.');
}
if ($canbuild) {
    echo html_writer::tag('p', 'Each skill adds two four-mark assignments and one practice page. Mark each feature, leave feedback and release the mark in Moodle’s marking workflow. Set the weight of each assignment in the gradebook.');
    if (has_capability('moodle/grade:managegradingforms', $context)) {
        echo html_writer::tag('p', 'The marking guide gives each feature one point. Enter 1 when the learner shows it independently and 0 when it needs practice.');
    } else {
        echo html_writer::tag('p', 'Use the checklist in each assignment and enter a total out of four. Ask a course manager to set up a guide for separate feature scores.');
    }
    echo html_writer::link(new moodle_url('https://library.lightyears.tech/library'), 'Find a library resource');
    if ($form) {
        $form->display();
    }
}
echo html_writer::link(new moodle_url('/course/view.php', ['id' => $course->id]), 'Back to course'), $OUTPUT->footer();
