<?php
$fmt = static fn(?string $d): string => $d ? date('j M Y, H:i', strtotime($d)) : '—';
?>
<div class="admin-page-head">
  <div>
    <h1>API keys</h1>
    <p>Keys let Moodle or your own learning platform search the library and give learners documents. Create one key per platform so you can withdraw access separately.</p>
  </div>
  <a class="btn btn-outline" href="<?= e(url('/api/docs')) ?>" target="_blank" rel="noopener"><?= icon('file-text', 16) ?> API reference</a>
</div>

<?php if (!empty($newKey)): ?>
  <div class="card key-reveal" role="status">
    <h2>Your new key</h2>
    <p>Paste it into the platform’s settings now. For security the library only keeps a fingerprint of it, so it cannot be shown again.</p>
    <div class="key-copy">
      <code id="newKeyValue"><?= e($newKey) ?></code>
      <button type="button" class="btn btn-primary btn-sm" data-copy-target="newKeyValue">Copy</button>
    </div>
  </div>
<?php endif; ?>

<div class="api-keys-grid">
  <div class="card" style="padding:0;overflow:hidden;">
    <div class="table-wrap">
      <table class="admin-table">
        <thead><tr><th>Platform</th><th>Access</th><th>Last used</th><th style="text-align:right;">Requests</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
        <?php if ($keys): foreach ($keys as $k): $revoked = !empty($k['revoked_at']); ?>
          <tr<?= $revoked ? ' class="is-muted"' : '' ?>>
            <td><strong><?= e($k['name']) ?></strong><div class="small muted"><code>lyt_<?= e($k['key_prefix']) ?>_…</code> · created <?= e($fmt($k['created_at'])) ?></div></td>
            <td>
              <?php if ($revoked): ?><span class="badge badge-outline">Revoked</span>
              <?php else: ?><span class="badge badge-success"><?= (int)$k['allow_download'] ? 'Search and files' : 'Search only' ?></span><?php endif; ?>
              <div class="small muted"><?= (int)$k['rate_limit_per_minute'] ?> requests a minute</div>
            </td>
            <td class="small nowrap"><?= e($fmt($k['last_used_at'])) ?></td>
            <td style="text-align:right;"><?= number_format((int)$k['request_count']) ?></td>
            <td>
              <?php if (!$revoked): ?>
                <form action="<?= e(url('/admin/api-keys/' . (int)$k['id'] . '/revoke')) ?>" method="post" data-confirm="Revoke “<?= e($k['name']) ?>”? The platform loses access straight away and links it handed out stop working.">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-outline">Revoke</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="5" class="muted" style="text-align:center;padding:32px;">No keys yet. Create one for your Moodle site on the right.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div>
    <div class="card">
      <h2 style="margin:0 0 14px;">New key</h2>
      <form action="<?= e(url('/admin/api-keys')) ?>" method="post">
        <?= csrf_field() ?>
        <div class="form-group">
          <label class="form-label" for="k-name">Platform name</label>
          <input id="k-name" type="text" name="name" class="form-control" required maxlength="120" placeholder="e.g. School Moodle">
        </div>
        <label class="check-pill" style="margin-bottom:14px;">
          <input type="checkbox" name="allow_download" value="1" checked>
          <span>Allow it to fetch files and create links for learners</span>
        </label>
        <div class="form-group">
          <label class="form-label" for="k-rate">Requests a minute</label>
          <input id="k-rate" type="number" name="rate_limit_per_minute" min="10" max="6000" value="600" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label" for="k-origins">Browser origins <span class="opt">(optional)</span></label>
          <textarea id="k-origins" name="allowed_origins" rows="2" class="form-control" placeholder="https://lms.lightyears.tech"></textarea>
          <p class="form-hint">Only needed if a web page calls the API directly from the browser. Server-to-server calls, including Moodle, do not need this.</p>
        </div>
        <button type="submit" class="btn btn-primary">Create key</button>
      </form>
    </div>

    <div class="card">
      <h2 style="margin:0 0 10px;">Connect a platform</h2>
      <ol class="setup-steps">
        <li><strong>Moodle:</strong> <a href="<?= e(url('/integrations/moodle/repository_lightyeartech.zip')) ?>">download the Moodle plugin</a>, install it under Site administration → Plugins → Install plugins, then enable “LightYearTech Library” in Manage repositories and enter <code><?= e($siteUrl) ?></code> and the key.</li>
        <li><strong>Your own platform:</strong> <a href="<?= e(url('/integrations/php/LightYearLibraryClient.php')) ?>">download the PHP client</a> or call the endpoints in the <a href="<?= e(url('/api/docs')) ?>">API reference</a> with <code>Authorization: Bearer &lt;key&gt;</code>.</li>
      </ol>
    </div>
  </div>
</div>
<script>
document.addEventListener('click', function (e) {
  var btn = e.target.closest('[data-copy-target]');
  if (!btn) return;
  var text = document.getElementById(btn.getAttribute('data-copy-target')).textContent;
  navigator.clipboard.writeText(text).then(function () { btn.textContent = 'Copied'; });
});
</script>
