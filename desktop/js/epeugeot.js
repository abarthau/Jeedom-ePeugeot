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
  $('a[href="#commandtab"]').parent().toggle(!isWidget) // un widget n'a pas de commande
  $('#div_epeugeotPreview').empty()
  epeugeotWidgetId = isWidget ? _eqLogic.id : null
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
  })
}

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

function epeugeotAjax(_data, _success) {
  $.ajax({
    type: 'POST',
    url: 'plugins/epeugeot/core/ajax/epeugeot.ajax.php',
    data: _data,
    dataType: 'json',
    error: function (request, status, error) {
      handleAjaxError(request, status, error)
    },
    success: function (data) {
      if (data.state != 'ok') {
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
  tr += '<td class="hidden-xs">' + (epeugeotThemes[init(_cmd.logicalId)] || '') + '</td>'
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
