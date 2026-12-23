<?php
namespace local_lightyears\privacy;

use context;
use context_system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\writer;

defined('MOODLE_INTERNAL') || die();

/** Says what personal data the plugin keeps, exports a person's competency record and removes their evidence. */
final class provider implements \core_privacy\local\metadata\provider, \core_privacy\local\request\plugin\provider {
    private const OWN = ['occasion' => 'userid', 'decision' => 'userid', 'cpd' => 'userid', 'pathway' => 'userid', 'reassess' => 'userid', 'scriptmark' => 'studentid'];

    public static function get_metadata(collection $items): collection {
        foreach (['evidence', 'judgement', 'defic', 'moderation', 'compnote', 'audit', 'fee', 'result', ...array_keys(self::OWN)] as $table) {
            $items->add_database_table('local_lightyears_' . $table, ['id' => 'privacy:record'], 'privacy:' . (isset(self::OWN[$table]) ? 'own' : 'about'));
        }
        $items->add_external_location_link('ai', ['content' => 'privacy:aicontent'], 'privacy:ai');
        return $items;
    }

    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $list = new contextlist();
        foreach (self::OWN as $table => $field) {
            if ($DB->record_exists('local_lightyears_' . $table, [$field => $userid])) {
                $list->add_system_context();
                break;
            }
        }
        return $list;
    }

    public static function export_user_data(approved_contextlist $contexts) {
        global $DB;
        $userid = (int)$contexts->get_user()->id;
        foreach ($contexts->get_contexts() as $context) {
            if (!$context instanceof context_system) {
                continue;
            }
            $data = [];
            foreach (self::OWN as $table => $field) {
                $data[$table] = array_values($DB->get_records('local_lightyears_' . $table, [$field => $userid]));
            }
            $data['evidence'] = array_values($DB->get_records_sql('SELECT e.* FROM {local_lightyears_evidence} e
                JOIN {local_lightyears_occasion} o ON o.id = e.occasionid WHERE o.userid = ?', [$userid]));
            $data['notes'] = array_values($DB->get_records_sql('SELECT n.* FROM {local_lightyears_compnote} n
                JOIN {local_lightyears_occasion} o ON o.id = n.occasionid WHERE o.userid = ? AND n.visible = 1', [$userid]));
            $path = [get_string('pluginname', 'local_lightyears')];
            $out = writer::with_context($context)->export_data($path, (object)$data);
            foreach ($data['evidence'] as $e) {
                $out->export_area_files($path, 'local_lightyears', 'evidence', $e->id);
            }
        }
    }

    public static function delete_data_for_all_users_in_context(context $context) {
        // The record is kept in the system context, which does not expire.
    }

    /** Removes the person's work. Decisions stay, because they are the school's certification record. */
    public static function delete_data_for_user(approved_contextlist $contexts) {
        global $DB;
        $userid = (int)$contexts->get_user()->id;
        foreach ($contexts->get_contexts() as $context) {
            if (!$context instanceof context_system) {
                continue;
            }
            $rows = $DB->get_records_sql('SELECT e.id FROM {local_lightyears_evidence} e JOIN {local_lightyears_occasion} o ON o.id = e.occasionid WHERE o.userid = ?', [$userid]);
            foreach ($rows as $e) {
                get_file_storage()->delete_area_files($context->id, 'local_lightyears', 'evidence', $e->id);
                $DB->update_record('local_lightyears_evidence', (object)['id' => $e->id, 'title' => '-', 'source' => '-', 'content' => '', 'url' => '']);
            }
            $DB->delete_records('local_lightyears_scriptmark', ['studentid' => $userid]);
            $DB->delete_records('local_lightyears_cpd', ['userid' => $userid]);
        }
    }
}
