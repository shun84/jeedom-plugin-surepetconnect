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

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

function surepetconnect_install() {
  config::save('interval', 2, 'surepetconnect');
}

function surepetconnect_update() {
  // Commandes ajoutées par une nouvelle version : créées sans toucher aux existantes
  foreach (eqLogic::byType('surepetconnect') as $eqLogic) {
    try {
      $eqLogic->postSave();
    } catch (Throwable $e) {
      log::add('surepetconnect', 'error', $eqLogic->getHumanName() . ' : ' . $e->getMessage());
    }
  }
}

function surepetconnect_remove() {
  cache::delete('surepetconnect::authBlocked');
  cache::delete('surepetconnect::offline');
}
