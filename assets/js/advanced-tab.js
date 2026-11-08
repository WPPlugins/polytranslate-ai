jQuery(document).ready(function ($) {

  const $postsTable = $('#polytranslate-ai-posts-meta-fields-table');
  const $taxonomiesTable = $('#polytranslate-ai-taxonomies-meta-fields-table');

  // The behavior column is a segmented radio control. The wrapper carries a
  // server-rendered "NN Label" value so sorting never has to walk the radios.
  $.tablesorter.addParser({
    id: 'behavior',
    is: function () {
      return false;
    },
    format: function (text, table, cell) {
      const segments = cell.querySelector('.ptai-behavior-segments');

      return segments ? (segments.getAttribute('data-sort-value') || '') : '';
    },
    parsed: true,
    type: 'text'
  });

  function getTablesorterOptions(searchSelector) {
    return {
      theme: 'blue',
      widthFixed: true,
      widgets: ['filter', 'group', 'zebra'],
      // Grouping follows the column that is being sorted, like v5.5.0, so a
      // click always sorts the whole table.
      sortList: [[0, 0]],
      widgetOptions: {
        filter_external: searchSelector,
        filter_columnFilters: false,
        filter_ignoreCase: false,
        // The behavior values carry a numeric prefix for sorting; keep the
        // group header readable.
        group_formatter: function (txt) {
          return String(txt || '').replace(/^\d+\s+/, '');
        },
        // Click a group header to collapse or expand its rows. Keeping
        // saveGroups off avoids storage work during group rebuilds; the fast
        // behavior-update path moves the headers instead of rebuilding them.
        group_collapsible: true,
        group_saveGroups: false,
      }
    };
  }

  function advancedTablesVisible() {
    return $postsTable.length > 0 && $postsTable.is(':visible');
  }

  let retryFrame = null;

  function initAdvancedTables() {
    // Reveal the wrappers first and unconditionally, like v5.5.0. They ship
    // with inline visibility:hidden, and the state below depends on them being
    // visible, so revealing them inside the guard would deadlock: the guard
    // would never pass and the tables would stay a blank box.
    $('.polytranslate-ai-table-wrapper').css('visibility', 'visible');

    // TableSorter must only initialize while visible, otherwise widthFixed
    // measures hidden columns as zero and the layout breaks on refresh.
    if (!advancedTablesVisible()) {
      // Alpine's $nextTick can still run before the pane is laid out, so the
      // panel is often not visible on the first call. Retry for a few frames
      // instead of giving up, which used to leave the tables uninitialized.
      if (retryFrame === null) {
        let remaining = 30;
        const retry = function () {
          retryFrame = null;
          if (advancedTablesVisible()) {
            initAdvancedTables();
            return;
          }
          if (--remaining > 0) {
            retryFrame = window.requestAnimationFrame(retry);
          }
        };
        retryFrame = window.requestAnimationFrame(retry);
      }
      return;
    }

    if (retryFrame !== null) {
      window.cancelAnimationFrame(retryFrame);
      retryFrame = null;
    }

    if (!$postsTable.hasClass('tablesorter')) {
      $postsTable.tablesorter(getTablesorterOptions('#polytranslate-ai-posts-meta-fields-search'));
    }

    if (!$taxonomiesTable.hasClass('tablesorter')) {
      $taxonomiesTable.tablesorter(getTablesorterOptions('#polytranslate-ai-taxonomies-meta-fields-search'));
    }
  }

  window.ptaiInitAdvancedTables = initAdvancedTables;

  // Bulk apply: set every row in one table to a behavior, optionally keeping
  // the rows that currently use any of the selected behaviors. This only
  // changes the form controls; the normal Save Changes button persists them.
  const bulkI18n = (window.ptaiAdvancedData && window.ptaiAdvancedData.i18n) || {};

  function bulkString(key, fallback) {
    return bulkI18n[key] || fallback;
  }

  function getBulkOptionLabel($select, value) {
    return $select.find('option[value="' + value + '"]').first().text().trim();
  }

  function getBulkExceptionValues($toolbar) {
    return $toolbar
      .find('.ptai-multiselect-menu input[type="checkbox"]:checked')
      .map(function () {
        return this.value;
      })
      .get();
  }

  function updateBulkExceptionSummary($multiselect) {
    const $toolbar = $multiselect.closest('.ptai-bulk-apply');
    const $target = $toolbar.find('.ptai-bulk-target');
    const values = $multiselect
      .find('.ptai-multiselect-menu input[type="checkbox"]:checked')
      .map(function () {
        return this.value;
      })
      .get();
    const labels = values.map(function (value) {
      return getBulkOptionLabel($target, value) || value;
    });
    const $value = $multiselect.find('.ptai-multiselect-value');
    const $count = $multiselect.find('.ptai-multiselect-count');

    if (!labels.length) {
      $value.text($multiselect.data('placeholder') || bulkString('noExceptions', 'No exceptions'));
      $count.prop('hidden', true).text('');
      return;
    }

    let summary = labels.slice(0, 2).join(', ');

    if (labels.length > 2) {
      summary = labels.slice(0, 2).join(', ') + ' ' +
        bulkString('more', '+%s more').replace('%s', labels.length - 2);
    }

    $value.text(summary);
    $count.text(labels.length).prop('hidden', false);
  }

  function closeBulkMenus($except) {
    $('.ptai-multiselect').each(function () {
      if ($except && this === $except[0]) {
        return;
      }

      $(this).find('.ptai-multiselect-toggle').attr('aria-expanded', 'false');
      $(this).find('.ptai-multiselect-menu').prop('hidden', true);
    });
  }

  $(document).on('click', '.ptai-multiselect-toggle', function (event) {
    event.stopPropagation();

    const $multiselect = $(this).closest('.ptai-multiselect');
    const isOpen = $(this).attr('aria-expanded') === 'true';

    closeBulkMenus($multiselect);
    $(this).attr('aria-expanded', isOpen ? 'false' : 'true');
    $multiselect.find('.ptai-multiselect-menu').prop('hidden', isOpen);
  });

  $(document).on('click', function (event) {
    if (!$(event.target).closest('.ptai-multiselect').length) {
      closeBulkMenus();
    }
  });

  $(document).on('keydown', function (event) {
    if (event.key === 'Escape') {
      closeBulkMenus();
    }
  });

  $(document).on('change', '.ptai-multiselect-menu input[type="checkbox"]', function () {
    const $multiselect = $(this).closest('.ptai-multiselect');

    updateBulkExceptionSummary($multiselect);
    $multiselect.closest('.ptai-bulk-apply').find('.ptai-bulk-apply-status').text('');
  });

  $(document).on('click', '.ptai-multiselect-clear', function () {
    const $multiselect = $(this).closest('.ptai-multiselect');

    $multiselect.find('.ptai-multiselect-menu input[type="checkbox"]').prop('checked', false);
    updateBulkExceptionSummary($multiselect);
    $multiselect.closest('.ptai-bulk-apply').find('.ptai-bulk-apply-status').text('');
  });

  $(document).on('change', '.ptai-bulk-target', function () {
    const $toolbar = $(this).closest('.ptai-bulk-apply');

    $toolbar.find('.ptai-bulk-apply-button').prop('disabled', !$(this).val());
    $toolbar.find('.ptai-bulk-apply-status').text('');
  });

  $(document).on('click', '.ptai-bulk-apply-button', function () {
    const $toolbar = $(this).closest('.ptai-bulk-apply');
    const $target = $toolbar.find('.ptai-bulk-target');
    const $status = $toolbar.find('.ptai-bulk-apply-status');
    const target = $target.val();
    const exceptions = getBulkExceptionValues($toolbar);
    const $table = $($toolbar.data('table'));

    if (!target || !$table.length) {
      return;
    }

    const targetLabel = getBulkOptionLabel($target, target);
    const exceptionLabels = exceptions.map(function (value) {
      return getBulkOptionLabel($target, value) || value;
    });
    const scope = exceptionLabels.length
      ? bulkString('allFieldsExcept', 'all fields except those currently set to %s')
        .replace('%s', exceptionLabels.map(function (label) {
          return '"' + label + '"';
        }).join(', '))
      : bulkString('allFields', 'all fields');
    const question = bulkString('confirmSet', 'Set %1$s in this table to "%2$s"?')
      .replace('%1$s', scope)
      .replace('%2$s', targetLabel) + ' ' +
      bulkString('saveNote', 'Changes are not saved until you click Save Changes.');

    if (!window.confirm(question)) {
      return;
    }

    let changed = 0;

    $table.find('.ptai-behavior-segments').each(function () {
      const $segments = $(this);
      const current = $segments.find('input[type="radio"]:checked').val() || 'default';

      if (exceptions.indexOf(current) !== -1 || current === target) {
        return;
      }

      const $next = $segments.find('input[type="radio"][value="' + target + '"]');

      if (!$next.length || $next.prop('disabled')) {
        return;
      }

      $next.prop('checked', true);
      $segments.attr('data-sort-value', $next.attr('data-sort') || '');
      changed++;
    });

    if (!changed) {
      $status.text(bulkString('noFieldsChanged', 'No fields changed.'));
      return;
    }

    closeBulkMenus();

    if ($table.hasClass('tablesorter')) {
      $table.trigger('update', [true]);
      // Rebuild the group rows explicitly. Tablesorter skips widget updates
      // while another widget pass is still running, which can leave the table
      // without its group headers after a bulk change.
      $table.trigger('applyWidgetId', ['group']);
    }

    $status.text(
      (changed === 1
        ? bulkString('appliedOne', 'Applied to %s field. Click Save Changes to keep it.')
        : bulkString('appliedMany', 'Applied to %s fields. Click Save Changes to keep them.')
      ).replace('%s', changed)
    );
  });

  // Keep the cached sort value in sync. The grouping widget adds its header
  // rows with the ".remove-me" class, and tablesorter's updateCell removes
  // those rows without re-applying widgets unless a resort is requested.
  //
  // A full resort is only needed while the table is sorted by Behavior. For
  // every other sort the row order and the group counts stay the same, so
  // update the cached cell and rebuild only the group headers. Deferring the
  // update also lets the radio paint before the table work starts.
  $(document).on('change', '.ptai-behavior-segments input[type="radio"]', function () {
    const $input = $(this);
    const $table = $input.closest('table');
    const $cell = $input.closest('td');

    $input.closest('.ptai-behavior-segments').attr('data-sort-value', $input.attr('data-sort') || '');

    if (!$table.hasClass('tablesorter')) {
      return;
    }

    window.requestAnimationFrame(function () {
      const config = $table[0].config;
      const sort = config && config.sortList && config.sortList[0];
      const sortedByBehavior = sort && sort[0] === 2;

      if (sortedByBehavior) {
        $table.trigger('updateCell', [$cell[0], true]);
        return;
      }

      // updateCell removes the grouping widget's header rows. When the table
      // is not sorted by Behavior, the group headers and their counts do not
      // change, so put the existing headers back instead of rebuilding the
      // whole grouping widget.
      const headers = [];
      $table.find('tr.group-header').each(function () {
        let next = this.nextElementSibling;
        while (next && next.classList.contains('group-header')) {
          next = next.nextElementSibling;
        }
        headers.push({ row: this, parent: this.parentNode, next: next });
      });

      $table.find('tr.group-header').detach();

      try {
        $table.trigger('updateCell', [$cell[0], false]);
      } finally {
        for (let i = headers.length - 1; i >= 0; i--) {
          const header = headers[i];
          header.parent.insertBefore(
            header.row,
            header.next && header.next.parentNode === header.parent ? header.next : null
          );
        }
      }
    });
  });

  // Initialize on load when #advanced is the active tab (refresh/direct link).
  $(window).on('load', function () {
    setTimeout(initAdvancedTables, 50);
  });

  // Recalculate when navigating to #advanced from another tab.
  $(window).on('hashchange', function () {
    if (window.location.hash === '#advanced') {
      setTimeout(initAdvancedTables, 50);
    }
  });

  // In case the tab is already visible before window.load fires.
  initAdvancedTables();

});
