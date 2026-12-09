<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:16px;">
  <div>
    <h1 style="margin:0;font-size:1.45rem;color:var(--primary-dark);">
      <?= $mode === 'bulk' ? 'Bulk upload' : 'Upload a document' ?>
    </h1>
    <p style="margin:2px 0 0;color:var(--text-muted);font-size:0.9rem;">
      Accepted: <?= strtoupper(e($allowedExtensions)) ?>. Up to <?= (int)$maxUploadMb ?> MB per file. Codes, years and paper numbers are read from the filename for you to check.
    </p>
  </div>
  <div style="display:flex;gap:8px;">
    <a href="<?= e(url('/admin/upload')) ?>" class="btn btn-sm <?= $mode === 'single' ? 'btn-primary' : 'btn-outline' ?>">Single Upload</a>
    <a href="<?= e(url('/admin/bulk-upload')) ?>" class="btn btn-sm <?= $mode === 'bulk' ? 'btn-primary' : 'btn-outline' ?>">Bulk Upload</a>
  </div>
</div>

<div class="card">
  <form id="resourceUploadForm" action="<?= e(url('/admin/upload')) ?>" method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="upload_mode" value="<?= e($mode) ?>">

    <!-- Drag & Drop Zone -->
    <div id="dropZone" style="border:2px dashed var(--primary-light);border-radius:12px;background:var(--tint);padding:26px;text-align:center;margin-bottom:18px;cursor:pointer;">
      <div style="color:var(--primary);margin-bottom:6px;"><?= icon('upload-cloud', 32) ?></div>
      <div style="font-weight:700;color:var(--primary-dark);">
        <?= $mode === 'bulk' ? 'Drag & drop multiple educational files here, or click to select' : 'Drag & drop your educational file here, or click to browse' ?>
      </div>
      <div style="font-size:0.82rem;color:var(--text-muted);margin-top:4px;">Supports PDF, DOC/DOCX, PPT/PPTX, XLS/XLSX, TXT, PNG, JPG, MP3, MP4</div>
      <input
        id="fileInput"
        type="file"
        name="resource_files[]"
        <?= $mode === 'bulk' ? 'multiple' : '' ?>
        required
        style="margin-top:12px;"
      >
    </div>

    <!-- Auto-detected file review list -->
    <div id="filePreviewQueue" style="display:none;margin-bottom:18px;">
      <h3 style="margin:0 0 8px;font-size:0.98rem;color:var(--primary-dark);">Review Detected File Metadata</h3>
      <div id="fileQueueItems" style="display:flex;flex-direction:column;gap:8px;"></div>
    </div>

    <?php if ($mode === 'single'): ?>
      <div class="form-group">
        <label class="form-label" for="up-title">Resource Title *</label>
        <input id="up-title" type="text" name="title" class="form-control" placeholder="Auto-filled from filename or enter custom title...">
      </div>
    <?php endif; ?>

    <div class="grid-2">
      <div class="form-group">
        <label class="form-label" for="up-board">Examination Board *</label>
        <select id="up-board" name="board_id" class="form-control" required data-board-target="up-level" data-levels-api="<?= e(url('/api/levels')) ?>">
          <option value="">Select Board</option>
          <?php foreach ($boards as $b): ?>
            <option value="<?= (int)$b['id'] ?>" data-slug="<?= e($b['slug']) ?>"><?= e($b['short_name']) ?> — <?= e($b['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label" for="up-level">Educational Level *</label>
        <select id="up-level" name="level_id" class="form-control" required>
          <option value="">Select Level</option>
          <?php foreach ($levels as $l): ?>
            <option value="<?= (int)$l['id'] ?>"><?= e($l['board_short_name']) ?> — <?= e($l['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label class="form-label" for="up-subject">Subject *</label>
        <select id="up-subject" name="subject_id" class="form-control" required>
          <option value="">Select Subject</option>
          <?php foreach ($subjects as $s): ?>
            <option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label" for="up-type">Resource Type *</label>
        <select id="up-type" name="resource_type_id" class="form-control" required>
          <option value="">Select Type</option>
          <?php foreach ($resourceTypes as $t): ?>
            <option value="<?= (int)$t['id'] ?>" data-slug="<?= e($t['slug']) ?>"><?= e($t['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="grid-4">
      <div class="form-group">
        <label class="form-label" for="up-syllabus">Syllabus Code</label>
        <input id="up-syllabus" type="text" name="syllabus_code" class="form-control" placeholder="e.g. 0580 or 4004">
      </div>
      <div class="form-group">
        <label class="form-label" for="up-year">Exam Year</label>
        <input id="up-year" type="number" name="exam_year" min="1990" max="2035" class="form-control" placeholder="e.g. 2023">
      </div>
      <div class="form-group">
        <label class="form-label" for="up-session">Exam Session</label>
        <select id="up-session" name="exam_session" class="form-control">
          <option value="">—</option>
          <option value="May/June">May/June</option>
          <option value="Oct/Nov">Oct/Nov</option>
          <option value="Feb/March">Feb/March</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label" for="up-paper">Paper Number</label>
        <input id="up-paper" type="text" name="paper_number" class="form-control" placeholder="e.g. Paper 2">
      </div>
    </div>

    <div class="grid-3">
      <div class="form-group">
        <label class="form-label" for="up-variant">Paper Variant</label>
        <input id="up-variant" type="text" name="paper_variant" class="form-control" placeholder="e.g. 22">
      </div>
      <div class="form-group">
        <label class="form-label" for="up-lang">Language</label>
        <input id="up-lang" type="text" name="language" class="form-control" value="English">
      </div>
      <div class="form-group">
        <label class="form-label" for="up-author">Original publisher <span class="opt">(if not you)</span></label>
        <input id="up-author" type="text" name="author_publisher" class="form-control" placeholder="e.g. ZIMSEC / OER Author">
      </div>
    </div>

    <div class="form-group">
      <label class="form-label" for="up-desc">Description</label>
      <textarea id="up-desc" name="description" rows="3" class="form-control" placeholder="Summary of topics covered or paper instructions..."></textarea>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label class="form-label" for="up-keywords">Search Keywords (comma-separated)</label>
        <input id="up-keywords" type="text" name="keywords" class="form-control" placeholder="algebra, paper 2, igcse, cambridge">
      </div>
      <div class="form-group">
        <label class="form-label" for="up-thumb">Cover image <span class="opt">(optional)</span></label>
        <input id="up-thumb" type="file" name="thumbnail" accept="image/png,image/jpeg" class="form-control">
        <div class="form-hint">Leave empty for PDFs: page 1 becomes the cover automatically.</div>
      </div>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label class="form-label" for="up-license">License Type</label>
        <input id="up-license" type="text" name="license_type" class="form-control" value="Authorized Educational Use">
      </div>
      <div class="form-group">
        <label class="form-label" for="up-copyright">Copyright &amp; Attribution Details</label>
        <input id="up-copyright" type="text" name="copyright_info" class="form-control" placeholder="e.g. Open Educational Resource / CC BY 4.0">
      </div>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label class="form-label" for="up-related">Link to Companion Resource (Optional)</label>
        <select id="up-related" name="related_resource_id" class="form-control">
          <option value="">None</option>
          <?php foreach ($existingResources as $er): ?>
            <option value="<?= (int)$er['id'] ?>"><?= e($er['title']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label" for="up-reltype">Relationship Type</label>
        <select id="up-reltype" name="relation_type" class="form-control">
          <option value="marking_scheme">Marking Scheme</option>
          <option value="question_paper">Question Paper</option>
          <option value="examiner_report">Examiner Report</option>
          <option value="companion">Companion Material</option>
        </select>
      </div>
    </div>

    <?= \App\Core\View::renderPartial('admin/partials/governance', ['resource' => [], 'collections' => $collections, 'selectedCollections' => []]) ?>

    <div class="grid-2">
      <div class="form-group">
        <label class="form-label" for="up-status">Publication status</label>
        <select id="up-status" name="status" class="form-control">
          <option value="draft">Save as draft</option>
          <option value="published">Publish (needs review status “Under review” or higher)</option>
          <option value="unpublished">Save unpublished</option>
        </select>
      </div>
      <div class="form-group" style="display:flex;align-items:flex-end;gap:12px;">
        <label style="display:flex;align-items:center;gap:8px;font-size:0.88rem;font-weight:600;cursor:pointer;">
          <input type="checkbox" name="allow_duplicate" value="1">
          Allow duplicate checksum
        </label>
      </div>
    </div>

    <div class="alert alert-info" style="margin-bottom:16px;">
      <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-weight:600;">
        <input type="checkbox" name="rights_confirmed" value="1" required style="margin-top:4px;">
        <span>I confirm that this educational material is original, openly licensed, publicly authorized, or otherwise permitted for educational distribution on LightYearTech Library.</span>
      </label>
    </div>

    <!-- Upload Progress Bar -->
    <div id="uploadProgressWrap" style="display:none;margin-bottom:14px;">
      <div style="display:flex;justify-content:space-between;font-size:0.84rem;margin-bottom:4px;">
        <span>Uploading files...</span>
        <span id="uploadProgressPct">0%</span>
      </div>
      <div style="height:10px;background:var(--tint-strong);border-radius:999px;overflow:hidden;">
        <div id="uploadProgressBar" style="height:100%;width:0%;background:var(--primary);transition:width 0.15s ease;"></div>
      </div>
    </div>

    <button type="submit" class="btn btn-primary"><?= icon('upload-cloud', 18) ?> Upload &amp; Save Resource(s)</button>
  </form>
</div>

<script>
(function () {
  var dropZone = document.getElementById('dropZone');
  var fileInput = document.getElementById('fileInput');
  var queueWrap = document.getElementById('filePreviewQueue');
  var queueItems = document.getElementById('fileQueueItems');
  var form = document.getElementById('resourceUploadForm');
  var isBulk = <?= $mode === 'bulk' ? 'true' : 'false' ?>;

  if (dropZone && fileInput) {
    dropZone.addEventListener('dragover', function (e) { e.preventDefault(); dropZone.style.background = '#EDE9FE'; });
    dropZone.addEventListener('dragleave', function () { dropZone.style.background = 'var(--tint)'; });
    dropZone.addEventListener('drop', function (e) {
      e.preventDefault();
      dropZone.style.background = 'var(--tint)';
      if (e.dataTransfer.files.length) {
        fileInput.files = e.dataTransfer.files;
        inspectFiles(fileInput.files);
      }
    });
    fileInput.addEventListener('change', function () { inspectFiles(fileInput.files); });
  }

  function inspectFiles(files) {
    if (!files || !files.length) return;
    queueWrap.style.display = 'block';
    queueItems.innerHTML = '';

    Array.from(files).forEach(function (file, idx) {
      var row = document.createElement('div');
      row.className = 'card';
      row.style.padding = '12px';
      row.style.background = 'var(--surface-subtle)';
      row.textContent = 'Analyzing ' + file.name + ' (' + Math.round(file.size / 1024) + ' KB)...';
      queueItems.appendChild(row);

      fetch('<?= e(url('/admin/api/parse-filename')) ?>?filename=' + encodeURIComponent(file.name))
        .then(function (r) { return r.json(); })
        .then(function (data) {
          var p = data.parsed || {};
          if (!isBulk && idx === 0) {
            var t = document.getElementById('up-title');
            if (t && !t.value) t.value = p.title || '';
            var sy = document.getElementById('up-syllabus');
            if (sy && !sy.value && p.syllabus_code) sy.value = p.syllabus_code;
            var yr = document.getElementById('up-year');
            if (yr && !yr.value && p.exam_year) yr.value = p.exam_year;
            var sess = document.getElementById('up-session');
            if (sess && !sess.value && p.exam_session) sess.value = p.exam_session;
            var pp = document.getElementById('up-paper');
            if (pp && !pp.value && p.paper_number) pp.value = p.paper_number;
            var pv = document.getElementById('up-variant');
            if (pv && !pv.value && p.paper_variant) pv.value = p.paper_variant;
          }
          row.innerHTML = '';
          var top = document.createElement('div');
          top.style.cssText = 'display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;font-size:0.85rem;';
          var strong = document.createElement('strong');
          strong.textContent = file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)';
          top.appendChild(strong);
          row.appendChild(top);

          if (isBulk) {
            var grid = document.createElement('div');
            grid.className = 'grid-4';
            grid.innerHTML =
              '<input type="text" name="item_titles[' + idx + ']" class="form-control" placeholder="Title">' +
              '<input type="text" name="item_syllabi[' + idx + ']" class="form-control" placeholder="Syllabus">' +
              '<input type="number" name="item_years[' + idx + ']" class="form-control" placeholder="Year">' +
              '<input type="text" name="item_papers[' + idx + ']" class="form-control" placeholder="Paper">';
            grid.children[0].value = p.title || file.name;
            grid.children[1].value = p.syllabus_code || '';
            grid.children[2].value = p.exam_year || '';
            grid.children[3].value = p.paper_number || '';
            row.appendChild(grid);
          }
        })
        .catch(function () {});
    });
  }

  if (form && window.XMLHttpRequest) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var wrap = document.getElementById('uploadProgressWrap');
      var bar = document.getElementById('uploadProgressBar');
      var pct = document.getElementById('uploadProgressPct');
      wrap.style.display = 'block';

      var xhr = new XMLHttpRequest();
      xhr.open('POST', form.action, true);
      xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      xhr.upload.onprogress = function (ev) {
        if (ev.lengthComputable) {
          var p = Math.round((ev.loaded / ev.total) * 100);
          bar.style.width = p + '%';
          pct.textContent = p + '%';
        }
      };
      xhr.onload = function () {
        try {
          var res = JSON.parse(xhr.responseText);
          if (res.ok && res.redirect) {
            window.location.href = res.redirect;
            return;
          }
          alert(res.error || 'Upload completed with errors.');
        } catch (_) {
          window.location.href = '<?= e(url('/admin/resources')) ?>';
        }
      };
      xhr.onerror = function () { alert('Network error while uploading.'); };
      xhr.send(new FormData(form));
    });
  }
})();
</script>
