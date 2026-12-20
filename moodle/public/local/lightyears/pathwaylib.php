<?php
// Part of the LightYears school portal.
defined('MOODLE_INTERNAL') || die();

/** Stable IDs identify the skill and keep learning materials together in a course backup. */
function ly_writing_skills(): array {
    return [
        'opening' => [
            'knowledge' => 'Setting, viewpoint and a story question orient a reader.',
            'disposition' => 'Consider which details a new reader needs.',
            'prerequisite' => null,
            'title' => 'Write a narrative opening',
            'diagnostic' => 'Write 80–120 words beginning when a learner notices a wet footprint outside a locked classroom. Stop before anyone opens the door.',
            'criteria' => ['Place the reader in a specific setting.', 'Show whose story this is through an action.',
                'Introduce a detail that raises a question.', 'Make the final sentence lead into the next event.'],
            'model' => 'Water crept out from under the science-room door. Rudo pressed her exercise book against her chest. The caretaker had given her the only key ten minutes ago.',
            'explain' => 'The water places us at the door. Rudo’s action shows her worry. The key gives the reader a reason to wonder who is inside.',
            'practice' => 'Rewrite “One day something strange happened at school.” Give the character something to notice and a reason to act. Underline the detail that creates the story question.',
            'independent' => 'Write a fresh opening of 80–120 words. At the bus stop, someone returns an envelope your character has never seen. Establish a place, a viewpoint and a question.',
            'search' => 'narrative introductions',
        ],
        'exposition' => [
            'knowledge' => 'A goal makes background information relevant.',
            'disposition' => 'Choose details for a purpose and cut distractions.',
            'prerequisite' => 'opening',
            'title' => 'Develop the exposition',
            'diagnostic' => 'After the opening bell a learner stays outside the hall. Write the next paragraph so the reader understands why entering matters.',
            'criteria' => ['Place the character in a specific situation.', 'Reveal a goal through a detail or action.',
                'Include background that changes how we understand the goal.', 'Lead naturally towards the approaching difficulty.'],
            'model' => 'Noma flattened the younger pupils’ petition against her knee. Inside the hall the committee was already voting. Last term she had promised to speak for them. This time they had come to hear her do it.',
            'explain' => 'The petition gives Noma a purpose. The earlier promise explains why she cannot simply walk away.',
            'practice' => 'Choose one detail from a character’s past that matters to the next decision. Weave it into a paragraph and remove any background that delays the action.',
            'independent' => 'A neighbour leaves a toolbox at the gate. Develop the next paragraph to reveal who needs it and why today matters.',
            'search' => 'narrative exposition character motivation',
        ],
        'rising' => [
            'knowledge' => 'A sequence becomes a plot when actions cause consequences.',
            'disposition' => 'Check whether each obstacle follows from earlier events.',
            'prerequisite' => 'exposition',
            'title' => 'Build rising action',
            'diagnostic' => 'A pupil must deliver a message before the last bus leaves. Write three linked events that make the task harder.',
            'criteria' => ['Give the character a clear goal.', 'Make one obstacle arise from an earlier action.',
                'Increase the cost of failing.', 'Prepare the reader for a decision.'],
            'model' => 'The gate was locked, so Musa tried the back path. Mud swallowed one shoe. When the bus started, he had to decide whether to keep digging or run barefoot.',
            'explain' => 'Each obstacle follows a previous choice. The engine starting raises the cost of delay.',
            'practice' => 'Connect three events using because and therefore in your plan. Rewrite the plan as a scene and remove those connecting words where the cause is already clear.',
            'independent' => 'A learner is carrying a borrowed instrument when the first drops of rain fall. Develop two escalating obstacles and a decision.',
            'search' => 'narrative rising action',
        ],
        'climax' => [
            'knowledge' => 'A decisive choice changes what can happen next.',
            'disposition' => 'Consider the cost of each possible choice.',
            'prerequisite' => 'rising',
            'title' => 'Write a decisive climax',
            'diagnostic' => 'At a school meeting, a friend is blamed for a mistake your narrator made. Write the turning point.',
            'criteria' => ['Show what is at stake for the character.', 'Make the decisive choice clear.',
                'Slow down one important action or reaction.', 'Show how the choice changes the situation.'],
            'model' => 'Before the chair could close the register, I laid my own receipt across the page. My friend stopped packing. The chair read the date twice and pulled an empty seat towards me.',
            'explain' => 'The receipt is the decisive action. The pause and the second reading let the reader experience its consequence.',
            'practice' => 'Take a flat sentence such as “I told them everything.” Turn it into three beats: a risk, a visible choice and a reaction.',
            'independent' => 'At the final rehearsal the lead performer cannot continue. Write the moment another character chooses to step in or walk away.',
            'search' => 'narrative turning point climax',
        ],
        'editing' => [
            'knowledge' => 'Verb tense and pronoun reference help the reader follow events.',
            'disposition' => 'Reread from a reader’s perspective and justify changes.',
            'prerequisite' => 'resolution',
            'title' => 'Edit a narrative independently',
            'diagnostic' => 'Edit “Yesterday we walks past the dam. When Rudo met Tariro she was carrying the rope. The gate swing shut.” State who carries the rope and explain two changes.',
            'criteria' => ['Keep the time sequence clear.', 'Make references to people unambiguous.',
                'Correct sentence-level errors while preserving the intended event.', 'Explain how a revision improves meaning.'],
            'model' => '“When Chipo met Anna she waved” becomes “Chipo waved as Anna reached the gate.” Naming the person who waves removes the uncertainty.',
            'explain' => 'Check meaning first, then verbs and references, then punctuation. A fluent sentence can still hide an unclear pronoun.',
            'practice' => 'Underline verbs in one paragraph of your own writing. Circle each pronoun and draw a line to its intended person. Revise two places and explain each choice.',
            'independent' => 'Edit “Last night the runners waits at the gate. When Jabu called Musa he dropped his bag. The whistle blow.” Choose who drops the bag and explain two of your edits.',
            'search' => 'editing narrative tense pronoun reference',
        ],
        'resolution' => [
            'knowledge' => 'Consequences can resolve the central story question.',
            'disposition' => 'Check that the ending follows from the character’s actions.',
            'prerequisite' => 'climax',
            'title' => 'Resolve a story through a character’s choice',
            'diagnostic' => 'Write a 100–150 word ending. A football captain finds the missing team list just before the final whistle. Show the choice the captain makes and what happens because of it.',
            'criteria' => ['Bring the central problem back into focus.', 'Give the character a meaningful choice.',
                'Show a consequence that follows from that choice.', 'Use a final detail that shows what has changed.'],
            'model' => 'Tariro could still slip the torn page into her bag. Instead she laid the two halves on the head’s desk. Outside, her teammates fell silent. When she returned, the substitute moved aside and made room on the bench.',
            'explain' => 'Putting the page on the desk is a visible decision. The silence and the offered seat show two consequences. The final image lets the reader infer how the team feels.',
            'practice' => 'Write two possible choices for a learner who finds a lost wallet. Choose one, trace two consequences and write a last line that shows a change.',
            'independent' => 'Write a new ending of 100–150 words. Two friends have enough money for only one bus fare after a competition. Let a decision settle the problem and show its cost.',
            'search' => 'narrative climax resolution',
        ],
    ];
}

/** Use only activities Moodle has made visible to this learner. */
function ly_writing_next_step(array $modules, int $userid): string {
    global $DB;
    $stage = isset($modules['reassessment']) ? 'reassessment' : 'diagnostic';
    if (!isset($modules[$stage])) {
        return 'Open the activity your teacher has shared.';
    }
    $assignment = $modules[$stage]->instance;
    $submitted = $DB->record_exists('assign_submission', ['assignment' => $assignment, 'userid' => $userid,
        'latest' => 1, 'status' => 'submitted']);
    if ($submitted) {
        if ($stage === 'reassessment' && $DB->record_exists('assign_user_flags', [
                'assignment' => $assignment, 'userid' => $userid, 'workflowstate' => 'released'])) {
            return 'Your teacher has released the reassessment. Open it to read your feedback.';
        }
        return 'Your work has been submitted. Your teacher will release feedback after marking.';
    }
    if ($stage === 'diagnostic') {
        return 'Start here. Submit your first piece of writing so your teacher can help you choose what to practise.';
    }
    return isset($modules['practice']) ? 'Read your diagnostic feedback, try the practice, then write the independent piece.'
        : 'Your independent writing task is open. Read your diagnostic feedback before starting.';
}

/** Read only the current learner's released, visible and unmodified four-feature guide. */
function ly_writing_evidence(cm_info $cm, array $skill): array {
    global $CFG, $DB, $USER;
    require_once($CFG->dirroot . '/grade/grading/lib.php');
    require_once($CFG->libdir . '/gradelib.php');
    $context = context_module::instance($cm->id);
    if ($cm->modname !== 'assign' || !$cm->uservisible || $cm->deletioninprogress ||
            !is_enrolled($context, $USER, 'mod/assign:submit', true) ||
            !has_capability('moodle/grade:view', $context) || !get_course($cm->course)->showgrades) {
        return [];
    }
    $item = grade_item::fetch(['courseid' => $cm->course, 'itemtype' => 'mod', 'itemmodule' => 'assign',
        'iteminstance' => $cm->instance, 'itemnumber' => 0]);
    if (!$item || $item->needsupdate || (float)$item->grademax !== 4.0) {
        return [];
    }
    $grade = grade_grade::fetch(['itemid' => $item->id, 'userid' => $USER->id]);
    if (!$grade || $grade->is_hidden() || $grade->is_overridden() || $grade->finalgrade === null) {
        return [];
    }
    $record = $DB->get_record_sql('SELECT g.id, g.grader, g.grade, g.timemodified
          FROM {assign_grades} g
          JOIN {assign_user_flags} f ON f.assignment = g.assignment AND f.userid = g.userid
          JOIN {assign_submission} sub ON sub.assignment = g.assignment AND sub.userid = g.userid
               AND sub.attemptnumber = g.attemptnumber AND sub.latest = 1
         WHERE g.assignment = ? AND g.userid = ? AND f.workflowstate = ? AND sub.status = ?',
        [$cm->instance, $USER->id, 'released', 'submitted']);
    if (!$record || (float)$record->grade !== (float)$grade->finalgrade) {
        return [];
    }
    $manager = get_grading_manager($context, 'mod_assign', 'submissions');
    if ($manager->get_active_method() !== 'guide') {
        return [];
    }
    $controller = $manager->get_controller('guide');
    if (!$controller->is_form_available() || empty($controller->get_options()['showmarkspercriterionstudents'])) {
        return [];
    }
    $instance = $controller->get_current_instance($record->grader, $record->id);
    if (!$instance || $instance->get_status() != gradingform_instance::INSTANCE_STATUS_ACTIVE) {
        return [];
    }
    $ratings = $instance->get_guide_filling()['criteria'];
    $scores = [];
    foreach ($controller->get_definition()->guide_criteria as $id => $criterion) {
        if (!isset($ratings[$id]['score']) || (float)$criterion['maxscore'] !== 1.0) {
            return [];
        }
        $scores[$criterion['shortname']] = (float)$ratings[$id]['score'];
    }
    if (array_keys($scores) !== $skill['criteria'] || array_sum($scores) !== (float)$record->grade) {
        return [];
    }
    return ['scores' => $scores, 'date' => $record->timemodified];
}

function ly_pilot_library_url(string $link, string $search): string {
    if (trim($link) === '') {
        return 'https://library.lightyears.tech/library?q=' . rawurlencode($search);
    }
    $url = parse_url(trim($link));
    if (!filter_var(trim($link), FILTER_VALIDATE_URL) || ($url['scheme'] ?? '') !== 'https'
            || strtolower($url['host'] ?? '') !== 'library.lightyears.tech' || isset($url['user'])
            || isset($url['pass']) || isset($url['port']) || str_contains($link, chr(92))) {
        throw new InvalidArgumentException('Choose an HTTPS link from library.lightyears.tech.');
    }
    return trim($link);
}

/** Create one skill pathway atomically. Teachers may subsequently edit it using Moodle. */
function ly_install_pathway(stdClass $course, string $key, int $target, int $section, string $link,
        int $competencyid = 0): void {
    global $CFG, $DB;
    require_once($CFG->dirroot . '/course/modlib.php');
    require_once($CFG->dirroot . '/grade/grading/lib.php');
    require_once(__DIR__ . '/instrumentlib.php');
    require_once($CFG->libdir . '/gradelib.php');
    $ctx = context_course::instance($course->id);
    foreach (['moodle/course:manageactivities', 'mod/assign:addinstance', 'mod/page:addinstance'] as $capability) {
        require_capability($capability, $ctx);
    }
    $skills = ly_writing_skills();
    if (!isset($skills[$key]) || !in_array($target, [2, 3, 4], true) || !$DB->record_exists('course_sections',
            ['course' => $course->id, 'section' => $section])) {
        throw new InvalidArgumentException('Select an existing skill, section and target.');
    }
    if (empty($CFG->enableavailability) || !array_key_exists('grade',
            core_plugin_manager::instance()->get_enabled_plugins('availability') ?? [])) {
        throw new DomainException('Ask your administrator to enable restricted access and grade restrictions.');
    }
    $skill = $skills[$key];
    $resource = ly_pilot_library_url($link, $skill['search']);
    $prefix = 'LY-ENG-V1-' . $key . '-';
    $lock = \core\lock\lock_config::get_lock_factory('local_lightyears')->get_lock($course->id . $prefix, 8);
    if (!$lock) {
        throw new DomainException('Another teacher is setting up this pathway. Please reload.');
    }
    try {
        foreach (['diagnostic', 'practice', 'reassessment'] as $stage) {
            if ($DB->record_exists('course_modules', ['course' => $course->id, 'idnumber' => $prefix . $stage])) {
                throw new DomainException('This skill already has activities here. Open the existing course activities.');
            }
        }
        $tx = $DB->start_delegated_transaction();
        try {
            $rubric = '<p>One point for each feature demonstrated independently.</p>' . html_writer::alist(array_map('s', $skill['criteria']))
                . '<p>Target for this class: ' . $target . ' out of 4. Your teacher will identify one detail that works and one next step.</p>';
            foreach (['diagnostic', 'practice', 'reassessment'] as $stage) {
                $type = $stage === 'practice' ? 'page' : 'assign';
                [, , , , $data] = prepare_new_moduleinfo_data($course, $type, $section);
                $data->cmidnumber = $prefix . $stage;
                $data->name = ucfirst($stage) . ' · ' . $skill['title'];
                $data->completion = COMPLETION_TRACKING_NONE;
                if ($stage !== 'diagnostic') {
                    $condition = ['type' => 'grade', 'id' => (int)$item->id];
                    // Every marked learner can reassess. Only those below target need this practice.
                    $condition[$stage === 'practice' ? 'max' : 'min'] = $stage === 'practice' ? $target * 25 : 0;
                    $data->availabilityconditionsjson = json_encode(['op' => '&', 'c' => [$condition],
                        'showc' => [false]], JSON_THROW_ON_ERROR);
                }
                if ($type === 'page') {
                    $data->introeditor['text'] = '';
                    $data->content = '<p>' . s($skill['knowledge']) . '</p><h3>Read the example</h3><blockquote>' . s($skill['model']) . '</blockquote><p>'
                        . s($skill['explain']) . '</p><h3>Try it yourself</h3><p>' . s($skill['practice'])
                        . '</p><p>' . s($skill['disposition'])
                        . '</p><p>' . html_writer::link($resource, 'Open the library resource for this skill') . '</p>';
                    $data->contentformat = FORMAT_HTML;
                    $data->display = $data->printintro = $data->printlastmodified = 0;
                } else {
                    $data->introeditor['text'] = '<p>' . s($skill[$stage === 'diagnostic' ? 'diagnostic' : 'independent']) . '</p>' . $rubric;
                    foreach (['submissiondrafts', 'requiresubmissionstatement', 'sendnotifications', 'sendlatenotifications',
                            'duedate', 'cutoffdate', 'gradingduedate', 'allowsubmissionsfromdate', 'teamsubmission',
                            'requireallteammemberssubmit', 'blindmarking', 'markingallocation'] as $field) {
                        $data->$field = 0;
                    }
                    $data->grade = 4;
                    $data->gradepass = $target;
                    $data->markingworkflow = 1;
                    $data->maxattempts = 1;
                    $data->assignsubmission_onlinetext_enabled = 1;
                    $data->assignsubmission_file_enabled = 0;
                    $data->assignfeedback_comments_enabled = 1;
                    $data->assignfeedback_aigrader_enabled = 0;
                }
                $created = add_moduleinfo($data, $course);
                $modulecontext = context_module::instance($created->coursemodule);
                if ($type === 'assign' && has_capability('moodle/grade:managegradingforms', $modulecontext)) {
                    $manager = get_grading_manager($modulecontext, 'mod_assign', 'submissions');
                    $features = array_map(static fn($criterion) => [$criterion, 1,
                        'Award one point when the writing shows this feature independently, otherwise zero.'],
                        $skill['criteria']);
                    ly_define_marking_guide($manager, $skill['title'] . ' · LY-ENG-V1', $features);
                }
                if ($competencyid) {
                    \core_competency\api::add_competency_to_course_module($created->coursemodule, $competencyid);
                }
                if ($stage === 'diagnostic') {
                    $item = grade_item::fetch(['courseid' => $course->id, 'itemtype' => 'mod',
                        'itemmodule' => 'assign', 'iteminstance' => $created->instance, 'itemnumber' => 0]);
                    if (!$item) {
                        throw new RuntimeException('Moodle could not create the diagnostic grade item.');
                    }
                }
            }
            $tx->allow_commit();
        } catch (Throwable $e) {
            $tx->rollback($e);
        }
    } finally {
        $lock->release();
    }
}
