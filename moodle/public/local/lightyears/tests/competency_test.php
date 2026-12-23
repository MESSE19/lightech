<?php
namespace local_lightyears;

defined('MOODLE_INTERNAL') || die();

use advanced_testcase;
use context_system;
use core_privacy\local\request\approved_contextlist;
use local_lightyears\privacy\provider;
use moodle_exception;

/**
 * The competency workflow on Moodle's own database, roles and file storage. The rules are covered in tests/standalone.
 *
 * @covers \local_lightyears\competency
 * @covers \local_lightyears\privacy\provider
 */
final class competency_test extends advanced_testcase {
    /** A published studio course with no Moodle course gets a hidden one of its own, filled with native activities. */
    public function test_studio_course_gets_its_own_moodle_course(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/lightyears/studiobuild.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $teacher = $gen->create_user();
        $student = $gen->create_user();
        $class = $gen->create_course();
        $gen->enrol_user($teacher->id, $class->id, 'editingteacher');
        $gen->enrol_user($student->id, $class->id, 'student');
        $this->setAdminUser();
        $this->assertNull(ly_studio_home('abc-1', 'Weather', $student));
        $course = ly_studio_home('abc-1', 'Weather', $teacher);
        $this->assertEquals(0, $course->visible);
        $this->assertTrue(has_capability('moodle/course:visibility', \context_course::instance($course->id), $teacher));
        $this->assertSame((int)$course->id, (int)ly_studio_home('abc-1', 'Weather', $teacher)->id);
        $plan = ['version' => 1, 'sections' => [['id' => 's1', 'title' => 'Clouds', 'items' => [
            ['id' => 'p1', 'type' => 'page', 'title' => 'Types of cloud', 'html' => '<p>Cumulus</p>', 'visible' => true],
            ['id' => 'a1', 'type' => 'assign', 'title' => 'Cloud diary', 'html' => '<p>Record a week</p>', 'grade' => 20, 'visible' => true]]]]];
        $this->assertSame([2, 0], ly_studio_build($course, 'abc-1', false, $plan));
        $this->assertSame('<p>Cumulus</p>', $DB->get_field('page', 'content', ['course' => $course->id, 'name' => 'Types of cloud']));
        $this->assertSame('<p>Record a week</p>', $DB->get_field('assign', 'intro', ['course' => $course->id, 'name' => 'Cloud diary']));
        $plan['version'] = 2;
        $plan['sections'][0]['items'][0]['html'] = '<p>Cirrus</p>';
        $this->assertSame([0, 2], ly_studio_build($course, 'abc-1', false, $plan));
        $this->assertSame('<p>Cirrus</p>', $DB->get_field('page', 'content', ['course' => $course->id, 'name' => 'Types of cloud']));
        $this->assertEquals(20, $DB->get_field('assign', 'grade', ['course' => $course->id, 'name' => 'Cloud diary']));
    }

    public function test_workflow_with_real_roles(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/lightyears/lib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        [$author, $assessor, $moderator, $learner, $other, $manager] = array_map(fn() => $gen->create_user(), range(1, 6));
        foreach ([$author, $assessor, $moderator] as $u) {
            $gen->enrol_user($u->id, $course->id, 'editingteacher');
        }
        $gen->enrol_user($learner->id, $course->id, 'student');
        $gen->enrol_user($other->id, $course->id, 'student');
        $gen->role_assign('manager', $manager->id, context_system::instance()->id);

        $this->setUser($author);
        $version = competency::create(array_fill_keys(array_keys(competency::TEXTS), 'Stated') + ['code' => 'T1', 'name' => 'Write an opening', 'steps' => ['Draft'],
            'criteria' => [['label' => 'Clear', 'kind' => 'essential', 'component' => 'skill', 'indicator' => 'Place is clear']], 'tasks' => [['title' => 'Prompt', 'instructions' => 'Write']]], (int)$course->id);
        competency::propose($version);
        $this->setUser($manager);
        competency::review($version, true, 'Checked');

        $this->setUser($assessor);
        $o = competency::open($version, (int)$learner->id, (int)$course->id, 'summative');
        $crit = (int)array_key_first(competency::parts($version)['criteria']);
        $this->setUser($learner);
        $e = competency::add_evidence($o, $crit, ['etype' => 'work', 'title' => 'Mine', 'source' => 'Class', 'content' => 'Text']);
        $record = $DB->get_record('local_lightyears_occasion', ['id' => $o]);
        $this->assertTrue(competency::can_view($record));
        $this->setUser($other);
        $this->assertFalse(competency::can_view($record));
        $this->assertFalse(local_lightyears_pluginfile(null, null, context_system::instance(), 'evidence', [$e, 'x.pdf'], true));

        $this->setUser($assessor);
        competency::verify_evidence($e, true, '');
        competency::judge($o, $crit, 'met');
        competency::recommend($o);
        try {
            competency::moderate($o, true, 'Fine');
            $this->fail('An assessor moderated their own judgement.');
        } catch (moodle_exception $x) {
            $this->assertStringContainsString('other than the assessor', $x->getMessage());
        }
        $this->setUser($moderator);
        competency::moderate($o, true, 'Agreed');
        $this->setUser($manager);
        competency::decide($o, 'competent', '', 'Well done');
        $this->assertSame('competent', current(competency::summary((int)$learner->id))->state);
        $this->assertSame(0, competency::audit_check());
        $DB->set_field('local_lightyears_audit', 'details', '{}', ['action' => 'recommended']);
        $this->assertGreaterThan(0, competency::audit_check());

        $contexts = provider::get_contexts_for_userid((int)$learner->id);
        $this->assertCount(1, $contexts);
        provider::delete_data_for_user(new approved_contextlist($learner, 'local_lightyears', $contexts->get_contextids()));
        $this->assertSame('', (string)$DB->get_field('local_lightyears_evidence', 'content', ['id' => $e]));
        $this->assertTrue($DB->record_exists('local_lightyears_decision', ['userid' => $learner->id]));
    }
}
