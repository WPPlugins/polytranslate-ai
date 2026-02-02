jQuery(document).ready(function ($) {
    
  //-------------------- Advanced Tab ------------//
  $("#polytranslate-ai-posts-meta-fields-table").tablesorter({
    widthFixed: true,
    widgets: ["filter", "zebra"],
    widgetOptions: {
      filter_external: '#polytranslate-ai-posts-meta-fields-search',
      filter_columnFilters: false,
      filter_ignoreCase: false,
    }
  });

  $("#polytranslate-ai-taxonomies-meta-fields-table").tablesorter({
    widthFixed: true,
    widgets: ["filter", "zebra"],
    widgetOptions: {
      filter_external: '#polytranslate-ai-taxonomies-meta-fields-search',
      filter_columnFilters: false,
      filter_ignoreCase: false,
    }
  });

  $("#polytranslate-ai-taxonomies-meta-fields-table input[type='checkbox'], #polytranslate-ai-posts-meta-fields-table input[type='checkbox']").change(function () {
    $(this).closest('tr').find('td').css({
      'background-color': this.checked ? '#00bcd4' : '',
      'color': this.checked ? 'black' : ''
    });
  });

  // Trigger change event for already checked checkboxes
  $("#polytranslate-ai-taxonomies-meta-fields-table input[type='checkbox']:checked, #polytranslate-ai-posts-meta-fields-table input[type='checkbox']:checked").trigger('change');

  
});