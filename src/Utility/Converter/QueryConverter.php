<?php

namespace Drupal\search_api_es\Utility\Converter;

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
    if (is_array($this->query->getFulltextFields())) {
      foreach ($this->query->getFulltextFields() as $fulltextField) {
        $fulltext_fields[] = [
          'name' => $fulltextField,
          'boost' => $this->query->getIndex()->getField($fulltextField)->getBoost(),
        ];
      }
    }

    $query_parse_mode = $this->query->getParseMode()->getPluginId();
    $result = FullTextConverter::create($this->query->getKeys(), $fulltext_fields, $query_parse_mode)->get();
    $this->addBool($result);

    return $this;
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
    $this->body['sort'] = $this->query->getSorts();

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
      $this->body['query']['bool'] += $conditions;
    }

    if (!empty($conditions)){
      $this->body['query']['bool'] = $conditions;
    }

  }

}
