<?php

namespace Drupal\search_api_es\Utility\Converter;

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
  protected $parse_mode_id = 'direct';

  /**
   * This conjunction.
   *
   * @var string
   */
  protected $conjunction;

  /**
   * This negation.
   *
   * @var bool
   */
  protected $negation = FALSE;

  public static function create() {
    return new static();
  }

  /**
   * Set search keys, conjunction and negation values.
   *
   * @param $keys
   *
   * @return $this
   */
  public function setKeys($keys) {

    if (isset($keys['#conjunction'])) {
      $this->conjunction = $keys['#conjunction'];
      unset($keys['#conjunction']);
    }

    if (isset($this->keys['#negation'])) {
      $this->negation = $this->keys['#negation'];
      unset($keys['#negation']);
    }
    $this->keys = $keys;

    return $this;
  }

  /**
   * Set search field after convert.
   *
   * @param array $fields
   *
   * @return \Drupal\search_api_es\Utility\Converter\FullTextConverter
   *
   * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/query-dsl-simple-query-string-query.html#simple-query-string-boost
   */
  public function setFields(array $fields) {
    foreach ($fields as $field) {
      if (is_string($field)) {
        $this->fields[] = "$field*";
      }
      if (isset($field['name'])) {
        $this->fields[] = isset($field['boost']) ? "{$field['name']}*^{$field['boost']}" : "{$field['name']}*";
      }
    }

    return $this;
  }

  /**
   * Set search parse mode.
   *
   * @param $parse_mode_id
   *
   * @return $this
   */
  public function setParseMode($parse_mode_id) {
    $this->parse_mode_id = $parse_mode_id;

    return $this;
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
      case 'terms':
        return $this->multiMatch(FALSE, TRUE);
      case 'phrase':
        return $this->multiMatch(TRUE);
      case 'simple_query_string':
        return $this->simpleQueryString();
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
   * @param bool $fuzziness
   *
   * @return array
   */
  protected function multiMatch($phrase = FALSE, $fuzziness = FALSE) {
    $output = [
      'should' => [
        [
          'multi_match' => [
            'query' => is_array($this->keys) ? implode(' ', $this->keys) : $this->keys,
            'fields' => $phrase ? [] : $this->fields,
            'operator' => $this->conjunction,
            'type' => $phrase ? 'phrase_prefix' : 'best_fields',
          ],
        ],
      ],
    ];
    // Add fuzziness options.
    if ($fuzziness) {
      $output['should'][] = [
        'multi_match' => [
          'query' => is_array($this->keys) ? implode(' ', $this->keys) : $this->keys,
          'fields' => $phrase ? [] : $this->fields,
          'fuzziness' => 'AUTO',
          'type' => $phrase ? 'phrase_prefix' : 'best_fields',
        ],
      ];
    }

    return $output;
  }

  /**
   * Returns DSL array for "simple_query_string" query.
   *
   * @return array
   */
  protected function simpleQueryString() {
    return [
      $this->queryType() => [
        [
          'simple_query_string' => [
            'query' => $this->keys,
            'fields' => $this->fields,
            'minimum_should_match' => '50%',
          ],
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
    return $this->negation ? 'must_not' : 'must';
  }

}
