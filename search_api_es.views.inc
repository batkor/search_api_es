<?php

/**
 * Implements hook_views_data().
 */
function search_api_es_views_data() {
  $data['views']['spellcheck'] = [
    'title' => t('Did you mean'),
    'help' => t('Shows a possible text request.'),
    'area' => [
      'id' => 'spellcheck',
    ],
  ];
  return $data;
}
