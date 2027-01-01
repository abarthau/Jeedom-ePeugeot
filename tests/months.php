<?php
/* Saisie à la main des mois passés. Inclus par run.php. */
if (PHP_SAPI != 'cli') {
  exit;
}
// attribution.php laisse une table de recharges ancienne version
DB::$pdo->exec('DROP TABLE epeugeot_charge');
epeugeotHistory::createTables();
$id = 9100;
$ago = function ($_months) {
  return date('Y-m', strtotime(date('Y-m-01') . ' -' . $_months . ' months'));
};
$month = function ($_name) use ($id) {
  foreach (epeugeotHistory::months($id) as $month) {
    if ($month['month'] == $_name) {
      return $month;
    }
  }
  return null;
};
$refused = function ($_month, $_values) use ($id) {
  try {
    epeugeotHistory::editMonth($id, $_month, $_values);
    return false;
  } catch (Exception $e) {
    return true;
  }
};
config::save('tariffs', '', 'epeugeot');
epeugeotHistory::saveTariffs(array(array('id' => 'home', 'name' => 'Domicile', 'kwh' => '0,2'), array('id' => 'electromob', 'name' => 'Electro-Mob', 'kwh' => '0,4')));
config::$data['publicService'] = 'electromob';

// Mois sans aucune donnée, plus ancien que les douze derniers
epeugeotHistory::editMonth($id, $ago(20), array('distance' => '1 250,5', 'rate' => '20', 'home_kwh' => '200', 'away_kwh' => '50', 'away' => '19,90'));
$one = $month($ago(20));
check('mois saisi : valeurs', $one['distance'] == 1250.5 && $one['used'] == 250.1 && $one['measured'] == 1250.5 && $one['paid'] == 250 && $one['away'] == 19.9);
check('mois saisi : coût selon le tarif', $one['home'] == 40 && $one['unpriced'] == 0 && $one['extra']['home'] == 40);
check('mois saisi : bilans étendus', count(epeugeotHistory::months($id)) == 21 && $month($ago(19))['distance'] == 0);

// Mois connu en partie
$start = strtotime($ago(2) . '-10 08:00');
DB::Prepare('REPLACE INTO epeugeot_trip (eqLogic_id, start_ts, end_ts, distance, energy) VALUES (:a, :b, :c, 100, 20)', array('a' => $id, 'b' => $start, 'c' => $start + 3600));
DB::Prepare("REPLACE INTO epeugeot_charge (eqLogic_id, ext_id, start_ts, end_ts, billed, cost, cost_kind, service) VALUES (:a, 'x', :b, :c, 10, 4, 'real', 'electromob')", array('a' => $id, 'b' => $start + 7200, 'c' => $start + 9000));
$before = $month($ago(2));
epeugeotHistory::editMonth($id, $ago(2), array('distance' => '900'));
$two = $month($ago(2));
check('distance corrigée, consommation gardée', $two['distance'] == 900 && $two['used'] == 180 && $two['away'] == 4 && $two['extra']['distance'] == 800 && $two['auto']->distance == 100 && $two['auto']->rate == 20);
epeugeotHistory::editMonth($id, $ago(2), array('distance' => '0', 'away' => '0'));
check('zéro accepté', $month($ago(2))['distance'] == 0 && $month($ago(2))['away'] == 0);
epeugeotHistory::editMonth($id, $ago(2), array('distance' => '', 'rate' => ''));
check('cases vides : retour au calcul', $month($ago(2)) == $before);

check('mois en cours ou futur refusé', $refused(date('Y-m'), array('distance' => 1)) && $refused('2999-01', array('distance' => 1)));
check('mois incorrect refusé', $refused('2020-13', array()) && $refused("2020-01\n", array()) && $refused('', array()) && $refused($ago(120), array()));
check('valeur incorrecte refusée', $refused($ago(3), array('distance' => '-5')) && $refused($ago(3), array('home' => 'abc')) && $refused($ago(3), array('rate' => '500')) && $refused($ago(3), array('away' => 'NAN')));

// Mois estimé : la saisie remplace l'estimation
$guess = null;
$id = $car->getId();
foreach (epeugeotHistory::months($id) as $item) {
  $guess = $item['guess_kwh'] > 0 && $item['month'] < date('Y-m') ? $item : $guess;
}
if ($guess !== null) {
  $read = function () use ($id, $guess) {
    foreach (epeugeotHistory::months($id) as $item) {
      if ($item['month'] == $guess['month']) {
        return $item;
      }
    }
  };
  epeugeotHistory::editMonth($id, $guess['month'], array('home_kwh' => '10'));
  check('estimation remplacée', $read()['guess_kwh'] == 0 && $read()['home_kwh'] == 10 && $read()['home'] == 2);
  epeugeotHistory::editMonth($id, $guess['month'], array('home' => '7'));
  check('coût seul : énergie estimée gardée', $read()['guess_kwh'] == $guess['guess_kwh'] && $read()['home'] == 7);
  epeugeotHistory::editMonth($id, $guess['month'], array());
}
check('mois estimé présent dans l\'essai', $guess !== null);
$id = 9100;
epeugeotHistory::removeVehicle($id);
check('véhicule supprimé : saisies effacées', count(epeugeotHistory::months($id)) == 12);
