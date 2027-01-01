<?php
/* This file is part of the Jeedom plugin epeugeot.
 * Licensed under the GNU General Public License v3 or later.
 *
 * Point d'entrée des messages du démon epeugeotd.
 */

header('Content-Type: application/json');
try {
  require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';

  if (!jeedom::apiAccess(init('apikey'), 'epeugeot')) {
    http_response_code(403);
    echo json_encode(array('state' => 'error'));
    die();
  }
  $message = json_decode(file_get_contents('php://input'), true);
  if (!is_array($message)) {
    throw new Exception('Message illisible');
  }
  // Le contenu n'est pas journalisé : il contient des jetons ou la position du véhicule
  log::add('epeugeot', 'debug', 'Message du démon : ' . (isset($message['type']) ? $message['type'] : '?')
    . (isset($message['values']) ? ' (' . implode(', ', array_keys($message['values'])) . ')' : ''));
  echo json_encode(array('state' => 'ok', 'result' => epeugeot::handleMessage($message)));
} catch (Throwable $e) {
  if (class_exists('log')) {
    log::add('epeugeot', 'error', $e->getMessage());
  }
  echo json_encode(array('state' => 'error'));
}
