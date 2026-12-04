<?php

declare(strict_types=1);

namespace Finder\Admin;

defined('ABSPATH') || exit;

use Finder\Contract\HasHooks;

/**
 * Admin settings page registered as a top-level "Finder" menu.
 *
 * Stores everything in the `finder_settings` option (array): the master toggle,
 * presentation (title / intro / accent), the ordered quiz steps (question +
 * single-choice options), the results map (one product per answer combination)
 * and a fallback. All output is escaped; all input is sanitised on save. A
 * friendly UI (cards, "?" tooltips, a repeater for steps/results, an at-a-glance
 * coverage callout) lives in this page + assets/{css,js}/admin.
 */
final class Settings implements HasHooks
{
    private const OPTION = 'finder_settings';
    private const PAGE   = 'finder-settings';

    /** Monotonic counter so each help tooltip gets a unique DOM id. */
    private int $tipSeq = 0;

    private ?ProUpsell $proUpsell = null;

    private function proUpsell(): ProUpsell
    {
        return $this->proUpsell ??= new ProUpsell();
    }

    public function registerHooks(): void
    {
        $this->proUpsell()->registerHooks();
        add_action('admin_menu', [$this, 'addMenuPage']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_init', [$this, 'addPrivacyPolicyContent']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        add_filter(
            'plugin_action_links_' . plugin_basename(\Finder\PLUGIN_FILE),
            [$this, 'actionLinks']
        );
    }

    /**
     * Add a "Settings" link on the Plugins screen.
     *
     * @param array<int, string> $links
     *
     * @return array<int, string>
     */
    public function actionLinks(array $links): array
    {
        $url = admin_url('admin.php?page=' . self::PAGE);
        array_unshift(
            $links,
            '<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'elektilo') . '</a>'
        );

        return $links;
    }

    /**
     * Enqueue the settings-screen styles/script only on the Finder page.
     */
    public function enqueueAssets(string $hook): void
    {
        if ('toplevel_page_' . self::PAGE !== $hook) {
            return;
        }

        $plugin = \Finder\Plugin::instance();

        wp_enqueue_style('woocommerce_admin_styles');
        wp_enqueue_style('finder-admin', $plugin->url('assets/css/admin.css'), [], \Finder\VERSION);
        wp_enqueue_script(
            'finder-admin',
            $plugin->url('assets/js/admin.js'),
            ['jquery', 'wc-enhanced-select'],
            \Finder\VERSION,
            ['in_footer' => true, 'strategy' => 'defer']
        );

        wp_localize_script('finder-admin', 'ploginsFinderAdmin', [
            'option'   => self::OPTION,
            'i18n'     => [
                'option'          => __('- Select a product -', 'elektilo'),
                'addStep'         => __('Add step', 'elektilo'),
                'addOption'       => __('Add option', 'elektilo'),
                'remove'          => __('Remove', 'elektilo'),
                'removeStep'      => __('Remove step', 'elektilo'),
                'question'        => __('Question', 'elektilo'),
                'help'            => __('Hint (optional)', 'elektilo'),
                'optionLabel'     => __('Option label', 'elektilo'),
                'optionValue'     => __('Value (slug)', 'elektilo'),
                'generate'        => __('Generate / refresh combinations', 'elektilo'),
                'product'         => __('Recommended product', 'elektilo'),
                'headline'        => __('Headline (optional)', 'elektilo'),
                'blurb'           => __('Description (optional)', 'elektilo'),
                'cta'             => __('Button label (optional)', 'elektilo'),
                'coverageDone'    => __('All combinations have a product. ✓', 'elektilo'),
                'coverageMissing' => __('{count} combination(s) still need a product.', 'elektilo'),
                'needSteps'       => __('Define at least one step with options first.', 'elektilo'),
                'any'             => __('Any', 'elektilo'),
                'anyToken'        => \Finder\Vendor\StorefrontKit\Finder\ProductFinderEngine::ANY,
                /* translators: {step}: step number. */
                'answerTo'        => __('Answer to step {step}', 'elektilo'),
                'removeRow'       => __('Remove row', 'elektilo'),
            ],
        ]);
    }

    public function addMenuPage(): void
    {
        add_menu_page(
            __('Elektilo: product finder quiz', 'elektilo'),
            __('Elektilo', 'elektilo'),
            'manage_woocommerce',
            self::PAGE,
            [$this, 'renderPage'],
            'dashicons-search',
            58
        );
    }

    public function registerSettings(): void
    {
        register_setting(self::PAGE, self::OPTION, [
            'type'              => 'array',
            'sanitize_callback' => [$this, 'sanitize'],
        ]);

        add_filter(
            'option_page_capability_' . self::PAGE,
            static fn (): string => 'manage_woocommerce'
        );
    }

    public function renderPage(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            return;
        }

        $settings = $this->settings();
        $enabled  = (bool) ($settings['enabled'] ?? false);
        $steps    = is_array($settings['steps'] ?? null) ? $settings['steps'] : [];
        $results  = is_array($settings['results'] ?? null) ? $settings['results'] : [];
        $fallback = is_array($settings['fallback'] ?? null) ? $settings['fallback'] : [];
        ?>
        <div class="wrap finder-admin">
            <h1>
                <?php echo esc_html(get_admin_page_title()); ?>
                <?php if ($enabled) : ?>
                    <span class="finder-status finder-status--on"><span class="finder-status__dot" aria-hidden="true"></span><?php esc_html_e('Live', 'elektilo'); ?></span>
                <?php else : ?>
                    <span class="finder-status finder-status--off"><span class="finder-status__dot" aria-hidden="true"></span><?php esc_html_e('Off', 'elektilo'); ?></span>
                <?php endif; ?>
            </h1>

            <?php $this->proUpsell()->banner(); ?>

            <p class="finder-admin__intro">
                <?php esc_html_e('Build a friendly step-by-step quiz that guides shoppers to one product. Add it to any page with the shortcode below, define your questions, then map every answer combination to a product.', 'elektilo'); ?>
            </p>

            <p class="finder-admin__shortcode">
                <?php esc_html_e('Shortcode:', 'elektilo'); ?>
                <code>[elektilo]</code>
            </p>

            <form method="post" action="options.php" class="finder-admin__form">
                <?php settings_fields(self::PAGE); ?>

                <div class="finder-card">
                    <h2><?php esc_html_e('Basics', 'elektilo'); ?></h2>
                    <table class="form-table" role="presentation">
                        <tbody>
                            <tr>
                                <th scope="row">
                                    <?php esc_html_e('Enable finder', 'elektilo'); ?>
                                    <?php $this->helpTip(__('The master switch. Keep it off until every combination below has a product mapped, then turn it on so the quiz appears wherever you placed the shortcode.', 'elektilo')); ?>
                                </th>
                                <td>
                                    <label for="finder_enabled">
                                        <input type="checkbox" id="finder_enabled" name="<?php echo esc_attr(self::OPTION); ?>[enabled]" value="1" <?php checked($enabled, true); ?> />
                                        <?php esc_html_e('Show the finder quiz on the storefront.', 'elektilo'); ?>
                                    </label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="finder_title"><?php esc_html_e('Heading', 'elektilo'); ?></label></th>
                                <td>
                                    <input type="text" id="finder_title" class="regular-text" name="<?php echo esc_attr(self::OPTION); ?>[title]" value="<?php echo esc_attr((string) ($settings['title'] ?? '')); ?>" placeholder="<?php esc_attr_e('Find your perfect match in 30 seconds', 'elektilo'); ?>" />
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="finder_intro"><?php esc_html_e('Sub-heading', 'elektilo'); ?></label></th>
                                <td>
                                    <input type="text" id="finder_intro" class="large-text" name="<?php echo esc_attr(self::OPTION); ?>[intro]" value="<?php echo esc_attr((string) ($settings['intro'] ?? '')); ?>" placeholder="<?php esc_attr_e('Answer a couple of questions and we’ll recommend the right product.', 'elektilo'); ?>" />
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="finder_accent"><?php esc_html_e('Accent colour', 'elektilo'); ?></label>
                                    <?php $this->helpTip(__('Used for the progress bar, the selected option and the main button. Pick a colour that matches your brand.', 'elektilo')); ?>
                                </th>
                                <td>
                                    <input type="color" id="finder_accent" name="<?php echo esc_attr(self::OPTION); ?>[accent_color]" value="<?php echo esc_attr((string) ($settings['accent_color'] ?? '#d97706')); ?>" />
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e('Show price', 'elektilo'); ?></th>
                                <td>
                                    <label for="finder_show_price">
                                        <input type="checkbox" id="finder_show_price" name="<?php echo esc_attr(self::OPTION); ?>[show_price]" value="1" <?php checked((bool) ($settings['show_price'] ?? true), true); ?> />
                                        <?php esc_html_e('Show the product price on the recommendation card.', 'elektilo'); ?>
                                    </label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e('Open in new tab', 'elektilo'); ?></th>
                                <td>
                                    <label for="finder_new_tab">
                                        <input type="checkbox" id="finder_new_tab" name="<?php echo esc_attr(self::OPTION); ?>[new_tab]" value="1" <?php checked((bool) ($settings['new_tab'] ?? false), true); ?> />
                                        <?php esc_html_e('Open the recommended product in a new browser tab.', 'elektilo'); ?>
                                    </label>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="finder-card">
                    <h2>
                        <?php esc_html_e('Steps', 'elektilo'); ?>
                        <?php $this->helpTip(__('Each step is one question with single-choice options. The option “value” is a short slug used to identify the answer, keep it lowercase and unique within a step (e.g. home, gym).', 'elektilo')); ?>
                    </h2>
                    <p class="finder-card__hint"><?php esc_html_e('Add your questions and answers. Two or three short steps convert best.', 'elektilo'); ?></p>

                    <div class="finder-steps" data-finder-steps>
                        <?php foreach (array_values($steps) as $i => $step) : ?>
                            <?php $this->renderStep((int) $i, is_array($step) ? $step : []); ?>
                        <?php endforeach; ?>
                    </div>

                    <button type="button" class="button button-secondary" data-finder-add-step>
                        <?php esc_html_e('Add step', 'elektilo'); ?>
                    </button>
                </div>

                <div class="finder-card">
                    <h2>
                        <?php esc_html_e('Results map', 'elektilo'); ?>
                        <?php $this->helpTip(__('One row per answer combination. Click “Generate / refresh combinations” to build the list from your steps, then pick the product each combination should recommend. Existing picks are kept. Set a step to "Any" to cover every answer to it with one row: an exact row wins, then the row with the fewest "Any" steps. Rows without a product are ignored.', 'elektilo')); ?>
                    </h2>
                    <p class="finder-callout" data-finder-coverage aria-live="polite"></p>

                    <div class="finder-results" data-finder-results>
                        <?php foreach (array_values($results) as $i => $row) : ?>
                            <?php $this->renderResultRow((int) $i, is_array($row) ? $row : [], $steps); ?>
                        <?php endforeach; ?>
                    </div>

                    <button type="button" class="button button-secondary" data-finder-generate>
                        <?php esc_html_e('Generate / refresh combinations', 'elektilo'); ?>
                    </button>
                </div>

                <div class="finder-card">
                    <h2>
                        <?php esc_html_e('Fallback', 'elektilo'); ?>
                        <?php $this->helpTip(__('Shown when no combination matches, or when a mapped product is unavailable. A safe, popular product is a good choice.', 'elektilo')); ?>
                    </h2>
                    <table class="form-table" role="presentation">
                        <tbody>
                            <tr>
                                <th scope="row"><label for="finder_fallback_product"><?php esc_html_e('Recommended product', 'elektilo'); ?></label></th>
                                <td><?php $this->renderProductSelect(self::OPTION . '[fallback][product_id]', 'finder_fallback_product', (int) ($fallback['product_id'] ?? 0)); ?></td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="finder_fallback_headline"><?php esc_html_e('Headline', 'elektilo'); ?></label></th>
                                <td><input type="text" id="finder_fallback_headline" class="regular-text" name="<?php echo esc_attr(self::OPTION); ?>[fallback][headline]" value="<?php echo esc_attr((string) ($fallback['headline'] ?? '')); ?>" /></td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="finder_fallback_blurb"><?php esc_html_e('Description', 'elektilo'); ?></label></th>
                                <td><textarea id="finder_fallback_blurb" class="large-text" rows="2" name="<?php echo esc_attr(self::OPTION); ?>[fallback][blurb]"><?php echo esc_textarea((string) ($fallback['blurb'] ?? '')); ?></textarea></td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="finder_fallback_cta"><?php esc_html_e('Button label', 'elektilo'); ?></label></th>
                                <td><input type="text" id="finder_fallback_cta" class="regular-text" name="<?php echo esc_attr(self::OPTION); ?>[fallback][cta_label]" value="<?php echo esc_attr((string) ($fallback['cta_label'] ?? '')); ?>" placeholder="<?php esc_attr_e('View product', 'elektilo'); ?>" /></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <?php submit_button(); ?>
            </form>

            <?php $this->proUpsell()->cards(); ?>
        </div>
        <?php
    }

    /**
     * Render one step card (question + help + option rows).
     *
     * @param array<string, mixed> $step
     */
    private function renderStep(int $index, array $step): void
    {
        $base    = self::OPTION . '[steps][' . $index . ']';
        $options = is_array($step['options'] ?? null) ? $step['options'] : [];
        ?>
        <div class="finder-step" data-finder-step>
            <div class="finder-step__head">
                <span class="finder-step__badge" data-finder-step-badge><?php echo esc_html((string) ($index + 1)); ?></span>
                <button type="button" class="button-link finder-step__remove" data-finder-remove-step><?php esc_html_e('Remove step', 'elektilo'); ?></button>
            </div>
            <p>
                <label class="finder-field__label"><?php esc_html_e('Question', 'elektilo'); ?></label>
                <input type="text" class="regular-text" aria-label="<?php esc_attr_e('Question', 'elektilo'); ?>" data-finder-name="[steps][__STEP__][question]" name="<?php echo esc_attr($base); ?>[question]" value="<?php echo esc_attr((string) ($step['question'] ?? '')); ?>" />
            </p>
            <p>
                <label class="finder-field__label"><?php esc_html_e('Hint (optional)', 'elektilo'); ?></label>
                <input type="text" class="regular-text" aria-label="<?php esc_attr_e('Hint (optional)', 'elektilo'); ?>" data-finder-name="[steps][__STEP__][help]" name="<?php echo esc_attr($base); ?>[help]" value="<?php echo esc_attr((string) ($step['help'] ?? '')); ?>" />
            </p>
            <div class="finder-options" data-finder-options>
                <?php foreach (array_values($options) as $j => $option) : ?>
                    <?php $this->renderOption($index, (int) $j, is_array($option) ? $option : []); ?>
                <?php endforeach; ?>
            </div>
            <button type="button" class="button button-small" data-finder-add-option><?php esc_html_e('Add option', 'elektilo'); ?></button>
        </div>
        <?php
    }

    /**
     * @param array<string, mixed> $option
     */
    private function renderOption(int $stepIndex, int $optIndex, array $option): void
    {
        $base = self::OPTION . '[steps][' . $stepIndex . '][options][' . $optIndex . ']';
        ?>
        <div class="finder-option-row" data-finder-option-row>
            <input type="text" class="finder-option-row__label" aria-label="<?php esc_attr_e('Option label', 'elektilo'); ?>" placeholder="<?php esc_attr_e('Option label', 'elektilo'); ?>" data-finder-name="[steps][__STEP__][options][__OPT__][label]" name="<?php echo esc_attr($base); ?>[label]" value="<?php echo esc_attr((string) ($option['label'] ?? '')); ?>" />
            <input type="text" class="finder-option-row__value" aria-label="<?php esc_attr_e('Value (slug)', 'elektilo'); ?>" placeholder="<?php esc_attr_e('value', 'elektilo'); ?>" data-finder-name="[steps][__STEP__][options][__OPT__][value]" data-finder-value name="<?php echo esc_attr($base); ?>[value]" value="<?php echo esc_attr((string) ($option['value'] ?? '')); ?>" />
            <button type="button" class="button-link finder-option-row__remove" data-finder-remove-option aria-label="<?php esc_attr_e('Remove option', 'elektilo'); ?>">&times;</button>
        </div>
        <?php
    }

    /**
     * Render one results-map row: one select per step (its options plus "Any").
     *
     * @param array<string, mixed> $row
     * @param array<mixed>         $steps
     */
    private function renderResultRow(int $index, array $row, array $steps): void
    {
        $base  = self::OPTION . '[results][' . $index . ']';
        $match = is_array($row['match'] ?? null) ? array_values(array_map('strval', $row['match'])) : [];
        $steps = array_values($steps);
        $any   = \Finder\Vendor\StorefrontKit\Finder\ProductFinderEngine::ANY;
        ?>
        <div class="finder-result-row" data-finder-result-row>
            <div class="finder-result-row__combo">
                <?php foreach ($match as $pos => $value) : ?>
                    <?php
                    $finder_values = [];
                    $finder_step   = is_array($steps[$pos] ?? null) ? $steps[$pos] : [];
                    foreach ((array) ($finder_step['options'] ?? []) as $finder_option) {
                        if (is_array($finder_option) && isset($finder_option['value'])) {
                            $finder_values[] = (string) $finder_option['value'];
                        }
                    }
                    // A value no longer offered by the step stays selectable, so saving never drops it.
                    if ($value !== $any && ! in_array($value, $finder_values, true)) {
                        $finder_values[] = $value;
                    }
                    ?>
                    <select class="finder-match-select" data-finder-match-select name="<?php echo esc_attr($base); ?>[match][]" aria-label="<?php echo esc_attr(str_replace('{step}', (string) ($pos + 1), __('Answer to step {step}', 'elektilo'))); ?>">
                        <option value="<?php echo esc_attr($any); ?>" <?php selected($value, $any); ?>><?php esc_html_e('Any', 'elektilo'); ?></option>
                        <?php foreach ($finder_values as $finder_value) : ?>
                            <option value="<?php echo esc_attr($finder_value); ?>" <?php selected($value, $finder_value); ?>><?php echo esc_html($finder_value); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endforeach; ?>
                <button type="button" class="button-link finder-result-row__remove" data-finder-remove-result aria-label="<?php esc_attr_e('Remove row', 'elektilo'); ?>">&times;</button>
            </div>
            <div class="finder-result-row__fields">
                <?php $this->renderProductSelect($base . '[product_id]', '', (int) ($row['product_id'] ?? 0)); ?>
                <input type="text" aria-label="<?php esc_attr_e('Headline (optional)', 'elektilo'); ?>" placeholder="<?php esc_attr_e('Headline (optional)', 'elektilo'); ?>" name="<?php echo esc_attr($base); ?>[headline]" value="<?php echo esc_attr((string) ($row['headline'] ?? '')); ?>" />
                <input type="text" aria-label="<?php esc_attr_e('Description (optional)', 'elektilo'); ?>" placeholder="<?php esc_attr_e('Description (optional)', 'elektilo'); ?>" name="<?php echo esc_attr($base); ?>[blurb]" value="<?php echo esc_attr((string) ($row['blurb'] ?? '')); ?>" />
                <input type="text" aria-label="<?php esc_attr_e('Button label (optional)', 'elektilo'); ?>" placeholder="<?php esc_attr_e('Button label (optional)', 'elektilo'); ?>" name="<?php echo esc_attr($base); ?>[cta_label]" value="<?php echo esc_attr((string) ($row['cta_label'] ?? '')); ?>" />
            </div>
        </div>
        <?php
    }

    /**
     * Render WooCommerce's AJAX product search select, so every product is
     * reachable however large the catalogue. Only the saved product is printed.
     */
    private function renderProductSelect(string $name, string $id, int $selected): void
    {
        // When no id is supplied there is no associated <label> (result-map rows),
        // so give the control an accessible name via aria-label. The fallback
        // caller passes an id and already has a matching <label for>.
        $attrs  = 'name="' . esc_attr($name) . '"';
        $attrs .= $id !== ''
            ? ' id="' . esc_attr($id) . '"'
            : ' aria-label="' . esc_attr__('Recommended product', 'elektilo') . '"';
        $attrs .= ' data-placeholder="' . esc_attr__('- Select a product -', 'elektilo') . '"';
        echo '<select class="wc-product-search finder-product-select" data-action="woocommerce_json_search_products" data-allow_clear="true" style="width:100%" ' . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

        $product = $selected > 0 ? wc_get_product($selected) : null;

        if ($product instanceof \WC_Product) {
            printf(
                '<option value="%d" selected="selected">%s</option>',
                (int) $product->get_id(),
                esc_html(wp_strip_all_tags($product->get_formatted_name()))
            );
        }

        echo '</select>';
    }

    /**
     * Small, accessible "?" help affordance (aria-describedby > tooltip).
     */
    private function helpTip(string $text): void
    {
        $tipId = 'finder-tip-' . (++$this->tipSeq);
        ?>
        <span class="finder-help">
            <button type="button" class="finder-help__toggle" aria-describedby="<?php echo esc_attr($tipId); ?>" aria-label="<?php esc_attr_e('More information', 'elektilo'); ?>">?</button>
            <span class="finder-help__tip" id="<?php echo esc_attr($tipId); ?>" role="tooltip"><?php echo esc_html($text); ?></span>
        </span>
        <?php
    }

    /**
     * Sanitise submitted settings, preserving defaults for anything off-form.
     *
     * @param mixed $raw
     *
     * @return array<string, mixed>
     */
    public function sanitize(mixed $raw): array
    {
        if (! is_array($raw)) {
            $raw = [];
        }

        $defaults = $this->settings();

        $accent = isset($raw['accent_color']) ? sanitize_hex_color((string) $raw['accent_color']) : '';

        return array_merge($defaults, [
            'enabled'      => ! empty($raw['enabled']),
            'title'        => isset($raw['title']) ? sanitize_text_field((string) $raw['title']) : '',
            'intro'        => isset($raw['intro']) ? sanitize_text_field((string) $raw['intro']) : '',
            'accent_color' => is_string($accent) && $accent !== '' ? $accent : '#d97706',
            'show_price'   => ! empty($raw['show_price']),
            'new_tab'      => ! empty($raw['new_tab']),
            'steps'        => $this->sanitizeSteps($raw['steps'] ?? null),
            'results'      => $this->sanitizeResults($raw['results'] ?? null),
            'fallback'     => $this->sanitizeResultEntry($raw['fallback'] ?? null),
        ]);
    }

    /**
     * The answer value as the admin script slugs it (assets/js/admin.js
     * slugify): lower-case, every run of other characters becomes one dash.
     * sanitize_key() deleted those characters instead, so "home gym" was saved
     * as "homegym" on the step and "home-gym" in the results map, and that
     * answer never matched its product.
     */
    public static function optionSlug(string $value): string
    {
        return trim((string) preg_replace('/[^a-z0-9_\-]+/', '-', strtolower($value)), '-');
    }

    /**
     * @param mixed $raw
     *
     * @return list<array{question: string, help: string, options: list<array{label: string, value: string}>}>
     */
    private function sanitizeSteps(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $steps = [];

        foreach ($raw as $step) {
            if (! is_array($step)) {
                continue;
            }

            $options = [];

            if (is_array($step['options'] ?? null)) {
                foreach ($step['options'] as $option) {
                    if (! is_array($option)) {
                        continue;
                    }

                    $label = isset($option['label']) ? sanitize_text_field((string) $option['label']) : '';
                    $value = isset($option['value']) ? self::optionSlug((string) $option['value']) : '';

                    if ($label === '' || $value === '') {
                        continue;
                    }

                    $options[] = ['label' => $label, 'value' => $value];
                }
            }

            if ($options === []) {
                continue;
            }

            $steps[] = [
                'question' => isset($step['question']) ? sanitize_text_field((string) $step['question']) : '',
                'help'     => isset($step['help']) ? sanitize_text_field((string) $step['help']) : '',
                'options'  => $options,
            ];
        }

        return $steps;
    }

    /**
     * @param mixed $raw
     *
     * @return list<array<string, mixed>>
     */
    private function sanitizeResults(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $results = [];

        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }

            $match = [];

            if (is_array($row['match'] ?? null)) {
                foreach ($row['match'] as $value) {
                    // The "any answer" wildcard is not a slug; keep it as is.
                    $slug = (string) $value === \Finder\Vendor\StorefrontKit\Finder\ProductFinderEngine::ANY
                        ? \Finder\Vendor\StorefrontKit\Finder\ProductFinderEngine::ANY
                        : self::optionSlug((string) $value);

                    if ($slug !== '') {
                        $match[] = $slug;
                    }
                }
            }

            if ($match === []) {
                continue;
            }

            $entry          = $this->sanitizeResultEntry($row);
            $entry['match'] = $match;
            $results[]      = $entry;
        }

        return $results;
    }

    /**
     * @param mixed $raw
     *
     * @return array<string, mixed>
     */
    private function sanitizeResultEntry(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];

        return [
            'product_id' => isset($raw['product_id']) ? absint($raw['product_id']) : 0,
            'headline'   => isset($raw['headline']) ? sanitize_text_field((string) $raw['headline']) : '',
            'blurb'      => isset($raw['blurb']) ? sanitize_textarea_field((string) $raw['blurb']) : '',
            'cta_label'  => isset($raw['cta_label']) ? sanitize_text_field((string) $raw['cta_label']) : '',
        ];
    }

    /**
     * Stored settings merged over packaged defaults.
     *
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        $stored = get_option(self::OPTION, []);

        if (! is_array($stored)) {
            $stored = [];
        }

        /** @var array<string, mixed> $defaults */
        $defaults = require FINDER_DIR . 'config/defaults.php';

        return array_merge($defaults, $stored);
    }

    /**
     * Adds a pointer to the plugin's privacy notice to the Privacy Policy guide.
     */
    public function addPrivacyPolicyContent(): void
    {
        if (! function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        wp_add_privacy_policy_content(
            'Elektilo - Product Finder Quiz for WooCommerce',
            wp_kses_post(wpautop(sprintf(
                /* translators: %s: link to the privacy notice */
                __('What this plugin stores and sends is described at %s.', 'elektilo'),
                '<a href="https://plogins.com/elektilo/privacy/">plogins.com/elektilo/privacy/</a>',
            ))),
        );
    }
}
