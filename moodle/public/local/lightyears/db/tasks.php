<?php
defined('MOODLE_INTERNAL') || die();

$tasks = [
    ['classname' => 'local_lightyears\task\studio_sync', 'blocking' => 0,
        'minute' => '*/5', 'hour' => '*', 'day' => '*', 'month' => '*', 'dayofweek' => '*'],
];
