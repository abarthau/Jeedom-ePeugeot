<?php
/* This file is part of the Jeedom plugin epeugeot.
 * Licensed under the GNU General Public License v3 or later.
 *
 * Lecture d'un fichier CSV de trajets ou de recharges, quels que soient sa provenance et l'ordre de ses colonnes.
 */

class epeugeotImport {
  const MAX_SIZE = 8000000;
  const MAX_ROWS = 50000;

  /** Colonnes reconnues. La première règle qui correspond l'emporte : les plus précises sont en tête. */
  const COLUMNS = array(
    'lat' => '/\blat/', 'lon' => '/\b(lon|lng)/',
    'level' => '/batterie|battery|niveau|level|\bsoc\b/',
    'odometer' => '/compteur|odomet|kilometrage|mileage/',
    'distance' => '/distance|^km$/',
    'duration' => '/duree|duration/',
    'energy' => '/kwh|energie|energy/',
    'cost' => '/cout|prix|montant|price|cost|amount/',
    'earliest' => '/au plus tot|earliest/',
    'place' => '/adresse|address|lieu|ville|place|location/',
    'end' => '/arriv|\bfin\b|\bend|\bstop/',
    'start' => '/depart|debut|\bstart|\bbegin/',
    'date' => '/^(date|jour|day)\b/',
  );

  /**
   * Retourne kind (trips : trajets, car : recharges avec les niveaux de batterie, bills : recharges d'un service),
   * rows et unread, le nombre de lignes illisibles.
   */
  public static function read($_text, $_service = '', $_now = null) {
    $now = $_now === null ? time() : $_now;
    if (strlen($_text) > self::MAX_SIZE) {
      throw new Exception(__('Fichier trop gros : 8 Mo au plus', __FILE__));
    }
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $_text);
    if (!preg_match('//u', $text)) {
      $text = iconv('Windows-1252', 'UTF-8//IGNORE', $text);
    }
    $lines = preg_split('/\r\n|\r|\n/', trim($text));
    if (count($lines) > self::MAX_ROWS) {
      throw new Exception(__('Fichier trop long : 50 000 lignes au plus', __FILE__));
    }
    $kind = 'bills';
    foreach (array_slice($lines, 0, 15, true) as $first => $line) {
      $counts = array(';' => substr_count($line, ';'), ',' => substr_count($line, ','), "\t" => substr_count($line, "\t"));
      arsort($counts);
      $separator = key($counts);
      list($columns, $miles) = self::columns(str_getcsv($line, $separator, '"', '\\'));
      if (!isset($columns['start']) && !isset($columns['date'])) {
        continue;
      }
      if (isset($columns['distance'])) {
        $kind = 'trips';
        break;
      }
      if (isset($columns['level_start'], $columns['level_end'])) {
        $kind = 'car';
        break;
      }
    }
    if ($kind == 'bills') {
      return array('kind' => $kind, 'rows' => epeugeotHistory::parseCsv($text, $_service), 'unread' => 0);
    }
    $rows = array();
    $unread = 0;
    foreach (array_slice($lines, $first + 1) as $line) {
      if (trim($line, " \t;,\"") == '') {
        continue;
      }
      $row = self::row(str_getcsv($line, $separator, '"', '\\'), $columns, $kind, $miles, $now);
      if ($row === null) {
        $unread++;
      } else {
        $rows[] = $row;
      }
    }
    usort($rows, function ($_a, $_b) {
      return $_a['start'] - $_b['start'];
    });
    return array('kind' => $kind, 'rows' => $rows, 'unread' => $unread);
  }

  private static function columns($_titles) {
    $columns = array();
    $miles = false;
    foreach ($_titles as $index => $title) {
      $title = trim(strtolower(strtr((string) $title, array('é' => 'e', 'è' => 'e', 'ê' => 'e', 'û' => 'u', 'ù' => 'u', 'ô' => 'o', 'É' => 'e', 'Û' => 'u', 'Ô' => 'o', '’' => "'", '_' => ' '))));
      if (preg_match('/\/|moyenne|average/', $title) && preg_match('/100|kwh|carburant|fuel/', $title)) {
        continue; // consommation moyenne ou prix à l'unité
      }
      foreach (self::COLUMNS as $name => $pattern) {
        if (!preg_match($pattern, $title)) {
          continue;
        }
        if (in_array($name, array('lat', 'lon', 'level', 'place'))) {
          $name .= preg_match('/arriv|\bfin|\bend|\bstop|\bto\b/', $title) ? '_end' : '_start';
        }
        if (!isset($columns[$name])) {
          $columns[$name] = $index;
          $miles = $miles || ($name == 'distance' && preg_match('/\bmi(les)?\b/', $title));
        }
        break;
      }
    }
    return array($columns, $miles);
  }

  private static function row($_cells, $_columns, $_kind, $_miles, $_now) {
    $read = function ($_name) use ($_cells, $_columns) {
      return isset($_columns[$_name], $_cells[$_columns[$_name]]) ? trim($_cells[$_columns[$_name]]) : '';
    };
    $number = function ($_name) use ($read) {
      return preg_match('/\d/', $read($_name)) ? epeugeotHistory::number($read($_name)) : null;
    };
    $start = self::moment($read('start'), $read('date'));
    if ($start === null) {
      return null;
    }
    $end = $read('end') == '' ? null : self::moment($read('end'), $read('date') != '' ? $read('date') : date('Y-m-d', $start));
    if ($end !== null && $end < $start && $start - $end < 86400 && strlen($read('end')) <= 8) {
      $end = strtotime('+1 day', $end); // arrivée après minuit, donnée sans sa date
    }
    if ($end === null && preg_match('/^(\d+):(\d\d)(?::(\d\d))?$/', $read('duration'), $match)) {
      $end = $start + $match[1] * 3600 + $match[2] * 60 + (isset($match[3]) ? $match[3] : 0);
    } elseif ($end === null) {
      $end = $start + 60 * floatval($number('duration'));
    }
    if ($start < 946684800 || $end < $start || $end > $_now + 3600 || $end - $start > 7 * 86400) {
      return null;
    }
    $row = array('start' => intval($start), 'end' => intval($end), 'energy' => $number('energy'));
    foreach (array('from' => 'start', 'to' => 'end') as $name => $side) {
      $lat = $number('lat_' . $side);
      $lon = $number('lon_' . $side);
      $known = $lat !== null && $lon !== null && abs($lat) <= 90 && abs($lon) <= 180 && ($lat != 0 || $lon != 0);
      $row[$name . '_lat'] = $known ? $lat : null;
      $row[$name . '_lon'] = $known ? $lon : null;
      $place = trim(preg_replace(array('/\s+/u', '/ France$/u'), array(' ', ''), $read('place_' . $side)));
      $row[$name . '_place'] = $place == '' ? null : $place;
    }
    $row['odometer'] = $number('odometer');
    if ($_kind == 'trips') {
      $row['distance'] = $number('distance');
      if ($row['distance'] === null || $row['distance'] < 0 || $row['distance'] > 3000) {
        return null;
      }
      if ($_miles) {
        $row['distance'] = round($row['distance'] * 1.609344, 1);
      }
      $earliest = self::moment($read('earliest'), '');
      $row['earliest'] = $earliest === null ? $row['start'] : min($row['start'], $earliest);
      return $row;
    }
    $row['level_start'] = $number('level_start');
    $row['level_end'] = $number('level_end');
    $row['cost'] = $number('cost');
    if ($row['level_start'] === null || $row['level_end'] === null || $row['level_start'] < 0 || $row['level_end'] > 100 || $row['level_end'] <= $row['level_start']) {
      return null;
    }
    return $row;
  }

  /** Date complète, ou heure seule complétée par la colonne du jour. */
  private static function moment($_text, $_day) {
    if (preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $_text)) {
      return $_day == '' ? null : epeugeotHistory::parseDate($_day . ' ' . (strlen($_text) % 3 == 1 ? '0' : '') . $_text);
    }
    return epeugeotHistory::parseDate($_text != '' ? $_text : $_day);
  }
}
