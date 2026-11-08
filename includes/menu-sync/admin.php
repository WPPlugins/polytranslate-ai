<?php
if (!defined('ABSPATH')) exit;

/**
 * The Menu sync tab and its AJAX endpoints.
 *
 * Every toggle and chip saves instantly and gets the fresh location state back, so a card
 * always re-renders from what the server actually stored.
 */
class PTAI_Menu_Sync_Admin
{
  /**
   * Registers the AJAX endpoints.
   */
  public function __construct()
  {
    add_action('wp_ajax_ptai_menu_sync_toggle_location', [$this, 'ajax_toggle_location']);
    add_action('wp_ajax_ptai_menu_sync_toggle_language', [$this, 'ajax_toggle_language']);
    add_action('wp_ajax_ptai_menu_sync_create_menu', [$this, 'ajax_create_menu']);
    add_action('wp_ajax_ptai_menu_sync_now', [$this, 'ajax_sync_now']);
  }

  /**
   * Enables or disables a location.
   *
   * @return void
   */
  public function ajax_toggle_location()
  {
    $this->verify_request();

    $location = $this->get_location_from_request();
    $enabled = $this->get_bool_from_request('enabled');
    $settings = PTAI_Menu_Sync_Settings::get_location($location);

    // First time this location is turned on: every usable language is selected.
    if ($enabled && empty($settings['languages'])) {
      $state = PTAI_Menu_Sync_State::get_location_state($location);
      $languages = [];

      foreach ($state['languages'] as $lang => $language) {
        if ('unavailable' === $language['state']) {
          continue;
        }

        $languages[$lang] = true;
      }

      $settings['languages'] = $languages;
    }

    $settings['enabled'] = $enabled;

    PTAI_Menu_Sync_Settings::save_location($location, $settings);

    if (!$enabled) {
      PTAI_Menu_Sync_Settings::clear_pending($location);
    }

    PTAI_Menu_Sync_State::flush();

    wp_send_json_success($this->build_response($location));
  }

  /**
   * Includes or excludes one language of a location.
   *
   * @return void
   */
  public function ajax_toggle_language()
  {
    $this->verify_request();

    $location = $this->get_location_from_request();
    $lang = $this->get_language_from_request();
    $enabled = $this->get_bool_from_request('enabled');
    $settings = PTAI_Menu_Sync_Settings::get_location($location);

    $settings['languages'][$lang] = $enabled;

    PTAI_Menu_Sync_Settings::save_location($location, $settings);

    if (!$enabled) {
      PTAI_Menu_Sync_Settings::clear_pending($location, $lang);
    }

    PTAI_Menu_Sync_State::flush();

    wp_send_json_success($this->build_response($location));
  }

  /**
   * Creates a menu for a language that has none, assigns it in Polylang and includes it.
   *
   * @return void
   */
  public function ajax_create_menu()
  {
    $this->verify_request();

    $location = $this->get_location_from_request();
    $lang = $this->get_language_from_request();
    $menu_id = ptai_menu_sync_create_menu($location, $lang);

    if (is_wp_error($menu_id)) {
      wp_send_json_error($menu_id->get_error_message(), 400);
    }

    $settings = PTAI_Menu_Sync_Settings::get_location($location);
    $reference = ptai_menu_sync_get_reference_language();

    // The reference language is the source of the sync, it is never a selected target.
    if ($lang !== $reference) {
      $settings['languages'][$lang] = true;
    }

    PTAI_Menu_Sync_Settings::save_location($location, $settings);
    PTAI_Menu_Sync_Settings::clear_pending($location, $lang);
    PTAI_Menu_Sync_State::flush();

    $state = PTAI_Menu_Sync_State::get_location_state($location);

    if (isset($state['languages'][$lang]) && 'on' === $state['languages'][$lang]['state']) {
      PTAI_Menu_Sync_Engine::reconcile_location_lang($location, $lang);
      PTAI_Menu_Sync_State::flush();
    }

    wp_send_json_success($this->build_response($location));
  }

  /**
   * Reconciles one location/language pair.
   *
   * One request per pair keeps every request small, even for very large menus.
   *
   * @return void
   */
  public function ajax_sync_now()
  {
    $this->verify_request();

    $location = $this->get_location_from_request();
    $lang = $this->get_language_from_request();

    PTAI_Menu_Sync_Engine::reconcile_location_lang($location, $lang);
    PTAI_Menu_Sync_State::flush();

    wp_send_json_success($this->build_response($location));
  }

  /**
   * Every location/language pair that is currently syncing.
   *
   * @return array
   */
  public static function get_pairs()
  {
    $pairs = [];

    foreach (PTAI_Menu_Sync_State::get_all_states() as $location => $state) {
      if (empty($state['available']) || empty($state['enabled'])) {
        continue;
      }

      foreach (PTAI_Menu_Sync_State::get_target_languages($state) as $lang) {
        $pairs[] = ['location' => $location, 'lang' => $lang];
      }
    }

    return $pairs;
  }

  /**
   * Renders the tab content.
   *
   * @return void
   */
  public static function render_tab()
  {
    $languages = ptai_menu_sync_get_languages();
    $states = PTAI_Menu_Sync_State::get_all_states();
    ?>
    <div class="ptai-ms" data-ptai-menu-sync>
      <h2 class="ptai-ms-title"><?php esc_html_e('Menu Sync', 'polytranslate-ai'); ?></h2>
      <p class="ptai-ms-intro"><?php esc_html_e('Keep translated menus in sync with the default-language menu. Order, links, and settings update automatically.', 'polytranslate-ai'); ?></p>

      <?php if (count($languages) < 2) : ?>
        <div class="notice notice-info inline">
          <p><?php esc_html_e('Menu Sync needs at least two languages in Polylang.', 'polytranslate-ai'); ?></p>
        </div>
      <?php elseif (empty($states)) : ?>
        <div class="notice notice-info inline">
          <p><?php esc_html_e('Your theme does not register any menu locations.', 'polytranslate-ai'); ?></p>
        </div>
      <?php else : ?>
        <div class="ptai-ms-panel">
          <h3 class="ptai-ms-section-title"><?php esc_html_e('Menu locations', 'polytranslate-ai'); ?></h3>

          <div class="ptai-ms-cards">
            <?php
            foreach ($states as $location => $state) {
              self::render_card($location, $state);
            }
            ?>
          </div>

          <p class="ptai-ms-note">
            <?php esc_html_e('Select the languages to keep in sync. Icons, mega menu settings, and language switcher options are synced automatically.', 'polytranslate-ai'); ?>
          </p>

          <div class="ptai-ms-footer">
            <span class="ptai-ms-last-sync" data-ptai-last-sync>
              <?php echo esc_html(self::last_sync_label(PTAI_Menu_Sync_Settings::get_last_sync())); ?>
            </span>
            <button type="button" class="button button-primary" data-ptai-sync-now>
              <?php esc_html_e('Sync now', 'polytranslate-ai'); ?>
            </button>
          </div>
        </div>
      <?php endif; ?>
    </div>
    <?php
  }

  /**
   * Renders one location card.
   *
   * @param string $location Location slug.
   * @param array  $state    Location state.
   * @return void
   */
  private static function render_card($location, $state)
  {
    $available = !empty($state['available']);
    $enabled = !empty($state['enabled']);
    ?>
    <div class="ptai-ms-card" data-ptai-location="<?php echo esc_attr($location); ?>">
      <div class="ptai-ms-card-head">
        <div class="ptai-ms-card-titles">
          <span class="ptai-ms-card-name"><?php echo esc_html($state['name']); ?></span>
          <span class="ptai-ms-card-subtitle" data-ptai-subtitle><?php echo esc_html(self::subtitle($state)); ?></span>
        </div>
        <div class="ptai-ms-card-actions">
          <span class="ptai-ms-saved" role="status" aria-live="polite" data-ptai-saved></span>
          <span class="ptai-ms-pill" data-ptai-pill><?php echo esc_html(self::pill_label($state)); ?></span>
          <span class="ptai-ms-toggle-label" id="<?php echo esc_attr('ptai-ms-autosync-' . sanitize_key($state['location'])); ?>">
            <?php esc_html_e('Auto-sync', 'polytranslate-ai'); ?>
            <span class="screen-reader-text"><?php echo esc_html(sprintf(/* translators: %s: menu location name. */ __('for %s', 'polytranslate-ai'), $state['name'])); ?></span>
          </span>
          <button
            type="button"
            role="switch"
            class="ptai-ms-switch"
            data-ptai-toggle
            aria-checked="<?php echo $enabled ? 'true' : 'false'; ?>"
            aria-labelledby="<?php echo esc_attr('ptai-ms-autosync-' . sanitize_key($state['location'])); ?>"
            <?php disabled(!$available, true); ?>
          ><span class="ptai-ms-knob" aria-hidden="true"></span></button>
        </div>
      </div>

      <div class="ptai-ms-chips" data-ptai-chips>
        <?php self::render_chips($state); ?>
      </div>

      <p class="ptai-ms-error" data-ptai-error hidden></p>
    </div>
    <?php
  }

  /**
   * Renders the language chips of a card.
   *
   * @param array $state Location state.
   * @return void
   */
  private static function render_chips($state)
  {
    foreach ($state['languages'] as $lang => $language) {
      $is_default = !empty($language['is_default']);

      // Languages without a menu can get one right here. It is the fastest way out of the
      // "no menu assigned" dead end, for the reference language as well.
      if (empty($language['menu_id']) && ($is_default || ('unavailable' === $language['state'] && 'no_menu' === $language['reason']))) {
        printf(
          '<button type="button" class="ptai-ms-chip is-create" data-ptai-create="%s" aria-label="%s">%s</button>',
          esc_attr($lang),
          esc_attr(sprintf(/* translators: %s: language name. */ __('Create a menu for %s', 'polytranslate-ai'), $language['name'])),
          esc_html(sprintf(/* translators: %s: language name. */ __('%s · Create menu', 'polytranslate-ai'), $language['name']))
        );
        continue;
      }

      if ($is_default) {
        printf(
          '<span class="ptai-ms-chip is-reference">%s</span>',
          esc_html(sprintf(/* translators: %s: language name. */ __('%s · Default', 'polytranslate-ai'), $language['name']))
        );
        continue;
      }

      if ('unavailable' === $language['state']) {
        printf(
          '<span class="ptai-ms-chip is-disabled" title="%s">%s</span>',
          esc_attr(self::reason_label($language['reason'])),
          esc_html(sprintf('%s · %s', $language['name'], self::chip_reason_label($language['reason'])))
        );
        continue;
      }

      printf(
        '<button type="button" class="ptai-ms-chip" data-ptai-lang="%s" aria-pressed="%s">%s</button>',
        esc_attr($lang),
        'on' === $language['state'] ? 'true' : 'false',
        self::chip_label($language) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in chip_label().
      );
    }
  }

  /**
   * Label of a selectable language chip, check mark included when it is selected.
   *
   * @param array $language Language state.
   * @return string
   */
  private static function chip_label($language)
  {
    $label = esc_html($language['name']);

    if ('on' === $language['state']) {
      $label = '<span class="ptai-ms-check" aria-hidden="true">&#10003;</span>' . $label;
    }

    return $label;
  }

  /**
   * Card subtitle.
   *
   * @param array $state Location state.
   * @return string
   */
  private static function subtitle($state)
  {
    if (empty($state['available'])) {
      return self::reason_label($state['reason']);
    }

    if (empty($state['enabled'])) {
      return __('Not synced', 'polytranslate-ai');
    }

    $total = absint($state['total_languages']);
    $text = sprintf(
      /* translators: 1: number of languages being synced, 2: total number of languages. */
      _n('Syncing %1$s of %2$s language', 'Syncing %1$s of %2$s languages', $total, 'polytranslate-ai'),
      number_format_i18n(absint($state['linked_count'])),
      number_format_i18n($total)
    );

    $translation = absint($state['pending_translation']);
    $published = absint($state['pending_published']);

    if ($translation || $published) {
      $text .= ' · ' . self::pending_label($translation, $published);
    }

    return $text;
  }

  /**
   * Pending items label.
   *
   * @param int $translation Items waiting for a translation.
   * @param int $published   Items waiting for their translation to be published.
   * @return string
   */
  private static function pending_label($translation, $published)
  {
    $parts = [];

    if ($translation) {
      $parts[] = sprintf(
        /* translators: %s: number of menu items. */
        _n('%s item waiting for translation', '%s items waiting for translation', $translation, 'polytranslate-ai'),
        number_format_i18n($translation)
      );
    }

    if ($published) {
      $parts[] = sprintf(
        /* translators: %s: number of menu items. */
        _n('%s item waiting for its translation to be published', '%s items waiting for their translation to be published', $published, 'polytranslate-ai'),
        number_format_i18n($published)
      );
    }

    return implode(' · ', $parts);
  }

  /**
   * Status pill label.
   *
   * @param array $state Location state.
   * @return string
   */
  private static function pill_label($state)
  {
    if (empty($state['available'])) {
      return __('Unavailable', 'polytranslate-ai');
    }

    return empty($state['enabled'])
      ? __('Not synced', 'polytranslate-ai')
      : __('Synced', 'polytranslate-ai');
  }

  /**
   * Long reason label, used for the card subtitle and as a tooltip.
   *
   * @param string $reason Reason code.
   * @return string
   */
  private static function reason_label($reason)
  {
    switch ($reason) {
      case 'one_language':
        return __('Only one language is configured in Polylang.', 'polytranslate-ai');

      case 'no_menu':
        return __('No menu assigned', 'polytranslate-ai');

      case 'no_reference':
        return __('Assign a menu to the default language first', 'polytranslate-ai');

      case 'same_menu':
        return __('Same menu used for several languages.', 'polytranslate-ai');

      case 'conflict':
        return __('This menu is already synced from another menu.', 'polytranslate-ai');

      default:
        return '';
    }
  }

  /**
   * Short reason label, used inside a chip.
   *
   * @param string $reason Reason code.
   * @return string
   */
  private static function chip_reason_label($reason)
  {
    if ('same_menu' === $reason) {
      return __('Same menu', 'polytranslate-ai');
    }

    if ('conflict' === $reason) {
      return __('Already synced elsewhere', 'polytranslate-ai');
    }

    return __('No menu assigned', 'polytranslate-ai');
  }

  /**
   * "Last sync: ..." label.
   *
   * @param int $timestamp Timestamp.
   * @return string
   */
  public static function last_sync_label($timestamp)
  {
    if (!$timestamp) {
      return __('Never synced', 'polytranslate-ai');
    }

    $format = get_option('date_format') . ' ' . get_option('time_format');
    $date = function_exists('wp_date') ? wp_date($format, absint($timestamp)) : date_i18n($format, absint($timestamp));

    return sprintf(
      /* translators: %s: date and time of the last sync. */
      __('Last synced: %s', 'polytranslate-ai'),
      $date
    );
  }

  /**
   * Response shared by every endpoint.
   *
   * @param string $location Location slug.
   * @return array
   */
  private function build_response($location)
  {
    return [
      'state' => PTAI_Menu_Sync_State::get_location_state($location),
      'pairs' => self::get_pairs(),
      'last_sync_label' => self::last_sync_label(PTAI_Menu_Sync_Settings::get_last_sync()),
    ];
  }

  /**
   * Nonce and capability check shared by every endpoint.
   *
   * @return void
   */
  private function verify_request()
  {
    check_ajax_referer('ptai_nonce', 'nonce');

    if (!current_user_can('edit_theme_options')) {
      wp_send_json_error(__('You are not allowed to manage menus.', 'polytranslate-ai'), 403);
    }
  }

  /**
   * Validated location from the request.
   *
   * @return string
   */
  private function get_location_from_request()
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify_request().
    $location = isset($_POST['location']) ? sanitize_text_field(wp_unslash($_POST['location'])) : '';
    $registered = ptai_menu_sync_get_locations();

    if ('' === $location || !is_array($registered) || !isset($registered[$location])) {
      wp_send_json_error(__('Unknown menu location.', 'polytranslate-ai'), 400);
    }

    return $location;
  }

  /**
   * Validated language from the request.
   *
   * @return string
   */
  private function get_language_from_request()
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify_request().
    $lang = isset($_POST['lang']) ? sanitize_key(wp_unslash($_POST['lang'])) : '';
    $languages = ptai_menu_sync_get_languages();

    if ('' === $lang || !isset($languages[$lang])) {
      wp_send_json_error(__('Unknown language.', 'polytranslate-ai'), 400);
    }

    return $lang;
  }

  /**
   * Boolean flag from the request.
   *
   * @param string $key Request key.
   * @return bool
   */
  private function get_bool_from_request($key)
  {
    $value = isset($_POST[$key]) ? wp_unslash($_POST[$key]) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in verify_request(); value is validated against a whitelist below.

    return in_array($value, ['1', 1, 'true', true, 'on'], true);
  }
}
