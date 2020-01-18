<?php

namespace Drupal\search_api_es\Utility\Converter;

class FieldTypeConverter {

  public static function type(string $source) {
    $assoc = self::associateTypes();

    return isset($assoc[$source]) ? $assoc[$source] : $source;
  }

  public static function associateTypes() {
    return [
      'string' => 'keyword',
      'text' => 'text',
      'decimal' => 'double',
    ];
  }

}
