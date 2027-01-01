<?php
/* Lancé par test_link.py : commandes Jeedom vers le vrai serveur du démon. */
require_once __DIR__ . '/bootstrap.php';
config::$data['socketport'] = intval($argv[1]);
$car = new epeugeot();
$car->setEqType_name('epeugeot');
$car->setLogicalId('VINTEST0000001234');
$car->setIsEnable(1);
$car->save();
$car->getCmd('action', 'charge_start_time_set')->execute(array('message' => '22:30'));
try {
  $car->getCmd('action', 'lock')->execute();
} catch (Exception $e) {
  echo $e->getMessage();
}
