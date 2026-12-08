<?= \App\Core\View::renderPartial('partials/page_head', [
    'breadcrumbs' => $breadcrumbs ?? [],
    'heading' => 'Request a resource',
    'intro' => 'Tell us which paper, syllabus or book you need. No account required.',
]) ?>

<div class="container page-body">
  <div class="two-col">
    <div class="form-card">
      <?php if (!empty($flashSuccess)): ?><div class="alert alert-success" role="status"><?= e($flashSuccess) ?></div><?php endif; ?>
      <?php if (!empty($flashError)): ?><div class="alert alert-danger" role="alert"><?= e($flashError) ?></div><?php endif; ?>

      <form action="<?= e(url('/request-resource')) ?>" method="post">
        <?= csrf_field() ?>
        <div class="form-group">
          <label class="form-label" for="rq-title">What are you looking for?</label>
          <input id="rq-title" type="text" name="title_or_topic" class="form-control" required placeholder="e.g. Mathematics 0580 Paper 22, May/June 2023">
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="rq-board">Exam board <span class="opt">(optional)</span></label>
            <select id="rq-board" name="board_id" class="form-control" data-board-target="rq-level" data-levels-api="<?= e(url('/api/levels')) ?>">
              <option value="">Not sure</option>
              <?php foreach ($boards as $b): ?>
                <option value="<?= (int)$b['id'] ?>"><?= e($b['short_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label" for="rq-level">Level <span class="opt">(optional)</span></label>
            <select id="rq-level" name="level_id" class="form-control">
              <option value="">Not sure</option>
              <?php foreach ($levels as $l): ?>
                <option value="<?= (int)$l['id'] ?>"><?= e($l['board_short_name']) ?> · <?= e($l['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="form-row three">
          <div class="form-group">
            <label class="form-label" for="rq-subject">Subject</label>
            <input id="rq-subject" type="text" name="subject_name" class="form-control" required placeholder="e.g. Mathematics">
          </div>
          <div class="form-group">
            <label class="form-label" for="rq-type">Type <span class="opt">(optional)</span></label>
            <select id="rq-type" name="resource_type_id" class="form-control">
              <option value="">Any</option>
              <?php foreach ($resourceTypes as $t): ?>
                <option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label" for="rq-year">Year <span class="opt">(optional)</span></label>
            <input id="rq-year" type="number" name="exam_year" min="1990" max="<?= (int)date('Y') + 1 ?>" class="form-control" inputmode="numeric">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="rq-details">Anything else? <span class="opt">(optional)</span></label>
          <textarea id="rq-details" name="details" rows="3" class="form-control" placeholder="Variant, session, edition or anything that helps us find the exact document."></textarea>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="rq-name">Your name</label>
            <input id="rq-name" type="text" name="requester_name" class="form-control" required autocomplete="name">
          </div>
          <div class="form-group">
            <label class="form-label" for="rq-email">Email <span class="opt">(optional)</span></label>
            <input id="rq-email" type="email" name="requester_email" class="form-control" autocomplete="email">
            <div class="form-hint">Only used to tell you when it’s added.</div>
          </div>
        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary">Send request</button>
        </div>
      </form>
    </div>

    <aside class="side-note">
      <h2>Getting it added faster</h2>
      <ul>
        <li>Include the syllabus code if you know it (e.g. 0580, 4024).</li>
        <li>Give the paper number and variant (e.g. Paper 2, variant 2).</li>
        <li>Name the session: June, November or March.</li>
      </ul>
      <p style="margin:12px 0 0;">Search the <a href="<?= e(url('/library')) ?>">library</a> first, as the document may already be there under a different name.</p>
    </aside>
  </div>
</div>
