<?php

namespace Drupal\search_api_es\Utility\Converter;

use Drupal\Component\Datetime\Time;
use Drupal\Component\Utility\NestedArray;
use Drupal\search_api\Query\QueryInterface;
use Drupal\search_api\SearchApiException;

class QueryConverter {

  /**
   * This result data.
   *
   * @var array
   */
  protected $body;

  /**
   * The origin query.
   *
   * @var \Drupal\search_api\Query\QueryInterface
   */
  protected $query;

  /**
   * QueryConverter constructor.
   *
   * @param \Drupal\search_api\Query\QueryInterface $query
   *
   * @throws \Drupal\search_api\SearchApiException
   */
  public function __construct(QueryInterface $query) {
    $this->query = $query;

    $this
      ->setOffset()
      ->setLimit()
      ->setSort()
      ->setCondition()
      ->setFulltext()
      ->setSpellCheck()
      ->setMLT()
      ->setHighlight();
  }

  /**
   * @param \Drupal\search_api\Query\QueryInterface $query
   *
   * @return static
   *
   * @throws \Drupal\search_api\SearchApiException
   */
  public static function create(QueryInterface $query) {
    return new static($query);
  }

  /**
   * Returns convert data.
   *
   * @return array
   */
  public function toArray() {
    return $this->body;
  }

  protected function setSpellCheck() {
    $options = $this->query->getOption('search_api_spellcheck');
    // Skip if option not exist.
    if (is_null($options)) {
      return $this;
    }
    $keys = $this->query->getKeys();
    if (is_array($keys)) {
      unset($keys['#conjunction']);
      unset($keys['#negation']);
      $keys = implode(' ', $keys);
    }

    $html_filter_fields = $this->getHtmlFilterFields();
    if (is_array($this->query->getFulltextFields())) {
      foreach ($this->query->getFulltextFields() as $fulltextField) {
        $field_name = in_array($fulltextField, $html_filter_fields) ? "{$fulltextField}_" : $fulltextField;
        $suggest = [
          'text' => $keys,
          'phrase' => [
            'field' => $field_name,
            'size' => 1,
            'max_errors' => isset($options['max_errors']) ? $options['max_errors'] : 3,
            'direct_generator' => [
              [
                'field' => $field_name,
                'min_word_length' => isset($options['min_word_length']) ? $options['min_word_length'] : 3,
                'suggest_mode' => 'always',
              ],
            ],
          ],
        ];
        $this->body['suggest']["search_api_spellcheck"] = $suggest;
      }
    }

    return $this;
  }

  /**
   * Add highlight parameter.
   *
   * @return $this
   */
  protected function setHighlight() {

    try {
      $highlight_config = $this->query->getIndex()->getProcessor('highlight')->getConfiguration();
      if (!empty($highlight_config['exclude_fields'])) {
        foreach ($highlight_config['exclude_fields'] as $exclude_field) {
          $this->body['highlight']['fields'][$exclude_field] = [
            'pre_tags' => $highlight_config['prefix'],
            'post_tags' => $highlight_config['suffix'],
            'fragment_size' => $highlight_config['excerpt_length'],
          ];
        }
      }
    } catch (SearchApiException $e) {
      // Skip configuration if "highlight" processor disable.
    }

    return $this;
  }

  /**
   * Add mlt query.
   *
   * @return $this
   */
  protected function setMLT() {
    if ($mlt_options = $this->query->getOption('search_api_mlt')) {
      $this->body['query']['bool']['must'][] = [
        'more_like_this' => MltConverter::create($mlt_options)->get(),
      ];
    }

    return $this;
  }

  /**
   * Add fulltext query parameters.
   *
   * @return $this
   * @throws \Drupal\search_api\SearchApiException
   */
  protected function setFulltext() {

    $fulltext_fields = [];
    $html_filter_fields = $this->getHtmlFilterFields();
    if (is_array($this->query->getFulltextFields())) {
      foreach ($this->query->getFulltextFields() as $fulltextField) {
        $fulltext_fields[] = [
          // Add "_" suffix if field use in html_filter.
          'name' => in_array($fulltextField, $html_filter_fields) ? "{$fulltextField}_" : $fulltextField,
          'boost' => $this->query->getIndex()->getField($fulltextField)->getBoost(),
        ];
      }
    }

    $query_parse_mode = $this->query->getParseMode()->getPluginId();
    $result = FullTextConverter::create()
      ->setKeys($this->query->getKeys())
      ->setParseMode($query_parse_mode)
      ->setFields($fulltext_fields)
      ->get();
    $this->addBool($result);

    return $this;
  }

  /**
   * Returns enable fields form html_filter preprocessor.
   *
   * @return array
   */
  protected function getHtmlFilterFields() {
    try {
      $html_filter = $this->query->getIndex()->getProcessor('html_filter')->getConfiguration();

      return isset($html_filter['fields']) ? $html_filter['fields'] : [];
    } catch (SearchApiException $e) {
      // Skip if "html_filter" processor disabled.
    }

    return [];
  }

  /**
   * Convert query condition.
   *
   * @return $this
   */
  protected function setCondition() {
    $conditions = ConditionConverter::convertGroup($this->query->getConditionGroup());
    $this->addBool($conditions);

    return $this;
  }

  /**
   * Set "size" parameter.
   *
   * @return $this
   */
  protected function setSort() {
    $sorts = $this->query->getSorts();

    if (array_key_exists('search_api_random', $sorts)) {
      $this->addBool([
        'should' => [
          [
            'function_score' => [
              'query' => ['match_all' => (object) []],
              'random_score' => (object) [],
              'boost_mode' => 'multiply',
            ],
          ],
        ],
      ]);
      unset($sorts['search_api_random']);
    }

    $this->body['sort'] = $sorts;

    return $this;
  }

  /**
   * Convert "limit" options to "size" parameter.
   *
   * @return $this
   */
  protected function setLimit() {
    $this->body['size'] = $this->query->getOption('limit', 10);

    return $this;
  }

  /**
   * Convert "offset" options to "from" parameter.
   *
   * @return $this
   */
  protected function setOffset() {
    $this->body['from'] = $this->query->getOption('offset', 0);

    return $this;
  }

  /**
   * Add conditions in "bool" parameter.
   *
   * @param array $conditions
   */
  protected function addBool(array $conditions) {
    // Merge if parameter array.
    if (isset($this->body['query']['bool']) && is_array($this->body['query']['bool'])) {
      $this->body['query']['bool'] = NestedArray::mergeDeep($this->body['query']['bool'], $conditions);

      return;
    }
    if (!empty($conditions)) {
      $this->body['query']['bool'] = $conditions;
    }
  }

}
