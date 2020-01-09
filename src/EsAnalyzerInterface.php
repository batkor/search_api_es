<?php

namespace Drupal\search_api_es;

/**
 * Interface for search_api_es.index_config plugins.
 */
interface EsAnalyzerInterface {

  /**
   * Returns the translated plugin label.
   *
   * @return string
   *   The translated title.
   */
  public function label();

  /**
   * Returns analyzer settings.
   *
   * @return array
   */
  public function analyzer();

  /**
   * Returns filter settings.
   *
   * @return array
   */
  public function filter();

  /**
   * Returns "char_filter" settings.
   *
   * @return array
   */
  public function charFilter();

}
