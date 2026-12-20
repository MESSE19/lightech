<?php
defined('MOODLE_INTERNAL') || die();
function xmldb_local_lightyears_upgrade($oldversion) {
    global $DB;
    if ($oldversion < 2026112901) {
        $manager = $DB->get_manager();
        $schema = $manager->get_install_xml_schema();
        foreach (['local_lightyears_invite', 'local_lightyears_fee'] as $name) {
            $table = $schema->getTable($name);
            if (!$manager->table_exists($table)) {
                $manager->create_table($table);
            }
        }
        upgrade_plugin_savepoint(true, 2026112901, 'local', 'lightyears');
    }
    if ($oldversion < 2026112902) {
        $table = new xmldb_table('local_lightyears_invite');
        $field = new xmldb_field('admissionkey', XMLDB_TYPE_CHAR, '64');
        $manager = $DB->get_manager();
        if (!$manager->field_exists($table, $field)) {$manager->add_field($table, $field);}
        upgrade_plugin_savepoint(true, 2026112902, 'local', 'lightyears');
    }
    if ($oldversion < 2026120101) {
        $manager = $DB->get_manager();
        $file = new xmldb_file(__DIR__.'/install.xml');
        $file->loadXMLStructure();
        $table = $file->getStructure()->getTable('local_lightyears_result');
        if (!$manager->table_exists($table)) {$manager->create_table($table);}
        upgrade_plugin_savepoint(true, 2026120101, 'local', 'lightyears');
    }
    if ($oldversion < 2026121402) {
        $manager = $DB->get_manager();
        $table = new xmldb_table('local_lightyears_result');
        $field = new xmldb_field('writingreview', XMLDB_TYPE_TEXT, null, null, null, null, null, 'modified');
        if (!$manager->field_exists($table, $field)) {
            $manager->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026121402, 'local', 'lightyears');
    }
    return true;
}
