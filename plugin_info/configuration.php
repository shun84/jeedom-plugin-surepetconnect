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
include_file('core', 'authentification', 'php');
if (!isConnect()) {
  include_file('desktop', '404', 'php');
  die();
}
?>
<form class="form-horizontal">
  <fieldset>
    <div class="form-group">
      <label class="col-md-4 control-label">{{E-mail du compte Sure Petcare}}</label>
      <div class="col-md-4">
        <input type="text" autocomplete="off" class="configKey form-control" data-l1key="email" placeholder="adresse@exemple.fr"/>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Mot de passe}}</label>
      <div class="col-md-4">
        <div class="input-group">
          <input type="text" autocomplete="off" class="inputPassword configKey form-control roundedLeft" data-l1key="password"/>
          <span class="input-group-btn">
            <a class="btn btn-default form-control bt_showPass roundedRight"><i class="fas fa-eye"></i></a>
          </span>
        </div>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Lecture toutes les}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Présence des animaux et verrouillage. Le cloud Sure Petcare n'est pas fait pour être interrogé trop souvent.}}"></i></sup>
      </label>
      <div class="col-md-2">
        <select class="configKey form-control" data-l1key="interval">
          <option value="1">{{1 minute}}</option>
          <option value="2">{{2 minutes}}</option>
          <option value="5">{{5 minutes}}</option>
          <option value="10">{{10 minutes}}</option>
        </select>
      </div>
    </div>
    <div class="form-group">
      <div class="col-md-offset-4 col-md-8">
        <span class="help-block">{{Mot de passe chiffré dans Jeedom. Après la sauvegarde, cliquer sur « Synchroniser » dans la page du plugin.}}</span>
      </div>
    </div>
  </fieldset>
</form>
