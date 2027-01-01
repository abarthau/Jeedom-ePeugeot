<?php
/* Compteur de la prise : mesure des recharges, et recharges passées. Inclus par run.php. */
if (PHP_SAPI != 'cli') {
  exit;
}
$ev = new epeugeot();
$ev->setEqType_name('epeugeot');
$ev->setLogicalId('VINMETER000000001');
$ev->setName('Essai compteur');
$ev->setIsEnable(1);
$ev->setId(7800);
eqLogic::$all[] = $ev;
$ev->createCommands();
$ev->setConfiguration('batteryCapacity', '50');
$socket = new cmd();
$socket->setEqLogic_id(99998);
$socket->setName('Compteur borne');
$socket->setType('info');
$socket->setSubType('numeric');
$socket->setUnite('kWh');
$socket->save();
$savedTariffs = config::byKey('tariffs', 'epeugeot', '');
config::save('tariffs', '', 'epeugeot');
epeugeotHistory::saveTariffs(array(array('id' => 'home', 'name' => 'Maison', 'kwh' => '0,20')));
$base = strtotime('2026-11-10 00:00:00');
$position = array('latitude' => 48.8001, 'longitude' => 2.3001);
/* Fait vivre le compteur minute par minute et le véhicule toutes les cinq minutes */
$live = function ($_hour, $_level, $_gain, $_kw, $_read, $_where = null) use ($ev, $socket, $base, $position) {
  $ts = $base + $_hour * 3600;
  $known = array('battery_level' => $_level, 'charging' => 0, 'mileage' => 500 + $_hour) + ($_where ?: $position);
  epeugeotHistory::track($ev, array(), $known, $ts);
  for ($minute = 1; $minute <= 200; $minute++) {
    $ts += 60;
    $on = $minute > 30 && $minute <= 150;
    $socket->value = $_read($minute, $on, max(0, min(120, $minute - 30)) / 60 * $_kw, $_kw);
    epeugeotHistory::sampleMeter($ev, $ts);
    if ($minute % 5 == 3) {
      $new = array('charging' => $on ? 1 : 0, 'battery_level' => $_level + round($_gain * max(0, min(120, $minute - 30)) / 120));
      epeugeotHistory::track($ev, $known, $new + $known, $ts);
      $known = $new + $known;
    }
  }
  $rows = epeugeotHistory::charges(7800, $base + $_hour * 3600, $ts);
  return count($rows) == 1 ? $rows[0] : null;
};
$index = function ($_minute, $_on, $_used) {
  return 1000 + $_used;
};
check('compteur : aucun choisi, énergie estimée', ($row = $live(0, 20, 20, 6, $index)) !== null && !$row['measured'] && abs($row['paid'] - 11.11) < .7);
$ev->setConfiguration('meterCmd', '#' . $socket->getId() . '#');
$row = $live(10, 20, 20, 6, $index);
check('index en kWh : mesure exacte malgré le retard du véhicule', $row['measured'] && $row['paid'] == 12 && $row['cost'] == 2.4);
$ev->setConfiguration('meterUnit', 'Wh');
$row = $live(20, 20, 20, 6, function ($_minute, $_on, $_used) {
  return $_minute < 60 ? 5000 + $_used * 1000 : ($_used - 2.9) * 1000; // remis à zéro pendant la charge
});
check('index en Wh remis à zéro', $row['measured'] && abs($row['paid'] - 12) < .11);
$ev->setConfiguration('meterUnit', 'W');
$row = $live(30, 20, 20, 6, function ($_minute, $_on, $_used, $_kw) {
  return $_on ? $_kw * 1000 : 3;
});
check('puissance en W', $row['measured'] && abs($row['paid'] - 12) < .05);
$ev->setConfiguration('meterUnit', 'kWh');
$row = $live(40, 20, 20, 6, function () {
  return 777;
});
check('compteur muet : énergie estimée', !$row['measured'] && $row['metered'] === null && $row['paid'] > 10);
$row = $live(50, 20, 20, 30, $index);
check('compteur partagé : valeur incohérente ignorée', !$row['measured'] && $row['metered'] === null);
$row = $live(60, 20, 20, 6, $index, array('latitude' => 45.1, 'longitude' => 4.1));
check('recharge ailleurs : compteur ignoré', $row['service'] != 'home' && !$row['measured']);
$ev->setConfiguration('meterUnit', '');
$socket->setUnite('litres');
try {
  $ev->meter();
  check('unité inconnue signalée', false);
} catch (Exception $e) {
  check('unité inconnue signalée', true);
}
$socket->setUnite('kWh');

// Historique Jeedom : détaillé, puis réduit à une valeur par heure
$from = strtotime('2026-09-01 00:00:00');
$until = strtotime('2026-11-20 00:00:00');
$past = function ($_start, $_hours, $_kw, $_ts) {
  return max(0, min($_hours, ($_ts - $_start) / 3600)) * $_kw;
};
$night = $from + 2 * 86400 + 22.5 * 3600;
$week = $from + 9 * 86400 + 1 * 3600;
$total = function ($_ts) use ($past, $night, $week, $base) {
  return 400 + $past($night, 5, 7, $_ts) + $past($week, 4, 1.8, $_ts) + $past($base + 10.5 * 3600, 2, 6, $_ts) + $past($base + 30 * 3600 * 3, .1, 3, $_ts);
};
$socket->past = array();
for ($ts = $from; $ts < $until; $ts += $ts < $from + 30 * 86400 ? 3600 : 600) {
  $socket->past[$ts] = round($total($ts), 2);
}
$rowsBefore = count(epeugeotHistory::charges(7800, 0, 2147483647));
$found = epeugeotHistory::importMeter($ev, false, $until);
check('historique : deux recharges trouvées, deux connues', count($found['added']) == 2 && $found['known'] == 2 && abs($found['added'][0]['kwh'] - 35) < .1 && abs($found['added'][1]['kwh'] - 7.2) < .1);
check('historique : horaires', abs($found['added'][0]['start'] - $night) <= 3600 && abs($found['added'][0]['end'] - $night - 5 * 3600) <= 3600);
check('historique : rien changé avant accord', count(epeugeotHistory::charges(7800, 0, 2147483647)) == $rowsBefore);
epeugeotHistory::importMeter($ev, true, $until);
$rows = array_values(array_filter(epeugeotHistory::charges(7800, 0, $from + 30 * 86400)));
check('historique : recharges ajoutées avec leur coût', count($rows) == 2 && $rows[1]['service'] == 'home' && $rows[1]['measured'] && abs($rows[1]['cost'] - 7) < .05);
$again = epeugeotHistory::importMeter($ev, true, $until);
check('historique : pas de doublon', count($again['added']) == 0 && count(epeugeotHistory::charges(7800, 0, 2147483647)) == $rowsBefore + 2);
epeugeotHistory::attribute($ev);
check('historique : restent à la maison', epeugeotHistory::charges(7800, 0, $from + 30 * 86400)[0]['service'] == 'home');
epeugeotHistory::editCharge(7800, $rows[0]['id'], array('hidden' => 1));
check('historique : une recharge retirée ne revient pas', count(epeugeotHistory::importMeter($ev, true, $until)['added']) == 0);

// Puissance, enregistrée seulement quand elle change
$socket->setUnite('W');
$socket->past = array($from => 0, $from + 40 * 86400 => 7000, $from + 40 * 86400 + 3 * 3600 => 0, $from + 41 * 86400 => 0);
$found = epeugeotHistory::importMeter($ev, false, $until);
check('historique de puissance', count($found['added']) == 1 && $found['added'][0]['kwh'] == 21 && $found['added'][0]['start'] == $from + 40 * 86400);
// Un relevé par jour ne permet pas de dater les recharges
$socket->setUnite('kWh');
$socket->past = array();
for ($day = 0; $day < 20; $day++) {
  $socket->past[$from + $day * 86400] = $day * 25;
}
check('un relevé par jour : rien d\'inventé', count(epeugeotHistory::importMeter($ev, false, $until)['added']) == 0);
$socket->past = array();
DB::$pdo->exec('DELETE FROM epeugeot_meter WHERE eqLogic_id = 7800');
check('sans historique', epeugeotHistory::importMeter($ev, false, $until)['since'] === null);
// Charge courte : lissée à l'heure dans Jeedom, visible dans le relevé du plugin. Peugeot n'a rien signalé
$ev->setConfiguration('meterUnit', 'kWh');
$socket->setUnite('kWh');
$day = $base + 20 * 86400;
$short = function ($_ts) use ($day) {
  return 3000 + round(.9 * max(0, min(1, ($_ts - $day - 600 * 60) / 1500)) + .2 * max(0, min(1, ($_ts - $day - 900 * 60) / 400)), 2);
};
$socket->past = array();
for ($ts = $day; $ts < $day + 86400; $ts += 60) {
  $socket->value = $short($ts);
  epeugeotHistory::sampleMeter($ev, $ts);
}
for ($ts = $day; $ts < $day + 86400; $ts += 3600) {
  $socket->past[$ts] = ($short($ts) + $short($ts + 1800)) / 2;
}
$end = $day + 86400;
$found = epeugeotHistory::importMeter($ev, false, $end, $day - 3600);
check('charge courte retrouvée', count($found['added']) == 1 && abs($found['added'][0]['kwh'] - .9) < .06 && abs($found['added'][0]['end'] - $day - 625 * 60) <= 120);
check('recharges vues, avec la raison', array_column($found['seen'], 'state') == array('small', 'new'));
check('charge tout juste finie : attend', array_column(epeugeotHistory::importMeter($ev, false, $day + 635 * 60, $day - 3600)['seen'], 'state') == array('recent'));
$rowsBefore = count(epeugeotHistory::charges(7800, 0, 2147483647));
$since = config::byKey('meterSince7800', 'epeugeot', '');
$ev->addMeterCharges($end);
$again = $ev->addMeterCharges($end);
check('ajout automatique, une seule fois', count(epeugeotHistory::charges(7800, 0, 2147483647)) == $rowsBefore + 1 && count($again['added']) == 0 && end($again['seen'])['state'] == 'known' && config::byKey('meterSince7800', 'epeugeot', '') === $since);
epeugeotHistory::removeVehicle(7800);
// Table d'une version précédente : colonne ajoutée sans perdre les recharges
DB::$pdo->exec('CREATE TABLE old_charge AS SELECT id, eqLogic_id, ext_id, start_ts, end_ts, level_start, level_end, energy, billed, cost, cost_kind, service, place, lat, lon, mode, mileage, hidden, service_kind FROM epeugeot_charge');
$count = DB::$pdo->query('SELECT COUNT(*) FROM old_charge')->fetchColumn();
DB::$pdo->exec('ALTER TABLE epeugeot_charge RENAME TO kept_charge');
DB::$pdo->exec('ALTER TABLE old_charge RENAME TO epeugeot_charge');
epeugeotHistory::createTables();
check('mise à jour de la table', DB::$pdo->query('SELECT COUNT(*) FROM epeugeot_charge WHERE metered IS NULL')->fetchColumn() == $count);
DB::$pdo->exec('DROP TABLE epeugeot_charge');
DB::$pdo->exec('ALTER TABLE kept_charge RENAME TO epeugeot_charge');
config::save('tariffs', $savedTariffs, 'epeugeot');
$ev->remove();
