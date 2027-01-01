<?php
/* This file is part of the Jeedom plugin epeugeot.
 * Licensed under the GNU General Public License v3 or later.
 */

try {
  require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
  include_file('core', 'authentification', 'php');

  if (!isConnect('admin')) {
    throw new Exception(__('401 - Accès non autorisé', __FILE__));
  }

  ajax::init();

  switch (init('action')) {
    case 'state':
      ajax::success(epeugeot::request(array('action' => 'ping'), 5));
      break;
    case 'reload':
      epeugeot::reloadDaemon();
      ajax::success();
      break;
    case 'authUrl':
      ajax::success(epeugeot::request(array('action' => 'auth_url', 'country' => init('country')), 5));
      break;
    case 'login':
      $result = epeugeot::request(array('action' => 'login', 'country' => init('country'), 'code' => init('code')), 180);
      config::save('country', init('country'), 'epeugeot');
      ajax::success(epeugeot::sync($result['vehicles']));
      break;
    case 'sync':
      $result = epeugeot::request(array('action' => 'vehicles'), 180);
      ajax::success(epeugeot::sync($result['vehicles']));
      break;
    case 'sms':
      epeugeot::request(array('action' => 'sms'));
      ajax::success();
      break;
    case 'activate':
      epeugeot::request(array('action' => 'activate', 'sms' => init('sms'), 'pin' => init('pin')), 180);
      ajax::success();
      break;
    case 'logout':
      epeugeot::request(array('action' => 'logout'));
      ajax::success();
      break;
  }

  throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . init('action'));
} catch (Exception $e) {
  ajax::error(displayException($e), $e->getCode());
}
