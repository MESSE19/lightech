<h1 style="margin:0 0 16px;font-size:1.45rem;color:var(--primary-dark);">Website Branding &amp; Settings</h1>
<div class="card" style="max-width:820px;">
  <form action="<?= e(url('/admin/settings')) ?>" method="post">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="form-group">
        <label class="form-label">Platform Name</label>
        <input type="text" name="site_name" class="form-control" value="<?= e($settings['site_name'] ?? 'LightYearTech Library') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Platform Slogan</label>
        <input type="text" name="site_slogan" class="form-control" value="<?= e($settings['site_slogan'] ?? 'Knowledge Without Boundaries') ?>">
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Hero Tagline</label>
      <input type="text" name="site_tagline" class="form-control" value="<?= e($settings['site_tagline'] ?? '') ?>">
    </div>
    <div class="grid-3">
      <div class="form-group">
        <label class="form-label">Contact Email</label>
        <input type="email" name="contact_email" class="form-control" value="<?= e($settings['contact_email'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Contact Phone</label>
        <input type="text" name="contact_phone" class="form-control" value="<?= e($settings['contact_phone'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Address</label>
        <input type="text" name="contact_address" class="form-control" value="<?= e($settings['contact_address'] ?? '') ?>">
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Announcement Banner (leave blank to hide)</label>
      <input type="text" name="announcement_banner" class="form-control" value="<?= e($settings['announcement_banner'] ?? '') ?>">
    </div>
    <div class="form-group">
      <label class="form-label" for="s-purpose">Library purpose <span class="opt">(one sentence, shown at the top of the home page)</span></label>
      <textarea id="s-purpose" name="library_purpose" rows="2" class="form-control"><?= e($settings['library_purpose'] ?? '') ?></textarea>
    </div>
    <div class="form-group">
      <label class="form-label" for="s-empty">Message while the library is empty <span class="opt">(what is coming and when)</span></label>
      <textarea id="s-empty" name="empty_state_note" rows="2" class="form-control"><?= e($settings['empty_state_note'] ?? '') ?></textarea>
    </div>
    <div class="form-group">
      <label class="form-label">Legal Disclaimer Text</label>
      <textarea name="disclaimer_text" rows="2" class="form-control"><?= e($settings['disclaimer_text'] ?? '') ?></textarea>
    </div>
    <div class="grid-3">
      <div class="form-group">
        <label class="form-label">Max Upload Size (MB)</label>
        <input type="number" name="max_upload_mb" min="1" max="500" class="form-control" value="<?= e($settings['max_upload_mb'] ?? '50') ?>">
      </div>
      <div class="form-group">
        <label class="form-label" for="set-compress">Compress PDFs larger than (MB)</label>
        <input id="set-compress" type="number" name="pdf_compress_above_mb" min="1" max="500" class="form-control" value="<?= e($settings['pdf_compress_above_mb'] ?? '33') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Resources Per Page</label>
        <input type="number" name="resources_per_page" min="6" max="48" class="form-control" value="<?= e($settings['resources_per_page'] ?? '12') ?>">
      </div>
      <div class="form-group">
        <label class="form-label" for="set-retention">Days in the trash before permanent deletion</label>
        <input id="set-retention" type="number" name="trash_retention_days" min="7" max="3650" class="form-control" value="<?= e($settings['trash_retention_days'] ?? '30') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Allowed Extensions</label>
        <input type="text" name="allowed_extensions" class="form-control" value="<?= e($settings['allowed_extensions'] ?? '') ?>">
      </div>
    </div>
    <button type="submit" class="btn btn-primary">Save Settings</button>
  </form>
</div>
