/* This file is part of the Jeedom plugin epeugeot.
 * Licensed under the GNU General Public License v3 or later.
 */

/* Permet la réorganisation des commandes dans l'équipement */
$("#table_cmd").sortable({
  axis: "y",
  cursor: "move",
  items: ".cmd",
  placeholder: "ui-state-highlight",
  tolerance: "intersect",
  forcePlaceholderSize: true
})

/* Appelée par Jeedom à l'ouverture d'un équipement : le compte de recharge n'a pas les réglages d'un véhicule */
function printEqLogic(_eqLogic) {
  var isService = epeugeotIsAccount = _eqLogic.logicalId == 'evcnet'
  var isWidget = String(_eqLogic.logicalId).indexOf('widget-') === 0
  $('.epVehicle').toggle(!isService && !isWidget)
  $('.epService').toggle(isService)
  $('.epWidgetForm').toggle(isWidget)
  $('.epNotWidget').toggle(!isWidget)
  $('#div_epeugeotColumns').toggleClass('epSplit', isWidget)
  $('a[href="#commandtab"]').parent().toggle(!isWidget) // un widget n'a pas de commande
  $('#div_epeugeotPreview').empty()
  epeugeotWidgetId = isWidget ? _eqLogic.id : null
  epeugeotProgramsReset(!isService && !isWidget)
  if (isWidget) {
    epeugeotPreview(_eqLogic.configuration)
  }
}

var epeugeotIsAccount = false
var epeugeotWidgetId = null
var epeugeotPreviewCall = 0

/* Aperçu du widget avec les vraies valeurs du véhicule. Ses boutons sont sans effet. */
function epeugeotPreview(_settings) {
  var _type = _settings.widgetType
  var _text = _settings.widgetText
  var hidden = String(_settings.widgetHide || '').split(',')
  $('.epParts').each(function () { $(this).toggle(this.dataset.type == _type) })
  $('.epParts input').each(function () { this.checked = hidden.indexOf(this.value) < 0 })
  $('#div_epeugeotView').toggle(['car', 'strip', 'full'].indexOf(_type) >= 0)
  var call = ++epeugeotPreviewCall
  epeugeotAjax({ action: 'previewWidget', id: epeugeotWidgetId, type: _type, vehicle: _settings.widgetVehicle, text: _text, view: _settings.widgetView, hide: _settings.widgetHide, width: _settings.widgetWidth, height: _settings.widgetHeight }, function (_html) {
    if (call != epeugeotPreviewCall) return
    $('#div_epeugeotPreview').css('background', _text == 'dark' ? '#e8ebf0' : _text == 'theme' ? 'transparent' : '#0b1f3f').html(_html)
    epeugeotFit()
  })
}

/* Réduit l'aperçu si besoin, pour que le widget tienne en entier à l'écran */
function epeugeotFit() {
  var box = document.getElementById('div_epeugeotPreview')
  var stage = document.getElementById('div_epeugeotStage')
  if (box.firstElementChild === null || stage.offsetWidth == 0) return
  box.style.zoom = 1
  box.style.maxWidth = 'none'
  var height = window.innerHeight * (window.innerWidth < 768 ? .4 : 1) - (window.innerWidth < 768 ? 0 : 230)
  var zoom = Math.min(1, stage.clientWidth / box.offsetWidth, Math.max(150, height) / box.offsetHeight)
  box.style.zoom = zoom
  document.getElementById('span_epeugeotZoom').textContent = zoom < .99 ? '{{réduit à}} ' + Math.round(zoom * 100) + ' %' : ''
}

window.addEventListener('resize', epeugeotFit)
// La photo du véhicule change la hauteur du widget une fois chargée
document.getElementById('div_epeugeotPreview').addEventListener('load', epeugeotFit, true)

$('.epPreview').on('change', function () {
  if (epeugeotWidgetId === null) return
  var settings = {}
  $('.epPreview').each(function () { settings[this.dataset.l2key] = $(this).val() })
  epeugeotPreview(settings)
})

/* Cases à cocher du modèle affiché. Les choix faits pour un autre modèle sont gardés. */
function epeugeotSaveParts() {
  var field = $('.epPreview[data-l2key=widgetHide]')
  var boxes = $('.epParts[data-type="' + $('.epPreview[data-l2key=widgetType]').val() + '"] input').toArray()
  var names = boxes.map(function (_box) { return _box.value })
  var hidden = String(field.val()).split(',').filter(function (_part) { return _part != '' && names.indexOf(_part) < 0 })
  boxes.forEach(function (_box) { if (!_box.checked) hidden.push(_box.value) })
  field.val(hidden.join(',')).trigger('change')
}

$('.epParts input').on('change', epeugeotSaveParts)

$('.epPartsAll').on('click', function () {
  var all = this.dataset.all == '1'
  $('.epParts[data-type="' + $('.epPreview[data-l2key=widgetType]').val() + '"] input').each(function () { this.checked = all })
  epeugeotSaveParts()
})

function epeugeotAjax(_data, _success, _failure) {
  $.ajax({
    type: 'POST',
    url: 'plugins/epeugeot/core/ajax/epeugeot.ajax.php',
    data: _data,
    dataType: 'json',
    error: function (request, status, error) {
      $('#div_epeugeotMeter').empty()
      if (_failure) _failure()
      handleAjaxError(request, status, error)
    },
    success: function (data) {
      if (data.state != 'ok') {
        $('#div_epeugeotMeter').empty()
        if (_failure) _failure()
        $.fn.showAlert({ message: data.result, level: 'danger' })
        return
      }
      _success(data.result)
    }
  })
}

/* Nouveau widget : ses réglages s'ouvrent aussitôt */
document.getElementById('bt_epeugeotWidget').addEventListener('click', function () {
  epeugeotAjax({ action: 'addWidget' }, function (_id) {
    window.location.href = 'index.php?v=d&m=epeugeot&p=epeugeot&id=' + _id
  })
})

/* Fonction permettant l'affichage des commandes dans l'équipement */
var epeugeotTabsTimer = null
var epeugeotIcons = { 'Batterie': 'battery-half', 'Charge': 'bolt', 'Coûts de recharge': 'coins', 'Climatisation': 'fan', 'Portes': 'lock', 'Feux et klaxon': 'lightbulb', 'Conduite': 'road',
  'Dernier trajet': 'route', 'Position': 'map-marker-alt', 'Entretien et alertes': 'wrench', 'Recharge en cours': 'bolt', 'Dernière recharge': 'history', 'Bilans': 'chart-bar', 'Liaison': 'wifi' }

/**
 * Un onglet par thème. Toutes les lignes restent dans le même tableau, seulement masquées :
 * Jeedom enregistre ainsi toutes les commandes, quel que soit l'onglet ouvert.
 */
function epeugeotTabs() {
  var rows = $('#table_cmd tbody tr.cmd')
  var counts = {}
  Array.from(new Set(Object.values(epeugeotThemes))).forEach(function (_theme) { counts[_theme] = 0 })
  rows.each(function () { counts[this.dataset.theme] = (counts[this.dataset.theme] || 0) + 1 })
  var names = Object.keys(counts).filter(function (_theme) { return counts[_theme] > 0 })
  var all = '{{Toutes}}'
  var chosen = null
  try { chosen = sessionStorage.getItem('epeugeotTheme') } catch (_error) {}
  if (chosen != all && names.indexOf(chosen) < 0) chosen = names[0]
  var list = $('#ul_epeugeotThemes').empty()
  names.concat(all).forEach(function (_theme) {
    var link = $('<a href="#" role="tab"></a>').attr('aria-selected', _theme == chosen)
    link.append($('<i></i>').addClass('fas fa-' + (epeugeotIcons[_theme] || 'list')), document.createTextNode(' ' + _theme + ' '), $('<small></small>').text(_theme == all ? rows.length : counts[_theme]))
    link.on('click', function (_event) {
      // L'onglet principal « Commandes » ne doit pas réagir à ce clic
      _event.preventDefault()
      _event.stopPropagation()
      try { sessionStorage.setItem('epeugeotTheme', _theme) } catch (_error) {}
      epeugeotTabs()
      $('#ul_epeugeotThemes li.active a').trigger('focus')
    })
    $('<li role="presentation"></li>').toggleClass('active', _theme == chosen).append(link).appendTo(list)
  })
  $('#table_cmd').toggleClass('epOneTheme', chosen != all)
  rows.each(function () { $(this).toggle(chosen == all || this.dataset.theme == chosen) })
}

function addCmdToTable(_cmd) {
  if (!isset(_cmd)) {
    var _cmd = { configuration: {} }
  }
  if (!isset(_cmd.configuration)) {
    _cmd.configuration = {}
  }
  var tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">'
  tr += '<td class="hidden-xs">'
  tr += '<span class="cmdAttr" data-l1key="id"></span>'
  tr += '</td>'
  tr += '<td class="hidden-xs epTheme">' + (epeugeotThemes[init(_cmd.logicalId)] || '') + '</td>'
  tr += '<td>'
  tr += '<div class="input-group">'
  tr += '<input class="cmdAttr form-control input-sm roundedLeft" data-l1key="name" placeholder="{{Nom de la commande}}">'
  tr += '<span class="input-group-btn"><a class="cmdAction btn btn-sm btn-default" data-l1key="chooseIcon" title="{{Choisir une icône}}"><i class="fas fa-icons"></i></a></span>'
  tr += '<span class="cmdAttr input-group-addon roundedRight" data-l1key="display" data-l2key="icon" style="font-size:19px;padding:0 5px 0 0!important;"></span>'
  tr += '</div>'
  tr += '<div class="epHelp" style="margin-top:4px;font-size:12px;opacity:.8;white-space:normal;"></div>'
  tr += '<select class="cmdAttr form-control input-sm" data-l1key="value" style="display:none;margin-top:5px;" title="{{Commande info liée}}">'
  tr += '<option value="">{{Aucune}}</option>'
  tr += '</select>'
  tr += '</td>'
  tr += '<td>'
  tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>'
  tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized" checked/>{{Historiser}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="display" data-l2key="invertBinary"/>{{Inverser}}</label> '
  tr += '<div style="margin-top:7px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="minValue" placeholder="{{Min}}" title="{{Min}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="maxValue" placeholder="{{Max}}" title="{{Max}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="unite" placeholder="{{Unité}}" title="{{Unité}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '</div>'
  tr += '</td>'
  tr += '<td>';
  tr += '<span class="cmdAttr" data-l1key="htmlstate"></span>';
  tr += '</td>';
  tr += '<td>'
  if (is_numeric(_cmd.id)) {
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> '
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>'
  }
  tr += '</td>'
  tr += '</tr>'
  $('#table_cmd tbody').append(tr)
  var tr = $('#table_cmd tbody tr').last()
  tr.attr('data-theme', epeugeotThemes[init(_cmd.logicalId)] || '{{Autres}}')
  clearTimeout(epeugeotTabsTimer)
  epeugeotTabsTimer = setTimeout(epeugeotTabs, 0) // une seule fois, après la dernière commande
  // « refresh » existe aussi sur le compte de recharge, qui n'a que cette action
  tr.find('.epHelp').text(epeugeotIsAccount && _cmd.logicalId == 'refresh' ? '{{Relève tout de suite vos recharges sur le site.}}' : epeugeotHelps[init(_cmd.logicalId)] || '')
  jeedom.eqLogic.buildSelectCmd({
    id: $('.eqLogicAttr[data-l1key=id]').value(),
    filter: { type: 'info' },
    error: function (error) {
      $('#div_alert').showAlert({ message: error.message, level: 'danger' })
    },
    success: function (result) {
      tr.find('.cmdAttr[data-l1key=value]').append(result)
      tr.setValues(_cmd, '.cmdAttr')
      jeedom.cmd.changeType(tr, init(_cmd.subType))
    }
  })
}

/* Recherche des véhicules du compte */
document.getElementById('bt_epeugeotSync').addEventListener('click', function () {
  $.fn.showAlert({ message: '{{Synchronisation en cours...}}', level: 'info' })
  epeugeotAjax({ action: 'sync' }, function (_result) {
    $.fn.showAlert({ message: '{{Véhicules ajoutés :}} ' + _result.created + ', {{mis à jour :}} ' + _result.updated, level: 'success' })
    setTimeout(function () { window.location.reload() }, 1500)
  })
})

/* Notification de fin de charge */
document.getElementById('bt_epeugeotNotify').addEventListener('click', function () {
  jeedom.cmd.getSelectModal({ cmd: { type: 'action', subType: 'message' } }, function (_result) {
    $('#in_epeugeotNotify').val(_result.human).trigger('change')
  })
})

document.getElementById('bt_epeugeotNotifyTest').addEventListener('click', function () {
  epeugeotAjax({ action: 'testNotify', id: $('.eqLogicAttr[data-l1key=id]').value() }, function () {
    $.fn.showAlert({ message: '{{Message envoyé : vérifiez sa réception}}', level: 'success' })
  })
})

/* Compteur de la prise */
function epeugeotNumber(_value) {
  return Number(_value).toLocaleString('fr-FR', { maximumFractionDigits: 1 })
}

document.getElementById('bt_epeugeotMeter').addEventListener('click', function () {
  jeedom.cmd.getSelectModal({ cmd: { type: 'info', subType: 'numeric' } }, function (_result) {
    $('#in_epeugeotMeter').val(_result.human).trigger('change')
  })
})

document.getElementById('bt_epeugeotMeterTest').addEventListener('click', function () {
  epeugeotAjax({ action: 'testMeter', id: $('.eqLogicAttr[data-l1key=id]').value() }, function (_result) {
    $.fn.showAlert({ message: '{{Valeur lue :}} ' + Number(_result.value).toLocaleString('fr-FR') + (_result.power ? ' kW' : ' kWh'), level: 'success' })
  })
})

/* Montre ce que contient l'historique, puis ajoute seulement après accord */
function epeugeotMeterHistory(_save) {
  var box = document.getElementById('div_epeugeotMeter')
  var id = $('.eqLogicAttr[data-l1key=id]').value()
  box.textContent = '{{Recherche en cours...}}'
  epeugeotAjax({ action: 'meterHistory', id: id, save: _save ? 1 : 0 }, function (_result) {
    var add = function (_tag, _text, _class) {
      var element = box.appendChild(document.createElement(_tag))
      element.textContent = _text
      element.className = _class || ''
      return element
    }
    var total = _result.added.reduce(function (_sum, _charge) { return _sum + _charge.kwh }, 0)
    box.textContent = ''
    if (_save) {
      add('div', _result.added.length + ' {{recharge(s) ajoutée(s)}}, ' + _result.measured + ' {{complétée(s) avec la mesure du compteur.}}', 'alert alert-success')
      return
    }
    if (_result.since === null) {
      add('div', "{{Cette commande n'a pas d'historique. Cochez « Historiser » sur la commande du compteur pour en garder un à partir de maintenant.}}", 'alert alert-warning')
      return
    }
    add('div', '{{Historique depuis le}} ' + new Date(_result.since * 1000).toLocaleDateString('fr-FR') + ' : ' + _result.added.length + ' {{recharge(s) à ajouter}} ('
      + epeugeotNumber(total) + ' kWh), ' + _result.known + ' {{déjà connue(s), dont}} ' + _result.measured + ' {{à compléter avec la mesure.}}')
    if (_result.seen.length > 0) {
      var states = {
        'new': '{{à ajouter}}', hidden: '{{retirée de la liste par vous}}', small: '{{ignorée : moins de 0,5 kWh}}',
        long: '{{ignorée : trop longue pour une recharge}}', slow: '{{ignorée : puissance trop faible, ou relevés trop espacés}}', recent: '{{pas encore comptée : en cours ou finie depuis moins de 30 minutes}}'
      }
      var when = function (_ts) { return new Date(_ts * 1000).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }) }
      var list = add('div', '', 'well well-sm')
      list.style.cssText = 'max-height:220px;overflow:auto;margin:6px 0;'
      _result.seen.forEach(function (_charge) {
        var minutes = Math.round((_charge.end - _charge.start) / 60)
        var line = list.appendChild(document.createElement('div'))
        line.textContent = when(_charge.start) + ' · ' + Math.floor(minutes / 60) + ' h ' + String(minutes % 60).padStart(2, '0') + ' · ' + epeugeotNumber(_charge.kwh) + ' kWh · '
          + (states[_charge.state] || '{{déjà dans la liste :}} ' + (_charge.service || '{{lieu à choisir}}') + ', ' + when(_charge.charge))
        if (_charge.state == 'new') line.style.fontWeight = 'bold'
      })
    }
    if (_result.added.length + _result.measured > 0) {
      add('a', '{{Ajouter ces recharges}}', 'btn btn-success btn-sm').addEventListener('click', function () { epeugeotMeterHistory(true) })
    }
  })
}

document.getElementById('bt_epeugeotMeterHistory').addEventListener('click', function () { epeugeotMeterHistory(false) })

/* Programmes de climatisation : lus dans la voiture, modifiés ici, puis renvoyés tous les quatre ensemble */
var epeugeotProgramsCall = 0 // change à chaque demande : une réponse en retard est ignorée
var epeugeotProgramsEdited = false
// Lecture quand l'onglet s'affiche, quelle que soit la façon dont Jeedom l'ouvre
var epeugeotProgramsSeen = new IntersectionObserver(function (_entries) {
  if (_entries[_entries.length - 1].isIntersecting && document.getElementById('div_epeugeotPrograms').childElementCount == 0) epeugeotProgramsRead(false)
})

function epeugeotProgramsReset(_vehicle) {
  epeugeotProgramsCall++
  epeugeotProgramsEdited = false
  $('#div_epeugeotPrograms').empty()
  $('#bt_epeugeotProgramsSend').hide()
  epeugeotProgramsState('')
  epeugeotProgramsSeen.disconnect()
  if (_vehicle) epeugeotProgramsSeen.observe(document.getElementById('climatetab'))
  else if ($('#climatetab').hasClass('active')) document.querySelector('a[href="#eqlogictab"]').click()
}

function epeugeotProgramsState(_text, _level) {
  $('#div_epeugeotProgramsState').attr('class', _text && _level ? 'alert alert-' + _level : '').text(_text)
}

function epeugeotProgramsBusy(_busy) {
  $('#bt_epeugeotProgramsSend, #bt_epeugeotProgramsRead').toggleClass('disabled', _busy)
  $('#div_epeugeotPrograms').find('input, button').prop('disabled', _busy)
}

function epeugeotProgramsShow(_result) {
  var box = document.getElementById('div_epeugeotPrograms')
  box.textContent = ''
  epeugeotProgramsEdited = false
  _result.programs.forEach(function (_program, _index) {
    var add = function (_parent, _tag, _text) {
      var element = _parent.appendChild(document.createElement(_tag))
      if (_text) element.textContent = _text
      return element
    }
    var row = add(box, 'div')
    row.className = 'epSlot'
    add(row, 'b', '{{Programme}} ' + (_index + 1))
    var time = add(row, 'input')
    time.type = 'time'
    time.className = 'form-control'
    time.value = _program.time
    time.setAttribute('aria-label', '{{Heure du programme}} ' + (_index + 1))
    var days = add(row, 'span')
    days.className = 'epDays'
    ;['{{Lun}}', '{{Mar}}', '{{Mer}}', '{{Jeu}}', '{{Ven}}', '{{Sam}}', '{{Dim}}'].forEach(function (_day, _rank) {
      var button = add(days, 'button', _day)
      button.type = 'button'
      button.setAttribute('aria-pressed', _program.days[_rank] == 1)
      button.addEventListener('click', function () {
        this.setAttribute('aria-pressed', this.getAttribute('aria-pressed') != 'true')
        epeugeotProgramsEdited = true
      })
    })
    var label = add(row, 'label')
    var on = add(label, 'input')
    on.type = 'checkbox'
    on.checked = _program.on == 1
    add(label, 'span', ' {{Actif}}')
    var clear = add(row, 'button', '{{Effacer}}')
    clear.type = 'button'
    clear.className = 'btn btn-default btn-sm'
    clear.addEventListener('click', function () {
      time.value = ''
      on.checked = false
      days.querySelectorAll('button').forEach(function (_button) { _button.setAttribute('aria-pressed', 'false') })
      epeugeotProgramsEdited = true
    })
    // Une heure saisie dans un créneau libre : sans doute pour s'en servir
    time.addEventListener('change', function () {
      if (_program.time == '' && time.value != '' && !time.dataset.used) on.checked = true
      time.dataset.used = '1'
      epeugeotProgramsEdited = true
    })
    on.addEventListener('change', function () { epeugeotProgramsEdited = true })
  })
  $('#bt_epeugeotProgramsSend').show()
}

function epeugeotProgramsRead(_refresh) {
  var call = ++epeugeotProgramsCall
  var id = $('.eqLogicAttr[data-l1key=id]').value()
  var failed = function () {
    if (call != epeugeotProgramsCall) return
    epeugeotProgramsBusy(false)
    epeugeotProgramsState('')
  }
  var show = function (_result) {
    if (call != epeugeotProgramsCall) return
    epeugeotProgramsShow(_result)
    epeugeotProgramsBusy(false)
    if (_result.state == 'sending') return epeugeotProgramsFollow(call, id, Date.now())
    if (!_result.known) epeugeotProgramsState("{{Peugeot n'a pas donné les programmes de la voiture. Si vous en avez déjà, ils seront remplacés par ceux de cette page : vérifiez-les d'abord dans l'application Peugeot.}}", 'warning')
    else epeugeotProgramsState('{{Programmes connus de Peugeot, lus le}} ' + new Date(_result.polled * 1000).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }))
  }
  epeugeotProgramsBusy(true)
  epeugeotProgramsState('{{Lecture en cours...}}')
  epeugeotAjax({ action: 'programs', id: id, refresh: _refresh ? 1 : 0 }, function (_result) {
    if (!_refresh) return show(_result)
    // Nouvelle lecture chez Peugeot : quelques secondes
    var tries = 0
    var again = function () {
      if (call != epeugeotProgramsCall) return
      epeugeotAjax({ action: 'programs', id: id }, function (_new) {
        if (_new.polled > _result.polled) return show(_new)
        if (++tries < 8) return setTimeout(again, 2500)
        show(_new)
        if (call == epeugeotProgramsCall) epeugeotProgramsState("{{Peugeot n'a pas répondu : voici les derniers programmes connus.}}", 'warning')
      }, failed)
    }
    setTimeout(again, 2500)
  }, failed)
}

/* Attend la réponse de la voiture : jusqu'à deux minutes si elle est en veille */
function epeugeotProgramsFollow(_call, _id, _since) {
  epeugeotProgramsBusy(true)
  epeugeotProgramsState("{{Programmes envoyés, réponse de la voiture attendue. Cela peut prendre deux minutes.}}", 'info')
  setTimeout(function () {
    if (_call != epeugeotProgramsCall) return
    epeugeotAjax({ action: 'programs', id: _id }, function (_result) {
      if (_call != epeugeotProgramsCall) return
      if (_result.state == 'sending' && Date.now() - _since < 240000) return epeugeotProgramsFollow(_call, _id, _since)
      epeugeotProgramsBusy(false)
      if (_result.state == 'done') {
        epeugeotProgramsShow(_result)
        epeugeotProgramsState('{{La voiture a accepté les programmes.}}', 'success')
      } else {
        // Ce qui a été saisi reste à l'écran, pour réessayer
        epeugeotProgramsState('{{Programmes non enregistrés dans la voiture.}} ' + _result.text, 'danger')
      }
    }, function () {
      if (_call != epeugeotProgramsCall) return
      epeugeotProgramsBusy(false)
      epeugeotProgramsState('{{Réponse de la voiture inconnue : relisez les programmes dans un instant.}}', 'warning')
    })
  }, 3000)
}

document.getElementById('bt_epeugeotProgramsRead').addEventListener('click', function () {
  if (epeugeotProgramsEdited && !confirm('{{Vos modifications non envoyées seront perdues. Continuer ?}}')) return
  epeugeotProgramsRead(true)
})

document.getElementById('bt_epeugeotProgramsSend').addEventListener('click', function () {
  var programs = $('#div_epeugeotPrograms .epSlot').toArray().map(function (_row) {
    return {
      time: _row.querySelector('input[type=time]').value,
      days: Array.from(_row.querySelectorAll('.epDays button')).map(function (_button) { return _button.getAttribute('aria-pressed') == 'true' ? 1 : 0 }),
      on: _row.querySelector('input[type=checkbox]').checked ? 1 : 0
    }
  })
  var wrong = programs.findIndex(function (_program) { return (_program.time == '') != (_program.days.indexOf(1) < 0) || (_program.time == '' && _program.on) })
  if (wrong >= 0) {
    epeugeotProgramsState('{{Programme}} ' + (wrong + 1) + " : {{choisissez une heure et au moins un jour, ou effacez-le.}}", 'warning')
    return
  }
  var call = ++epeugeotProgramsCall
  var id = $('.eqLogicAttr[data-l1key=id]').value()
  epeugeotProgramsBusy(true)
  epeugeotProgramsState('{{Envoi en cours...}}', 'info')
  epeugeotAjax({ action: 'savePrograms', id: id, programs: JSON.stringify(programs) }, function () {
    if (call == epeugeotProgramsCall) epeugeotProgramsFollow(call, id, Date.now())
  }, function () {
    if (call != epeugeotProgramsCall) return
    epeugeotProgramsBusy(false)
    epeugeotProgramsState('{{Programmes non envoyés.}}', 'danger')
  })
})
