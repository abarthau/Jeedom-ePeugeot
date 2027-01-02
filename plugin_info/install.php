<?php
/* This file is part of the Jeedom plugin epeugeot.
 * Licensed under the GNU General Public License v3 or later.
 */

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
require_once dirname(__FILE__) . '/../core/class/epeugeot.class.php';

function epeugeot_install() {
  epeugeotHistory::createTables();
  // Panneau dans le menu mobile et l'application Jeedom, sauf si la case a été décochée
  foreach (array('displayMobilePanel' => 1, 'country' => 'FR', 'poll' => 300, 'wake' => 15, 'socketport' => 55137, 'recordPosition' => 1, 'homeRadius' => 200, 'chargeLoss' => 10) as $key => $value) {
    if (config::byKey($key, 'epeugeot') === '') {
      config::save($key, $value, 'epeugeot');
    }
  }
}

function epeugeot_update() {
  epeugeot_install();
  // Une seule fois : l'ordre choisi ensuite par l'utilisateur est conservé
  $arrange = config::byKey('commandLayout', 'epeugeot') != 1;
  // Une seule fois aussi : température et santé de la batterie déjà historisées par Jeedom
  $recover = config::byKey('daysRecovered', 'epeugeot') != 1;
  // Et l'autonomie au début et à la fin des recharges déjà connues
  $ranges = config::byKey('rangesRecovered', 'epeugeot') != 1;
  // Et la batterie et l'autonomie au départ et à l'arrivée des trajets déjà connus
  $levels = config::byKey('levelsRecovered', 'epeugeot') != 1;
  foreach (eqLogic::byType('epeugeot') as $eqLogic) {
    $eqLogic->createCommands();
    // Nom d'origine seulement : un nom choisi par l'utilisateur est conservé
    $cmd = $eqLogic->getCmd('info', 'last_price');
    if (is_object($cmd) && $cmd->getName() == 'Dernière recharge : prix du kWh') {
      $cmd->setName('Dernière recharge : prix du kWh (TTC)');
      $cmd->save();
    }
    if ($arrange) {
      $eqLogic->arrange();
    }
    if ($ranges && !$eqLogic->isWidget() && !$eqLogic->isService()) {
      try {
        epeugeotHistory::recoverRanges($eqLogic);
      } catch (Throwable $e) {
        log::add('epeugeot', 'warning', 'Historique Jeedom illisible : ' . $e->getMessage());
      }
    }
    if ($levels && !$eqLogic->isWidget() && !$eqLogic->isService()) {
      try {
        epeugeotHistory::recoverLevels($eqLogic);
      } catch (Throwable $e) {
        log::add('epeugeot', 'warning', 'Historique Jeedom illisible : ' . $e->getMessage());
      }
    }
    if ($recover && !$eqLogic->isWidget() && !$eqLogic->isService()) {
      try {
        epeugeotHistory::recoverDays($eqLogic);
      } catch (Throwable $e) {
        log::add('epeugeot', 'warning', 'Historique Jeedom illisible : ' . $e->getMessage());
      }
    }
  }
  config::save('commandLayout', 1, 'epeugeot');
  config::save('daysRecovered', 1, 'epeugeot');
  config::save('rangesRecovered', 1, 'epeugeot');
  config::save('levelsRecovered', 1, 'epeugeot');
}

function epeugeot_remove() {
  foreach (array('session', 'evcPassword', 'evcSession', 'evcNoEquipment', 'evcSynced') as $key) {
    config::remove($key, 'epeugeot');
  }
  epeugeotHistory::dropTables();
}
