<?= \App\Core\View::renderPartial('partials/page_head', [
    'breadcrumbs' => $breadcrumbs ?? [],
    'heading' => 'Copyright takedown request',
    'intro' => 'For rights holders and their representatives. We review every notice and remove material where the claim is valid.',
]) ?>

<div class="container page-body">
  <div class="two-col">
    <div class="form-card">
      <?php if (!empty($flashSuccess)): ?><div class="alert alert-success" role="status"><?= e($flashSuccess) ?></div><?php endif; ?>
      <?php if (!empty($flashError)): ?><div class="alert alert-danger" role="alert"><?= e($flashError) ?></div><?php endif; ?>

      <form action="<?= e(url('/takedown-request')) ?>" method="post">
        <?= csrf_field() ?>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="td-name">Name of rights holder or representative</label>
            <input id="td-name" type="text" name="reporter_name" class="form-control" required autocomplete="name">
          </div>
          <div class="form-group">
            <label class="form-label" for="td-email">Email</label>
            <input id="td-email" type="email" name="reporter_email" class="form-control" required autocomplete="email">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="td-res">Document</label>
          <select id="td-res" name="resource_id" class="form-control">
            <option value="">Choose a document, or enter its link below</option>
            <?php foreach ($resources as $r): ?>
              <option value="<?= (int)$r['id'] ?>"><?= e($r['title']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="td-url">Link or title <span class="opt">(if not in the list)</span></label>
          <input id="td-url" type="text" name="resource_url" class="form-control" placeholder="<?= e(url('/resource/')) ?>…">
        </div>

        <div class="form-group">
          <label class="form-label" for="td-details">Basis of your claim</label>
          <textarea id="td-details" name="details" rows="5" class="form-control" required placeholder="Identify the copyrighted work and confirm that you are the owner or are authorised to act for the owner."></textarea>
        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary">Send notice</button>
        </div>
      </form>
    </div>
    <aside class="side-note">
      <h2>What happens next</h2>
      <ul>
        <li>Staff review the notice and reply by email.</li>
        <li>Where the claim is valid, the document is unpublished.</li>
      </ul>
      <p style="margin:12px 0 0;">Read our <a href="<?= e(url('/copyright-policy')) ?>">copyright policy</a>.</p>
    </aside>
  </div>
</div>
