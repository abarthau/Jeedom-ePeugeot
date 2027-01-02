<?php
/* Version minimale de Jeedom, en mémoire, pour exécuter le plugin sans installation. */
if (PHP_SAPI != 'cli') {
  exit;
}
function __($_text, $_file = '') {
  return $_text;
}
class config {
  public static $data = array();
  public static function byKey($_key, $_plugin = 'core', $_default = '') {
    return isset(self::$data[$_key]) && self::$data[$_key] !== '' ? self::$data[$_key] : $_default;
  }
  public static function save($_key, $_value, $_plugin = 'core') {
    self::$data[$_key] = $_value;
    if (method_exists($_plugin, 'postConfig_' . $_key)) {
      call_user_func(array($_plugin, 'postConfig_' . $_key), $_value);
    }
  }
}
/* Base SQLite en mémoire, avec les mêmes règles que DB::Prepare de Jeedom */
class DB {
  const FETCH_TYPE_ROW = 0;
  const FETCH_TYPE_ALL = 1;
  public static $pdo;
  public static function &Prepare($_query, $_params, $_type = self::FETCH_TYPE_ROW) {
    $query = str_replace(array('INT NOT NULL AUTO_INCREMENT', "\n      PRIMARY KEY (`id`),", ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'), array('INTEGER PRIMARY KEY AUTOINCREMENT', '', ''), $_query);
    // SQLite ignore les longueurs de colonnes, MySQL les refuse
    foreach (array('ext_id' => 96, 'service' => 32, 'mode' => 32, 'cost_kind' => 16, 'service_kind' => 16, 'place' => 190) as $name => $length) {
      if (isset($_params[$name]) && preg_match_all('/./us', $_params[$name]) > $length) {
        throw new Exception('Data too long for column ' . $name);
      }
    }
    $statement = self::$pdo->prepare($query);
    $statement->execute($_params);
    $result = null;
    if (preg_match('/^insert/i', $_query)) {
      throw new Exception('INSERT mal géré par DB::Prepare');
    }
    if (!preg_match('/^update|^replace|^delete|^create|^drop|^alter/i', $_query)) {
      $result = $_type == self::FETCH_TYPE_ROW ? $statement->fetch(PDO::FETCH_ASSOC) : $statement->fetchAll(PDO::FETCH_ASSOC);
    }
    return $result;
  }
}
function epeugeotTestDb() {
  if (!extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "Extension PHP pdo_sqlite nécessaire aux tests\n");
    exit(2);
  }
  DB::$pdo = new PDO('sqlite::memory:');
  DB::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}
/** Éteint par défaut : les tests écrivent souvent droit dans la base. extras.php l'allume pour le vérifier. */
/* Aucune requête réelle : la réponse est celle du test. */
class com_http {
  public static $answer = null;
  public static $urls = array();
  private $url;
  public function __construct($_url) {
    $this->url = $_url;
  }
  public function setNoSslCheck($_value) {
    return $this;
  }
  public function exec($_timeout = 2, $_maxRetry = 3) {
    self::$urls[] = $this->url;
    if (self::$answer === null) {
      throw new Exception('site injoignable');
    }
    return self::$answer;
  }
}
class cache {
  public static $on = false;
  public static $data = array();
  private $value;
  public static function set($_key, $_value, $_lifetime = 0) {
    if (self::$on) {
      self::$data[$_key] = $_value;
    }
  }
  public static function byKey($_key) {
    $cache = new cache();
    $cache->value = isset(self::$data[$_key]) ? self::$data[$_key] : null;
    return $cache;
  }
  public function getValue($_default = '') {
    return $this->value === null ? $_default : $this->value;
  }
}

class log {
  public static $lines = array();
  public static function add($_plugin, $_level, $_message, $_logicalId = '') {
    self::$lines[] = $_level . ' ' . $_message;
  }
}
class jeedom {
  public static function getTmpFolder($_plugin) {
    return getenv('EP_TMP') ?: sys_get_temp_dir() . '/epeugeot-absent';
  }
  public static function getApiKey($_plugin) {
    return 'KEY';
  }
  public static $hardware = 'diy';
  public static function getHardwareName() {
    return self::$hardware;
  }
  /** Comme Jeedom : la clé du plugin, ou celle de n'importe quel utilisateur */
  public static function apiAccess($_key, $_plugin) {
    return $_key === 'KEY' || $_key === 'USERKEY';
  }
  public static function versionAlias($_version) {
    return $_version;
  }
}
class message {
  public static $all = array();
  public static function add($_plugin, $_message, $_action = '', $_logicalId = '') {
    self::$all[] = array($_logicalId, $_message);
  }
  public static function removeAll($_plugin, $_logicalId = '') {
    self::$all = array_values(array_filter(self::$all, function ($_message) use ($_logicalId) {
      return $_message[0] !== $_logicalId;
    }));
  }
}
/* Absent de Windows : le processus est réputé vivant */
if (!function_exists('posix_getsid')) {
  function posix_getsid($_pid) {
    return $_pid;
  }
}
function getTemplate($_folder, $_version, $_filename, $_plugin) {
  return file_get_contents(__DIR__ . "/../$_folder/template/$_version/$_filename.html");
}
function template_replace($_array, $_subject) {
  return str_replace(array_keys($_array), array_values($_array), $_subject);
}
class translate {
  public static function exec($_content, $_name = '', $_backslash = false) {
    return $_name == '' ? $_content : preg_replace('/{{(.*?)}}/s', '$1', $_content);
  }
}
/* Accesseurs get/set génériques, comme sur les objets Jeedom */
trait stubObject {
  public $data = array();
  public function __call($_method, $_arguments) {
    $key = substr($_method, 3);
    $isMap = in_array($key, array('Configuration', 'Display', 'Template', 'Category', 'Status'));
    if (strpos($_method, 'set') === 0) {
      if ($isMap) {
        $this->data[$key][$_arguments[0]] = $_arguments[1];
      } else {
        $this->data[$key] = $_arguments[0];
      }
      return $this;
    }
    if (strpos($_method, 'get') === 0) {
      if ($isMap) {
        return isset($this->data[$key][$_arguments[0]]) ? $this->data[$key][$_arguments[0]] : '';
      }
      return isset($this->data[$key]) ? $this->data[$key] : '';
    }
    throw new Exception('Méthode Jeedom absente du simulateur : ' . $_method);
  }
}
class eqLogic {
  use stubObject;
  public static $all = array();
  public static function all() {
    return self::$all;
  }
  public static function byType($_type, $_onlyEnable = false) {
    return array_values(array_filter(self::$all, function ($_eqLogic) use ($_type, $_onlyEnable) {
      return $_eqLogic->getEqType_name() == $_type && (!$_onlyEnable || $_eqLogic->getIsEnable() == 1);
    }));
  }
  public static function byId($_id) {
    foreach (self::$all as $eqLogic) {
      if ($eqLogic->getId() == $_id) {
        return $eqLogic;
      }
    }
    return false;
  }
  public static function byLogicalId($_logicalId, $_type) {
    foreach (self::byType($_type) as $eqLogic) {
      if ($eqLogic->getLogicalId() === $_logicalId) {
        return $eqLogic;
      }
    }
    return false;
  }
  public function setName($_name) {
    $this->data['Name'] = trim(str_replace(array('&', '#', ']', '[', '%', "'", '/'), '', $_name));
    return $this;
  }
  public function save() {
    if ($this->getId() == '') {
      // Même ordre d'appel que DB::save dans Jeedom
      $this->preInsert();
      $this->setId(count(self::$all) + 1);
      self::$all[] = $this;
      $this->postInsert();
    }
    $this->postSave();
  }
  public function hasRight($_right) {
    return true;
  }
  public function remove() {
    $this->preRemove();
    self::$all = array_values(array_filter(self::$all, function ($_eqLogic) {
      return $_eqLogic !== $this;
    }));
    $this->postRemove();
  }
  public $refreshed = 0;
  public function refreshWidget() {
    $this->refreshed++;
  }
  public function preInsert() {
  }
  public function postInsert() {
  }
  public function postSave() {
  }
  public function getHumanName() {
    return '[' . $this->getName() . ']';
  }
  public function toHtml($_version = 'dashboard') {
    return 'tuile standard';
  }
  public function postToHtml($_version, $_html) {
    return $_html;
  }
  public function preToHtml($_version = 'dashboard') {
    if (!$this->getIsEnable()) {
      return '';
    }
    $refresh = $this->getCmd('action', 'refresh');
    return array(
      '#id#' => $this->getId(), '#uid#' => 'eqLogic' . $this->getId() . '__1__', '#eqType#' => $this->getEqType_name(),
      '#name_display#' => $this->getName(), '#object_name#' => '', '#refresh_id#' => is_object($refresh) ? $refresh->getId() : '',
      '#class#' => '', '#category#' => 'opening', '#version#' => $_version, '#translate_category#' => '', '#tags#' => '',
      '#width#' => '230px', '#height#' => 'auto', '#style#' => '', '#alert_name#' => '', '#alert_icon#' => '', '#eqLink#' => '#', '#divGraphInfo#' => '',
    );
  }
  public function getCmd($_type = null, $_logicalId = null) {
    if ($_type === null) {
      $cmds = array_values(array_filter(cmd::$all, function ($_cmd) {
        return $_cmd->getEqLogic_id() == $this->getId();
      }));
      usort($cmds, function ($_a, $_b) {
        return $_a->getOrder() - $_b->getOrder();
      });
      return $cmds;
    }
    foreach (cmd::$all as $cmd) {
      if ($cmd->getEqLogic_id() == $this->getId() && $cmd->getType() == $_type && $cmd->getLogicalId() == $_logicalId) {
        return $cmd;
      }
    }
    return false;
  }
  public function checkAndUpdateCmd($_logicalId, $_value) {
    $cmd = $this->getCmd('info', $_logicalId);
    if (is_object($cmd)) {
      $cmd->value = $_value;
    }
  }
}
class history {
  use stubObject;
}
class cmd {
  use stubObject;
  public static $all = array();
  public $value = '';
  /** MySQL compare les noms sans tenir compte des accents ni des majuscules */
  private static function collate($_name) {
    return strtolower(strtr($_name, array('é' => 'e', 'É' => 'E', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'ô' => 'o', 'î' => 'i')));
  }
  public $sent = array();
  public $past = array();
  public function getHistory($_start, $_end) {
    $result = array();
    foreach ($this->past as $ts => $value) {
      if (date('Y-m-d H:i:s', $ts) >= $_start && date('Y-m-d H:i:s', $ts) <= $_end) {
        $history = new history();
        $result[] = $history->setDatetime(date('Y-m-d H:i:s', $ts))->setValue($value);
      }
    }
    return $result;
  }
  public static function byId($_id) {
    foreach (self::$all as $cmd) {
      if ($cmd->getId() == $_id) {
        return $cmd;
      }
    }
    return null;
  }
  public function execCmd($_options = null) {
    if ($_options !== null) {
      $this->sent[] = $_options;
    }
    return $this->value;
  }
  public function save() {
    if ($this->getId() == '') {
      foreach (self::$all as $cmd) {
        // Contrainte d'unicité de la base Jeedom
        if ($cmd->getEqLogic_id() == $this->getEqLogic_id() && self::collate($cmd->getName()) == self::collate($this->getName())) {
          throw new Exception('Nom de commande en double : ' . $this->getName());
        }
      }
      $this->setId(count(self::$all) + 1);
      self::$all[] = $this;
    }
  }
  public function getEqLogic() {
    foreach (eqLogic::$all as $eqLogic) {
      if ($eqLogic->getId() == $this->getEqLogic_id()) {
        return $eqLogic;
      }
    }
  }
  public function getHumanName() {
    return '[' . $this->getEqLogic()->getName() . '][' . $this->getName() . ']';
  }
}
