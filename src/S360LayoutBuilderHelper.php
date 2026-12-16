<?php

declare(strict_types=1);

namespace Drupal\s360_layout_builder;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Psr\Log\LoggerInterface;

/**
 * Helper class for s360 layout builder operations.
 */
final class S360LayoutBuilderHelper {

  /**
   * Per-request memo of the layout paragraph bundles.
   *
   * @var string[]|null
   */
  protected ?array $layoutParagraphBundles = NULL;

  /**
   * Construct an S360LayoutBuilderHelper service.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager service.
   * @param \Drupal\Core\Entity\EntityTypeBundleInfoInterface $entityTypeBundleInfo
   *   The entity type bundle info service.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache
   *   The cache backend service.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The route match service.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger service.
   */
  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly EntityTypeBundleInfoInterface $entityTypeBundleInfo,
    protected readonly CacheBackendInterface $cache,
    protected readonly RouteMatchInterface $routeMatch,
    protected readonly LoggerInterface $logger,
  ) {}

  /**
   * Checks if the current route is an edit context.
   *
   * This includes any entity edit form or layout_paragraphs route where
   * layout paragraph content may be edited.
   *
   * @return bool
   *   TRUE if on an entity edit form or layout_paragraphs route.
   */
  public function isEditContext(): bool {
    $route_name = $this->routeMatch->getRouteName();

    if (empty($route_name)) {
      return FALSE;
    }

    return (
      str_contains($route_name, 'edit_form') ||
      str_contains($route_name, 'layout_paragraphs')
    );
  }

  /**
   * Helper function to get all paragraphs that have layout paragraphs.
   *
   * @return string[]
   *   An array of paragraph bundles.
   */
  public function getLayoutParagraphBundles(): array {
    if ($this->layoutParagraphBundles !== NULL) {
      return $this->layoutParagraphBundles;
    }

    $cache_key = 's360_layout_builder:layout_paragraphs';

    if ($cache = $this->cache->get($cache_key)) {
      return $this->layoutParagraphBundles = $cache->data;
    }

    $paragraph_bundles = $this->entityTypeBundleInfo->getBundleInfo('paragraph');

    // Load all paragraph types at once.
    $bundle_ids = array_keys($paragraph_bundles);

    try {
      $paragraphs_types = $this->entityTypeManager
        ->getStorage('paragraphs_type')
        ->loadMultiple($bundle_ids);
    }
    catch (\Exception $e) {
      $this->logger->error('Failed to load paragraph types: @message', [
        '@message' => $e->getMessage(),
      ]);

      return [];
    }

    $layout_paragraph_bundles = [];

    /** @var \Drupal\paragraphs\ParagraphsTypeInterface $paragraphs_type */
    foreach ($paragraphs_types as $paragraph_bundle => $paragraphs_type) {
      $layout_paragraphs_behavior = $paragraphs_type->getBehaviorPlugin('layout_paragraphs');
      $layout_paragraphs_behavior_config = $layout_paragraphs_behavior->getConfiguration();

      if (!empty($layout_paragraphs_behavior_config['enabled'])) {
        $layout_paragraph_bundles[] = $paragraph_bundle;
      }
    }

    $this->cache->set(
      $cache_key,
      $layout_paragraph_bundles,
      CacheBackendInterface::CACHE_PERMANENT,
      ['config:paragraphs_type_list']
    );

    return $this->layoutParagraphBundles = $layout_paragraph_bundles;
  }

  /**
   * Apply classes and additional content for a layout paragraph.
   *
   * @param array $variables
   *   The array of variables passed in from Drupal's preprocess.
   *
   * @see S360LayoutBuilderHooks::preprocessParagraph()
   */
  public function processLayoutParagraph(array &$variables): void {
    /** @var \Drupal\paragraphs\ParagraphInterface $paragraph */
    $paragraph = $variables['paragraph'];
    $paragraph_is_published = $paragraph->isPublished();

    $layout_paragraphs_layout = (string) $paragraph->getBehaviorSetting('layout_paragraphs', 'layout', '');

    if (!$paragraph_is_published) {
      $variables['content']['regions']['#attributes']['data-unpublished'] = 'layout';
    }

    $variables['content']['regions']['#attributes']['id'] = 'layout-' . $paragraph->id();
    $variables['content']['regions']['#layout_tag'] = 'div';

    if ($paragraph->hasField('field_header')) {
      $field_header = $paragraph->get('field_header');

      if (!$field_header->isEmpty()) {
        $field_header_value = $field_header->first()->getValue();

        if (isset($field_header_value['title']) && !empty($field_header_value['title'])) {
          $variables['content']['regions']['#attributes']['class'][] = 'layout--has-header';

          if (str_contains($layout_paragraphs_layout, 'accordion')) {
            $variables['content']['regions']['#summary'] = $field_header->view([
              'type' => 's360_layout_builder_accordion_summary',
              'label' => 'hidden',
            ]);
          }
          else {
            $field_header = $field_header->view(['label' => 'hidden']);

            // Guard against missing #header_id (older paragraphs predating the
            // advanced_header_field, or rendered with a non-HTML formatter).
            if (isset($field_header[0]['#header_id'])) {
              $variables['content']['regions']['#attributes']['aria-labelledby'] = $field_header[0]['#header_id'];
            }
            $variables['content']['regions']['#layout_tag'] = 'section';
            $variables['content']['regions']['#header'] = $field_header;
          }
        }
      }
    }

    // Edit-only output must not be served from a render cache entry built on
    // a different route.
    $variables['#cache']['contexts'][] = 'route';

    if ($this->isEditContext()) {
      $variables['#attached']['library'][] = 's360_layout_builder/options-details';

      if (!$paragraph_is_published) {
        $variables['attributes']['class'][] = 'paragraph--unpublished';
      }

      if ($paragraph->id()) {
        $variables['content']['layout'] = [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#attributes' => [
            'class' => [
              'field',
              'field--label-inline',
            ],
          ],
          'child' => [
            [
              '#type' => 'html_tag',
              '#tag' => 'div',
              '#value' => $this->humanize(str_replace('layout_custom_', '', $layout_paragraphs_layout)),
              '#attributes' => [
                'class' => 'field__label',
              ],
            ],
            [
              '#type' => 'html_tag',
              '#tag' => 'div',
              '#value' => "(ID: #{$paragraph->id()})",
              '#attributes' => [
                'class' => 'field__item',
              ],
            ],
          ],
        ];
      }

      $layout_paragraphs_config = $paragraph->getBehaviorSetting('layout_paragraphs', 'config');

      if (isset($layout_paragraphs_config['layout'])) {
        $layout_config = (array) $layout_paragraphs_config['layout'];

        $variables['content']['layout_options'] = $this->buildOptionsDetails('layout-options', 'Layout Options');
        $variables['content']['layout_options']['layout_options_group'] = $this->buildOptionsGroup('layout-options');

        foreach ($layout_config as $layout_config_key => $layout_config_value) {
          /*
           * Patterns:
           *  layout_[*]_options
           *  layout_[*]
           *  layout_[one|two|three|four]_column_[*]_options
           *  layout_[one|two|three|four]
           *  layout_flex_[*]_options
           *  layout_flex_[*]
           */
          preg_match('/^layout_(?:(?:one|two|three|four)_column_|flex_)?(.+?)(?:_options)?$/', $layout_config_key, $matches);

          // When there is no layout option match or there is no value for that
          // option, move onto the next value.
          if (!$matches || !$this->getOptionValue($layout_config_value)) {
            continue;
          }

          $variables['content']['layout_options']['layout_options_group']['field_' . $matches[1]] = $this->buildOptionRow(
            'layout-options',
            $matches[1],
            $this->getOptionValue($layout_config_value),
          );
        }
      }

      if (isset($layout_paragraphs_config['regions'])) {
        $regions = (array) $layout_paragraphs_config['regions'];

        foreach ($regions as $region_key => $region_configs) {
          if (!isset($variables['content']['regions'][$region_key]) || !is_array($region_configs)) {
            continue;
          }

          // Adds the region options at the top.
          array_unshift($variables['content']['regions'][$region_key], $this->buildOptionsDetails('region-options', 'Region Options') + [
            'options_group' => $this->buildOptionsGroup('region-options'),
          ]);

          foreach ($region_configs as $region_config_key => $region_config_value) {
            /*
             * Patterns:
             *  layout_region_[*]_options
             *  layout_region_[*]
             *  layout_[*]_options
             *  layout_[*]
             */
            preg_match('/^layout_(?:region_)?(.+?)(?:_options)?$/', $region_config_key, $matches);

            // When there is no layout option match or there is no value for
            // that option, move onto the next value.
            if (!$matches || !$this->getOptionValue($region_config_value)) {
              continue;
            }

            $variables['content']['regions'][$region_key][0]['options_group']['field_' . $matches[1]] = $this->buildOptionRow(
              'region-options',
              $matches[1],
              $this->getOptionValue($region_config_value),
            );
          }
        }
      }
    }
  }

  /**
   * Gets the first value of a style option config entry.
   *
   * @param mixed $config_value
   *   The stored option, normally an array keyed by the option name.
   *
   * @return mixed
   *   The option value, or NULL when it is missing or not an array.
   */
  protected function getOptionValue(mixed $config_value): mixed {
    return is_array($config_value) && $config_value ? reset($config_value) : NULL;
  }

  /**
   * Formats an option value for display.
   *
   * @param mixed $value
   *   The option value.
   *
   * @return string
   *   The display string.
   */
  protected function formatOptionValue(mixed $value): string {
    if (is_int($value)) {
      return $value ? 'true' : 'false';
    }

    return is_scalar($value) ? (string) $value : '';
  }

  /**
   * Builds a collapsed details element with a summary label.
   *
   * @param string $class_prefix
   *   The BEM block, such as layout-options or region-options.
   * @param string $label
   *   The summary text.
   *
   * @return array
   *   A render array.
   */
  protected function buildOptionsDetails(string $class_prefix, string $label): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'details',
      '#attributes' => [
        'class' => $class_prefix,
      ],
      'child' => [
        [
          '#type' => 'html_tag',
          '#tag' => 'summary',
          '#value' => $label,
          '#attributes' => [
            'class' => "{$class_prefix}__label",
          ],
        ],
      ],
    ];
  }

  /**
   * Builds the wrapper that holds the option rows.
   *
   * @param string $class_prefix
   *   The BEM block, such as layout-options or region-options.
   *
   * @return array
   *   A render array.
   */
  protected function buildOptionsGroup(string $class_prefix): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => [
        'class' => "{$class_prefix}__options-group",
      ],
    ];
  }

  /**
   * Builds a label/value row for the edit-context options display.
   *
   * @param string $class_prefix
   *   The BEM block, such as layout-options or region-options.
   * @param string $key
   *   The option key, with underscores.
   * @param mixed $value
   *   The raw option value.
   *
   * @return array
   *   A render array.
   */
  protected function buildOptionRow(string $class_prefix, string $key, mixed $value): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => [
        'class' => "{$class_prefix}__option",
      ],
      'child' => [
        [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#value' => $this->humanize($key),
          '#attributes' => [
            'class' => "{$class_prefix}__option-label",
          ],
        ],
        [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#value' => $this->formatOptionValue($value),
          '#attributes' => [
            'class' => "{$class_prefix}__option-value",
          ],
        ],
      ],
    ];
  }

  /**
   * Converts a machine name into a title-cased label.
   */
  protected function humanize(string $machine_name): string {
    return ucwords(str_replace('_', ' ', $machine_name));
  }

}
