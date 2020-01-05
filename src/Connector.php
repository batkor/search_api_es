<?php

namespace Drupal\search_api_es;

use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Elasticsearch\ClientBuilder;
use Psr\Log\LoggerInterface;

/**
 * The Elasticsearch connector service.
 */
class Connector {

  /**
   * @var \Elasticsearch\Client[]
   */
  protected $clients;

  /**
   * @var \Psr\Log\LoggerInterface
   */
  protected $logger;

  public function __construct(LoggerInterface $logger) {
    $this->logger = $logger;
  }

  /**
   * Returns Elasticsearch client.
   *
   * @param string $server_url
   *
   * @return \Elasticsearch\Client
   */
  public function getClient(string $server_url) {
    if (!isset($this->clients[$server_url])) {
      $client_builder = ClientBuilder::create();
      $client_builder->setHosts([$server_url]);
      $this->clients[$server_url] = $client_builder->build();
    }

    return $this->clients[$server_url];
  }

}
