<?php
namespace local_lightyears\task;

defined('MOODLE_INTERNAL') || die();

/** Adds newly published Course Studio courses to the Moodle course they were built for. */
class studio_sync extends \core\task\scheduled_task {
    public function get_name(): string {
        return 'Add published Course Studio courses to Moodle courses';
    }

    public function execute(): void {
        require_once(__DIR__ . '/../../studiolib.php');
        mtrace('Course Studio: ' . ly_studio_sync() . ' activities added.');
    }
}
