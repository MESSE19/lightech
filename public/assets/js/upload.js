(function () {
  'use strict';

  var CHUNK = 8 * 1024 * 1024;
  var MAX_RETRIES = 4;

  function randomId() {
    var bytes = new Uint8Array(16);
    (window.crypto || window.msCrypto).getRandomValues(bytes);
    return Array.prototype.map.call(bytes, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  }

  function wait(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

  function send(url, body, onProgress) {
    return new Promise(function (resolve, reject) {
      var xhr = new XMLHttpRequest();
      xhr.open('POST', url, true);
      xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      xhr.setRequestHeader('Accept', 'application/json');
      if (onProgress) {
        xhr.upload.onprogress = function (e) { if (e.lengthComputable) onProgress(e.loaded); };
      }
      xhr.onload = function () { resolve(xhr); };
      xhr.onerror = function () { reject(new Error('The connection dropped.')); };
      xhr.send(body);
    });
  }

  function json(xhr) {
    try { return JSON.parse(xhr.responseText); } catch (e) { return null; }
  }

  function statusMessage(xhr) {
    if (xhr.status === 413) return 'The server refused the file because it is too large.';
    if (xhr.status === 419 || xhr.status === 403) return 'Your session expired. Reload the page and try again.';
    if (xhr.status === 502 || xhr.status === 504) return 'The server took too long to respond. Check the documents list before retrying.';
    return 'Upload failed (HTTP ' + xhr.status + ').';
  }

  function sendChunk(url, csrf, file, id, index, total, onProgress) {
    var attempt = 0;
    function tryOnce() {
      var start = index * CHUNK;
      var body = new FormData();
      body.append('_csrf', csrf);
      body.append('upload_id', id);
      body.append('index', String(index));
      body.append('total', String(total));
      body.append('size', String(file.size));
      body.append('name', file.name);
      body.append('chunk', file.slice(start, Math.min(start + CHUNK, file.size)), 'chunk');
      return send(url, body, onProgress).then(function (xhr) {
        var res = json(xhr);
        if (xhr.status === 200 && res && res.ok) return res;
        if (res && res.error && xhr.status === 422 && !/retry/i.test(res.error)) throw new Error(res.error);
        throw new Error(res && res.error ? res.error : statusMessage(xhr));
      }).catch(function (err) {
        attempt++;
        if (attempt > MAX_RETRIES || /expired|too large|at most|not valid|does not match/i.test(err.message)) throw err;
        return wait(1500 * attempt).then(tryOnce);
      });
    }
    return tryOnce();
  }

  function uploadFile(url, csrf, file, report) {
    var id = randomId();
    var total = Math.max(1, Math.ceil(file.size / CHUNK));
    var index = 0;
    function next() {
      if (index >= total) return Promise.resolve(id);
      var base = index * CHUNK;
      return sendChunk(url, csrf, file, id, index, total, function (loaded) { report(base + loaded); })
        .then(function () { index++; report(Math.min(file.size, index * CHUNK)); return next(); });
    }
    return next();
  }

  function statusBox(form) {
    var box = form.querySelector('[data-upload-status]');
    if (!box) {
      box = document.createElement('div');
      box.setAttribute('data-upload-status', '');
      var btn = form.querySelector('[type=submit]');
      (btn ? btn.parentNode : form).insertBefore(box, btn || null);
    }
    box.className = 'upload-status';
    box.innerHTML = '<div class="upload-status-row"><span class="upload-status-label"></span><span class="upload-status-pct"></span></div>' +
      '<div class="upload-status-track"><div class="upload-status-bar"></div></div><p class="upload-status-error" role="alert" hidden></p>';
    box.hidden = false;
    return {
      label: function (t) { box.querySelector('.upload-status-label').textContent = t; },
      pct: function (p) {
        box.querySelector('.upload-status-bar').style.width = p + '%';
        box.querySelector('.upload-status-pct').textContent = p === null ? '' : p + '%';
      },
      busy: function (on) { box.classList.toggle('is-processing', on); },
      error: function (t) {
        var el = box.querySelector('.upload-status-error');
        el.textContent = t; el.hidden = false; box.classList.add('has-error'); box.classList.remove('is-processing');
      }
    };
  }

  function submitChunked(form) {
    var inputs = Array.prototype.filter.call(form.querySelectorAll('input[type=file][data-chunk]'), function (i) { return i.files && i.files.length; });
    var csrfInput = form.querySelector('input[name=_csrf]');
    var chunkUrl = form.getAttribute('data-chunked-upload');
    var threshold = parseInt(form.getAttribute('data-compress-above') || '0', 10);
    var button = form.querySelector('[type=submit]');
    var ui = statusBox(form);

    var queue = [];
    inputs.forEach(function (input) {
      Array.prototype.forEach.call(input.files, function (file) { queue.push({ input: input, file: file }); });
    });
    var totalBytes = queue.reduce(function (s, q) { return s + q.file.size; }, 0) || 1;
    var bigPdf = queue.some(function (q) { return threshold > 0 && q.file.size > threshold && /\.pdf$/i.test(q.file.name); });
    var doneBytes = 0;
    var tokens = [];

    if (button) button.disabled = true;
    ui.label(queue.length > 1 ? 'Uploading ' + queue.length + ' files…' : 'Uploading ' + queue[0].file.name + '…');
    ui.pct(0);

    var chain = Promise.resolve();
    queue.forEach(function (q, i) {
      chain = chain.then(function () {
        if (queue.length > 1) ui.label('Uploading file ' + (i + 1) + ' of ' + queue.length + ': ' + q.file.name);
        return uploadFile(chunkUrl, csrfInput ? csrfInput.value : '', q.file, function (loaded) {
          ui.pct(Math.min(100, Math.floor(((doneBytes + loaded) / totalBytes) * 100)));
        }).then(function (token) {
          doneBytes += q.file.size;
          tokens.push({ name: q.input.name.replace(/\[\]$/, ''), token: token });
        });
      });
    });

    return chain.then(function () {
      var body = new FormData(form);
      inputs.forEach(function (input) { body.delete(input.name); });
      tokens.forEach(function (t) { body.append('chunked[' + t.name + '][]', t.token); });
      ui.pct(100);
      ui.busy(true);
      ui.label(bigPdf ? 'Compressing the PDF to make it lighter to download. This can take a minute…' : 'Saving…');
      return send(form.action, body);
    }).then(function (xhr) {
      var res = json(xhr);
      if (res) {
        if (res.ok && res.redirect) { window.location.href = res.redirect; return; }
        if (res.ok) { window.location.href = xhr.responseURL || window.location.href; return; }
        throw new Error(res.error || 'Upload failed.');
      }
      if (xhr.status >= 200 && xhr.status < 400) { window.location.href = xhr.responseURL || window.location.href; return; }
      throw new Error(statusMessage(xhr));
    }).catch(function (err) {
      ui.error(err.message || 'Upload failed.');
      if (button) button.disabled = false;
    });
  }

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-chunked-upload')) return;
    if (!window.FormData || !window.Promise || !Blob.prototype.slice) return;
    var hasFiles = Array.prototype.some.call(form.querySelectorAll('input[type=file][data-chunk]'), function (i) { return i.files && i.files.length; });
    if (!hasFiles) return;
    e.preventDefault();
    submitChunked(form);
  });
})();
