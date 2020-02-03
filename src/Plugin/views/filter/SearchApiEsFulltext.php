<?php

namespace Drupal\search_api_es\Plugin\views\filter;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\search_api\Plugin\views\filter\SearchApiFulltext;

/**
 * This plugin override default "search_api_fulltext" filter.
 *
 * @package Drupal\search_api_es\Plugin\views\filter
 * @deprecated THis plugin need?
 */
class SearchApiEsFulltext extends SearchApiFulltext {

  /**
   * {@inheritdoc}
   */
  public function defineOptions() {
    $options = parent::defineOptions();
    $options['spellcheck']['default'] = FALSE;

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function buildOptionsForm(&$form, FormStateInterface $form_state) {

    $form['spellcheck'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show "Did you mean"'),
      '#default_value' => $this->options['spellcheck'],
    ];

    parent::buildOptionsForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  protected function valueForm(&$form, FormStateInterface $form_state) {
    parent::valueForm($form, $form_state);
    $form['wrapper'] = [
      '#type' => 'container',
      '#weight' => 10,
      'spellcheck' => [
        '#type' => 'link',
        '#title' => $this->t('Did you mean:'),
        '#url' => Url::fromRoute(\Drupal::routeMatch()->getRouteName()),
      ]
    ];

  }

  /**
   * {@inheritdoc}
   */
  public function query() {
    if ($this->options['spellcheck']) {
      $this->query->setOption('search_api_spellcheck', TRUE);
    }
    parent::query();
  }

}
