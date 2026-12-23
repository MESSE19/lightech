<?php
// Part of the LightYears school portal.
// One AI connection for the whole portal: Google Gemini, OpenAI, Groq or any OpenAI-compatible service.
defined('MOODLE_INTERNAL') || die();

/** Providers the connection page offers. Gemini and Groq have free tiers. */
function ly_ai_providers(): array {
    return [
        'gemini' => ['Google Gemini (free tier available)', 'gemini-3.5-flash-lite', ''],
        'openai' => ['OpenAI', 'gpt-4o-mini', 'https://api.openai.com/v1'],
        'groq' => ['Groq (free tier available)', 'llama-3.3-70b-versatile', 'https://api.groq.com/openai/v1'],
        'custom' => ['Other OpenAI-compatible service', '', ''],
    ];
}

/** Saved connection: provider, model, endpoint, encrypted secret. Older saves are Gemini-only. */
function ly_ai_connection(): array {
    $c = json_decode(get_config('local_lightyears', 'geminiconnection') ?: '{}', true) ?: [];
    $c['provider'] = $c['provider'] ?? 'gemini';
    return $c;
}

function ly_ai_ready(): bool {
    return !empty(ly_ai_connection()['secret']);
}

/**
 * Send one request. Returns [httpstatus, text].
 * No tools, bounded output. Files are [mimetype, bytes] pairs, sent only by the handwriting marker.
 */
function ly_ai_send(array $conn, string $key, string $system, string $prompt, int $limit, bool $json = false, array $files = []): array {
    global $CFG;
    require_once($CFG->libdir . '/filelib.php');
    $model = (string)($conn['model'] ?? '');
    if (!preg_match('/^[A-Za-z0-9._:\/-]{1,120}$/D', $model)) {
        throw new moodle_exception('portalmessage', 'local_lightyears', '', 'The AI model ID is not valid.');
    }
    $client = new curl();
    $opts = ['CURLOPT_TIMEOUT' => $files ? 110 : 45, 'CURLOPT_FOLLOWLOCATION' => false];
    if ($conn['provider'] === 'gemini') {
        $client->setHeader(['Content-Type: application/json', 'x-goog-api-key: ' . $key]);
        $config = ['maxOutputTokens' => $limit];
        if ($json) {
            $config['responseMimeType'] = 'application/json';
        }
        $parts = [['text' => $prompt]];
        foreach ($files as [$mime, $bytes]) {
            $parts[] = ['inlineData' => ['mimeType' => $mime, 'data' => base64_encode($bytes)]];
        }
        $payload = ['contents' => [['role' => 'user', 'parts' => $parts]], 'generationConfig' => $config];
        if ($system !== '') {
            $payload['systemInstruction'] = ['parts' => [['text' => $system]]];
        }
        $raw = $client->post('https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent',
            json_encode($payload), $opts);
        $data = json_decode((string)$raw, true);
        $text = '';
        foreach ($data['candidates'][0]['content']['parts'] ?? [] as $part) {
            if (empty($part['thought'])) {
                $text .= $part['text'] ?? '';
            }
        }
    } else {
        $base = $conn['provider'] === 'custom' ? (string)($conn['endpoint'] ?? '') : ly_ai_providers()[$conn['provider']][2];
        if (!preg_match('#^https://[a-z0-9.-]+(:\d+)?(/[A-Za-z0-9._/-]*)?$#i', $base)) {
            throw new moodle_exception('portalmessage', 'local_lightyears', '', 'The AI service address must start with https://.');
        }
        $client->setHeader(['Content-Type: application/json', 'Authorization: Bearer ' . $key]);
        $messages = [];
        if ($system !== '') {
            $messages[] = ['role' => 'system', 'content' => $system];
        }
        $content = $prompt;
        if ($files) {
            $content = [['type' => 'text', 'text' => $prompt]];
            foreach ($files as [$mime, $bytes]) {
                if (!str_starts_with($mime, 'image/')) {
                    throw new moodle_exception('portalmessage', 'local_lightyears', '', 'This AI service reads photos only. Upload a JPG or PNG, or connect Gemini to read PDFs.');
                }
                $content[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $mime . ';base64,' . base64_encode($bytes)]];
            }
        }
        $messages[] = ['role' => 'user', 'content' => $content];
        $payload = ['model' => $model, 'messages' => $messages, 'max_tokens' => $limit];
        if ($json) {
            $payload['response_format'] = ['type' => 'json_object'];
        }
        $raw = $client->post(rtrim($base, '/') . '/chat/completions', json_encode($payload), $opts);
        $data = json_decode((string)$raw, true);
        $text = (string)($data['choices'][0]['message']['content'] ?? '');
    }
    $status = (int)($client->get_info()['http_code'] ?? 0);
    // Keep the provider's own error message (never contains the key) to explain failures.
    $error = $status === 200 ? '' : core_text::substr(clean_param((string)($data['error']['message'] ?? $data['error'] ?? $data['message'] ?? $raw ?? $client->error ?? ''), PARAM_TEXT), 0, 300);
    return [$status, trim($text), $error];
}

/** Today's request count for this user, and the daily limit (0 = no limit). */
function ly_ai_usage(): array {
    $limit = (int)(get_config('local_lightyears', 'aidailylimit') ?: 30);
    $pref = get_user_preferences('local_lightyears_aiuse', '');
    [$day, $count] = array_pad(explode(':', $pref), 2, 0);
    return [$day === date('Ymd') ? (int)$count : 0, is_siteadmin() ? 0 : $limit];
}

/**
 * Ask the configured AI on behalf of the signed-in user. Throws a friendly moodle_exception on any failure.
 */
function ly_ai_ask(string $system, string $prompt, int $limit = 900, bool $json = false, array $files = []): string {
    $conn = ly_ai_connection();
    if (empty($conn['secret'])) {
        throw new moodle_exception('portalmessage', 'local_lightyears', '', 'AI is not connected yet. Ask the site administrator.');
    }
    [$used, $max] = ly_ai_usage();
    if ($max && $used >= $max) {
        throw new moodle_exception('portalmessage', 'local_lightyears', '', "You have used today's $max AI requests. Try again tomorrow.");
    }
    set_user_preference('local_lightyears_aiuse', date('Ymd') . ':' . ($used + 1));
    $system = trim($system . "\nYou work inside LightYears, a school learning platform in Zimbabwe. " .
        'Write in clear, plain English for the audience described. Do not invent facts or numbers that are not given. ' .
        'Use short paragraphs or simple bullet points with "-". Do not use Markdown headings, tables or bold.');
    [$status, $text] = ly_ai_send($conn, \core\encryption::decrypt($conn['secret']), $system, $prompt, $limit, $json, $files);
    if ($status === 429) {
        throw new moodle_exception('portalmessage', 'local_lightyears', '', 'The AI service is busy or the free limit is reached. Try again in a minute.');
    }
    if ($status !== 200 || $text === '') {
        throw new moodle_exception('portalmessage', 'local_lightyears', '', 'The AI service did not answer (HTTP ' . $status . '). Try again shortly.');
    }
    return $text;
}

/** Which AI features this user may use. Learner and family features stay off until the administrator switches them on. */
function ly_ai_allowed(string $feature): bool {
    if (!ly_ai_ready()) {
        return false;
    }
    switch ($feature) {
        case 'tutor':
            return (bool)get_config('local_lightyears', 'aitutor');
        case 'family':
            return (bool)get_config('local_lightyears', 'aifamily');
        case 'marker':
            return (bool)get_config('local_lightyears', 'aimarker');
        default:
            return true; // Staff features check their own capabilities on the page.
    }
}

/**
 * A button that asks the AI about facts this page already computed.
 * The facts stay on the server (in the session); the browser only sends back a random handle.
 */
function ly_ai_panel(string $feature, string $title, string $system, string $facts, string $button = 'Explain with AI'): string {
    global $SESSION, $PAGE;
    if (!ly_ai_allowed($feature)) {
        return '';
    }
    $handle = random_string(20);
    $SESSION->lightyearsai = array_slice(($SESSION->lightyearsai ?? []) + [$handle => [$feature, $system, $facts]], -12, null, true);
    $id = 'ly-ai-' . $handle;
    $PAGE->requires->js_amd_inline(ly_ai_js());
    return html_writer::div(
        html_writer::tag('h3', s($title), ['class' => 'h6 mb-2']) .
        html_writer::tag('button', s($button), ['type' => 'button', 'class' => 'ly-btn ly-btn-outline ly-btn-sm',
            'data-ly-ai' => $handle, 'aria-controls' => $id]) .
        html_writer::div('', 'ly-ai-out', ['id' => $id, 'aria-live' => 'polite']) .
        html_writer::tag('p', 'AI can make mistakes. Check important details with the school.', ['class' => 'ly-note mb-0']),
        'ly-panel ly-ai');
}

/** Shared client code: posts to ai.php and shows plain text (never HTML). */
function ly_ai_js(): string {
    $url = json_encode((new moodle_url('/local/lightyears/ai.php'))->out(false));
    $key = json_encode(sesskey());
    return <<<JS
require([], function() {
  if (window.lyAiReady) { return; }
  window.lyAiReady = true;
  window.lyAiAsk = function(body, out, button) {
    out.textContent = 'Thinking…';
    if (button) { button.disabled = true; }
    body.append('sesskey', $key);
    return fetch($url, {method: 'POST', body: body, credentials: 'same-origin'})
      .then(function(r) { return r.json(); })
      .then(function(d) { out.textContent = d.text || d.error || 'No answer.'; out.classList.toggle('ly-ai-error', !d.text); return d; })
      .catch(function() { out.textContent = 'Could not reach the AI. Check your connection and try again.'; })
      .finally(function() { if (button) { button.disabled = false; } });
  };
  document.addEventListener('click', function(e) {
    var b = e.target.closest('[data-ly-ai]');
    if (!b) { return; }
    var body = new FormData();
    body.append('handle', b.getAttribute('data-ly-ai'));
    window.lyAiAsk(body, document.getElementById(b.getAttribute('aria-controls')), b);
  });
});
JS;
}
