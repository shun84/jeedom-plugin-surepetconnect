<?php
/*
 * Plugin Sure Petcare pour Jeedom
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/../../core/php/surepetconnectApi.php';

/**
 * Un équipement par appareil (Hub, chatière, Felaqua) et par animal, créés par « Synchroniser ».
 * Une seule lecture du cloud (/me/start) sert à tous les équipements.
 */
class surepetconnect extends eqLogic {
  public static $_widgetPossibility = array('custom' => true, 'custom::layout' => false);

  /** Mot de passe et jeton chiffrés dans la base Jeedom. */
  public static $_encryptConfigKey = array('password', 'token');

  /** product_id Sure Petcare => type d'équipement */
  const PRODUCTS = array(1 => 'hub', 3 => 'flap', 6 => 'flap', 8 => 'felaqua');
  const PRODUCT_NAMES = array(
    1 => 'Hub', 2 => 'Répéteur', 3 => 'Pet Door Connect', 4 => 'Distributeur Connect', 5 => 'Programmateur',
    6 => 'Chatière Connect', 7 => 'Distributeur Lite', 8 => 'Felaqua Connect'
  );
  const TYPE_NAMES = array('hub' => 'Hub', 'flap' => 'Chatière', 'felaqua' => 'Felaqua', 'pet' => 'Animal');

  /** Verrouillage (status.locking.mode) */
  const LOCK_STATES = array(0 => 'Ouverte', 1 => 'Sortie bloquée', 2 => 'Entrée bloquée', 3 => 'Fermée', 4 => 'Couvre-feu');
  const LOCK_ORDERS = array('unlock' => 0, 'lockIn' => 1, 'lockOut' => 2, 'lockAll' => 3);
  const POSITIONS = array(1 => 'Dedans', 2 => 'Dehors');

  /** Après un refus des identifiants, pas de nouvel essai avant ce délai (évite un blocage du compte). */
  const AUTH_RETRY = 1800;
  /** Un verrouillage envoyé est gardé tant que le Hub ne l'a pas appliqué (le cloud renvoie l'ancien état). */
  const LOCK_PENDING = 120;

  /** Commandes par type : [logicalId, nom, type, sous-type, options] */
  const CMDS = array(
    'hub' => array(
      array('online', 'Connecté', 'info', 'binary', array('history' => 1)),
    ),
    'flap' => array(
      array('online', 'Connecté', 'info', 'binary', array('history' => 1)),
      array('lockState', 'Verrouillage', 'info', 'string', array('history' => 1)),
      array('lockMode', 'Mode de verrouillage', 'info', 'numeric', array('visible' => 0)),
      array('curfew', 'Couvre-feu actif', 'info', 'binary', array()),
      array('curfewTime', 'Horaires du couvre-feu', 'info', 'string', array()),
      array('battery', 'Batterie', 'info', 'numeric', array('unit' => '%', 'history' => 1, 'generic' => 'BATTERY')),
      array('voltage', 'Tension des piles', 'info', 'numeric', array('unit' => 'V', 'history' => 1, 'visible' => 0)),
      array('rssi', 'Signal', 'info', 'numeric', array('unit' => 'dBm', 'visible' => 0)),
      array('unlock', 'Ouvrir', 'action', 'other', array('value' => 'lockState')),
      array('lockIn', 'Bloquer la sortie', 'action', 'other', array('value' => 'lockState')),
      array('lockOut', 'Bloquer l\'entrée', 'action', 'other', array('value' => 'lockState')),
      array('lockAll', 'Fermer', 'action', 'other', array('value' => 'lockState')),
    ),
    'felaqua' => array(
      array('online', 'Connecté', 'info', 'binary', array('history' => 1)),
      array('water', 'Eau restante', 'info', 'numeric', array('unit' => 'ml', 'history' => 1)),
      array('lastDrink', 'Dernière gorgée', 'info', 'numeric', array('unit' => 'ml', 'history' => 1)),
      array('lastDrinkDate', 'Heure de la dernière gorgée', 'info', 'string', array()),
      array('battery', 'Batterie', 'info', 'numeric', array('unit' => '%', 'history' => 1, 'generic' => 'BATTERY')),
      array('voltage', 'Tension des piles', 'info', 'numeric', array('unit' => 'V', 'history' => 1, 'visible' => 0)),
      array('rssi', 'Signal', 'info', 'numeric', array('unit' => 'dBm', 'visible' => 0)),
    ),
    'pet' => array(
      array('inside', 'Présent', 'info', 'binary', array('history' => 1, 'generic' => 'PRESENCE')),
      array('location', 'Position', 'info', 'string', array()),
      array('since', 'Depuis', 'info', 'string', array()),
      array('lastDrink', 'Dernière boisson', 'info', 'numeric', array('unit' => 'ml', 'history' => 1)),
      array('lastDrinkDate', 'Heure de la dernière boisson', 'info', 'string', array()),
      array('setInside', 'Mettre dedans', 'action', 'other', array('value' => 'location')),
      array('setOutside', 'Mettre dehors', 'action', 'other', array('value' => 'location')),
    ),
  );

  /* ************************* Cloud ************************* */

  public static function api(): surepetconnectApi {
    $clientId = (string) config::byKey('clientId', 'surepetconnect', '');
    if ($clientId === '') {
      // Identifiant d'appareil stable, comme celui d'un téléphone
      $bytes = random_bytes(16);
      $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
      $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);
      $clientId = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
      config::save('clientId', $clientId, 'surepetconnect');
    }
    return new surepetconnectApi(
      config::byKey('email', 'surepetconnect', ''),
      config::byKey('password', 'surepetconnect', ''),
      $clientId,
      config::byKey('token', 'surepetconnect', ''),
      function ($_token) {
        config::save('token', $_token, 'surepetconnect');
      },
      (string) config::byKey('apiurl', 'surepetconnect', '')
    );
  }

  /** Appel au cloud, sauf pendant le délai qui suit un refus des identifiants. */
  private static function call(callable $_function) {
    $blocked = (int) cache::byKey('surepetconnect::authBlocked')->getValue(0);
    if ($blocked > time()) {
      throw new Exception(__('Identifiants Sure Petcare refusés : nouvel essai à', __FILE__) . ' ' . date('H:i', $blocked)
        . ' ' . __('ou dès leur modification dans la configuration du plugin', __FILE__));
    }
    try {
      return $_function(self::api());
    } catch (surepetconnectAuthException $e) {
      cache::set('surepetconnect::authBlocked', time() + self::AUTH_RETRY);
      throw $e;
    }
  }

  /** Nouveaux identifiants : jeton oublié, essai immédiat autorisé. */
  public static function postConfig_email($_value): void {
    self::clearSession();
  }

  public static function postConfig_password($_value): void {
    self::clearSession();
  }

  private static function clearSession(): void {
    config::save('token', '', 'surepetconnect');
    cache::delete('surepetconnect::authBlocked');
  }

  /** Lecture de /me/start, et des événements des foyers qui ont une Felaqua activée. */
  private static function fetch(): array {
    return self::call(function (surepetconnectApi $api) {
      $data = $api->start();
      $timelines = array();
      foreach (eqLogic::byType('surepetconnect', true) as $eqLogic) {
        $household = (int) $eqLogic->getConfiguration('householdId');
        if ($eqLogic->getConfiguration('type') == 'felaqua' && $household > 0 && !isset($timelines[$household])) {
          $timelines[$household] = $api->timeline($household);
        }
      }
      return array('start' => $data, 'timelines' => $timelines);
    });
  }

  /** Toutes les minutes ; lecture selon l'intervalle choisi (2 minutes par défaut). */
  public static function cron(): void {
    $interval = max(1, (int) config::byKey('interval', 'surepetconnect', 2));
    if ((int) date('i') % $interval != 0) {
      return;
    }
    self::refreshAll(false);
  }

  /** Lit le cloud et met à jour tous les équipements. $_throw : erreur remontée (commande Rafraîchir). */
  public static function refreshAll(bool $_throw = true): void {
    if (count(eqLogic::byType('surepetconnect', true)) == 0) {
      return;
    }
    try {
      self::apply(self::fetch());
    } catch (Throwable $e) {
      if (cache::byKey('surepetconnect::offline')->getValue(0) != 1) {
        log::add('surepetconnect', 'warning', $e->getMessage());
        cache::set('surepetconnect::offline', 1);
      }
      if ($_throw) {
        throw $e;
      }
      return;
    }
    if (cache::byKey('surepetconnect::offline')->getValue(0) == 1) {
      log::add('surepetconnect', 'info', __('Sure Petcare de nouveau joignable', __FILE__));
      cache::set('surepetconnect::offline', 0);
    }
  }

  /** Crée les équipements manquants (jamais renommés ni supprimés ensuite), puis les met à jour. */
  public static function sync(): array {
    $all = self::fetch();
    $data = $all['start'];
    $result = array('created' => array(), 'found' => 0, 'unsupported' => array());
    foreach (isset($data['devices']) && is_array($data['devices']) ? $data['devices'] : array() as $device) {
      $product = isset($device['product_id']) ? (int) $device['product_id'] : 0;
      $name = isset($device['name']) && is_string($device['name']) && trim($device['name']) !== '' ? trim($device['name']) : (self::PRODUCT_NAMES[$product] ?? 'Appareil');
      if (!isset(self::PRODUCTS[$product]) || !isset($device['id'])) {
        $result['unsupported'][] = $name . ' (' . (self::PRODUCT_NAMES[$product] ?? 'produit ' . $product) . ')';
        continue;
      }
      $result['found']++;
      $config = array(
        'type' => self::PRODUCTS[$product],
        'sureId' => (int) $device['id'],
        'productId' => $product,
        'productName' => self::PRODUCT_NAMES[$product],
        'householdId' => isset($device['household_id']) ? (int) $device['household_id'] : 0,
        'serial' => isset($device['serial_number']) ? (string) $device['serial_number'] : '',
      );
      if (self::syncOne('device_' . (int) $device['id'], $name, $config)) {
        $result['created'][] = $name;
      }
    }
    foreach (isset($data['pets']) && is_array($data['pets']) ? $data['pets'] : array() as $pet) {
      if (!isset($pet['id'])) {
        continue;
      }
      $result['found']++;
      $name = isset($pet['name']) && is_string($pet['name']) && trim($pet['name']) !== '' ? trim($pet['name']) : 'Animal';
      $config = array(
        'type' => 'pet',
        'productName' => 'Animal',
        'sureId' => (int) $pet['id'],
        'householdId' => isset($pet['household_id']) ? (int) $pet['household_id'] : 0,
        'tagId' => isset($pet['tag_id']) ? (int) $pet['tag_id'] : 0,
        'photo' => isset($pet['photo']['location']) && is_string($pet['photo']['location']) && preg_match('#^https://#', $pet['photo']['location']) ? $pet['photo']['location'] : '',
        'species' => isset($pet['species_id']) ? (int) $pet['species_id'] : 0,
      );
      if (self::syncOne('pet_' . (int) $pet['id'], $name, $config)) {
        $result['created'][] = $name;
      }
    }
    // Les Felaqua viennent peut-être d'être créées : leurs événements n'étaient pas lus
    try {
      self::apply(count($result['created']) > 0 ? self::fetch() : $all);
    } catch (Throwable $e) {
      log::add('surepetconnect', 'warning', $e->getMessage());
    }
    return $result;
  }

  /** Retourne true si l'équipement a été créé. */
  private static function syncOne(string $_logicalId, string $_name, array $_config): bool {
    $eqLogic = self::byLogicalId($_logicalId, 'surepetconnect');
    $created = !is_object($eqLogic);
    if ($created) {
      $eqLogic = new surepetconnect();
      $eqLogic->setEqType_name('surepetconnect');
      $eqLogic->setLogicalId($_logicalId);
      $eqLogic->setName(mb_substr($_name, 0, 120));
      $eqLogic->setIsEnable(1);
      $eqLogic->setIsVisible(1);
    }
    $changed = $created;
    foreach ($_config as $key => $value) {
      if ($eqLogic->getConfiguration($key) !== $value) {
        $eqLogic->setConfiguration($key, $value);
        $changed = true;
      }
    }
    if (!$changed) {
      return false;
    }
    try {
      $eqLogic->save();
    } catch (Throwable $e) {
      if (!$created) {
        throw $e;
      }
      // Nom déjà pris (sans objet parent) : le type est ajouté au nom
      $eqLogic->setName(mb_substr($_name, 0, 100) . ' (' . self::TYPE_NAMES[$_config['type']] . ' ' . $_config['sureId'] . ')');
      $eqLogic->save();
    }
    return $created;
  }

  /** Répartit une lecture entre les équipements activés. */
  public static function apply(array $_all): void {
    $data = $_all['start'];
    foreach (isset($data['devices']) && is_array($data['devices']) ? $data['devices'] : array() as $device) {
      $eqLogic = isset($device['id']) ? self::byLogicalId('device_' . (int) $device['id'], 'surepetconnect') : null;
      if (is_object($eqLogic) && $eqLogic->getIsEnable()) {
        $eqLogic->applyDevice($device);
      }
    }
    foreach (isset($data['pets']) && is_array($data['pets']) ? $data['pets'] : array() as $pet) {
      $eqLogic = isset($pet['id']) ? self::byLogicalId('pet_' . (int) $pet['id'], 'surepetconnect') : null;
      if (is_object($eqLogic) && $eqLogic->getIsEnable()) {
        $eqLogic->applyPet($pet);
      }
    }
    // Felaqua : le niveau d'eau n'est que dans les événements (le plus récent en premier)
    $done = array();
    foreach ($_all['timelines'] as $entries) {
      foreach (is_array($entries) ? $entries : array() as $entry) {
        if (!isset($entry['type']) || !in_array((int) $entry['type'], array(29, 30, 34), true) || !isset($entry['weights'][0]['device_id'], $entry['weights'][0]['frames'][0])) {
          continue;
        }
        $deviceId = (int) $entry['weights'][0]['device_id'];
        if (isset($done[$deviceId])) {
          continue;
        }
        $done[$deviceId] = true;
        $eqLogic = self::byLogicalId('device_' . $deviceId, 'surepetconnect');
        if (is_object($eqLogic) && $eqLogic->getIsEnable() && $eqLogic->getConfiguration('type') == 'felaqua') {
          $eqLogic->applyWater($entry['weights'][0]['frames'][0]);
        }
      }
    }
  }

  /* ************************* Lecture ************************* */

  /** Date ISO du cloud (UTC) en heure de Jeedom, « Y-m-d H:i:s » ; '' si illisible. */
  public static function localDate($_iso): string {
    if (!is_string($_iso) || $_iso === '') {
      return '';
    }
    try {
      $date = new DateTime($_iso, new DateTimeZone('UTC'));
      $date->setTimezone(new DateTimeZone(date_default_timezone_get()));
      return $date->format('Y-m-d H:i:s');
    } catch (Throwable $e) {
      return '';
    }
  }

  /** Niveau des 4 piles AA (tension totale), comme surepy : 1,2 V vide, 1,6 V pleine par pile. */
  public static function batteryLevel(float $_voltage): int {
    return (int) max(0, min(100, round(($_voltage / 4 - 1.2) / 0.4 * 100)));
  }

  public function applyDevice(array $_device): void {
    $status = isset($_device['status']) && is_array($_device['status']) ? $_device['status'] : array();
    $control = isset($_device['control']) && is_array($_device['control']) ? $_device['control'] : array();
    $type = $this->getConfiguration('type');
    if (isset($status['online'])) {
      $this->checkAndUpdateCmd('online', $status['online'] ? 1 : 0);
    }
    if ($type == 'flap' || $type == 'felaqua') {
      if (isset($status['battery']) && is_numeric($status['battery']) && $status['battery'] > 0) {
        $level = self::batteryLevel((float) $status['battery']);
        $this->checkAndUpdateCmd('voltage', round((float) $status['battery'], 2));
        $this->checkAndUpdateCmd('battery', $level);
        $this->batteryStatus($level);
      }
      if (isset($status['signal']['device_rssi']) && is_numeric($status['signal']['device_rssi'])) {
        $this->checkAndUpdateCmd('rssi', round((float) $status['signal']['device_rssi']));
      }
    }
    if ($type == 'flap') {
      if (isset($status['locking']['mode']) && is_numeric($status['locking']['mode'])) {
        $mode = (int) $status['locking']['mode'];
        $pending = $this->getCache('lockPending', null);
        if (is_array($pending) && time() - $pending['time'] < self::LOCK_PENDING && $mode != $pending['mode']) {
          // Ordre pas encore appliqué par le Hub : l'état envoyé reste affiché
        } else {
          $this->setCache('lockPending', null);
          $this->updateLock($mode);
        }
      }
      if (array_key_exists('curfew', $control)) {
        $curfews = is_array($control['curfew']) ? $control['curfew'] : array();
        if (isset($curfews['enabled'])) {
          $curfews = array($curfews);
        }
        $times = array();
        foreach ($curfews as $curfew) {
          if (!empty($curfew['enabled']) && isset($curfew['lock_time'], $curfew['unlock_time'])) {
            $times[] = substr((string) $curfew['lock_time'], 0, 5) . '-' . substr((string) $curfew['unlock_time'], 0, 5);
          }
        }
        $this->checkAndUpdateCmd('curfew', count($times) > 0 ? 1 : 0);
        $this->checkAndUpdateCmd('curfewTime', implode(', ', $times));
      }
    }
  }

  private function updateLock(int $_mode): void {
    $this->checkAndUpdateCmd('lockMode', $_mode);
    $this->checkAndUpdateCmd('lockState', self::LOCK_STATES[$_mode] ?? ('Mode ' . $_mode));
  }

  public function applyPet(array $_pet): void {
    $position = isset($_pet['position']) && is_array($_pet['position']) ? $_pet['position'] : array();
    $where = isset($position['where']) ? (int) $position['where'] : 0;
    if (isset(self::POSITIONS[$where])) {
      $this->checkAndUpdateCmd('inside', $where == 1 ? 1 : 0);
      $this->checkAndUpdateCmd('location', self::POSITIONS[$where]);
      $this->checkAndUpdateCmd('since', self::localDate($position['since'] ?? ''));
    }
    $drinking = isset($_pet['status']['drinking']) && is_array($_pet['status']['drinking']) ? $_pet['status']['drinking'] : array();
    if (isset($drinking['at']) && isset($drinking['change']) && is_array($drinking['change'])) {
      $date = self::localDate($drinking['at']);
      if ($date !== '' && $date !== (string) $this->getCmd('info', 'lastDrinkDate')->execCmd()) {
        $this->checkAndUpdateCmd('lastDrink', round(abs(array_sum(array_filter($drinking['change'], 'is_numeric')))));
        $this->checkAndUpdateCmd('lastDrinkDate', $date);
      }
    }
  }

  /** Dernier événement de la Felaqua : eau restante, et la gorgée si c'en est une (variation négative). */
  public function applyWater(array $_frame): void {
    if (isset($_frame['current_weight']) && is_numeric($_frame['current_weight'])) {
      $this->checkAndUpdateCmd('water', max(0, round((float) $_frame['current_weight'])));
    }
    if (isset($_frame['change']) && is_numeric($_frame['change']) && $_frame['change'] < 0) {
      $date = self::localDate($_frame['updated_at'] ?? '');
      if ($date !== '' && $date !== (string) $this->getCmd('info', 'lastDrinkDate')->execCmd()) {
        $this->checkAndUpdateCmd('lastDrink', round(-(float) $_frame['change']));
        $this->checkAndUpdateCmd('lastDrinkDate', $date);
      }
    }
  }

  /* ************************* Ordres ************************* */

  public function setLock(int $_mode): void {
    if ($this->getConfiguration('type') != 'flap') {
      throw new Exception(__('Cet équipement n\'est pas une chatière', __FILE__));
    }
    log::add('surepetconnect', 'info', $this->getHumanName() . ' : ' . __('verrouillage', __FILE__) . ' « ' . self::LOCK_STATES[$_mode] . ' »');
    $id = (int) $this->getConfiguration('sureId');
    self::call(function (surepetconnectApi $api) use ($id, $_mode) {
      $api->setLock($id, $_mode);
    });
    $this->setCache('lockPending', array('mode' => $_mode, 'time' => time()));
    $this->updateLock($_mode);
  }

  public function setPosition(int $_where): void {
    if ($this->getConfiguration('type') != 'pet') {
      throw new Exception(__('Cet équipement n\'est pas un animal', __FILE__));
    }
    log::add('surepetconnect', 'info', $this->getHumanName() . ' : ' . __('position corrigée', __FILE__) . ' « ' . self::POSITIONS[$_where] . ' »');
    $id = (int) $this->getConfiguration('sureId');
    self::call(function (surepetconnectApi $api) use ($id, $_where) {
      $api->setPosition($id, $_where);
    });
    $this->checkAndUpdateCmd('inside', $_where == 1 ? 1 : 0);
    $this->checkAndUpdateCmd('location', self::POSITIONS[$_where]);
    $this->checkAndUpdateCmd('since', date('Y-m-d H:i:s'));
  }

  /* ************************* Équipement ************************* */

  /** Crée une commande absente ; une commande existante garde son nom et ses réglages. */
  private function ensureCmd(array $_def, int $_order): void {
    list($logicalId, $name, $type, $subType, $options) = $_def;
    $cmd = $this->getCmd(null, $logicalId);
    if (is_object($cmd)) {
      return;
    }
    $cmd = new surepetconnectCmd();
    $cmd->setName($name);
    $cmd->setLogicalId($logicalId);
    $cmd->setEqLogic_id($this->getId());
    $cmd->setType($type);
    $cmd->setSubType($subType);
    $cmd->setOrder($_order);
    $cmd->setGeneric_type($options['generic'] ?? ($type == 'info' ? 'GENERIC_INFO' : 'GENERIC_ACTION'));
    if (isset($options['unit'])) {
      $cmd->setUnite($options['unit']);
    }
    $cmd->setIsHistorized($options['history'] ?? 0);
    $cmd->setIsVisible($options['visible'] ?? 1);
    if (isset($options['value'])) {
      $info = $this->getCmd('info', $options['value']);
      if (is_object($info)) {
        $cmd->setValue($info->getId());
      }
    }
    $cmd->save();
  }

  public function postSave() {
    $type = $this->getConfiguration('type');
    if (!isset(self::CMDS[$type])) {
      return;
    }
    $order = 0;
    foreach (self::CMDS[$type] as $def) {
      $this->ensureCmd($def, $order++);
    }
    $this->ensureCmd(array('refresh', 'Rafraîchir', 'action', 'other', array()), $order);
  }

  /** Widget : animal (position, boisson), chatière (verrouillage), Felaqua (eau), Hub. */
  public function toHtml($_version = 'dashboard') {
    $replace = $this->preToHtml($_version);
    if (!is_array($replace)) {
      return $replace;
    }
    $version = jeedom::versionAlias($_version);
    $data = array(
      'type' => $this->getConfiguration('type'),
      'product' => (string) $this->getConfiguration('productName', ''),
      'photo' => $this->getConfiguration('type') == 'pet' ? (string) $this->getConfiguration('photo', '') : '',
      'info' => array(),
      'actions' => array(),
      'mobile' => $version == 'mobile'
    );
    foreach ($this->getCmd('info') as $cmd) {
      $data['info'][$cmd->getLogicalId()] = array('id' => intval($cmd->getId()), 'value' => $cmd->execCmd(), 'history' => $cmd->getIsHistorized() == 1);
    }
    // Boutons seulement pour un utilisateur autorisé à exécuter
    if ($this->hasRight('x')) {
      foreach ($this->getCmd('action') as $cmd) {
        if ($cmd->getLogicalId() != 'refresh') {
          $data['actions'][$cmd->getLogicalId()] = intval($cmd->getId());
        }
      }
    }
    $id = 'spcW' . $this->getId() . '_' . mt_rand();
    $replace['#cmd#'] = '<div class="spw" id="' . $id . '"></div><script>' . file_get_contents(__DIR__ . '/../../desktop/js/widget.js')
      . "\nsurepetconnectWidget.init(" . json_encode($id) . ', ' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ')</script>';
    $replace['#eqLogic_class#'] = 'eqLogic_layout_default';
    return $this->postToHtml($_version, template_replace($replace, getTemplate('core', $version, 'eqLogic')));
  }
}

class surepetconnectCmd extends cmd {
  public static $_widgetPossibility = array('custom' => false);

  public function execute($_options = array()) {
    $eqLogic = $this->getEqLogic();
    $logicalId = $this->getLogicalId();
    if ($logicalId == 'refresh') {
      surepetconnect::refreshAll(true);
      return;
    }
    if (isset(surepetconnect::LOCK_ORDERS[$logicalId])) {
      $eqLogic->setLock(surepetconnect::LOCK_ORDERS[$logicalId]);
      return;
    }
    if ($logicalId == 'setInside' || $logicalId == 'setOutside') {
      $eqLogic->setPosition($logicalId == 'setInside' ? 1 : 2);
    }
  }
}
