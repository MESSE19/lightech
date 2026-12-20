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
];

