<?php
define('CLI_SCRIPT', true);
require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
if ($argc > 1 && $argv[1] === '--help') {
    cli_writeln('Read-only catalogue review. Prints repeated course titles, course IDs and categories for an administrator to inspect.');
    exit;
}
$seen = [];
$rs = $DB->get_recordset_sql('SELECT c.id, c.fullname, c.shortname, c.idnumber, c.visible, cat.name AS categoryname
                                FROM {course} c JOIN {course_categories} cat ON cat.id = c.category
                            ORDER BY c.id');
try {
    foreach ($rs as $row) {
        $key = core_text::strtolower(trim(preg_replace('/\s+/u', ' ', $row->fullname)));
        $seen[$key][] = ['courseid' => (int)$row->id, 'title' => $row->fullname, 'shortname' => $row->shortname,
            'idnumber' => $row->idnumber, 'category' => $row->categoryname, 'visible' => (bool)$row->visible];
    }
} finally { $rs->close(); }
$duplicates = array_filter($seen, static fn($rows) => count($rows) > 1);
cli_writeln(json_encode(array_values($duplicates), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
