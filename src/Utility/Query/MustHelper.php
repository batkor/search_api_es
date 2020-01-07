<?php

namespace Drupal\search_api_es\Utility\Query;

class MustHelper {

  /**
   * @param $keys
   * @param $fields
   *
   * @return array
   */
  public static function get($keys, $fields) {
    if (is_null($keys)) {
      return [];
    }
    $operator = '|';
    if (isset($keys['#conjunction'])) {
      $operator = $keys['#conjunction'] == 'AND' ? '+' : '|';
      unset($keys['#conjunction']);
    }
    $keys = self::addQueryPrefix($keys);
    return [
      'simple_query_string' => [
        'query' => is_array($keys) ? implode($operator, $keys) : $keys,
        'fields' => $fields,
      ],
    ];
  }

  /**
   * Add every keys query prefix.
   *
   * @param $keys
   *
   * @return array|string
   *
   * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/query-dsl-simple-query-string-query.html#simple-query-string-syntax
   */
  protected static function addQueryPrefix($keys) {
    if (is_array($keys)) {
      foreach ($keys as $key) {
        $output[] = "$key*";
      }
    } else {
      $output = "$keys*";
    }
    return $output;
  }

}
