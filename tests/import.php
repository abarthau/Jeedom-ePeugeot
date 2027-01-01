<?php
/* Import d'un fichier CSV : formats reconnus, et aucun doublon. Inclus par run.php. Adresses et trajets inventés. */
if (PHP_SAPI != 'cli') {
  exit;
}
$ev = new epeugeot();
$ev->setEqType_name('epeugeot');
$ev->setLogicalId('VINIMPORT00000001');
$ev->setName('Essai import');
$ev->setIsEnable(1);
$ev->setId(7900);
eqLogic::$all[] = $ev;
$ev->createCommands();
$ev->setConfiguration('batteryCapacity', '50');
$savedMonths = config::byKey('historyMonths', 'epeugeot', 0);
config::save('historyMonths', 0, 'epeugeot');
$all = function () {
  return epeugeotHistory::trips(7900, 0, 2147483647);
};
$app = "\xEF\xBB\xBFdate;heure de départ;heure d'arrivée;durée;adresse de départ;adresse d'arrivée;distance;Kilométrage au compteur (km);consommation moyenne (l/100km);prix du carburant (EUR/l);coût (EUR);catégorie;\n"
  . "\"21/04/24\";17:19;17:29;\"00:09\";\"1 Rue A  75001 Paris France\";\"2 Rue B  75002 Paris France\";\"7\";130;-;\"0\";\"0\";\"\"\n"
  . "\"21/04/24\";17:19;17:29;\"00:09\";\"1 Rue A  75001 Paris France\";\"2 Rue B  75002 Paris France\";\"7\";130;-;\"0\";\"0\";\"\"\n"
  . "\"21/04/24\";17:30;17:30;\"00:00\";\"\";\"2 Rue B\";\"0\";130;-;\"0\";\"0\";\"\"\n"
  . "\"22/04/24\";23:50;00:10;\"00:20\";\"2 Rue B\";\"1 Rue A\";\"12\";142;-;\"0\";\"0\";\"\"\n"
  . "\"12/06/24\";08:00;08:30;\"00:30\";\"1 Rue A\";\"2 Rue B\";\"20\";1162;-;\"0\";\"0\";\"\"\n"
  . "\"x\";08:00;08:30;\"00:30\";\"1 Rue A\";\"2 Rue B\";\"20\";1162;-;\"0\";\"0\";\"\"\n";
$file = epeugeotImport::read($app);
check('application Peugeot : lue', $file['kind'] == 'trips' && count($file['rows']) == 5 && $file['unread'] == 1);
check('année sur deux chiffres, heure à part', date('Y-m-d H:i', $file['rows'][0]['start']) == '2024-04-21 17:19' && $file['rows'][0]['energy'] === null);
check('arrivée après minuit', date('Y-m-d H:i', $file['rows'][3]['end']) == '2024-04-23 00:10');
$result = epeugeotHistory::importFile($ev, $file, false);
check('aperçu : rien n\'est enregistré', $result['added'] == 4 && $result['known'] == 1 && $result['total'] == 39 && count($all()) == 0);
check('trajets manquants signalés', count($result['gaps']) == 1 && $result['gaps'][0]['km'] == 1000);
epeugeotHistory::importFile($ev, $file, true);
check('trajets ajoutés', count($all()) == 4 && $all()[3]['from_place'] == '1 Rue A 75001 Paris' && $all()[3]['distance'] == 7);
check('second import : rien de plus', epeugeotHistory::importFile($ev, $file, true)['added'] == 0 && count($all()) == 4);
check('ne retarde pas la lecture chez Peugeot', epeugeotHistory::lastTrip(7900) === null);

// Peugeot fournit ensuite l'un d'eux, à la seconde près : il remplace celui du fichier, le voisin reste
$start = strtotime('2024-04-21 17:19:42');
epeugeotHistory::importTrips($ev, array(array('id' => 'a', 'start' => $start, 'end' => $start + 615, 'distance' => 7.3, 'energy' => 1.2)));
check('trajet de Peugeot préféré', count($all()) == 4 && $all()[3]['distance'] == 7.3 && epeugeotHistory::lastTrip(7900) == $start);
check('trajet de Peugeot jamais doublé', epeugeotHistory::importFile($ev, $file, true)['added'] == 0);

// Autres fichiers : date complète, durée, positions, miles, départ incertain
$file = epeugeotImport::read("Start date,End date,Distance (miles),Energy (kWh),Start latitude,Start longitude,End latitude,End longitude\n2024-05-01 08:00:00,2024-05-01 09:00:00,10,3.5,48.8,2.3,48.9,2.4\n");
check('fichier anglais', $file['kind'] == 'trips' && $file['rows'][0]['distance'] == 16.1 && $file['rows'][0]['energy'] == 3.5 && $file['rows'][0]['to_lat'] == 48.9);
$file = epeugeotImport::read("Date;Durée;Distance\n03/05/2024 10:00;45;30,5\n03/05/2024 12:00;1:10;40\n");
check('durée à la place de l\'arrivée', $file['rows'][0]['end'] - $file['rows'][0]['start'] == 2700 && $file['rows'][0]['distance'] == 30.5 && $file['rows'][1]['end'] - $file['rows'][1]['start'] == 4200);
$file = epeugeotImport::read("Date de départ;Départ au plus tôt;Date d'arrivée;Distance (km)\n21/04/2024 20:00;21/04/2024 17:00;21/04/2024 20:20;7\n");
check('départ incertain : trajet déjà connu', epeugeotHistory::importFile($ev, $file, false)['known'] == 1);
config::save('recordPosition', 0, 'epeugeot');
epeugeotHistory::importFile($ev, epeugeotImport::read("Date;Durée;Distance;Adresse de départ;Latitude;Longitude\n04/05/2024 10:00;45;30;Rue C;48,1;2,1\n"), true);
check('positions refusées : ni adresse ni coordonnées', $all()[1]['distance'] == 30 && $all()[1]['from_place'] === null && $all()[1]['from_lat'] === null);
config::save('recordPosition', 1, 'epeugeot');

// Recharges avec les niveaux de batterie
$text = "Date de début;Date de fin;Batterie début (%);Batterie fin (%);Énergie (kWh)\n05/05/2024 22:00;06/05/2024 03:00;40;80;18\n07/05/2024 22:00;08/05/2024 03:00;80;40;18\n";
$file = epeugeotImport::read($text);
check('recharges de la voiture : lues', $file['kind'] == 'car' && count($file['rows']) == 1 && $file['unread'] == 1);
$before = epeugeotHistory::rebuilt(7900);
$result = epeugeotHistory::importFile($ev, $file, true);
$charges = epeugeotHistory::charges(7900, 0, 2147483647);
check('recharge ajoutée', $result['added'] == 1 && count($charges) == 1 && $charges[0]['energy'] == 20 && $charges[0]['level_end'] == 80);
check('recharge jamais doublée', epeugeotHistory::importFile($ev, epeugeotImport::read($text), true)['added'] == 0 && count(epeugeotHistory::charges(7900, 0, 2147483647)) == 1);

// Une recharge importée ne fait pas croire que le plugin voyait déjà toutes les recharges
$synced = config::byKey('evcSynced', 'epeugeot', 0);
config::save('evcSynced', strtotime('2024-12-01'), 'epeugeot');
epeugeotHistory::importTrips($ev, array(array('id' => 'b', 'start' => strtotime('2024-07-01 08:00'), 'end' => strtotime('2024-07-01 12:00'), 'distance' => 300, 'energy' => 60)));
check('estimation gardée après une recharge importée', isset(epeugeotHistory::rebuilt(7900)['2024-07']));
config::save('evcSynced', $synced, 'epeugeot');

// Kilomètres manquants : estimés d'après le compteur
$sum = function ($_from = '0', $_to = '9') {
  $total = 0;
  foreach (epeugeotHistory::missingDistance(7900) as $day => $km) {
    $total += $day >= $_from && $day <= $_to ? $km : 0;
  }
  return round($total, 1);
};
$month = function ($_name) {
  foreach (epeugeotHistory::months(7900) as $month) {
    if ($month['month'] == $_name) {
      return $month;
    }
  }
};
// 1 000 km manquent, moins les 30 km du trajet importé depuis, et 123 km avant le premier trajet connu
check('km manquants estimés', abs($sum() - 1092.7) < 1 && abs($sum('0', '2024-04-21') - 123) < 1 && $sum('2024-06-13') == 0);
// Tout ce qui est compté jusqu'au dernier relevé (1 162 km), plus un trajet de 300 km fait ensuite
$counted = function () {
  return round(array_sum(array_column(epeugeotHistory::months(7900), 'distance')), 0);
};
check('total égal au compteur', $counted() == 1162 + 300);
$ev->storeValues(array('mileage' => 1700));
check('total égal au compteur actuel', $counted() == 1700 && epeugeotHistory::odometer(7900) == array('km' => 1700, 'before' => 0));
$ev->storeValues(array('mileage' => ''));
check('bilan du mois', $month('2024-05')['guess_km'] > 300 && abs($month('2024-05')['distance'] - 30 - $month('2024-05')['guess_km']) < .1 && $month('2024-07')['guess_km'] == 0);
config::save('evcSynced', strtotime('2024-12-01'), 'epeugeot');
$guess = epeugeotHistory::rebuilt(7900);
check('recharges estimées avec ces km', isset($guess['2024-05']) && $guess['2024-05']['kwh'] > 60);
config::save('evcSynced', $synced, 'epeugeot');
epeugeotHistory::editMonth(7900, '2024-05', array('distance' => '430'));
check('mois saisi à la main : le reste va aux autres mois', $month('2024-05')['guess_km'] == 0 && $month('2024-05')['distance'] == 430 && $counted() == 1462 && $sum('2024-05-01', '2024-05-31') == 0);
epeugeotHistory::editMonth(7900, '2024-05', array());
$found = strtotime('2024-05-20 08:00');
epeugeotHistory::importTrips($ev, array(array('id' => 'c', 'start' => $found, 'end' => $found + 14400, 'distance' => 400, 'energy' => 70)));
check('vrai trajet retrouvé : estimation réduite', abs($sum() - 692.7) < 1 && $counted() == 1462 && $sum('2024-05-20', '2024-05-20') == 0);
DB::$pdo->exec('DELETE FROM epeugeot_trip WHERE eqLogic_id = 7900 AND start_ts = ' . $found);

// Durée de conservation, fichier inconnu, retrait
config::save('historyMonths', 1, 'epeugeot');
check('trop ancien pour être conservé', epeugeotHistory::importFile($ev, epeugeotImport::read($app), true)['old'] == 5);
config::save('historyMonths', 0, 'epeugeot');
foreach (array("a;b\n1;2", '', "Date;Distance\nx;y") as $text) {
  try {
    epeugeotHistory::importFile($ev, epeugeotImport::read($text), true);
    check('fichier inconnu refusé', false);
  } catch (Exception $e) {
    check('fichier inconnu refusé', true);
  }
}
check('import compté', epeugeotHistory::imported(7900) == array('trips' => 4, 'charges' => 1, 'readings' => 4));
epeugeotHistory::removeImported(7900);
check('plus d\'estimation sans compteur', epeugeotHistory::missingDistance(7900) == array());
check('import retiré, le reste est gardé', count($all()) == 2 && count(epeugeotHistory::charges(7900, 0, 2147483647)) == 0);
epeugeotHistory::removeVehicle(7900);
config::save('historyMonths', $savedMonths, 'epeugeot');
