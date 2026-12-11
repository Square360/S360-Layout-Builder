<?php

declare(strict_types=1);

namespace Drupal\s360_layout_builder\Plugin\StyleOption;

use Drupal\Core\Form\FormStateInterface;
use Drupal\style_options\Plugin\StyleOptionPluginBase;

/**
 * Defines the Data attribute style option plugin.
 *
 * @StyleOption(
 *   id = "data_attribute",
 *   label = @Translation("Data Attribute")
 * )
 */
class DataAttribute extends StyleOptionPluginBase {

  /**
   * {@inheritDoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $type = $this->getInputType();

    $form['data_attribute'] = [
      '#type' => $type,
      '#title' => $this->getLabel(),
      '#default_value' => $this->getValue('data_attribute') ?? $this->getDefaultValue(),
      '#wrapper_attributes' => [
        'class' => [$this->getConfiguration()['data_attribute'] ?? ''],
      ],
      '#description' => $this->getConfiguration('description'),
    ];

    if ($type === 'select') {
      $form['data_attribute']['#options'] = $this->getConfiguration()['options'];
    }

    return $form;
  }

  /**
   * {@inheritDoc}
   */
  public function build(array $build) {
    $value = $this->getValue('data_attribute');

    // An unchecked checkbox (stored as 0) or an empty value prints nothing.
    if (
      $value === NULL ||
      $value === '' ||
      $value === FALSE ||
      ($value === 0 && $this->getInputType() === 'checkbox')
    ) {
      return $build;
    }

    if ($this->getInputType() === 'checkbox') {
      $value = 'true';
    }

    $build['#attributes']['data-' . $this->getConfiguration()['attribute']] = $value;

    return $build;
  }

  /**
   * Determines the form element type from the configuration.
   *
   * Options make a select, a boolean default makes a checkbox, and anything
   * else is a textfield.
   *
   * @return string
   *   The form element type.
   */
  protected function getInputType(): string {
    if ($this->hasConfiguration('options')) {
      return 'select';
    }

    return is_bool($this->getDefaultValue()) ? 'checkbox' : 'textfield';
  }

}
