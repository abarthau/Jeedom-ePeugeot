<?php
/* Fin de charge et notification. Inclus par run.php. */
if (PHP_SAPI != 'cli') {
  exit;
}
$ev = new epeugeot();
$ev->setEqType_name('epeugeot');
$ev->setLogicalId('VINNOTIFY00000001');
$ev->setName('Essai charge');
$ev->setIsEnable(1);
$ev->setId(7700);
eqLogic::$all[] = $ev;
$ev->createCommands();
$phone = new cmd();
$phone->setEqLogic_id(99999);
$phone->setName('Telephone');
$phone->setType('action');
$phone->setSubType('message');
$phone->save();
$step = function ($_charging, $_level, $_status = null, $_plugged = 1) use ($ev, $phone) {
  $ev->updateValues(array('charging' => $_charging, 'battery_level' => $_level, 'autonomy' => $_level * 3, 'plugged' => $_plugged, 'charging_status' => $_status ?: ($_charging ? 'En charge' : 'Arrêtée')));
  return array(count($phone->sent), intval($ev->getCmd('info', 'charge_complete') ? $ev->getCmd('info', 'charge_complete')->execCmd() : -1));
};
$step(1, 50);
check('sans commande choisie : info seule', $step(0, 100, 'Terminée') == array(0, 1));
$ev->setConfiguration('notifyCmd', '#' . $phone->getId() . '#');
check('débranchée : remise à zéro', $step(0, 100, 'Inactive', 0) == array(0, 0));
check('charge en cours : rien', $step(1, 60) == array(0, 0) && $step(1, 99) == array(0, 0));
check('charge terminée : un message', $step(0, 100, 'Terminée') == array(1, 1) && $phone->sent[0]['message'] == 'Essai charge : charge terminée à 100 %, 300 km d\'autonomie.');
check('un seul message, même après un complément', $step(0, 100, 'Terminée') == array(1, 1) && $step(1, 99) == array(1, 1) && $step(0, 100, 'Terminée') == array(1, 1));
$step(0, 90, 'Inactive', 0);
$step(1, 40);
check('arrêt avant la fin, puis débranchée : rien', $step(0, 60) == array(1, 0) && $step(0, 60, 'Inactive', 0) == array(1, 0) && $step(0, 100, 'Inactive', 0) == array(1, 0));
$step(1, 40);
check('pause puis reprise : message à la vraie fin', $step(0, 55) == array(1, 0) && $step(1, 56) == array(1, 0) && $step(0, 99) == array(1, 0) && $step(0, 100) == array(2, 1));
$ev->setConfiguration('chargeLimit', 80);
$step(1, 50);
check('limite choisie', $step(0, 80) == array(3, 1) && strpos($phone->sent[2]['message'], '80 % (limite choisie)') !== false);
$ev->setConfiguration('notifyCmd', '#424242#');
$step(1, 50);
check('commande supprimée : la mise à jour continue', $step(0, 81) == array(3, 1));
try {
  $ev->notify('x', 'y', true);
  check('essai : erreur signalée', false);
} catch (Exception $e) {
  check('essai : erreur signalée', true);
}
$ev->remove();
