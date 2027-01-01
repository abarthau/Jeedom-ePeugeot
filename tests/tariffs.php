<?php
/* Prix datés : un nouveau prix ne change jamais ce qui a été payé avant. Inclus par run.php. */
if (PHP_SAPI != 'cli') {
  exit;
}
$savedTariffs = config::byKey('tariffs', 'epeugeot', '');
$savedSync = config::byKey('evcSynced', 'epeugeot', 0);
$ev = new epeugeot();
$ev->setEqType_name('epeugeot');
$ev->setLogicalId('VINPRICES00000001');
$ev->setName('Essai prix');
$ev->setIsEnable(1);
$ev->setId(7950);
eqLogic::$all[] = $ev;
$ev->createCommands();
$ev->setConfiguration('batteryCapacity', '50');
$list = function ($_home, $_card = null, $_other = null) {
  $result = array(array('id' => 'home', 'name' => 'Domicile', 'kwh' => $_home), array('id' => 'electromob', 'name' => 'Electro-Mob', 'kwh' => $_card));
  return $_other === null ? $result : array_merge($result, array(array('id' => 'ionity', 'name' => 'Ionity', 'kwh' => $_other)));
};
$day = function ($_text) {
  return strtotime($_text . ' 00:00:00');
};
$charge = function ($_date, $_service) {
  DB::Prepare('REPLACE INTO epeugeot_charge (eqLogic_id, start_ts, end_ts, level_start, level_end, billed, service, service_kind) VALUES (7950, :a, :b, 20, 40, 10, :s, :k)',
    array('a' => strtotime($_date . ' 12:00:00'), 'b' => strtotime($_date . ' 14:00:00'), 's' => $_service, 'k' => 'manual'));
};
$costs = function () {
  $result = array();
  foreach (array_reverse(epeugeotHistory::charges(7950, 0, 2147483647)) as $charge) {
    $result[] = $charge['cost'] === null ? null : round($charge['cost'], 2);
  }
  return $result;
};
// Prix enregistrés par une ancienne version : valables depuis toujours
config::save('tariffs', json_encode($list(.2, .4)), 'epeugeot');
check('anciens prix repris', epeugeotHistory::tariffs()['home']['kwh'] == .2 && count(epeugeotHistory::tariffPeriods()) == 1);
$charge('2026-03-10', 'home');
$charge('2026-06-10', 'electromob');
$charge('2026-09-10', 'home');
epeugeotHistory::reprice();
check('coûts de départ', $costs() == array(2, 4, 2));
epeugeotHistory::saveTariffs($list('0,30', '0,60'));
epeugeotHistory::reprice();
check('nouveau prix aujourd\'hui : rien ne change avant', $costs() == array(2, 4, 2) && epeugeotHistory::tariffs()['home']['kwh'] == .3);
$charge(date('Y-m-d'), 'home');
epeugeotHistory::reprice(null, true);
check('nouvelle recharge : nouveau prix', $costs()[3] == 3);
epeugeotHistory::saveTariffs($list('0,25', '0,50'), $day('2026-05-01'));
check('nouveau prix daté dans le passé', $costs() == array(2, 5, 2.5, 3) && count(epeugeotHistory::tariffPeriods()) == 3);
epeugeotHistory::saveTariffs($list('0,25', '0,50'), $day('2026-08-01'));
check('prix identique : pas de période de plus', count(epeugeotHistory::tariffPeriods()) == 3);
epeugeotHistory::saveTariffs($list('0,10', '0,40'), 0);
check('correction d\'une période : les autres ne bougent pas', $costs() == array(1, 5, 2.5, 3));
$charge('2026-02-10', 'ionity');
epeugeotHistory::saveTariffs($list('0,30', '0,60', '0,59'));
check('premier prix d\'un service : vaut aussi pour avant', $costs()[0] == 5.9 && count(epeugeotHistory::tariffPeriods()) == 3);
$first = epeugeotHistory::charges(7950, 0, $day('2026-04-01'))[0];
epeugeotHistory::editCharge(7950, $first['id'], array('cost' => '9'));
epeugeotHistory::editCharge(7950, $first['id'], array('cost' => ''));
check('coût vidé : prix de l\'époque', $costs()[1] == 1);
epeugeotHistory::saveTariffs($list('0,80', '0,80', '0,80'), strtotime('+10 days'));
check('prix futur : pas encore appliqué', epeugeotHistory::tariffs()['home']['kwh'] == .3 && $costs()[4] == 3);
epeugeotHistory::removeTariffs($day('2026-05-01'));
check('période supprimée : prix précédents', $costs() == array(5.9, 1, 4, 1, 3));

// Mois estimés : prix du mois, moyenné si le prix change en cours de mois
config::save('tariffs', json_encode($list(.2, .4)), 'epeugeot');
config::save('evcSynced', $day('2026-02-01'), 'epeugeot');
foreach (array('2025-03-05', '2025-04-05') as $date) {
  epeugeotHistory::importTrips($ev, array(array('id' => $date, 'start' => $day($date), 'end' => $day($date) + 7200, 'distance' => 500, 'energy' => 90)));
}
$guess = epeugeotHistory::rebuilt(7950);
epeugeotHistory::saveTariffs($list(.5, .8));
check('recharges estimées : inchangées par un nouveau prix', epeugeotHistory::rebuilt(7950) == $guess && abs($guess['2025-03']['cost'] - 20) < .1);
epeugeotHistory::saveTariffs($list(.4, .4), $day('2025-04-16'));
$guess = epeugeotHistory::rebuilt(7950);
check('prix changé en cours de mois', abs($guess['2025-03']['cost'] - 20) < .1 && abs($guess['2025-04']['cost'] - $guess['2025-04']['kwh'] * .3) < .1);
epeugeotHistory::editMonth(7950, '2025-03', array('away_kwh' => '10'));
epeugeotHistory::saveTariffs($list(.9, .9));
$away = 0;
foreach (epeugeotHistory::months(7950) as $month) {
  $away = $month['month'] == '2025-03' ? $month['away'] : $away;
}
check('mois saisi sans coût : prix de ce mois-là', $away == 4);
epeugeotHistory::removeVehicle(7950);
config::save('tariffs', $savedTariffs, 'epeugeot');
config::save('evcSynced', $savedSync, 'epeugeot');
