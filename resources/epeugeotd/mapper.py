# This file is part of the Jeedom plugin epeugeot.
# Licensed under the GNU General Public License v3 or later.
"""
Traduit les réponses de Peugeot en informations Jeedom : {logicalId: valeur}.

Aucun accès réseau ici. Une donnée que le véhicule ne fournit pas est simplement absente
du résultat : Jeedom ne crée alors pas la commande correspondante.
"""

import re
from datetime import datetime, timedelta, timezone

CHARGING_STATUS = {
    'InProgress': 'En charge', 'Finished': 'Terminée', 'Stopped': 'Arrêtée',
    'Disconnected': 'Inactive', 'Failure': 'En échec',
}
CHARGING_MODE = {'No': 'Aucune', 'Slow': 'Lente', 'Quick': 'Rapide'}
PRECOND_STATUS = {'Disabled': 'Arrêtée', 'Enabled': 'En marche', 'Finished': 'Terminée', 'Failure': 'En échec'}
IGNITION = {'Stop': 'Arrêté', 'StartUp': 'Démarré', 'Start': 'Démarré', 'Free': 'Libre', 'Undefined': 'Inconnu'}
OPENINGS = {
    'Driver': 'door_driver', 'Passenger': 'door_passenger', 'RearLeft': 'door_rear_left',
    'RearRight': 'door_rear_right', 'Trunk': 'door_trunk', 'RearWindow': 'door_rear_window',
    'RoofWindow': 'door_roof_window',
}
# Ordre des ouvrants dans les événements temps réel
EVENT_OPENINGS = ('door_driver', 'door_passenger', 'door_rear_left', 'door_rear_right', 'door_trunk')
DAYS = ('Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun')
DAYS_FR = ('lun', 'mar', 'mer', 'jeu', 'ven', 'sam', 'dim')
# Heure 34 : valeur de Peugeot pour un créneau jamais programmé
EMPTY_PROGRAM = {'day': [0] * 7, 'hour': 34, 'minute': 7, 'on': 0}

# Informations que les événements temps réel peuvent rafraîchir avant l'API
GROUPS = {
    'charging': ('charging', 'charging_status', 'plugged'),
    'lock': ('locked',),
    'doors': EVENT_OPENINGS + ('doors_open',),
    'precond': ('precond', 'precond_status'),
}


def dig(data, *path):
    for key in path:
        if isinstance(data, list):
            data = data[key] if isinstance(key, int) and len(data) > key else None
        elif isinstance(data, dict):
            data = data.get(key)
        else:
            return None
    return data


def parse_date(text):
    """Date ISO de l'API, en heure universelle. None si elle est absente ou illisible."""
    if not isinstance(text, str) or not text:
        return None
    text = re.sub(r'\.\d+', '', text.strip()).replace('Z', '+00:00')
    try:
        date = datetime.fromisoformat(text)
    except ValueError:
        return None
    return date if date.tzinfo else date.replace(tzinfo=timezone.utc)


def parse_duration(text):
    """Durée ISO 8601 (PT1H30M) en minutes."""
    match = re.fullmatch(r'P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)(?:\.\d+)?S)?)?', text or '')
    if not match:
        return None
    days, hours, minutes, seconds = (int(part or 0) for part in match.groups())
    return days * 1440 + hours * 60 + minutes + seconds // 60


def local(date):
    return date.astimezone().strftime('%d/%m/%Y %H:%M') if date else None


def electric(status):
    """L'API a deux formats : « energies » (récent, avec extension) et « energy » (ancien)."""
    for energy in status.get('energies') or []:
        if energy.get('type') == 'Electric':
            return energy, dig(energy, 'extension', 'electric') or {}
    for energy in status.get('energy') or []:
        if energy.get('type') == 'Electric':
            return energy, energy
    return {}, {}


def air_conditioning(status):
    # L'API écrit ce nom avec un ou deux « n » selon les véhicules
    return dig(status, 'preconditioning', 'airConditioning') or dig(status, 'preconditionning', 'airConditioning') or {}


def stamp(*candidates):
    for text in candidates:
        date = parse_date(text)
        if date:
            return date
    return None


def map_status(status):
    """Retourne (valeurs, dates) : les dates sont celles des groupes de GROUPS, pour l'arbitrage avec le temps réel."""
    values = {}
    top = status.get('updatedAt') or status.get('createdAt')

    def put(name, value, convert=None):
        if value is None:
            return
        if convert:
            try:
                value = convert(value)
            except (TypeError, ValueError):
                return
        values[name] = value

    def number(digits=0):
        return lambda value: round(float(value), digits) if digits else int(round(float(value)))

    def flag(value):
        return 1 if value else 0

    def label(labels):
        return lambda value: labels.get(value, str(value))

    # Batterie de traction et charge
    energy, details = electric(status)
    charge = details.get('charging') or {}
    battery = details.get('battery') or {}
    put('battery_level', energy.get('level'), number())
    put('autonomy', energy.get('autonomy'), number())
    state = charge.get('status')
    put('charging', None if state is None else state == 'InProgress', flag)
    put('charging_status', state, label(CHARGING_STATUS))
    put('plugged', charge.get('plugged'), flag)
    put('charging_mode', charge.get('chargingMode'), label(CHARGING_MODE))
    put('charging_rate', charge.get('chargingRate'), number())
    put('charging_type', charge.get('type'))
    remaining = parse_duration(charge.get('remainingTime'))
    if state is not None:
        remaining = (remaining or 0) if state == 'InProgress' else 0
        values['charging_remaining'] = remaining
        since = stamp(energy.get('updatedAt'), energy.get('createdAt'), top)
        values['charging_end'] = local(since + timedelta(minutes=remaining)) if remaining and since else ''
    start = parse_duration(charge.get('nextDelayedTime'))
    put('charge_start_time', None if start is None else f'{start // 60 % 24:02d}:{start % 60:02d}')
    put('battery_capacity', dig(battery, 'load', 'capacity'), lambda v: round(float(v) / 1000, 2))
    put('battery_energy', dig(battery, 'load', 'residual'), lambda v: round(float(v) / 1000, 2))
    put('battery_soh', dig(battery, 'health', 'capacity'), number())
    put('battery_resistance', dig(battery, 'health', 'resistance'), number())

    # Climatisation à distance
    clim = air_conditioning(status)
    put('precond', None if clim.get('status') is None else clim['status'] == 'Enabled', flag)
    put('precond_status', clim.get('status'), label(PRECOND_STATUS))
    if 'programs' in clim:
        values['precond_programs'] = describe_programs(clim['programs'])

    # Portes
    doors = status.get('doorsState') or {}
    locks = doors.get('lockedStates') or doors.get('lockedState')
    if locks:
        locks = [locks] if isinstance(locks, str) else locks
        # « CargoDoorsUnlocked », « DriverDoorUnlocked »... : une seule porte déverrouillée suffit
        values['locked'] = 0 if any('Unlocked' in lock for lock in locks) else 1
    opened = 0
    for opening in doors.get('opening') or []:
        is_open = flag(opening.get('state') == 'Open')
        opened += is_open
        if opening.get('identifier') in OPENINGS:
            values[OPENINGS[opening['identifier']]] = is_open
    if doors.get('opening'):
        values['doors_open'] = opened

    # Conduite
    put('mileage', dig(status, 'odometer', 'mileage'), number(1))
    put('moving', dig(status, 'kinetic', 'moving'), flag)
    put('speed', dig(status, 'kinetic', 'speed'), number())
    ignition = dig(status, 'ignition', 'type')
    put('ignition', None if ignition is None else ignition in ('StartUp', 'Start'), flag)
    put('ignition_status', ignition, label(IGNITION))
    put('driving_mode', dig(status, 'drivingBehavior', 'mode'))
    for belt in dig(status, 'safety', 'beltStatus') or []:
        name = {'Driver': 'belt_driver', 'Passenger': 'belt_passenger'}.get(belt.get('id'))
        if name:
            values[name] = flag(belt.get('belt') == 'Omission')

    # Position
    point = dig(status, 'lastPosition', 'geometry', 'coordinates') or []
    if len(point) >= 2 and None not in point[:2]:
        put('longitude', point[0], float)
        put('latitude', point[1], float)
        values['position'] = f'{point[1]},{point[0]}'
        if len(point) > 2:
            put('altitude', point[2], number())
    place = dig(status, 'lastPosition', 'properties') or {}
    put('heading', place.get('heading'), number())
    put('position_date', local(stamp(place.get('updatedAt'), place.get('createdAt'), dig(status, 'lastPosition', 'createdAt'))))

    # Divers
    put('outside_temp', dig(status, 'environment', 'air', 'temp'), number(1))
    put('daylight', dig(status, 'environment', 'luminosity', 'day'), flag)
    put('battery_12v', dig(status, 'battery', 'voltage'), number())
    alarm = dig(status, 'alarm', 'status', 'activation')
    put('alarm', None if alarm is None else alarm == 'Active', flag)
    privacy = dig(status, 'privacy', 'state')
    put('privacy', None if privacy is None else privacy != 'None', flag)
    put('updated_at', local(stamp(top)))

    stamps = {
        'charging': stamp(energy.get('updatedAt'), energy.get('createdAt'), top),
        'lock': stamp(doors.get('updatedAt'), doors.get('createdAt'), top),
        'precond': stamp(clim.get('updatedAt'), clim.get('createdAt'), top),
    }
    stamps['doors'] = stamps['lock']
    return values, stamps


def charge_plan(values):
    """La charge partira-t-elle seule à l'heure réglée dans le véhicule ?

    Peugeot donne toujours l'heure, même prise débranchée ou charge immédiate : elle ne suffit donc pas.
    « Stopped » est l'état d'un véhicule branché qui attend son heure.
    """
    if values.get('plugged') is None:
        return {}
    status, start = values.get('charging_status'), values.get('charge_start_time')
    scheduled = False
    if not values['plugged']:
        text = 'Prise non branchée'
    elif values.get('charging'):
        text = 'En charge'
    elif status == CHARGING_STATUS['Finished']:
        text = 'Charge terminée'
    elif status == CHARGING_STATUS['Failure']:
        text = 'Charge en échec'
    elif status == CHARGING_STATUS['Stopped'] and start:
        text, scheduled = f'Programmée à {start}', True
    else:
        text = 'Branchée, départ non confirmé'
    return {'charge_scheduled': 1 if scheduled else 0, 'charge_plan': text}


def map_event(event):
    """Partie fiable d'un événement temps réel. Le niveau de batterie n'en fait pas partie : il est souvent en retard."""
    values = {}
    charge = event.get('charging_state') or {}
    state = {0: 'Disconnected', 1: 'InProgress', 3: 'Stopped'}.get(charge.get('hmi_state'))
    if state:
        values['charging'] = 1 if state == 'InProgress' else 0
        values['charging_status'] = CHARGING_STATUS[state]
    if charge.get('cable_detected') is not None:
        values['plugged'] = 1 if charge['cable_detected'] == 0 else 0  # logique inversée : 0 = branché

    doors = event.get('doors_state') or {}
    lock = {1: 1, 3: 0}.get(doors.get('doors_locking_state'))  # 0 et 7 : manœuvre en cours
    if lock is not None:
        values['locked'] = lock
    openings = doors.get('doors_opening_state') or []
    if len(openings) >= len(EVENT_OPENINGS):
        for name, is_open in zip(EVENT_OPENINGS, openings):
            values[name] = 1 if is_open else 0
        values['doors_open'] = sum(values[name] for name in EVENT_OPENINGS)

    clim = {0: 'Disabled', 1: 'Enabled', 2: 'Finished'}.get((event.get('precond_state') or {}).get('status'))
    if clim:
        values['precond'] = 1 if clim == 'Enabled' else 0
        values['precond_status'] = PRECOND_STATUS[clim]
    return values


def map_trip(trip):
    values = {}
    distance = trip.get('distance')
    if distance is not None:
        values['trip_distance'] = round(float(distance), 1)
    duration = trip.get('duration')
    if isinstance(duration, str):
        minutes = parse_duration(duration)
    else:
        minutes = None if duration is None else round(float(duration) / 60)
    if minutes is not None:
        values['trip_duration'] = minutes
        if minutes and distance is not None:
            # Calculée : selon les véhicules, l'API donne cette vitesse en m/s ou en km/h
            values['trip_avg_speed'] = round(float(distance) * 60 / minutes)
    if dig(trip, 'kinetic', 'maxSpeed'):
        values['trip_max_speed'] = round(float(trip['kinetic']['maxSpeed']))
    for item in trip.get('energyConsumptions') or []:
        if item.get('type') == 'Electric':
            if item.get('consumption') is not None:
                values['trip_energy'] = round(float(item['consumption']) / 1000, 2)
            if item.get('avgConsumption') is not None:
                values['trip_consumption'] = round(float(item['avgConsumption']) / 1000, 1)
    for name, key in (('trip_start', 'startedAt'), ('trip_end', 'stoppedAt')):
        date = local(parse_date(trip.get(key)))
        if date:
            values[name] = date
    return values


def map_trip_record(trip):
    """Trajet pour l'historique de Jeedom, ou None s'il n'est pas daté."""
    start, end = parse_date(trip.get('startedAt')), parse_date(trip.get('stoppedAt'))
    duration = trip.get('duration')
    if start and not end and duration is not None:
        seconds = (parse_duration(duration) or 0) * 60 if isinstance(duration, str) else float(duration)
        end = start + timedelta(seconds=seconds)
    if not start or not end or trip.get('distance') is None:
        return None
    values = map_trip(trip)
    record = {'id': str(trip.get('id') or trip['startedAt']), 'start': int(start.timestamp()), 'end': int(end.timestamp()),
              'distance': values.get('trip_distance'), 'energy': values.get('trip_energy'),
              'max_speed': values.get('trip_max_speed')}
    for name, key in (('from', 'startPosition'), ('to', 'stopPosition')):
        point = dig(trip, key, 'geometry', 'coordinates') or []
        if len(point) >= 2 and None not in point[:2] and any(point[:2]):
            record[name + '_lon'], record[name + '_lat'] = float(point[0]), float(point[1])
    return {key: value for key, value in record.items() if value is not None}


def map_maintenance(data):
    values = {}
    for name, key in (('maintenance_km', 'mileageBeforeMaintenance'), ('maintenance_days', 'daysBeforeMaintenance')):
        if data.get(key) is not None:
            values[name] = int(data[key])
    return values


def map_alerts(data):
    alerts = dig(data, '_embedded', 'alerts')
    if alerts is None:
        return {}
    names = []
    for alert in alerts:
        if alert.get('active') and alert.get('type') and str(alert['type']) not in names:
            names.append(str(alert['type']))
    return {'alerts': len(names), 'alerts_list': ', '.join(names)}


# --------------------------------------------------------------------------- #
# Programmes de climatisation                                                  #
# --------------------------------------------------------------------------- #

def describe_programs(programs):
    texts = []
    for program in programs or []:
        start = parse_duration((program or {}).get('start'))
        if start is None:
            continue
        days = dig(program, 'occurence', 'day') or []
        names = ' '.join(DAYS_FR[DAYS.index(day)] for day in DAYS if day in days)
        state = '' if program.get('enabled') else ' (inactif)'
        texts.append(f'{start // 60 % 24:02d}:{start % 60:02d} {names}'.strip() + state)
    return ', '.join(texts)


def command_programs(status, event, status_at=None, event_at=None):
    """
    Programmes connus, au format des ordres. Un ordre de climatisation les remplace dans la voiture :
    il faut donc renvoyer ceux qui existent déjà, sinon ils seraient effacés.
    L'API suit l'application et le tableau de bord, les événements suivent les ordres : le plus récent l'emporte.
    """
    live = (((event or {}).get('precond_state') or {}).get('programs')) or {}
    result = {f'program{slot}': dict(EMPTY_PROGRAM) for slot in range(1, 5)}
    read = False
    for program in air_conditioning(status).get('programs') or []:
        start = parse_duration((program or {}).get('start'))
        days = dig(program, 'occurence', 'day')
        slot = (program or {}).get('slot')
        if start is None or not days or slot not in (1, 2, 3, 4):
            continue
        read = True
        result[f'program{slot}'] = {
            'day': [1 if day in days else 0 for day in DAYS],
            'hour': start // 60 % 24, 'minute': start % 60, 'on': 1 if program.get('enabled') else 0,
        }
    if live and not (read and status_at and event_at and status_at > event_at):
        return {name: live.get(name) or dict(EMPTY_PROGRAM) for name in result}
    return result


def programs_known(status, event):
    """Faux si Peugeot n'a donné aucun programme : en envoyer effacerait peut-être ceux de la voiture."""
    return bool(((event or {}).get('precond_state') or {}).get('programs')) or 'programs' in air_conditioning(status)


def show_programs(programs):
    """Les quatre créneaux pour la page de réglage. Une heure vide : créneau libre."""
    rows = []
    for slot in range(1, 5):
        program = programs[f'program{slot}']
        hour, minute = program.get('hour'), program.get('minute') or 0
        used = isinstance(hour, int) and 0 <= hour <= 23
        days = [1 if day else 0 for day in (program.get('day') or [])][:7]
        rows.append({'time': f'{hour:02d}:{minute:02d}' if used else '', 'days': days + [0] * (7 - len(days)),
                     'on': 1 if used and program.get('on') else 0})
    return rows


def describe_slots(programs):
    return ', '.join(
        f"{row['time']} {' '.join(name for name, day in zip(DAYS_FR, row['days']) if day)}".strip() + ('' if row['on'] else ' (inactif)')
        for row in show_programs(programs) if row['time'])


def read_programs(rows):
    """Contraire de show_programs, avec contrôle : ValueError si un créneau est incorrect."""
    if not isinstance(rows, list) or len(rows) != 4:
        raise ValueError('Quatre créneaux sont attendus')
    programs = {}
    for slot, row in enumerate(rows, 1):
        row = row if isinstance(row, dict) else {}
        time, days = str(row.get('time') or ''), row.get('days')
        if time == '':
            programs[f'program{slot}'] = dict(EMPTY_PROGRAM, day=[0] * 7)
            continue
        if not re.fullmatch(r'([01]\d|2[0-3]):[0-5]\d', time):
            raise ValueError(f'Programme {slot} : heure incorrecte')
        if not isinstance(days, list) or len(days) != 7:
            raise ValueError(f'Programme {slot} : jours incorrects')
        days = [1 if str(day) == '1' else 0 for day in days]
        if not any(days):
            raise ValueError(f'Programme {slot} : choisissez au moins un jour, ou effacez ce programme')
        programs[f'program{slot}'] = {'day': days, 'hour': int(time[:2]), 'minute': int(time[3:]),
                                      'on': 1 if str(row.get('on')) == '1' else 0}
    return programs
