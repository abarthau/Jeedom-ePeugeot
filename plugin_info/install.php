<?php
/* This file is part of the Jeedom plugin epeugeot.
 * Licensed under the GNU General Public License v3 or later.
 */

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

function epeugeot_install() {
  foreach (array('country' => 'FR', 'poll' => 300, 'wake' => 15, 'socketport' => 55137) as $key => $value) {
    if (config::byKey($key, 'epeugeot') === '') {
      config::save($key, $value, 'epeugeot');
    }
  }
}

function epeugeot_update() {
  epeugeot_install();
  foreach (eqLogic::byType('epeugeot') as $eqLogic) {
    $eqLogic->createCommands();
  }
}

function epeugeot_remove() {
  config::remove('session', 'epeugeot');
}
