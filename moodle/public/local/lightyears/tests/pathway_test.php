<?php
namespace local_lightyears;

defined('MOODLE_INTERNAL') || die();

use advanced_testcase;
use context_course;
use DomainException;
use required_capability_exception;

/** @covers ::ly_install_pathway */
final class pathway_test extends advanced_testcase {
    public function test_course_scope_and_grade_conditions(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/lightyears/pathwaylib.php');
        $this->resetAfterTest();
        set_config('enableavailability', 1);
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $othercourse = $gen->create_course();
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);
        ly_install_pathway($course, 'opening', 3, 0, '');
        $mods = [];
        foreach (['diagnostic', 'practice', 'reassessment'] as $stage) {
            $mods[$stage] = $DB->get_record('course_modules', ['course' => $course->id,
                'idnumber' => 'LY-ENG-V1-opening-' . $stage], '*', MUST_EXIST);
        }
        $grade = \grade_item::fetch(['courseid' => $course->id, 'itemtype' => 'mod',
            'itemmodule' => 'assign', 'iteminstance' => $mods['diagnostic']->instance, 'itemnumber' => 0]);
        $this->assertEquals(4, $grade->grademax);
        $this->assertEquals(3, $grade->gradepass);
        foreach (['practice' => ['max' => 75], 'reassessment' => ['min' => 0]] as $stage => $limit) {
            $tree = json_decode($mods[$stage]->availability, true, 8, JSON_THROW_ON_ERROR);
            $this->assertEquals(['type' => 'grade', 'id' => $grade->id] + $limit, $tree['c'][0]);
        }
        try {
            ly_install_pathway($course, 'opening', 3, 0, '');
            $this->fail('Duplicate pathway accepted.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('already', $e->getMessage());
        }
        $this->expectException(required_capability_exception::class);
        ly_install_pathway($othercourse, 'resolution', 3, 0, '');
    }
}
