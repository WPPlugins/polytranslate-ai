const ptaiI18n = window.ptaiData?.i18n || {};

let ptaiLoaderTimer = null;

window.ptaiShowLoader = function (message, total) {
  let seconds = 0;
  jQuery('.polytranslate-ai-loader-text').text(message || '');
  jQuery('.polytranslate-ai-loader-timer').text('0s');
  jQuery('.polytranslate-ai-loader-overlay-container svg.loader-overlay text').text(total ? '0/' + total : '');
  clearInterval(ptaiLoaderTimer);
  ptaiLoaderTimer = setInterval(function () {
    seconds++;
    jQuery('.polytranslate-ai-loader-timer').text(seconds + 's');
  }, 1000);
  jQuery('.polytranslate-ai-loader-overlay-container').show();
};

window.ptaiHideLoader = function () {
  clearInterval(ptaiLoaderTimer);
  jQuery('.polytranslate-ai-loader-overlay-container').hide();
};

jQuery(document).ready(function ($) {

  // Single translation handler
  $(document).on('click', '.ptai-ai-translate-link', function (e) {
    e.preventDefault();
    const $link = $(this);

    $.ajax({
      url: $link.attr('href') + '&translate=true',
      beforeSend: function () {
        ptaiShowLoader(ptaiI18n.translatingPleaseWait || 'Translating… please wait');
      },
      success: function (response) {
        ptaiHideLoader();
        window.location.reload();
        // For Testing only
        // console.log(response);
      },
      error: function (xhr, status, error) {
        ptaiHideLoader();
        //  console.log('Error:', status, error, xhr);
        // Extract error message
        let errorMessage = ptaiI18n.translationFailed || 'Translation failed: Unknown error';
        if (xhr.responseJSON && xhr.responseJSON.data) {
          errorMessage = xhr.responseJSON.data;
        }

        // Show alert
        alert(errorMessage);
      }
    });
  });

  // Single retranslate handler (posts & terms)
  $(document).on('click', '.ptai-ai-retranslate-link', function (e) {
    e.preventDefault();
    const $link = $(this);

    $.ajax({
      url: $link.attr('href') + '&retranslate=true',
      beforeSend: function () {
        ptaiShowLoader(ptaiI18n.retranslatingPleaseWait || 'Retranslating… please wait');
      },
      success: function () {
        ptaiHideLoader();
        window.location.reload();
      },
      error: function (xhr) {
        ptaiHideLoader();
        let errorMessage = ptaiI18n.retranslationFailed || 'Retranslation failed: Unknown error';
        if (xhr.responseJSON && xhr.responseJSON.data) {
          errorMessage = xhr.responseJSON.data;
        }
        alert(errorMessage);
      }
    });
  });

  // Retranslate all handler (posts & terms)
  $(document).on('click', '.ptai-ai-retranslate-all-link', function (e) {
    e.preventDefault();
    const selectedUrls = [];
    // Get all target languages Links
    const targetLanguages = $(this).closest('tr').find('td > a.ptai-ai-retranslate-link');
    targetLanguages.each(function () {
      const theUrl = $(this).attr('href');
      selectedUrls.push(theUrl);
    });

    // Check if URLs were found
    if (selectedUrls.length === 0) {
      alert(ptaiI18n.noMatches || 'No matching translations found for the selected language');
      return;
    }

    // Process translations
    // Helper to delay execution
    function delay(ms) {
      return new Promise(resolve => setTimeout(resolve, ms));
    }

    ptaiShowLoader(ptaiI18n.retranslatingPleaseWait || 'Retranslating… please wait', selectedUrls.length);

    let count = 0;
    const promises = selectedUrls.map((url, idx) =>
      delay(idx * 2000) // 2 seconds delay per request, sequentially spaced
        .then(() => {
          return $.ajax({
            url: url + '&retranslate=true',
            method: 'GET',
            success: () => {
              count++;
              $('.polytranslate-ai-loader-overlay-container svg.loader-overlay text').text(count + '/' + selectedUrls.length);
            },
          });
        })
    );

    Promise.allSettled(promises)
      .then(results => {
        const failed = results.filter(r => r.status === 'rejected');
        const succeeded = results.filter(r => r.status === 'fulfilled').length;

        $('.polytranslate-ai-loader-overlay-container svg.loader-overlay text').text(selectedUrls.length + '/' + selectedUrls.length);

        setTimeout(() => {
          ptaiHideLoader();
          if (failed.length > 0) {
            const errorMessages = failed.map(r => r.reason?.responseJSON?.data || ptaiI18n.unknownError || 'Unknown error').join('\n');
            const summary = (ptaiI18n.bulkResult || '%1$s translation(s) succeeded, %2$s failed:')
              .replace('%1$s', succeeded)
              .replace('%2$s', failed.length);
            alert(summary + '\n' + errorMessages);
          }
          window.location.reload();
        }, 1000);
      });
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

  // Update Range Input Value
  $('#polytranslate_ai_api_form_table input[type="range"]').on('input', function () {
    const value = $(this).val();
    $(this).next('.range-value').text(value);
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

      if (!keyInput?.value.trim()) {
        alert(ptaiI18n.enterApiKey || 'Please enter your API key first');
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
        const data = await res.json();
        if (data.success) {
          resultSpan.innerHTML = `<span style="color:green;">✅ ${data.data}</span>`;
          button.disabled = false;
        } else {
          resultSpan.innerHTML = `<span style="color:red;">❌ ${data.data}</span>`;
        }
      } catch (err) {
        resultSpan.innerHTML = '<span style="color:red;">❌ ' + (ptaiI18n.networkError || 'Network error') + '</span>';
        console.error(err);
      }
    }
  }));
});

