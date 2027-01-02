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

// Prix moyens mensuels en France
$insee = function ($_prices) {
  $lines = '';
  foreach ($_prices as $name => $price) {
    $lines .= '<Obs TIME_PERIOD="' . $name . '" OBS_VALUE="' . $price . '" OBS_STATUS="A"/>';
  }
  return '<Series IDBANK="1">' . $lines . '</Series>';
};
$average = function ($_kind) {
  try {
    epeugeotHistory::saveFuel('6,5', array(), $_kind);
    return true;
  } catch (Exception $e) {
    return false;
  }
};
$own = epeugeotHistory::fuel();
check('prix moyens : site injoignable, réglage inchangé', !$average('gazole') && epeugeotHistory::fuel() == $own);
com_http::$answer = '<Error>rien</Error>';
check('prix moyens : réponse sans prix refusée', !$average('gazole') && !$average('inconnu'));
com_http::$answer = $insee(array($ago(2) => '1.8', $ago(3) => '2.0', $ago(4) => 'NaN', $ago(30) => '1.5'));
check('prix moyens enregistrés', $average('gazole') && strpos(end(com_http::$urls), '/000442588?') !== false);
check('chaque mois a son prix', $month($ago(3))['fuel'] == 130 && $month($ago(2))['fuel'] == 117);
check('mois absent : dernier prix connu', $month($ago(1))['litre'] == 1.8 && $month($ago(1))['litre_month'] == $ago(2) && $month($ago(4))['litre'] == 1.5);
com_http::$answer = $insee(array($ago(1) => '1.7', $ago(2) => '9'));
epeugeotHistory::updateAverages('gazole');
check('mois publié : ajouté, et le passé ne change pas', $month($ago(1))['litre'] == 1.7 && $month($ago(2))['fuel'] == 117);
$asked = count(com_http::$urls);
epeugeotHistory::updateAverages('gazole');
check('tout est connu : site non interrogé', count(com_http::$urls) == $asked);
com_http::$answer = null;
check('prix connus : enregistrement possible sans le site', $average('gazole') && epeugeotHistory::fuel()['prices'] == $own['prices']);
epeugeotHistory::saveFuel('6,5', $own['prices']);
check('retour à ses propres prix', epeugeotHistory::fuel()['kind'] === '' && abs($month($ago(2))['fuel'] - 65 * (2 * 10 + ($days - 10)) / $days) < .2);

// Autonomie au début et à la fin des recharges
$day = strtotime($ago(1) . '-01 00:00');
$range = function ($_hour, $_values) use ($ev, $day, &$rangeKnown) {
  epeugeotHistory::track($ev, $rangeKnown, $_values, $day + $_hour * 3600);
  $rangeKnown = $_values + $rangeKnown;
};
$rangeKnown = array('charging' => 0);
$last = function ($_from, $_to) use ($id, $day) {
  $rows = epeugeotHistory::charges($id, $day + $_from * 3600, $day + $_to * 3600);
  return count($rows) == 1 ? array($rows[0]['range_start'], $rows[0]['range_end']) : null;
};
$range(1, array('battery_level' => 40, 'autonomy' => 110, 'charging' => 1));
$range(2, array('battery_level' => 50, 'autonomy' => 138, 'charging' => 1));
check('autonomie pendant la recharge', $last(0, 5) == array(110, 138));
$range(3, array('battery_level' => 60, 'autonomy' => 160, 'charging' => 0));
$range(3.1, array('battery_level' => 60, 'autonomy' => 165, 'charging' => 0));
check('autonomie à la fin, même reçue un peu après', $last(0, 5) == array(110, 165));
$range(20, array('battery_level' => 30, 'autonomy' => 80));
$range(30, array('battery_level' => 70, 'autonomy' => 190, 'updated_at' => 'x'));
check('recharge non suivie', $last(6, 40) == array(80, 190));
$past = function ($_hour, $_length) use ($id, $day) {
  DB::Prepare('REPLACE INTO epeugeot_charge (eqLogic_id, ext_id, start_ts, end_ts) VALUES (:a, :x, :b, :c)', array('a' => $id, 'x' => 'range' . $_hour, 'b' => $day + $_hour * 3600, 'c' => $day + ($_hour + $_length) * 3600));
};
$past(100, 2);
$past(103, 2);
$past(300, 2);
$ev->storeValues(array('autonomy' => 1));
$ev->getCmd('info', 'autonomy')->past = array($day + 1 * 3600 => 5, $day + 99 * 3600 => 90, $day + 101 * 3600 => 120, $day + 102.5 * 3600 => 150, $day + 104 * 3600 => 180, $day + 106 * 3600 => 200);
check('autonomie retrouvée dans l\'historique', epeugeotHistory::recoverRanges($ev) == 2 && $last(99, 101) == array(90, 150) && $last(103, 104) == array(150, 200));
check('sans historique : rien d\'inventé, et le reste inchangé', $last(299, 301) == array(null, null) && $last(0, 5) == array(110, 165) && epeugeotHistory::recoverRanges($ev) == 0);
DB::Prepare('DELETE FROM epeugeot_charge WHERE eqLogic_id = :a AND start_ts >= :b AND start_ts < :c', array('a' => $id, 'b' => $day, 'c' => $day + 400 * 3600));

// Batterie et autonomie au départ et à l'arrivée des trajets, et coût
$ev->setConfiguration('batteryCapacity', 50);
$travel = function ($_hour, $_length, $_km, $_energy) use ($id, $day) {
  DB::Prepare('REPLACE INTO epeugeot_trip (eqLogic_id, ext_id, start_ts, end_ts, distance, energy) VALUES (:a, :x, :b, :c, :d, :e)',
    array('a' => $id, 'x' => 'level' . $_hour, 'b' => $day + $_hour * 3600, 'c' => $day + ($_hour + $_length) * 3600, 'd' => $_km, 'e' => $_energy));
};
$levels = function ($_hour) use ($id, $day) {
  $trip = epeugeotHistory::pricedTrips($id, $day + $_hour * 3600, $day + $_hour * 3600 + 1)[0];
  return array($trip['level_start'], $trip['level_end'], $trip['range_start'], $trip['range_end']);
};
$travel(50, 1, 25, 5);      // 10 % attendus
$travel(51.5, 1, 25, 5);    // repart une demi-heure plus tard
$travel(60, 1, 25, 5);      // l'historique montre une hausse
$travel(70, 1, 25, 5);      // baisse sans rapport avec l'énergie
$travel(80, .1, 2, .3);     // trop court pour changer le niveau
$travel(90, 1, 25, null);   // rien n'a été lu
$ev->storeValues(array('battery_level' => 1));
$ev->getCmd('info', 'battery_level')->past = array($day + 48 * 3600 => 80, $day + 50.5 * 3600 => 75, $day + 51.1 * 3600 => 70, $day + 52.6 * 3600 => 61,
  $day + 61.2 * 3600 => 90, $day + 71.2 * 3600 => 50);
$ev->getCmd('info', 'autonomy')->past = array($day + 48 * 3600 => 210, $day + 51.1 * 3600 + 2 => 184, $day + 52.6 * 3600 + 2 => 160);
check('batterie et autonomie des trajets', epeugeotHistory::recoverLevels($ev) == 3 && $levels(50) == array(80, 70, 210, 184) && $levels(51.5) == array(70, 61, 184, 160));
check('trajet court : niveau inchangé', $levels(80) == array(50, 50, 160, 160));
check('valeurs incohérentes ou absentes : rien d\'affiché', $levels(60) == array(null, null, null, null) && $levels(70) == $levels(60) && $levels(90) == $levels(60));
$row = $month($ago(1));
$trip = epeugeotHistory::pricedTrips($id, $day + 50 * 3600, $day + 50 * 3600 + 1)[0];
check('coût du trajet : prix moyen du kWh rechargé, pertes comprises', $trip['cost'] > 0 && $row['paid'] < 50 && abs($trip['cost'] - 5 / .9 * (100 * .2 * .5 + 100 * .1 * .5) / 100) < .02);
check('énergie inconnue : pas de coût', epeugeotHistory::pricedTrips($id, $day + 90 * 3600, $day + 90 * 3600 + 1)[0]['cost'] === null);
DB::Prepare('DELETE FROM epeugeot_trip WHERE eqLogic_id = :a AND start_ts >= :b AND start_ts < :c', array('a' => $id, 'b' => $day, 'c' => $day + 400 * 3600));
$ev->setConfiguration('batteryCapacity', '');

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
