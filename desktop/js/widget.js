/* Widget Sure Petcare : animal (position, boisson), chatière (verrouillage), Felaqua (eau), Hub */
if (typeof window.surepetconnectWidget !== 'object') {
  window.surepetconnectWidget = (function () {
    var GREEN = '#27AE60'
    var ORANGE = '#E67E22'
    var BLUE = '#1E88E5'
    var GREY = '#7F8C8D'
    var RED = '#E74C3C'
    /* Verrouillage : [libellé, icône, couleur, action] */
    var LOCKS = {
      0: ['Ouverte', 'fa-door-open', GREEN, 'unlock'],
      1: ['Sortie bloquée', 'fa-sign-in-alt', ORANGE, 'lockIn'],
      2: ['Entrée bloquée', 'fa-sign-out-alt', ORANGE, 'lockOut'],
      3: ['Fermée', 'fa-lock', RED, 'lockAll'],
      4: ['Couvre-feu', 'fa-moon', BLUE, '']
    }
    var CONFIRM = {
      lockOut: 'Bloquer l\'entrée : un animal dehors ne pourra plus rentrer. Continuer ?',
      lockAll: 'Fermer la chatière : un animal dehors ne pourra plus rentrer. Continuer ?'
    }
    var STYLE = [
      // Version mobile : le thème jQuery Mobile ne doit pas restyler les boutons
      '.spw button{text-transform:none;text-shadow:none;box-shadow:none;margin:0;min-height:0;font-family:inherit;letter-spacing:normal;box-sizing:border-box}',
      '.spw{width:100%;padding:4px 8px 8px;box-sizing:border-box;text-align:left}',
      '.spw-top{display:flex;align-items:center;gap:10px}',
      '.spw-icon{flex:none;width:52px;height:52px;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.4em;background-size:cover;background-position:center;box-sizing:border-box}',
      '.spw-photo{border:3px solid}',
      '.spw-info{flex:1;min-width:0}',
      '.spw-state{font-size:1.25em;line-height:1.2}',
      '.spw-sub{font-size:.78em;opacity:.75;margin-top:2px}',
      '.spw-badge{display:inline-block;font-size:.72em;padding:1px 7px;border-radius:10px;margin:3px 4px 0 0;background:rgba(128,128,128,.22)}',
      '.spw-rows{margin-top:10px;font-size:.85em}',
      '.spw-row{display:flex;justify-content:space-between;gap:8px;padding:2px 0}',
      '.spw-row span:first-child{opacity:.75}',
      '.spw-bar{height:6px;border-radius:3px;background:rgba(128,128,128,.22);margin-top:6px;overflow:hidden}',
      '.spw-bar>div{height:100%;border-radius:3px;background:' + BLUE + '}',
      '.spw-label{font-size:.75em;opacity:.85;margin-top:10px;margin-bottom:3px}',
      '.spw button{border:0;border-radius:8px;cursor:pointer;color:inherit;background:rgba(128,128,128,.18);font-size:.82em;padding:6px 2px}',
      '.spw button:hover{background:rgba(128,128,128,.32)}',
      '.spw button[disabled]{opacity:.45;cursor:default}',
      '.spw .spw-on,.spw button.spw-on[disabled]{color:#fff;opacity:1}',
      '.spw-grid{display:grid;grid-template-columns:1fr 1fr;gap:4px}',
      '.spw-grid button{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;padding:6px 3px;font-size:.78em}',
      '.spw-pair{display:flex;gap:4px}.spw-pair button{flex:1}',
      '.spw-msg{margin-top:6px;min-height:1.1em;font-size:.78em;overflow-wrap:anywhere}',
      '.spw-msg.spw-err{color:' + RED + '}',
      '.spw-alert{display:inline-block;margin-bottom:6px;font-size:.78em;padding:1px 7px;border-radius:10px;background:' + RED + ';color:#fff}',
      '.spw-off{opacity:.5}'
    ].join('')
    var widgets = {}
    var index = {}
    var ticker = null

    function css() {
      if (document.getElementById('surepetconnectWidgetStyle')) return
      var style = document.createElement('style')
      style.id = 'surepetconnectWidgetStyle'
      style.textContent = STYLE
      document.head.appendChild(style)
    }

    function esc(value) {
      var node = document.createElement('span')
      node.textContent = value === null || value === undefined ? '' : String(value)
      return node.innerHTML
    }

    function num(w, key) {
      var cmd = w.data.info[key]
      var n = cmd ? parseFloat(cmd.value) : NaN
      return isNaN(n) ? null : n
    }

    function text(w, key) {
      var cmd = w.data.info[key]
      return cmd && cmd.value !== null && cmd.value !== undefined ? String(cmd.value) : ''
    }

    /* Valeur historisée cliquable ; une seule bulle (pas de bulle imbriquée) */
    function hist(w, key, html, label) {
      var cmd = w.data.info[key]
      if (!cmd || !cmd.history) return html
      return '<span class="history cursor' + (w.data.mobile ? ' cmd' : '') + '" data-type="info" data-cmd_id="' + cmd.id + '" title="' + esc(label ? label + ' · historique' : 'Historique') + '">' + html + '</span>'
    }

    function can(w, action) {
      return !!(w.data.actions && w.data.actions[action])
    }

    /* « 2026-12-05 14:03:00 » (heure de Jeedom) */
    function parse(value) {
      if (!value) return null
      var d = new Date(String(value).replace(' ', 'T'))
      return isNaN(d.getTime()) ? null : d
    }

    function pad(n) {
      return (n < 10 ? '0' : '') + n
    }

    function clock(d) {
      var today = new Date()
      var hm = pad(d.getHours()) + ':' + pad(d.getMinutes())
      if (d.toDateString() === today.toDateString()) return hm
      var yesterday = new Date(today.getTime() - 86400000)
      if (d.toDateString() === yesterday.toDateString()) return 'hier ' + hm
      return pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + ' ' + hm
    }

    function duration(d) {
      var min = Math.max(0, Math.floor((Date.now() - d.getTime()) / 60000))
      if (min < 1) return 'moins d\'une minute'
      if (min < 60) return min + ' min'
      var h = Math.floor(min / 60)
      if (h < 48) return h + ' h' + (h < 10 && min % 60 ? ' ' + pad(min % 60) : '')
      return Math.floor(h / 24) + ' jours'
    }

    function battery(w) {
      var level = num(w, 'battery')
      if (level === null) return ''
      var icon = level > 75 ? 'fa-battery-full' : level > 50 ? 'fa-battery-three-quarters' : level > 25 ? 'fa-battery-half' : level > 10 ? 'fa-battery-quarter' : 'fa-battery-empty'
      var color = level <= 10 ? RED : level <= 25 ? ORANGE : ''
      return '<div class="spw-row"><span>Piles</span><span' + (color ? ' style="color:' + color + '"' : '') + '>' + hist(w, 'battery', '<i class="fas ' + icon + '"></i> ' + Math.round(level) + ' %', 'Piles') + '</span></div>'
    }

    function drink(w, label) {
      var d = parse(text(w, 'lastDrinkDate'))
      var ml = num(w, 'lastDrink')
      if (!d || ml === null) return ''
      return '<div class="spw-row"><span>' + label + '</span><span title="' + esc(d.toLocaleString()) + '">' + hist(w, 'lastDrink', Math.round(ml) + ' ml', label) + ' · ' + clock(d) + '</span></div>'
    }

    function pet(w) {
      var inside = num(w, 'inside')
      var known = text(w, 'location') !== ''
      var color = !known ? GREY : inside === 1 ? GREEN : ORANGE
      var since = parse(text(w, 'since'))
      var html = '<div class="spw-top">'
      if (w.data.photo) {
        html += '<div class="spw-icon spw-photo" style="border-color:' + color + ';background-image:url(\'' + encodeURI(w.data.photo).replace(/'/g, '%27') + '\')"></div>'
      } else {
        html += '<div class="spw-icon" style="background:' + color + '"><i class="fas fa-cat"></i></div>'
      }
      html += '<div class="spw-info"><div class="spw-state" style="color:' + color + '">'
        + hist(w, 'inside', !known ? 'Position inconnue' : inside === 1 ? '<i class="fas fa-home"></i> À la maison' : '<i class="fas fa-tree"></i> Dehors', 'Présence') + '</div>'
      if (since) html += '<div class="spw-sub" title="' + esc(since.toLocaleString()) + '">depuis ' + duration(since) + ' (' + clock(since) + ')</div>'
      html += '</div></div><div class="spw-rows">' + drink(w, 'Dernière boisson') + '</div>'
      if (can(w, 'setInside') || can(w, 'setOutside')) {
        html += '<div class="spw-label" title="Si la chatière s\'est trompée (passage par une fenêtre...)">Corriger la position</div><div class="spw-pair">'
        ;[['setInside', 1, 'Dedans', GREEN], ['setOutside', 0, 'Dehors', ORANGE]].forEach(function (b) {
          if (!can(w, b[0])) return
          var on = known && inside === b[1]
          html += '<button data-role="none" type="button" data-spw="' + b[0] + '"' + (on ? ' class="spw-on" style="background:' + b[3] + '"' : '') + (on || w.pending ? ' disabled' : '') + '>' + b[2] + '</button>'
        })
        html += '</div>'
      }
      return html
    }

    function flap(w) {
      var mode = num(w, 'lockMode')
      var lock = LOCKS[mode] || ['Inconnu', 'fa-question', GREY, '']
      var html = '<div class="spw-top"><div class="spw-icon" style="background:' + lock[2] + '"><i class="fas ' + lock[1] + '"></i></div><div class="spw-info">'
        + '<div class="spw-state">' + hist(w, 'lockState', esc(text(w, 'lockState') || lock[0]), 'Verrouillage') + '</div>'
      if (num(w, 'curfew') === 1) html += '<span class="spw-badge"><i class="fas fa-moon"></i> Couvre-feu ' + esc(text(w, 'curfewTime')) + '</span>'
      html += '</div></div><div class="spw-rows">' + battery(w) + '</div>'
      var buttons = [0, 1, 2, 3].filter(function (m) { return can(w, LOCKS[m][3]) })
      if (buttons.length) {
        html += '<div class="spw-label">Verrouillage</div><div class="spw-grid">'
        buttons.forEach(function (m) {
          var on = mode === m
          html += '<button data-role="none" type="button" data-spw="' + LOCKS[m][3] + '"' + (on ? ' class="spw-on" style="background:' + LOCKS[m][2] + '"' : '') + (on || w.pending || w.offline ? ' disabled' : '') + '><i class="fas ' + LOCKS[m][1] + '"></i> ' + LOCKS[m][0] + '</button>'
        })
        html += '</div>'
      }
      return html
    }

    function felaqua(w) {
      var water = num(w, 'water')
      var html = '<div class="spw-top"><div class="spw-icon" style="background:' + BLUE + '"><i class="fas fa-tint"></i></div><div class="spw-info">'
        + '<div class="spw-state">' + hist(w, 'water', water === null ? '--' : Math.round(water) + ' ml', 'Eau restante') + '</div><div class="spw-sub">Eau restante</div></div></div>'
      if (water !== null) html += '<div class="spw-bar"><div style="width:' + Math.max(0, Math.min(100, water / 10)) + '%"></div></div>'
      html += '<div class="spw-rows">' + drink(w, 'Dernière gorgée') + battery(w) + '</div>'
      return html
    }

    function hub(w) {
      var online = num(w, 'online') !== 0
      return '<div class="spw-top"><div class="spw-icon" style="background:' + (online ? GREEN : RED) + '"><i class="fas fa-wifi"></i></div><div class="spw-info">'
        + '<div class="spw-state">' + hist(w, 'online', online ? 'Connecté' : 'Hors ligne', 'Connexion') + '</div><div class="spw-sub">' + esc(w.data.product || 'Hub') + '</div></div></div>'
    }

    function render(w) {
      w.offline = w.data.type !== 'pet' && w.data.type !== 'hub' && num(w, 'online') === 0
      var html = ''
      if (w.offline) html += '<span class="spw-alert"><i class="fas fa-unlink"></i> Hors ligne, dernières valeurs connues</span>'
      html += '<div' + (w.offline ? ' class="spw-off"' : '') + '>'
      if (w.data.type === 'pet') html += pet(w)
      else if (w.data.type === 'flap') html += flap(w)
      else if (w.data.type === 'felaqua') html += felaqua(w)
      else html += hub(w)
      html += '<div class="spw-msg' + (w.error ? ' spw-err' : '') + '">' + esc(w.message) + '</div></div>'
      w.root.innerHTML = html
    }

    function send(w, action, label) {
      w.pending = action
      w.message = 'Envoi…'
      w.error = false
      render(w)
      jeedom.cmd.execute({
        id: w.data.actions[action],
        notify: false,
        error: function (error) {
          w.pending = null
          w.message = error && error.message ? String(error.message) : 'Ordre en échec'
          w.error = true
          render(w)
        },
        success: function () {
          w.pending = null
          w.message = label + ' : fait'
          render(w)
        }
      })
    }

    function onClick(w, action) {
      if (w.pending) return
      var labels = {
        unlock: 'Chatière ouverte', lockIn: 'Sortie bloquée', lockOut: 'Entrée bloquée', lockAll: 'Chatière fermée',
        setInside: 'Position : dedans', setOutside: 'Position : dehors'
      }
      var go = function () { send(w, action, labels[action] || action) }
      if (!CONFIRM[action]) return go()
      // Boîte de confirmation de Jeedom ; celle du navigateur sur l'application mobile, qui ne l'a pas
      if (window.jeeDialog && typeof jeeDialog.confirm === 'function') {
        jeeDialog.confirm(CONFIRM[action], function (result) {
          if (result && !w.pending) go()
        })
      } else if (window.confirm(CONFIRM[action])) {
        go()
      }
    }

    function onUpdate(_options) {
      (index[_options.cmd_id] || []).forEach(function (ref) {
        var w = widgets[ref[0]]
        if (!w || !document.body.contains(w.root)) {
          delete widgets[ref[0]]
          return
        }
        w.data.info[ref[1]].value = _options.value
        clearTimeout(w.timer)
        w.timer = setTimeout(function () { render(w) }, 50)
      })
    }

    /* Durées (« depuis 2 h ») recalculées chaque minute */
    function tick() {
      Object.keys(widgets).forEach(function (id) {
        var w = widgets[id]
        if (!document.body.contains(w.root)) {
          delete widgets[id]
        } else if (!w.pending) {
          render(w)
        }
      })
      if (!Object.keys(widgets).length) {
        clearInterval(ticker)
        ticker = null
      }
    }

    function init(_id, _data) {
      css()
      var root = document.getElementById(_id)
      if (!root) return
      var w = { id: _id, root: root, data: _data, timer: null, pending: null, message: '', error: false, offline: false }
      widgets[_id] = w
      root.addEventListener('click', function (event) {
        var el = event.target.closest('button[data-spw]')
        if (!el || el.disabled) return
        event.stopPropagation()
        onClick(w, el.getAttribute('data-spw'))
      })
      Object.keys(_data.info).forEach(function (key) {
        var cmdId = _data.info[key].id
        index[cmdId] = (index[cmdId] || []).filter(function (ref) { return widgets[ref[0]] })
        index[cmdId].push([_id, key])
        if (window.jeedom && jeedom.cmd && jeedom.cmd.addUpdateFunction) jeedom.cmd.addUpdateFunction(cmdId, onUpdate)
      })
      render(w)
      if (!ticker) ticker = setInterval(tick, 60000)
    }

    return { init: init }
  })()
}
