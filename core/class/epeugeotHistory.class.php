<?php
/* This file is part of the Jeedom plugin epeugeot.
 * Licensed under the GNU General Public License v3 or later.
 *
 * Historique des trajets, des recharges et des positions, avec le coût des recharges.
 * Toutes les dates sont des horodatages Unix.
 */

class epeugeotHistory {
  const PLUGIN = 'epeugeot';
  /** Une charge reprise avant ce délai, sans avoir roulé, continue la précédente */
  const RESUME = 1800;
  /** Tolérance entre les horloges du véhicule et de la borne */
  const MARGIN = 1800;
  /** Les relevés du compteur ne servent qu'à mesurer les recharges, dont la plus longue absence suivie est de 30 jours */
  const METER_DAYS = 40;
  const NEW_CAR = 1000; // km : en dessous au premier relevé, les données commencent avec la voiture
  const METER_MIN = .5; // kWh : en dessous, ce n'est pas compté comme une recharge
  /** Recharges passées cherchées dans l'historique Jeedom */
  const METER_MONTHS = 36;
  /** Dix ans de bilans au plus */
  const MAX_MONTHS = 120;
  /** Valeurs d'un mois modifiables à la main, et maximum accepté */
  const MONTH_LIMITS = array('distance' => 50000, 'rate' => 100, 'home_kwh' => 20000, 'home' => 20000, 'away_kwh' => 20000, 'away' => 20000);

  /* ---------------------------------- Base ---------------------------------- */

  public static function createTables() {
    self::query('CREATE TABLE IF NOT EXISTS `epeugeot_trip` (
      `id` INT NOT NULL AUTO_INCREMENT, `eqLogic_id` INT NOT NULL, `ext_id` VARCHAR(96) NULL,
      `start_ts` INT NOT NULL, `end_ts` INT NOT NULL, `distance` DOUBLE NULL, `energy` DOUBLE NULL,
      `max_speed` DOUBLE NULL, `from_lat` DOUBLE NULL, `from_lon` DOUBLE NULL, `to_lat` DOUBLE NULL, `to_lon` DOUBLE NULL,
      PRIMARY KEY (`id`), UNIQUE (`eqLogic_id`, `ext_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    self::query('CREATE TABLE IF NOT EXISTS `epeugeot_charge` (
      `id` INT NOT NULL AUTO_INCREMENT, `eqLogic_id` INT NOT NULL, `ext_id` VARCHAR(96) NULL,
      `start_ts` INT NOT NULL, `end_ts` INT NULL, `level_start` DOUBLE NULL, `level_end` DOUBLE NULL,
      `energy` DOUBLE NULL, `billed` DOUBLE NULL, `cost` DOUBLE NULL, `cost_kind` VARCHAR(16) NULL,
      `service` VARCHAR(32) NULL, `place` VARCHAR(190) NULL, `lat` DOUBLE NULL, `lon` DOUBLE NULL,
      `mode` VARCHAR(32) NULL, `mileage` DOUBLE NULL, `hidden` INT NOT NULL DEFAULT 0, `service_kind` VARCHAR(16) NULL, `metered` DOUBLE NULL,
      PRIMARY KEY (`id`), UNIQUE (`eqLogic_id`, `ext_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    // Colonnes ajoutées après la première version des tables
    foreach (array('charge.service_kind' => 'VARCHAR(16)', 'charge.metered' => 'DOUBLE', 'charge.imported' => 'INT', 'charge.range_start' => 'DOUBLE', 'charge.range_end' => 'DOUBLE', 'trip.level_start' => 'DOUBLE', 'trip.level_end' => 'DOUBLE', 'trip.range_start' => 'DOUBLE', 'trip.range_end' => 'DOUBLE', 'trip.from_place' => 'VARCHAR(190)', 'trip.to_place' => 'VARCHAR(190)') as $column => $type) {
      list($table, $name) = explode('.', $column);
      try {
        self::query('SELECT `' . $name . '` FROM `epeugeot_' . $table . '` LIMIT 1');
      } catch (Throwable $e) {
        self::query('ALTER TABLE `epeugeot_' . $table . '` ADD COLUMN `' . $name . '` ' . $type . ' NULL');
      }
    }
    self::query('CREATE TABLE IF NOT EXISTS `epeugeot_meter` (
      `eqLogic_id` INT NOT NULL, `ts` INT NOT NULL, `kwh` DOUBLE NOT NULL, `raw` DOUBLE NOT NULL, `source` VARCHAR(32) NOT NULL,
      PRIMARY KEY (`eqLogic_id`, `ts`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    self::query('CREATE TABLE IF NOT EXISTS `epeugeot_odometer` (
      `eqLogic_id` INT NOT NULL, `ts` INT NOT NULL, `km` DOUBLE NOT NULL,
      PRIMARY KEY (`eqLogic_id`, `ts`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    self::query('CREATE TABLE IF NOT EXISTS `epeugeot_point` (
      `eqLogic_id` INT NOT NULL, `ts` INT NOT NULL, `lat` DOUBLE NOT NULL, `lon` DOUBLE NOT NULL,
      PRIMARY KEY (`eqLogic_id`, `ts`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    // Température moyenne et santé de la batterie, jour par jour
    self::query('CREATE TABLE IF NOT EXISTS `epeugeot_day` (
      `eqLogic_id` INT NOT NULL, `day` VARCHAR(10) NOT NULL, `temp` DOUBLE NULL, `temp_count` INT NOT NULL DEFAULT 0, `soh` DOUBLE NULL,
      PRIMARY KEY (`eqLogic_id`, `day`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    self::query('CREATE TABLE IF NOT EXISTS `epeugeot_month` (
      `eqLogic_id` INT NOT NULL, `month` VARCHAR(7) NOT NULL, `distance` DOUBLE NULL, `rate` DOUBLE NULL,
      `home_kwh` DOUBLE NULL, `home` DOUBLE NULL, `away_kwh` DOUBLE NULL, `away` DOUBLE NULL,
      PRIMARY KEY (`eqLogic_id`, `month`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
  }

  public static function dropTables() {
    foreach (array('trip', 'charge', 'point', 'month', 'meter', 'odometer', 'day') as $name) {
      self::query('DROP TABLE IF EXISTS `epeugeot_' . $name . '`');
    }
  }

  private static function query($_sql, $_params = array()) {
    $result = DB::Prepare($_sql, $_params, DB::FETCH_TYPE_ALL);
    // Toute écriture passe par ici : le bilan gardé en mémoire ne peut pas rester en retard. Positions et compteur de la prise n'y entrent pas
    if (preg_match('/^\s*(REPLACE|UPDATE|DELETE|DROP|ALTER)\b/i', $_sql) && !preg_match('/`epeugeot_(point|meter)`/', $_sql)) {
      self::renew();
    }
    return $result;
  }

  /* ------------------------------ Bilan en mémoire ----------------------------- */

  /** Change le numéro de version des données : les bilans calculés avant ne servent plus. */
  private static function renew() {
    $version = uniqid('', true);
    try {
      cache::set('epeugeot::version', $version);
    } catch (Throwable $e) {
      // Sans cache, le bilan est simplement recalculé à chaque fois
    }
    return $version;
  }

  /** Tout ce dont dépend un bilan en dehors des tables : un seul changement, et il est recalculé. */
  private static function fingerprint($_id) {
    $version = cache::byKey('epeugeot::version')->getValue('');
    $parts = array($version == '' ? self::renew() : $version, date('Y-m-d'));
    foreach (array('tariffs', 'fuel', 'fuelAverages', 'chargeLoss', 'publicService', 'evcSynced', 'evcVehicle', 'meterSince' . $_id) as $key) {
      $parts[] = config::byKey($key, self::PLUGIN, '');
    }
    $eqLogic = eqLogic::byId($_id);
    if (is_object($eqLogic)) {
      $cmd = $eqLogic->getCmd('info', 'mileage');
      $parts[] = is_object($cmd) ? $cmd->execCmd() : '';
      $parts[] = $eqLogic->batteryCapacity();
    }
    return md5(json_encode($parts));
  }

  /**
   * Bilan mensuel, du plus ancien au plus récent : depuis les premières données, et au moins douze mois.
   * Le résultat est gardé une journée au plus. Les données restent dans les tables : ce n'est qu'une copie du calcul.
   */
  public static function months($_id) {
    $key = 'epeugeot::months::' . $_id;
    try {
      // Empreinte prise avant le calcul : une écriture faite pendant celui-ci le rend aussitôt périmé
      $print = self::fingerprint($_id);
      $saved = @unserialize((string) cache::byKey($key)->getValue(''), array('allowed_classes' => array('stdClass')));
      if (is_array($saved) && isset($saved['print'], $saved['months']) && $saved['print'] === $print) {
        return $saved['months'];
      }
    } catch (Throwable $e) {
      $print = null;
    }
    $months = self::computeMonths($_id);
    if ($print !== null) {
      try {
        cache::set($key, serialize(array('print' => $print, 'months' => $months)), 86400);
      } catch (Throwable $e) {
        // Le cache ne sert qu'à aller plus vite
      }
    }
    return $months;
  }

  private static function one($_sql, $_params = array()) {
    $rows = self::query($_sql, $_params);
    return (is_array($rows) && count($rows) > 0) ? $rows[0] : null;
  }

  /** Les noms de colonnes viennent toujours du code, jamais d'une saisie. */
  private static function insert($_table, $_values) {
    $names = array_keys($_values);
    // REPLACE : DB::Prepare cherche un résultat après un INSERT, ce que certaines versions de PHP refusent
    self::query('REPLACE INTO `epeugeot_' . $_table . '` (`' . implode('`, `', $names) . '`) VALUES (:' . implode(', :', $names) . ')', $_values);
  }

  private static function change($_table, $_id, $_values) {
    $sets = array();
    foreach (array_keys($_values) as $name) {
      $sets[] = '`' . $name . '` = :' . $name;
    }
    $_values['id'] = $_id;
    self::query('UPDATE `epeugeot_' . $_table . '` SET ' . implode(', ', $sets) . ' WHERE `id` = :id', $_values);
  }

  public static function removeVehicle($_id) {
    foreach (array('trip', 'charge', 'point', 'month', 'meter', 'odometer', 'day') as $name) {
      self::query('DELETE FROM `epeugeot_' . $name . '` WHERE `eqLogic_id` = :id', array('id' => $_id));
    }
  }

  /** Efface ce qui est plus ancien que la durée choisie. 0 : tout est conservé. Les bilans saisis à la main restent. */
  public static function purge() {
    self::query('DELETE FROM `epeugeot_meter` WHERE `ts` < :ts', array('ts' => time() - self::METER_DAYS * 86400));
    $months = intval(config::byKey('historyMonths', self::PLUGIN, 0));
    if ($months <= 0) {
      return;
    }
    $limit = array('ts' => strtotime('-' . $months . ' months'));
    self::query('DELETE FROM `epeugeot_trip` WHERE `end_ts` < :ts', $limit);
    self::query('DELETE FROM `epeugeot_charge` WHERE `end_ts` < :ts', $limit);
    self::query('DELETE FROM `epeugeot_point` WHERE `ts` < :ts', $limit);
    self::query('DELETE FROM `epeugeot_odometer` WHERE `ts` < :ts', $limit);
  }

  /* --------------------------------- Lieux ---------------------------------- */

  /** Distance en km entre deux points. */
  public static function distance($_lat1, $_lon1, $_lat2, $_lon2) {
    $a = pow(sin(deg2rad($_lat2 - $_lat1) / 2), 2)
      + cos(deg2rad($_lat1)) * cos(deg2rad($_lat2)) * pow(sin(deg2rad($_lon2 - $_lon1) / 2), 2);
    return 12742 * asin(min(1, sqrt($a)));
  }

  /** Coordonnées de la maison (Réglages > Système > Configuration > Informations), ou null. */
  public static function home() {
    $lat = str_replace(',', '.', (string) config::byKey('info::latitude', 'core', ''));
    $lon = str_replace(',', '.', (string) config::byKey('info::longitude', 'core', ''));
    return (is_numeric($lat) && is_numeric($lon)) ? array(floatval($lat), floatval($lon)) : null;
  }

  public static function homeDistance($_lat, $_lon) {
    $home = self::home();
    return ($home === null || $_lat === null || $_lon === null) ? null : self::distance($home[0], $home[1], $_lat, $_lon);
  }

  public static function isHome($_lat, $_lon) {
    $distance = self::homeDistance($_lat, $_lon);
    return $distance === null ? null : $distance * 1000 <= max(30, intval(config::byKey('homeRadius', self::PLUGIN, 200)));
  }

  /* --------------------------------- Tarifs --------------------------------- */

  /**
   * Prix par période : array('from' => début, 'tariffs' => prix par service), de la plus ancienne à la plus récente.
   * La première commence à 0. Un changement de prix ouvre une période : les recharges d'avant gardent leur prix.
   */
  public static function tariffPeriods() {
    $saved = config::byKey('tariffs', self::PLUGIN, '');
    static $read = array(null, null);
    if ($read[0] !== null && $read[0] === $saved) {
      return $read[1]; // appelée pour chaque recharge : le texte n'est relu que s'il a changé
    }
    $read[0] = $saved;
    $saved = is_string($saved) ? json_decode($saved, true) : $saved;
    if (!is_array($saved)) {
      $saved = array();
    }
    // Avant la 1.3.5 : une seule liste, sans date
    $periods = isset($saved['periods']) ? $saved['periods'] : array(array('from' => 0, 'tariffs' => $saved));
    foreach ($periods as $index => $period) {
      $periods[$index]['tariffs'] = array_column($period['tariffs'], null, 'id');
    }
    $read[1] = $periods;
    return $periods;
  }

  private static function savePeriods($_periods) {
    usort($_periods, function ($_a, $_b) {
      return $_a['from'] - $_b['from'];
    });
    foreach ($_periods as $index => $period) {
      $_periods[$index]['tariffs'] = array_values($period['tariffs']);
    }
    config::save('tariffs', json_encode(array('periods' => $_periods)), self::PLUGIN);
  }

  /** Rang de la période en cours à cette date. */
  private static function periodAt($_periods, $_ts) {
    $found = 0;
    foreach ($_periods as $index => $period) {
      $found = $period['from'] <= $_ts ? $index : $found;
    }
    return $found;
  }

  private static function isPriced($_tariff) {
    return isset($_tariff['kwh']) || isset($_tariff['minute']) || isset($_tariff['session']);
  }

  /** Prix de tous les services, aujourd'hui ou à une date. */
  public static function tariffs($_ts = null) {
    $periods = self::tariffPeriods();
    return array_replace(array(
      'home' => array('id' => 'home', 'name' => 'Domicile'),
      'electromob' => array('id' => 'electromob', 'name' => 'Electro-Mob'),
    ), $periods[self::periodAt($periods, $_ts === null ? time() : $_ts)]['tariffs']);
  }

  /** Prix d'un service à une date, ou null. Sans prix connu à cette date, le premier donné ensuite. */
  private static function tariffAt($_service, $_ts) {
    $periods = self::tariffPeriods();
    for ($index = self::periodAt($periods, $_ts); $index < count($periods); $index++) {
      if (isset($periods[$index]['tariffs'][$_service]) && self::isPriced($periods[$index]['tariffs'][$_service])) {
        return $periods[$index]['tariffs'][$_service];
      }
    }
    return null;
  }

  /** Nombre saisi à la française ou à l'anglaise, ou null. */
  public static function number($_text) {
    if (is_int($_text) || is_float($_text)) {
      return floatval($_text);
    }
    $text = preg_replace('/[^0-9,.\-]/', '', (string) $_text);
    if (strpos($text, ',') !== false && strpos($text, '.') !== false) {
      // Le dernier signe est la virgule décimale, l'autre sépare les milliers
      $text = strrpos($text, ',') > strrpos($text, '.') ? str_replace('.', '', $text) : str_replace(',', '', $text);
    }
    $text = str_replace(',', '.', $text);
    return is_numeric($text) ? floatval($text) : null;
  }

  /**
   * Enregistre des prix valables à partir de $_from (aujourd'hui par défaut, 0 pour les tout premiers) jusqu'à la période suivante.
   * Seules les recharges estimées de cette période sont recalculées, avec celles qui n'avaient aucun prix.
   */
  public static function saveTariffs($_tariffs, $_from = null) {
    $result = array();
    foreach ($_tariffs as $tariff) {
      $name = trim(strip_tags((string) $tariff['name']));
      if ($name == '') {
        continue;
      }
      $id = preg_replace('/[^a-z0-9]/', '', strtolower((string) $tariff['id']));
      $clean = array('id' => $id != '' ? substr($id, 0, 32) : substr(md5($name), 0, 12), 'name' => $name);
      foreach (array('kwh', 'minute', 'session', 'offpeak') as $key) {
        $value = self::number(isset($tariff[$key]) ? $tariff[$key] : '');
        if ($value !== null && $value >= 0) {
          $clean[$key] = $value;
        }
      }
      $hours = isset($tariff['hours']) ? trim((string) $tariff['hours']) : '';
      if ($hours != '') {
        if (self::offPeakRanges($hours) === null) {
          throw new Exception(__('Heures creuses illisibles. Exemple : 22:30-06:30, 12:00-14:00', __FILE__));
        }
        $clean['hours'] = $hours;
      }
      $result[$clean['id']] = $clean;
    }
    $periods = self::tariffPeriods();
    $priced = false;
    foreach ($periods as $period) {
      $priced = $priced || count(array_filter($period['tariffs'], array(__CLASS__, 'isPriced'))) > 0;
    }
    $from = $priced ? ($_from === null ? strtotime('today') : intval($_from)) : 0;
    $index = self::periodAt($periods, $from);
    if ($periods[$index]['from'] != $from) {
      foreach ($result as $id => $tariff) {
        // Premier prix d'un service : rien à protéger, il vaut aussi pour les recharges d'avant
        if (self::isPriced($tariff) && !(isset($periods[$index]['tariffs'][$id]) && self::isPriced($periods[$index]['tariffs'][$id]))) {
          $periods[$index]['tariffs'][$id] = $tariff;
        }
      }
      if (self::prices($periods[$index]['tariffs']) == self::prices($result)) {
        $periods[$index]['tariffs'] = $result;
        self::savePeriods($periods);
        return self::reprice(null, true);
      }
      array_splice($periods, ++$index, 0, array(array('from' => $from)));
    }
    $periods[$index]['tariffs'] = $result;
    self::savePeriods($periods);
    return self::reprice(null, false, $from, isset($periods[$index + 1]) ? $periods[$index + 1]['from'] : PHP_INT_MAX) + self::reprice(null, true);
  }

  /** Supprime une période : les prix de la précédente la remplacent. */
  public static function removeTariffs($_from) {
    $periods = self::tariffPeriods();
    foreach ($periods as $index => $period) {
      if ($index > 0 && $period['from'] == $_from) {
        $end = isset($periods[$index + 1]) ? $periods[$index + 1]['from'] : PHP_INT_MAX;
        array_splice($periods, $index, 1);
        self::savePeriods($periods);
        return self::reprice(null, false, $_from, $end);
      }
    }
    throw new Exception(__('Période introuvable', __FILE__));
  }

  /** Ce qui compte pour comparer deux listes de prix : ni les noms, ni les services sans prix. */
  private static function prices($_tariffs) {
    $result = array();
    foreach (array_filter($_tariffs, array(__CLASS__, 'isPriced')) as $id => $tariff) {
      unset($tariff['id'], $tariff['name']);
      ksort($tariff);
      $result[$id] = $tariff;
    }
    ksort($result);
    return $result;
  }

  /** « 22:30-06:30, 12:00-14:00 » => plages en minutes, ou null si le texte est illisible. */
  public static function offPeakRanges($_text) {
    $ranges = array();
    foreach (preg_split('/\s*[,;]\s*/', trim($_text), -1, PREG_SPLIT_NO_EMPTY) as $part) {
      if (!preg_match('/^(\d{1,2})[:hH](\d{2})?\s*-\s*(\d{1,2})[:hH](\d{2})?$/', $part, $m)) {
        return null;
      }
      $from = $m[1] * 60 + intval(isset($m[2]) ? $m[2] : 0);
      $to = $m[3] * 60 + intval(isset($m[4]) ? $m[4] : 0);
      if ($from > 1440 || $to > 1440) {
        return null;
      }
      $ranges[] = array($from, $to);
    }
    return $ranges;
  }

  /** Prochaine fin d'heures creuses à la maison, ou null si elles ne sont pas renseignées. */
  public static function nextOffPeakEnd($_now) {
    $tariff = self::tariffs()['home'];
    $ranges = isset($tariff['hours']) ? self::offPeakRanges($tariff['hours']) : null;
    $next = null;
    foreach ($ranges ? $ranges : array() as $range) {
      $end = $range[1] % 1440;
      foreach ($ranges as $other) {
        // Plage prolongée par une autre, par exemple 22:00-24:00 puis 00:00-06:00
        if ($other[0] <= $other[1] ? ($end >= $other[0] && $end < $other[1]) : ($end >= $other[0] || $end < $other[1])) {
          continue 2;
        }
      }
      for ($day = 0; $day <= 1; $day++) {
        $ts = mktime(intdiv($end, 60), $end % 60, 0, date('n', $_now), date('j', $_now) + $day, date('Y', $_now));
        if ($ts > $_now && ($next === null || $ts < $next)) {
          $next = $ts;
        }
      }
    }
    return $next;
  }

  /** Part (0 à 1) de la période en heures creuses. La charge est supposée régulière. */
  public static function offPeakShare($_start, $_end, $_hours) {
    $ranges = self::offPeakRanges($_hours);
    if (!$ranges) {
      return 0;
    }
    $count = $inside = 0;
    $step = max(60, intval(($_end - $_start) / 1500));
    for ($ts = $_start; $ts < max($_end, $_start + 1); $ts += $step) {
      $minute = intval(date('G', $ts)) * 60 + intval(date('i', $ts));
      $count++;
      foreach ($ranges as $range) {
        $in = $range[0] <= $range[1] ? ($minute >= $range[0] && $minute < $range[1]) : ($minute >= $range[0] || $minute < $range[1]);
        if ($in) {
          $inside++;
          break;
        }
      }
    }
    return $inside / $count;
  }

  /** kWh payés : ceux de la borne s'ils sont connus, sinon ceux du compteur de la maison, sinon ceux de la batterie plus les pertes. */
  public static function paidEnergy($_charge) {
    if ($_charge['billed'] !== null) {
      return floatval($_charge['billed']);
    }
    if (self::isMetered($_charge)) {
      return floatval($_charge['metered']);
    }
    if ($_charge['energy'] === null) {
      return null;
    }
    // En charge rapide, la conversion a lieu dans la borne : elle compte après les pertes
    return floatval($_charge['energy']) / (1 - ($_charge['mode'] == 'Rapide' ? 0 : self::loss()));
  }

  /** Le compteur de la maison ne dit rien d'une recharge faite ailleurs. */
  private static function isMetered($_charge) {
    return $_charge['billed'] === null && isset($_charge['metered']) && $_charge['service'] == 'home';
  }

  /** Part de l'énergie perdue en charge lente. */
  private static function loss() {
    return max(0, min(50, floatval(config::byKey('chargeLoss', self::PLUGIN, 10)))) / 100;
  }

  /** Coût estimé d'après le tarif du service le jour de la recharge, ou null s'il manque un prix ou l'énergie. */
  public static function estimate($_charge) {
    $energy = self::paidEnergy($_charge);
    $tariff = $_charge['end_ts'] === null ? null : self::tariffAt($_charge['service'], $_charge['start_ts']);
    if ($tariff === null) {
      return null;
    }
    $cost = isset($tariff['session']) ? $tariff['session'] : 0;
    if (isset($tariff['kwh'])) {
      if ($energy === null) {
        return null;
      }
      $share = isset($tariff['offpeak'], $tariff['hours']) ? self::offPeakShare($_charge['start_ts'], $_charge['end_ts'], $tariff['hours']) : 0;
      $cost += $energy * ($tariff['kwh'] * (1 - $share) + ($share > 0 ? $tariff['offpeak'] * $share : 0));
    }
    if (isset($tariff['minute'])) {
      $cost += ($_charge['end_ts'] - $_charge['start_ts']) / 60 * $tariff['minute'];
    }
    return round($cost, 2);
  }

  /** Recalcule les coûts estimés. Les coûts facturés ou saisis ne changent pas. */
  public static function reprice($_id = null, $_missing = false, $_from = 0, $_to = PHP_INT_MAX) {
    $count = 0;
    $sql = "SELECT * FROM `epeugeot_charge` WHERE (`cost_kind` IS NULL OR `cost_kind` = 'estimated') AND `end_ts` IS NOT NULL" . ($_missing ? ' AND `cost` IS NULL' : '');
    $rows = $_id === null ? self::query($sql . ' AND `start_ts` >= :from AND `start_ts` < :to', array('from' => $_from, 'to' => $_to)) : self::query($sql . ' AND `id` = :id', array('id' => $_id));
    foreach ($rows as $charge) {
      $cost = self::estimate($charge);
      self::change('charge', $charge['id'], array('cost' => $cost, 'cost_kind' => $cost === null ? null : 'estimated'));
      $count++;
    }
    return $count;
  }

  /* ---------------------- Comparaison avec une autre voiture --------------------- */

  /** Prix moyens mensuels de vente au détail en métropole (TTC) : numéros des séries de l'Insee */
  const FUELS = array('gazole' => '000442588', 'sp95e10' => '010596132', 'sp95' => '000849411');

  /**
   * Consommation et prix du carburant choisis, ou null : array('rate' => L/100 km, 'kind' => clé de FUELS, ou vide pour ses propres prix,
   * 'prices' => [{from, price}], 'averages' => array(mois => prix)).
   */
  public static function fuel() {
    $saved = config::byKey('fuel', self::PLUGIN, '');
    $saved = is_string($saved) ? json_decode($saved, true) : $saved;
    if (!is_array($saved) || empty($saved['rate'])) {
      return null;
    }
    $saved += array('kind' => '', 'prices' => array());
    $saved['averages'] = $saved['kind'] === '' ? array() : self::averages($saved['kind']);
    return count($saved[$saved['kind'] === '' ? 'prices' : 'averages']) > 0 ? $saved : null;
  }

  /** Prix moyens déjà lus pour un carburant : array(« 2026-11 » => 2.15), du plus ancien au plus récent. */
  private static function averages($_kind) {
    $saved = config::byKey('fuelAverages', self::PLUGIN, '');
    $saved = is_string($saved) ? json_decode($saved, true) : $saved;
    return isset($saved[$_kind]) && is_array($saved[$_kind]) ? $saved[$_kind] : array();
  }

  /** Lit sur le site de l'Insee les mois qui manquent. Un prix déjà lu ne change plus : le passé reste le même. */
  public static function updateAverages($_kind, $_now = null) {
    $fuels = self::FUELS;
    $known = self::averages($_kind);
    $now = $_now === null ? time() : $_now;
    if (!isset($fuels[$_kind]) || isset($known[date('Y-m', strtotime(date('Y-m-01', $now) . ' -1 month'))])) {
      return;
    }
    $request = new com_http('https://bdm.insee.fr/series/sdmx/data/SERIES_BDM/' . $fuels[$_kind] . '?startPeriod=' . (date('Y', $now) - 11) . '-01');
    $request->setNoSslCheck(false);
    $found = array();
    preg_match_all('/<Obs\b[^>]*>/', (string) $request->exec(15, 2), $lines);
    foreach ($lines[0] as $line) {
      if (preg_match('/\bTIME_PERIOD="(\d{4}-\d{2})"/', $line, $period) && preg_match('/\bOBS_VALUE="([\d.]+)"/', $line, $price) && $price[1] > .3 && $price[1] < 10) {
        $found[$period[1]] = floatval($price[1]);
      }
    }
    if (count($found) == 0) {
      throw new Exception(__('Le site de l\'Insee n\'a pas donné de prix du carburant', __FILE__));
    }
    $all = $known + $found;
    if (count($all) == count($known)) {
      return;
    }
    ksort($all);
    $saved = config::byKey('fuelAverages', self::PLUGIN, '');
    $saved = is_string($saved) ? json_decode($saved, true) : $saved;
    config::save('fuelAverages', json_encode(array($_kind => $all) + (is_array($saved) ? $saved : array())), self::PLUGIN);
  }

  /** $_kind : carburant dont le prix moyen en France est suivi, ou vide pour ses propres prix.
   * $_prices : [{from : « 2026-01-15 » ou vide, price}]. Chaque prix vaut jusqu'au suivant, le premier aussi pour tout ce qui précède. */
  public static function saveFuel($_rate, $_prices, $_kind = '') {
    if (trim((string) $_rate) === '') {
      config::save('fuel', '', self::PLUGIN);
      return;
    }
    $rate = self::number($_rate);
    if ($rate === null || $rate <= 0 || $rate > 50) {
      throw new Exception(__('Consommation incorrecte : indiquez des litres aux 100 km, par exemple 6,5', __FILE__));
    }
    if ($_kind !== '') {
      if (!array_key_exists($_kind, self::FUELS)) {
        throw new Exception(__('Carburant inconnu', __FILE__));
      }
      try {
        self::updateAverages($_kind);
      } catch (Throwable $e) {
        if (count(self::averages($_kind)) == 0) {
          throw new Exception(__('Prix moyens illisibles pour le moment. Réessayez plus tard, ou choisissez « Mes propres prix ».', __FILE__) . ' ' . $e->getMessage());
        }
      }
      // Ses propres prix sont gardés, pour pouvoir y revenir
      $saved = json_decode((string) json_encode(config::byKey('fuel', self::PLUGIN, '')), true);
      $saved = is_string($saved) ? json_decode($saved, true) : $saved;
      config::save('fuel', json_encode(array('rate' => $rate, 'kind' => $_kind, 'prices' => isset($saved['prices']) ? $saved['prices'] : array())), self::PLUGIN);
      return;
    }
    $prices = array();
    foreach ($_prices as $line) {
      $from = isset($line['from']) ? (string) $line['from'] : '';
      $price = self::number(isset($line['price']) ? $line['price'] : '');
      if ($price === null || $price <= 0 || $price > 10) {
        throw new Exception(__('Prix du litre incorrect', __FILE__));
      }
      if ($from !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $from, $m) || !checkdate($m[2], $m[3], $m[1]))) {
        throw new Exception(__('Date de début incorrecte', __FILE__));
      }
      if (isset($prices[$from])) {
        throw new Exception(__('Deux prix ont la même date de début', __FILE__));
      }
      $prices[$from] = array('from' => $from, 'price' => $price);
    }
    if (count($prices) == 0) {
      throw new Exception(__('Indiquez au moins un prix du litre', __FILE__));
    }
    ksort($prices, SORT_STRING);
    $prices = array_values($prices);
    $prices[0]['from'] = '';
    config::save('fuel', json_encode(array('rate' => $rate, 'kind' => '', 'prices' => $prices)), self::PLUGIN);
  }

  /** Prix du litre pendant un mois : array(prix, mois du prix moyen utilisé ou vide). Un mois pas encore publié prend le dernier connu. */
  private static function litre($_fuel, $_month) {
    if ($_fuel['kind'] === '') {
      return array(self::fuelPrice($_fuel['prices'], $_month), '');
    }
    $used = key($_fuel['averages']);
    foreach (array_keys($_fuel['averages']) as $month) {
      if ($month <= $_month) {
        $used = $month;
      }
    }
    return array($_fuel['averages'][$used], $used);
  }

  /** Prix moyen du litre pendant un mois, même si le prix a changé en cours de mois. */
  private static function fuelPrice($_prices, $_month) {
    $start = strtotime($_month . '-01');
    $end = max($start + 1, min(strtotime('+1 month', $start), time())); // le mois en cours s'arrête à maintenant
    $total = 0;
    foreach ($_prices as $index => $price) {
      $from = $price['from'] === '' ? 0 : strtotime($price['from']);
      $to = isset($_prices[$index + 1]) ? strtotime($_prices[$index + 1]['from']) : $end;
      $total += $price['price'] * max(0, min($end, $to) - max($start, $from));
    }
    return $total / ($end - $start);
  }

  /* ---------------------- Température et santé de la batterie --------------------- */

  /** Une lecture de la voiture : température moyenne du jour, et dernière santé connue de la batterie. */
  private static function recordDay($_id, $_old, $_new, $_now) {
    if (isset($_old['updated_at'], $_new['updated_at']) && $_old['updated_at'] == $_new['updated_at']) {
      return; // la voiture n'a rien envoyé de nouveau
    }
    $temp = self::get($_new, 'outside_temp');
    $soh = self::get($_new, 'battery_soh');
    self::addDay($_id, date('Y-m-d', self::date(isset($_new['updated_at']) ? $_new['updated_at'] : null, $_now)),
      $temp === null ? array() : array($temp), $soh);
  }

  /** Complète un jour. Avec $_past, ce qui est déjà connu de ce jour n'est pas changé. */
  private static function addDay($_id, $_day, $_temps, $_soh, $_past = false) {
    $temps = array_filter($_temps, function ($_temp) {
      return $_temp > -50 && $_temp < 60;
    });
    $soh = ($_soh !== null && $_soh >= 1 && $_soh <= 110) ? $_soh : null;
    $row = self::one('SELECT * FROM `epeugeot_day` WHERE `eqLogic_id` = :id AND `day` = :day', array('id' => $_id, 'day' => $_day));
    $known = $row === null ? array('temp' => null, 'temp_count' => 0, 'soh' => null) : $row;
    if ($_past) {
      $temps = $known['temp'] === null ? $temps : array();
      $soh = $known['soh'] === null ? $soh : null;
    }
    if (count($temps) == 0 && ($soh === null || ($known['soh'] !== null && $known['soh'] == $soh))) {
      return;
    }
    $count = $known['temp_count'] + count($temps);
    self::insert('day', array('eqLogic_id' => $_id, 'day' => $_day,
      'temp' => $count > 0 ? round(($known['temp'] * $known['temp_count'] + array_sum($temps)) / $count, 3) : null,
      'temp_count' => $count, 'soh' => $soh === null ? $known['soh'] : $soh));
  }

  /** Reprend ce que Jeedom a déjà dans l'historique de ces deux commandes, si elles sont historisées. */
  public static function recoverDays($_eqLogic, $_now = null) {
    $now = $_now === null ? time() : $_now;
    foreach (array('outside_temp', 'battery_soh') as $name) {
      $cmd = $_eqLogic->getCmd('info', $name);
      if (!is_object($cmd)) {
        continue;
      }
      for ($ts = strtotime('-' . self::METER_MONTHS . ' months', $now); $ts < $now; $ts = $next) {
        $next = min($now, strtotime('+1 month', $ts));
        $days = array();
        foreach ($cmd->getHistory(date('Y-m-d H:i:s', $ts), date('Y-m-d H:i:s', $next)) as $history) {
          if (is_numeric($history->getValue())) {
            $days[substr($history->getDatetime(), 0, 10)][] = floatval($history->getValue());
          }
        }
        foreach ($days as $day => $values) {
          self::addDay($_eqLogic->getId(), $day, $name == 'outside_temp' ? $values : array(), $name == 'outside_temp' ? null : end($values), true);
        }
      }
    }
  }

  /** Santé de la batterie : dernière valeur de chaque mois, depuis la première connue. */
  public static function health($_id) {
    $months = array();
    foreach (self::query('SELECT `day`, `soh` FROM `epeugeot_day` WHERE `eqLogic_id` = :id AND `soh` IS NOT NULL ORDER BY `day`', array('id' => $_id)) as $row) {
      $months[substr($row['day'], 0, 7)] = floatval($row['soh']);
    }
    $result = array();
    foreach ($months as $month => $soh) {
      $result[] = array('month' => $month, 'soh' => $soh);
    }
    return $result;
  }

  /* ------------------------ Suivi des valeurs du véhicule ------------------------ */

  private static function get($_values, $_name) {
    return isset($_values[$_name]) && is_numeric($_values[$_name]) ? floatval($_values[$_name]) : null;
  }

  private static function date($_text, $_default, $_maxAge = 86400) {
    $date = is_string($_text) ? DateTime::createFromFormat('d/m/Y H:i', $_text) : false;
    $ts = $date ? $date->getTimestamp() : $_default;
    return ($ts > $_default || $ts < $_default - $_maxAge) ? $_default : $ts;
  }

  /**
   * Appelée à chaque lecture, avant l'enregistrement des valeurs.
   * $_old : valeurs connues jusque-là, $_new : valeurs reçues. Retourne les informations calculées.
   */
  public static function track($_eqLogic, $_old, $_new, $_now = null) {
    $now = $_now === null ? time() : $_now;
    $id = $_eqLogic->getId();
    $all = array_merge($_old, $_new);
    $result = array();
    $lat = self::get($all, 'latitude');
    $lon = self::get($all, 'longitude');
    if ($lat == 0 && $lon == 0) {
      $lat = $lon = null;
    }

    if ($lat !== null && $lon !== null && isset($_new['latitude'])) {
      self::addPoint($id, self::date(isset($_new['position_date']) ? $_new['position_date'] : null, $now), $lat, $lon);
      $distance = self::homeDistance($lat, $lon);
      if ($distance !== null) {
        $result['home_distance'] = round($distance, 1);
        $result['at_home'] = self::isHome($lat, $lon) ? 1 : 0;
      }
    }
    self::recordDay($id, $_old, $_new, $now);
    $changed = self::trackMileage($_eqLogic, $_old, $_new, $now);
    $changed = self::trackCharge($_eqLogic, $_old, $all, $_new, $lat, $lon, $now) || $changed;
    return $changed ? array_merge($result, self::totals($id)) : $result;
  }

  private static function addPoint($_id, $_ts, $_lat, $_lon) {
    if (config::byKey('recordPosition', self::PLUGIN, 1) != 1) {
      return;
    }
    $last = self::one('SELECT * FROM `epeugeot_point` WHERE `eqLogic_id` = :id ORDER BY `ts` DESC LIMIT 1', array('id' => $_id));
    if ($last !== null && ($last['ts'] >= $_ts || self::distance($last['lat'], $last['lon'], $_lat, $_lon) < 0.03)) {
      return;
    }
    self::insert('point', array('eqLogic_id' => $_id, 'ts' => $_ts, 'lat' => $_lat, 'lon' => $_lon));
  }

  /** Trajet déduit du kilométrage : il est remplacé par celui de Peugeot dès que celui-ci arrive. */
  private static function trackMileage($_eqLogic, $_old, $_new, $_now) {
    $before = self::get($_old, 'mileage');
    $after = self::get($_new, 'mileage');
    if ($before === null || $after === null || $before <= 0 || $after - $before < 0.1 || $after - $before > 1500) {
      return false;
    }
    $id = $_eqLogic->getId();
    $end = self::date(isset($_new['updated_at']) ? $_new['updated_at'] : null, $_now);
    $distance = $after - $before;
    $drop = self::get($_old, 'battery_level') - self::get($_new, 'battery_level');
    $capacity = $_eqLogic->batteryCapacity();
    $energy = ($capacity > 0 && isset($_old['battery_level'], $_new['battery_level']) && $drop >= 0) ? $drop * $capacity / 100 : null;
    $last = self::one('SELECT * FROM `epeugeot_trip` WHERE `eqLogic_id` = :id ORDER BY `end_ts` DESC LIMIT 1', array('id' => $id));
    if ($last !== null && $last['end_ts'] >= $end) {
      return false;
    }
    $start = self::date(isset($_old['updated_at']) ? $_old['updated_at'] : null, $_now, 90 * 86400);
    if ($last !== null && $last['ext_id'] !== null && $last['end_ts'] > $start) {
      return false; // déjà fourni par Peugeot
    }
    if ($last !== null && $last['ext_id'] === null && $end - $last['end_ts'] < 1200) {
      // Le trajet continue : batterie et autonomie à l'arrivée sont à relire
      self::change('trip', $last['id'], array('level_start' => null, 'level_end' => null, 'range_start' => null, 'range_end' => null,
        'end_ts' => $end, 'distance' => round($last['distance'] + $distance, 1),
        'energy' => ($energy === null && $last['energy'] === null) ? null : round(floatval($last['energy']) + floatval($energy), 2)));
      return true;
    }
    // Une lecture ancienne ne dit pas quand le départ a eu lieu : la durée est bornée par une vitesse plausible
    $start = max($start, $end - intval($distance / 20 * 3600) - 300);
    self::insert('trip', array('eqLogic_id' => $id, 'start_ts' => min($start, $end), 'end_ts' => $end,
      'distance' => round($distance, 1), 'energy' => $energy === null ? null : round($energy, 2)));
    return true;
  }

  private static function trackCharge($_eqLogic, $_old, $_all, $_new, $_lat, $_lon, $_now) {
    $id = $_eqLogic->getId();
    $level = self::get($_all, 'battery_level');
    $mileage = self::get($_all, 'mileage');
    $range = self::get($_all, 'autonomy');
    if (!isset($_all['charging']) || $level === null) {
      return false;
    }
    $last = self::one("SELECT * FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `level_start` IS NOT NULL ORDER BY `start_ts` DESC LIMIT 1", array('id' => $id));
    $same = $last !== null && ($mileage === null || $last['mileage'] === null || abs($mileage - $last['mileage']) < 0.5);

    if ($_all['charging'] == 1) {
      if ($last !== null && $last['end_ts'] === null && $same) {
        $values = array('level_end' => $level, 'range_end' => $range);
        if ($last['lat'] === null && $_lat !== null) {
          $values += array('lat' => $_lat, 'lon' => $_lon);
        }
        if (!empty($_all['charging_mode']) && $_all['charging_mode'] != 'Aucune') {
          $values['mode'] = substr($_all['charging_mode'], 0, 32);
        }
        self::change('charge', $last['id'], $values);
        return false;
      }
      if ($last !== null && $last['end_ts'] === null) {
        self::close($_eqLogic, $last, $last['level_end'], $_now);
      } elseif ($same && $_now - $last['end_ts'] < self::RESUME) {
        self::change('charge', $last['id'], array('end_ts' => null, 'level_end' => $level, 'range_end' => $range));
        return false;
      }
      self::insert('charge', array('eqLogic_id' => $id, 'start_ts' => $_now, 'level_start' => $level, 'level_end' => $level, 'range_start' => $range, 'range_end' => $range,
        'service' => self::defaultService($_lat, $_lon), 'lat' => $_lat, 'lon' => $_lon, 'mileage' => $mileage,
        'mode' => isset($_all['charging_mode']) && $_all['charging_mode'] != 'Aucune' ? substr($_all['charging_mode'], 0, 32) : null));
      return false;
    }

    // Véhicule resté sur place : autonomie en fin de charge, qui arrive souvent un peu après l'annonce de la fin
    if ($same && $range !== null && ($last['end_ts'] === null || $_now - $last['end_ts'] < self::RESUME) && $range > floatval($last['range_end'])) {
      self::change('charge', $last['id'], array('range_end' => $range));
    }
    if ($last !== null && $last['end_ts'] === null) {
      self::close($_eqLogic, $last, $same ? max($level, $last['level_end']) : $last['level_end'], $_now);
      return true;
    }
    // Le niveau final arrive souvent un peu après l'annonce de la fin
    if ($same && $_now - $last['end_ts'] < self::RESUME && $level > $last['level_end']) {
      self::close($_eqLogic, $last, $level, $last['end_ts']);
      return true;
    }
    // Charge faite pendant que Jeedom ne lisait pas le véhicule. Moins de 6 % peut venir de la récupération d'énergie
    $before = self::get($_old, 'battery_level');
    if ($before !== null && isset($_new['battery_level']) && $level - $before >= 6 && ($last === null || $level > $last['level_end'] || !$same)) {
      $start = self::date(isset($_old['updated_at']) ? $_old['updated_at'] : null, $_now, 30 * 86400);
      self::insert('charge', array('eqLogic_id' => $id, 'start_ts' => $start, 'level_start' => $before, 'level_end' => $level,
        'range_start' => self::get($_old, 'autonomy'), 'range_end' => $range,
        'service' => self::defaultService($_lat, $_lon), 'lat' => $_lat, 'lon' => $_lon, 'mileage' => $mileage));
      $missed = self::one('SELECT * FROM `epeugeot_charge` WHERE `eqLogic_id` = :id ORDER BY `id` DESC LIMIT 1', array('id' => $id));
      self::close($_eqLogic, $missed, $level, $_now);
      return true;
    }
    return false;
  }

  /** Domicile, service habituel, ou rien si le lieu est inconnu : il se choisit alors dans le panneau. */
  private static function defaultService($_lat, $_lon) {
    $home = self::isHome($_lat, $_lon);
    return $home === null ? null : ($home ? 'home' : config::byKey('publicService', self::PLUGIN, 'electromob'));
  }

  private static function close($_eqLogic, $_charge, $_level, $_end) {
    $gain = floatval($_level) - floatval($_charge['level_start']);
    if ($gain <= 0 && $_charge['ext_id'] === null && $_end - $_charge['start_ts'] < 600) {
      // Simple branchement, sans énergie prise
      self::query('DELETE FROM `epeugeot_charge` WHERE `id` = :id', array('id' => $_charge['id']));
      return;
    }
    $capacity = $_eqLogic->batteryCapacity();
    self::change('charge', $_charge['id'], array('end_ts' => $_end, 'level_end' => $_level,
      'energy' => $capacity > 0 ? round(max(0, $gain) * $capacity / 100, 2) : null));
    self::measure($_eqLogic, $_charge['id'], true);
    self::reprice($_charge['id']);
  }

  /* ---------------------------- Compteur de la maison --------------------------- */

  /**
   * Ajoute une lecture au total. $_last : lecture précédente (ts, kwh, raw), $_raw : kWh du compteur, ou kW si $_power.
   * Un compteur remis à zéro (par exemple chaque jour) ou remplacé ne fausse pas le total.
   */
  private static function advance($_last, $_ts, $_raw, $_power) {
    $hours = ($_ts - $_last['ts']) / 3600;
    if ($_power) {
      $gain = max(0, $_last['raw']) * $hours;
    } else {
      $gain = $_raw - $_last['raw'];
      if ($gain < 0) {
        if ($_raw > $_last['raw'] * .5) {
          return array('ts' => $_ts, 'kwh' => $_last['kwh'], 'raw' => $_last['raw']); // léger recul : arrondi ou moyenne
        }
        $gain = $_raw;
      }
      if ($gain > 50 * $hours + 2) {
        $gain = 0; // impossible pour une prise : lecture erronée ou compteur changé
      }
    }
    return array('ts' => $_ts, 'kwh' => $_last['kwh'] + $gain, 'raw' => $_raw);
  }

  /** Relève le compteur choisi pour ce véhicule. Appelée chaque minute. */
  public static function sampleMeter($_eqLogic, $_now = null) {
    $now = $_now === null ? time() : $_now;
    $meter = $_eqLogic->meter();
    if ($meter === null || $meter['value'] === null) {
      return;
    }
    $id = $_eqLogic->getId();
    $last = self::one('SELECT * FROM `epeugeot_meter` WHERE `eqLogic_id` = :id ORDER BY `ts` DESC LIMIT 1', array('id' => $id));
    if ($last !== null && $last['ts'] >= $now) {
      return;
    }
    if ($last === null || $last['source'] != $meter['source']) {
      $row = array('ts' => $now, 'kwh' => $last === null ? 0 : $last['kwh'], 'raw' => $meter['value']);
    } else {
      $row = self::advance($last, $now, $meter['value'], $meter['power']);
    }
    self::insert('meter', array('eqLogic_id' => $id, 'source' => $meter['source']) + $row);

    // Le compteur envoie souvent sa dernière valeur un peu après la fin
    $changed = false;
    foreach (self::query('SELECT `id` FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `level_start` IS NOT NULL AND `end_ts` > :ts', array('id' => $id, 'ts' => $now - 1200)) as $charge) {
      if (self::measure($_eqLogic, $charge['id'])) {
        self::reprice($charge['id']);
        $changed = true;
      }
    }
    if ($changed) {
      $_eqLogic->storeValues(self::totals($id));
    }
  }

  private static function meterAt($_id, $_ts) {
    $row = self::one('SELECT `kwh` FROM `epeugeot_meter` WHERE `eqLogic_id` = :id AND `ts` <= :ts ORDER BY `ts` DESC LIMIT 1', array('id' => $_id, 'ts' => $_ts));
    return $row === null ? null : floatval($row['kwh']);
  }

  /** Écarte un compteur muet, partagé avec d'autres appareils, ou qui a servi à un autre véhicule. */
  private static function plausible($_kwh, $_energy) {
    return $_kwh > 0 && ($_energy === null || ($_kwh >= $_energy * .7 - 1 && $_kwh <= $_energy * 2 + 3));
  }

  /** Énergie comptée pendant une recharge terminée. Retourne true si la valeur a changé. */
  private static function measure($_eqLogic, $_chargeId, $_warn = false) {
    $id = $_eqLogic->getId();
    $charge = self::one('SELECT * FROM `epeugeot_charge` WHERE `id` = :id', array('id' => $_chargeId));
    if ($charge === null || trim((string) $_eqLogic->getConfiguration('meterCmd')) === '') {
      return false;
    }
    // Le véhicule annonce le début avec retard : on remonte tant que le compteur tournait, sans empiéter sur la recharge d'avant
    $before = self::one('SELECT MAX(`end_ts`) AS `ts` FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `end_ts` <= :ts AND `id` <> :charge',
      array('id' => $id, 'ts' => $charge['start_ts'], 'charge' => $_chargeId));
    $floor = $before === null ? 0 : intval($before['ts']) + 900;
    $start = intval($charge['start_ts']);
    $from = self::meterAt($id, $start);
    for ($step = 0; $step < 4 && $from !== null && $start - 900 >= $floor; $step++) {
      $earlier = self::meterAt($id, $start - 900);
      if ($earlier === null || $from - $earlier < .05) {
        break;
      }
      $start -= 900;
      $from = $earlier;
    }
    $kwh = $from === null ? null : self::meterAt($id, $charge['end_ts'] + 900) - $from;
    if ($kwh !== null && !self::plausible($kwh, $charge['energy'])) {
      $kwh = null;
    }
    // Recharge déjà retrouvée dans l'historique du compteur : les deux n'en font qu'une
    $found = self::query("SELECT * FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `service_kind` = 'meter' AND `start_ts` >= :start AND `end_ts` <= :end",
      array('id' => $id, 'start' => $charge['start_ts'] - self::MARGIN, 'end' => $charge['end_ts'] + self::MARGIN));
    if (count($found) > 0) {
      $kwh = $kwh === null ? array_sum(array_column($found, 'metered')) : $kwh;
      foreach ($found as $row) {
        self::query('DELETE FROM `epeugeot_charge` WHERE `id` = :id', array('id' => $row['id']));
      }
    }
    if ($kwh === null) {
      if ($_warn && $charge['service'] == 'home') {
        log::add(self::PLUGIN, 'warning', __('Compteur de la prise : mesure absente ou incohérente avec la batterie, énergie estimée pour cette recharge', __FILE__));
      }
      return false; // une mesure déjà obtenue est gardée
    }
    $kwh = round($kwh, 2);
    if ($charge['metered'] !== null && abs($charge['metered'] - $kwh) < .005) {
      return false;
    }
    self::change('charge', $_chargeId, array('metered' => $kwh));
    return true;
  }

  /** Recharges visibles dans l'historique Jeedom du compteur : start, end, kwh. */
  public static function meterSessions($_eqLogic, $_now, $_from = null) {
    $meter = $_eqLogic->meter();
    if ($meter === null) {
      throw new Exception(__('Choisissez le compteur, puis sauvegardez', __FILE__));
    }
    $sessions = $ignored = array();
    $session = $last = $previous = $since = null;
    $finish = function () use (&$session, &$sessions, &$ignored) {
      if ($session !== null) {
        $session['kwh'] = round($session['kwh'], 2);
        if ($session['kwh'] < self::METER_MIN) {
          $ignored[] = array('why' => 'small') + $session;
        } elseif ($session['kwh'] > 150 || $session['end'] - $session['start'] > 48 * 3600) {
          $ignored[] = array('why' => 'long') + $session;
        } else {
          $sessions[] = $session;
        }
      }
      $session = null;
    };
    // Jeedom lisse son historique à une valeur par heure, ce qui efface une charge courte : le relevé du plugin,
    // fait chaque minute, est préféré dès qu'il existe
    $own = self::one('SELECT MIN(`ts`) AS `ts` FROM `epeugeot_meter` WHERE `eqLogic_id` = :id AND `source` = :source', array('id' => $_eqLogic->getId(), 'source' => $meter['source']));
    $own = ($own === null || $own['ts'] === null) ? PHP_INT_MAX : intval($own['ts']);
    $same = null;
    for ($ts = $_from === null ? strtotime('-' . self::METER_MONTHS . ' months', $_now) : $_from; $ts < $_now; $ts = $next) {
      $next = min($_now, strtotime('+1 month', $ts)); // mois par mois : un historique peut être très long
      $points = array();
      foreach ($ts < $own ? $meter['cmd']->getHistory(date('Y-m-d H:i:s', $ts), date('Y-m-d H:i:s', $next)) : array() as $history) {
        if (is_numeric($history->getValue()) && strtotime($history->getDatetime()) < $own) {
          $points[strtotime($history->getDatetime())] = $history->getValue() * $meter['factor'];
        }
      }
      if ($next >= $own) {
        foreach (self::query('SELECT `ts`, `raw` FROM `epeugeot_meter` WHERE `eqLogic_id` = :id AND `source` = :source AND `ts` >= :start AND `ts` <= :end ORDER BY `ts`',
          array('id' => $_eqLogic->getId(), 'source' => $meter['source'], 'start' => $ts, 'end' => $next)) as $row) {
          // Seuls les changements comptent : la durée entre deux donne la puissance réelle
          if ($same === null || abs($row['raw'] - $same) > .00001) {
            $points[intval($row['ts'])] = $same = floatval($row['raw']);
          }
        }
      }
      ksort($points);
      foreach ($points as $at => $raw) {
        if ($last === null) {
          $since = $at;
          $last = array('ts' => $at, 'kwh' => 0, 'raw' => $raw);
          continue;
        }
        if ($at <= $last['ts']) {
          continue;
        }
        $row = self::advance($last, $at, $raw, $meter['power']);
        $gain = $row['kwh'] - $last['kwh'];
        $length = $at - $last['ts'];
        // Une charge prend au moins 1,4 kW. Jeedom réduit l'historique ancien à une valeur par heure : une puissance
        // tenue longtemps reste une mesure, mais un index relevé moins souvent ne dit pas quand la voiture a chargé
        if ($gain / $length * 3600 >= .8 && ($meter['power'] || $length <= 3 * 3600)) {
          if ($session !== null && $last['ts'] - $session['end'] > 3600) {
            $finish();
          }
          if ($session === null) {
            if (count($ignored) > 0 && end($ignored)['end'] == $last['ts'] && end($ignored)['why'] == 'slow') {
              array_pop($ignored); // c'était le début de cette charge
            }
            // Début de la charge, compris dans l'intervalle d'avant
            $near = $previous !== null && $previous['gain'] > .05 && $previous['gain'] <= 1;
            $session = array('start' => $near && $previous['length'] <= 3700 ? $previous['ts'] : $last['ts'], 'end' => $at, 'kwh' => $near ? $previous['gain'] : 0);
          } else {
            $session['kwh'] += $session['pause'];
          }
          $session['kwh'] += $gain;
          $session['end'] = $at;
          $session['pause'] = 0;
        } elseif ($session !== null) {
          if ($session['pause'] == 0 && $session['end'] == $last['ts'] && $length <= 3700) {
            $session['kwh'] += $gain; // fin de la charge, comprise dans cet intervalle
          } else {
            $session['pause'] += $gain;
          }
        } elseif ($gain >= .3) {
          $ignored[] = array('why' => 'slow', 'start' => $last['ts'], 'end' => $at, 'kwh' => round($gain, 2));
        }
        $previous = array('ts' => $last['ts'], 'gain' => $gain, 'length' => $length);
        $last = $row;
      }
    }
    // Une charge peut-être encore en cours est laissée au suivi normal
    if ($session !== null && $session['end'] < $_now - self::MARGIN) {
      $finish();
    } elseif ($session !== null) {
      $ignored[] = array('why' => 'recent', 'kwh' => round($session['kwh'], 2)) + $session;
    }
    return array('since' => $since, 'ignored' => $ignored, 'sessions' => array_map(function ($_session) {
      unset($_session['pause']);
      return $_session;
    }, $sessions));
  }

  /**
   * Compare l'historique du compteur aux recharges connues. Celles qui manquent sont ajoutées, celles de la maison
   * sans mesure sont complétées. $_save = false : ne change rien, pour montrer le résultat avant.
   */
  public static function importMeter($_eqLogic, $_save, $_now = null, $_from = null) {
    $id = $_eqLogic->getId();
    $found = self::meterSessions($_eqLogic, $_now === null ? time() : $_now, $_from);
    $result = array('since' => $found['since'], 'known' => 0, 'measured' => 0, 'added' => array(), 'seen' => array());
    $tariffs = self::tariffs();
    // Recharges retirées de la liste comprises : elles ne doivent pas revenir
    $charges = array();
    foreach (self::query('SELECT * FROM `epeugeot_charge` WHERE `eqLogic_id` = :id', array('id' => $id)) as $charge) {
      $charges[$charge['id']] = $charge;
    }
    $sums = array();
    foreach ($found['sessions'] as $session) {
      $best = $score = null;
      foreach ($charges as $charge) {
        $overlap = min($session['end'], $charge['end_ts'] === null ? PHP_INT_MAX : $charge['end_ts']) - max($session['start'], $charge['start_ts']);
        if ($overlap > -self::MARGIN && ($best === null || $overlap > $score)) {
          $best = $charge['id'];
          $score = $overlap;
        }
      }
      if ($best === null) {
        $result['added'][] = $session;
        $result['seen'][] = $session + array('state' => 'new');
      } else {
        $result['known']++;
        $charge = $charges[$best];
        $result['seen'][] = $session + array('state' => $charge['hidden'] == 1 ? 'hidden' : 'known', 'charge' => intval($charge['start_ts']),
          'service' => isset($tariffs[$charge['service']]) ? $tariffs[$charge['service']]['name'] : '');
        $sums[$best] = (isset($sums[$best]) ? $sums[$best] : 0) + $session['kwh'];
      }
    }
    foreach ($found['ignored'] as $session) {
      $result['seen'][] = array('start' => $session['start'], 'end' => $session['end'], 'kwh' => $session['kwh'], 'state' => $session['why']);
    }
    usort($result['seen'], function ($_a, $_b) {
      return $_b['start'] - $_a['start'];
    });
    $result['seen'] = array_slice($result['seen'], 0, 60);
    foreach ($sums as $chargeId => $kwh) {
      $charge = $charges[$chargeId];
      if ($charge['service'] == 'home' && $charge['billed'] === null && $charge['metered'] === null && $charge['end_ts'] !== null && self::plausible($kwh, $charge['energy'])) {
        $result['measured']++;
        if ($_save) {
          self::change('charge', $chargeId, array('metered' => round($kwh, 2)));
          self::reprice($chargeId);
        }
      }
    }
    if ($_save && count($result['added']) > 0) {
      foreach ($result['added'] as $session) {
        self::insert('charge', array('eqLogic_id' => $id, 'start_ts' => $session['start'], 'end_ts' => $session['end'], 'service' => 'home',
          'service_kind' => 'meter', 'metered' => $session['kwh']));
      }
      // Depuis cette date, les recharges à la maison sont mesurées : plus besoin de les déduire des trajets
      if ($_from === null) {
        config::save('meterSince' . $id, $found['since'], self::PLUGIN);
      }
      self::reprice(null, true);
      self::recoverRanges($_eqLogic);
    }
    return $result;
  }

  /* -------------------------------- Importations ------------------------------- */

  /** Trajets fournis par Peugeot. */
  public static function importTrips($_eqLogic, $_trips) {
    $id = $_eqLogic->getId();
    foreach ($_trips as $trip) {
      $values = array('start_ts' => intval($trip['start']), 'end_ts' => intval($trip['end']));
      foreach (array('distance', 'energy', 'max_speed', 'from_lat', 'from_lon', 'to_lat', 'to_lon') as $key) {
        $values[$key] = isset($trip[$key]) ? floatval($trip[$key]) : null;
      }
      if (config::byKey('recordPosition', self::PLUGIN, 1) != 1) {
        $values['from_lat'] = $values['from_lon'] = $values['to_lat'] = $values['to_lon'] = null;
      }
      // L'identifiant de Peugeot est très long et sa stabilité inconnue : l'heure de départ suffit à reconnaître un trajet
      $known = self::one("SELECT `id` FROM `epeugeot_trip` WHERE `eqLogic_id` = :id AND `ext_id` IS NOT NULL AND `ext_id` NOT LIKE 'file:%' AND `start_ts` = :start", array('id' => $id, 'start' => $values['start_ts']));
      if ($known !== null) {
        self::change('trip', $known['id'], $values);
        continue;
      }
      self::query('DELETE FROM `epeugeot_trip` WHERE `eqLogic_id` = :id AND `ext_id` IS NULL AND `start_ts` < :end AND `end_ts` > :start',
        array('id' => $id, 'start' => $values['start_ts'] - 300, 'end' => $values['end_ts'] + 300));
      // Ceux d'un fichier sont souvent à la minute près : le trajet voisin doit rester
      foreach (self::query("SELECT `id`, `start_ts`, `end_ts` FROM `epeugeot_trip` WHERE `eqLogic_id` = :id AND `ext_id` LIKE 'file:%' AND `start_ts` <= :end AND `end_ts` >= :start",
        array('id' => $id, 'start' => $values['start_ts'] - 60, 'end' => $values['end_ts'])) as $row) {
        if (self::sameTrip($row, $values['start_ts'], $values['end_ts'])) {
          self::query('DELETE FROM `epeugeot_trip` WHERE `id` = :id', array('id' => $row['id']));
        }
      }
      self::insert('trip', array('eqLogic_id' => $id, 'ext_id' => 'start:' . $values['start_ts']) + $values);
    }
    return self::totals($id);
  }

  /** Début du dernier trajet de Peugeot connu, pour ne demander que les suivants. */
  public static function lastTrip($_id) {
    $row = self::one("SELECT MAX(`start_ts`) AS `ts` FROM `epeugeot_trip` WHERE `eqLogic_id` = :id AND `ext_id` IS NOT NULL AND `ext_id` NOT LIKE 'file:%'", array('id' => $_id));
    return ($row === null || $row['ts'] === null) ? null : intval($row['ts']);
  }

  /**
   * Recharges facturées par un service (evc-net ou fichier). Chacune complète la charge vue par le véhicule
   * au même moment ; sans correspondance, elle est ajoutée.
   * Éléments : id, start, end, kwh, cost (ou null), place, home.
   */
  public static function importCharges($_eqLogic, $_rows, $_service) {
    $id = $_eqLogic->getId();
    $result = array('added' => 0, 'matched' => 0, 'known' => 0);
    foreach ($_rows as $row) {
      $start = intval($row['start']);
      $end = max($start, intval($row['end']));
      $values = array('billed' => $row['kwh'], 'place' => $row['place'] === null ? null : self::cut($row['place']));
      $known = self::one('SELECT * FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `ext_id` = :ext', array('id' => $id, 'ext' => $row['id']));
      $target = $known === null ? self::match($start, $end, $row['kwh'], self::query('SELECT * FROM `epeugeot_charge` WHERE `eqLogic_id` = :id
        AND `ext_id` IS NULL AND `hidden` = 0 AND `start_ts` <= :end AND (`end_ts` IS NULL OR `end_ts` >= :start)',
        array('id' => $id, 'start' => $start - self::MARGIN, 'end' => $end + 86400))) : $known;
      // Facturée par le service : elle n'a pas été faite à la maison, sauf borne du service au domicile ou choix à la main
      $manual = $target !== null && $target['service_kind'] == 'manual';
      $isHome = $manual ? $target['service'] == 'home' : !empty($row['home']);
      if ($known === null) {
        $values['ext_id'] = $row['id'];
        if ($target !== null && $target['end_ts'] !== null && $end > $start && $target['end_ts'] - $target['start_ts'] > $end - $start + 2 * self::MARGIN) {
          // Recharge vue après coup par le véhicule : les horaires du service sont plus précis
          $values += array('start_ts' => $start, 'end_ts' => $end);
        }
      }
      if (!$manual) {
        $values['service'] = $isHome ? 'home' : $_service;
      }
      // À domicile, le prix est celui de l'électricité du foyer, pas celui de la borne
      if (!$isHome && $row['cost'] !== null && ($target === null || $target['cost_kind'] != 'manual')) {
        $values += array('cost' => $row['cost'], 'cost_kind' => 'real');
      }
      if ($target === null) {
        self::insert('charge', array('eqLogic_id' => $id, 'start_ts' => $start, 'end_ts' => $end) + $values);
        $target = self::one('SELECT `id` FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `ext_id` = :ext', array('id' => $id, 'ext' => $row['id']));
        $result['added']++;
      } else {
        self::change('charge', $target['id'], $values);
        $result[$known === null ? 'matched' : 'known']++;
      }
      $same = $known !== null && $known['cost'] !== null && abs($known['billed'] - $row['kwh']) < .001 && (!isset($values['service']) || $values['service'] == $known['service']);
      if (!$same) {
        self::reprice($target['id']);
      }
    }
    return $result;
  }

  /* --------------------------- Fichier de trajets ou de recharges --------------------------- */

  private static function sameTrip($_row, $_start, $_end) {
    $overlap = min($_row['end_ts'], $_end) - max($_row['start_ts'], $_start);
    return intval($_row['start_ts'] / 60) == intval($_start / 60) || $overlap >= max(60, min($_row['end_ts'] - $_row['start_ts'], $_end - $_start)) / 2;
  }

  /** Date avant laquelle la durée de conservation choisie efface tout. */
  private static function keptSince() {
    $months = intval(config::byKey('historyMonths', self::PLUGIN, 0));
    return $months > 0 ? strtotime('-' . $months . ' months') : 0;
  }

  /**
   * Complète l'historique avec un fichier lu par epeugeotImport. Ce qui est déjà connu n'est jamais changé.
   * Sans $_save, dit seulement ce qui serait ajouté.
   */
  public static function importFile($_eqLogic, $_file, $_save) {
    $result = array('kind' => $_file['kind'], 'unread' => $_file['unread'], 'rows' => count($_file['rows']), 'added' => 0, 'known' => 0, 'old' => 0, 'total' => 0, 'from' => null, 'to' => null, 'gaps' => array());
    if ($result['rows'] == 0) {
      throw new Exception(__('Aucune ligne lisible dans ce fichier', __FILE__));
    }
    $result['from'] = min(array_column($_file['rows'], 'start'));
    $result['to'] = max(array_column($_file['rows'], 'end'));
    $limit = self::keptSince();
    $rows = array();
    foreach ($_file['rows'] as $row) {
      if ($row['end'] < $limit) {
        $result['old']++;
      } else {
        $rows[] = $row;
      }
    }
    if ($_file['kind'] == 'bills') {
      $result['total'] = round(array_sum(array_column($rows, 'kwh')), 1);
      return $result;
    }
    $result['readings'] = self::addReadings($_eqLogic->getId(), $rows, $_save);
    if ($_file['kind'] == 'trips') {
      $result = self::completeTrips($_eqLogic, $rows, $_save, $result);
      $result['gaps'] = self::gaps($_eqLogic->getId(), $_file['rows']);
    } else {
      $result = self::completeCharges($_eqLogic, $rows, $_save, $result);
    }
    return $result;
  }

  private static function completeTrips($_eqLogic, $_rows, $_save, $_result) {
    $id = $_eqLogic->getId();
    $places = config::byKey('recordPosition', self::PLUGIN, 1) == 1;
    // Trajets connus, rangés par jour pour comparer vite de longs fichiers
    $days = array();
    $keep = function ($_trip) use (&$days) {
      for ($day = intval($_trip['start_ts'] / 86400); $day <= intval($_trip['end_ts'] / 86400); $day++) {
        $days[$day][] = $_trip;
      }
    };
    foreach (self::query('SELECT `start_ts`, `end_ts`, `ext_id` FROM `epeugeot_trip` WHERE `eqLogic_id` = :id', array('id' => $id)) as $trip) {
      $keep($trip);
    }
    $new = array();
    foreach ($_rows as $row) {
      $known = false;
      for ($day = intval($row['earliest'] / 86400); $day <= intval($row['end'] / 86400) && !$known; $day++) {
        foreach (isset($days[$day]) ? $days[$day] : array() as $trip) {
          // Un trajet déduit du kilométrage peut en regrouper plusieurs
          if (self::sameTrip($trip, $row['earliest'], $row['end']) || ($trip['ext_id'] === null && $trip['start_ts'] < $row['end'] && $trip['end_ts'] > $row['start'])) {
            $known = true;
            break;
          }
        }
      }
      if ($known) {
        $_result['known']++;
        continue;
      }
      $values = array('eqLogic_id' => $id, 'ext_id' => 'file:' . $row['start'], 'start_ts' => $row['start'], 'end_ts' => $row['end'], 'distance' => $row['distance'], 'energy' => $row['energy']);
      foreach (array('from_lat', 'from_lon', 'to_lat', 'to_lon', 'from_place', 'to_place') as $key) {
        $values[$key] = !$places || $row[$key] === null ? null : (substr($key, -5) == 'place' ? self::cut($row[$key]) : $row[$key]);
      }
      $keep($values);
      $new[] = $values;
      $_result['added']++;
      $_result['total'] += $row['distance'];
    }
    // Par paquets : une requête par trajet serait très lente sur une petite machine
    foreach ($_save ? array_chunk($new, 50) : array() as $chunk) {
      $names = array_keys($chunk[0]);
      $params = $groups = array();
      foreach ($chunk as $index => $values) {
        $keys = array();
        foreach ($names as $name) {
          $keys[] = ':' . $name . '_' . $index;
          $params[$name . '_' . $index] = $values[$name];
        }
        $groups[] = '(' . implode(', ', $keys) . ')';
      }
      self::query('REPLACE INTO `epeugeot_trip` (`' . implode('`, `', $names) . '`) VALUES ' . implode(', ', $groups), $params);
    }
    $_result['total'] = round($_result['total'], 1);
    return $_result;
  }

  /** Recharges vues par la voiture (niveaux de batterie) : traitées comme celles que le plugin voit lui-même. */
  private static function completeCharges($_eqLogic, $_rows, $_save, $_result) {
    $id = $_eqLogic->getId();
    $capacity = $_eqLogic->batteryCapacity();
    $places = config::byKey('recordPosition', self::PLUGIN, 1) == 1;
    $last = 0;
    foreach ($_rows as $row) {
      $known = self::one('SELECT `id` FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND (`level_start` IS NOT NULL OR `hidden` = 1 OR `service_kind` = :kind) AND `start_ts` < :end AND (`end_ts` IS NULL OR `end_ts` > :start) LIMIT 1',
        array('id' => $id, 'kind' => 'meter', 'start' => $row['start'] - self::MARGIN, 'end' => $row['end'] + self::MARGIN));
      if ($known !== null || $row['start'] < $last) {
        $_result['known']++;
        continue;
      }
      $last = $row['end'];
      // Même calcul que pour les autres recharges, si la capacité est connue
      $energy = $capacity > 0 ? round(($row['level_end'] - $row['level_start']) * $capacity / 100, 2) : $row['energy'];
      $_result['added']++;
      $_result['total'] += floatval($energy);
      if (!$_save) {
        continue;
      }
      self::insert('charge', array('eqLogic_id' => $id, 'start_ts' => $row['start'], 'end_ts' => $row['end'], 'level_start' => $row['level_start'], 'level_end' => $row['level_end'],
        'energy' => $energy, 'lat' => $places ? $row['from_lat'] : null, 'lon' => $places ? $row['from_lon'] : null, 'mileage' => $row['odometer'],
        'place' => !$places || $row['from_place'] === null ? null : self::cut($row['from_place']),
        'service' => self::defaultService($row['from_lat'], $row['from_lon']), 'cost' => $row['cost'], 'cost_kind' => $row['cost'] === null ? null : 'real', 'imported' => 1));
    }
    if ($_save) {
      self::reprice(null, true);
    }
    $_result['total'] = round($_result['total'], 1);
    return $_result;
  }

  /** Périodes où le compteur kilométrique avance plus que les trajets du fichier et de l'historique. */
  private static function gaps($_id, $_rows) {
    $gaps = array();
    $last = null;
    foreach ($_rows as $row) {
      if ($row['odometer'] === null) {
        continue;
      }
      if ($last !== null) {
        $missing = $row['odometer'] - $last['odometer'] - $row['distance'];
        if ($missing >= 50) {
          $other = self::one('SELECT SUM(`distance`) AS `km` FROM `epeugeot_trip` WHERE `eqLogic_id` = :id AND `start_ts` > :from AND `start_ts` < :to', array('id' => $_id, 'from' => $last['start'] + 59, 'to' => $row['start']));
          $missing -= floatval($other['km']);
          if ($missing >= 50) {
            $gaps[] = array('from' => $last['end'], 'to' => $row['start'], 'km' => round($missing));
          }
        }
      }
      $last = $row;
    }
    return $gaps;
  }

  /** Garde le compteur kilométrique donné par un fichier. Retourne le nombre de valeurs nouvelles. */
  private static function addReadings($_id, $_rows, $_save) {
    $known = array_flip(array_column(self::query('SELECT `ts` FROM `epeugeot_odometer` WHERE `eqLogic_id` = :id', array('id' => $_id)), 'ts'));
    $new = array();
    foreach ($_rows as $row) {
      if ($row['odometer'] > 0 && !isset($known[$row['end']])) {
        $new[$row['end']] = $row['odometer'];
      }
    }
    foreach ($_save ? array_chunk($new, 100, true) : array() as $chunk) {
      $groups = array();
      $params = array('id' => $_id);
      foreach ($chunk as $ts => $km) {
        $index = count($groups);
        $groups[] = '(:id, :ts' . $index . ', :km' . $index . ')';
        $params += array('ts' . $index => $ts, 'km' . $index => $km);
      }
      self::query('REPLACE INTO `epeugeot_odometer` (`eqLogic_id`, `ts`, `km`) VALUES ' . implode(', ', $groups), $params);
    }
    return count($new);
  }

  /**
   * Kilomètres estimés par jour : ceux que le compteur montre en plus des trajets connus. Calculés à chaque fois, ils
   * disparaissent quand les vrais trajets arrivent. Seulement après l'import d'un fichier qui donne le compteur.
   */
  public static function missingDistance($_id, $_now = null) {
    return self::compareOdometer($_id, $_now)['days'];
  }

  /** Compteur actuel, et kilomètres déjà au compteur avant les premières données (null si aucun fichier ne le dit). */
  public static function odometer($_id) {
    $result = self::compareOdometer($_id, null);
    return array('km' => $result['km'], 'before' => $result['before']);
  }

  private static function compareOdometer($_id, $_now) {
    $now = $_now === null ? time() : $_now;
    $points = array();
    foreach (self::query('SELECT `ts`, `km` FROM `epeugeot_odometer` WHERE `eqLogic_id` = :id', array('id' => $_id)) as $row) {
      $points[intval($row['ts'])] = floatval($row['km']);
    }
    $eqLogic = eqLogic::byId($_id);
    $cmd = is_object($eqLogic) ? $eqLogic->getCmd('info', 'mileage') : null;
    $current = is_object($cmd) && is_numeric($cmd->execCmd()) && $cmd->execCmd() > 0 ? floatval($cmd->execCmd()) : null;
    if (count($points) == 0) {
      return array('days' => array(), 'km' => $current, 'before' => null);
    }
    $first = min(array_keys($points));
    foreach (self::query('SELECT `end_ts`, `mileage` FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `mileage` > 0 AND `end_ts` > :first', array('id' => $_id, 'first' => $first)) as $row) {
      $points += array(intval($row['end_ts']) => floatval($row['mileage']));
    }
    if ($current !== null) {
      $points[$now] = $current;
    }
    ksort($points);

    // Écart entre le compteur et les trajets connus, à chaque relevé. Une minute de marge : les fichiers n'ont pas les secondes
    $trips = self::query('SELECT `start_ts`, `end_ts`, `distance` FROM `epeugeot_trip` WHERE `eqLogic_id` = :id ORDER BY `end_ts`', array('id' => $_id));
    $driven = array();
    foreach ($trips as $trip) {
      for ($ts = $trip['start_ts']; $ts < $trip['end_ts'] + 86400; $ts += 86400) {
        $driven[date('Y-m-d', min($ts, $trip['end_ts']))] = true;
      }
    }
    $steps = array();
    $index = 0;
    $known = $last = 0;
    foreach ($points as $ts => $km) {
      if ($km < $last) {
        continue; // relevé incohérent
      }
      for (; $index < count($trips) && $trips[$index]['end_ts'] <= $ts + 59; $index++) {
        $known += $trips[$index]['distance'];
      }
      $last = $km;
      $steps[] = array('ts' => $ts, 'gap' => $km - $known);
    }
    $before = 0;
    if ($steps[0]['gap'] >= 0 && $steps[0]['gap'] < self::NEW_CAR) {
      // Voiture presque neuve : ses tout premiers kilomètres sont comptés avec le premier trajet
      array_unshift($steps, array('ts' => count($trips) > 0 ? min($first, $trips[0]['start_ts']) : $first, 'gap' => 0));
    } else {
      $before = $steps[0]['gap'];
    }
    // Ce qu'il faut ajouter aux trajets et aux mois saisis pour retrouver le compteur
    $total = end($steps)['gap'] - $before;
    // Un écart rattrapé ensuite n'est qu'un décalage d'horaire ou un arrondi
    for ($i = count($steps) - 2; $i >= 0; $i--) {
      $steps[$i]['gap'] = max($before, min($steps[$i]['gap'], $steps[$i + 1]['gap']));
    }

    $entered = self::enteredDistance($_id);
    $days = array();
    for ($i = 1; $i < count($steps); $i++) {
      $missing = $steps[$i]['gap'] - $steps[$i - 1]['gap'];
      if ($missing <= 0) {
        continue;
      }
      $all = $empty = $run = array();
      for ($ts = strtotime(date('Y-m-d 12:00:00', $steps[$i - 1]['ts'])); date('Y-m-d', $ts) <= date('Y-m-d', $steps[$i]['ts']); $ts = strtotime('+1 day', $ts)) {
        $day = date('Y-m-d', $ts);
        $month = substr($day, 0, 7);
        $all[] = $day;
        if (isset($entered[$month])) {
          $missing -= max(0, $entered[$month]) / date('t', $ts); // déjà compté dans la distance saisie à la main
        }
        if (isset($driven[$day])) {
          $run = array();
        } else {
          $run[] = $day;
          // Au moins une semaine sans trajet connu : c'est là qu'il en manque
          $empty = count($run) == 7 ? array_merge($empty, $run) : (count($run) > 7 ? array_merge($empty, array($day)) : $empty);
        }
      }
      $free = array_filter(count($empty) > 0 ? $empty : $all, function ($_day) use ($entered) {
        return !isset($entered[substr($_day, 0, 7)]);
      });
      foreach ($missing > 0 ? $free : array() as $day) {
        $days[$day] = (isset($days[$day]) ? $days[$day] : 0) + $missing / count($free);
      }
    }
    // Le reste (arrondis, mois saisis à la main) est réparti sur les jours estimés
    $sum = array_sum($days);
    $start = date('Y-m', $steps[0]['ts']);
    $target = max(0, $total - array_sum(array_filter($entered, function ($_month) use ($start) {
      return $_month >= $start;
    }, ARRAY_FILTER_USE_KEY)));
    foreach ($sum > 0 ? $days : array() as $day => $km) {
      $days[$day] = $km * $target / $sum;
    }
    ksort($days);
    return array('days' => $days, 'km' => $current === null ? $last : $current, 'before' => round($before, 1));
  }

  /** Mois dont la distance est saisie à la main : kilomètres en plus des trajets connus. */
  private static function enteredDistance($_id) {
    $result = array();
    foreach (self::query('SELECT `month`, `distance` FROM `epeugeot_month` WHERE `eqLogic_id` = :id AND `distance` IS NOT NULL', array('id' => $_id)) as $row) {
      $from = strtotime($row['month'] . '-01');
      $trips = self::one('SELECT SUM(`distance`) AS `km` FROM `epeugeot_trip` WHERE `eqLogic_id` = :id AND `start_ts` >= :from AND `start_ts` < :to', array('id' => $_id, 'from' => $from, 'to' => strtotime('+1 month', $from)));
      $result[$row['month']] = $row['distance'] - floatval($trips['km']);
    }
    return $result;
  }

  /** Nombre de trajets et de recharges venus d'un fichier. */
  public static function imported($_id) {
    $trips = self::one("SELECT COUNT(*) AS `n` FROM `epeugeot_trip` WHERE `eqLogic_id` = :id AND `ext_id` LIKE 'file:%'", array('id' => $_id));
    $charges = self::one('SELECT COUNT(*) AS `n` FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `imported` = 1', array('id' => $_id));
    $readings = self::one('SELECT COUNT(*) AS `n` FROM `epeugeot_odometer` WHERE `eqLogic_id` = :id', array('id' => $_id));
    return array('trips' => intval($trips['n']), 'charges' => intval($charges['n']), 'readings' => intval($readings['n']));
  }

  public static function removeImported($_id) {
    self::query("DELETE FROM `epeugeot_trip` WHERE `eqLogic_id` = :id AND `ext_id` LIKE 'file:%'", array('id' => $_id));
    self::query('DELETE FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `imported` = 1', array('id' => $_id));
    self::query('DELETE FROM `epeugeot_odometer` WHERE `eqLogic_id` = :id', array('id' => $_id));
  }

  /* -------------------------- Maison ou service de recharge ------------------------- */

  /** Recharge du véhicule qui correspond à une recharge facturée, ou null. */
  private static function match($_start, $_end, $_kwh, $_charges) {
    // Certains fichiers ne donnent que le jour
    $dayOnly = $_start == $_end && date('H:i:s', $_start) == '00:00:00';
    $end = $dayOnly ? $_start + 86399 : $_end;
    $best = null;
    $bestScore = null;
    foreach ($_charges as $charge) {
      $overlap = min($end, $charge['end_ts'] === null ? max(time(), $charge['start_ts']) : $charge['end_ts']) - max($_start, $charge['start_ts']);
      if ($overlap < -self::MARGIN) {
        continue;
      }
      if ($overlap <= 0 || $dayOnly) {
        // Horaires seulement voisins : l'énergie doit aussi se ressembler
        $energy = self::paidEnergy($charge);
        if ($energy === null ? $dayOnly : ($energy < $_kwh * .6 || $energy > $_kwh * 1.6)) {
          continue;
        }
      }
      if ($best === null || $overlap > $bestScore) {
        $best = $charge;
        $bestScore = $overlap;
      }
    }
    return $best;
  }

  /** Date jusqu'à laquelle les recharges du service sont connues. 0 : rien à comparer. */
  private static function comparedUntil($_id) {
    $row = self::one('SELECT MAX(`start_ts`) AS `ts` FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `ext_id` IS NOT NULL', array('id' => $_id));
    return max(intval(config::byKey('evcSynced', self::PLUGIN, 0)), $row === null ? 0 : intval($row['ts']));
  }

  /** Lieu d'une recharge : celui relevé, sinon l'arrivée du trajet qui la précède. */
  private static function located($_charge) {
    if ($_charge['lat'] !== null) {
      return array($_charge['lat'], $_charge['lon']);
    }
    $trip = self::one('SELECT * FROM `epeugeot_trip` WHERE `eqLogic_id` = :id AND `end_ts` <= :ts ORDER BY `end_ts` DESC LIMIT 1',
      array('id' => $_charge['eqLogic_id'], 'ts' => $_charge['end_ts']));
    return $trip === null ? array(null, null) : array($trip['to_lat'], $trip['to_lon']);
  }

  /**
   * Compare les recharges vues par le véhicule à celles des services. Celles qui n'y figurent pas ont été faites
   * à la maison, sauf si le véhicule était ailleurs. Un service choisi à la main n'est jamais changé.
   */
  public static function attribute($_eqLogic) {
    $id = $_eqLogic->getId();
    $cars = array();
    foreach (self::query('SELECT * FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `ext_id` IS NULL AND `hidden` = 0 AND `end_ts` IS NOT NULL', array('id' => $id)) as $charge) {
      $cars[$charge['id']] = $charge;
    }
    // Recharge facturée connue avant celle du véhicule : les deux n'en font qu'une
    foreach (self::query('SELECT * FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `ext_id` IS NOT NULL AND `level_start` IS NULL ORDER BY `start_ts`', array('id' => $id)) as $bill) {
      $car = self::match($bill['start_ts'], $bill['end_ts'], $bill['billed'], $cars);
      if ($car === null) {
        continue;
      }
      $values = array();
      foreach (array('level_start', 'level_end', 'range_start', 'range_end', 'energy', 'lat', 'lon', 'mode', 'mileage', 'metered') as $key) {
        $values[$key] = $car[$key];
      }
      if ($car['service_kind'] == 'manual') {
        $values += array('service' => $car['service'], 'service_kind' => 'manual');
      }
      if ($car['cost_kind'] == 'manual') {
        $values += array('cost' => $car['cost'], 'cost_kind' => 'manual');
      }
      self::query('DELETE FROM `epeugeot_charge` WHERE `id` = :id', array('id' => $car['id']));
      self::change('charge', $bill['id'], $values);
      unset($cars[$car['id']]);
    }

    $until = self::comparedUntil($id);
    $public = config::byKey('publicService', self::PLUGIN, 'electromob');
    foreach ($cars as $charge) {
      $service = $charge['service'];
      if (in_array($charge['service_kind'], array('manual', 'meter')) || !in_array($service, array(null, '', 'home', $public))) {
        continue;
      }
      list($lat, $lon) = self::located($charge);
      $home = self::isHome($lat, $lon);
      if ($home === true || ($home === null && $until > $charge['end_ts'])) {
        $service = 'home';
      } elseif ($home === false && $service == 'home') {
        $service = $public;
      }
      if ($home === false && $service == 'electromob' && $until > $charge['end_ts'] + 86400) {
        $service = null; // ni à la maison, ni sur la carte : à préciser dans le panneau
      }
      if ($service !== $charge['service']) {
        self::change('charge', $charge['id'], array('service' => $service));
        self::reprice($charge['id']);
      }
    }
  }

  /**
   * Autonomie au début et à la fin des recharges qui ne l'ont pas, d'après l'historique de Jeedom : dernière valeur avant
   * le début, puis la plus haute jusqu'à deux heures après la fin ou jusqu'à la recharge suivante. Ce qui est connu ne change pas.
   */
  public static function recoverRanges($_eqLogic) {
    $cmd = $_eqLogic->getCmd('info', 'autonomy');
    $id = $_eqLogic->getId();
    $charges = self::query('SELECT `id`, `start_ts`, `end_ts` FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `hidden` = 0 AND `end_ts` IS NOT NULL
      AND (`range_start` IS NULL OR `range_end` IS NULL) ORDER BY `start_ts`', array('id' => $id));
    if (!is_object($cmd) || count($charges) == 0) {
      return 0;
    }
    $found = 0;
    foreach ($charges as $charge) {
      $next = self::one('SELECT MIN(`start_ts`) AS `ts` FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `hidden` = 0 AND `start_ts` > :end', array('id' => $id, 'end' => $charge['end_ts']));
      $until = $charge['end_ts'] + 7200;
      $until = $next !== null && $next['ts'] > 0 ? min($until, $next['ts']) : $until;
      $before = $after = null;
      foreach ($cmd->getHistory(date('Y-m-d H:i:s', $charge['start_ts'] - 3 * 86400), date('Y-m-d H:i:s', $until)) as $history) {
        $value = $history->getValue();
        if (!is_numeric($value) || $value < 0) {
          continue;
        }
        if (strtotime($history->getDatetime()) <= $charge['start_ts']) {
          $before = floatval($value);
        } else {
          $after = max(floatval($value), (float) $after);
        }
      }
      // Sans hausse, l'historique ne montre pas cette recharge : mieux vaut ne rien afficher
      if ($before !== null && $after !== null && $after > $before) {
        self::change('charge', $charge['id'], array('range_start' => round($before), 'range_end' => round($after)));
        $found++;
      }
    }
    return $found;
  }

  /** Dernière valeur connue à cette date, ou null. $_points : date => valeur, dans l'ordre. */
  private static function valueAt($_points, $_ts) {
    $dates = array_keys($_points);
    $low = 0;
    $high = count($dates);
    while ($low < $high) {
      $middle = intdiv($low + $high, 2);
      if ($dates[$middle] <= $_ts) {
        $low = $middle + 1;
      } else {
        $high = $middle;
      }
    }
    return $low > 0 ? $_points[$dates[$low - 1]] : null;
  }

  /**
   * Batterie et autonomie au départ et à l'arrivée des trajets qui ne les ont pas : Peugeot ne les donne pas, elles viennent
   * de l'historique de Jeedom. À l'arrivée : première lecture après le trajet, avant le suivant ou la recharge.
   * Des valeurs contraires à l'énergie ou à la distance du trajet sont écartées : mieux vaut ne rien afficher.
   */
  public static function recoverLevels($_eqLogic, $_from = 0) {
    $id = $_eqLogic->getId();
    $cmds = array('level' => $_eqLogic->getCmd('info', 'battery_level'), 'range' => $_eqLogic->getCmd('info', 'autonomy'));
    $months = array();
    foreach (self::query('SELECT `id`, `start_ts`, `end_ts`, `distance`, `energy` FROM `epeugeot_trip` WHERE `eqLogic_id` = :id AND `level_start` IS NULL AND `end_ts` >= :from ORDER BY `start_ts`', array('id' => $id, 'from' => $_from)) as $trip) {
      $months[date('Y-m', $trip['start_ts'])][] = $trip;
    }
    if (count($months) == 0 || !is_object($cmds['level'])) {
      return 0;
    }
    // Ce qui suit un trajet : le départ suivant, ou une recharge, dont la première lecture donne encore le niveau d'arrivée
    $next = array();
    foreach (self::query('SELECT `start_ts` FROM `epeugeot_trip` WHERE `eqLogic_id` = :id AND `start_ts` >= :from', array('id' => $id, 'from' => $_from)) as $row) {
      $next[intval($row['start_ts'])] = true;
    }
    foreach (self::query('SELECT `start_ts` FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `hidden` = 0 AND `start_ts` >= :from', array('id' => $id, 'from' => $_from)) as $row) {
      $next[intval($row['start_ts']) + 60] = true;
    }
    ksort($next);
    $next = array_keys($next);
    $capacity = $_eqLogic->batteryCapacity();
    $found = $index = 0;
    foreach ($months as $trips) {
      // Un mois à la fois : l'historique de plusieurs années serait trop lourd pour une petite machine
      $points = array('level' => array(), 'range' => array());
      foreach ($cmds as $name => $cmd) {
        foreach (is_object($cmd) ? $cmd->getHistory(date('Y-m-d H:i:s', $trips[0]['start_ts'] - 15 * 86400), date('Y-m-d H:i:s', max(array_column($trips, 'end_ts')) + 7200)) : array() as $history) {
          if (is_numeric($history->getValue()) && $history->getValue() >= 0) {
            $points[$name][strtotime($history->getDatetime())] = floatval($history->getValue());
          }
        }
        ksort($points[$name]);
      }
      $reads = array_keys($points['level'] + $points['range']);
      sort($reads);
      $read = 0;
      foreach ($trips as $trip) {
        while ($index < count($next) && $next[$index] <= $trip['start_ts']) {
          $index++;
        }
        $until = $trip['end_ts'] + 7200;
        for ($i = $index; $i < count($next); $i++) {
          if ($next[$i] >= $trip['end_ts']) {
            $until = min($until, $next[$i]);
            break;
          }
        }
        while ($read < count($reads) && $reads[$read] < $trip['end_ts']) {
          $read++;
        }
        // Batterie et autonomie d'une même lecture sont enregistrées à quelques secondes d'écart
        $end = $read < count($reads) && $reads[$read] <= $until ? $reads[$read] + 5 : $trip['end_ts'];
        $before = self::valueAt($points['level'], $trip['start_ts']);
        $after = self::valueAt($points['level'], $end);
        if ($before === null || $after === null || $after > $before) {
          continue;
        }
        $drop = $before - $after;
        if ($trip['energy'] !== null && $capacity > 0) {
          $expected = $trip['energy'] / $capacity * 100;
          if (abs($drop - $expected) > max(3, $expected * .4)) {
            continue;
          }
        } elseif ($drop == 0 && $trip['distance'] > 5) {
          continue;
        }
        $ranges = array(self::valueAt($points['range'], $trip['start_ts']), self::valueAt($points['range'], $end));
        if ($ranges[0] === null || $ranges[1] === null) {
          $ranges = array(null, null);
        }
        self::change('trip', $trip['id'], array('level_start' => $before, 'level_end' => $after, 'range_start' => $ranges[0], 'range_end' => $ranges[1]));
        $found++;
      }
    }
    return $found;
  }

  /**
   * Trajets avec leur coût : énergie utilisée, pertes de charge comprises, au prix moyen du kWh rechargé.
   * Ce prix est celui du mois du trajet. Si ce mois compte moins d'une batterie pleine, les mois d'avant complètent.
   */
  public static function pricedTrips($_id, $_from, $_to) {
    $months = array_column(self::months($_id), null, 'month');
    $eqLogic = eqLogic::byId($_id);
    $capacity = is_object($eqLogic) ? $eqLogic->batteryCapacity() : 0;
    $prices = array();
    $trips = self::trips($_id, $_from, $_to);
    foreach ($trips as $key => $trip) {
      $month = date('Y-m', $trip['start_ts']);
      if (!array_key_exists($month, $prices)) {
        $paid = $cost = 0;
        for ($i = 0; $i < 6 && $paid < ($capacity > 0 ? $capacity : 50); $i++) {
          $name = date('Y-m', strtotime($month . '-01 -' . $i . ' months'));
          // Une recharge sans prix ferait paraître l'électricité moins chère
          if (isset($months[$name]) && $months[$name]['unpriced'] == 0) {
            $paid += $months[$name]['paid'];
            $cost += $months[$name]['home'] + $months[$name]['away'];
          }
        }
        $prices[$month] = $paid > 0 ? $cost / $paid : self::monthPrice($_id, 'home', $month);
      }
      $trips[$key]['cost'] = $trip['energy'] === null || $prices[$month] === null ? null : round($trip['energy'] / (1 - self::loss()) * $prices[$month], 2);
    }
    return $trips;
  }

  /**
   * Énergie prise à la maison avant que le plugin ne voie les recharges, par mois : ce que les trajets ont consommé,
   * moins ce que les services ont délivré. Peugeot ne fournit pas la liste des recharges passées.
   */
  public static function rebuilt($_id) {
    $until = self::comparedUntil($_id);
    if ($until == 0) {
      return array();
    }
    $first = self::one('SELECT MIN(`start_ts`) AS `ts` FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `ext_id` IS NULL AND `level_start` IS NOT NULL AND `imported` IS NULL', array('id' => $_id));
    $since = min($until, ($first === null || $first['ts'] === null) ? $until : intval($first['ts']));
    $since = min($since, intval(config::byKey('meterSince' . $_id, self::PLUGIN, $since)));
    $from = 0;
    if (config::byKey('evcSynced', self::PLUGIN, 0) == 0) {
      // Un fichier ne couvre que sa période
      $row = self::one('SELECT MIN(`start_ts`) AS `ts` FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `ext_id` IS NOT NULL', array('id' => $_id));
      $from = intval($row['ts']);
    }
    $trips = self::query('SELECT * FROM `epeugeot_trip` WHERE `eqLogic_id` = :id AND `start_ts` >= :from AND `start_ts` < :to ORDER BY `start_ts`', array('id' => $_id, 'from' => $from, 'to' => $since));
    $energy = $distance = 0;
    foreach ($trips as $trip) {
      if ($trip['energy'] > 0 && $trip['distance'] > 0) {
        $energy += $trip['energy'];
        $distance += $trip['distance'];
      }
    }
    if ($distance < 20) {
      return array();
    }
    $loss = self::loss();
    $balances = array();
    foreach ($trips as $trip) {
      $month = date('Y-m', $trip['start_ts']);
      // Un trajet sans énergie connue compte pour la consommation moyenne
      $balances[$month] = (isset($balances[$month]) ? $balances[$month] : 0) + ($trip['energy'] > 0 ? $trip['energy'] : $trip['distance'] * $energy / $distance);
    }
    foreach (self::missingDistance($_id) as $day => $km) {
      if ($day >= date('Y-m-d', $from) && $day < date('Y-m-d', $since)) {
        $month = substr($day, 0, 7);
        $balances[$month] = (isset($balances[$month]) ? $balances[$month] : 0) + $km * $energy / $distance;
      }
    }
    foreach (self::query('SELECT * FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `start_ts` >= :from AND `start_ts` < :to AND `end_ts` IS NOT NULL AND `hidden` = 0', array('id' => $_id, 'from' => $from, 'to' => $since)) as $charge) {
      $month = date('Y-m', $charge['start_ts']);
      $stored = $charge['energy'] !== null ? $charge['energy'] : floatval($charge['billed']) * (1 - $loss);
      $balances[$month] = (isset($balances[$month]) ? $balances[$month] : 0) - $stored;
    }
    ksort($balances);
    $eqLogic = eqLogic::byId($_id);
    $capacity = is_object($eqLogic) ? $eqLogic->batteryCapacity() : 0;
    $left = 0;
    $result = array();
    foreach ($balances as $month => $balance) {
      // Le surplus d'un mois reste dans la batterie pour le suivant
      $balance += $left;
      $left = $capacity > 0 ? max(-$capacity, min(0, $balance)) : min(0, $balance);
      $kwh = max(0, $balance) / (1 - $loss);
      if ($kwh >= 1) {
        $price = self::monthPrice($_id, 'home', $month);
        $result[$month] = array('kwh' => round($kwh, 1), 'cost' => $price === null ? null : round($kwh * $price, 2));
      }
    }
    return $result;
  }

  /** Prix moyen du kWh d'un service pendant un mois, même si le prix a changé en cours de mois. */
  private static function monthPrice($_id, $_service, $_month) {
    $start = strtotime($_month . '-01');
    $end = strtotime('+1 month', $start);
    $cuts = array($start);
    foreach (self::tariffPeriods() as $period) {
      if ($period['from'] > $start && $period['from'] < $end) {
        $cuts[] = $period['from'];
      }
    }
    $cuts[] = $end;
    $total = 0;
    for ($i = 1; $i < count($cuts); $i++) {
      $tariff = self::tariffAt($_service, $cuts[$i - 1]);
      if (!isset($tariff['kwh'])) {
        return null;
      }
      $total += ($_service == 'home' ? self::homePrice($_id, $tariff) : $tariff['kwh']) * ($cuts[$i] - $cuts[$i - 1]);
    }
    return $total / ($end - $start);
  }

  /** Prix moyen du kWh à la maison, selon la part en heures creuses des recharges déjà vues. */
  private static function homePrice($_id, $_tariff) {
    $tariff = $_tariff;
    if (!isset($tariff['offpeak'], $tariff['hours'])) {
      return $tariff['kwh'];
    }
    $energy = $cheap = 0;
    foreach (self::query("SELECT * FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `service` = 'home' AND `hidden` = 0 AND `end_ts` IS NOT NULL", array('id' => $_id)) as $charge) {
      $paid = self::paidEnergy($charge);
      $energy += $paid;
      $cheap += $paid * self::offPeakShare($charge['start_ts'], $charge['end_ts'], $tariff['hours']);
    }
    $share = $energy > 0 ? $cheap / $energy : 0;
    return $tariff['kwh'] * (1 - $share) + $tariff['offpeak'] * $share;
  }

  private static function cut($_text) {
    preg_match('/^.{0,180}/us', trim(strip_tags((string) $_text)), $match);
    return isset($match[0]) ? $match[0] : '';
  }

  /** Lit un fichier CSV exporté par un service de recharge, quels que soient la langue et l'ordre des colonnes. */
  public static function parseCsv($_text, $_service) {
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $_text);
    if (!preg_match('//u', $text)) {
      $text = iconv('Windows-1252', 'UTF-8//IGNORE', $text);
    }
    $lines = preg_split('/\r\n|\r|\n/', trim($text));
    $patterns = array(
      'end' => '/\b(fin|end|stop|arret|einde|ended|enddate)\b/',
      'start' => '/\b(debut|start|begin|date|started|eventdate)\b/',
      'kwh' => '/kwh|energie|energy|volume|consommation/',
      'cost' => '/cout|prix|montant|price|cost|amount|prijs|total/',
      'place' => '/station|lieu|adresse|address|location|site|borne|spot|localisation/',
    );
    $columns = array();
    $separator = ';';
    // Certains exports ont quelques lignes de titre avant les colonnes
    foreach (array_slice($lines, 0, 15, true) as $first => $line) {
      $counts = array(';' => substr_count($line, ';'), ',' => substr_count($line, ','), "\t" => substr_count($line, "\t"));
      arsort($counts);
      $separator = key($counts);
      $columns = array();
      foreach (str_getcsv($line, $separator, '"', '\\') as $index => $title) {
        $title = strtolower(strtr((string) $title, array('é' => 'e', 'è' => 'e', 'ê' => 'e', 'û' => 'u', 'ù' => 'u', 'É' => 'e', 'Û' => 'u', 'ô' => 'o', '_' => ' ')));
        $unitPrice = preg_match('/(prix|price|tarif|cout|cost)/', $title) && preg_match('/kwh|minute/', $title);
        foreach ($patterns as $name => $pattern) {
          // Le montant TTC est préféré au montant hors taxe
          $better = $name == 'cost' && isset($columns['cost']) && preg_match('/ttc|incl|tvac/', $title);
          if (!$unitPrice && preg_match($pattern, $title) && (!isset($columns[$name]) || $better)) {
            $columns[$name] = $index;
            break;
          }
        }
      }
      if (isset($columns['start'], $columns['kwh'])) {
        break;
      }
    }
    if (!isset($columns['start'], $columns['kwh'])) {
      throw new Exception(__('Colonnes non reconnues : le fichier doit avoir au moins une date et une énergie en kWh', __FILE__));
    }
    $rows = array();
    foreach (array_slice($lines, $first + 1) as $line) {
      $cells = str_getcsv($line, $separator, '"', '\\');
      $read = function ($_name) use ($cells, $columns) {
        return isset($columns[$_name], $cells[$columns[$_name]]) ? trim($cells[$columns[$_name]]) : '';
      };
      $start = self::parseDate($read('start'));
      $kwh = self::number($read('kwh'));
      if ($start === null || $kwh === null || $kwh <= 0) {
        continue;
      }
      $end = self::parseDate($read('end'));
      $rows[] = array('id' => 'csv:' . md5($_service . $start . $kwh), 'start' => $start, 'end' => $end !== null && $end > $start ? $end : $start,
        'kwh' => $kwh, 'cost' => self::number($read('cost')), 'place' => $read('place') != '' ? $read('place') : null, 'home' => false);
    }
    return $rows;
  }

  public static function parseDate($_text) {
    // Année sur deux chiffres, comme dans l'application Peugeot
    $_text = preg_replace('/^(\d\d)([\/.-])(\d\d)\2(\d\d)(?!\d)/', '$1$2$3${2}20$4', $_text);
    foreach (array('d/m/Y H:i:s', 'd/m/Y H:i', 'd-m-Y H:i:s', 'd-m-Y H:i', 'd.m.Y H:i', 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:sP', 'Y-m-d\TH:i:s', '!d/m/Y', '!d-m-Y', '!Y-m-d') as $format) {
      $date = DateTime::createFromFormat($format, $_text);
      $errors = DateTime::getLastErrors();
      if ($date && (!$errors || $errors['warning_count'] + $errors['error_count'] == 0)) {
        return $date->getTimestamp();
      }
    }
    return null;
  }

  /* ---------------------------------- Panneau ---------------------------------- */

  private static function round($_row, $_names) {
    foreach ($_row as $key => $value) {
      if ($value !== null && is_numeric($value) && !in_array($key, $_names)) {
        $_row[$key] = $value + 0;
      }
    }
    return $_row;
  }

  public static function trips($_id, $_from, $_to) {
    $rows = self::query('SELECT * FROM `epeugeot_trip` WHERE `eqLogic_id` = :id AND `start_ts` >= :from AND `start_ts` < :to ORDER BY `start_ts` DESC',
      array('id' => $_id, 'from' => $_from, 'to' => $_to));
    return array_map(function ($_row) {
      return self::round($_row, array('ext_id', 'from_place', 'to_place'));
    }, $rows);
  }

  public static function charges($_id, $_from, $_to) {
    $rows = self::query('SELECT * FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `hidden` = 0 AND `start_ts` >= :from AND `start_ts` < :to ORDER BY `start_ts` DESC',
      array('id' => $_id, 'from' => $_from, 'to' => $_to));
    return array_map(function ($_row) {
      $row = self::round($_row, array('ext_id', 'place', 'service', 'service_kind', 'mode'));
      $paid = self::paidEnergy($_row);
      $row['paid'] = $paid === null ? null : round($paid, 2);
      $row['measured'] = self::isMetered($_row);
      return $row;
    }, $rows);
  }

  /** Dates du premier trajet et de la première recharge connus, ou null. */
  public static function since($_id) {
    $result = array();
    foreach (array('trips' => 'trip', 'charges' => 'charge') as $name => $table) {
      $row = self::one('SELECT MIN(`start_ts`) AS `ts` FROM `epeugeot_' . $table . '` WHERE `eqLogic_id` = :id' . ($table == 'charge' ? ' AND `hidden` = 0' : ''), array('id' => $_id));
      $result[$name] = ($row === null || $row['ts'] === null) ? null : intval($row['ts']);
    }
    return $result;
  }

  /** Positions [date, latitude, longitude], allégées si elles sont très nombreuses. */
  public static function points($_id, $_from, $_to, $_max = 6000) {
    $rows = self::query('SELECT `ts`, `lat`, `lon` FROM `epeugeot_point` WHERE `eqLogic_id` = :id AND `ts` >= :from AND `ts` < :to ORDER BY `ts`',
      array('id' => $_id, 'from' => $_from, 'to' => $_to));
    $step = max(1, (int) ceil(count($rows) / $_max));
    $points = array();
    foreach ($rows as $index => $row) {
      if ($index % $step == 0) {
        $points[] = array(intval($row['ts']), round($row['lat'], 5), round($row['lon'], 5));
      }
    }
    return $points;
  }

  private static function computeMonths($_id) {
    $from = strtotime(date('Y-m-01') . ' -11 months');
    foreach (array('trip', 'charge') as $table) {
      $row = self::one('SELECT MIN(`start_ts`) AS `ts` FROM `epeugeot_' . $table . '` WHERE `eqLogic_id` = :id' . ($table == 'charge' ? ' AND `hidden` = 0' : ''), array('id' => $_id));
      if ($row !== null && $row['ts'] > 0) {
        $from = min($from, strtotime(date('Y-m-01', $row['ts'])));
      }
    }
    $manual = array();
    foreach (self::query('SELECT * FROM `epeugeot_month` WHERE `eqLogic_id` = :id', array('id' => $_id)) as $row) {
      $manual[$row['month']] = $row;
      $from = min($from, strtotime($row['month'] . '-01'));
    }
    $from = max($from, strtotime(date('Y-m-01') . ' -' . (self::MAX_MONTHS - 1) . ' months'));
    $months = array();
    for ($ts = $from; $ts <= time(); $ts = strtotime(date('Y-m-01', $ts) . ' +1 month')) {
      $months[date('Y-m', $ts)] = array('distance' => 0, 'used' => 0, 'measured' => 0, 'paid' => 0, 'home_kwh' => 0, 'away_kwh' => 0, 'home' => 0, 'away' => 0, 'guess_km' => 0, 'guess_kwh' => 0, 'guess' => 0, 'home_unpriced' => 0, 'away_unpriced' => 0,
        'low_kwh' => 0, 'high_kwh' => 0, 'shift' => 0, 'temp_sum' => 0, 'temp_days' => 0);
    }
    foreach (self::query('SELECT `day`, `temp` FROM `epeugeot_day` WHERE `eqLogic_id` = :id AND `temp` IS NOT NULL', array('id' => $_id)) as $row) {
      $month = substr($row['day'], 0, 7);
      if (isset($months[$month])) {
        $months[$month]['temp_sum'] += $row['temp'];
        $months[$month]['temp_days']++;
      }
    }
    foreach (self::trips($_id, $from, 2147483647) as $trip) {
      $month = date('Y-m', $trip['start_ts']);
      if (isset($months[$month])) {
        $months[$month]['distance'] += $trip['distance'];
        if ($trip['energy'] !== null) {
          // Un trajet sans énergie connue fausserait la consommation
          $months[$month]['used'] += $trip['energy'];
          $months[$month]['measured'] += $trip['distance'];
        }
      }
    }
    foreach (self::charges($_id, $from, 2147483647) as $charge) {
      $month = date('Y-m', $charge['start_ts']);
      if (isset($months[$month]) && $charge['end_ts'] !== null) {
        $place = $charge['service'] == 'home' ? 'home' : 'away';
        $months[$month]['paid'] += $charge['paid'];
        $months[$month][$place . '_kwh'] += $charge['paid'];
        $months[$month][$place] += $charge['cost'];
        $months[$month][$place . '_unpriced'] += $charge['cost'] === null ? 1 : 0;
        $tariff = $place == 'home' && $charge['paid'] > 0 ? self::tariffAt('home', $charge['start_ts']) : null;
        if (isset($tariff['kwh'], $tariff['offpeak'], $tariff['hours'])) {
          $low = $charge['paid'] * self::offPeakShare($charge['start_ts'], $charge['end_ts'], $tariff['hours']);
          $months[$month]['low_kwh'] += $low;
          $months[$month]['high_kwh'] += $charge['paid'] - $low;
          // Ce qu'aurait fait gagner la même énergie prise en heures creuses
          $months[$month]['shift'] += ($charge['paid'] - $low) * max(0, $tariff['kwh'] - $tariff['offpeak']);
        }
      }
    }
    $listed = $months;
    foreach (self::missingDistance($_id) as $day => $km) {
      $month = substr($day, 0, 7);
      if (isset($months[$month])) {
        $months[$month]['guess_km'] += $km;
        $months[$month]['distance'] += $km;
      }
    }
    foreach (self::rebuilt($_id) as $month => $guess) {
      if (isset($months[$month])) {
        $months[$month]['guess_kwh'] = $guess['kwh'];
        $months[$month]['guess'] = floatval($guess['cost']);
        $months[$month]['paid'] += $guess['kwh'];
        $months[$month]['home_kwh'] += $guess['kwh'];
        $months[$month]['home'] += $guess['cost'];
        $months[$month]['home_unpriced'] += $guess['cost'] === null ? 1 : 0;
      }
    }
    $fuel = self::fuel();
    $priced = false;
    $result = array();
    $round = function ($_value) {
      return round($_value, 2);
    };
    foreach ($months as $month => $values) {
      $auto = $entered = array();
      if (isset($manual[$month])) {
        // Valeurs calculées : rappelées dans le formulaire de saisie
        $auto = $values + array('rate' => $values['measured'] > 0 ? $values['used'] / $values['measured'] * 100 : 0);
        $auto = array_map($round, array_intersect_key($auto, self::MONTH_LIMITS));
        foreach (array_keys(self::MONTH_LIMITS) as $key) {
          if ($manual[$month][$key] !== null) {
            $entered[$key] = floatval($manual[$month][$key]);
          }
        }
        $values = self::complete($_id, $month, $values, $entered);
      }
      $values['unpriced'] = $values['home_unpriced'] + $values['away_unpriced'];
      unset($values['home_unpriced'], $values['away_unpriced']);
      // Part du bilan absente des listes de trajets et de recharges : estimation et saisie
      $extra = array();
      foreach (array('distance', 'used', 'measured', 'home_kwh', 'home', 'away_kwh', 'away') as $key) {
        $extra[$key] = round($values[$key] - $listed[$month][$key], 2);
      }
      // Avant le premier coût connu, l'électricité paraîtrait gratuite : pas de comparaison
      $cost = $values['home'] + $values['away'];
      $priced = $priced || $cost > 0;
      $litre = $fuel === null ? array(null, '') : self::litre($fuel, $month);
      $petrol = ($fuel !== null && $priced) ? round($values['distance'] * $fuel['rate'] / 100 * $litre[0], 2) : null;
      $result[] = array('month' => $month) + array_map($round, $values) + array('fuel' => $petrol, 'litre' => $litre[0] === null ? null : round($litre[0], 3), 'litre_month' => $litre[1], 'saving' => $petrol === null ? null : round($petrol - $cost, 2)) + array('extra' => $extra, 'manual' => (object) $entered, 'auto' => (object) $auto);
    }
    return $result;
  }

  /** Remplace les valeurs calculées d'un mois par celles saisies à la main, et en déduit ce qui en dépend. */
  private static function complete($_id, $_month, $_values, $_entered) {
    $rate = isset($_entered['rate']) ? $_entered['rate'] / 100 : ($_values['measured'] > 0 ? $_values['used'] / $_values['measured'] : 0);
    if (isset($_entered['distance']) || isset($_entered['rate'])) {
      $_values['distance'] = isset($_entered['distance']) ? $_entered['distance'] : $_values['distance'];
      $_values['guess_km'] = isset($_entered['distance']) ? 0 : $_values['guess_km'];
      $_values['measured'] = $rate > 0 ? $_values['distance'] : 0;
      $_values['used'] = $rate * $_values['distance'];
    }
    $before = $_values['home'];
    foreach (array('home', 'away') as $place) {
      if (isset($_entered[$place . '_kwh'])) {
        $_values[$place . '_kwh'] = $_entered[$place . '_kwh'];
        // Énergie saisie sans coût : tarif de ce mois-là
        $price = self::monthPrice($_id, $place == 'home' ? 'home' : config::byKey('publicService', self::PLUGIN, 'electromob'), $_month);
        $_values[$place] = $_values[$place . '_kwh'] * floatval($price);
        $_values[$place . '_unpriced'] = ($price === null && $_values[$place . '_kwh'] > 0) ? 1 : 0;
      }
      if (isset($_entered[$place])) {
        $_values[$place] = $_entered[$place];
        $_values[$place . '_unpriced'] = 0;
      }
    }
    if (isset($_entered['home_kwh'])) {
      $_values['guess_kwh'] = $_values['guess'] = 0;
    } elseif (isset($_entered['home']) && $_values['guess_kwh'] > 0) {
      $_values['guess'] = max(0, $_values['guess'] + $_entered['home'] - $before);
    }
    $_values['paid'] = $_values['home_kwh'] + $_values['away_kwh'];
    return $_values;
  }

  /** Saisie à la main d'un mois terminé. Une case vide revient au calcul. */
  public static function editMonth($_id, $_month, $_values) {
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $_month) || $_month >= date('Y-m')) {
      throw new Exception(__('Choisissez un mois terminé', __FILE__));
    }
    if ($_month < date('Y-m', strtotime(date('Y-m-01') . ' -' . (self::MAX_MONTHS - 1) . ' months'))) {
      throw new Exception(__('Ce mois est trop ancien', __FILE__));
    }
    $row = array();
    foreach (self::MONTH_LIMITS as $key => $limit) {
      $text = str_replace(array(' ', "\xC2\xA0", "\xE2\x80\xAF", ','), array('', '', '', '.'), isset($_values[$key]) ? (string) $_values[$key] : '');
      if ($text !== '' && (!is_numeric($text) || $text < 0 || $text > $limit)) {
        throw new Exception(__('Valeur incorrecte', __FILE__) . ' : ' . substr(strip_tags($text), 0, 20));
      }
      $row[$key] = $text === '' ? null : floatval($text);
    }
    self::query('DELETE FROM `epeugeot_month` WHERE `eqLogic_id` = :id AND `month` = :month', array('id' => $_id, 'month' => $_month));
    if (count(array_filter($row, 'is_float')) > 0) {
      self::insert('month', array('eqLogic_id' => $_id, 'month' => $_month) + $row);
    }
  }

  /** Les 12 derniers mois du bilan, pour le widget. */
  public static function report($_id) {
    $keys = array_flip(array('month', 'distance', 'guess_km', 'used', 'measured', 'home', 'away', 'guess', 'home_kwh', 'away_kwh', 'guess_kwh', 'unpriced', 'saving'));
    return array_map(function ($_month) use ($keys) {
      return array_intersect_key($_month, $keys);
    }, array_slice(self::months($_id), -12));
  }

  /** Informations Jeedom tirées de l'historique. */
  public static function totals($_id) {
    $months = self::months($_id);
    $month = end($months);
    $result = array('month_distance' => round($month['distance']), 'month_cost' => round($month['home'] + $month['away'], 2),
      'month_home_energy' => $month['home_kwh'], 'month_home_cost' => $month['home'], 'year_cost' => 0, 'year_home_energy' => 0, 'year_home_cost' => 0);
    foreach ($months as $month) {
      if (substr($month['month'], 0, 4) == date('Y')) {
        $result['year_cost'] = round($result['year_cost'] + $month['home'] + $month['away'], 2);
        $result['year_home_energy'] = round($result['year_home_energy'] + $month['home_kwh'], 2);
        $result['year_home_cost'] = round($result['year_home_cost'] + $month['home'], 2);
      }
    }
    $last = self::one('SELECT * FROM `epeugeot_charge` WHERE `eqLogic_id` = :id AND `hidden` = 0 AND `end_ts` IS NOT NULL ORDER BY `start_ts` DESC LIMIT 1', array('id' => $_id));
    if ($last !== null) {
      $paid = self::paidEnergy($last);
      if ($paid !== null) {
        $result['last_charge_energy'] = round($paid, 1);
      }
      $result['last_charge_cost'] = $last['cost'] === null ? '' : round($last['cost'], 2);
    }
    return $result;
  }

  /** Correction à la main : service, coût, ou retrait de la liste. */
  public static function editCharge($_eqId, $_chargeId, $_changes) {
    $charge = self::one('SELECT * FROM `epeugeot_charge` WHERE `id` = :id AND `eqLogic_id` = :eq', array('id' => $_chargeId, 'eq' => $_eqId));
    if ($charge === null) {
      throw new Exception(__('Recharge introuvable', __FILE__));
    }
    $values = array();
    if (isset($_changes['service'])) {
      if ($_changes['service'] != '' && !array_key_exists($_changes['service'], self::tariffs())) {
        throw new Exception(__('Service inconnu', __FILE__));
      }
      $values['service'] = $_changes['service'] == '' ? null : $_changes['service'];
      $values['service_kind'] = $values['service'] === null ? null : 'manual';
      if ($values['service'] == 'home' && $charge['cost_kind'] == 'real') {
        $values['cost_kind'] = null; // le tarif du domicile remplace le prix facturé
      }
    }
    if (isset($_changes['cost'])) {
      // Coût vidé : retour à l'estimation
      $cost = self::number($_changes['cost']);
      $values += array('cost' => $cost, 'cost_kind' => $cost === null ? null : 'manual');
    }
    if (!empty($_changes['hidden'])) {
      // Masquée et non effacée : elle reviendrait sinon à la prochaine lecture du service
      $values['hidden'] = 1;
    }
    if (count($values) > 0) {
      self::change('charge', $_chargeId, $values);
      self::reprice($_chargeId);
    }
  }
}
