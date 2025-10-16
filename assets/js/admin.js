jQuery(document).ready(function ($) {

  // Initialize the select2 plugin for the language selector
  $(document).on('click', '#polytranslate-ai-translate-link', function (e) {
    e.preventDefault();
    const $link = $(this);

    $.ajax({
      url: $link.attr('href') + '&translate=true',
      beforeSend: function () {
        $('.polytranslate-ai-loader-overlay-container').show();
      },
      success: function (response) {
        $('.polytranslate-ai-loader-overlay-container').hide();
        window.location.reload();
        // For Testing only
        // console.log(response);
      },
      error: function (xhr, status, error) {
        $('.polytranslate-ai-loader-overlay-container').hide();
        //  console.log('Error:', status, error, xhr);
        // Extract error message
        let errorMessage = "Translation failed: Unknown error";
        if (xhr.responseJSON && xhr.responseJSON.data) {
          errorMessage = xhr.responseJSON.data;
        }

        // Show alert
        alert(errorMessage);
      }
    });
  });

  // AI Engine selection handler
  const selectedEngine = $('#polytranslate_ai_api_form_table #polytranslate_ai_api_engine');
  const initial = selectedEngine.val();

  $(`#polytranslate_ai_api_form_table .section[data-section='${initial}'] input.required`).attr('required', 'required'); // Add required attribute
  $(`#polytranslate_ai_api_form_table .section[data-section='${initial}']`).show();

  selectedEngine.on('change', function () {
    const selected = $(this).val();
    $('#polytranslate_ai_api_form_table .section input.required').removeAttr('required');
    $(`#polytranslate_ai_api_form_table .section[data-section='${selected}'] input.required`).attr('required', 'required');
    $('#polytranslate_ai_api_form_table .section').hide();
    $(`#polytranslate_ai_api_form_table .section[data-section='${selected}']`).show();
  });

  // Update Range Input Value
  $('#polytranslate_ai_api_form_table input[type="range"]').on('input', function () {
    const value = $(this).val();
    $(this).next('.range-value').text(value);
  });





});






