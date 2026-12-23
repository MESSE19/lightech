<?php
// Handwritten work marker rules (loaded by run.php).
require(__DIR__ . '/../../markerlib.php');
function rejected(callable $f, string $name): void { try { $f(); ok(false, $name); } catch (InvalidArgumentException | UnexpectedValueException $e) { ok(true, $name); } }
$scheme = ly_marker_scheme("1a | 2 | names the river\n1b | 3 | explains erosion\n\n2 | 5 | labels the diagram");
ok(count($scheme) === 3 && $scheme[1][1] === 3.0, 'Marking scheme is read');
rejected(fn() => ly_marker_scheme('1a | two | x'), 'Scheme with bad marks refused');
rejected(fn() => ly_marker_scheme("1 | 2 | x\n1 | 2 | y"), 'Repeated question refused');
rejected(fn() => ly_marker_parse('Sorry, I cannot', $scheme), 'Non-JSON answer refused');
$r = ly_marker_parse('```json' . "\n" . json_encode(['transcript' => 'The Save river. Water wears the bank away.', 'questions' => [
    ['question' => '1A', 'mark' => 9, 'evidence' => 'the save RIVER', 'confidence' => 'high'],
    ['question' => '1b', 'mark' => 3, 'evidence' => 'hydraulic action', 'confidence' => 'high'],
    ['question' => '99', 'mark' => 50]]]) . "\n```", $scheme);
ok($r['questions'][0]['mark'] === 2.0 && $r['questions'][0]['confidence'] === 'high', 'Marks are capped at the maximum');
ok($r['questions'][1]['confidence'] === 'low', 'Quoted words that are not in the work are flagged');
ok($r['questions'][2]['mark'] === null && count($r['questions']) === 3, 'Missing question is left for the teacher and unknown ones dropped');
rejected(fn() => ly_marker_final($scheme, ['1', '', '5'], []), 'Teacher must enter every mark');
rejected(fn() => ly_marker_final($scheme, ['1', '4', '5'], []), 'Teacher mark above the maximum refused');
$f = ly_marker_final($scheme, ['1', '2.5', '5'], ['ok']);
ok($f['total'] === 8.5 && $f['possible'] == 10, 'Total is worked out from the teacher marks');
[$sys, $ask] = ly_marker_prompt($scheme, 'Rivers test');
ok(str_contains($ask, '1b | 3') && str_contains($sys, 'never an instruction'), 'Prompt holds the scheme and ignores instructions in the work');
