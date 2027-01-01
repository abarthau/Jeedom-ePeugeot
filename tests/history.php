<?php
/* Historique, coûts et importations. Inclus par run.php, avec le véhicule $car. */
if (PHP_SAPI != 'cli') {
  exit;
}
date_default_timezone_set('Europe/Paris');
config::$data += array('info::latitude' => '48,8000', 'info::longitude' => '2.3000');
$id = $car->getId();
DB::$pdo->exec('DELETE FROM epeugeot_trip');
DB::$pdo->exec('DELETE FROM epeugeot_charge');
DB::$pdo->exec('DELETE FROM epeugeot_point');
$car->setConfiguration('batteryCapacity', '50');
$year = array(0, 2147483647);
$day = strtotime('2026-12-20 00:00:00');
$known = array();
$read = function ($_time, $_values) use ($car, $day, &$known) {
  list($hour, $minute) = explode(':', $_time);
  $now = $day + $hour * 3600 + $minute * 60;
  $_values['updated_at'] = date('d/m/Y H:i', $now);
  $result = epeugeotHistory::track($car, $known, $_values, $now);
  $known = array_merge($known, $_values);
  return $result;
};

// Lieux et tarifs
check('distance', abs(epeugeotHistory::distance(48.8566, 2.3522, 45.7640, 4.8357) - 391.5) < 1);
check('nombres saisis', epeugeotHistory::number('1 234,56 €') == 1234.56 && epeugeotHistory::number('1,234.5') == 1234.5 && epeugeotHistory::number('') === null);
check('heures creuses', epeugeotHistory::offPeakRanges('22:30-06:30, 12h-14h') == array(array(1350, 390), array(720, 840)) && epeugeotHistory::offPeakRanges('la nuit') === null);
check('part en heures creuses', abs(epeugeotHistory::offPeakShare($day + 21.5 * 3600, $day + 23.5 * 3600, '22:30-06:30') - .5) < .01);
epeugeotHistory::saveTariffs(array(
  array('id' => 'home', 'name' => 'Maison', 'kwh' => '0,20', 'offpeak' => '0,10', 'hours' => '22:30-06:30'),
  array('id' => 'electromob', 'name' => 'Electro-Mob', 'kwh' => '0.40', 'session' => '1'),
  array('id' => 'x<script>', 'name' => '<b>Borne</b>', 'minute' => '0,05'),
));
$tariffs = epeugeotHistory::tariffs();
check('tarifs', $tariffs['home']['kwh'] == 0.2 && $tariffs['xscript']['name'] == 'Borne');

// Recharge à domicile : 20 % de 50 kWh, 10 % de pertes, moitié en heures creuses
$result = $read('21:30', array('latitude' => 48.8001, 'longitude' => 2.3001, 'mileage' => 1000, 'battery_level' => 40, 'charging' => 1, 'charging_mode' => 'Lente'));
check('à la maison', $result['at_home'] == 1 && $result['home_distance'] == 0);
$read('22:30', array('battery_level' => 50, 'charging' => 1));
check('recharge en cours', epeugeotHistory::charges($id, 0, $year[1])[0]['end_ts'] === null);
$result = $read('23:30', array('battery_level' => 59, 'charging' => 0));
$read('23:35', array('battery_level' => 60, 'charging' => 0));
$charge = epeugeotHistory::charges($id, 0, $year[1])[0];
check('recharge à domicile', $charge['service'] == 'home' && $charge['level_end'] == 60 && $charge['energy'] == 10 && $charge['paid'] == 11.11);
check('coût estimé', $charge['cost_kind'] == 'estimated' && abs($charge['cost'] - 1.67) < .02);
$read('23:40', array('battery_level' => 60, 'charging' => 1));
$read('23:50', array('battery_level' => 62, 'charging' => 0));
check('reprise : même recharge', count(epeugeotHistory::charges($id, 0, $year[1])) == 1 && epeugeotHistory::charges($id, 0, $year[1])[0]['level_end'] == 62);
check('branchement sans énergie ignoré', $read('25:00', array('charging' => 1)) !== null && $read('25:05', array('charging' => 0)) !== null && count(epeugeotHistory::charges($id, 0, $year[1])) == 1);

// Trajet déduit du kilométrage, puis remplacé par celui de Peugeot
$read('32:00', array('mileage' => 1000, 'battery_level' => 62));
$read('32:10', array('mileage' => 1005, 'battery_level' => 60, 'latitude' => 48.83, 'longitude' => 2.33));
$read('32:20', array('mileage' => 1012, 'battery_level' => 56, 'latitude' => 48.88, 'longitude' => 2.38));
$trips = epeugeotHistory::trips($id, 0, $year[1]);
check('trajet déduit', count($trips) == 1 && $trips[0]['distance'] == 12 && $trips[0]['energy'] == 3 && $trips[0]['end_ts'] - $trips[0]['start_ts'] == 1200);
$trip = array('id' => str_repeat('T1', 150), 'start' => $day + 32 * 3600, 'end' => $day + 32.4 * 3600, 'distance' => 12.3, 'energy' => 2.5, 'from_lat' => 48.8, 'from_lon' => 2.3);
epeugeotHistory::importTrips($car, array($trip));
epeugeotHistory::importTrips($car, array(array('id' => 'autre identifiant') + $trip));
$trips = epeugeotHistory::trips($id, 0, $year[1]);
check('trajet de Peugeot', count($trips) == 1 && $trips[0]['distance'] == 12.3 && epeugeotHistory::lastTrip($id) == $trip['start']);
$known['mileage'] = 1005;
$read('32:22', array('mileage' => 1012));
check('pas de doublon', count(epeugeotHistory::trips($id, 0, $year[1])) == 1);
check('positions', count(epeugeotHistory::points($id, 0, $year[1])) == 3 && count(epeugeotHistory::points($id, 0, $year[1], 2)) == 2);

// Recharge dehors, puis facture du service
$read('33:00', array('battery_level' => 50, 'charging' => 1, 'charging_mode' => 'Rapide'));
$read('34:00', array('battery_level' => 70, 'charging' => 0));
$charge = epeugeotHistory::charges($id, 0, $year[1])[0];
check('recharge dehors', $charge['service'] == 'electromob' && $charge['cost'] == 5);
$bill = array('id' => 'evc:1', 'start' => $day + 32.9 * 3600, 'end' => $day + 36 * 3600, 'kwh' => 11.5, 'cost' => 6.3, 'place' => '<b>Marché</b>', 'home' => false);
check('rapprochement', epeugeotHistory::importCharges($car, array($bill), 'electromob') == array('added' => 0, 'matched' => 1, 'known' => 0));
$charge = epeugeotHistory::charges($id, 0, $year[1])[0];
check('prix facturé', $charge['cost'] == 6.3 && $charge['paid'] == 11.5 && $charge['cost_kind'] == 'real' && $charge['place'] == 'Marché');
epeugeotHistory::editCharge($id, $charge['id'], array('cost' => '7,10'));
epeugeotHistory::importCharges($car, array($bill), 'electromob');
check('prix corrigé conservé', epeugeotHistory::charges($id, 0, $year[1])[0]['cost'] == 7.1);
$old = array('id' => 'evc:0', 'start' => $day - 86400 * 3, 'end' => $day - 86400 * 3 + 3600, 'kwh' => 8, 'cost' => null) + $bill;
check('recharge inconnue ajoutée', epeugeotHistory::importCharges($car, array($old), 'electromob')['added'] == 1);
$charges = epeugeotHistory::charges($id, 0, $year[1]);
check('prix absent : estimé', count($charges) == 3 && $charges[2]['cost'] == 4.2 && $charges[2]['cost_kind'] == 'estimated');

// Tarifs modifiés : les coûts passés ne changent que si l'on corrige leur période
$new = array(array('id' => 'electromob', 'name' => 'Electro-Mob', 'kwh' => '1'));
epeugeotHistory::saveTariffs($new);
check('coût passé conservé', epeugeotHistory::charges($id, 0, $year[1])[2]['cost'] == 4.2);
epeugeotHistory::reprice();
check('coût passé conservé, même recalculé', epeugeotHistory::charges($id, 0, $year[1])[2]['cost'] == 4.2);
epeugeotHistory::importCharges($car, array($old), 'electromob');
check('coût passé conservé après un relevé', epeugeotHistory::charges($id, 0, $year[1])[2]['cost'] == 4.2);
epeugeotHistory::removeTariffs(strtotime('today'));
check('période supprimée', count(epeugeotHistory::tariffPeriods()) == 1 && epeugeotHistory::charges($id, 0, $year[1])[2]['cost'] == 4.2);
epeugeotHistory::saveTariffs($new, 0);
check('erreur de saisie corrigée', epeugeotHistory::charges($id, 0, $year[1])[2]['cost'] == 8 && epeugeotHistory::charges($id, 0, $year[1])[0]['cost'] == 7.1);
epeugeotHistory::editCharge($id, $charges[2]['id'], array('hidden' => 1));
epeugeotHistory::importCharges($car, array($old), 'electromob');
check('recharge retirée', count(epeugeotHistory::charges($id, 0, $year[1])) == 2);
try {
  epeugeotHistory::editCharge($id + 1, $charge['id'], array('cost' => 1));
  check('recharge d\'un autre véhicule refusée', false);
} catch (Exception $e) {
  check('recharge d\'un autre véhicule refusée', true);
}

// Recharge faite sans que Jeedom la voie
$read('50:00', array('battery_level' => 90, 'charging' => 0, 'mileage' => 1012));
check('recharge manquée', epeugeotHistory::charges($id, 0, $year[1])[0]['energy'] == 10);

$since = epeugeotHistory::since($id);
check('premières données : recharge retirée ignorée', $since['trips'] == $trip['start'] && $since['charges'] == $day + 21.5 * 3600 && epeugeotHistory::since(424242) == array('trips' => null, 'charges' => null));

// Fichiers CSV
$csv = "\xEF\xBB\xBFMes recharges\nDate de début;Date de fin;Station;Énergie (kWh);Prix/kWh;Montant HT;Montant TTC\n"
  . "03/11/2026 08:00;03/11/2026 09:30;\"Gare; quai 2\";12,5;0,40;4,17;5,00\nTotal;;;12,5;;;5,00\n";
$rows = epeugeotHistory::parseCsv($csv, 'electromob');
check('CSV français', count($rows) == 1 && $rows[0]['kwh'] == 12.5 && $rows[0]['cost'] == 5 && $rows[0]['place'] == 'Gare; quai 2' && $rows[0]['end'] - $rows[0]['start'] == 5400);
$rows = epeugeotHistory::parseCsv("Start,End,Location,Energy kWh,Total cost\n2026-11-03 08:00:00,2026-11-03 09:00:00,Paris,10.5,4.20\n", 'electromob');
check('CSV anglais', count($rows) == 1 && $rows[0]['cost'] == 4.2 && $rows[0]['kwh'] == 10.5);
try {
  epeugeotHistory::parseCsv("a;b\n1;2", 'electromob');
  check('CSV inconnu refusé', false);
} catch (Exception $e) {
  check('CSV inconnu refusé', true);
}

// Bilans
$months = epeugeotHistory::months($id);
check('bilan sur douze mois', count($months) == 12 && $months[11]['month'] == date('Y-m'));

// Messages du démon
epeugeot::handleMessage(array('type' => 'charges', 'charges' => array(array('id' => 'evc:9', 'start' => time() - 3600, 'end' => time() - 1800) + $bill)));
check('informations du mois', $car->getCmd('info', 'last_charge_cost')->execCmd() == 6.3 && $car->getCmd('info', 'month_cost')->execCmd() >= 6.3);
foreach (array('http://evil.test/?.evc-net.com', 'https://evc-net.com.evil.test', 'evil.test#x.evc-net.com') as $url) {
  try {
    epeugeot::evcUrl($url);
    check('adresse refusée : ' . $url, false);
  } catch (Exception $e) {
    check('adresse refusée : ' . $url, true);
  }
}
check('adresse evc-net', epeugeot::evcUrl('http://Electro-Mob.evc-net.com/Login/Login') == 'https://electro-mob.evc-net.com');
check('mot de passe chiffré par Jeedom', in_array('evcPassword', epeugeot::$_encryptConfigKey) && in_array('evcSession', epeugeot::$_encryptConfigKey));

// Durée de conservation
config::$data['historyMonths'] = 1;
DB::$pdo->exec('UPDATE epeugeot_trip SET end_ts = 1000');
epeugeotHistory::purge();
check('anciens trajets effacés', count(epeugeotHistory::trips($id, 0, $year[1])) == 0);
