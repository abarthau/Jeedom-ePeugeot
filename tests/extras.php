<?php
/* Économies, heures creuses, température, santé de la batterie et bilan en mémoire. Inclus par run.php. */
if (PHP_SAPI != 'cli') {
  exit;
}
epeugeot::sync(array(array('id' => 'extra', 'vin' => 'VINTEST0000EXTRA', 'brand' => 'AP', 'label' => '', 'motorization' => 'Electric', 'picture' => '', 'services' => array())));
$ev = eqLogic::byLogicalId('VINTEST0000EXTRA', 'epeugeot');
$id = $ev->getId();
$ago = function ($_months) {
  return date('Y-m', strtotime(date('Y-m-01') . ' -' . $_months . ' months'));
};
$month = function ($_name) use ($id) {
  return array_column(epeugeotHistory::months($id), null, 'month')[$_name];
};
$refused = function ($_rate, $_prices) {
  try {
    epeugeotHistory::saveFuel($_rate, $_prices);
    return false;
  } catch (Exception $e) {
    return true;
  }
};
config::save('tariffs', '', 'epeugeot');
config::save('fuel', '', 'epeugeot');
config::save('historyMonths', 0, 'epeugeot');
$synced = config::byKey('evcSynced', 'epeugeot', 0);
config::save('evcSynced', 0, 'epeugeot'); // pas de recharge estimée d'après les trajets
$home = function ($_kwh) {
  return array(array('id' => 'home', 'name' => 'Domicile', 'kwh' => $_kwh, 'offpeak' => '0,1', 'hours' => '22:00-06:00'), array('id' => 'electromob', 'name' => 'Electro-Mob', 'kwh' => '0,4'));
};
epeugeotHistory::saveTariffs($home('0,2'));
foreach (array(4, 3, 2) as $n) {
  $start = strtotime($ago($n) . '-10 08:00');
  DB::Prepare('REPLACE INTO epeugeot_trip (eqLogic_id, ext_id, start_ts, end_ts, distance, energy) VALUES (:a, :x, :b, :c, 1000, 200)', array('a' => $id, 'x' => 'extra' . $n, 'b' => $start, 'c' => $start + 3600));
}
foreach (array(3, 2) as $n) {
  // 100 kWh de 20 h à minuit : moitié en heures creuses
  $start = strtotime($ago($n) . '-10 20:00');
  DB::Prepare("REPLACE INTO epeugeot_charge (eqLogic_id, level_start, start_ts, end_ts, billed, service) VALUES (:a, 10, :b, :c, 100, 'home')", array('a' => $id, 'b' => $start, 'c' => $start + 4 * 3600));
}
epeugeotHistory::reprice();

check('sans comparaison réglée, pas d\'économies', epeugeotHistory::fuel() === null && $month($ago(3))['saving'] === null);
epeugeotHistory::saveFuel('6,5', array(array('from' => '', 'price' => '2,00')));
$three = $month($ago(3));
check('économies : carburant moins électricité', $three['fuel'] == 130 && $three['home'] == 15 && $three['saving'] == 115);
check('avant le premier coût connu, rien à comparer', $month($ago(4))['distance'] == 1000 && $month($ago(4))['saving'] === null);
epeugeotHistory::saveFuel('6,5', array(array('from' => $ago(2) . '-01', 'price' => '1,5'), array('from' => '', 'price' => '2')));
check('nouveau prix du litre : le passé ne change pas', $month($ago(3))['saving'] == 115 && $month($ago(2))['saving'] == 82.5);
$days = date('t', strtotime($ago(2) . '-01'));
epeugeotHistory::saveFuel(6.5, array(array('from' => '', 'price' => 2), array('from' => $ago(2) . '-11', 'price' => 1)));
check('prix changé en cours de mois : moyenne', abs($month($ago(2))['fuel'] - 65 * (2 * 10 + ($days - 10)) / $days) < .2);
check('saisies refusées', $refused('abc', array(array('price' => 2))) && $refused('6', array()) && $refused('6', array(array('price' => ''))) && $refused('6', array(array('price' => 2), array('price' => 3)))
  && $refused('6', array(array('from' => '2026-02-31', 'price' => 2))) && $refused('6', array(array('from' => '<b>', 'price' => 2))) && $refused('60', array(array('price' => 2))));

check('heures creuses : moitié de la recharge', abs($three['low_kwh'] - 50) < .5 && abs($three['high_kwh'] - 50) < .5);
check('gain possible en heures creuses', abs($three['shift'] - 5) < .1);

// Température et santé de la batterie
$noon = strtotime($ago(0) . '-01 12:00');
$read = function ($_time, $_temp, $_soh) use ($ev, $noon) {
  epeugeotHistory::track($ev, array('updated_at' => 'avant'), array('updated_at' => date('d/m/Y H:i', $_time), 'outside_temp' => $_temp, 'battery_soh' => $_soh), $_time);
};
$yesterday = strtotime($ago(1) . '-15 12:00');
$read($yesterday, -4, 97);
$read($yesterday + 600, 6, 96.5);
$read($yesterday + 86400, 3, null);
$read($yesterday + 86500, 300, 0);
$one = $month($ago(1));
check('température : moyenne de chaque jour', $one['temp_days'] == 2 && $one['temp_sum'] == 4);
check('santé de la batterie : dernière valeur du mois', epeugeotHistory::health($id) == array(array('month' => $ago(1), 'soh' => 96.5)));
epeugeotHistory::track($ev, array('updated_at' => 'x'), array('updated_at' => 'x', 'outside_temp' => 40), $yesterday);
check('même lecture comptée une fois', $month($ago(1))['temp_sum'] == 4);
$ev->storeValues(array('battery_soh' => 96, 'outside_temp' => 5));
$ev->getCmd('info', 'battery_soh')->past = array($yesterday => 80, strtotime($ago(5) . '-03 10:00') => 99, strtotime($ago(5) . '-20 10:00') => 98);
$ev->getCmd('info', 'outside_temp')->past = array(strtotime($ago(5) . '-03 10:00') => 10, strtotime($ago(5) . '-03 12:00') => 20);
epeugeotHistory::recoverDays($ev);
epeugeotHistory::recoverDays($ev);
check('historique Jeedom repris, sans écraser ni doubler', epeugeotHistory::health($id) == array(array('month' => $ago(5), 'soh' => 98.0), array('month' => $ago(1), 'soh' => 96.5)) && $month($ago(5))['temp_sum'] == 15);

// Bilan en mémoire : après chaque changement, il doit être identique à un calcul complet
cache::$on = true;
$same = function () use ($id) {
  $kept = epeugeotHistory::months($id);
  $copy = cache::$data;
  cache::$data = array();
  $fresh = epeugeotHistory::months($id);
  cache::$data = $copy;
  return $kept == $fresh;
};
epeugeotHistory::months($id);
$copy = cache::$data;
DB::Prepare('UPDATE epeugeot_trip SET distance = 5000 WHERE eqLogic_id = :a AND ext_id = :x', array('a' => $id, 'x' => 'extra2'));
check('bilan en mémoire : servi sans recalcul', $month($ago(2))['distance'] == 1000 && cache::$data == $copy);
DB::Prepare('UPDATE epeugeot_trip SET distance = 1000 WHERE eqLogic_id = :a AND ext_id = :x', array('a' => $id, 'x' => 'extra2'));
$charge = epeugeotHistory::charges($id, 0, PHP_INT_MAX)[0];
$steps = array(
  'prix' => function () use ($home) { epeugeotHistory::saveTariffs($home('0,3'), 0); },
  'carburant' => function () { epeugeotHistory::saveFuel('7', array(array('from' => '', 'price' => 1.9))); },
  'mois saisi' => function () use ($id, $ago) { epeugeotHistory::editMonth($id, $ago(3), array('distance' => '1500')); },
  'mois rendu au calcul' => function () use ($id, $ago) { epeugeotHistory::editMonth($id, $ago(3), array()); },
  'coût corrigé' => function () use ($id, $charge) { epeugeotHistory::editCharge($id, $charge['id'], array('cost' => '33')); },
  'recharge retirée' => function () use ($id, $charge) { epeugeotHistory::editCharge($id, $charge['id'], array('hidden' => 1)); },
  'nouveau trajet' => function () use ($ev) { epeugeotHistory::importTrips($ev, array(array('id' => 'neuf', 'start' => time() - 7200, 'end' => time() - 3600, 'distance' => 42, 'energy' => 8))); },
  'température' => function () use ($read, $yesterday) { $read($yesterday + 2 * 86400, 12, 95); },
  'nouvelle recharge' => function () use ($ev) { epeugeotHistory::importCharges($ev, array(array('id' => 'neuve', 'start' => time() - 90000, 'end' => time() - 86400, 'kwh' => 30, 'cost' => 12, 'place' => '', 'home' => false)), 'electromob'); },
);
foreach ($steps as $name => $step) {
  $before = epeugeotHistory::months($id);
  $step();
  check('bilan en mémoire à jour : ' . $name, epeugeotHistory::months($id) != $before && $same());
}
foreach (array('chargeLoss' => 25, 'publicService' => 'home', 'evcSynced' => 5) as $key => $value) {
  $old = config::byKey($key, 'epeugeot', '');
  $print = cache::$data['epeugeot::months::' . $id];
  config::save($key, $value, 'epeugeot');
  check('bilan en mémoire recalculé : ' . $key, $same() && cache::$data['epeugeot::months::' . $id] != $print);
  config::save($key, $old, 'epeugeot');
}
$print = cache::$data['epeugeot::months::' . $id];
$ev->storeValues(array('mileage' => 4321));
check('bilan en mémoire recalculé : compteur de la voiture', $same() && cache::$data['epeugeot::months::' . $id] != $print);
cache::$data['epeugeot::months::' . $id] = 'illisible';
check('copie abîmée : recalculée', $same());
$count = DB::Prepare('SELECT COUNT(*) AS n FROM epeugeot_trip WHERE eqLogic_id = :a', array('a' => $id))['n'];
cache::$data = array();
epeugeotHistory::months($id);
check('cache vidé : aucune donnée perdue', $count == 4 && DB::Prepare('SELECT COUNT(*) AS n FROM epeugeot_trip WHERE eqLogic_id = :a', array('a' => $id))['n'] == $count);
cache::$on = false;
cache::$data = array();
config::save('fuel', '', 'epeugeot');
config::save('evcSynced', $synced, 'epeugeot');
$ev->remove();
check('voiture supprimée : ses relevés aussi', DB::Prepare('SELECT COUNT(*) AS n FROM epeugeot_day WHERE eqLogic_id = :a', array('a' => $id))['n'] == 0);
