<?php
/* Appels de page : les vrais fichiers ajax, avec un chargement des classes identique à celui de Jeedom. Inclus par run.php. */
if (PHP_SAPI != 'cli') {
  exit;
}
$root = sys_get_temp_dir() . '/epeugeot-ajax-' . getmypid();
$plugin = $root . '/plugins/epeugeot';
foreach (array('/core/php', '/plugins/epeugeot/core/ajax', '/plugins/epeugeot/core/class') as $folder) {
  mkdir($root . $folder, 0700, true);
}
$files = array_merge(glob(__DIR__ . '/../core/ajax/*.php'), glob(__DIR__ . '/../core/class/*.php'));
foreach ($files as $file) {
  copy($file, $plugin . '/core/' . basename(dirname($file)) . '/' . basename($file));
}
file_put_contents($root . '/core/php/core.inc.php', '<?php
require_once ' . var_export(__DIR__ . '/jeedom_stub.php', true) . ';
epeugeotTestDb();
DB::$pdo->exec("CREATE TABLE epeugeot_charge (id, eqLogic_id, ext_id, start_ts, end_ts, cost, cost_kind, service)");
// Comme jeedomAutoload : seule la classe qui porte le nom du plugin est trouvée
spl_autoload_register(function ($_name) {
  if (str_replace(array("Real", "Cmd"), "", $_name) == "epeugeot") {
    require_once ' . var_export($plugin . '/core/class/epeugeot.class.php', true) . ';
  }
});
function include_file() {}
function isConnect($_right = "") { return true; }
function init($_name, $_default = "") { return isset($_POST[$_name]) ? $_POST[$_name] : $_default; }
function displayException($_e) { return $_e->getMessage(); }
class ajax {
  public static function init() {}
  public static function success($_data = "") { echo json_encode(array("state" => "ok", "result" => $_data)); exit; }
  public static function error($_data = "", $_code = 0) { echo json_encode(array("state" => "error", "result" => $_data)); exit; }
}
');
$ajax = function ($_post) use ($plugin) {
  $code = '$_POST = json_decode(base64_decode("' . base64_encode(json_encode($_post)) . '"), true); require "' . str_replace('\\', '/', $plugin) . '/core/ajax/epeugeot.ajax.php";';
  $process = proc_open(array(PHP_BINARY, '-r', $code), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
  $text = stream_get_contents($pipes[1]);
  fclose($pipes[1]);
  fclose($pipes[2]);
  proc_close($process);
  return json_decode($text, true) ?: array('state' => 'erreur 500', 'result' => $text);
};
$answer = $ajax(array('action' => 'tariffs'));
check('page des prix : lecture', $answer['state'] == 'ok' && $answer['result']['tariffs'][0]['id'] == 'home');
$home = array('id' => 'home', 'name' => 'Domicile', 'kwh' => '0,2', 'offpeak' => '0,15', 'hours' => '22:30-06:30');
check('page des prix : enregistrement', $ajax(array('action' => 'saveTariffs', 'public' => 'electromob', 'tariffs' => json_encode(array($home))))['state'] == 'ok');
check('page de connexion au service', $ajax(array('action' => 'evcInfo'))['state'] == 'ok');
foreach (array_merge(glob($plugin . '/core/*/*.php'), glob($root . '/core/php/*.php')) as $file) {
  unlink($file);
}
foreach (array('/plugins/epeugeot/core/ajax', '/plugins/epeugeot/core/class', '/plugins/epeugeot/core', '/plugins/epeugeot', '/plugins', '/core/php', '/core', '') as $folder) {
  rmdir($root . $folder);
}
