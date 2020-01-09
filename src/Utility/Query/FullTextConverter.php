<?php

namespace Drupal\search_api_es\Utility\Query;

use Drupal\search_api\SearchApiException;

class FullTextConverter {

  /**
   * This key for fulltext search.
   *
   * @var array|string|null
   */
  protected $keys;

  /**
   * This fields array for search keys.
   *
   * @var array
   */
  protected $fields;

  /**
   * This search mode for search keys.
   *
   * @var string
   */
  protected $parse_mode_id;

  /**
   * FullTextConverter constructor.
   *
   * @param array|string|null $keys
   * @param $fields
   * @param string $parse_mode_id
   */
  public function __construct($keys, $fields, string $parse_mode_id = 'direct') {
    $this->keys = $keys;
    $this->convertFields($fields);
    $this->parse_mode_id = $parse_mode_id;
  }

  /**
   * Returns convert FullTextQuery to DSL query.
   *
   * @return array
   * @throws \Drupal\search_api\SearchApiException
   */
  public function get() {
    if (is_null($this->keys)) {
      return [];
    }

    switch ($this->parse_mode_id) {
      case 'direct':
        return $this->multiMatch();
      case 'terms':
        return $this->simpleQueryString();
      case 'phrase':
        return $this->multiMatch(TRUE);
      default:
        throw new SearchApiException(sprintf('Parse mode %s requires fields.', $this->parse_mode_id));
    }

  }

  /**
   * Returns DSL array for "multi_match" query.
   *
   * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/query-dsl-multi-match-query.html
   *
   * @param bool $phrase
   *
   * @return array
   */
  protected function multiMatch($phrase = FALSE) {
    if (isset($this->keys['#conjunction'])) {
      unset($this->keys['#conjunction']);
    }
    $output = [
      $this->queryType() => [
        'multi_match' => [
          'query' => is_array($this->keys) ? implode(' ', $this->keys) : $this->keys,
          'fields' => $this->fields,
          'type' => $phrase ? 'phrase_prefix' : 'best_fields',
        ],
      ],
    ];

    return $output;
  }

  /**
   * Returns DSL array for "simple_query_string" query.
   *
   * @return array
   */
  protected function simpleQueryString() {
    if (isset($this->keys['#conjunction'])) {
      unset($this->keys['#conjunction']);
    }
    return [
      $this->queryType() => [
        'simple_query_string' => [
          'query' => implode('*|', $this->keys),
          'fields' => $this->fields,
          'minimum_should_match' => '-50%',
        ],
      ],
    ];
  }

  /**
   * Add every keys query prefix.
   *
   * @return array|string
   *
   * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/query-dsl-simple-query-string-query.html#simple-query-string-syntax
   *
   * @todo Remove this method?
   */
  protected function addQueryPrefix() {
    $new_keys = [];
    if (is_array($this->keys)) {
      if (isset($this->keys['#conjunction'])) {
        unset($this->keys['#conjunction']);
      }
      foreach ($this->keys as $key) {
        $new_keys[] = "$key*";
      }
    }
    else {
      $new_keys = "$this->keys*";
    }
    return $new_keys;
  }

  /**
   * Set find type "must" or "must_not".
   *
   * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/query-dsl-bool-query.html
   */
  protected function queryType() {

    $type = 'must';
    if (isset($this->keys['#negation'])) {
      if ($this->keys['#negation']) {
        $type = 'must_not';
      }
      unset($this->keys['#negation']);
    }

    return $type;
  }

  /**
   * Set search field after convert.
   *
   * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/query-dsl-simple-query-string-query.html#simple-query-string-boost
   */
  protected function convertFields(array $fields) {
    foreach ($fields as $field) {
      if (is_string($field)) {
        $this->fields[] = "$field*";
      }
      if (isset($field['name'])) {
        $this->fields[] = isset($field['boost']) ? "{$field['name']}*^{$field['boost']}" : "{$field['name']}*";
      }
    }
  }

}
