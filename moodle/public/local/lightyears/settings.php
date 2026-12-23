<?php
defined('MOODLE_INTERNAL') || die();
if ($hassiteconfig) {
    $portalsettings = new admin_settingpage('lightyearsportalsettings', 'LightYears portal addresses');
    $portalsettings->add(new admin_setting_configcheckbox('local_lightyears/portalaliases',
        'Use public portal subdomains', 'Enable once the teacher, family, learn, student, academy and director addresses have working HTTPS redirects.', 0));
    $portalsettings->add(new admin_setting_configtext('local_lightyears/portaldomain',
        get_string('portaldomain', 'local_lightyears'), get_string('portaldomain_desc', 'local_lightyears'), 'lightyears.tech', PARAM_HOST));
    $portalsettings->add(new admin_setting_configtext('local_lightyears/libraryurl',
        get_string('libraryurl', 'local_lightyears'), get_string('libraryurl_desc', 'local_lightyears'),
        'https://library.lightyears.tech/library', PARAM_URL));
    $portalsettings->add(new admin_setting_heading('local_lightyears/studioheading', 'Course Studio',
        'Connect LightYears Course Studio. Use the same shared secret as STUDIO_LMS_SECRET on the studio server.'));
    $portalsettings->add(new admin_setting_configtext('local_lightyears/studiourl', 'Course Studio address',
        'For example https://studio.lightyears.tech', '', PARAM_URL));
    $portalsettings->add(new admin_setting_configpasswordunmask('local_lightyears/studiosecret', 'Course Studio shared secret',
        'At least 32 random characters. Changing it signs everyone out of Course Studio links until the studio uses the same value.', ''));
    $ADMIN->add('localplugins', $portalsettings);
    $ADMIN->add('localplugins',new admin_externalpage('lightyearsgemini','Zimsoft Gemini connection',
        new moodle_url('/local/lightyears/gemini.php')));
    $ADMIN->add('localplugins', new admin_externalpage('lightyearscompetencies', 'Competency standards and departments',
        new moodle_url('/local/lightyears/competencies.php')));
    $ADMIN->add('localplugins', new admin_externalpage('lightyearsaudit', 'Competency audit trail',
        new moodle_url('/local/lightyears/competencyreport.php', ['view' => 'audit'])));
    $ADMIN->add('localplugins',new admin_externalpage('lightyearsresearch','Developmental marking research',
        new moodle_url('/local/lightyears/marking.php',['view'=>'research'])));
}
