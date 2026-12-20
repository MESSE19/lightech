<?php
defined('MOODLE_INTERNAL') || die();
require_once(__DIR__.'/ailib.php');

/** Older entry point used by Zimsoft assessments. Uses whichever AI service is connected. */
function ly_gemini_generate(string $key,string $model,string $prompt,int $limit,bool $json=false): array {
    $conn=ly_ai_connection();
    $conn['model']=$model;
    return ly_ai_send($conn,$key,'',$prompt,$limit,$json);
}
