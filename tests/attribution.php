<?php
/* Recharges du véhicule comparées à celles du service : maison, service, et mois d'avant l'installation. Inclus par run.php. */
if (PHP_SAPI != 'cli') {
  exit;
}
foreach (array('trip', 'charge', 'point') as $table) {
  DB::$pdo->exec('DELETE FROM epeugeot_' . $table);
}
$car->setConfiguration('batteryCapacity', '50');
config::$data['historyMonths'] = config::$data['evcSynced'] = '';
config::$data['publicService'] = 'electromob';
config::save('tariffs', '', 'epeugeot');
epeugeotHistory::saveTariffs(array(
  array('id' => 'home', 'name' => 'Domicile', 'kwh' => '0,20', 'offpeak' => '0,10', 'hours' => '22:00-06:00'),
  array('id' => 'electromob', 'name' => 'Electro-Mob'),
));
$first = strtotime(date('Y-m-01') . ' -4 months');
$at = function ($_day, $_hour) use ($first) {
  // Jour civil, puis heure : un changement d'heure ne décale pas le test
  return strtotime(date('Y-m-d', $first) . ' +' . ($_day - 1) . ' days') + intval($_hour * 3600);
};
// Recharge vue par le véhicule : niveaux en %, batterie de 50 kWh
$seen = function ($_start, $_end, $_from, $_to, $_more = array()) use ($id) {
  $row = $_more + array('eqLogic_id' => $id, 'start_ts' => $_start, 'end_ts' => $_end, 'level_start' => $_from, 'level_end' => $_to, 'energy' => ($_to - $_from) / 2);
  $names = array_keys($row);
  DB::Prepare('REPLACE INTO epeugeot_charge (' . implode(',', $names) . ') VALUES (:' . implode(',:', $names) . ')', $row);
};
$bill = function ($_ext, $_start, $_end, $_kwh, $_cost) {
  return array('id' => 'evc:' . $_ext, 'start' => $_start, 'end' => $_end, 'kwh' => $_kwh, 'cost' => $_cost, 'place' => 'Borne', 'home' => false);
};
$read = function ($_bills) {
  epeugeot::handleMessage(array('type' => 'charges', 'charges' => $_bills));
  epeugeot::handleMessage(array('type' => 'service', 'values' => array('total_count' => count($_bills))));
};
$list = function () use ($id) {
  return array_reverse(epeugeotHistory::charges($id, 0, 2147483647));
};

// Troisième mois : le plugin voit les recharges, sans connaître la position
$day = 62;
$seen($at($day, 22), $at($day + 1, 2), 20, 60);                        // nuit : absente du service
$seen($at($day + 2, 10), $at($day + 2, 12), 40, 60);                   // facturée par le service
$seen($at($day + 4, 9), $at($day + 4, 20), 30, 50, array('service' => 'home')); // vue en retard, donc notée trop large
epeugeotHistory::attribute($car);
check('rien à comparer : pas de supposition', $list()[0]['service'] === null);
$bills = array($bill(1, $at($day + 2, 9.9), $at($day + 2, 12.1), 11.5, 5), $bill(2, $at($day + 4, 11), $at($day + 4, 12), 11, 4.5));
$read($bills);
$rows = $list();
check('absente du service : à la maison', count($rows) == 3 && $rows[0]['service'] == 'home' && $rows[0]['paid'] == 22.22 && $rows[0]['cost'] == 2.22);
check('présente dans le service', $rows[1]['service'] == 'electromob' && $rows[1]['cost'] == 5 && $rows[1]['level_end'] == 60);
check('notée maison puis facturée : service', $rows[2]['service'] == 'electromob' && $rows[2]['cost'] == 4.5 && $rows[2]['end_ts'] - $rows[2]['start_ts'] == 3600);
$read($bills);
check('second relevé identique', $list() == $rows);

// La facture arrive avant la recharge du véhicule
$seen($at($day + 6, 10), $at($day + 6, 12), 40, 60);
DB::$pdo->exec('UPDATE epeugeot_charge SET level_start = NULL WHERE ext_id = \'evc:1\'');
$read(array_merge($bills, array($bill(3, $at($day + 8, 10), $at($day + 8, 11), 6, 3))));
$seen($at($day + 8, 10), $at($day + 8, 11.2), 40, 50);
$read($bills);
$rows = $list();
check('facture connue avant : une seule recharge', count($rows) == 5 && $rows[4]['ext_id'] == 'evc:3' && $rows[4]['level_end'] == 50 && $rows[4]['cost'] == 3);

// Une recharge à la maison juste après celle du service n'est pas confondue avec elle
$seen($at($day + 10, 12.3), $at($day + 10, 20), 20, 80);
$read(array($bill(4, $at($day + 10, 11), $at($day + 10, 12), 8, 4)));
check('recharges voisines distinctes', $list()[5]['cost'] == 4 && $list()[6]['service'] == 'home' && $list()[6]['paid'] == 33.33);

// Véhicule ailleurs, d'après l'arrivée du trajet précédent : ni maison, ni carte
DB::Prepare('REPLACE INTO epeugeot_trip (eqLogic_id, ext_id, start_ts, end_ts, distance, energy, to_lat, to_lon) VALUES (:id, \'t\', :a, :b, 1, 0.2, 45.1, 3.1)', array('id' => $id, 'a' => $at($day + 12, 8), 'b' => $at($day + 12, 9)));
$seen($at($day + 12, 9.5), $at($day + 12, 10), 40, 60, array('service' => 'electromob'));
$read($bills);
$last = $list()[7];
check('ailleurs et hors carte : à préciser', $last['service'] === null && $last['cost'] === null);
epeugeotHistory::editCharge($id, $last['id'], array('service' => 'home'));
$read($bills);
check('choix à la main conservé', $list()[7]['service'] == 'home' && $list()[7]['cost'] == 2.22);

// Deux mois avant la première recharge vue : trajets de 100 + 50 kWh, service 45 kWh délivrés le premier mois
$trips = array();
foreach (array(array(3, 250, 50), array(10, 250, 50), array(33, 250, null)) as $trip) {
  $trips[] = array('start' => $at($trip[0], 8), 'end' => $at($trip[0], 12), 'distance' => $trip[1]) + ($trip[2] === null ? array() : array('energy' => $trip[2]));
}
epeugeotHistory::importTrips($car, $trips);
$read(array($bill(9, $at(5, 10), $at(5, 14), 50, 20)));
$months = array();
foreach (epeugeotHistory::months($id) as $month) {
  $months[$month['month']] = $month;
}
$one = $months[date('Y-m', $first)];
$two = $months[date('Y-m', $at(33, 8))];
// Premier mois : (100 - 45) / 0,9 ; second : 250 km à la consommation moyenne, soit 50 / 0,9
check('mois reconstitué', $one['guess_kwh'] == 61.1 && $one['away_kwh'] == 50 && $one['away'] == 20 && $two['guess_kwh'] == 55.6);
check('prix selon les heures creuses observées', $one['home'] > 61.1 * .1 && $one['home'] < 61.1 * .2 && $one['unpriced'] == 0);
$seenMonth = $months[date('Y-m', $at($day, 22))];
check('mois suivi : pas de reconstitution en double', $seenMonth['guess_kwh'] == 0 && $seenMonth['home_kwh'] > 50);
$totals = epeugeotHistory::totals($id);
check('bilan de l\'année', isset($totals['year_home_cost'], $totals['month_home_energy']) && $car->getCmd('info', 'year_cost')->execCmd() !== '');
// Table d'une version précédente
DB::$pdo->exec('DROP TABLE epeugeot_charge');
DB::$pdo->exec('CREATE TABLE epeugeot_charge (id INTEGER PRIMARY KEY)');
epeugeotHistory::createTables();
check('mise à jour de la table', DB::$pdo->query('SELECT service_kind FROM epeugeot_charge') !== false);
