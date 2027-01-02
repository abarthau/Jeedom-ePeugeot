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
  var period = '30'
  var view = 'last'
  var entryPlace = null // endroit de la page où l'on a cliqué sur un mois à corriger
  var entryKeys = ['distance', 'rate', 'home_kwh', 'home', 'away_kwh', 'away']
  var style = getComputedStyle(panel)
  var colors = { trip: style.getPropertyValue('--ep-1').trim(), charge: style.getPropertyValue('--ep-2').trim() }

  function byId(_id) {
    return document.getElementById('ep_' + _id)
  }

  /** _quiet : relecture automatique, une coupure passagère n'affiche pas d'erreur. */
  function call(_data, _success, _failure, _quiet) {
    _data.id = byId('vehicle').value
    $.ajax({
      type: 'POST',
      url: 'plugins/epeugeot/core/ajax/panel.ajax.php',
      data: _data,
      dataType: 'json',
      error: function (request, status, error) {
        if (!panel.isConnected || _quiet) return
        handleAjaxError(request, status, error)
        if (_failure) _failure()
      },
      success: function (answer) {
        // Page mobile quittée avant la réponse
        if (!panel.isConnected) return
        if (answer.state != 'ok') {
          if (_quiet) return
          $.fn.showAlert({ message: answer.result, level: 'danger' })
          if (_failure) _failure()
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
    var when = new Date(_ts * 1000)
    return when.toLocaleString('fr-FR', { year: when.getFullYear() == new Date().getFullYear() ? undefined : '2-digit', weekday: 'short', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })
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
    var custom = period == 'custom'
    byId('dates').style.display = custom ? '' : 'none'
    if (!custom) {
      if (period == 'month') from = new Date(now.getFullYear(), now.getMonth(), 1)
      else if (period == 'previous') {
        from = new Date(now.getFullYear(), now.getMonth() - 1, 1)
        to = new Date(now.getFullYear(), now.getMonth(), 0)
      } else if (period == 'year') from = new Date(now.getFullYear(), 0, 1)
      else if (period == 'all') from = new Date(2000, 0, 1)
      else from.setDate(now.getDate() - Number(period) + 1)
      byId('from').value = day(from)
      byId('to').value = day(to)
    }
    load()
  }

  /** Fin de la période. Une date de fin vide veut dire aujourd'hui, et le reste les jours suivants. */
  function lastDay() {
    return byId('to').value || day(new Date())
  }

  function longDate(_date) {
    return _date.toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' })
  }

  /** Le choix est gardé dans ce navigateur, pour la prochaine visite. */
  function savePeriod() {
    try {
      localStorage.setItem('epeugeotPeriod', JSON.stringify(period == 'custom' ? [period, byId('from').value, byId('to').value] : [period]))
    } catch (e) { /* stockage refusé par le navigateur */ }
  }

  function restorePeriod() {
    try {
      var saved = JSON.parse(localStorage.getItem('epeugeotPeriod')) || []
      var button = Array.from(byId('period').children).filter(function (item) { return item.dataset.period === saved[0] })[0]
      if (!button || (saved[0] == 'custom' && !saved[1])) return
      period = saved[0]
      press(byId('period'), button)
      if (period == 'custom') {
        byId('from').value = saved[1]
        byId('to').value = saved[2] || ''
      }
    } catch (e) { /* stockage refusé ou illisible : 30 jours */ }
  }

  function load() {
    if (!byId('from').value || byId('from').value > lastDay()) return
    savePeriod()
    byId('range').textContent = period == 'custom' ? '' : period == 'all' ? '{{depuis le début des données}}'
      : '{{du}} ' + longDate(new Date(byId('from').value + 'T12:00')) + ' {{au}} ' + longDate(new Date(lastDay() + 'T12:00'))
    var current = ++request
    call({ action: 'data', from: byId('from').value, to: lastDay() }, function (result) {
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
    byId('all').style.display = selected === null ? 'none' : ''
    drawMap()
  }

  /* --------------------------------- Affichage -------------------------------- */

  function display() {
    // Mois estimés ou saisis à la main : leur part absente des listes s'ajoute aux totaux
    var months = wholeMonths()
    var extra = function (_key) { return months.reduce(function (total, month) { return total + month.extra[_key] }, 0) }
    var distance = sum(data.trips, 'distance') + extra('distance')
    // Un trajet sans énergie connue fausserait la moyenne
    var measured = data.trips.filter(function (trip) { return trip.energy !== null && trip.distance > 0 })
    var done = data.charges.filter(function (charge) { return charge.end_ts !== null })
    var atHome = done.filter(function (charge) { return charge.service == 'home' })
    var guessed = guesses()
    var guessedKm = Math.round(sum(months, 'guess_km'))
    var homeCost = sum(atHome, 'cost') + extra('home')
    var homeEnergy = sum(atHome, 'paid') + extra('home_kwh')
    var cost = sum(done, 'cost') + extra('home') + extra('away')
    var energy = sum(done, 'paid') + extra('home_kwh') + extra('away_kwh')
    var entered = months.some(function (month) { return Object.keys(month.manual).length > 0 })
    var unpriced = sum(months, 'unpriced') + done.filter(function (charge) {
      var name = day(new Date(charge.start_ts * 1000)).substring(0, 7)
      return charge.cost === null && !months.some(function (month) { return month.month == name })
    }).length
    var count = function (_count, _one, _many) { return number(_count, 0) + ' ' + (_count > 1 ? _many : _one) }
    var awayCost = cost - homeCost
    // Toutes les données : le total doit retomber sur le compteur de la voiture
    var odometer = period == 'all' ? data.odometer : { km: null }
    var tripLine = [count(data.trips.length, '{{trajet}}', '{{trajets}}')]
    if (odometer.km) tripLine.push('{{compteur :}} ' + number(odometer.km, 0) + ' km')
    byId('tiles').textContent = ''
    ;[
      ['{{Distance parcourue}}', (guessedKm > 0 ? '≈ ' : '') + number(distance, 0) + ' km', tripLine],
      ['{{Consommation moyenne}}', number((sum(measured, 'energy') + extra('used')) / (sum(measured, 'distance') + extra('measured')) * 100, 1) + ' kWh', ['{{pour 100 km, en roulant}}']],
      ['{{Énergie rechargée}}', number(energy, 0) + ' kWh', [count(done.length, '{{recharge}}', '{{recharges}}')], [homeEnergy, energy - homeEnergy, ' kWh', 0]],
      ['{{Coût des recharges}}', number(cost, 2) + ' €', ['{{sur la période}}'], [homeCost, awayCost, ' €', 2]],
      ['{{Coût pour 100 km}}', distance > 0 ? number(cost / distance * 100, 2) + ' €' : '–', ['{{coût des recharges ÷ distance}}']]
    ].forEach(function (tile) {
      var card = byId('tiles').appendChild(element('div', null, 'epCard'))
      card.appendChild(element('span', tile[0]))
      card.appendChild(element('b', tile[1]))
      tile[2].forEach(function (line) { card.appendChild(element('small', line)) })
      if (!tile[3] || tile[3][0] + tile[3][1] <= 0) return
      // Part de la maison et des services, de la même couleur que dans les bilans
      var bar = card.appendChild(element('div', null, 'epShare'))
      ;[['{{Maison}}', '--ep-1'], ['{{Services}}', '--ep-2']].forEach(function (part, index) {
        var value = tile[3][index]
        if (value > 0) {
          var piece = bar.appendChild(element('i'))
          piece.style.flex = value + ' 1 0'
          piece.style.background = 'var(' + part[1] + ')'
        }
        var line = card.appendChild(element('small', null, 'epPart'))
        line.appendChild(element('span', null, 'epKey')).style.background = 'var(' + part[1] + ')'
        line.appendChild(document.createTextNode(part[0] + ' ' + number(value, tile[3][3]) + tile[3][2]))
      })
    })
    var notes = []
    // Les trajets et les recharges ne commencent pas forcément le même jour
    var starts = [['trips', '{{Premier trajet connu}}'], ['charges', '{{première recharge connue}}']].filter(function (item) {
      return data.since[item[0]] !== null && byId('from').value < day(new Date(data.since[item[0]] * 1000))
    }).map(function (item) { return item[1] + ' : ' + longDate(new Date(data.since[item[0]] * 1000)) }).join(', ')
    if (starts) notes.push(starts.charAt(0).toUpperCase() + starts.slice(1) + '.')
    if (unpriced) notes.push(count(unpriced, '{{recharge sans prix : le coût est incomplet.}}', '{{recharges sans prix : le coût est incomplet.}}'))
    if (odometer.km && odometer.before > 0) notes.push('{{Le compteur était déjà à}} ' + number(odometer.before, 0) + ' km {{avant les premières données.}}')
    if (odometer.km && odometer.before !== null && distance + odometer.before - odometer.km > Math.max(20, odometer.km / 100)) {
      notes.push('{{Les trajets dépassent le compteur de}} ' + number(distance + odometer.before - odometer.km, 0) + ' km {{: un trajet est peut-être en double, ou un mois saisi à la main est trop élevé.}}')
    }
    if (guessedKm > 0) notes.push(number(guessedKm, 0) + ' {{km sont estimés d\'après le compteur kilométrique : les trajets manquent.}}')
    if (guessed.length) notes.push('{{Une partie des recharges à la maison est estimée d\'après les trajets.}}')
    if (entered) notes.push('{{Ces totaux comprennent des valeurs saisies à la main.}}')
    byId('notes').textContent = ''
    if (notes.length) {
      byId('notes').appendChild(element('i', null, 'fas fa-info-circle'))
      byId('notes').appendChild(document.createTextNode(' ' + notes.join(' ')))
    }
    byId('tabTrips').querySelector('.epCount').textContent = '(' + data.trips.length + ')'
    byId('tabCharges').querySelector('.epCount').textContent = '(' + data.charges.length + ')'
    byId('all').style.display = 'none'
    if (byId('import')) byId('importRemove').style.display = data.imported.trips + data.imported.charges + data.imported.readings > 0 ? '' : 'none'
    displayTrips()
    displayCharges()
    displayMonths()
    drawMap()
  }

  /** Mois entièrement compris dans la période choisie. */
  function wholeMonths() {
    var today = day(new Date())
    return data.months.filter(function (month) {
      var end = month.month + '-' + String(new Date(month.month.substring(0, 4), Number(month.month.substring(5)), 0).getDate())
      return byId('from').value <= month.month + '-01' && (lastDay() >= end || lastDay() >= today)
    })
  }

  /** Parmi eux, ceux dont les recharges à la maison sont calculées d'après les trajets. */
  function guesses() {
    return wholeMonths().filter(function (month) { return month.guess_kwh > 0 })
  }

  /** Évolution d'une valeur entre le départ et l'arrivée, par exemple « 80 → 72 % ». */
  function change(_start, _end, _unit) {
    return _start === null || _end === null ? '–' : number(_start, 0) + ' → ' + number(_end, 0) + _unit
  }

  /** Sur un petit écran, chaque ligne est une fiche : le titre de colonne passe devant la valeur. */
  function label(_body) {
    var labels = Array.from(_body.parentNode.querySelectorAll('thead th')).map(function (cell) { return cell.textContent })
    Array.from(_body.children).forEach(function (row) {
      Array.from(row.children).forEach(function (cell, index) { if (labels[index]) cell.dataset.label = labels[index] })
    })
  }

  function displayTrips() {
    var body = byId('trips')
    body.textContent = ''
    data.trips.forEach(function (trip) {
      var row = body.appendChild(element('tr'))
      row.dataset.id = trip.id
      row.title = '{{Cliquez pour n\'afficher que ce trajet sur la carte}}'
      var start = row.appendChild(element('td', date(trip.start_ts)))
      if (trip.from_place || trip.to_place) start.appendChild(element('div', (trip.from_place || '?') + ' → ' + (trip.to_place || '?'), 'epKind epPlaces'))
      row.appendChild(element('td', duration(trip.end_ts - trip.start_ts), 'epNum'))
      row.appendChild(element('td', number(trip.distance, 1) + ' km', 'epNum'))
      row.appendChild(element('td', trip.energy !== null && trip.distance > 0 ? number(trip.energy / trip.distance * 100, 1) : '–', 'epNum'))
      row.appendChild(element('td', change(trip.level_start, trip.level_end, ' %'), 'epNum'))
      row.appendChild(element('td', change(trip.range_start, trip.range_end, ' km'), 'epNum'))
      var cost = row.appendChild(element('td', trip.cost === null ? '–' : '≈ ' + number(trip.cost, 2) + ' €', 'epNum'))
      if (trip.cost !== null && trip.distance > 0) cost.appendChild(element('div', number(trip.cost / trip.distance * 100, 2) + ' €/100 km', 'epKind'))
      row.addEventListener('click', function () { select(trip.id) })
    })
    label(body)
    if (data.trips.length == 0) empty(body, 7, '{{Aucun trajet sur cette période.}}')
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
      var service = row.appendChild(element('td', null, charge.service || running ? '' : 'epTodo'))
      if (charge.service == 'home' && charge.service_kind === null) service.title = '{{À la maison : absente de vos services de recharge, ou véhicule garé chez vous}}'
      if (isAdmin) {
        var choice = service.appendChild(serviceSelect(charge.service))
        choice.setAttribute('aria-label', '{{Service}}')
        choice.addEventListener('change', function () { edit(charge, { service: choice.value }) })
      } else {
        service.textContent = data.services[charge.service] || '?'
      }
      row.appendChild(element('td', charge.place || '', 'epPlace'))
      row.appendChild(element('td', charge.level_start === null ? '–' : charge.level_start + ' → ' + charge.level_end + ' %', 'epNum'))
      var ranged = charge.range_start !== null && charge.range_end !== null
      row.appendChild(element('td', ranged ? number(charge.range_start, 0) + ' km → ' + number(charge.range_end, 0) + ' km' : '–', 'epNum'))
      var energy = row.appendChild(element('td', (charge.billed === null && !charge.measured && charge.paid !== null ? '≈ ' : '') + number(charge.paid, 1) + ' kWh', 'epNum'))
      if (charge.measured) energy.title = '{{Mesuré par le compteur de la prise}}'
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
      cost.appendChild(element('span', ' € ' + (charge.measured && charge.cost_kind == 'estimated' ? '{{mesuré}}' : kinds[charge.cost_kind] || ''), 'epKind'))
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
    guesses().reverse().forEach(function (month) {
      var row = body.appendChild(element('tr'))
      row.title = '{{Peugeot ne donne pas la liste des recharges passées. Calcul : énergie des trajets, moins recharges des services.}}'
      row.appendChild(element('td', monthName(month.month)))
      row.appendChild(element('td', '–', 'epNum'))
      row.appendChild(element('td', data.services.home))
      row.appendChild(element('td', '{{Total du mois, calculé d\'après les trajets}}', 'epPlace'))
      row.appendChild(element('td', '–', 'epNum'))
      row.appendChild(element('td', '–', 'epNum'))
      row.appendChild(element('td', '≈ ' + number(month.guess_kwh, 1) + ' kWh', 'epNum'))
      row.appendChild(element('td', (month.guess ? number(month.guess, 2) : '–') + ' €', 'epNum')).appendChild(element('span', ' {{estimé}}', 'epKind'))
      row.appendChild(element('td'))
    })
    label(body)
    if (body.children.length == 0) empty(body, 9, '{{Aucune recharge sur cette période.}}')
  }

  function monthName(_month) {
    return new Date(_month + '-15').toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' })
  }

  /**
   * Colonnes, une par mois ou par année : _items = [{ name, axis, values }]. Le total est au-dessus de chaque colonne
   * tant qu'il y a la place ; le détail exact est au survol et dans le tableau.
   */
  function chart(_id, _items, _series, _digits, _unit, _exact) {
    var plot = byId(_id)
    var axis = plot.nextElementSibling
    plot.textContent = axis.textContent = ''
    var totals = _items.map(function (item) {
      return _series.reduce(function (total, serie) { return total + (item.values[serie.key] || 0) }, 0)
    })
    var max = Math.max.apply(null, totals.concat(0))
    var low = Math.min.apply(null, totals.concat(0))
    var range = (max - low) || 1
    _items.forEach(function (item, index) {
      var column = plot.appendChild(element('div', null, 'epCol'))
      column.title = [item.name].concat(_series.map(function (serie) { return (serie.name + ' ' + number(item.values[serie.key], _digits) + ' ' + _unit).trim() })).concat(item.notes && item.notes[_id] ? item.notes[_id] : []).join('\n')
      // Arrondi, et sans espace des milliers : les valeurs doivent tenir côte à côte
      var label = totals[index] != 0 && _items.length <= 30
        ? element('span', (number(totals[index], _digits > 0 && (_exact || Math.abs(totals[index]) < 10) ? 1 : 0).replace(/\s/g, '') + ' ' + _unit).trim()) : null
      if (label && totals[index] > 0) column.appendChild(label)
      _series.filter(function (serie) { return item.values[serie.key] > 0 }).reverse().forEach(function (serie, position) {
        var bar = column.appendChild(element('div', null, 'epBarV' + (position == 0 ? ' epTop' : '')))
        bar.style.height = Math.max(1, item.values[serie.key] / range * (low < 0 ? 72 : 80)) + '%'
        bar.style.background = 'var(' + serie.color + ')'
        if (serie.light) bar.style.opacity = .45
      })
      if (low < 0) {
        // Valeurs négatives : sous une ligne de zéro commune à toutes les colonnes
        var below = column.appendChild(element('div', null, 'epBelow'))
        below.style.height = 'calc(' + -low / range * 72 + '% + 16px)'
        if (totals[index] < 0) {
          var down = below.appendChild(element('div', null, 'epBarV'))
          down.style.flex = 'none'
          down.style.height = 'calc((100% - 16px) * ' + totals[index] / low + ')'
          down.style.background = 'var(--ep-2)'
          if (label) below.appendChild(label)
        }
      }
      axis.appendChild(element('span', item.axis))
    })
  }

  function total(_months) {
    var result = {}
    _months.forEach(function (month) {
      Object.keys(month).forEach(function (key) { if (typeof month[key] == 'number') result[key] = (result[key] || 0) + month[key] })
    })
    return result
  }

  function hasData(_month) {
    return _month.distance > 0 || _month.paid > 0 || _month.home + _month.away > 0
  }

  /** Durées proposées : douze derniers mois, chaque année connue, puis tout l'historique par mois ou par année. */
  function displayViews(_years) {
    var views = [['last', '{{12 derniers mois}}']].concat(_years.slice().reverse().map(function (year) { return [year, year] }))
    if (_years.length > 1) views.push(['all', '{{Tous les mois}}'], ['years', '{{Comparer les années}}'])
    if (!views.some(function (item) { return item[0] == view })) view = 'last'
    byId('balance').textContent = ''
    views.forEach(function (item) {
      var button = byId('balance').appendChild(element('button', item[1]))
      button.type = 'button'
      button.dataset.view = item[0]
      button.setAttribute('aria-pressed', item[0] == view)
    })
  }

  function displayMonths() {
    var first = data.months.findIndex(hasData)
    var known = first < 0 ? [] : data.months.slice(first)
    var byYear = {}
    known.forEach(function (month) {
      var year = month.month.substring(0, 4)
      byYear[year] = (byYear[year] || []).concat(month)
    })
    var years = Object.keys(byYear).sort()
    displayViews(years)
    var months = view == 'last' ? data.months.slice(-12) : view == 'all' ? known : byYear[view] || []
    var items
    if (view == 'years') {
      items = years.map(function (year) { return { name: year, axis: year, values: total(byYear[year]) } })
    } else {
      var shown = months
      if (byYear[view]) {
        // Année entière, pour comparer d'une année à l'autre : les mois sans données restent vides
        shown = Array.from({ length: 12 }, function (_, index) {
          var name = view + '-' + String(index + 1).padStart(2, '0')
          return months.filter(function (month) { return month.month == name })[0] || { month: name }
        })
      }
      items = shown.map(function (month, index) {
        var start = new Date(month.month + '-15')
        var axis = start.toLocaleDateString('fr-FR', { month: 'narrow' })
        // Longue durée : l'année, au premier mois et à chaque changement d'année
        if (shown.length > 13) axis = (index == 0 ? start.getMonth() < 9 : shown[index - 1].month.substring(0, 4) != month.month.substring(0, 4)) ? String(start.getFullYear()) : ''
        return { name: monthName(month.month), axis: axis, values: month }
      })
    }
    byId('charts').classList.toggle('epLong', items.length > 13)
    items.forEach(function (item) {
      item.values = Object.assign({}, item.values, { known_km: Math.max(0, (item.values.distance || 0) - (item.values.guess_km || 0)) })
    })
    var guessed = items.some(function (item) { return Math.round(item.values.guess_km) > 0 })
    byId('guessKey').style.display = guessed ? '' : 'none'
    chart('distance', items, guessed
      ? [{ key: 'known_km', name: '{{Trajets connus}}', color: '--ep-1' }, { key: 'guess_km', name: '{{Estimé}}', color: '--ep-1', light: true }]
      : [{ key: 'distance', name: '', color: '--ep-1' }], 0, 'km')
    chart('cost', items, [{ key: 'home', name: '{{Maison}}', color: '--ep-1' }, { key: 'away', name: '{{Services}}', color: '--ep-2' }], 2, '€')
    displayExtras(items, view == 'years' ? known : months)
    byId('months').closest('.epWide').hidden = view == 'years'
    byId('years').closest('.epWide').hidden = view != 'years'
    balance('years', years.map(function (year) { return [year, total(byYear[year])] }))
    balance('months', months.map(function (month) { return [monthName(month.month), month] }))
    if (isAdmin) displayEntry()
  }

  /** Consommation et température, économies, heures creuses, santé de la batterie. */
  function displayExtras(_items, _months) {
    var degrees = function (_value) { return number(_value, 0).replace('-0', '0') + ' °C' }
    _items.forEach(function (item) {
      var values = item.values
      values.rate = values.measured > 0 && values.used > 0 ? values.used / values.measured * 100 : 0
      if (values.temp_days > 0) item.notes = { rate: ['{{Température moyenne}} ' + degrees(values.temp_sum / values.temp_days)] }
    })
    chart('rate', _items, [{ key: 'rate', name: '', color: '--ep-1' }], 1, '', true)
    // La température est écrite sous le mois : deux échelles sur un même graphique se liraient mal
    var cold = _items.some(function (item) { return item.notes }) && _items.length <= 13
    byId('rateNote').textContent = cold ? '{{Sous les barres : la température moyenne, en °C.}}' : ''
    if (cold) {
      _items.forEach(function (item, index) {
        var cell = byId('rate').nextElementSibling.children[index]
        cell.appendChild(element('br'))
        cell.appendChild(document.createTextNode(item.notes ? number(item.values.temp_sum / item.values.temp_days, 0).replace('-0', '0') + '°' : '–'))
      })
    }

    byId('savingCard').style.display = data.fuel !== null ? '' : 'none'
    if (data.fuel !== null) {
      _items.forEach(function (item) {
        var month = item.values
        // Une année additionne ses mois : le prix du litre n'a de sens que pour un mois
        if (!month.month || !month.litre) return
        var waiting = month.litre_month && month.litre_month != month.month
        item.notes = Object.assign({}, item.notes, { saving: ['{{Prix du litre :}} ' + number(month.litre, 2) + ' €' + (waiting ? ' ({{moyenne de}} ' + monthName(month.litre_month) + ')' : '')] })
      })
      var compared = _months.filter(function (month) { return month.saving !== null })
      chart('saving', _items, [{ key: 'saving', name: '', color: '--ep-1' }], 2, '€')
      var all = data.months.filter(function (month) { return month.saving !== null })
      byId('savingNote').textContent = compared.length == 0 ? '{{Pas encore de coût de recharge connu sur cette durée.}}'
        : '{{Sur cette durée :}} ' + number(sum(compared, 'saving'), 0) + ' €. {{Depuis}} ' + monthName(all[0].month) + ' : ' + number(sum(all, 'saving'), 0) + ' €.'
      var fuels = { gazole: '{{gazole}}', sp95e10: 'SP95-E10', sp95: 'SP95' }
      if (data.fuel) byId('savingNote').textContent += ' {{Prix du litre : moyenne du mois en France}}, ' + fuels[data.fuel] + ' (Insee).'
    }

    var low = sum(_months, 'low_kwh')
    var high = sum(_months, 'high_kwh')
    var ever = data.months.some(function (month) { return month.low_kwh + month.high_kwh > 0 })
    byId('hoursCard').style.display = ever ? '' : 'none'
    if (ever) {
      chart('hours', _items, [{ key: 'low_kwh', name: '{{Heures creuses}}', color: '--ep-1' }, { key: 'high_kwh', name: '{{Heures pleines}}', color: '--ep-1', light: true }], 0, '')
      var shift = sum(_months, 'shift')
      byId('hoursNote').textContent = low + high == 0 ? '{{Aucune recharge connue à la maison sur cette durée.}}'
        : number(low / (low + high) * 100, 0) + ' % {{en heures creuses.}}' + (shift >= 1 ? ' {{Tout charger en heures creuses aurait économisé}} ' + number(shift, 0) + ' €.' : '')
    }
    displayHealth()

    var setup = byId('setup')
    var missing = [data.fuel !== null ? '' : '{{vos économies par rapport au carburant}}', data.hours || ever ? '' : '{{la part des recharges en heures creuses}}'].filter(Boolean)
    setup.style.display = missing.length && isAdmin ? '' : 'none'
    setup.textContent = '{{Pour afficher aussi}} ' + missing.join(' {{et}} ') + ', {{complétez la partie 4 ou 5 de la configuration du plugin.}}'
  }

  /** Courbe et non barres : l'échelle ne part pas de zéro, pour voir une usure lente. */
  function displayHealth() {
    var box = byId('soh')
    var points = data.health
    box.textContent = ''
    if (points.length == 0) {
      byId('sohNote').textContent = '{{Votre voiture n\'a pas encore envoyé cette valeur. Certains modèles ne la donnent pas.}}'
      return
    }
    var last = points[points.length - 1]
    byId('sohNote').textContent = number(last.soh, 1) + ' % {{en}} ' + monthName(last.month) + (points.length > 1 ? ', ' + number(points[0].soh, 1) + ' % {{en}} ' + monthName(points[0].month) : '') + '.'
    var rank = function (_month) { return Number(_month.substring(0, 4)) * 12 + Number(_month.substring(5)) }
    var values = points.map(function (point) { return point.soh })
    var top = Math.max(100, Math.ceil(Math.max.apply(null, values)))
    var bottom = Math.min(90, Math.floor((Math.min.apply(null, values) - 2) / 5) * 5)
    var width = Math.max(280, box.clientWidth || 560)
    var node = function (_parent, _tag, _attributes, _text) {
      var created = _parent.appendChild(document.createElementNS('http://www.w3.org/2000/svg', _tag))
      Object.keys(_attributes).forEach(function (name) { created.setAttribute(name, _attributes[name]) })
      if (_text !== undefined) created.textContent = _text
      return created
    }
    var span = rank(last.month) - rank(points[0].month)
    var x = function (_point) { return span ? 40 + (rank(_point.month) - rank(points[0].month)) / span * (width - 60) : width / 2 }
    var y = function (_value) { return 12 + (top - _value) / (top - bottom) * 130 }
    var svg = node(box, 'svg', { viewBox: '0 0 ' + width + ' 170', role: 'img', 'aria-label': byId('sohNote').textContent })
    ;[top, (top + bottom) / 2, bottom].forEach(function (value) {
      node(svg, 'line', { x1: 34, x2: width, y1: y(value), y2: y(value), stroke: 'rgba(128,128,128,.3)' })
      node(svg, 'text', { x: 30, y: y(value) + 4, 'text-anchor': 'end' }, number(value, value % 1 ? 1 : 0))
    })
    if (span) node(svg, 'polyline', { points: points.map(function (point) { return x(point) + ',' + y(point.soh) }).join(' '), fill: 'none', style: 'stroke:var(--ep-1);stroke-width:2' })
    points.forEach(function (point) {
      var dot = node(svg, 'circle', { cx: x(point), cy: y(point.soh), r: points.length > 40 ? 2 : 4, style: 'fill:var(--ep-1)' })
      node(dot, 'title', {}, monthName(point.month) + ' : ' + number(point.soh, 1) + ' %')
    })
    var short = function (_month) { return new Date(_month + '-15').toLocaleDateString('fr-FR', { month: 'short', year: 'numeric' }) }
    node(svg, 'text', { x: span ? 40 : width / 2, y: 164, 'text-anchor': span ? 'start' : 'middle' }, short(points[0].month))
    if (span) node(svg, 'text', { x: width - 4, y: 164, 'text-anchor': 'end' }, short(last.month))
  }

  /** Bilans, du plus récent au plus ancien. « ≈ » : une partie est calculée d'après les trajets. */
  function balance(_id, _rows) {
    var body = byId(_id)
    body.textContent = ''
    var rows = _rows.filter(function (item) { return hasData(item[1]) }).reverse()
    if (rows.length > 1) rows.push(['{{Total}}', total(rows.map(function (item) { return item[1] })), true])
    rows.forEach(function (item) {
      var values = item[1]
      var cost = values.home + values.away
      var manual = values.manual || {}
      var about = values.guess_kwh > 0 ? '≈ ' : ''
      var aboutCost = manual.home === undefined ? about : ''
      var row = body.appendChild(element('tr', null, item[2] ? 'epTotal' : ''))
      row.appendChild(element('td', item[0]))
      ;[
        (values.guess_km > Math.max(1, values.distance / 100) ? '≈ ' : '') + number(values.distance, 0), values.measured > 0 && values.used > 0 ? number(values.used / values.measured * 100, 1) : '–',
        about + number(values.home_kwh, 1), aboutCost + number(values.home, 2), number(values.away_kwh, 1), number(values.away, 2),
        aboutCost + number(cost, 2) + (values.unpriced ? ' *' : ''), values.distance > 0 ? number(cost / values.distance * 100, 2) : '–'
      ].forEach(function (text, index) {
        var cell = row.appendChild(element('td', text, 'epNum'))
        if (manual[entryKeys[index]] === undefined) return
        cell.title = '{{Saisi à la main}}'
        cell.appendChild(element('i', null, 'fas fa-pencil-alt epMark'))
      })
      if (isAdmin && _id == 'months') {
        var last = row.appendChild(element('td'))
        if (!item[2] && values.month < currentMonth()) {
          var change = last.appendChild(element('a', null, 'btn btn-xs btn-default'))
          change.title = '{{Modifier ce mois}}'
          change.appendChild(element('i', null, 'fas fa-pencil-alt'))
          change.addEventListener('click', function () {
            chooseEntry(values.month)
            entryPlace = window.scrollY
            byId('entryBox').open = true
            byId('entry').scrollIntoView({ block: 'center' })
            byId('entry').querySelector('input').focus()
          })
        }
      }
      if (values.unpriced) row.title = '* ' + values.unpriced + ' {{recharge(s) sans prix}}'
    })
    if (body.children.length == 0) empty(body, 10, '{{Aucune donnée sur cette durée.}}')
  }

  /* ------------------------------ Saisie d'un mois ----------------------------- */

  function currentMonth() {
    return day(new Date()).substring(0, 7)
  }

  function chooseEntry(_month) {
    byId('entryYear').value = _month.substring(0, 4)
    byId('entryMonth').value = _month.substring(5)
    fillEntry()
  }

  function entryInputs() {
    return Array.from(byId('entry').querySelectorAll('input'))
  }

  function plain(_value) {
    return String(_value).replace('.', ',')
  }

  /** Valeurs déjà saisies dans les cases, valeurs calculées en gris. */
  function fillEntry() {
    var name = byId('entryYear').value + '-' + byId('entryMonth').value
    var month = data.months.filter(function (item) { return item.month == name })[0]
    var manual = month ? month.manual : {}
    var entered = Object.keys(manual).length > 0
    entryInputs().forEach(function (input) {
      var key = input.dataset.key
      var auto = 0
      if (entered) auto = month.auto[key]
      else if (month) auto = key == 'rate' ? (month.measured > 0 ? Math.round(month.used / month.measured * 10000) / 100 : 0) : month[key]
      input.value = manual[key] === undefined ? '' : plain(manual[key])
      input.placeholder = auto ? plain(auto) : '–'
    })
    byId('entryClear').style.display = entered ? '' : 'none'
  }

  function displayEntry() {
    if (byId('entryMonth').options.length == 0) {
      for (var index = 1; index <= 12; index++) {
        byId('entryMonth').appendChild(new Option(new Date(2000, index - 1, 15).toLocaleDateString('fr-FR', { month: 'long' }), String(index).padStart(2, '0')))
      }
      var now = new Date()
      for (var year = now.getFullYear(); year >= now.getFullYear() - 9; year--) byId('entryYear').appendChild(new Option(year, year))
      chooseEntry(day(new Date(now.getFullYear(), now.getMonth() - 1, 15)).substring(0, 7))
    } else {
      fillEntry()
    }
  }

  /** Ferme la saisie et revient à la ligne du mois. Ce qui n'est pas enregistré est oublié. */
  function closeEntry() {
    fillEntry()
    byId('entryBox').open = false
    if (entryPlace !== null) window.scrollTo(0, entryPlace)
    entryPlace = null
  }

  function saveEntry(_clear) {
    var values = { action: 'month', month: byId('entryYear').value + '-' + byId('entryMonth').value }
    entryInputs().forEach(function (input) { values[input.dataset.key] = _clear ? '' : input.value.trim() })
    call(values, function () {
      $.fn.showAlert({ message: _clear ? '{{Valeurs calculées rétablies}}' : '{{Mois enregistré}}', level: 'success' })
      closeEntry()
      load()
    })
  }

  /* ---------------------------------- Véhicule -------------------------------- */

  function loadVehicle(_quiet) {
    var id = byId('vehicle').value
    call({ action: 'vehicle' }, function (result) {
      // Un autre véhicule a pu être choisi entre-temps
      if (byId('vehicle').value == id) displayVehicle(result)
    }, null, _quiet)
  }

  /** Les informations du widget complet, rangées par fiches. Une information inconnue n'est pas affichée. */
  function displayVehicle(_result) {
    var infos = _result.infos
    function has(_name) { return infos[_name] !== undefined && infos[_name] !== null && infos[_name] !== '' }
    function value(_name) { return has(_name) ? String(infos[_name]) : '' }
    function on(_name) { return Number(value(_name)) == 1 }
    function measure(_name, _unit, _digits) { return has(_name) ? Number(infos[_name]).toLocaleString('fr-FR', { maximumFractionDigits: _digits || 0 }) + ' ' + _unit : '' }
    function euros(_name) { return has(_name) ? number(Number(infos[_name]), 2) + ' €' : '' }
    function choice(_name, _yes, _no) { return has(_name) ? (on(_name) ? _yes : _no) : '' }
    function length(_name) { return Number(value(_name)) > 0 ? duration(Number(value(_name)) * 60) : '' }
    function join(_values) { return _values.filter(Boolean).join(' · ') }

    var photo = byId('photo')
    var picture = _result.picture || 'plugins/epeugeot/desktop/images/car.svg'
    photo.onerror = function () { photo.hidden = true }
    if (photo.getAttribute('src') != picture) {
      photo.hidden = false
      photo.src = picture
    }
    var level = Math.max(0, Math.min(100, Number(value('battery_level'))))
    var limit = Number(value('charge_limit')) || 100
    byId('level').textContent = has('battery_level') ? level + ' %' : '–'
    byId('autonomy').textContent = measure('autonomy', 'km')
    byId('fill').style.width = level + '%'
    byId('fill').className = level <= 10 ? 'epCritical' : level <= 25 ? 'epLow' : ''
    byId('mark').style.display = limit < 100 ? '' : 'none'
    byId('mark').style.left = limit + '%'
    var end = value('charging_end').split(' ').pop()
    byId('state').textContent = on('charging') ? '{{En charge}}' + (end ? ' · {{fin}} ' + end : '')
      : on('moving') ? join(['{{En route}}', Number(value('speed')) > 0 ? measure('speed', 'km/h') : ''])
      : on('ignition') ? '{{Contact mis}}'
      : on('plugged') && on('charge_scheduled') ? '{{Branchée}} · {{charge}} ' + value('charge_plan').toLowerCase()
      : on('plugged') ? value('charge_plan') || '{{Branchée, pas en charge}}'
      : has('battery_level') ? '{{Stationnée}}' : '{{En attente des données}}'
    byId('state').className = on('moving') && !on('charging') ? 'epMoving' : ''
    byId('updated').textContent = join([has('updated_at') ? '{{Données du}} ' + value('updated_at') : '', has('online') && !on('online') ? '{{Peugeot injoignable}}' : ''])

    var open = [['door_driver', '{{conducteur}}'], ['door_passenger', '{{passager}}'], ['door_rear_left', '{{arrière gauche}}'], ['door_rear_right', '{{arrière droite}}'],
      ['door_trunk', '{{coffre}}'], ['door_rear_window', '{{lunette}}'], ['door_roof_window', '{{toit}}']].filter(function (door) { return on(door[0]) }).map(function (door) { return door[1] })
    var opened = Number(value('doors_open')) > 0
    var alerts = Number(value('alerts')) > 0
    // Une ligne : symbole, nom, valeur, à signaler
    var cards = [
      ['fa-charging-station', '{{Charge}}', [
        ['fa-plug', '{{Prise}}', choice('plugged', '{{Branchée}}', '{{Non branchée}}')],
        ['fa-info-circle', '{{État}}', value('charging_status')],
        ['fa-bolt', '{{Vitesse de charge}}', on('charging') ? measure('charging_rate', 'km/h') : ''],
        ['fa-hourglass-half', '{{Temps restant}}', on('charging') ? length('charging_remaining') : ''],
        ['fa-calendar-check', '{{Départ de la charge}}', on('plugged') && !on('charging') ? value('charge_plan') : ''],
        ['fa-clock', '{{Heure réglée}}', value('charge_start_time')],
        ['fa-battery-three-quarters', '{{Limite de charge}}', has('charge_limit') ? (limit < 100 ? limit + ' %' : '{{Sans limite}}') : ''],
        ['fa-moon', '{{Arrêt en fin d\'heures creuses}}', on('offpeak_stop') ? value('offpeak_stop_at').replace(' ', ' {{à}} ') : ''],
        ['fa-history', '{{Dernière recharge}}', join([measure('last_charge_energy', 'kWh', 1), euros('last_charge_cost')])]
      ]],
      ['fa-battery-half', '{{Batterie et climatisation}}', [
        ['fa-battery-half', '{{Énergie batterie}}', measure('battery_energy', 'kWh', 1)],
        ['fa-heartbeat', '{{Santé batterie}}', measure('battery_soh', '%')],
        ['fa-car-battery', '{{Batterie 12 V}}', measure('battery_12v', '%')],
        ['fa-fan', '{{Climatisation}}', choice('precond', '{{En marche}}', '{{Arrêtée}}')],
        ['fa-thermometer-half', '{{Température extérieure}}', measure('outside_temp', '°C', 1)]
      ]],
      ['fa-lock', '{{Portes et sécurité}}', [
        [on('locked') ? 'fa-lock' : 'fa-lock-open', '{{Verrouillage}}', choice('locked', '{{Verrouillée}}', '{{Déverrouillée}}')],
        [opened ? 'fa-door-open' : 'fa-door-closed', '{{Ouvertures}}', has('doors_open') ? (opened ? open.join(', ') || value('doors_open') + ' {{ouverte(s)}}' : '{{Tout est fermé}}') : '', opened],
        ['fa-shield-alt', '{{Alarme}}', choice('alarm', '{{Active}}', '{{Inactive}}')]
      ]],
      ['fa-road', '{{Conduite}}', [
        ['fa-key', '{{Contact}}', choice('ignition', '{{Mis}}', '{{Coupé}}')],
        [on('at_home') ? 'fa-home' : 'fa-map-marker-alt', '{{Lieu}}', has('at_home') ? (on('at_home') ? '{{À la maison}}' : '{{À}} ' + measure('home_distance', 'km', 1) + ' {{de la maison}}') : ''],
        ['fa-road', '{{Compteur}}', measure('mileage', 'km')],
        ['fa-calendar-alt', '{{Distance du mois}}', measure('month_distance', 'km')],
        ['fa-route', '{{Dernier trajet}}', join([measure('trip_distance', 'km', 1), length('trip_duration')])],
        ['fa-leaf', '{{Consommation du dernier trajet}}', measure('trip_consumption', 'kWh/100 km', 1)]
      ]],
      ['fa-coins', '{{Coût des recharges}}', [
        ['fa-calendar-alt', '{{Ce mois}}', euros('month_cost')],
        ['fa-home', '{{Ce mois, maison}}', join([euros('month_home_cost'), measure('month_home_energy', 'kWh', 1)])],
        ['fa-calendar', '{{Cette année}}', euros('year_cost')],
        ['fa-home', '{{Cette année, maison}}', euros('year_home_cost')]
      ]],
      ['fa-wrench', '{{Entretien et alertes}}', [
        ['fa-exclamation-triangle', '{{Alertes}}', has('alerts') ? (alerts ? value('alerts_list') || value('alerts') : '{{Aucune}}') : '', alerts],
        ['fa-wrench', '{{Entretien dans}}', join([measure('maintenance_km', 'km'), measure('maintenance_days', '{{jours}}')])],
        ['fa-clipboard-check', '{{Contrôle technique}}', value('inspection_date'), has('inspection_days') && Number(value('inspection_days')) <= 30],
        ['fa-paper-plane', '{{Dernière commande}}', value('command_status')]
      ]]
    ]
    var box = byId('details')
    box.textContent = ''
    cards.forEach(function (card) {
      var lines = card[2].filter(function (line) { return line[2] !== '' })
      if (!lines.length) return
      var node = box.appendChild(element('div', null, 'epCard'))
      var title = node.appendChild(element('h4'))
      title.appendChild(element('i', null, 'fas ' + card[0]))
      title.appendChild(document.createTextNode(' ' + card[1]))
      lines.forEach(function (line) {
        var row = node.appendChild(element('div', null, 'epLine' + (line[3] ? ' epWarn' : '')))
        row.appendChild(element('i', null, 'fas ' + line[0]))
        row.appendChild(element('span', line[1]))
        row.appendChild(element('strong', line[2]))
      })
    })
  }

  /* ---------------------------------- Actions --------------------------------- */

  var tabs = ['Months', 'Trips', 'Charges', 'Vehicle']

  function press(_group, _button) {
    _group.querySelectorAll('button').forEach(function (button) { button.setAttribute('aria-pressed', button == _button) })
  }

  function firstDay() {
    var known = [data.since.trips, data.since.charges].filter(function (ts) { return ts !== null })
    return day(known.length ? new Date(Math.min.apply(null, known) * 1000) : new Date())
  }

  /** L'onglet ouvert est retrouvé au rechargement de la page. */
  function openTab(_name) {
    tabs.forEach(function (name) {
      byId('tab' + name).setAttribute('aria-selected', name == _name)
      byId('page' + name).hidden = name != _name
    })
    try { sessionStorage.setItem('epeugeotTab', _name) } catch (e) { /* stockage refusé par le navigateur */ }
    // Une carte dessinée dans un onglet fermé n'a pas de taille
    if (_name == 'Trips' && data) drawMap()
    if (_name == 'Vehicle') loadVehicle()
  }

  byId('vehicle').addEventListener('change', function () {
    load()
    if (!byId('pageVehicle').hidden) loadVehicle()
  })
  // Onglet Véhicule ouvert : ses valeurs sont relues chaque minute
  var timer = setInterval(function () {
    if (!panel.isConnected) return clearInterval(timer)
    if (!byId('pageVehicle').hidden && !document.hidden) loadVehicle(true)
  }, 60000)
  byId('period').addEventListener('click', function (event) {
    var button = event.target.closest('button')
    if (!button) return
    period = button.dataset.period
    press(byId('period'), button)
    // « Dates au choix » part des dates affichées, sans commencer en l'an 2000
    if (period == 'custom' && byId('from').value < '2001' && data) byId('from').value = firstDay()
    if (period == 'custom' && byId('to').value == day(new Date())) byId('to').value = ''
    applyPeriod()
  })
  byId('balance').addEventListener('click', function (event) {
    var button = event.target.closest('button')
    if (!button || !data) return
    view = button.dataset.view
    try { localStorage.setItem('epeugeotBalance', view) } catch (e) { /* stockage refusé par le navigateur */ }
    displayMonths()
    byId('balance').querySelector('[aria-pressed=true]').focus()
  })
  byId('all').addEventListener('click', function () { select(null, true) })
  tabs.forEach(function (name) { byId('tab' + name).addEventListener('click', function () { openTab(name) }) })
  function fullDay(_ts) {
    return new Date(_ts * 1000).toLocaleDateString('fr-FR')
  }

  /** Ce que contient le fichier choisi. Rien n'est encore ajouté. */
  function showImport(_result, _text) {
    var box = byId('importResult')
    var line = function (_line) { return box.appendChild(element('div', _line)) }
    var bills = _result.kind == 'bills'
    var trips = _result.kind == 'trips'
    box.textContent = ''
    line((trips ? '{{Trajets}}' : '{{Recharges}}') + ' : ' + number(_result.rows, 0) + ' {{lignes lues, du}} ' + fullDay(_result.from) + ' {{au}} ' + fullDay(_result.to) + '.')
    if (!bills) {
      line('{{À ajouter :}} ' + number(_result.added, 0) + ' (' + number(_result.total, 0) + (trips ? ' km' : ' kWh') + '). {{Déjà connus ou en double :}} ' + number(_result.known, 0) + '.').style.fontWeight = 'bold'
    }
    if (_result.unread > 0) line('{{Lignes illisibles, ignorées :}} ' + _result.unread + '.')
    if (_result.old > 0) line('{{Trop anciennes pour la durée de conservation choisie dans la configuration, ignorées :}} ' + _result.old + '.')
    if (_result.gaps.length > 0) {
      line('{{Le compteur kilométrique montre que des trajets manquent aussi dans le fichier :}}')
      _result.gaps.forEach(function (gap) {
        line('• {{du}} ' + fullDay(gap.from) + ' {{au}} ' + fullDay(gap.to) + ' : ' + number(gap.km, 0) + ' km')
      })
      line('{{Ces kilomètres seront estimés et répartis sur la période, avec le signe « ≈ », dans l\'onglet Bilans.}}')
    }
    if (!bills && _result.added == 0) {
      if (!_result.readings) return
      line('{{Le kilométrage au compteur de ce fichier est nouveau : ajoutez-le pour estimer les kilomètres manquants.}}')
    }
    var bar = box.appendChild(element('div', null, 'epFilters'))
    bar.style.marginTop = '8px'
    var service
    if (bills) {
      service = bar.appendChild(element('select', null, 'form-control'))
      service.setAttribute('aria-label', '{{Service}}')
      Object.keys(data.services).forEach(function (id) {
        if (id != 'home') service.appendChild(new Option(data.services[id], id))
      })
    }
    var add = bar.appendChild(element('a', '{{Ajouter à l\'historique}}', 'btn btn-success btn-sm'))
    add.addEventListener('click', function () {
      if (add.hasAttribute('disabled')) return
      add.setAttribute('disabled', 'disabled')
      call({ action: 'import', save: 1, service: service ? service.value : '', csv: _text }, function (result) {
        box.textContent = ''
        $.fn.showAlert({
          message: '{{Ajoutés :}} ' + result.added + (bills ? ', {{rapprochées :}} ' + result.matched : '') + ', {{déjà connus :}} ' + result.known,
          level: 'success'
        })
        load()
      }, function () { add.removeAttribute('disabled') })
    })
  }

  byId('from').addEventListener('change', load)
  byId('to').addEventListener('change', load)
  if (isAdmin) {
    byId('entryMonth').addEventListener('change', fillEntry)
    byId('entryYear').addEventListener('change', fillEntry)
    byId('entryCancel').addEventListener('click', closeEntry)
    byId('entry').addEventListener('keydown', function (event) {
      if (event.key == 'Escape') closeEntry()
    })
    byId('entryClear').addEventListener('click', function () { saveEntry(true) })
    byId('entry').addEventListener('submit', function (event) {
      event.preventDefault()
      saveEntry(false)
    })
  }
  // L'import de fichiers n'est pas proposé dans la version mobile
  if (byId('import')) {
    byId('importRemove').addEventListener('click', function () {
      if (!confirm('{{Retirer les trajets et recharges ajoutés par un fichier ? Les recharges d\'un service de recharge restent.}} (' + data.imported.trips + ' {{trajets}}, ' + data.imported.charges + ' {{recharges}})')) return
      call({ action: 'removeImported' }, load)
    })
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
        byId('importResult').textContent = '{{Lecture du fichier…}}'
        call({ action: 'import', save: 0, csv: text }, function (result) { showImport(result, text) }, function () { byId('importResult').textContent = '' })
      })
    })
  }
  try {
    if (tabs.indexOf(sessionStorage.getItem('epeugeotTab')) > 0) openTab(sessionStorage.getItem('epeugeotTab'))
  } catch (e) { /* stockage refusé par le navigateur */ }
  restorePeriod()
  try { view = localStorage.getItem('epeugeotBalance') || view } catch (e) { /* stockage refusé par le navigateur */ }
  applyPeriod()

  /** Appelée par la version mobile de Jeedom, avec le véhicule de la tuile touchée. */
  window.initEpeugeotPanel = function (_id) {
    if (!_id || byId('vehicle').value == _id || !Array.from(byId('vehicle').options).some(function (option) { return option.value == _id })) return
    byId('vehicle').value = _id
    byId('vehicle').dispatchEvent(new Event('change'))
  }
})()
