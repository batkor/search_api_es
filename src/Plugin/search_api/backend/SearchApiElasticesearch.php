<?php

namespace Drupal\search_api_es\Plugin\search_api\backend;

use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Annotation\Translation;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\PluginFormInterface;
use Drupal\search_api\Annotation\SearchApiBackend;
use Drupal\search_api\Backend\BackendPluginBase;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Plugin\search_api\data_type\value\TextValue;
use Drupal\search_api\Query\QueryInterface;
use Drupal\search_api_es\Connector;
use Drupal\search_api_es\Utility\Query\Condition\ConditionHelper;
use Drupal\search_api_es\Utility\Query\FieldTypeConvert;
use Drupal\search_api_es\Utility\Query\FullTextConverter;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Apache Solr backend for search api.
 *
 * @SearchApiBackend(
 *   id = "search_api_es",
 *   label = @Translation("Elasticesearch"),
 *   description = @Translation("Index items using an Elasticsearch search server.")
 * )
 */
class SearchApiElasticesearch extends BackendPluginBase implements PluginFormInterface {

  /**
   * @var \Drupal\search_api_es\Connector
   */
  protected $connector;

  /**
   * SearchApiElasticesearch constructor.
   *
   * @param array $configuration
   * @param $plugin_id
   * @param array $plugin_definition
   * @param \Drupal\search_api_es\Connector $connector
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    array $plugin_definition,
    Connector $connector
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->connector = $connector;
  }

  /**
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   * @param array $configuration
   * @param string $plugin_id
   * @param mixed $plugin_definition
   *
   * @return \Drupal\Core\Plugin\ContainerFactoryPluginInterface|\Drupal\search_api\Backend\BackendInterface|\Drupal\search_api\Backend\BackendPluginBase|\Drupal\search_api\Plugin\ConfigurablePluginBase|\Drupal\search_api\Plugin\ConfigurablePluginInterface|static
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('search_api_es.connector')
    );
  }

  /**
   * @inheritDoc
   */
  public function addIndex(IndexInterface $index) {
    $params = [
      'index' => $index->id(),
      'body' => [
        'settings' => [
          'number_of_shards' => 3,
          'number_of_replicas' => 2,
        ],
      ],
    ];
    $this
      ->connector
      ->getClient($this->configuration['server_url'])
      ->indices()
      ->create($params);
  }

  public function updateIndex(IndexInterface $index) {
    $client = $this
      ->connector
      ->getClient($this->configuration['server_url']);

    // Remove old index.
    if ($client->indices()->exists(['index' => $index->id()])) {
      $client->indices()->delete(['index' => $index->id()]);
    }
    // Create new index. Add field mappings and settings.
    $params = [
      'index' => $index->id(),
      'body' => [
        'settings' => [
          'number_of_shards' => 3,
          'number_of_replicas' => 2,
        ],
        'mappings' => [
          '_source' => [
            'enabled' => TRUE,
          ],
          'properties' => [
            '_language' => [
              'type' => FieldTypeConvert::associateTypes()['string'],
            ],
          ],
        ],
      ],
    ];

    foreach ($index->getFields() as $field_name => $field) {
      $params['body']['mappings']['properties'][$field_name] = [
        'type' => FieldTypeConvert::type($field->getType()),
      ];
    }

    $client->indices()->create($params);
    $index->reindex();
  }

  public function removeIndex($index) {
    $client = $this->connector->getClient($this->configuration['server_url']);
    $client->indices()->delete(['index' => $index->id()]);
  }

  /**
   * @inheritDoc
   */
  public function indexItems(IndexInterface $index, array $items) {
    if (empty($items)) {
      return [];
    }

    $client = $this->connector->getClient($this->configuration['server_url']);
    foreach ($items as $id => $item) {
      $hit = [];
      $item_fields = $item->getFields();
      $params['body'][] = [
        'index' => [
          '_index' => $index->id(),
          '_id' => $id,
        ],
      ];
      $hit['_language'] = $item->getLanguage();
      foreach ($item_fields as $field_name => $item_field) {
        foreach ($item_field->getValues() as $value) {
          $hit[$field_name][] = $value instanceof TextValue ? $value->getText() : $value;
        }
      }
      $params['body'][] = $hit;
    }
    $client->bulk($params);

    return array_keys($items);
  }

  /**
   * @inheritDoc
   */
  public function deleteItems(IndexInterface $index, array $item_ids) {
    vd($item_ids, __FUNCTION__);
  }

  /**
   * @inheritDoc
   */
  public function deleteAllIndexItems(IndexInterface $index, $datasource_id = NULL) {
    $client = $this->connector->getClient($this->configuration['server_url']);
    $client->indices()->delete(['index' => $index->id()]);
    $client->indices()->create(['index' => $index->id()]);
  }

  /**
   * @inheritDoc
   */
  public function search(QueryInterface $query) {
    $results = $query->getResults();

    $params = ['index' => $query->getIndex()->id()];
    $client = $this
      ->connector
      ->getClient($this->configuration['server_url']);
    // Set only result count if exist 'server_index_status' tag.
    if ($query->hasTag('server_index_status')) {
      // @see search_api_preprocess_search_api_index
      $response = $client->search($params);
      $results->setResultCount($response['hits']['total']['value']);

      return;
    }

    $params['body'] = [
      'from' => $query->getOption('offset', 0),
      'size' => $query->getOption('limit', 10),
      'sort' => $query->getSorts(),
      'query' => [
        'bool' => (new FullTextConverter(
            $query->getKeys(),
            $query->getFulltextFields(),
            $query->getParseMode()->getPluginId()
          ))->get()
          + ConditionHelper::convertGroup($query->getConditionGroup()),
      ],
    ];

    // Search in elasticsearch.
    $response = $client->search($params);
    $results->setExtraData('searck_api_es_response', $response);

    // Add elsaticsearch result to Query.
    $results->setResultCount($response['hits']['total']['value']);
    foreach ($response['hits']['hits'] as $hit) {
      /** @var \Drupal\search_api\Utility\FieldsHelper $field_helper */
      $field_helper = \Drupal::service('search_api.fields_helper');
      $result_item = $field_helper->createItem($query->getIndex(), $hit['_id']);
      $index_fields = $query->getIndex()->getFields();
      foreach ($index_fields as $index_field) {
        $field = clone $index_field;
        // Skip if index field_id not found in elasticesearch.
        if (!isset($hit['_source'][$field->getFieldIdentifier()])) {
          continue;
        }

        if (is_array($hit['_source'][$field->getFieldIdentifier()])) {
          foreach ($hit['_source'][$field->getFieldIdentifier()] as $item) {
            $field->addValue($item);
          }
        }
        else {
          $field->addValue($hit['_source'][$field->getFieldIdentifier()]);
        }

        $result_item->setField($field->getFieldIdentifier(), $field);
      }
      $results->addResultItem($result_item);
    }
  }

  /**
   * @inheritDoc
   */
  public function defaultConfiguration() {
    return [
      'server_url' => '',
    ];
  }

  /**
   * @inheritDoc
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form['server_url'] = [
      '#type' => 'textfield',
      '#title' => t('Server URL'),
      '#default_value' => $this->configuration['server_url'],
      '#description' => t(
        'URL and port of a server (node) in the cluster. ' .
        'Please, always enter the port even if it is default one. ' .
        'Nodes will be automatically discovered. ' .
        'Examples: http://localhost:9200 or https://localhost:443.'
      ),
      '#required' => TRUE,
      '#weight' => 3,
    ];

    return $form;
  }

  /**
   * @inheritDoc
   */
  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
    $server_url = $form_state->getValue('server_url');
    if (!UrlHelper::isValid($server_url)) {
      $form_state->setErrorByName('server_url', $this->t('Is not valid server url'));
    }
    if (!UrlHelper::isExternal($server_url)) {
      $form_state->setErrorByName('server_url', $this->t('Please add protocol. Example http://'));
    }

  }

  /**
   * @inheritDoc
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    // TODO: Implement submitConfigurationForm() method.
  }

  /**
   * @inheritDoc
   */
  public function viewSettings() {
    $info[] = [
      'label' => $this->t('Url to Elasticsearch'),
      'info' => $this->configuration['server_url'],
    ];
    $client = $this
      ->connector
      ->getClient($this->configuration['server_url']);
    try {
      $status = $this->t('Elasticsearch version @version', ['@version' => $client->info()['version']['number']]);
    } catch (\Exception $e) {
      $status = $this->t($e->getMessage());
    }

    $info[] = [
      'label' => $this->t('Connect'),
      'info' => $status,
    ];

    return $info;
  }

  protected function extraxtResult(QueryInterface $query, $response) {

  }

}
