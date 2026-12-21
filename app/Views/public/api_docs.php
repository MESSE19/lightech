<?= \App\Core\View::renderPartial('partials/page_head', [
    'breadcrumbs' => [['label' => 'Home', 'url' => url('/')], ['label' => 'API', 'url' => null]],
    'heading' => 'Library API',
    'intro' => 'Connect Moodle or your own learning platform to the library’s published documents.',
    'narrow' => true,
]) ?>

<div class="container container-narrow page-body">
  <div class="prose api-docs">
    <p>The API is read-only and returns JSON. It only ever exposes documents that are published on the public site. A library administrator issues a key for each platform under <em>Admin → API keys</em>; a revoked key stops working at once, together with any links it created.</p>

    <h2>Base address and key</h2>
    <pre><code><?= e($baseUrl) ?>

Authorization: Bearer lyt_xxxxxxxx_…</code></pre>
    <p>Each key has a per-minute limit. When it is reached the API answers <code>429</code> with a <code>Retry-After</code> header. Errors always look like <code>{"error": {"code": "…", "message": "…"}}</code>.</p>

    <h2>Endpoints</h2>
    <div class="table-wrap">
      <table class="api-table">
        <thead><tr><th scope="col">Request</th><th scope="col">What it returns</th></tr></thead>
        <tbody>
        <?php foreach ($spec['paths'] as $path => $ops): foreach ($ops as $method => $op): ?>
          <tr><td><code><?= e(strtoupper($method) . ' ' . $path) ?></code></td><td><?= e($op['summary']) ?></td></tr>
        <?php endforeach; endforeach; ?>
        </tbody>
      </table>
    </div>

    <h3>Filters for <code>/resources</code></h3>
    <ul>
      <?php foreach ($spec['paths']['/resources']['get']['parameters'] as $p): ?>
        <li><code><?= e($p['name']) ?></code> — <?= e($p['description']) ?></li>
      <?php endforeach; ?>
    </ul>
    <p>Slugs for boards, levels, subjects and types come from <code>/taxonomy</code>.</p>

    <h2>Examples</h2>
    <pre><code>curl -H "Authorization: Bearer $KEY" \
  "<?= e($baseUrl) ?>/resources?subject=mathematics&amp;type=past-papers&amp;review=reviewed"

curl -H "Authorization: Bearer $KEY" \
  "<?= e($baseUrl) ?>/resources/{id}/link?expires_in=86400&amp;disposition=inline"

curl -H "Authorization: Bearer $KEY" \
  "<?= e($baseUrl) ?>/changes?since=2026-12-01T00:00:00Z"</code></pre>

    <h2>Giving learners a document</h2>
    <p>Either fetch the file on the platform’s server with <code>/resources/{id}/download</code> and store it in the course, or ask for a signed link with <code>/resources/{id}/link</code> and put that link on the course page. Signed links work without a key, last up to seven days, and count as downloads in the library’s statistics.</p>

    <h2>Keeping a course catalogue in sync</h2>
    <p>Store <code>meta.next_since</code> from each <code>/changes</code> call and pass it as <code>since</code> next time. <code>updated</code> lists documents to add or refresh; <code>removed</code> lists ids to hide because they were withdrawn. When <code>meta.has_more</code> is true, call again straight away.</p>

    <h2>Moodle</h2>
    <p>The LightYearTech Library repository plugin adds the library to Moodle’s file picker, so teachers can browse by board, level and subject or search, and add a document to any course activity. Install it under <em>Site administration → Plugins → Install plugins</em>, then enable it in <em>Manage repositories</em> with this site’s address and a key.</p>

    <p class="note">Machine-readable description: <a href="<?= e(url('/api/docs?format=json')) ?>">OpenAPI 3 specification</a>.</p>
  </div>
</div>
