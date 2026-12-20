<?php
defined('MOODLE_INTERNAL') || die();

require_once(__DIR__.'/schoollib.php');

/** Run a local reader with bounded CPU, memory and output. All arguments are passed directly. */
function lightyears_read_process(array $arguments, string $output): void {
    $command = array_merge(['/usr/bin/timeout', '-k', '1', '10', '/usr/bin/prlimit',
        '--as=805306368', '--cpu=8', '--fsize=33554432', '--'], $arguments);
    $process = proc_open($command, [
        0=>['file', '/dev/null', 'r'], 1=>['file', $output, 'w'], 2=>['file', '/dev/null', 'w'],
    ], $pipes, null, ['PATH'=>'/usr/bin:/bin', 'OMP_THREAD_LIMIT'=>'1', 'LANG'=>'C.UTF-8']);
    if (!is_resource($process) || proc_close($process) !== 0) {
        throw new RuntimeException('The file could not be read. Try an unlocked PDF or a sharper, smaller image.');
    }
}

function lightyears_extract_source(string $path, int $first, string $dir): array {
    $type = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $out = $dir.'/text';
    $parts = [];
    if ($type === 'application/pdf') {
        lightyears_read_process(['/usr/bin/pdfinfo', $path], $out);
        if (!preg_match('/^Pages:\s+(\d+)/m', file_get_contents($out), $m) || $first < 1 || $first > (int)$m[1]) {
            throw new RuntimeException('Choose a starting page within the PDF.');
        }
        $last = min((int)$m[1], $first + 2);
        for ($page = $first; $page <= $last; $page++) {
            $range = ['-f', (string)$page, '-l', (string)$page];
            lightyears_read_process(array_merge(['/usr/bin/pdftotext'], $range, ['-enc', 'UTF-8', $path, '-']), $out);
            $text = trim(file_get_contents($out, false, null, 0, 65536));
            if (core_text::strlen($text) < 12) {
                lightyears_read_process(array_merge(['/usr/bin/pdftoppm'], $range,
                    ['-scale-to', '1800', '-singlefile', '-png', $path, $dir.'/scan']), $out);
                lightyears_read_process(['/usr/bin/tesseract', $dir.'/scan.png', 'stdout', '-l', 'eng'], $out);
                $ocr = trim(file_get_contents($out, false, null, 0, 65536));
                if ($ocr !== '') {
                    $text = $ocr;
                }
            }
            $parts[] = $text;
        }
        $label = "Read pages $first–$last of ".$m[1].'.';
    } else if (in_array($type, ['image/jpeg','image/png'], true)) {
        $size = getimagesize($path);
        if (!$size || $size[0] * $size[1] > 20000000) {
            throw new RuntimeException('Choose a smaller image, up to 20 megapixels.');
        }
        lightyears_read_process(['/usr/bin/tesseract', $path, 'stdout', '-l', 'eng'], $out);
        $parts[] = file_get_contents($out, false, null, 0, 65536);
        $label = 'Read the image using English text recognition.';
    } else {
        throw new RuntimeException('Choose a PDF, JPG or PNG file.');
    }
    $text = trim(preg_replace('/[\x00-\x08\x0B-\x1F]+/u', ' ', mb_scrub(implode("\n\n", $parts), 'UTF-8')));
    if ($text === '') {
        throw new RuntimeException('No readable text was found. Try a clearer image or paste the text.');
    }
    if (core_text::strlen($text) > 3600) {
        $label .= ' Showing the first 3,600 characters.';
    }
    return [core_text::substr($text, 0, 3600), $label];
}

function lightyears_uploaded_source(array $file, int $first): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Choose a file within the upload limit and try again.');
    }
    if (filesize($file['tmp_name']) > 5 * 1024 * 1024) {
        throw new RuntimeException('Choose a file smaller than 5 MB.');
    }
    $dir = make_temp_directory('local_lightyears/'.bin2hex(random_bytes(16)));
    try {
        return lightyears_extract_source($file['tmp_name'], $first, $dir);
    } finally {
        remove_dir($dir);
    }
}

/** Resolve the same class and cohort used by the school portal, within the teacher's scope. */
function lightyears_source_class($course) {
    global $DB;
    $category = core_course_category::get($course->category, IGNORE_MISSING);
    if (!$category || !preg_match('/^lightyears-(.+)-form-[1-6]-class-[a-z0-9]+$/D', $category->idnumber, $m)
            || !in_array($m[1], lightyears_school_ids(), true)) {
        return null;
    }
    $ctx = context_coursecat::instance($category->id);
    if (!has_capability('local/lightyears:nameclass', $ctx) && !has_capability('moodle/course:create', $ctx)) {
        return null;
    }
    $cohort = $DB->get_record('cohort', ['idnumber'=>$category->idnumber, 'contextid'=>$ctx->id]);
    return $cohort ? [$category, $cohort] : null;
}

function lightyears_publish_lessons($course, array $lessons): void {
    global $CFG;
    require_once($CFG->dirroot.'/course/modlib.php');
    foreach ($lessons as $lesson) {
        [, , , , $data] = prepare_new_moduleinfo_data($course, 'page', 0);
        $data->name = $lesson['title'];
        $data->content = $lesson['body'];
        $data->contentformat = FORMAT_PLAIN;
        $data->display = 0;
        $data->printintro = 0;
        $data->printlastmodified = 0;
        create_module($data);
    }
}

