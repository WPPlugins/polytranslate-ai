<?php
/**
 * Polytranslate AI - API Test Handler
 */

if(!defined('ABSPATH')) exit; // Exit if accessed directly.


class PTAI_Test_Api_Connection
{
  public function __construct()
  {
    add_action('wp_ajax_ptai_test_api_connection', [$this, 'ptai_test_api_connection']);
  }

  public function ptai_test_api_connection()
  {
    check_ajax_referer('ptai_nonce', 'nonce');

    if (!current_user_can('manage_options')) {
      wp_send_json_error(esc_html__('Unauthorized', 'polytranslate-ai'));
    }

    $provider = sanitize_text_field(wp_unslash($_POST['provider'] ?? ''));
    $api_key  = sanitize_text_field(wp_unslash($_POST['api_key'] ?? ''));

    if (empty($api_key)) {
      wp_send_json_error(esc_html__('API key is required', 'polytranslate-ai'));
    }

    $response = null;

    switch ($provider) {
      case 'OpenRouter':
        $response = wp_remote_get('https://openrouter.ai/api/v1/key', [
          'headers' => [
            'Authorization' => 'Bearer ' . $api_key,
          ],
          'timeout' => 15,
        ]);
        break;

      case 'OpenAI':
        $response = wp_remote_get('https://api.openai.com/v1/models', [
          'headers' => [
            'Authorization' => 'Bearer ' . $api_key,
          ],
          'timeout' => 15,
        ]);
        break;

      case 'AIStudio':
        $response = wp_remote_get('https://generativelanguage.googleapis.com/v1beta/openai/models', [
          'headers' => [
            'Authorization' => 'Bearer ' . $api_key,
          ],
          'timeout' => 15,
        ]);
        break;

      case 'DeepL':
        // Determine which endpoint to use based on the API key suffix
        $deeplUrl = 'https://api.deepl.com/v2/usage';
        if (strpos($api_key, ':fx') !== false) {
          $deeplUrl = 'https://api-free.deepl.com/v2/usage';
        }
        $response = wp_remote_get($deeplUrl, [
          'headers' => [
            'Authorization' => 'DeepL-Auth-Key ' . $api_key,
          ],
          'timeout' => 15,
        ]);
        break;

      case 'Google':
        // Minimal translate call (costs almost nothing)
        $response = wp_remote_post('https://translation.googleapis.com/language/translate/v2?key=' . urlencode($api_key), [
          'headers' => ['Content-Type' => 'application/json'],
          'body'    => json_encode([
            'q'      => 'Test',
            'target' => 'en',
          ]),
          'timeout' => 15,
        ]);
        break;

      default:
        wp_send_json_error(esc_html__('Invalid provider', 'polytranslate-ai'));
    }

    if (is_wp_error($response)) {
      wp_send_json_error($response->get_error_message());
    }

    $code = wp_remote_retrieve_response_code($response);

    if ($code !== 200) {
      wp_send_json_error(
        sprintf(
          /* translators: %s: HTTP status code returned by the API. */
          esc_html__('HTTP %s - Check your API key and quota', 'polytranslate-ai'),
          $code
        )
      );
    }
    wp_send_json_success(esc_html__('Connection successful!', 'polytranslate-ai'));
  }
}

new PTAI_Test_Api_Connection();