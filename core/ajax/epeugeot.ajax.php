<?php
/* This file is part of the Jeedom plugin epeugeot.
 * Licensed under the GNU General Public License v3 or later.
 */

try {
  require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
  include_file('core', 'authentification', 'php');
  // Jeedom ne charge seul que la classe du nom du plugin, pas epeugeotHistory
  require_once dirname(__FILE__) . '/../class/epeugeot.class.php';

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
    case 'evcInfo':
      ajax::success(array(
        'url' => config::byKey('evcUrl', 'epeugeot', ''),
        'user' => config::byKey('evcUser', 'epeugeot', ''),
        'card' => config::byKey('evcCard', 'epeugeot', ''),
        'saved' => config::byKey('evcPassword', 'epeugeot', '') != '',
      ));
      break;
    case 'evcConnect':
      ajax::success(epeugeot::evcConnect(init('url'), init('user'), init('password'), init('card')));
      break;
    case 'evcCode':
      ajax::success(epeugeot::request(array('action' => 'evc_code', 'code' => init('code')), 180));
      break;
    case 'evcSync':
      ajax::success(epeugeot::request(array('action' => 'evc_sync'), 180));
      break;
    case 'evcForget':
      epeugeot::evcForget();
      ajax::success();
      break;
    case 'tariffs':
      $periods = array();
      foreach (epeugeotHistory::tariffPeriods() as $period) {
        $periods[] = array('from' => $period['from'] == 0 ? '' : date('Y-m-d', $period['from']), 'tariffs' => array_values($period['tariffs']));
      }
      ajax::success(array('tariffs' => array_values(epeugeotHistory::tariffs()), 'periods' => $periods, 'today' => date('Y-m-d'), 'public' => config::byKey('publicService', 'epeugeot', 'electromob'), 'home' => epeugeotHistory::home() !== null));
      break;
    case 'saveTariffs':
      // « start » : prix de la première période, sans date de début
      $from = init('from') == 'start' ? 0 : strtotime(init('from', date('Y-m-d')) . ' 00:00:00');
      if ($from === false || ($from != 0 && ($from < strtotime('2010-01-01') || $from > strtotime('+1 year')))) {
        throw new Exception(__('Date de début incorrecte', __FILE__));
      }
      $count = epeugeotHistory::saveTariffs(json_decode(init('tariffs'), true) ?: array(), $from);
      if (array_key_exists(init('public'), epeugeotHistory::tariffs())) {
        config::save('publicService', init('public'), 'epeugeot');
      }
      ajax::success($count);
      break;
    case 'removeTariffs':
      ajax::success(epeugeotHistory::removeTariffs(strtotime(init('from') . ' 00:00:00')));
      break;
    case 'fuel':
      $fuel = epeugeotHistory::fuel();
      if ($fuel !== null) {
        $fuel['last'] = count($fuel['averages']) == 0 ? null : array('month' => array_key_last($fuel['averages']), 'price' => end($fuel['averages']));
        unset($fuel['averages']);
      }
      ajax::success($fuel);
      break;
    case 'saveFuel':
      epeugeotHistory::saveFuel(init('rate'), json_decode(init('prices'), true) ?: array(), init('kind'));
      ajax::success();
      break;
    case 'testNotify':
      $vehicle = eqLogic::byId(init('id'));
      if (!is_object($vehicle) || $vehicle->getEqType_name() != 'epeugeot') {
        throw new Exception(__('Véhicule introuvable', __FILE__));
      }
      if (!$vehicle->notify(__('Essai', __FILE__), $vehicle->getName() . ' : ' . __('les notifications de fin de charge fonctionnent.', __FILE__), true)) {
        throw new Exception(__('Choisissez une commande, puis sauvegardez avant d\'essayer', __FILE__));
      }
      ajax::success();
      break;
    case 'testMeter':
    case 'meterHistory':
      $vehicle = eqLogic::byId(init('id'));
      if (!is_object($vehicle) || $vehicle->getEqType_name() != 'epeugeot') {
        throw new Exception(__('Véhicule introuvable', __FILE__));
      }
      if (init('action') == 'meterHistory') {
        $result = epeugeotHistory::importMeter($vehicle, init('save') == 1);
        if (init('save') == 1) {
          $vehicle->storeValues(epeugeotHistory::totals($vehicle->getId()));
        }
        ajax::success($result);
      }
      $meter = $vehicle->meter();
      if ($meter === null) {
        throw new Exception(__('Choisissez le compteur, puis sauvegardez', __FILE__));
      }
      if ($meter['value'] === null) {
        throw new Exception(__('La commande n\'a pas encore de valeur', __FILE__));
      }
      ajax::success(array('value' => round($meter['value'], 3), 'power' => $meter['power']));
      break;
    case 'programs':
    case 'savePrograms':
      $vehicle = eqLogic::byId(init('id'));
      if (!is_object($vehicle) || $vehicle->getEqType_name() != 'epeugeot' || $vehicle->isWidget() || $vehicle->isService()) {
        throw new Exception(__('Véhicule introuvable', __FILE__));
      }
      $vin = $vehicle->getLogicalId();
      if (init('action') == 'savePrograms') {
        ajax::success(epeugeot::request(array('action' => 'save_programs', 'vin' => $vin, 'programs' => json_decode(init('programs'), true))));
      }
      if (init('refresh') == 1) {
        epeugeot::request(array('action' => 'command', 'vin' => $vin, 'cmd' => 'refresh'));
      }
      ajax::success(epeugeot::request(array('action' => 'programs', 'vin' => $vin), 20));
      break;
    case 'addWidget':
      ajax::success(epeugeot::addWidget());
      break;
    case 'previewWidget':
      ajax::success(epeugeot::previewWidget(init('id'), init('type'), init('vehicle'), init('text'), init('view'), init('hide'), init('width'), init('height')));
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
} catch (Throwable $e) {
  // Une erreur interne doit aussi s'afficher, sinon la page n'indique que « 500 »
  if (!($e instanceof Exception)) {
    log::add('epeugeot', 'error', $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
  }
  ajax::error(displayException($e), $e->getCode());
}
