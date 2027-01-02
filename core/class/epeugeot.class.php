<?php
/* This file is part of the Jeedom plugin epeugeot.
 * Licensed under the GNU General Public License v3 or later.
 */

require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/epeugeotHistory.class.php';
require_once __DIR__ . '/epeugeotImport.class.php';

class epeugeot extends eqLogic {
  /** Identifiant de l'équipement du compte de recharge ; les autres équipements sont des véhicules */
  const SERVICE = 'evcnet';
  /** Jetons Peugeot et activation des commandes : chiffrés en base par Jeedom */
  public static $_encryptConfigKey = array('session', 'evcPassword', 'evcSession');

  /** Jeedom autorise la personnalisation de la tuile */
  public static $_widgetPossibility = array('custom' => true);

  const DEFAULT_PORT = 55137;

  /* ------------------------------ Dépendances ------------------------------ */

  private static function resourcesPath() {
    return realpath(__DIR__ . '/../../resources');
  }

  private static function python() {
    return self::resourcesPath() . '/venv/bin/python3';
  }

  public static function dependancy_info() {
    $return = array(
      'log' => log::getPathToLog(__CLASS__ . '_update'),
      'progress_file' => jeedom::getTmpFolder(__CLASS__) . '/dependance',
      'state' => 'nok',
    );
    if (file_exists($return['progress_file'])) {
      $return['state'] = 'in_progress';
    } elseif (file_exists(self::python())) {
      $output = array();
      $code = 1;
      exec(escapeshellarg(self::python()) . ' -c "import requests, Crypto.Cipher.AES; from paho.mqtt.client import CallbackAPIVersion" 2>&1', $output, $code);
      if ($code === 0) {
        $return['state'] = 'ok';
      }
    }
    return $return;
  }

  public static function dependancy_install() {
    log::remove(__CLASS__ . '_update');
    return array(
      'script' => self::resourcesPath() . '/install_apt.sh ' . jeedom::getTmpFolder(__CLASS__) . '/dependance',
      'log' => log::getPathToLog(__CLASS__ . '_update'),
    );
  }

  /* --------------------------------- Démon --------------------------------- */

  private static function pidFile() {
    return jeedom::getTmpFolder(__CLASS__) . '/deamon.pid';
  }

  private static function port() {
    $port = intval(config::byKey('socketport', __CLASS__, self::DEFAULT_PORT));
    return ($port > 1023 && $port < 65536) ? $port : self::DEFAULT_PORT;
  }

  public static function deamon_info() {
    $return = array('log' => __CLASS__ . 'd', 'state' => 'nok', 'launchable' => 'ok');
    $pidFile = self::pidFile();
    if (file_exists($pidFile)) {
      if (@posix_getsid(intval(trim(file_get_contents($pidFile))))) {
        $return['state'] = 'ok';
      } else {
        shell_exec(system::getCmdSudo() . 'rm -f ' . escapeshellarg($pidFile) . ' > /dev/null 2>&1');
      }
    }
    return $return;
  }

  public static function deamon_start() {
    self::deamon_stop();
    $callback = network::getNetworkAccess('internal', 'http:127.0.0.1:port:comp') . '/plugins/epeugeot/core/php/jeeEpeugeot.php';
    // Variables d'environnement : la clé n'apparaît pas dans la liste des processus, et le démon a l'heure de Jeedom
    $cmd = 'EPEUGEOT_APIKEY=' . escapeshellarg(jeedom::getApiKey(__CLASS__));
    $cmd .= ' TZ=' . escapeshellarg(date_default_timezone_get());
    $cmd .= ' nohup ' . escapeshellarg(self::python()) . ' ' . escapeshellarg(self::resourcesPath() . '/epeugeotd/epeugeotd.py');
    $cmd .= ' --loglevel ' . escapeshellarg(log::convertLogLevel(log::getLogLevel(__CLASS__)));
    $cmd .= ' --port ' . self::port();
    $cmd .= ' --callback ' . escapeshellarg($callback);
    $cmd .= ' --pid ' . escapeshellarg(self::pidFile());
    log::add(__CLASS__, 'info', __('Lancement du démon', __FILE__));
    exec($cmd . ' >> ' . log::getPathToLog(__CLASS__ . 'd') . ' 2>&1 &');
    for ($i = 0; $i < 20; $i++) {
      $info = self::deamon_info();
      if ($info['state'] == 'ok') {
        message::removeAll(__CLASS__, 'unableStartDeamon');
        return true;
      }
      sleep(1);
    }
    log::add(__CLASS__, 'error', __('Impossible de lancer le démon, consultez le log epeugeotd', __FILE__), 'unableStartDeamon');
    return false;
  }

  public static function deamon_stop() {
    $pidFile = self::pidFile();
    if (file_exists($pidFile)) {
      $pid = intval(trim(file_get_contents($pidFile)));
      if ($pid > 1) {
        // Arrêt normal d'abord : le démon finit d'enregistrer ses jetons
        shell_exec(system::getCmdSudo() . 'kill ' . $pid . ' > /dev/null 2>&1');
        for ($i = 0; $i < 10 && @posix_getsid($pid); $i++) {
          usleep(500000);
        }
      }
    }
    system::kill('epeugeotd.py');
  }

  /** Envoie une demande au démon et retourne sa réponse. */
  public static function request($_params, $_timeout = 90) {
    $info = self::deamon_info();
    if ($info['state'] != 'ok') {
      throw new Exception(__('Le démon n\'est pas démarré', __FILE__));
    }
    $socket = @stream_socket_client('tcp://127.0.0.1:' . self::port(), $errno, $error, 5);
    if ($socket === false) {
      throw new Exception(__('Impossible de joindre le démon', __FILE__));
    }
    stream_set_timeout($socket, $_timeout);
    $_params['apikey'] = jeedom::getApiKey(__CLASS__);
    fwrite($socket, json_encode($_params) . "\n");
    $answer = json_decode((string) stream_get_contents($socket), true);
    fclose($socket);
    if (!is_array($answer) || !isset($answer['state'])) {
      throw new Exception(__('Le démon n\'a pas répondu, consultez le log epeugeotd', __FILE__));
    }
    if ($answer['state'] != 'ok') {
      throw new Exception($answer['message']);
    }
    return $answer['result'];
  }

  /** Demande au démon de relire la configuration et les véhicules, s'il tourne. */
  public static function reloadDaemon() {
    try {
      $info = self::deamon_info();
      if ($info['state'] == 'ok') {
        self::request(array('action' => 'reload'), 5);
      }
    } catch (Exception $e) {
      log::add(__CLASS__, 'warning', $e->getMessage());
    }
  }

  /**
   * Seul le démon, sur la même machine et avec la clé du plugin, peut parler à Jeedom : la réponse contient les jetons.
   * jeedom::apiAccess ne suffit pas : il accepte aussi la clé personnelle de tout utilisateur.
   */
  public static function daemonAllowed($_server, $_key) {
    $addresses = array(isset($_server['REMOTE_ADDR']) ? $_server['REMOTE_ADDR'] : '');
    // Derrière un proxy local, la vraie origine est dans ces en-têtes
    foreach (array('HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP') as $name) {
      if (isset($_server[$name])) {
        $addresses = array_merge($addresses, explode(',', $_server[$name]));
      }
    }
    if (isset($_server['HTTP_FORWARDED'])) {
      return false;
    }
    // Sous Docker, Jeedom donne au démon son adresse réseau : l'appel arrive alors d'une adresse privée
    $docker = jeedom::getHardwareName() == 'docker';
    foreach ($addresses as $address) {
      $address = trim($address);
      $private = filter_var($address, FILTER_VALIDATE_IP) !== false && filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false;
      if (!($docker && $private) && !preg_match('/^(127\.\d+\.\d+\.\d+|::1|::ffff:127\.\d+\.\d+\.\d+)$/i', $address)) {
        return false;
      }
    }
    return hash_equals((string) jeedom::getApiKey(__CLASS__), $_key) && jeedom::apiAccess($_key, __CLASS__);
  }

  /** Configuration remise au démon à sa demande. */
  public static function daemonConfig() {
    $session = config::byKey('session', __CLASS__, '');
    if (is_string($session)) {
      $session = json_decode($session, true);
    }
    $vehicles = array();
    foreach (self::vehicles() as $eqLogic) {
      if ($eqLogic->getLogicalId() != '' && $eqLogic->getConfiguration('apiId') != '') {
        $vehicles[] = array(
          'vin' => $eqLogic->getLogicalId(),
          'id' => $eqLogic->getConfiguration('apiId'),
          'charge_limit' => $eqLogic->chargeLimit(),
          'stop_at' => $eqLogic->offpeakStopAt(),
          'trips_since' => epeugeotHistory::lastTrip($eqLogic->getId()),
        );
      }
    }
    return array(
      'session' => (is_array($session) && count($session) > 0) ? $session : null,
      'country' => config::byKey('country', __CLASS__, 'FR'),
      'poll' => intval(config::byKey('poll', __CLASS__, 300)),
      'wake' => intval(config::byKey('wake', __CLASS__, 15)),
      'vehicles' => $vehicles,
      'evcnet' => self::evcConfig(),
    );
  }

  /* --------------------------- Compte de recharge EVC-net --------------------------- */

  private static function evcConfig() {
    $session = config::byKey('evcSession', __CLASS__, '');
    return array(
      'url' => config::byKey('evcUrl', __CLASS__, ''),
      'user' => config::byKey('evcUser', __CLASS__, ''),
      'password' => config::byKey('evcPassword', __CLASS__, ''),
      'card' => config::byKey('evcCard', __CLASS__, ''),
      'session' => is_string($session) ? json_decode($session, true) : $session,
    );
  }

  /** Le mot de passe ne part que vers un portail EVC-net, en connexion chiffrée. */
  public static function evcUrl($_text) {
    $host = strtolower(trim(preg_replace('#^https?://#i', '', trim($_text))));
    $host = preg_replace('#/.*$#', '', $host);
    if (!preg_match('/^[a-z0-9-]+\.evc-net\.com$/', $host)) {
      throw new Exception(__('Adresse attendue : https://nom.evc-net.com', __FILE__));
    }
    return 'https://' . $host;
  }

  public static function evcConnect($_url, $_user, $_password, $_card) {
    $url = self::evcUrl($_url);
    if (trim($_user) == '') {
      throw new Exception(__('Saisissez l\'identifiant du compte de recharge', __FILE__));
    }
    config::save('evcUrl', $url, __CLASS__);
    config::save('evcUser', trim($_user), __CLASS__);
    config::save('evcCard', trim($_card), __CLASS__);
    config::save('evcSession', '', __CLASS__);
    config::save('evcSynced', '', __CLASS__);
    config::save('evcNoEquipment', '', __CLASS__);
    if ($_password != '') {
      config::save('evcPassword', $_password, __CLASS__);
    }
    return self::request(array('action' => 'evc_connect') + self::evcConfig(), 180);
  }

  public static function evcForget() {
    foreach (array('evcUrl', 'evcUser', 'evcPassword', 'evcCard', 'evcSession', 'evcSynced') as $key) {
      config::save($key, '', __CLASS__);
    }
    self::updateService(array('service_connected' => 0), false);
    self::reloadDaemon();
  }

  public function isService() {
    return $this->getLogicalId() == self::SERVICE;
  }

  /* ------------------------- Widgets pour les Designs ------------------------ */

  /** Un Design n'affiche qu'une fois un équipement : chaque widget est donc un équipement, sans commande. */
  public function isWidget() {
    return strpos((string) $this->getLogicalId(), 'widget-') === 0;
  }

  public static function widgetTypes() {
    return array(
      'gauge' => __('Jauge batterie', __FILE__),
      'charge' => __('Charge', __FILE__),
      'climate' => __('Climatisation', __FILE__),
      'cost' => __('Coût du mois', __FILE__),
      'car' => __('Silhouette', __FILE__),
      'strip' => __('Bandeau compact', __FILE__),
      'full' => __('Complet', __FILE__),
      'report' => __('Bilans', __FILE__),
    );
  }

  /** Ce que chaque modèle peut afficher, par groupe : identifiant => nom de la case à cocher. */
  public static function widgetParts() {
    $level = __('Niveau de batterie', __FILE__);
    $range = __('Autonomie', __FILE__);
    $state = __('État', __FILE__);
    $bar = __('Barre de batterie', __FILE__);
    $photo = __('Image de la voiture', __FILE__);
    $lock = __('Verrouillage', __FILE__);
    $offpeak = __('Arrêt en fin d\'heures creuses', __FILE__);
    $status = __('Résultat des commandes', __FILE__);
    $one = function ($_parts) {
      return array('' => $_parts);
    };
    return array(
      'gauge' => $one(array('level' => $level, 'range' => $range, 'state' => $state)),
      'charge' => $one(array('title' => __('Titre', __FILE__), 'b_charge' => __('Bouton de charge', __FILE__), 'bar' => $bar, 'level' => $level, 'state' => $state,
        'end' => __('Fin de charge ou limite', __FILE__), 'offpeak' => $offpeak, 'status' => $status)),
      'climate' => $one(array('title' => __('Titre', __FILE__), 'state' => $state, 'outside' => __('Température extérieure', __FILE__), 'b_precond' => __('Bouton de climatisation', __FILE__), 'status' => $status)),
      'cost' => $one(array('title' => __('Titre', __FILE__), 'cost' => __('Coût total', __FILE__), 'split' => __('Barre maison / services', __FILE__), 'detail' => __('Détail maison et services', __FILE__))),
      'car' => $one(array('photo' => $photo, 'lock' => $lock, 'place' => __('Lieu', __FILE__), 'bar' => $bar, 'level' => $level, 'range' => $range)),
      'strip' => $one(array('photo' => $photo, 'level' => $level, 'range' => $range, 'bolt' => __('Éclair pendant la charge', __FILE__), 'lock' => $lock)),
      'report' => array(
        __('En haut', __FILE__) => array('title' => __('Titre', __FILE__), 'period' => __('Choix de la période', __FILE__)),
        __('Chiffres', __FILE__) => array('k_cost' => __('Coût des recharges', __FILE__), 'k_rate' => __('Coût aux 100 km', __FILE__), 'k_distance' => __('Distance', __FILE__),
          'k_energy' => __('Énergie rechargée', __FILE__), 'k_used' => __('Consommation', __FILE__), 'k_saving' => __('Économies par rapport au carburant', __FILE__)),
        __('Graphiques', __FILE__) => array('g_cost' => __('Coût des recharges', __FILE__), 'g_distance' => __('Distance', __FILE__), 'g_rate' => __('Coût aux 100 km', __FILE__),
          'g_energy' => __('Énergie rechargée', __FILE__)),
      ),
      'full' => array(
        __('Présentation', __FILE__) => array('names' => __('Mots à côté des symboles', __FILE__)),
        __('En haut', __FILE__) => array('photo' => $photo, 'level' => $level, 'range' => $range, 'state' => $state, 'bar' => $bar),
        __('Boutons', __FILE__) => array('b_charge' => __('Charge', __FILE__), 'b_precond' => __('Climatisation', __FILE__), 'b_lock' => __('Verrouiller', __FILE__), 'b_unlock' => __('Déverrouiller', __FILE__),
          'b_lights' => __('Feux', __FILE__), 'b_horn' => __('Klaxon', __FILE__), 'b_wakeup' => __('Réveiller', __FILE__), 'b_refresh' => __('Actualiser', __FILE__)),
        __('Réglages', __FILE__) => array('limit' => __('Limite de charge', __FILE__), 'timer' => __('Heure de charge différée', __FILE__), 'offpeak' => $offpeak),
        __('Charge', __FILE__) => array('plugged' => __('Prise', __FILE__), 'charging_status' => $state, 'charging_rate' => __('Vitesse', __FILE__), 'charging_remaining' => __('Temps restant', __FILE__),
          'charge_plan' => __('Départ', __FILE__), 'charge_start_time' => __('Heure réglée', __FILE__), 'last_charge' => __('Dernière recharge', __FILE__)),
        __('Batterie', __FILE__) => array('battery_energy' => __('Énergie', __FILE__), 'battery_soh' => __('Santé', __FILE__), 'battery_12v' => __('Batterie 12 V', __FILE__)),
        __('Climatisation', __FILE__) => array('precond' => $state, 'outside' => __('Température extérieure', __FILE__)),
        __('Portes', __FILE__) => array('lock' => $lock, 'doors' => __('Ouvertures', __FILE__), 'alarm' => __('Alarme', __FILE__)),
        __('Conduite', __FILE__) => array('ignition' => __('Contact', __FILE__), 'speed' => __('Vitesse', __FILE__), 'place' => __('Lieu', __FILE__), 'mileage' => __('Compteur', __FILE__),
          'month_distance' => __('Distance du mois', __FILE__), 'trip' => __('Dernier trajet', __FILE__), 'consumption' => __('Consommation', __FILE__)),
        __('Coûts', __FILE__) => array('month_cost' => __('Ce mois', __FILE__), 'month_home' => __('Ce mois, maison', __FILE__), 'year_cost' => __('Cette année', __FILE__), 'year_home' => __('Cette année, maison', __FILE__)),
        __('Entretien', __FILE__) => array('alerts' => __('Alertes', __FILE__), 'maintenance' => __('Prochain entretien', __FILE__), 'inspection' => __('Contrôle technique', __FILE__)),
        __('En bas', __FILE__) => array('status' => __('Dernière commande', __FILE__), 'updated' => __('Date des données', __FILE__)),
      ),
    );
  }

  /** Largeur d'un widget à sa création */
  private static function widgetWidth($_type) {
    return $_type == 'full' ? '420px' : ($_type == 'report' ? '640px' : '270px');
  }

  /** Éléments décochés dans les réglages. Ce qui n'y figure pas est affiché, y compris les nouveautés d'une mise à jour. */
  private function hiddenParts() {
    return array_values(array_filter(explode(',', (string) $this->getConfiguration('widgetHide')), function ($_part) {
      return preg_match('/^\w+$/D', $_part) === 1;
    }));
  }

  /** Largeur ou hauteur choisie, en pixels, ou null. */
  private function widgetSize($_key) {
    $size = intval($this->getConfiguration($_key));
    return $size > 0 ? max(40, min(3000, $size)) : null;
  }

  /** Photos du véhicule fournies par Peugeot, une par angle de vue. */
  public function pictures() {
    $pictures = $this->getConfiguration('pictures');
    if (!is_array($pictures) || count($pictures) == 0) {
      $pictures = array($this->getConfiguration('picture'));
    }
    return array_values(array_filter($pictures, function ($_url) {
      return is_string($_url) && strpos($_url, 'https://') === 0;
    }));
  }

  /** Nouvelle liste de photos. Un widget désigne sa photo par son rang : il garde la même image si la liste change. */
  private function replacePictures($_pictures, $_same) {
    $old = $this->pictures();
    $this->setConfiguration('pictures', $_pictures);
    if ($this->getId() == '' || $old == $_pictures) {
      return;
    }
    foreach (self::widgets($this->getId()) as $widget) {
      $view = $widget->getConfiguration('widgetView');
      if (!is_numeric($view) || !isset($old[intval($view)])) {
        continue;
      }
      $url = $old[intval($view)];
      $new = array_search(isset($_same[$url]) ? $_same[$url] : $url, $_pictures, true);
      if ($new !== false && $new != $view) {
        $widget->setConfiguration('widgetView', (string) $new);
        $widget->save();
      }
    }
  }

  /** Widgets d'un véhicule, ou tous. */
  public static function widgets($_vehicleId = null) {
    return array_values(array_filter(eqLogic::byType(__CLASS__), function ($_eqLogic) use ($_vehicleId) {
      return $_eqLogic->isWidget() && ($_vehicleId === null || $_eqLogic->getConfiguration('widgetVehicle') == $_vehicleId);
    }));
  }

  /** Crée un widget pour le premier véhicule, du premier modèle pas encore utilisé. */
  public static function addWidget() {
    $vehicles = self::vehicles();
    if (count($vehicles) == 0) {
      throw new Exception(__('Ajoutez d\'abord votre véhicule avec le bouton Synchroniser', __FILE__));
    }
    $vehicle = $vehicles[0];
    $types = self::widgetTypes();
    $used = array();
    foreach (self::widgets($vehicle->getId()) as $widget) {
      $used[] = $widget->getConfiguration('widgetType');
    }
    $free = array_values(array_diff(array_keys($types), $used));
    $type = count($free) > 0 ? $free[0] : 'gauge';
    $names = array_map(function ($_eqLogic) {
      return $_eqLogic->getName();
    }, eqLogic::all());
    // Jeedom refuse deux équipements de même nom dans un objet
    $name = 'Widget ' . $types[$type];
    for ($i = 2; in_array($name, $names); $i++) {
      $name = 'Widget ' . $types[$type] . ' ' . $i;
    }
    $widget = new epeugeot();
    $widget->setEqType_name(__CLASS__);
    $widget->setLogicalId('widget-' . uniqid());
    $widget->setName($name);
    $widget->setObject_id($vehicle->getObject_id() ?: null);
    $widget->setIsEnable(1);
    $widget->setIsVisible(0); // fait pour les Designs : pas de doublon sur le Dashboard
    $widget->setDisplay('width', self::widgetWidth($type));
    $widget->setConfiguration('widgetType', $type);
    $widget->setConfiguration('widgetVehicle', $vehicle->getId());
    $widget->setConfiguration('widgetText', 'light');
    $widget->setConfiguration('widgetView', '0');
    $widget->save();
    return $widget->getId();
  }

  /** Aperçu d'un réglage de widget, sans l'enregistrer. */
  public static function previewWidget($_id, $_type, $_vehicleId, $_text, $_view = '0', $_hide = '', $_width = '', $_height = '') {
    $widget = eqLogic::byId($_id);
    if (!is_object($widget) || $widget->getEqType_name() != __CLASS__ || !$widget->isWidget()) {
      throw new Exception(__('Widget introuvable', __FILE__));
    }
    $widget = clone $widget;
    $widget->setConfiguration('widgetType', $_type);
    $widget->setConfiguration('widgetVehicle', $_vehicleId);
    $widget->setConfiguration('widgetText', $_text);
    $widget->setConfiguration('widgetView', $_view);
    $widget->setConfiguration('widgetHide', $_hide);
    $widget->setConfiguration('widgetWidth', $_width);
    $widget->setConfiguration('widgetHeight', $_height);
    // Jeedom sauvegarde tout élément « eqLogic » visible de la page : l'aperçu ne doit pas passer pour un équipement
    return preg_replace('/class="eqLogic /', 'class="', $widget->toHtml('dplan'), 1);
  }

  public function refreshWidget() {
    parent::refreshWidget();
    if (!$this->isWidget() && !$this->isService()) {
      foreach (self::widgets($this->getId()) as $widget) {
        $widget->refreshWidget();
      }
    }
  }

  private function widgetHtml($_version) {
    $replace = $this->preToHtml($_version);
    if (!is_array($replace)) {
      return $replace;
    }
    $vehicle = eqLogic::byId($this->getConfiguration('widgetVehicle'));
    $type = $this->getConfiguration('widgetType');
    $data = array('found' => false);
    if (is_object($vehicle) && $vehicle->getEqType_name() == __CLASS__ && !$vehicle->isWidget() && !$vehicle->isService() && $vehicle->hasRight('r')) {
      // Les autres modèles ne reçoivent ni les informations ni les commandes qu'ils n'affichent pas
      $full = $type == 'full';
      if ($type == 'report') {
        $data = $vehicle->tileData(self::REPORT_INFOS, array());
        $data['vehicle'] = $vehicle->getId();
        $data['months'] = epeugeotHistory::report($vehicle->getId());
      } else {
        $data = $vehicle->tileData($full ? array_merge(self::WIDGET_INFOS, self::FULL_INFOS) : self::WIDGET_INFOS, $full ? null : self::WIDGET_ACTIONS);
      }
      $pictures = $vehicle->pictures();
      $view = $this->getConfiguration('widgetView');
      // Sans photo, le widget affiche le dessin du plugin
      $data['picture'] = ($view === 'drawing' || count($pictures) == 0) ? '' : (isset($pictures[intval($view)]) ? $pictures[intval($view)] : $pictures[0]);
      $data['found'] = true;
      $data['type'] = isset(self::widgetTypes()[$type]) ? $type : 'gauge';
      $data['hidden'] = $this->hiddenParts();
      // Un bouton décoché n'est pas seulement caché : sa commande n'est pas envoyée à la page
      foreach (self::PART_ACTIONS as $part => $names) {
        if (in_array($part, $data['hidden'])) {
          $data['actions'] = array_diff_key($data['actions'], array_flip($names));
        }
      }
    }
    $text = $this->getConfiguration('widgetText');
    $replace['#ep_text#'] = in_array($text, array('dark', 'theme')) ? $text : 'light';
    // « !important » : un Design enregistre la taille de chaque équipement, et elle passerait sinon avant ce réglage
    $width = $this->widgetSize('widgetWidth');
    $height = $this->widgetSize('widgetHeight');
    $replace['#ep_size#'] = ($width === null ? '' : 'width: ' . $width . 'px !important; ') . ($height === null ? '' : 'height: ' . $height . 'px !important;');
    $replace['#ep_fit#'] = ($width === null ? '' : 'epSized ') . ($height === null ? '' : 'epFixed');
    return $this->renderTile($_version, $replace, $data, 'epeugeot_widget');
  }

  /** Dernières valeurs du véhicule pour l'onglet Véhicule du panneau : celles du widget complet, sans les commandes. */
  public function details() {
    $data = $this->tileData(array_merge(self::WIDGET_INFOS, self::FULL_INFOS), array());
    return array('infos' => (object) array_map(function ($_info) {
      return $_info['value'];
    }, $data['infos']), 'picture' => $data['picture']);
  }

  /** Véhicules actifs, sans l'équipement du compte de recharge ni les widgets. */
  public static function vehicles() {
    return array_values(array_filter(eqLogic::byType(__CLASS__, true), function ($_eqLogic) {
      return !$_eqLogic->isService() && !$_eqLogic->isWidget();
    }));
  }

  /** Met à jour l'équipement du compte de recharge, créé au premier relevé réussi. */
  private static function updateService($_values, $_create = true) {
    $eqLogic = eqLogic::byLogicalId(self::SERVICE, __CLASS__);
    if (!is_object($eqLogic)) {
      // Supprimé par l'utilisateur : il ne revient qu'à la prochaine connexion du compte
      if (!$_create || config::byKey('evcNoEquipment', __CLASS__, '') == 1) {
        return;
      }
      $host = explode('.', (string) parse_url(config::byKey('evcUrl', __CLASS__, ''), PHP_URL_HOST))[0];
      $eqLogic = new epeugeot();
      $eqLogic->setEqType_name(__CLASS__);
      $eqLogic->setLogicalId(self::SERVICE);
      $eqLogic->setName($host == '' ? __('Compte de recharge', __FILE__) : implode('-', array_map('ucfirst', explode('-', $host))));
      $eqLogic->setIsEnable(1);
      $eqLogic->setIsVisible(1);
      $eqLogic->setCategory('energy', 1);
      $eqLogic->save();
    }
    if ($eqLogic->getIsEnable() == 1) {
      $eqLogic->storeValues($_values);
    }
  }

  /** Véhicule auquel les recharges de la carte sont rattachées : celui choisi, sinon le premier. */
  public static function chargedVehicle() {
    $eqLogics = self::vehicles();
    foreach ($eqLogics as $eqLogic) {
      if ($eqLogic->getId() == config::byKey('evcVehicle', __CLASS__, '')) {
        return $eqLogic;
      }
    }
    return count($eqLogics) > 0 ? $eqLogics[0] : null;
  }

  /** Chaque minute : relevé du compteur des véhicules qui en ont un. */
  public static function cron() {
    foreach (self::vehicles() as $eqLogic) {
      if ($eqLogic->getIsEnable() != 1) {
        continue;
      }
      try {
        epeugeotHistory::sampleMeter($eqLogic);
        if (date('i') == 17 && $eqLogic->getConfiguration('meterAuto') == 1) {
          $eqLogic->addMeterCharges();
        }
      } catch (Throwable $e) {
        // Pas d'erreur chaque minute dans le journal : le bouton « Vérifier » et la fin de la recharge la signalent
        log::add(__CLASS__, 'debug', $e->getMessage());
      }
    }
    // Rappels une fois par jour, à une heure raisonnable. Jeedom éteint à 9 h : ils partent à son retour
    if (date('G') >= 9 && config::byKey('reminderDay', __CLASS__, '') != date('Y-m-d')) {
      config::save('reminderDay', date('Y-m-d'), __CLASS__);
      foreach (self::vehicles() as $eqLogic) {
        if ($eqLogic->getIsEnable() == 1) {
          $eqLogic->updateInspection();
          $eqLogic->remindInspection();
        }
      }
    }
  }

  /** Ajoute les recharges récentes que seul le compteur a vues. Peugeot signale rarement les plus courtes. */
  public function addMeterCharges($_now = null) {
    $now = $_now === null ? time() : $_now;
    $result = epeugeotHistory::importMeter($this, true, $now, $now - 3 * 86400);
    if (count($result['added']) + $result['measured'] > 0) {
      log::add(__CLASS__, 'info', $this->getName() . ' : ' . count($result['added']) . ' recharge(s) ajoutée(s) d\'après le compteur');
      $this->storeValues(epeugeotHistory::totals($this->getId()));
    }
    return $result;
  }

  public static function cronDaily() {
    epeugeotHistory::purge();
    foreach (self::vehicles() as $eqLogic) {
      try {
        epeugeotHistory::recoverRanges($eqLogic);
      } catch (Throwable $e) {
        log::add(__CLASS__, 'debug', $e->getMessage());
      }
    }
    // Prix moyens du carburant : publiés par l'Insee vers le milieu du mois suivant
    $fuel = epeugeotHistory::fuel();
    if ($fuel !== null && $fuel['kind'] !== '') {
      try {
        epeugeotHistory::updateAverages($fuel['kind']);
      } catch (Throwable $e) {
        log::add(__CLASS__, 'info', $e->getMessage());
      }
    }
  }

  /** Message reçu du démon. */
  public static function handleMessage($_message) {
    $type = isset($_message['type']) ? $_message['type'] : '';
    switch ($type) {
      case 'hello':
        return self::daemonConfig();
      case 'session':
        config::save('session', json_encode($_message['session']), __CLASS__);
        return array();
      case 'evc_session':
        config::save('evcSession', json_encode($_message['session']), __CLASS__);
        return array();
      case 'trips':
        $eqLogic = eqLogic::byLogicalId($_message['vin'], __CLASS__);
        if (is_object($eqLogic)) {
          epeugeotHistory::importTrips($eqLogic, $_message['trips']);
          epeugeotHistory::attribute($eqLogic);
          $eqLogic->storeValues(epeugeotHistory::totals($eqLogic->getId()));
        }
        return array();
      case 'charges':
        $eqLogic = self::chargedVehicle();
        if (is_object($eqLogic)) {
          epeugeotHistory::importCharges($eqLogic, $_message['charges'], 'electromob');
          $eqLogic->storeValues(epeugeotHistory::totals($eqLogic->getId()));
        }
        return array();
      case 'service':
        self::updateService($_message['values'] + array('service_connected' => 1, 'service_synced' => date('d/m/Y H:i')));
        // Toutes les recharges du service sont arrivées : les autres peuvent être attribuées à la maison
        $eqLogic = self::chargedVehicle();
        if (is_object($eqLogic) && !empty($_message['values']['total_count'])) {
          config::save('evcSynced', time(), __CLASS__);
          epeugeotHistory::attribute($eqLogic);
          $eqLogic->storeValues(epeugeotHistory::totals($eqLogic->getId()));
        }
        return array();
      case 'auth':
        self::handleAuth($_message);
        return array();
      case 'offpeak_done':
        $eqLogic = eqLogic::byLogicalId($_message['vin'], __CLASS__);
        // Une nouvelle demande faite entre-temps est conservée
        if (is_object($eqLogic) && intval($eqLogic->getConfiguration('offpeakStopAt')) == $_message['stop_at']) {
          $eqLogic->saveOffpeakStop(0);
        }
        return array();
      case 'update':
        $eqLogic = eqLogic::byLogicalId($_message['vin'], __CLASS__);
        if (is_object($eqLogic)) {
          $eqLogic->updateValues($_message['values']);
        }
        return array();
    }
    throw new Exception('Message inconnu : ' . $type);
  }

  private static function handleAuth($_message) {
    if ($_message['scope'] == 'evcnet') {
      message::removeAll(__CLASS__, 'authEvcnet');
      self::updateService(array('service_connected' => $_message['ok'] ? 1 : 0), false);
      if (!empty($_message['expired'])) {
        $text = __('Le compte de recharge doit être reconnecté dans la configuration du plugin : les prix ne sont plus relevés.', __FILE__);
        message::add(__CLASS__, $text, '', 'authEvcnet');
        log::add(__CLASS__, 'warning', $text);
      }
      return;
    }
    $isRemote = ($_message['scope'] == 'remote');
    $key = $isRemote ? 'authRemote' : 'authAccount';
    message::removeAll(__CLASS__, $key);
    if (!empty($_message['expired'])) {
      $text = $isRemote
        ? __('Les commandes à distance Peugeot ne sont plus autorisées. Réactivez-les dans la configuration du plugin.', __FILE__)
        : __('La connexion au compte Peugeot a expiré. Reconnectez-le dans la configuration du plugin.', __FILE__);
      message::add(__CLASS__, $text, '', $key);
      log::add(__CLASS__, 'warning', $text);
    }
    if ($isRemote) {
      foreach (self::vehicles() as $eqLogic) {
        $eqLogic->updateValues(array('remote_state' => $_message['ok'] ? 1 : 0));
      }
    }
  }

  /* -------------------------------- Véhicules ------------------------------- */

  /** Pays pour lesquels l'application MyPeugeot existe. */
  public static function countries() {
    $apps = json_decode(file_get_contents(self::resourcesPath() . '/epeugeotd/peugeot_apps.json'), true);
    return array_keys($apps['configs']);
  }

  /** Crée ou met à jour un équipement par véhicule du compte. */
  public static function sync($_vehicles) {
    $result = array('created' => 0, 'updated' => 0);
    foreach ($_vehicles as $vehicle) {
      $eqLogic = eqLogic::byLogicalId($vehicle['vin'], __CLASS__);
      $isNew = !is_object($eqLogic);
      if ($isNew) {
        $eqLogic = new epeugeot();
        $eqLogic->setEqType_name(__CLASS__);
        $eqLogic->setLogicalId($vehicle['vin']);
        $name = trim($vehicle['label']) != '' ? $vehicle['label'] : 'Peugeot';
        $eqLogic->setName($name . ' ' . substr($vehicle['vin'], -4));
        $eqLogic->setIsEnable(1);
        $eqLogic->setIsVisible(1);
        $eqLogic->setCategory('automatism', 1);
      }
      $eqLogic->setConfiguration('apiId', $vehicle['id']);
      foreach (array('brand', 'label', 'motorization', 'picture') as $key) {
        $eqLogic->setConfiguration($key, $vehicle[$key]);
      }
      if (!empty($vehicle['pictures'])) {
        $eqLogic->replacePictures($vehicle['pictures'], isset($vehicle['same_pictures']) ? $vehicle['same_pictures'] : array());
      }
      if (count($vehicle['services']) > 0) {
        $eqLogic->setConfiguration('services', implode(', ', $vehicle['services']));
      }
      $eqLogic->save();
      $result[$isNew ? 'created' : 'updated']++;
    }
    return $result;
  }

  public function getImage() {
    if ($this->isWidget()) {
      return 'plugins/epeugeot/desktop/images/car.svg';
    }
    if ($this->isService()) {
      return 'plugins/epeugeot/desktop/images/charge.svg';
    }
    $picture = $this->getConfiguration('picture');
    if (is_string($picture) && strpos($picture, 'https://') === 0) {
      return htmlspecialchars($picture, ENT_QUOTES);
    }
    return 'plugins/epeugeot/plugin_info/epeugeot_icon.png';
  }

  public function chargeLimit() {
    $limit = intval($this->getConfiguration('chargeLimit', 100));
    return ($limit >= 20 && $limit <= 100) ? $limit : 100;
  }

  /** Heure d'arrêt de la charge demandée, ou 0. Une heure passée depuis longtemps (démon arrêté) ne compte plus. */
  public function offpeakStopAt() {
    $at = intval($this->getConfiguration('offpeakStopAt', 0));
    return $at > time() - 900 ? $at : 0;
  }

  /** Demande l'arrêt de la charge à la fin des heures creuses en cours ou à venir, une seule fois. */
  public function offpeakStop($_on) {
    $at = 0;
    if ($_on) {
      $at = epeugeotHistory::nextOffPeakEnd(time());
      if ($at === null) {
        throw new Exception(__('Renseignez d\'abord vos heures creuses dans la configuration du plugin', __FILE__));
      }
      $remote = $this->getCmd('info', 'remote_state');
      if (is_object($remote) && $remote->execCmd() !== '' && $remote->execCmd() == 0) {
        throw new Exception(__('Commandes à distance non activées : voir la configuration du plugin', __FILE__));
      }
    }
    $this->saveOffpeakStop($at);
  }

  public function saveOffpeakStop($_at) {
    $this->setConfiguration('offpeakStopAt', $_at);
    $this->save(); // le démon relit alors sa configuration
    $this->storeValues(array('offpeak_stop' => $_at > 0 ? 1 : 0, 'offpeak_stop_at' => $_at > 0 ? date('d/m H:i', $_at) : ''));
  }

  /** Capacité utile en kWh : celle saisie, sinon celle annoncée par Peugeot, ou 0. */
  public function batteryCapacity() {
    $capacity = epeugeotHistory::number($this->getConfiguration('batteryCapacity'));
    if ($capacity > 0) {
      return $capacity;
    }
    $cmd = $this->getCmd('info', 'battery_capacity');
    return is_object($cmd) ? floatval($cmd->execCmd()) : 0;
  }

  public function preRemove() {
    if (!$this->isWidget()) {
      epeugeotHistory::removeVehicle($this->getId());
    }
  }

  public function preSave() {
    if ((string) $this->getConfiguration('inspectionDate') > date('Y-m-d')) {
      throw new Exception(__('Dernier contrôle technique : indiquez la date du contrôle déjà passé, pas celle du prochain', __FILE__));
    }
    // Chaque modèle a sa largeur de départ. Une largeur choisie par l'utilisateur est gardée
    if ($this->isWidget() && in_array($this->getDisplay('width'), array('270px', '420px', '640px'))) {
      $this->setDisplay('width', self::widgetWidth($this->getConfiguration('widgetType')));
    }
  }

  public function postSave() {
    if ($this->isWidget()) {
      return;
    }
    $this->createCommands();
    if ($this->isService()) {
      return;
    }
    $this->checkAndUpdateCmd('charge_limit', $this->chargeLimit());
    $this->updateInspection();
    self::reloadDaemon();
  }

  public function postRemove() {
    if ($this->isWidget()) {
      return;
    }
    if ($this->isService()) {
      config::save('evcNoEquipment', 1, __CLASS__);
      return;
    }
    self::reloadDaemon();
  }

  /* -------------------------------- Commandes ------------------------------- */

  /**
   * logicalId => nom, sous-type, options. Une info n'est créée qu'à la première valeur reçue :
   * l'équipement ne contient donc que ce que le véhicule fournit réellement.
   */
  public static function infoDefinitions() {
    $hidden = array('visible' => 0);
    return array(
      'battery_level' => array('Batterie', 'numeric', array('unite' => '%', 'min' => 0, 'max' => 100, 'history' => 1, 'generic' => 'BATTERY')),
      'autonomy' => array('Autonomie', 'numeric', array('unite' => 'km', 'history' => 1)),
      'plugged' => array('Branchée', 'binary', array()),
      'charging' => array('En charge', 'binary', array('generic' => 'BATTERY_CHARGING')),
      'charging_status' => array('État de la charge', 'string', array()),
      'charging_mode' => array('Type de charge', 'string', $hidden),
      'charging_rate' => array('Vitesse de charge', 'numeric', array('unite' => 'km/h')),
      'charging_remaining' => array('Temps de charge restant', 'numeric', array('unite' => 'min')),
      'charging_end' => array('Fin de charge estimée', 'string', array()),
      'charge_start_time' => array('Heure de charge différée', 'string', array()),
      'charge_scheduled' => array('Charge programmée', 'binary', array()),
      'charge_plan' => array('Départ de la charge', 'string', array()),
      'charge_complete' => array('Charge terminée', 'binary', array()),
      'charge_limit' => array('Limite de charge', 'numeric', array('unite' => '%', 'min' => 50, 'max' => 100)),
      'charging_type' => array('Limite de charge du véhicule', 'string', $hidden),
      'offpeak_stop' => array('Arrêt en fin d\'heures creuses', 'binary', array()),
      'offpeak_stop_at' => array('Arrêt en fin d\'heures creuses : heure', 'string', array()),
      'battery_energy' => array('Énergie dans la batterie', 'numeric', array('unite' => 'kWh')),
      'battery_capacity' => array('Capacité de la batterie', 'numeric', array('unite' => 'kWh') + $hidden),
      'battery_soh' => array('Santé de la batterie', 'numeric', array('unite' => '%', 'history' => 1)),
      'battery_resistance' => array('Santé batterie (résistance)', 'numeric', array('unite' => '%') + $hidden),
      'battery_12v' => array('Batterie 12 V', 'numeric', array('unite' => '%', 'history' => 1)),
      'precond' => array('Climatisation', 'binary', array()),
      'precond_status' => array('État de la climatisation', 'string', $hidden),
      'precond_programs' => array('Programmes de climatisation', 'string', $hidden),
      'locked' => array('Verrouillée', 'binary', array()),
      'doors_open' => array('Ouvrants ouverts', 'numeric', array()),
      'door_driver' => array('Porte conducteur', 'binary', $hidden),
      'door_passenger' => array('Porte passager', 'binary', $hidden),
      'door_rear_left' => array('Porte arrière gauche', 'binary', $hidden),
      'door_rear_right' => array('Porte arrière droite', 'binary', $hidden),
      'door_trunk' => array('Coffre', 'binary', $hidden),
      'door_rear_window' => array('Lunette arrière', 'binary', $hidden),
      'door_roof_window' => array('Toit ouvrant', 'binary', $hidden),
      'mileage' => array('Kilométrage', 'numeric', array('unite' => 'km', 'history' => 1)),
      'ignition' => array('Contact', 'binary', array()),
      'ignition_status' => array('État du contact', 'string', $hidden),
      'moving' => array('En mouvement', 'binary', array()),
      'speed' => array('Vitesse', 'numeric', array('unite' => 'km/h') + $hidden),
      'driving_mode' => array('Mode de conduite', 'string', $hidden),
      'belt_driver' => array('Ceinture conducteur oubliée', 'binary', $hidden),
      'belt_passenger' => array('Ceinture passager oubliée', 'binary', $hidden),
      'position' => array('Position', 'string', array()),
      'latitude' => array('Latitude', 'numeric', $hidden),
      'longitude' => array('Longitude', 'numeric', $hidden),
      'altitude' => array('Altitude', 'numeric', array('unite' => 'm') + $hidden),
      'heading' => array('Cap', 'numeric', array('unite' => '°') + $hidden),
      'position_date' => array('Date de la position', 'string', $hidden),
      'home_distance' => array('Distance de la maison', 'numeric', array('unite' => 'km')),
      'at_home' => array('À la maison', 'binary', array('history' => 1)),
      'outside_temp' => array('Température extérieure', 'numeric', array('unite' => '°C', 'generic' => 'TEMPERATURE')),
      'daylight' => array('Jour', 'binary', $hidden),
      'alarm' => array('Alarme active', 'binary', $hidden),
      'alerts' => array('Alertes', 'numeric', array()),
      'alerts_list' => array('Liste des alertes', 'string', $hidden),
      'maintenance_km' => array('Entretien dans (km)', 'numeric', array('unite' => 'km')),
      'maintenance_days' => array('Entretien dans (jours)', 'numeric', array('unite' => 'j')),
      'inspection_date' => array('Prochain contrôle technique', 'string', array()),
      'inspection_days' => array('Contrôle technique dans (jours)', 'numeric', array('unite' => 'j')),
      'trip_distance' => array('Dernier trajet : distance', 'numeric', array('unite' => 'km')),
      'trip_duration' => array('Dernier trajet : durée', 'numeric', array('unite' => 'min')),
      'trip_energy' => array('Dernier trajet : énergie', 'numeric', array('unite' => 'kWh')),
      'trip_consumption' => array('Dernier trajet : consommation', 'numeric', array('unite' => 'kWh/100km')),
      'trip_avg_speed' => array('Dernier trajet : vitesse moyenne', 'numeric', array('unite' => 'km/h') + $hidden),
      'trip_max_speed' => array('Dernier trajet : vitesse maximale', 'numeric', array('unite' => 'km/h') + $hidden),
      'trip_start' => array('Dernier trajet : départ', 'string', $hidden),
      'trip_end' => array('Dernier trajet : arrivée', 'string', $hidden),
      'last_charge_energy' => array('Dernière recharge : énergie', 'numeric', array('unite' => 'kWh')),
      'last_charge_cost' => array('Dernière recharge : coût', 'numeric', array('unite' => '€')),
      'month_distance' => array('Distance du mois', 'numeric', array('unite' => 'km')),
      'month_cost' => array('Coût des recharges du mois', 'numeric', array('unite' => '€')),
      'month_home_energy' => array('Recharges à la maison du mois : énergie', 'numeric', array('unite' => 'kWh')),
      'month_home_cost' => array('Recharges à la maison du mois : coût', 'numeric', array('unite' => '€')),
      'year_cost' => array('Coût des recharges de l\'année', 'numeric', array('unite' => '€')),
      'year_home_energy' => array('Recharges à la maison de l\'année : énergie', 'numeric', array('unite' => 'kWh')),
      'year_home_cost' => array('Recharges à la maison de l\'année : coût', 'numeric', array('unite' => '€')),
      'privacy' => array('Mode privé', 'binary', $hidden),
      'online' => array('Données disponibles', 'binary', $hidden),
      'remote_state' => array('Commandes à distance actives', 'binary', $hidden),
      'command_status' => array('Dernière commande', 'string', array()),
      'updated_at' => array('Dernière mise à jour', 'string', array()),
    );
  }

  public static function actionDefinitions() {
    return array(
      'refresh' => array('Rafraîchir', 'other', array()),
      'wakeup' => array('Réveiller le véhicule', 'other', array()),
      'charge_start' => array('Démarrer la charge', 'other', array()),
      'charge_stop' => array('Arrêter la charge', 'other', array()),
      'charge_start_time_set' => array('Programmer la charge', 'message', array('visible' => 0)),
      'charge_limit_set' => array('Régler la limite de charge', 'slider', array('min' => 50, 'max' => 100, 'step' => 5, 'value' => 'charge_limit')),
      'offpeak_stop_on' => array('Arrêter la charge en fin d\'heures creuses', 'other', array()),
      'offpeak_stop_off' => array('Annuler l\'arrêt en fin d\'heures creuses', 'other', array()),
      'charge_daily' => array('Charge limitée (véhicule)', 'other', array('visible' => 0)),
      'charge_trip' => array('Charge complète (véhicule)', 'other', array('visible' => 0)),
      'precond_start' => array('Démarrer la climatisation', 'other', array()),
      'precond_stop' => array('Arrêter la climatisation', 'other', array()),
      'lock' => array('Verrouiller', 'other', array()),
      'unlock' => array('Déverrouiller', 'other', array('confirm' => 1)),
      'lights' => array('Allumer les feux', 'other', array()),
      'horn' => array('Klaxonner', 'other', array('visible' => 0, 'confirm' => 1)),
    );
  }

  /** Informations de l'équipement du compte de recharge, calculées par le démon (evcnet.py, summary). */
  public static function serviceDefinitions() {
    $hidden = array('visible' => 0);
    $kwh = array('unite' => 'kWh');
    $euro = array('unite' => '€');
    return array(
      'service_connected' => array('Compte connecté', 'binary', array()),
      'service_synced' => array('Dernier relevé', 'string', array()),
      'now_charging' => array('Recharge en cours', 'binary', array()),
      'now_start' => array('Recharge en cours : début', 'string', $hidden),
      'now_duration' => array('Recharge en cours : durée', 'numeric', array('unite' => 'min') + $hidden),
      'now_energy' => array('Recharge en cours : énergie', 'numeric', $kwh + $hidden),
      'now_place' => array('Recharge en cours : lieu', 'string', $hidden),
      'last_date' => array('Dernière recharge : date', 'string', array()),
      'last_duration' => array('Dernière recharge : durée', 'numeric', array('unite' => 'min')),
      'last_energy' => array('Dernière recharge : énergie', 'numeric', $kwh),
      'last_cost' => array('Dernière recharge : coût', 'numeric', $euro),
      'last_price' => array('Dernière recharge : prix du kWh (TTC)', 'numeric', array('unite' => '€/kWh')),
      'last_place' => array('Dernière recharge : lieu', 'string', array()),
      'this_month_count' => array('Ce mois : recharges', 'numeric', array()),
      'this_month_energy' => array('Ce mois : énergie', 'numeric', $kwh + array('history' => 1)),
      'this_month_cost' => array('Ce mois : coût', 'numeric', $euro + array('history' => 1)),
      'prev_month_count' => array('Mois dernier : recharges', 'numeric', $hidden),
      'prev_month_energy' => array('Mois dernier : énergie', 'numeric', $kwh + $hidden),
      'prev_month_cost' => array('Mois dernier : coût', 'numeric', $euro + $hidden),
      'this_year_count' => array('Cette année : recharges', 'numeric', $hidden),
      'this_year_energy' => array('Cette année : énergie', 'numeric', $kwh),
      'this_year_cost' => array('Cette année : coût', 'numeric', $euro),
      'total_count' => array('Total : recharges', 'numeric', $hidden),
      'total_energy' => array('Total : énergie', 'numeric', $kwh + $hidden),
      'total_cost' => array('Total : coût', 'numeric', $euro + $hidden),
    );
  }

  public static function serviceActions() {
    return array('refresh' => array('Relever les recharges', 'other', array()));
  }

  /** Explication de chaque commande, affichée dans l'onglet Commandes et reprise dans docs/fr_FR/commandes.md. */
  public static function helps() {
    return array(
      'battery_level' => __('Niveau de la grande batterie, celle qui fait rouler la voiture.', __FILE__),
      'autonomy' => __('Distance que la voiture pense pouvoir encore parcourir.', __FILE__),
      'battery_energy' => __('Énergie qui reste dans la grande batterie.', __FILE__),
      'battery_capacity' => __('Énergie que peut contenir la grande batterie, selon Peugeot.', __FILE__),
      'battery_soh' => __('Usure de la grande batterie : 100 % quand elle est neuve, puis la valeur baisse lentement avec les années.', __FILE__),
      'battery_resistance' => __('Autre mesure de l\'usure de la grande batterie, donnée par Peugeot. La santé de la batterie est plus parlante.', __FILE__),
      'battery_12v' => __('Niveau de la petite batterie, celle des portes et de l\'électronique. Trop basse, la voiture ne répond plus à distance.', __FILE__),
      'plugged' => __('1 si le câble de charge est branché à la voiture, même si elle ne charge pas.', __FILE__),
      'charging' => __('1 si la voiture est en train de charger.', __FILE__),
      'charge_start' => __('Lance la charge tout de suite. Le câble doit être branché.', __FILE__),
      'charge_stop' => __('Arrête la charge. La voiture passe en charge différée : si elle reste branchée, elle reprendra à l\'heure différée.', __FILE__),
      'charging_status' => __('État en clair : en charge, terminée, arrêtée, inactive ou en échec.', __FILE__),
      'charging_mode' => __('Lente sur une prise ou une borne classique, rapide sur une borne à courant continu.', __FILE__),
      'charge_complete' => __('1 quand la charge est finie ou que la limite choisie est atteinte. Revient à 0 quand vous débranchez ou à la charge suivante.', __FILE__),
      'charging_rate' => __('Kilomètres d\'autonomie gagnés par heure de charge.', __FILE__),
      'charging_remaining' => __('Temps estimé par la voiture avant la charge complète. Il ne tient pas compte de la limite choisie dans Jeedom.', __FILE__),
      'charging_end' => __('Date et heure prévues de la fin de la charge.', __FILE__),
      'charge_start_time' => __('Heure réglée dans la voiture. Elle est donnée même prise débranchée : regardez Charge programmée pour savoir si la charge partira.', __FILE__),
      'charge_scheduled' => __('1 si la prise est branchée et que la voiture attend l\'heure réglée pour charger toute seule.', __FILE__),
      'charge_plan' => __('La même chose en clair : programmée à 22:30, prise non branchée, en charge, charge terminée, ou départ non confirmé.', __FILE__),
      'charge_start_time_set' => __('Change l\'heure de la charge différée. Écrivez l\'heure dans le message, par exemple 22:30.', __FILE__),
      'charge_limit' => __('Niveau auquel Jeedom arrêtera la charge. 100 % : pas de limite.', __FILE__),
      'charge_limit_set' => __('Choisit ce niveau. Jeedom doit rester allumé, et la charge peut le dépasser de quelques pour cent.', __FILE__),
      'offpeak_stop' => __('1 si Jeedom doit arrêter la charge à la fin des prochaines heures creuses.', __FILE__),
      'offpeak_stop_at' => __('Date et heure de cet arrêt.', __FILE__),
      'offpeak_stop_on' => __('Demande l\'arrêt de la charge à la fin des prochaines heures creuses. Ne sert qu\'une fois.', __FILE__),
      'offpeak_stop_off' => __('Annule cette demande : la charge continuera normalement.', __FILE__),
      'charging_type' => __('Limite de charge gérée par la voiture elle-même, si votre modèle la propose.', __FILE__),
      'charge_daily' => __('Demande à la voiture sa charge limitée, pour les trajets de tous les jours. Certains modèles ne la proposent pas.', __FILE__),
      'charge_trip' => __('Demande à la voiture une charge complète, avant un long trajet. Certains modèles ne la proposent pas.', __FILE__),
      'last_charge_energy' => __('Énergie prise par la dernière recharge, pertes comprises. Mesurée si vous avez choisi le compteur de la prise, sinon estimée.', __FILE__),
      'last_charge_cost' => __('Prix de la dernière recharge : facturé par le service, ou calculé avec vos tarifs.', __FILE__),
      'month_cost' => __('Total des recharges depuis le début du mois, à la maison et ailleurs.', __FILE__),
      'month_home_energy' => __('Énergie rechargée à la maison depuis le début du mois.', __FILE__),
      'month_home_cost' => __('Part du coût du mois rechargée à la maison.', __FILE__),
      'year_cost' => __('Total des recharges depuis le 1er janvier, à la maison et ailleurs.', __FILE__),
      'year_home_energy' => __('Énergie rechargée à la maison depuis le 1er janvier.', __FILE__),
      'year_home_cost' => __('Part du coût de l\'année rechargée à la maison.', __FILE__),
      'precond' => __('1 si la climatisation lancée à distance tourne.', __FILE__),
      'precond_start' => __('Chauffe ou refroidit l\'habitacle avant le départ. La voiture doit être à l\'arrêt, verrouillée et assez chargée.', __FILE__),
      'precond_stop' => __('Arrête la climatisation lancée à distance.', __FILE__),
      'precond_status' => __('État en clair : en marche, arrêtée, terminée ou en échec.', __FILE__),
      'precond_programs' => __('Horaires de climatisation enregistrés dans la voiture ou l\'application Peugeot.', __FILE__),
      'outside_temp' => __('Température mesurée par la voiture. Elle date de sa dernière mise à jour.', __FILE__),
      'locked' => __('1 si toutes les portes sont verrouillées.', __FILE__),
      'lock' => __('Verrouille les portes à distance.', __FILE__),
      'unlock' => __('Déverrouille les portes à distance, après confirmation. Attention : la voiture reste ouverte.', __FILE__),
      'alarm' => __('1 si l\'alarme de la voiture est activée.', __FILE__),
      'doors_open' => __('Nombre de portes ouvertes, coffre compris. 0 : tout est fermé.', __FILE__),
      'door_driver' => __('1 si la porte du conducteur est ouverte.', __FILE__),
      'door_passenger' => __('1 si la porte du passager avant est ouverte.', __FILE__),
      'door_rear_left' => __('1 si la porte arrière gauche est ouverte.', __FILE__),
      'door_rear_right' => __('1 si la porte arrière droite est ouverte.', __FILE__),
      'door_trunk' => __('1 si le coffre est ouvert.', __FILE__),
      'door_rear_window' => __('1 si la vitre du hayon est ouverte.', __FILE__),
      'door_roof_window' => __('1 si le toit ouvrant est ouvert.', __FILE__),
      'lights' => __('Allume les feux une dizaine de secondes, pour retrouver la voiture.', __FILE__),
      'horn' => __('Donne deux coups de klaxon, après confirmation.', __FILE__),
      'daylight' => __('1 si le capteur de la voiture voit la lumière du jour.', __FILE__),
      'mileage' => __('Kilométrage total affiché au compteur.', __FILE__),
      'month_distance' => __('Kilomètres parcourus depuis le début du mois.', __FILE__),
      'ignition' => __('1 si le contact est mis.', __FILE__),
      'ignition_status' => __('État en clair du contact : démarré, arrêté ou libre.', __FILE__),
      'moving' => __('1 si la voiture roule.', __FILE__),
      'speed' => __('Vitesse au moment du dernier relevé, pas en direct.', __FILE__),
      'driving_mode' => __('Mode de conduite choisi, tel que Peugeot l\'envoie.', __FILE__),
      'belt_driver' => __('1 si la voiture signale un oubli de la ceinture du conducteur.', __FILE__),
      'belt_passenger' => __('1 si la voiture signale un oubli de la ceinture du passager.', __FILE__),
      'trip_distance' => __('Distance du dernier trajet terminé.', __FILE__),
      'trip_duration' => __('Durée du dernier trajet terminé.', __FILE__),
      'trip_energy' => __('Énergie consommée pendant ce trajet.', __FILE__),
      'trip_consumption' => __('Consommation de ce trajet, ramenée à 100 km.', __FILE__),
      'trip_avg_speed' => __('Distance de ce trajet divisée par sa durée.', __FILE__),
      'trip_max_speed' => __('Vitesse la plus haute atteinte pendant ce trajet.', __FILE__),
      'trip_start' => __('Date et heure de départ de ce trajet.', __FILE__),
      'trip_end' => __('Date et heure d\'arrivée de ce trajet.', __FILE__),
      'home_distance' => __('Distance à vol d\'oiseau entre la voiture et la maison.', __FILE__),
      'at_home' => __('1 si la voiture est dans le rayon du domicile choisi dans la configuration.', __FILE__),
      'position' => __('Latitude et longitude ensemble, pour les plugins de carte ou de géolocalisation.', __FILE__),
      'latitude' => __('Première moitié de la position GPS.', __FILE__),
      'longitude' => __('Seconde moitié de la position GPS.', __FILE__),
      'altitude' => __('Hauteur au-dessus du niveau de la mer.', __FILE__),
      'heading' => __('Direction vers laquelle la voiture est tournée : 0 au nord, 90 à l\'est, 180 au sud.', __FILE__),
      'position_date' => __('Date et heure auxquelles la voiture a donné cette position.', __FILE__),
      'alerts' => __('Nombre de voyants ou de messages d\'alerte en cours.', __FILE__),
      'alerts_list' => __('Texte de ces alertes.', __FILE__),
      'maintenance_km' => __('Kilomètres restants avant la prochaine révision.', __FILE__),
      'maintenance_days' => __('Jours restants avant la prochaine révision.', __FILE__),
      'inspection_date' => __('Date limite du prochain contrôle technique, calculée d\'après les dates saisies dans l\'équipement.', __FILE__),
      'inspection_days' => __('Jours restants avant cette date limite. Négatif si elle est dépassée.', __FILE__),
      'updated_at' => __('Date des données : c\'est le moment où la voiture les a envoyées, pas celui où Jeedom les a lues.', __FILE__),
      'refresh' => __('Relit ce que Peugeot connaît déjà, sans réveiller la voiture.', __FILE__),
      'wakeup' => __('Demande à la voiture d\'envoyer son état tout de suite. 6 fois par 20 minutes au maximum, pour ménager la batterie 12 V.', __FILE__),
      'command_status' => __('Résultat du dernier ordre envoyé : envoyé, réussi, ou raison de l\'échec. La réponse peut prendre deux minutes.', __FILE__),
      'online' => __('1 si la dernière lecture chez Peugeot a réussi.', __FILE__),
      'remote_state' => __('1 si les commandes à distance sont activées dans le plugin et fonctionnent.', __FILE__),
      'privacy' => __('1 si le mode privé est activé dans la voiture : elle n\'envoie alors plus sa position, ou plus rien.', __FILE__),
      'service_connected' => __('1 si votre compte de recharge est bien connecté.', __FILE__),
      'service_synced' => __('Date du dernier relevé de vos recharges sur le site.', __FILE__),
      'now_charging' => __('1 si une recharge est en cours avec votre carte.', __FILE__),
      'now_start' => __('Début de la recharge en cours.', __FILE__),
      'now_duration' => __('Durée de la recharge en cours.', __FILE__),
      'now_energy' => __('Énergie délivrée jusqu\'ici par la borne.', __FILE__),
      'now_place' => __('Borne utilisée pour la recharge en cours.', __FILE__),
      'last_date' => __('Date de la dernière recharge terminée avec votre carte.', __FILE__),
      'last_duration' => __('Durée de cette recharge.', __FILE__),
      'last_energy' => __('Énergie délivrée par la borne pendant cette recharge.', __FILE__),
      'last_cost' => __('Prix de cette recharge, donné par le site.', __FILE__),
      'last_price' => __('Coût de cette recharge divisé par son énergie. Vide si le site ne donne qu\'un prix hors taxe.', __FILE__),
      'last_place' => __('Borne utilisée pour cette recharge.', __FILE__),
      'this_month_count' => __('Nombre de recharges avec votre carte depuis le début du mois.', __FILE__),
      'this_month_energy' => __('Énergie de ces recharges.', __FILE__),
      'this_month_cost' => __('Coût de ces recharges.', __FILE__),
      'prev_month_count' => __('Nombre de recharges avec votre carte le mois dernier.', __FILE__),
      'prev_month_energy' => __('Énergie de ces recharges.', __FILE__),
      'prev_month_cost' => __('Coût de ces recharges.', __FILE__),
      'this_year_count' => __('Nombre de recharges avec votre carte depuis le 1er janvier.', __FILE__),
      'this_year_energy' => __('Énergie de ces recharges.', __FILE__),
      'this_year_cost' => __('Coût de ces recharges.', __FILE__),
      'total_count' => __('Nombre de toutes les recharges connues du site.', __FILE__),
      'total_energy' => __('Énergie de toutes ces recharges.', __FILE__),
      'total_cost' => __('Coût de toutes ces recharges.', __FILE__),
    );
  }

  /** Infos et actions regroupées par thème, dans l'ordre des onglets de la page Commandes et de la tuile standard. */
  public static function themes() {
    return array(
      'Batterie' => array('battery_level', 'autonomy', 'battery_energy', 'battery_capacity', 'battery_soh', 'battery_resistance', 'battery_12v'),
      'Charge' => array('plugged', 'charging', 'charge_start', 'charge_stop', 'charging_status', 'charging_mode', 'charging_rate', 'charging_remaining', 'charging_end', 'charge_complete',
        'charge_start_time', 'charge_scheduled', 'charge_plan', 'charge_start_time_set', 'charge_limit', 'charge_limit_set',
        'offpeak_stop', 'offpeak_stop_at', 'offpeak_stop_on', 'offpeak_stop_off', 'charging_type', 'charge_daily', 'charge_trip'),
      'Coûts de recharge' => array('last_charge_energy', 'last_charge_cost', 'month_cost', 'month_home_energy', 'month_home_cost', 'year_cost', 'year_home_energy', 'year_home_cost'),
      'Climatisation' => array('precond', 'precond_start', 'precond_stop', 'precond_status', 'precond_programs', 'outside_temp'),
      'Portes' => array('locked', 'lock', 'unlock', 'alarm', 'doors_open', 'door_driver', 'door_passenger', 'door_rear_left', 'door_rear_right',
        'door_trunk', 'door_rear_window', 'door_roof_window'),
      'Feux et klaxon' => array('lights', 'horn', 'daylight'),
      'Conduite' => array('mileage', 'month_distance', 'ignition', 'ignition_status', 'moving', 'speed', 'driving_mode', 'belt_driver', 'belt_passenger'),
      'Dernier trajet' => array('trip_distance', 'trip_duration', 'trip_energy', 'trip_consumption', 'trip_avg_speed', 'trip_max_speed', 'trip_start', 'trip_end'),
      'Position' => array('home_distance', 'at_home', 'position', 'latitude', 'longitude', 'altitude', 'heading', 'position_date'),
      'Entretien et alertes' => array('alerts', 'alerts_list', 'maintenance_km', 'maintenance_days', 'inspection_date', 'inspection_days'),
      'Recharge en cours' => array('now_charging', 'now_start', 'now_duration', 'now_energy', 'now_place'),
      'Dernière recharge' => array('last_date', 'last_duration', 'last_energy', 'last_cost', 'last_price', 'last_place'),
      'Bilans' => array('this_month_count', 'this_month_energy', 'this_month_cost', 'prev_month_count', 'prev_month_energy', 'prev_month_cost',
        'this_year_count', 'this_year_energy', 'this_year_cost', 'total_count', 'total_energy', 'total_cost'),
      'Liaison' => array('service_connected', 'service_synced', 'updated_at', 'refresh', 'wakeup', 'command_status', 'online', 'remote_state', 'privacy'),
    );
  }

  /**
   * Range les commandes par thème. Avec une liste de nouvelles commandes, seules celles-ci sont placées,
   * à la suite de leur thème : l'ordre choisi par l'utilisateur pour les autres est conservé.
   */
  public function arrange($_new = null) {
    $layout = array_flip(array_merge(...array_values(self::themes())));
    $placed = $waiting = array();
    foreach ($this->getCmd() as $cmd) {
      if (isset($layout[$cmd->getLogicalId()]) && ($_new === null || in_array($cmd->getLogicalId(), $_new))) {
        $waiting[$layout[$cmd->getLogicalId()]] = $cmd;
      } else {
        $placed[] = $cmd;
      }
    }
    ksort($waiting);
    if ($_new === null) {
      $placed = array_merge($waiting, $placed);
    } else {
      foreach ($waiting as $rank => $cmd) {
        $position = 0;
        $best = -1;
        foreach ($placed as $index => $other) {
          $otherRank = isset($layout[$other->getLogicalId()]) ? $layout[$other->getLogicalId()] : -1;
          if ($otherRank < $rank && $otherRank > $best) {
            $best = $otherRank;
            $position = $index + 1;
          }
        }
        array_splice($placed, $position, 0, array($cmd));
      }
    }
    foreach ($placed as $index => $cmd) {
      if ($cmd->getOrder() != $index) {
        $cmd->setOrder($index);
        $cmd->save();
      }
    }
  }

  private function createCommand($_type, $_logicalId, $_definition) {
    list($name, $subType, $options) = $_definition;
    $cmd = new epeugeotCmd();
    $cmd->setEqLogic_id($this->getId());
    $cmd->setLogicalId($_logicalId);
    $cmd->setName(__($name, __FILE__));
    $cmd->setType($_type);
    $cmd->setSubType($subType);
    $cmd->setOrder(1000); // arrange() lui donne ensuite sa place
    $cmd->setIsVisible(isset($options['visible']) ? $options['visible'] : 1);
    if ($_type == 'info') {
      $cmd->setIsHistorized(isset($options['history']) ? 1 : 0);
    }
    if (isset($options['unite'])) {
      $cmd->setUnite($options['unite']);
    }
    if (isset($options['generic'])) {
      $cmd->setGeneric_type($options['generic']);
    }
    if (isset($options['min'])) {
      $cmd->setConfiguration('minValue', $options['min']);
      $cmd->setConfiguration('maxValue', $options['max']);
    }
    if (isset($options['step'])) {
      $cmd->setDisplay('parameters', array('step' => $options['step']));
    }
    if (isset($options['confirm'])) {
      $cmd->setConfiguration('actionConfirm', 1);
    }
    if ($subType == 'message') {
      $cmd->setDisplay('title_disable', 1);
      $cmd->setDisplay('message_placeholder', __('Heure, par exemple 22:30', __FILE__));
    }
    if (isset($options['value'])) {
      $info = $this->getCmd('info', $options['value']);
      if (is_object($info)) {
        $cmd->setValue($info->getId());
      }
    }
    $cmd->save();
    return $cmd;
  }

  /** Crée les actions et la limite de charge. Les commandes existantes, peut-être personnalisées, sont conservées. */
  public function createCommands() {
    if ($this->isWidget()) {
      return;
    }
    $infos = self::infoDefinitions();
    $created = array();
    if (!$this->isService() && !is_object($this->getCmd('info', 'charge_limit'))) {
      $this->createCommand('info', 'charge_limit', $infos['charge_limit']);
      $created[] = 'charge_limit';
    }
    foreach ($this->isService() ? self::serviceActions() : self::actionDefinitions() as $logicalId => $definition) {
      if (!is_object($this->getCmd('action', $logicalId))) {
        $this->createCommand('action', $logicalId, $definition);
        $created[] = $logicalId;
      }
    }
    if (count($created) > 0) {
      $this->arrange($created);
    }
  }

  /** Valeurs reçues du démon : l'historique en est d'abord déduit, puis les informations sont mises à jour. */
  public function updateValues($_values) {
    $old = array();
    foreach (array('mileage', 'battery_level', 'autonomy', 'charging', 'charging_mode', 'latitude', 'longitude', 'updated_at') as $logicalId) {
      $cmd = $this->getCmd('info', $logicalId);
      if (is_object($cmd) && $cmd->execCmd() !== '' && $cmd->execCmd() !== null) {
        $old[$logicalId] = $cmd->execCmd();
      }
    }
    try {
      $_values += epeugeotHistory::track($this, $old, $_values);
    } catch (Throwable $e) {
      // L'historique ne doit jamais empêcher la mise à jour du véhicule
      log::add(__CLASS__, 'error', __('Historique :', __FILE__) . ' ' . $e->getMessage());
    }
    $this->storeValues($_values);
    try {
      // Après l'enregistrement : la lecture qui suit un trajet donne la batterie à l'arrivée
      epeugeotHistory::recoverLevels($this, time() - 86400);
    } catch (Throwable $e) {
      log::add(__CLASS__, 'debug', $e->getMessage());
    }
    if (count(array_intersect(array('charging', 'charging_status', 'battery_level', 'plugged'), array_keys($_values))) > 0) {
      $this->followCharge();
    }
  }

  private function infoValue($_logicalId) {
    $cmd = $this->getCmd('info', $_logicalId);
    $value = is_object($cmd) ? $cmd->execCmd() : null;
    return $value === '' ? null : $value;
  }

  /**
   * Repère la fin d'une charge : annoncée par le véhicule, ou niveau choisi atteint. Le niveau arrive parfois après l'arrêt,
   * la charge reste donc suivie jusqu'à la lecture suivante. Un simple complément près du niveau choisi ne prévient pas de nouveau.
   */
  private function followCharge() {
    $level = $this->infoValue('battery_level');
    if ($level === null || $this->infoValue('charging') === null) {
      return;
    }
    $key = 'chargeWatch' . $this->getId();
    $watched = config::byKey($key, __CLASS__, 0) == 1;
    $target = $this->chargeLimit();
    if ($this->infoValue('charging') == 1) {
      if ($level <= $target - 3) {
        if (!$watched) {
          config::save($key, 1, __CLASS__);
        }
        $this->storeValues(array('charge_complete' => 0));
      }
      return;
    }
    if ($watched && ($level >= $target || $this->infoValue('charging_status') == 'Terminée')) {
      config::save($key, 0, __CLASS__);
      $this->storeValues(array('charge_complete' => 1));
      $autonomy = $this->infoValue('autonomy');
      $this->notify(__('Charge terminée', __FILE__), $this->getName() . ' : ' . __('charge terminée à', __FILE__) . ' ' . $level . ' %'
        . (($target < 100 && $level >= $target) ? ' ' . __('(limite choisie)', __FILE__) : '')
        . ($autonomy === null ? '' : ', ' . $autonomy . ' km ' . __('d\'autonomie', __FILE__)) . '.');
    } elseif ($this->infoValue('plugged') !== null && $this->infoValue('plugged') == 0) {
      if ($watched) {
        config::save($key, 0, __CLASS__); // débranchée avant la fin
      }
      $this->storeValues(array('charge_complete' => 0));
    }
  }

  /** Date saisie au format AAAA-MM-JJ, ou null. */
  private function savedDate($_key) {
    $text = (string) $this->getConfiguration($_key);
    $date = DateTime::createFromFormat('!Y-m-d', $text);
    return ($date && $date->format('Y-m-d') === $text) ? $date : null;
  }

  /** Dernier jour pour passer le prochain contrôle technique (veille de l'anniversaire), ou null si aucune date n'est saisie. */
  public function inspectionDue() {
    $date = $this->savedDate('inspectionDate');
    $years = max(1, min(10, intval($this->getConfiguration('inspectionYears')) ?: 2));
    if ($date === null) {
      // Premier contrôle : dans les quatre ans qui suivent la première mise en circulation
      $date = $this->savedDate('registrationDate');
      $years = 4;
    }
    return $date === null ? null : $date->modify('+' . $years . ' years')->modify('-1 day');
  }

  /** Jours restants avant la date limite. */
  private function inspectionDays($_due) {
    return intval((new DateTime('today'))->diff(new DateTime($_due->format('Y-m-d')))->format('%r%a'));
  }

  public function updateInspection() {
    $due = $this->inspectionDue();
    if ($due !== null) {
      $this->storeValues(array('inspection_date' => $due->format('d/m/Y'), 'inspection_days' => $this->inspectionDays($due)));
    } elseif (is_object($this->getCmd('info', 'inspection_date'))) {
      $this->storeValues(array('inspection_date' => '', 'inspection_days' => '')); // dates effacées
    }
  }

  /** Rappel au délai choisi, puis une semaine avant, puis une fois la date dépassée : un seul message à chaque étape. */
  public function remindInspection() {
    $due = $this->inspectionDue();
    if ($due === null) {
      return;
    }
    $days = $this->inspectionDays($due);
    $notice = intval($this->getConfiguration('inspectionNotice')) ?: 30;
    $stage = $days < 0 ? 3 : ($days <= min(7, $notice) ? 2 : ($days <= $notice ? 1 : 0));
    $key = 'inspectionReminder' . $this->getId();
    $sent = explode('|', (string) config::byKey($key, __CLASS__, ''));
    if ($stage == 0 || ($sent[0] == $due->format('Y-m-d') && isset($sent[1]) && $sent[1] >= $stage)) {
      return;
    }
    $text = $this->getName() . ' : ' . ($days < 0
      ? __('la date limite du contrôle technique est dépassée depuis le', __FILE__) . ' ' . $due->format('d/m/Y') . '.'
      : __('contrôle technique à faire au plus tard le', __FILE__) . ' ' . $due->format('d/m/Y') . ' (' . ($days == 0 ? __('aujourd\'hui', __FILE__) : $days . ' ' . ($days > 1 ? __('jours', __FILE__) : __('jour', __FILE__))) . ').');
    try {
      if (!$this->notify(__('Contrôle technique', __FILE__), $text, true)) {
        message::add(__CLASS__, $text, '', 'inspection' . $this->getId()); // aucune commande choisie : centre de messages de Jeedom
      }
    } catch (Throwable $e) {
      return; // déjà dans le journal : nouvel essai demain
    }
    config::save($key, $due->format('Y-m-d') . '|' . $stage, __CLASS__);
  }

  /**
   * Compteur de la prise choisi dans les réglages, ou null. value : kWh, ou kW si power ; null si la commande n'a pas de valeur.
   */
  public function meter() {
    $id = trim((string) $this->getConfiguration('meterCmd'), "# \t\r\n");
    if ($id === '') {
      return null;
    }
    $cmd = is_numeric($id) ? cmd::byId($id) : null;
    if (!is_object($cmd) || $cmd->getType() != 'info' || $cmd->getSubType() != 'numeric') {
      throw new Exception(__('Compteur de la prise : la commande choisie n\'existe plus, ou n\'est pas une info numérique', __FILE__));
    }
    // Facteur vers kWh ou kW, et puissance ou non. Intensité : prise monophasée de 230 V
    $units = array('kwh' => array(1, false), 'wh' => array(.001, false), 'mwh' => array(1000, false), 'kw' => array(1, true), 'w' => array(.001, true), 'a' => array(.23, true));
    $unit = (string) $this->getConfiguration('meterUnit');
    $unit = strtolower(trim($unit !== '' ? $unit : (string) $cmd->getUnite()));
    if (!isset($units[$unit])) {
      throw new Exception(__('Compteur de la prise : unité inconnue, choisissez ce que la commande mesure', __FILE__));
    }
    $value = $cmd->execCmd();
    return array('cmd' => $cmd, 'factor' => $units[$unit][0], 'power' => $units[$unit][1], 'source' => $id . $unit,
      'value' => is_numeric($value) ? $value * $units[$unit][0] : null);
  }

  /** Envoie un message par la commande choisie dans les réglages du véhicule. Retourne false si aucune n'est choisie. */
  public function notify($_title, $_message, $_strict = false) {
    $id = trim((string) $this->getConfiguration('notifyCmd'), "# \t\r\n");
    if ($id === '') {
      return false;
    }
    try {
      $cmd = is_numeric($id) ? cmd::byId($id) : null;
      if (!is_object($cmd) || $cmd->getType() != 'action' || $cmd->getSubType() != 'message') {
        throw new Exception(__('la commande choisie n\'existe plus, ou n\'envoie pas de message', __FILE__));
      }
      $cmd->execCmd(array('title' => $_title, 'message' => $_message));
    } catch (Throwable $e) {
      // Une notification en échec ne doit pas empêcher la mise à jour du véhicule
      log::add(__CLASS__, 'error', __('Notification :', __FILE__) . ' ' . $e->getMessage());
      if ($_strict) {
        throw new Exception(__('Notification :', __FILE__) . ' ' . $e->getMessage());
      }
    }
    return true;
  }

  public function storeValues($_values) {
    $definitions = $this->isService() ? self::serviceDefinitions() : self::infoDefinitions();
    $created = array();
    foreach ($_values as $logicalId => $value) {
      if (!isset($definitions[$logicalId])) {
        continue;
      }
      if (!is_object($this->getCmd('info', $logicalId))) {
        $this->createCommand('info', $logicalId, $definitions[$logicalId]);
        $created[] = $logicalId;
      }
      $this->checkAndUpdateCmd($logicalId, $value);
    }
    if (count($created) > 0) {
      $this->arrange($created);
      $this->refreshWidget();
    }
  }

  /* ---------------------------------- Tuile --------------------------------- */

  public function toHtml($_version = 'dashboard') {
    if ($this->isWidget()) {
      return $this->widgetHtml($_version);
    }
    if ($this->isService() || $this->getConfiguration('widgetStandard', 0) == 1) {
      return parent::toHtml($_version);
    }
    $replace = $this->preToHtml($_version);
    if (!is_array($replace)) {
      return $replace;
    }
    $html = $this->renderTile($_version, $replace, $this->tileData(), 'epeugeot');
    if (strpos($_version, 'mobile') !== false) {
      // Sur téléphone, la photo ouvre le panneau mobile : Jeedom charge lui-même les liens de cette forme
      $html = str_replace('class="epPhoto" href="index.php?v=d&m=epeugeot&p=panel&eq_id=' . $this->getId() . '"',
        'class="epPhoto link" href="#" data-page="panel" data-plugin="epeugeot" data-option="' . $this->getId() . '" data-title="' . __('Trajets et recharges', __FILE__) . '"', $html);
    }
    return $html;
  }

  /** Seules informations envoyées aux pages par la tuile et les widgets : la position du véhicule n'en fait pas partie. */
  const TILE_INFOS = array('battery_level', 'autonomy', 'charging', 'charging_rate', 'charging_remaining', 'charging_end', 'charge_scheduled', 'charge_plan', 'charge_limit', 'plugged',
    'offpeak_stop', 'offpeak_stop_at', 'moving', 'ignition', 'speed', 'locked', 'doors_open', 'alerts', 'precond', 'outside_temp', 'at_home', 'home_distance',
    'mileage', 'command_status', 'updated_at', 'online');
  const WIDGET_INFOS = array('battery_level', 'autonomy', 'charging', 'charging_rate', 'charging_remaining', 'charging_end', 'charge_scheduled', 'charge_plan', 'charge_limit', 'plugged', 'offpeak_stop',
    'offpeak_stop_at', 'moving', 'locked', 'precond', 'outside_temp', 'at_home', 'home_distance', 'command_status', 'month_cost', 'month_home_cost');
  const FULL_INFOS = array('charging_status', 'charge_start_time', 'battery_energy', 'battery_soh', 'battery_12v', 'last_charge_energy',
    'last_charge_cost', 'doors_open', 'door_driver', 'door_passenger', 'door_rear_left', 'door_rear_right', 'door_trunk', 'door_rear_window', 'door_roof_window',
    'alarm', 'ignition', 'mileage', 'month_distance', 'speed', 'trip_distance', 'trip_duration', 'trip_consumption', 'month_home_energy', 'year_cost',
    'year_home_cost', 'alerts', 'alerts_list', 'maintenance_km', 'maintenance_days', 'inspection_date', 'inspection_days', 'updated_at', 'online');
  /** Le widget Bilans relit ses chiffres quand une de ces informations change */
  const REPORT_INFOS = array('month_distance', 'month_cost', 'month_home_cost', 'month_home_energy', 'year_cost');
  const WIDGET_ACTIONS = array('charge_start', 'charge_stop', 'offpeak_stop_on', 'offpeak_stop_off', 'precond_start', 'precond_stop');

  /** Commandes de chaque élément masquable d'un widget */
  const PART_ACTIONS = array('b_charge' => array('charge_start', 'charge_stop'), 'b_precond' => array('precond_start', 'precond_stop'), 'b_lock' => array('lock'),
    'b_unlock' => array('unlock'), 'b_lights' => array('lights'), 'b_horn' => array('horn'), 'b_wakeup' => array('wakeup'), 'b_refresh' => array('refresh'),
    'limit' => array('charge_limit_set'), 'timer' => array('charge_start_time_set'), 'offpeak' => array('offpeak_stop_on', 'offpeak_stop_off'));

  /** Valeurs et commandes du véhicule, pour la tuile et les widgets. */
  private function tileData($_infos = self::TILE_INFOS, $_actions = null) {
    $picture = $this->getConfiguration('picture');
    $data = array(
      'infos' => array(),
      'actions' => array(),
      'picture' => ($this->getConfiguration('hidePicture', 0) != 1 && is_string($picture) && strpos($picture, 'https://') === 0) ? $picture : '',
    );
    $data['offpeak'] = epeugeotHistory::nextOffPeakEnd(time()) !== null;
    foreach ($this->getCmd() as $cmd) {
      if ($cmd->getType() == 'info') {
        if (!in_array($cmd->getLogicalId(), $_infos)) {
          continue;
        }
        $data['infos'][$cmd->getLogicalId()] = array('id' => $cmd->getId(), 'value' => $cmd->execCmd());
      } elseif ($cmd->getIsVisible() == 1 && ($_actions === null || in_array($cmd->getLogicalId(), $_actions))) {
        $data['actions'][$cmd->getLogicalId()] = $cmd->getId();
      }
    }
    return $data;
  }

  private function renderTile($_version, $_replace, $_data, $_template) {
    // Textes venant de Peugeot : aucun caractère HTML ne doit passer dans le script
    $_replace['#ep_data#'] = json_encode($_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    // Le coeur ne traduit pas les modèles des plugins : sans cela, les accolades {{ }} s'affichent
    $template = translate::exec(getTemplate('core', 'dashboard', $_template, __CLASS__), 'plugins/epeugeot/core/template/dashboard/' . $_template . '.html');
    return $this->postToHtml($_version, template_replace($_replace, $template));
  }
}

class epeugeotCmd extends cmd {
  public function dontRemoveCmd() {
    return true;
  }

  public function execute($_options = array()) {
    if ($this->getType() != 'action') {
      return;
    }
    $eqLogic = $this->getEqLogic();
    $logicalId = $this->getLogicalId();
    if ($eqLogic->isService()) {
      epeugeot::request(array('action' => 'evc_sync'), 180);
      return;
    }
    if ($logicalId == 'charge_limit_set') {
      $limit = isset($_options['slider']) ? intval($_options['slider']) : 100;
      $eqLogic->setConfiguration('chargeLimit', max(50, min(100, $limit)));
      $eqLogic->save();
      return;
    }
    if ($logicalId == 'offpeak_stop_on' || $logicalId == 'offpeak_stop_off') {
      $eqLogic->offpeakStop($logicalId == 'offpeak_stop_on');
      return;
    }
    epeugeot::request(array(
      'action' => 'command',
      'vin' => $eqLogic->getLogicalId(),
      'cmd' => $logicalId,
      'value' => isset($_options['message']) ? $_options['message'] : null,
    ));
  }
}
