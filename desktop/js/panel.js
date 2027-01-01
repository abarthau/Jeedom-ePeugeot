/* This file is part of the Jeedom plugin epeugeot.
 * Licensed under the GNU General Public License v3 or later.
 */

(function () {
  var panel = document.getElementById('ep_panel')
  if (!panel || !document.getElementById('ep_vehicle')) return
  var isAdmin = panel.dataset.admin == '1'
  var data = null
  var selected = null
  var request = 0
  var style = getComputedStyle(panel)
  var colors = { trip: style.getPropertyValue('--ep-1').trim(), charge: style.getPropertyValue('--ep-2').trim() }

  function byId(_id) {
    return document.getElementById('ep_' + _id)
  }

  function call(_data, _success) {
    _data.id = byId('vehicle').value
    $.ajax({
      type: 'POST',
      url: 'plugins/epeugeot/core/ajax/panel.ajax.php',
      data: _data,
      dataType: 'json',
      error: function (request, status, error) {
        handleAjaxError(request, status, error)
      },
      success: function (answer) {
        if (answer.state != 'ok') {
          $.fn.showAlert({ message: answer.result, level: 'danger' })
          return
        }
        _success(answer.result)
      }
    })
  }

  // Les textes venant de Peugeot ou d'un service passent toujours par textContent
  function element(_tag, _text, _class) {
    var node = document.createElement(_tag)
    if (_text !== undefined && _text !== null) node.textContent = _text
    if (_class) node.className = _class
    return node
  }

  function number(_value, _digits) {
    if (_value === null || _value === undefined || !isFinite(_value)) return '–'
    return Number(_value).toLocaleString('fr-FR', { minimumFractionDigits: _digits, maximumFractionDigits: _digits })
  }

  function date(_ts) {
    return new Date(_ts * 1000).toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })
  }

  function duration(_seconds) {
    var minutes = Math.round(_seconds / 60)
    return minutes < 60 ? minutes + ' min' : Math.floor(minutes / 60) + ' h ' + String(minutes % 60).padStart(2, '0')
  }

  function day(_date) {
    return _date.getFullYear() + '-' + String(_date.getMonth() + 1).padStart(2, '0') + '-' + String(_date.getDate()).padStart(2, '0')
  }

  function sum(_rows, _name) {
    return _rows.reduce(function (total, row) { return total + Number(row[_name] || 0) }, 0)
  }

  function empty(_body, _columns, _text) {
    var cell = element('td', _text, 'epEmpty')
    cell.colSpan = _columns
    _body.appendChild(element('tr')).appendChild(cell)
  }

  /* ---------------------------------- Période --------------------------------- */

  function applyPeriod() {
    var now = new Date()
    var from = new Date(now)
    var to = new Date(now)
    var period = byId('period').value
    var custom = period == 'custom'
    byId('from').style.display = byId('to').style.display = custom ? '' : 'none'
    if (!custom) {
      if (period == 'month') from = new Date(now.getFullYear(), now.getMonth(), 1)
      else if (period == 'previous') {
        from = new Date(now.getFullYear(), now.getMonth() - 1, 1)
        to = new Date(now.getFullYear(), now.getMonth(), 0)
      } else if (period == 'year') from = new Date(now.getFullYear(), 0, 1)
      else from.setDate(now.getDate() - Number(period) + 1)
      byId('from').value = day(from)
      byId('to').value = day(to)
    }
    load()
  }

  function load() {
    if (!byId('from').value || !byId('to').value) return
    var current = ++request
    call({ action: 'data', from: byId('from').value, to: byId('to').value }, function (result) {
      if (current != request) return // une période choisie depuis a remplacé celle-ci
      data = result
      selected = null
      display()
    })
  }

  /* ----------------------------------- Carte ---------------------------------- */

  var map = L.map('ep_map').setView([46.6, 2.5], 5)
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>'
  }).addTo(map)
  var layer = L.layerGroup().addTo(map)

  /** Tracé d'un trajet : départ et arrivée de Peugeot, et positions relevées entre les deux. */
  function route(_trip) {
    var points = data.points.filter(function (point) {
      return point[0] >= _trip.start_ts - 120 && point[0] <= _trip.end_ts + 300
    }).map(function (point) { return [point[1], point[2]] })
    if (_trip.from_lat !== null) points.unshift([_trip.from_lat, _trip.from_lon])
    if (_trip.to_lat !== null) points.push([_trip.to_lat, _trip.to_lon])
    return points
  }

  function popup(_lines) {
    var node = element('div')
    _lines.forEach(function (line) { node.appendChild(element('div', line)) })
    return node
  }

  function tripLines(_trip) {
    return [date(_trip.start_ts), number(_trip.distance, 1) + ' km · ' + duration(_trip.end_ts - _trip.start_ts)]
  }

  function drawMap() {
    layer.clearLayers()
    var bounds = []
    data.trips.forEach(function (trip) {
      if (selected !== null && trip.id != selected) return
      var points = route(trip)
      if (points.length == 0) return
      bounds = bounds.concat(points)
      if (points.length > 1) {
        L.polyline(points, { color: colors.trip, weight: selected === null ? 3 : 5, opacity: selected === null ? .65 : .9 })
          .bindPopup(popup(tripLines(trip))).on('click', function () { select(trip.id, true) }).addTo(layer)
      }
      L.circleMarker(points[points.length - 1], { radius: 5, color: '#fff', weight: 2, fillColor: colors.trip, fillOpacity: 1 })
        .bindPopup(popup(tripLines(trip))).addTo(layer)
    })
    if (selected === null) {
      data.charges.forEach(function (charge) {
        if (charge.lat === null) return
        bounds.push([charge.lat, charge.lon])
        L.circleMarker([charge.lat, charge.lon], { radius: 7, color: '#fff', weight: 2, fillColor: colors.charge, fillOpacity: 1 })
          .bindPopup(popup(['{{Recharge}} · ' + (data.services[charge.service] || '?'), date(charge.start_ts),
            number(charge.paid, 1) + ' kWh · ' + number(charge.cost, 2) + ' €'])).addTo(layer)
      })
    }
    map.invalidateSize()
    if (bounds.length > 0) map.fitBounds(bounds, { padding: [25, 25], maxZoom: 15 })
    else if (data.home) map.setView(data.home, 11)
  }

  function select(_id, _keep) {
    selected = selected == _id && !_keep ? null : _id
    byId('trips').querySelectorAll('tr').forEach(function (row) {
      row.classList.toggle('epOn', row.dataset.id == selected)
    })
    drawMap()
  }

  /* --------------------------------- Affichage -------------------------------- */

  function display() {
    var distance = sum(data.trips, 'distance')
    // Un trajet sans énergie connue fausserait la moyenne
    var measured = data.trips.filter(function (trip) { return trip.energy !== null && trip.distance > 0 })
    var done = data.charges.filter(function (charge) { return charge.end_ts !== null })
    var cost = sum(done, 'cost')
    var unpriced = done.filter(function (charge) { return charge.cost === null }).length
    byId('tiles').textContent = ''
    ;[
      [number(distance, 0) + ' km', data.trips.length + ' {{trajet(s)}}'],
      [number(sum(measured, 'energy') / sum(measured, 'distance') * 100, 1), '{{kWh aux 100 km}}'],
      [number(sum(done, 'paid'), 1) + ' kWh', done.length + ' {{recharge(s)}}'],
      [number(cost, 2) + ' €', unpriced ? unpriced + ' {{recharge(s) sans prix}}' : '{{coût des recharges}}'],
      [distance > 0 ? number(cost / distance * 100, 2) + ' €' : '–', '{{aux 100 km, selon les recharges de la période}}']
    ].forEach(function (tile) {
      var card = byId('tiles').appendChild(element('div', null, 'epCard'))
      card.appendChild(element('b', tile[0]))
      card.appendChild(element('small', tile[1]))
    })
    displayTrips()
    displayCharges()
    displayMonths()
    drawMap()
  }

  function displayTrips() {
    var body = byId('trips')
    body.textContent = ''
    data.trips.forEach(function (trip) {
      var row = body.appendChild(element('tr'))
      row.dataset.id = trip.id
      row.title = '{{Cliquez pour n\'afficher que ce trajet sur la carte}}'
      row.appendChild(element('td', date(trip.start_ts)))
      row.appendChild(element('td', duration(trip.end_ts - trip.start_ts), 'epNum'))
      row.appendChild(element('td', number(trip.distance, 1), 'epNum'))
      row.appendChild(element('td', trip.energy !== null && trip.distance > 0 ? number(trip.energy / trip.distance * 100, 1) : '–', 'epNum'))
      row.addEventListener('click', function () { select(trip.id) })
    })
    if (data.trips.length == 0) empty(body, 4, '{{Aucun trajet sur cette période.}}')
  }

  function serviceSelect(_value) {
    var node = element('select', null, 'form-control')
    node.appendChild(new Option('{{À préciser}}', ''))
    Object.keys(data.services).forEach(function (id) { node.appendChild(new Option(data.services[id], id)) })
    node.value = _value || ''
    return node
  }

  function edit(_charge, _changes) {
    call(Object.assign({ action: 'edit', charge: _charge.id }, _changes), load)
  }

  function displayCharges() {
    var body = byId('charges')
    body.textContent = ''
    var kinds = { real: '{{facturé}}', manual: '{{saisi}}', estimated: '{{estimé}}' }
    data.charges.forEach(function (charge) {
      var row = body.appendChild(element('tr'))
      var running = charge.end_ts === null
      row.appendChild(element('td', date(charge.start_ts)))
      row.appendChild(element('td', running ? '{{en cours}}' : duration(charge.end_ts - charge.start_ts), 'epNum'))
      var service = row.appendChild(element('td'))
      if (isAdmin) {
        var choice = service.appendChild(serviceSelect(charge.service))
        choice.setAttribute('aria-label', '{{Service}}')
        choice.addEventListener('change', function () { edit(charge, { service: choice.value }) })
      } else {
        service.textContent = data.services[charge.service] || '?'
      }
      row.appendChild(element('td', charge.place || '', 'epPlace'))
      row.appendChild(element('td', charge.level_start === null ? '–' : charge.level_start + ' → ' + charge.level_end + ' %', 'epNum'))
      row.appendChild(element('td', (charge.billed === null && charge.paid !== null ? '≈ ' : '') + number(charge.paid, 1), 'epNum'))
      var cost = row.appendChild(element('td', null, 'epNum'))
      if (isAdmin && !running) {
        var input = cost.appendChild(element('input', null, 'form-control'))
        input.value = charge.cost === null ? '' : number(charge.cost, 2)
        input.title = '{{Corrigez le coût, ou videz la case pour revenir à l\'estimation}}'
        input.setAttribute('aria-label', '{{Coût en euros}}')
        input.addEventListener('change', function () { edit(charge, { cost: input.value }) })
      } else {
        cost.appendChild(element('span', number(charge.cost, 2)))
      }
      cost.appendChild(element('span', ' € ' + (kinds[charge.cost_kind] || ''), 'epKind'))
      var last = row.appendChild(element('td'))
      if (isAdmin && !running) {
        var remove = last.appendChild(element('a', null, 'btn btn-xs btn-default'))
        remove.title = '{{Retirer cette recharge}}'
        remove.appendChild(element('i', null, 'fas fa-trash'))
        remove.addEventListener('click', function () {
          if (window.confirm('{{Retirer cette recharge de la liste et des bilans ?}}')) edit(charge, { hidden: 1 })
        })
      }
    })
    if (data.charges.length == 0) empty(body, 8, '{{Aucune recharge sur cette période.}}')
    if (isAdmin && byId('csvService').options.length == 0) {
      Object.keys(data.services).forEach(function (id) {
        if (id != 'home') byId('csvService').appendChild(new Option(data.services[id], id))
      })
    }
  }

  /** Colonnes par mois. Une seule étiquette, sur le mois le plus haut ; le reste est au survol et dans le tableau. */
  function chart(_id, _series, _digits) {
    var plot = byId(_id)
    var axis = plot.nextElementSibling
    plot.textContent = axis.textContent = ''
    var totals = data.months.map(function (month) {
      return _series.reduce(function (total, serie) { return total + month[serie.key] }, 0)
    })
    var max = Math.max.apply(null, totals)
    data.months.forEach(function (month, index) {
      var column = plot.appendChild(element('div', null, 'epCol'))
      var name = new Date(month.month + '-15').toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' })
      column.title = [name].concat(_series.map(function (serie) { return serie.name + ' ' + number(month[serie.key], _digits) })).join('\n')
      if (max > 0 && totals[index] == max && totals.indexOf(max) == index) column.appendChild(element('span', number(max, _digits)))
      _series.filter(function (serie) { return month[serie.key] > 0 }).reverse().forEach(function (serie, position) {
        var bar = column.appendChild(element('div', null, 'epBarV' + (position == 0 ? ' epTop' : '')))
        bar.style.height = Math.max(1, month[serie.key] / max * 85) + '%'
        bar.style.background = 'var(' + serie.color + ')'
      })
      axis.appendChild(element('span', new Date(month.month + '-15').toLocaleDateString('fr-FR', { month: 'narrow' })))
    })
  }

  function displayMonths() {
    chart('distance', [{ key: 'distance', name: '', color: '--ep-1' }], 0)
    chart('cost', [{ key: 'home', name: '{{Domicile}}', color: '--ep-1' }, { key: 'away', name: '{{Extérieur}}', color: '--ep-2' }], 2)
    var body = byId('months')
    body.textContent = ''
    data.months.slice().reverse().forEach(function (month) {
      if (!month.distance && !month.paid) return
      var total = month.home + month.away
      var row = body.appendChild(element('tr'))
      row.appendChild(element('td', new Date(month.month + '-15').toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' })))
      ;[
        number(month.distance, 0), number(month.used, 1), month.distance > 0 && month.used > 0 ? number(month.used / month.distance * 100, 1) : '–',
        number(month.paid, 1), number(month.home, 2), number(month.away, 2),
        number(total, 2) + (month.unpriced ? ' *' : ''), month.distance > 0 ? number(total / month.distance * 100, 2) : '–'
      ].forEach(function (text) { row.appendChild(element('td', text, 'epNum')) })
      if (month.unpriced) row.title = '* ' + month.unpriced + ' {{recharge(s) sans prix}}'
    })
    if (body.children.length == 0) empty(body, 9, '{{Les bilans apparaîtront avec les premiers trajets.}}')
  }

  /* ---------------------------------- Actions --------------------------------- */

  byId('vehicle').addEventListener('change', load)
  byId('period').addEventListener('change', applyPeriod)
  byId('from').addEventListener('change', load)
  byId('to').addEventListener('change', load)
  if (isAdmin) {
    byId('csv').addEventListener('change', function () {
      var file = this.files[0]
      if (!file) return
      var input = this
      file.arrayBuffer().then(function (buffer) {
        // Excel enregistre souvent en Windows-1252 plutôt qu'en UTF-8
        var text
        try {
          text = new TextDecoder('utf-8', { fatal: true }).decode(buffer)
        } catch (e) {
          text = new TextDecoder('windows-1252').decode(buffer)
        }
        input.value = ''
        call({ action: 'import', service: byId('csvService').value, csv: text }, function (result) {
          $.fn.showAlert({
            message: '{{Recharges ajoutées :}} ' + result.added + ', {{rapprochées :}} ' + result.matched + ', {{déjà connues :}} ' + result.known,
            level: 'success'
          })
          load()
        })
      })
    })
  }
  applyPeriod()
})()
