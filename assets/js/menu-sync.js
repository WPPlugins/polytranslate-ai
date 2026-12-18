(function () {
  'use strict';

  var config = window.ptaiMenuSyncData || {};
  var root = document.querySelector('[data-ptai-menu-sync]');

  if (!root || !config.ajaxUrl) {
    return;
  }

  var i18n = config.i18n || {};
  var pairs = config.pairs || [];
  var globalButton = root.querySelector('[data-ptai-sync-now]');

  /**
   * POSTs to one of the plugin endpoints and resolves with the response payload.
   */
  function request(action, params) {
    var body = new FormData();

    body.append('action', action);
    body.append('nonce', config.nonce);

    Object.keys(params || {}).forEach(function (key) {
      body.append(key, params[key]);
    });

    return fetch(config.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: body
    }).then(function (response) {
      return response.text();
    }).then(function (text) {
      var json = window.ptaiAjaxJson(text);
      if (!json || !json.success) {
        throw new Error(errorMessage(json));
      }

      return json.data || {};
    });
  }

  function errorMessage(json) {
    if (json && json.data) {
      if (typeof json.data === 'string') {
        return json.data;
      }

      if (json.data.message) {
        return json.data.message;
      }
    }

    return i18n.error || 'Error';
  }

  function cardFor(location) {
    return root.querySelector('[data-ptai-location="' + location + '"]');
  }

  function pillLabel(state) {
    if (!state.available) {
      return i18n.unavailable || 'Unavailable';
    }

    return state.enabled ? (i18n.synced || 'Synced') : (i18n.notSynced || 'Not synced');
  }

  function reasonLabel(reason) {
    switch (reason) {
      case 'one_language':
        return i18n.oneLanguage || '';

      case 'no_reference':
        return i18n.noReference || '';

      case 'same_menu':
        return i18n.sameMenuFull || '';

      case 'conflict':
        return i18n.conflict || '';

      case 'no_menu':
        return i18n.noMenu || '';

      default:
        return '';
    }
  }

  function chipReasonLabel(reason) {
    if (reason === 'same_menu') {
      return i18n.sameMenu || '';
    }

    if (reason === 'conflict') {
      return i18n.conflictShort || '';
    }

    return i18n.noMenu || '';
  }

  function subtitleLabel(state) {
    if (!state.available) {
      return reasonLabel(state.reason);
    }

    if (!state.enabled) {
      return i18n.notSyncing || '';
    }

    var label = (i18n.syncing || '%1$s of %2$s')
      .replace('%1$s', state.linked_count)
      .replace('%2$s', state.total_languages);

    var translation = parseInt(state.pending_translation, 10) || 0;
    var published = parseInt(state.pending_published, 10) || 0;
    var parts = [];

    if (translation > 0) {
      parts.push(((translation === 1 ? i18n.pendingOne : i18n.pendingMany) || '').replace('%s', translation));
    }

    if (published > 0) {
      parts.push(((published === 1 ? i18n.pendingPublishedOne : i18n.pendingPublishedMany) || '').replace('%s', published));
    }

    if (parts.length) {
      label += ' · ' + parts.join(' · ');
    }

    return label;
  }

  function renderChips(container, state) {
    if (!container) {
      return;
    }

    var languages = state.languages || {};

    container.textContent = '';

    Object.keys(languages).forEach(function (lang) {
      var language = languages[lang];
      var isDefault = !!language.is_default;
      var chip;

      // A language without a menu gets a button that creates and assigns one on the spot.
      if (!language.menu_id && (isDefault || (language.state === 'unavailable' && language.reason === 'no_menu'))) {
        chip = document.createElement('button');
        chip.type = 'button';
        chip.className = 'ptai-ms-chip is-create';
        chip.setAttribute('data-ptai-create', lang);
        chip.setAttribute('aria-label', (i18n.createFor || 'Create a menu for %s').replace('%s', language.name));
        chip.textContent = (i18n.create || '%s · Create menu').replace('%s', language.name);
      } else if (isDefault) {
        chip = document.createElement('span');
        chip.className = 'ptai-ms-chip is-reference';
        chip.textContent = (i18n.reference || '%s · Default').replace('%s', language.name);
      } else if (language.state === 'unavailable') {
        chip = document.createElement('span');
        chip.className = 'ptai-ms-chip is-disabled';
        chip.title = reasonLabel(language.reason);
        chip.textContent = language.name + ' · ' + chipReasonLabel(language.reason);
      } else {
        chip = document.createElement('button');
        chip.type = 'button';
        chip.className = 'ptai-ms-chip';
        chip.setAttribute('data-ptai-lang', lang);
        chip.setAttribute('aria-pressed', language.state === 'on' ? 'true' : 'false');

        if (language.state === 'on') {
          var check = document.createElement('span');
          check.className = 'ptai-ms-check';
          check.setAttribute('aria-hidden', 'true');
          check.textContent = '\u2713';
          chip.appendChild(check);
        }

        chip.appendChild(document.createTextNode(language.name));
      }

      container.appendChild(chip);
    });
  }

  function renderState(card, state) {
    if (!card || !state || !state.location) {
      return;
    }

    var pill = card.querySelector('[data-ptai-pill]');
    var subtitle = card.querySelector('[data-ptai-subtitle]');
    var toggle = card.querySelector('[data-ptai-toggle]');

    if (pill) {
      pill.textContent = pillLabel(state);
      pill.className = 'ptai-ms-pill';

      if (state.available) {
        pill.className += state.enabled ? ' is-synced' : ' is-idle';
      }
    }

    if (subtitle) {
      subtitle.textContent = subtitleLabel(state);
    }

    if (toggle) {
      toggle.setAttribute('aria-checked', state.enabled ? 'true' : 'false');
      toggle.disabled = !state.available;
    }

    renderChips(card.querySelector('[data-ptai-chips]'), state);
  }

  function clearError(card) {
    var error = card ? card.querySelector('[data-ptai-error]') : null;

    if (error) {
      error.textContent = '';
      error.hidden = true;
    }
  }

  function setError(card, message) {
    var error = card ? card.querySelector('[data-ptai-error]') : null;

    if (error) {
      error.textContent = message || i18n.error || '';
      error.hidden = false;
    }
  }

  function showSaved(card) {
    var saved = card ? card.querySelector('[data-ptai-saved]') : null;

    if (!saved) {
      return;
    }

    saved.textContent = i18n.saved || 'Saved';

    if (saved.ptaiTimer) {
      clearTimeout(saved.ptaiTimer);
    }

    saved.ptaiTimer = setTimeout(function () {
      saved.textContent = '';
    }, 2000);
  }

  function updateLastSync(label) {
    var element = root.querySelector('[data-ptai-last-sync]');

    if (element && label) {
      element.textContent = label;
    }
  }

  function setBusy(card, busy) {
    if (card) {
      card.classList.toggle('is-busy', !!busy);
    }
  }

  function buttonBusy(label) {
    if (!globalButton) {
      return;
    }

    globalButton.disabled = true;
    globalButton.textContent = label;
  }

  function buttonIdle() {
    if (!globalButton) {
      return;
    }

    globalButton.disabled = false;
    globalButton.textContent = i18n.syncNow || 'Sync now';
  }

  function applyResponse(data, location) {
    var card = cardFor(location);

    if (card && data.state) {
      renderState(card, data.state);
    }

    if (data.last_sync_label) {
      updateLastSync(data.last_sync_label);
    }

    if (data.pairs) {
      pairs = data.pairs;
    }
  }

  /**
   * Runs one request per location/language pair, sequentially.
   */
  function syncPairs(list) {
    if (!list || !list.length) {
      return Promise.resolve();
    }

    var total = list.length;
    var done = 0;

    buttonBusy((i18n.syncingNow || 'Syncing… %1$s/%2$s').replace('%1$s', '0').replace('%2$s', String(total)));

    return list.reduce(function (chain, pair) {
      return chain.then(function () {
        done++;
        buttonBusy((i18n.syncingNow || 'Syncing… %1$s/%2$s').replace('%1$s', String(done)).replace('%2$s', String(total)));

        var card = cardFor(pair.location);

        setBusy(card, true);

        return request('ptai_menu_sync_now', { location: pair.location, lang: pair.lang })
          .then(function (data) {
            applyResponse(data, pair.location);
          })
          .catch(function (error) {
            setError(cardFor(pair.location), error.message);
          })
          .finally(function () {
            setBusy(cardFor(pair.location), false);
          });
      });
    }, Promise.resolve()).then(function () {
      buttonIdle();
    });
  }

  function locationPairs(location) {
    return pairs.filter(function (pair) {
      return pair.location === location;
    });
  }

  function onToggle(toggle) {
    var card = toggle.closest('[data-ptai-location]');
    var location = card ? card.getAttribute('data-ptai-location') : '';
    var next = toggle.getAttribute('aria-checked') !== 'true';

    if (!location) {
      return;
    }

    clearError(card);
    toggle.disabled = true;

    request('ptai_menu_sync_toggle_location', { location: location, enabled: next ? '1' : '0' })
      .then(function (data) {
        applyResponse(data, location);
        showSaved(card);

        // Turning a location on syncs it right away.
        return next ? syncPairs(locationPairs(location)) : null;
      })
      .catch(function (error) {
        toggle.setAttribute('aria-checked', next ? 'false' : 'true');
        toggle.disabled = false;
        setError(card, error.message);
      });
  }

  function onChip(chip) {
    var card = chip.closest('[data-ptai-location]');
    var location = card ? card.getAttribute('data-ptai-location') : '';
    var lang = chip.getAttribute('data-ptai-lang');
    var next = chip.getAttribute('aria-pressed') !== 'true';

    if (!location || !lang) {
      return;
    }

    clearError(card);
    chip.disabled = true;

    request('ptai_menu_sync_toggle_language', { location: location, lang: lang, enabled: next ? '1' : '0' })
      .then(function (data) {
        applyResponse(data, location);
        showSaved(card);

        return next ? syncPairs([{ location: location, lang: lang }]) : null;
      })
      .catch(function (error) {
        chip.setAttribute('aria-pressed', next ? 'false' : 'true');
        chip.disabled = false;
        setError(card, error.message);
      });
  }

  /**
   * Creates a menu for a language that has none, then syncs the location.
   */
  function onCreate(chip) {
    var card = chip.closest('[data-ptai-location]');
    var location = card ? card.getAttribute('data-ptai-location') : '';
    var lang = chip.getAttribute('data-ptai-create');

    if (!location || !lang) {
      return;
    }

    clearError(card);
    chip.disabled = true;
    setBusy(card, true);

    request('ptai_menu_sync_create_menu', { location: location, lang: lang })
      .then(function (data) {
        applyResponse(data, location);
        showSaved(card);

        return syncPairs(locationPairs(location));
      })
      .catch(function (error) {
        chip.disabled = false;
        setError(card, error.message);
      })
      .finally(function () {
        setBusy(card, false);
      });
  }

  root.addEventListener('click', function (event) {
    var target = event.target;

    if (!target || typeof target.closest !== 'function') {
      return;
    }

    var toggle = target.closest('[data-ptai-toggle]');

    if (toggle) {
      event.preventDefault();
      onToggle(toggle);
      return;
    }

    var chip = target.closest('[data-ptai-lang]');

    if (chip) {
      event.preventDefault();
      onChip(chip);
      return;
    }

    var create = target.closest('[data-ptai-create]');

    if (create) {
      event.preventDefault();
      onCreate(create);
      return;
    }

    var button = target.closest('[data-ptai-sync-now]');

    if (button) {
      event.preventDefault();
      syncPairs(pairs.slice());
    }
  });
})();
