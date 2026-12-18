const ptaiI18n = window.ptaiData?.i18n || {};

// The add-translation screen is an unsaved draft. After the editor box creates the translation, skip the
// editor's "Leave site?" prompt. Registered at load so it runs before the block editor's own listener.
let ptaiSkipLeavePrompt = false;
window.addEventListener('beforeunload', function (event) {
  if (ptaiSkipLeavePrompt) event.stopImmediatePropagation();
}, true);

/** Parse an AJAX reply, ignoring any PHP notice printed before the JSON (C11). */
window.ptaiAjaxJson = function (text) {
  const raw = String(text ?? '');
  const at = raw.indexOf('{"success"');
  return JSON.parse(at === -1 ? raw : raw.slice(at));
};

window.ptaiNotice = {
  clear() {
    jQuery('.ptai-inline-error').remove();
  },
  show($container, message) {
    jQuery('<div>', { class: 'notice notice-error inline ptai-inline-error', role: 'alert' })
      .text(message).appendTo($container);
  },
  // A row action sits in a narrow language cell: show its notice in the row's title cell.
  near(el) {
    const $el = jQuery(el);
    const $bar = $el.closest('.tablenav');
    if ($bar.length) return $bar;
    const $title = $el.closest('tr').children('.column-primary');
    return $title.length ? $title : $el.closest('td, th, div');
  }
};

/**
 * Google Translate (free): Google's website translator runs in one hidden iframe per source language (Google
 * allows one source language per page), on the texts the server asks for. One batch at a time; after each batch
 * Google's own "Show original" puts the frame back and its googtrans cookie is removed.
 */
window.ptaiGoogleFree = {
  chain: Promise.resolve(),
  frames: {},

  run(job) {
    const done = this.chain.then(() => this.translate(job));
    this.chain = done.catch(() => {});
    return done;
  },

  load(from) {
    let frame;
    this.frames[from] ??= new Promise((resolve, reject) => {
      frame = document.createElement('iframe');
      frame.className = 'ptai-google-free-frame';
      frame.setAttribute('aria-hidden', 'true');
      frame.tabIndex = -1;
      document.body.append(frame);
      const doc = frame.contentDocument;
      doc.open();
      doc.write('<!doctype html><html><head><meta charset="utf-8"></head><body><div id="ptai-google-free"></div></body></html>');
      doc.close();
      const timer = setTimeout(() => reject(new Error(ptaiI18n.googleFreeBlocked)), 15000);
      frame.contentWindow.ptaiGoogleFreeInit = async () => {
        new frame.contentWindow.google.translate.TranslateElement({ pageLanguage: from, autoDisplay: false }, 'ptai-google-free');
        for (let i = 0; i < 50; i++) {
          const combo = doc.querySelector('.goog-te-combo');
          if (combo?.options.length > 1) {
            clearTimeout(timer);
            resolve({ frame, doc, combo });
            return;
          }
          await new Promise(r => setTimeout(r, 100));
        }
      };
      const script = doc.createElement('script');
      script.src = 'https://translate.google.com/translate_a/element.js?cb=ptaiGoogleFreeInit';
      script.onerror = () => reject(new Error(ptaiI18n.googleFreeBlocked));
      doc.head.append(script);
    });
    // A failed load can be retried.
    this.frames[from].catch(() => { delete this.frames[from]; frame?.remove(); });
    return this.frames[from];
  },

  async translate({ texts, from, to }) {
    const { frame, doc, combo } = await this.load(from);
    if (![...combo.options].some(option => option.value === to)) {
      throw new Error(ptaiI18n.googleFreeLanguage.replace('%s', to));
    }
    const box = doc.createElement('div');
    box.style.cssText = 'width:1000px;transform:scale(0.01);transform-origin:0 0';
    const cells = texts.map(text => {
      const cell = doc.createElement('div');
      cell.append(doc.importNode(this.inert(text), true));
      box.append(cell);
      return [cell, cell.innerHTML];
    });
    doc.body.append(box);
    const pick = () => {
      combo.value = to;
      combo.dispatchEvent(new Event('change'));
    };
    try {
      pick();
      // Done when every text with letters has changed and nothing moved for a second. A request of Google's
      // can fail now and then, and it does not send it again (#57): after 10 quiet seconds, ask again, twice.
      let last = '', still = performance.now(), tries = 0;
      for (;;) {
        await new Promise(r => setTimeout(r, 250));
        const now = box.innerHTML;
        if (now !== last) [last, still] = [now, performance.now()];
        const waiting = cells.some(([cell, before]) => cell.innerHTML === before && /\p{L}/u.test(cell.textContent));
        if (!waiting && performance.now() - still > 1000) break;
        if (waiting && performance.now() - still > 10000) {
          if (++tries > 2) throw new Error(ptaiI18n.googleFreeTimeout);
          await this.restore(frame);
          pick();
          still = performance.now();
        }
      }
      return cells.map(([cell]) => this.read(cell));
    } finally {
      await this.restore(frame);
      box.remove();
    }
  },

  // Event handler attributes are renamed while the text is on the page, so nothing in it runs.
  inert(html) {
    const template = document.createElement('template');
    template.innerHTML = html;
    template.content.querySelectorAll('*').forEach(el => [...el.attributes].forEach(({ name, value }) => {
      if (name.startsWith('on')) {
        el.removeAttribute(name);
        el.setAttribute('data-ptai-' + name, value);
      }
    }));
    return template.content;
  },

  read(cell) {
    const template = document.createElement('template');
    template.innerHTML = cell.innerHTML;
    template.content.querySelectorAll('font').forEach(font => font.replaceWith(...font.childNodes));
    template.content.querySelectorAll('*').forEach(el => [...el.attributes].forEach(({ name, value }) => {
      if (name.startsWith('data-ptai-on')) {
        el.removeAttribute(name);
        el.setAttribute(name.slice(10), value);
      }
    }));
    return template.innerHTML;
  },

  async restore(frame) {
    const banner = [...frame.contentDocument.querySelectorAll('iframe.skiptranslate, .goog-te-banner-frame')]
      .find(f => { try { return f.contentDocument?.getElementById(':1.restore'); } catch { return false; } });
    banner?.contentDocument.getElementById(':1.restore').click();
    // Google puts the frame back a moment after "Show original".
    for (let i = 0; i < 20 && frame.contentDocument.documentElement.className.includes('translated-'); i++) {
      await new Promise(r => setTimeout(r, 100));
    }
    const cookies = window.cookieStore ? await cookieStore.getAll('googtrans') : [];
    for (const { domain, path } of cookies) {
      await cookieStore.delete(domain ? { name: 'googtrans', domain, path: path || '/' } : { name: 'googtrans', path: path || '/' });
    }
    if (!window.cookieStore) {
      const parts = location.hostname.split('.');
      parts.forEach((_, i) => {
        document.cookie = 'googtrans=; path=/; domain=' + parts.slice(i).join('.') + '; expires=Thu, 01 Jan 1970 00:00:00 GMT';
      });
      document.cookie = 'googtrans=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT';
    }
  }
};

jQuery(function ($) {
  const $modal = $('#ptai-run');
  const $body = $modal.find('tbody');
  const $close = $modal.find('.ptai-dismiss');
  const $action = $modal.find('.ptai-action');
  const $progress = $modal.find('#ptai-run-progress');
  const $bar = $modal.find('progress');
  const $clock = $modal.find('.ptai-clock');
  const $note = $modal.find('.ptai-note');
  let current = null;

  function format(pattern, ...values) {
    return pattern.replace(/%%|%(?:(\d+)\$)?s/g, (match, position) =>
      match === '%%' ? '%' : values[Number(position || 1) - 1]);
  }

  function clock(ms) {
    const seconds = Math.floor(ms / 1000);
    return Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
  }

  function tick(run) {
    const now = performance.now();
    if (!run.editor) {
      const elapsed = now - run.start;
      const done = run.ok + run.failed;
      const left = run.rows.length - done;
      const estimate = done && left ? format(ptaiI18n.timeLeft, clock(elapsed / done * left)) : '';
      $clock.text(estimate ? clock(elapsed) + ' · ' + estimate : clock(elapsed));
    }
    run.active.forEach(row => row.$time.text(Math.floor((now - row.start) / 1000) + 's'));
  }

  function updateTotals(run) {
    const total = run.rows.length;
    const done = run.ok + run.failed;
    if (run.editor) {
      $bar.attr('value', done === total ? 100 : null);
      $note.text(done === total ? '' : ptaiI18n.opensWhenReady);
    } else {
      const percent = Math.round(done / total * 100);
      $progress.text(format(ptaiI18n.progress, done, total, percent));
      $bar.attr('value', percent);
      $note.text(done === total ? format(ptaiI18n.bulkResult, run.ok, run.failed) : ptaiI18n.keepOpen);
    }
    tick(run);
    if (done === total) {
      clearInterval(run.interval);
      run.finished = performance.now();
    }
    const label = done === total ? ptaiI18n.close : ptaiI18n.stop;
    $close.attr('aria-label', label);
    $action.text(label);
  }

  function badge(row, state) {
    const icons = { running: 'update', completed: 'yes-alt', error: 'warning' };
    row.$badge.attr('data-state', state).text(ptaiI18n[state]);
    if (icons[state]) {
      $('<span>').addClass('dashicons dashicons-' + icons[state]).attr('aria-hidden', 'true').prependTo(row.$badge);
    }
  }

  function link(url, label) {
    return $('<a>').attr({ href: url, target: '_blank', rel: 'noopener' }).text(label);
  }

  function parseJson(text) {
    try {
      return window.ptaiAjaxJson(text);
    } catch {
      return undefined;
    }
  }

  // browser: Google Translate (free) translations of the texts the last step asked for, or why it failed.
  function send(run, row, browser) {
    if (!run.active.has(row)) {
      row.start = performance.now();
      if (!run.editor) row.$translation.text(ptaiI18n.translating);
      row.$time.text('0s');
      badge(row, 'running');
      run.active.add(row);
    }
    const post = browser ? { method: 'POST', data: browser } : {};
    row.xhr = $.ajax({ url: row.url + '&run=' + run.id, dataType: 'text', ...post })
      .done((text, status, xhr) => {
        const response = parseJson(text);
        settle(run, row, response, response === undefined ? xhr : undefined);
      })
      .fail(xhr => settle(run, row, parseJson(xhr.responseText), xhr));
  }

  function settle(run, row, response, xhr) {
    if (current !== run) return; // An abort can synchronously invoke the failure callback.
    const data = response?.data;
    if (!xhr && response?.success === true && data?.continue === true) {
      if (!data.browser) {
        send(run, row);
        return;
      }
      row.xhr = null;
      window.ptaiGoogleFree.run(data.browser)
        .then(texts => current === run && send(run, row, { ptai_texts: JSON.stringify(texts) }))
        .catch(error => current === run && send(run, row, { ptai_browser_error: error.message }));
      return;
    }
    run.active.delete(row);
    row.xhr = null;
    row.$time.text(Math.floor((performance.now() - row.start) / 1000) + 's');
    row.$translation.empty();
    if (!xhr && response?.success === true) {
      run.ok++;
      badge(row, 'completed');
      if (!run.editor || !data.edit_link) {
        if (data.edit_link) {
          row.$translation.append(link(data.edit_link, data.title));
          row.$review.append(link(data.edit_link, ptaiI18n.edit));
        } else {
          row.$translation.text(data.title);
        }
        if (data.view_link) row.$review.append(link(data.view_link, data.preview ? ptaiI18n.preview : ptaiI18n.view));
      }
    } else {
      run.failed++;
      badge(row, 'error');
      const message = typeof data === 'string' ? data : data?.message;
      const $error = $(run.editor ? '<div>' : '<tr>').addClass('ptai-error-line');
      const $message = run.editor ? $error.appendTo(row.$item) : $('<td>').attr('colspan', 4).appendTo($error.insertAfter(row.$item));
      row.error = message || (xhr?.status === 0 ? ptaiI18n.networkError : ptaiI18n.unknownError);
      $message.text(row.error);
      const $retry = $('<button type="button">').addClass(run.editor ? 'button' : 'button button-small').text(ptaiI18n.retry).appendTo(row.$review);
      $('<span>').addClass('dashicons dashicons-update').attr('aria-hidden', 'true').prependTo($retry);
      $retry.one('click', () => {
        $action.trigger('focus');
        $retry.remove();
        $error.remove();
        run.failed--;
        if (run.finished !== null) {
          run.start += performance.now() - run.finished; // Exclude time spent reviewing a finished run.
          run.finished = null;
          run.interval = setInterval(() => tick(run), 1000);
        }
        send(run, row);
        updateTotals(run);
      });
    }
    updateTotals(run);
    if (run.editor && response?.success === true && data.edit_link) {
      ptaiSkipLeavePrompt = true;
      $(window).off('beforeunload.edit-post');
      window.location.href = data.edit_link;
    }
  }

  function start(links, opener, action = 'translate') {
    if (current || !links.length) return;
    const editor = $(opener).hasClass('ptai-editor-sidebar-button');
    if (!editor) window.ptaiNotice.clear();
    const destinations = [...new Set(links.map(el => el.dataset.ptaiLang))];
    const sources = new Set(links.map(el => el.dataset.ptaiFrom));
    const from = sources.size === 1 ? links[0].dataset.ptaiFrom : '';
    const run = {
      id: Array.from(crypto.getRandomValues(new Uint32Array(4)), n => n.toString(16).padStart(8, '0')).join(''),
      editor, opener, rows: [], active: new Set(), ok: 0, failed: 0, start: performance.now(), finished: null
    };
    current = run;
    $modal.toggleClass('is-compact', editor);
    $modal.find('.ptai-compact-item, .ptai-compact-review').remove();
    $bar.attr('aria-labelledby', editor ? 'ptai-run-title' : 'ptai-run-progress');
    $modal.find('h2').text(ptaiI18n.aiTranslation + ' · ' + (from ? from + ' → ' : '') + destinations.join(', '));
    const headings = [ptaiI18n.original, ptaiI18n.status, ptaiI18n.time, ptaiI18n.review];
    $modal.find('th').each((i, th) => $(th).text(headings[i]));
    $body.empty();
    const fragment = document.createDocumentFragment();
    links.forEach(el => {
      const $link = $(el);
      const row = {
        url: $link.attr('href') + '&' + action + '=true',
        $translation: $('<div>').addClass('ptai-translation'),
        $badge: $('<span>').addClass('ptai-badge'),
        $time: $(editor ? '<span>' : '<td>').addClass('ptai-seconds'),
        $review: $('<div>').addClass('ptai-review')
      };
      if (editor) {
        const title = $link.attr('data-ptai-title')?.trim();
        row.$item = $('<div>').addClass('ptai-compact-item').prependTo($bar.parent());
        if (title) $('<strong>').text(title).appendTo(row.$item);
        row.$time.text('0s');
        $('<div>').addClass('ptai-compact-status').append(row.$badge, row.$time).appendTo(row.$item);
        row.$translation.appendTo(row.$item);
        row.$review.addClass('ptai-compact-review').insertBefore($action);
      } else {
        let title = $link.closest('tr').find('.row-title').first().text().trim();
        if (!title) title = [el.dataset.ptaiFrom, el.dataset.ptaiLang].filter(Boolean).join(' → ');
        else if (destinations.length > 1) title += ' → ' + el.dataset.ptaiLang;
        row.$item = $('<tr>').appendTo(fragment);
        $('<td>').append($('<small>').text(title), row.$translation).appendTo(row.$item);
        $('<td>').append(row.$badge).appendTo(row.$item);
        row.$time.appendTo(row.$item);
        $('<td>').append(row.$review).appendTo(row.$item);
      }
      badge(row, editor ? 'running' : 'queued');
      run.rows.push(row);
    });
    $body.append(fragment);
    updateTotals(run);
    $modal.prop('hidden', false);
    $close.trigger('focus');
    run.interval = setInterval(() => tick(run), 1000);
    run.rows.forEach((row, idx) => { row.timer = setTimeout(() => send(run, row), idx * 2000); });
  }
  window.ptaiRun = { start };

  function stop(run) {
    run.rows.forEach(row => clearTimeout(row.timer));
    run.active.forEach(row => row.xhr?.abort());
    const fields = { action: 'polytranslate_ai_stop', run: run.id, _ajax_nonce: ptaiData.nonce };
    const body = new FormData();
    Object.entries(fields).forEach(([key, value]) => body.append(key, value));
    if (!navigator.sendBeacon?.(ajaxurl, body)) return $.post(ajaxurl, fields);
  }

  function close(leaving = false) {
    const run = current;
    if (!run) return;
    current = null;
    clearInterval(run.interval);
    const pending = run.finished === null ? stop(run) : null;
    $modal.prop('hidden', true);
    if (run.editor) run.opener.focus();
    else if (!leaving) {
      if (run.finished !== null && run.ok === 0 && run.failed === run.rows.length) {
        const reasons = new Set(run.rows.map(row => row.error));
        window.ptaiNotice.show(window.ptaiNotice.near(run.opener), [...reasons].join('\n'));
        run.opener.focus();
      } else if (pending) pending.always(() => window.location.reload());
      else window.location.reload();
    }
  }

  $close.add($action).on('click', () => close());
  $(document).on('keydown', e => {
    if (!current) return;
    if (e.key === 'Escape') {
      e.preventDefault();
      close();
    } else if (e.key === 'Tab') {
      const outside = !$modal[0].contains(document.activeElement);
      if (e.shiftKey && (outside || document.activeElement === $close[0])) {
        e.preventDefault();
        $action.trigger('focus');
      } else if (!e.shiftKey && (outside || document.activeElement === $action[0])) {
        e.preventDefault();
        $close.trigger('focus');
      }
    }
  });
  window.addEventListener('pagehide', () => {
    if (current && current.finished === null) close(true);
  });

  $(document).on('click', '.ptai-ai-translate-link', function (e) {
    e.preventDefault();
    start([this], this);
  });

  // AI Engine selection handler
  const selectedEngine = $('#polytranslate_ai_api_form_table #polytranslate_ai_api_engine');
  const initial = selectedEngine.val();

  $(`#polytranslate_ai_api_form_table .section[data-section~='${initial}'] input.required`).attr('required', 'required'); // Add required attribute
  $(`#polytranslate_ai_api_form_table .section[data-section~='${initial}']`).show();

  selectedEngine.on('change', function () {
    const selected = $(this).val();
    $('#polytranslate_ai_api_form_table .section input.required').removeAttr('required');
    $(`#polytranslate_ai_api_form_table .section[data-section~='${selected}'] input.required`).attr('required', 'required');
    $('#polytranslate_ai_api_form_table .section').hide();
    $(`#polytranslate_ai_api_form_table .section[data-section~='${selected}']`).show();
  });

  // Google Translate (free, no key): translate one word in this browser and list the site languages Google lacks.
  // The result shows like the other engines' Test Connection.
  $('.ptai-google-free-test').on('click', async function () {
    const button = this;
    const result = button.parentNode.querySelector('.ptai-test-key-result');
    const show = (ok, text) => {
      const span = document.createElement('span');
      span.style.color = ok ? 'green' : 'red';
      span.textContent = (ok ? '✅ ' : '❌ ') + text;
      result.replaceChildren(span);
    };
    window.ptaiNotice.clear();
    button.disabled = true;
    result.style.display = 'inline-block';
    result.innerHTML = '<span style="color:#607d8b;">' + (ptaiI18n.testingConnection || 'Testing...') + '</span>';
    try {
      // One fixed pair that Google always has, so the test checks this browser, not a language.
      const [word] = await window.ptaiGoogleFree.run({ texts: ['Hello'], from: 'en', to: 'fr' });
      const { combo } = await window.ptaiGoogleFree.load('en');
      const codes = [...combo.options].map(option => option.value);
      const missing = ptaiData.googleFreeLangs.filter(([code]) => code !== 'en' && !codes.includes(code)).map(([, name]) => name);
      const text = ptaiI18n.googleFreeWorks.replace('%1$s', 'Hello').replace('%2$s', $('<div>').html(word).text());
      show(true, missing.length ? text + ' ' + ptaiI18n.googleFreeMissing.replace('%s', missing.join(', ')) : text);
    } catch (error) {
      show(false, error.message);
    } finally {
      button.disabled = false;
    }
  });




});


document.addEventListener('alpine:init', () => {
  Alpine.data('ptaiApiTest', () => ({
    nonce: ptaiData.nonce,

    async testApiConnection(event) {
      const button = event.currentTarget;
      const provider = button.dataset.provider;
      const td = button.closest('td');
      const keyInput = td.querySelector('input[type="password"]');
      window.ptaiNotice.clear();

      if (!keyInput?.value.trim()) {
        window.ptaiNotice.show(jQuery(td), ptaiI18n.enterApiKey || 'Please enter your API key first');
        return;
      }

      const apiKey = keyInput.value.trim();
      const resultSpan = td.querySelector('.ptai-test-key-result');

      button.disabled = true;
      resultSpan.style.display = 'inline-block';
      resultSpan.innerHTML = '<span style="color:#607d8b;">' + (ptaiI18n.testingConnection || 'Testing...') + '</span>';

      const formData = new FormData();
      formData.append('action', 'ptai_test_api_connection');
      formData.append('nonce', this.nonce);
      formData.append('provider', provider);
      formData.append('api_key', apiKey);

      try {
        const res = await fetch(ajaxurl, {
          method: 'POST',
          body: formData
        });
        const data = window.ptaiAjaxJson(await res.text());
        const span = document.createElement('span');
        span.style.color = data.success ? 'green' : 'red';
        span.textContent = (data.success ? '✅ ' : '❌ ') + data.data;
        resultSpan.replaceChildren(span);
      } catch (err) {
        resultSpan.innerHTML = '<span style="color:red;">❌ ' + (ptaiI18n.networkError || 'Network error') + '</span>';
        console.error(err);
      } finally {
        button.disabled = false;
      }
    }
  }));
});

