<?php
/* Arrêt de la charge à la fin des heures creuses. Inclus par run.php. */
if (PHP_SAPI != 'cli') {
  exit;
}
$hours = function ($_hours) {
  config::save('tariffs', '', 'epeugeot');
  epeugeotHistory::saveTariffs(array(array('id' => 'home', 'name' => 'Domicile', 'kwh' => '0,2', 'offpeak' => '0,1', 'hours' => $_hours)));
};
$end = function ($_date) {
  $ts = epeugeotHistory::nextOffPeakEnd(strtotime($_date));
  return $ts === null ? null : date('Y-m-d H:i', $ts);
};
$hours('22:30-06:30, 12:00-14:00');
check('avant la nuit : lendemain matin', $end('2026-12-31 20:00') == '2027-01-01 06:30');
check('pendant les heures creuses : fin de celles en cours', $end('2026-12-31 23:00') == '2027-01-01 06:30' && $end('2027-01-01 03:00') == '2027-01-01 06:30');
check('deux plages : la première qui se termine', $end('2027-01-01 06:30') == '2027-01-01 14:00');
check('changement d\'heure', $end('2026-10-24 23:00') == '2026-10-25 06:30');
$hours('22:00-24:00, 00:00-06:00');
check('plages qui se suivent', $end('2027-01-01 21:00') == '2027-01-02 06:00');
$hours('20:00-24:00');
check('fin à minuit', $end('2027-01-01 21:00') == '2027-01-02 00:00');
$on = $car->getCmd('action', 'offpeak_stop_on');
$car->storeValues(array('remote_state' => 1));
$on->execute();
$at = epeugeotHistory::nextOffPeakEnd(time());
check('arrêt demandé', $car->getCmd('info', 'offpeak_stop')->execCmd() == 1 && $car->getCmd('info', 'offpeak_stop_at')->execCmd() == date('d/m H:i', $at) && epeugeot::daemonConfig()['vehicles'][0]['stop_at'] == $at);
epeugeot::handleMessage(array('type' => 'offpeak_done', 'vin' => $car->getLogicalId(), 'stop_at' => $at - 86400));
check('ancienne demande terminée : la nouvelle reste', $car->offpeakStopAt() == $at);
epeugeot::handleMessage(array('type' => 'offpeak_done', 'vin' => $car->getLogicalId(), 'stop_at' => $at));
check('une seule fois', $car->offpeakStopAt() == 0 && $car->getCmd('info', 'offpeak_stop')->execCmd() == 0);
$on->execute();
$car->getCmd('action', 'offpeak_stop_off')->execute();
check('arrêt annulé', $car->offpeakStopAt() == 0);
$car->setConfiguration('offpeakStopAt', time() - 3600);
check('heure dépassée ignorée', $car->offpeakStopAt() == 0);
$hours('');
foreach (array('heures creuses absentes' => 1, 'commandes non activées' => 0) as $label => $remote) {
  $car->storeValues(array('remote_state' => $remote));
  try {
    $on->execute();
    check('refus : ' . $label, false);
  } catch (Exception $e) {
    check('refus : ' . $label, $car->offpeakStopAt() == 0);
  }
  $hours('22:00-06:00');
}
$car->storeValues(array('remote_state' => 1));
