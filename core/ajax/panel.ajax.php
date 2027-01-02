<?php
/* This file is part of the Jeedom plugin epeugeot.
 * Licensed under the GNU General Public License v3 or later.
 *
 * Données du panneau : lecture selon les droits sur l'équipement, corrections réservées aux administrateurs.
 */

try {
  require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
  include_file('core', 'authentification', 'php');
  // Jeedom ne charge seul que la classe du nom du plugin, pas epeugeotHistory
  require_once dirname(__FILE__) . '/../class/epeugeot.class.php';

  if (!isConnect()) {
    throw new Exception(__('401 - Accès non autorisé', __FILE__));
  }

  ajax::init();

  $eqLogic = eqLogic::byId(init('id'));
  if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'epeugeot' || $eqLogic->isWidget() || $eqLogic->isService() || !$eqLogic->hasRight('r')) {
    throw new Exception(__('Véhicule introuvable', __FILE__));
  }
  $id = $eqLogic->getId();

  if (init('action') == 'data') {
    $from = strtotime(init('from') . ' 00:00:00');
    $to = strtotime(init('to') . ' 00:00:00 +1 day');
    if ($from === false || $to === false || $from >= $to) {
      throw new Exception(__('Période incorrecte', __FILE__));
    }
    $tariffs = array();
    foreach (epeugeotHistory::tariffs() as $tariff) {
      $tariffs[$tariff['id']] = $tariff['name'];
    }
    $fuel = epeugeotHistory::fuel();
    ajax::success(array(
      'trips' => epeugeotHistory::pricedTrips($id, $from, $to),
      'charges' => epeugeotHistory::charges($id, $from, $to),
      'points' => epeugeotHistory::points($id, $from, $to),
      'months' => epeugeotHistory::months($id),
      'home' => epeugeotHistory::home(),
      'since' => epeugeotHistory::since($id),
      'imported' => epeugeotHistory::imported($id),
      'odometer' => epeugeotHistory::odometer($id),
      'services' => $tariffs,
      'health' => epeugeotHistory::health($id),
      'fuel' => $fuel === null ? null : $fuel['kind'],
      'hours' => isset(epeugeotHistory::tariffs()['home']['hours'], epeugeotHistory::tariffs()['home']['offpeak']),
    ));
  }

  if (init('action') == 'vehicle') {
    ajax::success($eqLogic->details());
  }

  if (init('action') == 'report') {
    ajax::success(epeugeotHistory::report($id));
  }

  if (!isConnect('admin')) {
    throw new Exception(__('401 - Accès non autorisé', __FILE__));
  }

  if (init('action') == 'edit') {
    $changes = array();
    foreach (array('service', 'cost', 'hidden') as $key) {
      if (isset($_POST[$key])) {
        $changes[$key] = $_POST[$key];
      }
    }
    epeugeotHistory::editCharge($id, intval(init('charge')), $changes);
    $eqLogic->storeValues(epeugeotHistory::totals($id));
    ajax::success();
  }

  if (init('action') == 'month') {
    epeugeotHistory::editMonth($id, (string) init('month'), $_POST);
    $eqLogic->storeValues(epeugeotHistory::totals($id));
    ajax::success();
  }

  if (init('action') == 'import') {
    $service = init('service');
    $save = init('save') == 1;
    $file = epeugeotImport::read(isset($_POST['csv']) ? (string) $_POST['csv'] : '', $service);
    if (!$save || $file['kind'] != 'bills') {
      $result = epeugeotHistory::importFile($eqLogic, $file, $save);
      if (!$save) {
        ajax::success($result);
      }
    } else {
      if (!array_key_exists($service, epeugeotHistory::tariffs())) {
        throw new Exception(__('Service inconnu', __FILE__));
      }
      $result = array('kind' => 'bills') + epeugeotHistory::importCharges($eqLogic, $file['rows'], $service);
    }
    epeugeotHistory::attribute($eqLogic);
    epeugeotHistory::recoverRanges($eqLogic);
    epeugeotHistory::recoverLevels($eqLogic);
    $eqLogic->storeValues(epeugeotHistory::totals($id));
    ajax::success($result);
  }

  if (init('action') == 'removeImported') {
    epeugeotHistory::removeImported($id);
    $eqLogic->storeValues(epeugeotHistory::totals($id));
    ajax::success();
  }

  throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . init('action'));
} catch (Throwable $e) {
  // Une erreur interne doit aussi s'afficher, sinon la page n'indique que « 500 »
  if (!($e instanceof Exception)) {
    log::add('epeugeot', 'error', $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
  }
  ajax::error(displayException($e), $e->getCode());
}
