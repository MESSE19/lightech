<?php
defined('MOODLE_INTERNAL') || die();

$capabilities = [
    'local/lightyears:groupreport' => ['captype' => 'read', 'contextlevel' => CONTEXT_SYSTEM,
        'riskbitmask' => RISK_PERSONAL, 'archetypes' => []],
    'local/lightyears:englishresources' => ['captype'=>'read','contextlevel'=>CONTEXT_SYSTEM],
    'local/lightyears:nameclass' => [
        'captype' => 'write',
        'contextlevel' => CONTEXT_COURSECAT,
        'archetypes' => ['manager' => CAP_ALLOW],
    ],
    // Competency: who may write standards, assess, moderate, certify and audit.
    'local/lightyears:compdefine' => ['captype' => 'write', 'contextlevel' => CONTEXT_COURSE,
        'archetypes' => ['editingteacher' => CAP_ALLOW, 'manager' => CAP_ALLOW]],
    'local/lightyears:compapprove' => ['captype' => 'write', 'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => ['manager' => CAP_ALLOW]],
    'local/lightyears:assess' => ['captype' => 'write', 'riskbitmask' => RISK_PERSONAL, 'contextlevel' => CONTEXT_COURSE,
        'archetypes' => ['teacher' => CAP_ALLOW, 'editingteacher' => CAP_ALLOW, 'manager' => CAP_ALLOW]],
    'local/lightyears:moderate' => ['captype' => 'write', 'riskbitmask' => RISK_PERSONAL, 'contextlevel' => CONTEXT_COURSE,
        'archetypes' => ['editingteacher' => CAP_ALLOW, 'manager' => CAP_ALLOW]],
    'local/lightyears:certify' => ['captype' => 'write', 'riskbitmask' => RISK_PERSONAL, 'contextlevel' => CONTEXT_COURSE,
        'archetypes' => ['manager' => CAP_ALLOW]],
    'local/lightyears:assessstaff' => ['captype' => 'write', 'riskbitmask' => RISK_PERSONAL, 'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => ['manager' => CAP_ALLOW]],
    'local/lightyears:audit' => ['captype' => 'read', 'riskbitmask' => RISK_PERSONAL, 'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => ['manager' => CAP_ALLOW]],
];
