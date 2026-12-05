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

/* Synchroniser : crée les équipements manquants à partir du compte Sure Petcare */
document.querySelector('.eqLogicAction[data-action="sync"]').addEventListener('click', function () {
  jeedomUtils.showAlert({ message: '{{Lecture du compte Sure Petcare…}}', level: 'info' })
  domUtils.ajax({
    type: 'POST',
    url: 'plugins/surepetconnect/core/ajax/surepetconnect.ajax.php',
    data: { action: 'sync' },
    dataType: 'json',
    global: true,
    error: function (error) {
      jeedomUtils.showAlert({ message: error.message, level: 'danger' })
    },
    success: function (data) {
      if (data.state !== 'ok') {
        jeedomUtils.showAlert({ message: data.result, level: 'danger' })
        return
      }
      var r = data.result
      var message = r.found + ' {{élément(s) sur le compte}}, ' + r.created.length + ' {{créé(s)}}'
      if (r.unsupported.length) message += '. {{Non pris en charge :}} ' + r.unsupported.join(', ')
      jeedomUtils.showAlert({ message: message, level: r.unsupported.length ? 'warning' : 'success' })
      if (r.created.length) setTimeout(function () { jeedomUtils.loadPage('index.php?v=d&m=surepetconnect&p=surepetconnect') }, 1500)
    }
  })
})

/* Commandes de l'équipement */
function addCmdToTable(_cmd) {
  if (!isset(_cmd)) {
    _cmd = { configuration: {} }
  }
  if (!isset(_cmd.configuration)) {
    _cmd.configuration = {}
  }
  var tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">'
  tr += '<td class="hidden-xs"><span class="cmdAttr" data-l1key="id"></span></td>'
  tr += '<td>'
  tr += '<div class="input-group">'
  tr += '<input class="cmdAttr form-control input-sm roundedLeft" data-l1key="name" placeholder="{{Nom de la commande}}">'
  tr += '<span class="input-group-btn"><a class="cmdAction btn btn-sm btn-default" data-l1key="chooseIcon" title="{{Choisir une icône}}"><i class="fas fa-icons"></i></a></span>'
  tr += '<span class="cmdAttr input-group-addon roundedRight" data-l1key="display" data-l2key="icon" style="font-size:19px;padding:0 5px 0 0!important;"></span>'
  tr += '</div>'
  tr += '</td>'
  tr += '<td>'
  tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>'
  tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized" checked/>{{Historiser}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="display" data-l2key="invertBinary"/>{{Inverser}}</label> '
  tr += '</td>'
  tr += '<td><span class="cmdAttr" data-l1key="htmlstate"></span></td>'
  tr += '<td>'
  if (is_numeric(_cmd.id)) {
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> '
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>'
  }
  tr += '</td>'
  tr += '</tr>'
  document.querySelector('#table_cmd tbody').insertAdjacentHTML('beforeend', tr)
  var row = document.querySelectorAll('#table_cmd tbody tr').last()
  row.setJeeValues(_cmd, '.cmdAttr')
  jeedom.cmd.changeType(row, init(_cmd.subType))
}
