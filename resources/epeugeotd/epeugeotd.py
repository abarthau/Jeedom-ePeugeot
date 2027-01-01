#!/usr/bin/env python3
# This file is part of the Jeedom plugin epeugeot.
# Licensed under the GNU General Public License v3 or later.
"""
epeugeotd - démon Jeedom pour les véhicules électriques Peugeot.

- lit régulièrement l'état du véhicule dans l'API Peugeot ;
- reçoit les événements temps réel et envoie les commandes par MQTT ;
- répond aux demandes de Jeedom sur une socket locale (une ligne JSON, une réponse JSON).

Les jetons ne sont écrits dans aucun fichier : Jeedom les garde dans sa configuration chiffrée.
"""

import argparse
import hmac
import json
import logging
import os
import re
import signal
import socketserver
import sys
import threading
import time
from datetime import datetime, timedelta, timezone

import requests

import mapper
from evcnet import EvcCode, EvcError, EvcNet, summary
from psa import Psa, PsaError
from remote import Remote

LOG = logging.getLogger('epeugeotd')

ACTIVE_POLL = 120        # lecture en charge, en route ou en climatisation (secondes)
MIN_GAP = 60             # écart minimal entre deux lectures
SLOW_POLL = 6 * 3600     # entretien et alertes
KEEPALIVE = 4 * 3600     # le jeton des commandes doit être renouvelé régulièrement pour rester valable
RECONNECT = (10, 60, 120, 300, 900)
WAKE_LIMIT = (6, 1200)   # 6 réveils par 20 minutes : au-delà, Peugeot refuse
EVC_POLL = 3600          # recharges du portail EVC-net ; garde aussi sa session ouverte
EVC_RUNNING = 600        # pendant une recharge en cours
TRIP_HISTORY = 365       # jours de trajets demandés la première fois
STOP_WINDOW = 900        # durée pendant laquelle l'arrêt en fin d'heures creuses est tenté
STOP_RETRY = 300         # nouvel essai si la charge continue
LIMIT_RETRY = 900        # nouvel essai d'arrêt de charge si la limite reste dépassée


PROGRAMS_LABEL = 'Programmes de climatisation'


def mask(vin):
    return '...' + str(vin)[-4:]


class Jeedom:
    """Messages vers core/php/jeeEpeugeot.php."""

    def __init__(self, url, apikey):
        self.url, self.apikey = url, apikey

    def post(self, payload):
        """Réponse de Jeedom, ou None s'il n'a pas accepté le message."""
        try:
            # Clé dans un en-tête : dans l'adresse, elle resterait dans les journaux du serveur web
            response = requests.post(self.url, headers={'X-Epeugeot-Key': self.apikey}, json=payload, timeout=20,
                                     allow_redirects=False)
            data = response.json() if response.ok else {}
        except (requests.RequestException, ValueError) as e:
            LOG.warning('Jeedom injoignable : %s', type(e).__name__)
            return None
        if data.get('state') != 'ok':
            LOG.warning('Jeedom a refusé un message (HTTP %s)', response.status_code)
            return None
        return data.get('result') or {}


class Vehicle:
    def __init__(self, vin):
        self.vin = vin
        self.id = ''
        self.charge_limit = 100
        self.status = {}
        self.values = {}
        self.stamps = {}
        self.event = {}
        self.event_key = None
        self.live = {}            # groupe -> (valeurs, date du changement) reçus en temps réel
        self.last_poll = 0
        self.next_poll = 0
        self.next_slow = 0
        self.trip_mileage = None
        self.trips_since = None
        self.last_wake = 0
        self.limit_sent = 0
        self.stop_at = 0          # arrêt demandé en fin d'heures creuses
        self.stop_read = 0
        self.stop_sent = False
        self.stop_next = 0
        self.programs_sent = None     # (programmes, date) acceptés par la voiture
        self.programs_pending = None  # programmes envoyés, sans réponse pour l'instant
        self.programs_state = ('', '')

    @property
    def active(self):
        return any(self.values.get(name) for name in ('charging', 'moving', 'ignition', 'precond'))


class Daemon:
    def __init__(self, jeedom):
        self.jeedom = jeedom
        self.api = Psa(self.session_changed)
        self.remote = Remote(self.api, self.command_progress, self.vehicle_event)
        self.vehicles = {}
        self.country = 'FR'
        self.poll_interval = 300
        self.wake_interval = 0
        self.lock = threading.RLock()
        self.session_dirty = False
        self.session_loaded = False
        self.reload_wanted = True
        self.stopping = threading.Event()
        self.wakeup = threading.Event()
        self.wakes = []
        self.connect_failures = 0
        self.next_connect = 0
        self.next_keepalive = time.time() + KEEPALIVE
        self.auth_state = {}
        self.evcnet = EvcNet(self.evc_changed)
        self.evc_dirty = False
        self.evc_reported = None
        self.next_evc = 0

    # -- configuration et session --------------------------------------------

    def session_changed(self):
        self.session_dirty = True
        self.save_session()

    def save_session(self):
        # Peugeot remplace les jetons à chaque usage : s'ils étaient perdus, il faudrait se reconnecter
        if self.jeedom.post({'type': 'session', 'session': self.api.session}) is not None:
            self.session_dirty = False

    def load_config(self):
        config = self.jeedom.post({'type': 'hello'})
        if config is None:
            return False
        if not self.session_loaded:
            session = config.get('session')
            if isinstance(session, dict) and not self.api.session:
                self.api.session = session
            self.session_loaded = True
        self.country = config.get('country') or 'FR'
        self.poll_interval = max(MIN_GAP, int(config.get('poll') or 300))
        self.wake_interval = max(0, int(config.get('wake') or 0)) * 60
        vehicles = {}
        with self.lock:
            for item in config.get('vehicles') or []:
                vehicle = self.vehicles.get(item['vin']) or Vehicle(item['vin'])
                vehicle.id = item['id']
                vehicle.charge_limit = int(item.get('charge_limit') or 100)
                vehicle.stop_at = int(item.get('stop_at') or 0)
                vehicle.trips_since = vehicle.trips_since or item.get('trips_since')
                vehicle.next_poll = 0
                vehicles[vehicle.vin] = vehicle
            self.vehicles = vehicles
        self.remote.watch(list(vehicles))
        self.evcnet.configure(config.get('evcnet'))
        self.auth_state = {}
        LOG.info('Configuration lue : %d véhicule(s), lecture toutes les %d s', len(vehicles), self.poll_interval)
        return True

    def report_auth(self):
        """Prévient Jeedom quand une connexion est perdue ou retrouvée."""
        for scope, ok, used in (('account', self.api.logged_in, bool(self.api.session.get('refresh_token'))),
                                ('remote', self.api.remote_enabled, bool(self.api.session.get('otp')))):
            state = (ok, used)
            if self.auth_state.get(scope) != state:
                if self.jeedom.post({'type': 'auth', 'scope': scope, 'ok': ok, 'expired': used and not ok}) is not None:
                    self.auth_state[scope] = state

    # -- boucle principale -----------------------------------------------------

    def run(self):
        while not self.stopping.is_set():
            try:
                self.tick()
            except Exception:
                LOG.exception('Erreur inattendue')
            self.wakeup.wait(5)
            self.wakeup.clear()
        self.remote.close()
        if self.session_dirty:
            self.save_session()

    def tick(self):
        if self.reload_wanted:
            self.reload_wanted = not self.load_config()
            if self.reload_wanted:
                return
        if self.session_dirty:
            self.save_session()
        self.report_auth()
        self.read_charges()
        if not self.api.logged_in:
            return
        now = time.time()
        for vehicle in list(self.vehicles.values()):
            if now >= vehicle.next_poll:
                self.poll(vehicle)
        self.remote.expire()
        if self.api.remote_enabled and self.vehicles:
            self.keep_remote(now)
        for vehicle in list(self.vehicles.values()):
            self.offpeak_stop(vehicle)

    def keep_remote(self, now):
        if now >= self.next_keepalive:
            self.next_keepalive = now + KEEPALIVE
            try:
                self.api.remote_token()
            except PsaError as e:
                LOG.warning('%s', e)
        if not self.remote.connected and now >= self.next_connect:
            try:
                self.remote.connect()
                self.connect_failures = 0
            except PsaError as e:
                LOG.warning('%s', e)
                self.connect_failures += 1
            # Délai aussi après un succès : une connexion aussitôt coupée ne doit pas tourner en boucle
            self.next_connect = time.time() + RECONNECT[min(self.connect_failures, len(RECONNECT) - 1)]
        for vehicle in list(self.vehicles.values()):
            if self.wake_interval and vehicle.values.get('charging') and now - vehicle.last_wake >= self.wake_interval:
                try:
                    self.command(vehicle, 'wakeup')
                except PsaError as e:
                    vehicle.last_wake = now
                    LOG.warning('Réveil de %s : %s', mask(vehicle.vin), e)

    def poll(self, vehicle):
        vehicle.last_poll = time.time()
        vehicle.next_poll = vehicle.last_poll + self.poll_interval
        try:
            status = self.api.status(vehicle.id)
        except PsaError as e:
            LOG.warning('Lecture de %s : %s', mask(vehicle.vin), e)
            self.send_values(vehicle, {'online': 0})
            return
        if not status:
            LOG.warning("Peugeot n'a pas d'état pour %s", mask(vehicle.vin))
            self.send_values(vehicle, {'online': 0})
            return
        LOG.debug('État de %s : sections %s', mask(vehicle.vin), sorted(k for k in status if not k.startswith('_')))
        values, stamps = mapper.map_status(status)
        with self.lock:
            vehicle.status = status
            vehicle.stamps = stamps
            for group, (live, changed) in list(vehicle.live.items()):
                if stamps.get(group) and stamps[group] >= changed:
                    del vehicle.live[group]
                else:
                    values.update({name: value for name, value in live.items() if name in values})
        if 'precond_programs' in values:
            values['precond_programs'] = mapper.describe_slots(self.programs(vehicle))
        values['online'] = 1
        values.update(self.extras(vehicle, values))
        self.send_values(vehicle, values)
        if vehicle.active:
            vehicle.next_poll = vehicle.last_poll + min(self.poll_interval, ACTIVE_POLL)
        self.apply_charge_limit(vehicle)

    def extras(self, vehicle, values):
        """Données lues moins souvent. Certains véhicules ne les ont pas : ce n'est pas une erreur."""
        result = {}
        mileage = values.get('mileage')
        if not values.get('ignition') and not values.get('moving') and (mileage or 0) != vehicle.trip_mileage:
            try:
                trips = self.read_trips(vehicle)
                if trips:
                    result.update(mapper.map_trip(trips[-1]))
                vehicle.trip_mileage = mileage or 0
            except (PsaError, ValueError, TypeError, KeyError) as e:
                LOG.info('Trajets non lus : %s', e)
        if time.time() >= vehicle.next_slow:
            vehicle.next_slow = time.time() + SLOW_POLL
            for name, read, convert in (('Entretien', self.api.maintenance, mapper.map_maintenance),
                                        ('Alertes', self.api.alerts, mapper.map_alerts)):
                try:
                    result.update(convert(read(vehicle.id) or {}))
                except (PsaError, ValueError, TypeError, AttributeError) as e:
                    LOG.info('%s non lu : %s', name, e)
        return result

    def read_trips(self, vehicle):
        """Lit les trajets récents et les transmet à l'historique de Jeedom."""
        now = datetime.now(timezone.utc)
        week = now - timedelta(days=7)
        since = datetime.fromtimestamp(vehicle.trips_since, timezone.utc) - timedelta(days=1) if vehicle.trips_since \
            else now - timedelta(days=TRIP_HISTORY)
        try:
            trips = self.api.trips(vehicle.id, min(since, week))
        except PsaError:
            if vehicle.trips_since:
                raise
            trips = self.api.trips(vehicle.id, week)  # période trop longue pour certains comptes
        records = [record for record in map(mapper.map_trip_record, trips) if record]
        LOG.debug('Trajets de %s : %d', mask(vehicle.vin), len(records))
        for index in range(0, len(records), 100):
            if self.jeedom.post({'type': 'trips', 'vin': vehicle.vin, 'trips': records[index:index + 100]}) is None:
                return trips
        if records:
            vehicle.trips_since = records[-1]['start']
        return trips

    # -- recharges EVC-net -------------------------------------------------------

    def evc_changed(self):
        self.evc_dirty = True

    def evc_save(self):
        if self.evc_dirty and self.jeedom.post({'type': 'evc_session', 'session': self.evcnet.session()}) is not None:
            self.evc_dirty = False

    def read_charges(self, force=False):
        """Recharges facturées. Retourne leur nombre."""
        if self.evcnet.state == 'off' or (not force and (time.time() < self.next_evc or self.evcnet.state != 'ok')):
            return 0
        self.next_evc = time.time() + EVC_POLL
        count = 0
        try:
            charges = self.evcnet.charges()
            for index in range(0, len(charges), 100):
                self.jeedom.post({'type': 'charges', 'charges': charges[index:index + 100]})
            self.jeedom.post({'type': 'service', 'values': summary(charges, self.evcnet.running, datetime.now())})
            if self.evcnet.running:
                self.next_evc = time.time() + EVC_RUNNING
            count = len(charges)
            LOG.info('Portail de recharge : %d recharge(s) lue(s)', count)
        except EvcError as e:
            LOG.warning('%s', e)
            if force:
                raise PsaError(str(e)) from e
        finally:
            self.evc_save()
            expired = self.evcnet.state in ('code', 'login')
            if expired != self.evc_reported:
                # Message dans Jeedom : sans nouvelle connexion, les coûts ne seraient plus à jour
                if self.jeedom.post({'type': 'auth', 'scope': 'evcnet', 'ok': not expired, 'expired': expired and not force}) is not None:
                    self.evc_reported = expired
        return count

    def evc_login(self, action, *args):
        """Connexion demandée depuis la page de configuration."""
        try:
            action(*args)
        except EvcCode as e:
            if action == self.evcnet.verify:
                raise PsaError(str(e)) from e
            return {'code': True, 'count': 0}
        except EvcError as e:
            raise PsaError(str(e)) from e
        finally:
            self.evc_save()
        return dict({'code': False, 'count': self.read_charges(force=True)}, **self.evcnet.found)

    def send_values(self, vehicle, values):
        vehicle.values.update(values)
        # Déduit de l'ensemble : un événement temps réel ne contient que ce qui a changé
        plan = mapper.charge_plan(vehicle.values)
        if any(vehicle.values.get(name) != value for name, value in plan.items()):
            vehicle.values.update(plan)
            values = dict(values, **plan)
        self.jeedom.post({'type': 'update', 'vin': vehicle.vin, 'values': values})

    def apply_charge_limit(self, vehicle):
        if not vehicle.values.get('charging'):
            vehicle.limit_sent = 0
            return
        level = vehicle.values.get('battery_level')
        if vehicle.charge_limit >= 100 or level is None or level < vehicle.charge_limit:
            return
        if time.time() - vehicle.limit_sent < LIMIT_RETRY:
            return
        LOG.info('Limite de charge atteinte (%s %%) : arrêt de la charge', level)
        try:
            self.command(vehicle, 'charge_stop')
            vehicle.limit_sent = time.time()
        except PsaError as e:
            LOG.warning('Arrêt de charge à la limite impossible : %s', e)

    def offpeak_stop(self, vehicle):
        """Arrête la charge à la fin des heures creuses, si c'est demandé, puis oublie la demande."""
        now = time.time()
        if not vehicle.stop_at or now < vehicle.stop_at:
            return
        if vehicle.stop_read != vehicle.stop_at:
            vehicle.stop_read, vehicle.stop_sent, vehicle.stop_next = vehicle.stop_at, False, 0
            if now < vehicle.stop_at + STOP_WINDOW:
                self.poll(vehicle)  # la dernière lecture peut dater de plusieurs minutes
        charging = vehicle.values.get('charging')
        if now >= vehicle.stop_at + STOP_WINDOW:
            if charging:
                self.send_values(vehicle, {'command_status': "Arrêt en fin d'heures creuses : la charge continue"})
                LOG.warning("Fin des heures creuses : la charge n'a pas pu être arrêtée")
            self.offpeak_done(vehicle)
        elif not charging:
            if vehicle.stop_sent:
                self.offpeak_done(vehicle)
        elif now >= vehicle.stop_next:
            LOG.info('Fin des heures creuses : arrêt de la charge')
            try:
                self.command(vehicle, 'charge_stop')
                vehicle.stop_sent, vehicle.stop_next = True, now + STOP_RETRY
            except PsaError as e:
                vehicle.stop_next = now + 60
                LOG.warning("Arrêt en fin d'heures creuses : %s", e)
                self.send_values(vehicle, {'command_status': f"Arrêt en fin d'heures creuses : {e}"})

    def offpeak_done(self, vehicle):
        if self.jeedom.post({'type': 'offpeak_done', 'vin': vehicle.vin, 'stop_at': vehicle.stop_at}) is not None:
            vehicle.stop_at = 0

    # -- temps réel ------------------------------------------------------------

    def vehicle_event(self, vin, event):
        vehicle = self.vehicles.get(vin)
        if not vehicle:
            return
        date = mapper.parse_date(event.get('date'))
        key = (date or datetime.now(timezone.utc), event.get('obj_counter') or 0)
        changes = {}
        with self.lock:
            if vehicle.event_key and key < vehicle.event_key:
                return  # les événements peuvent arriver dans le désordre
            # Un événement répète toutes les valeurs, même périmées : seul un changement est fiable
            before, after = mapper.map_event(vehicle.event), mapper.map_event(event)
            known = bool(vehicle.event)
            vehicle.event, vehicle.event_key = event, key
            if not known:
                return
            for group, names in mapper.GROUPS.items():
                new = {name: after[name] for name in names if name in after}
                if new and new != {name: before[name] for name in names if name in before}:
                    vehicle.live[group] = (new, key[0])
                    if not vehicle.stamps.get(group) or key[0] > vehicle.stamps[group]:
                        changes.update(new)
            if changes:
                vehicle.next_poll = min(vehicle.next_poll, max(time.time() + 15, vehicle.last_poll + MIN_GAP))
        if changes:
            LOG.debug('Temps réel %s : %s', mask(vin), changes)
            self.send_values(vehicle, changes)

    def command_progress(self, vin, label, text, done, ok):
        LOG.info('%s : %s', label, text)
        vehicle = self.vehicles.get(vin)
        if not vehicle:
            return
        values = {'command_status': f'{label} : {text}'}
        if label == PROGRAMS_LABEL:
            vehicle.programs_state = ('sending' if not done else 'done' if ok else 'failed', text)
            if done:
                pending, vehicle.programs_pending = vehicle.programs_pending, None
                if ok and pending:
                    # La voiture les a acceptés : ils comptent avant même que Peugeot les redonne
                    vehicle.programs_sent = (pending, datetime.now(timezone.utc))
                    values['precond_programs'] = mapper.describe_slots(pending)
        self.send_values(vehicle, values)
        if done and ok:
            vehicle.next_poll = min(vehicle.next_poll, time.time() + 10)

    # -- commandes ---------------------------------------------------------------

    def programs(self, vehicle):
        """Programmes de climatisation de la voiture, selon la source la plus récente."""
        status_at = vehicle.stamps.get('precond')
        event_at = vehicle.event_key[0] if vehicle.event_key else None
        if vehicle.programs_sent:
            sent, at = vehicle.programs_sent
            live = ((vehicle.event.get('precond_state') or {}).get('programs')) and event_at and event_at > at
            read = mapper.programs_known(vehicle.status, {}) and status_at and status_at > at
            if not live and not read:
                return sent
            vehicle.programs_sent = None
        return mapper.command_programs(vehicle.status, vehicle.event, status_at, event_at)

    def show_programs(self, vehicle):
        if not vehicle.status:
            raise PsaError("État du véhicule pas encore lu : réessayez dans un instant")
        state, text = vehicle.programs_state
        return {'programs': mapper.show_programs(vehicle.programs_pending or self.programs(vehicle)), 'state': state, 'text': text,
                'known': bool(vehicle.programs_sent) or mapper.programs_known(vehicle.status, vehicle.event), 'polled': vehicle.last_poll}

    def save_programs(self, vehicle, rows):
        if not vehicle.status:
            raise PsaError("État du véhicule pas encore lu : réessayez dans un instant")
        if vehicle.programs_pending:
            raise PsaError('Un envoi est déjà en cours : attendez la réponse de la voiture')
        try:
            programs = mapper.read_programs(rows)
        except ValueError as e:
            raise PsaError(str(e))
        vehicle.programs_pending = programs
        vehicle.programs_state = ('sending', 'Envoyée')
        try:
            # L'état de la climatisation accompagne toujours les programmes : il est renvoyé tel quel
            self.remote.send(vehicle.vin, '/ThermalPrecond', {
                'asap': 'activate' if vehicle.values.get('precond') else 'deactivate', 'programs': programs}, PROGRAMS_LABEL)
        except Exception:
            vehicle.programs_pending, vehicle.programs_state = None, ('', '')
            raise

    def charge_program(self, vehicle):
        """Heure de charge différée déjà réglée : elle accompagne obligatoirement chaque ordre de charge."""
        _, details = mapper.electric(vehicle.status)
        start = mapper.parse_duration((details.get('charging') or {}).get('nextDelayedTime'))
        if start is not None:
            return {'hour': start // 60 % 24, 'minute': start % 60}
        program = (vehicle.event.get('charging_state') or {}).get('program') or {}
        if 0 <= (program.get('hour') if program.get('hour') is not None else -1) <= 23:
            return {'hour': program['hour'], 'minute': program.get('minute') or 0}
        return {'hour': 0, 'minute': 0}

    def command(self, vehicle, name, value=None):
        if name == 'refresh':
            vehicle.next_poll = vehicle.next_slow = 0
            vehicle.trip_mileage = None
            self.wakeup.set()
            return
        if name not in ('wakeup', 'horn', 'lights', 'lock', 'unlock') and not vehicle.status:
            # Ces ordres renvoient les programmes du véhicule : sans les connaître, ils seraient effacés
            raise PsaError("État du véhicule pas encore lu : réessayez dans un instant")
        if name == 'wakeup':
            now = time.time()
            self.wakes = [t for t in self.wakes if now - t < WAKE_LIMIT[1]]
            if len(self.wakes) >= WAKE_LIMIT[0]:
                raise PsaError('Trop de réveils : 6 au maximum par 20 minutes')
            self.wakes.append(now)
            vehicle.last_wake = now
            request = ('/VehCharge/state', {'action': 'state'}, 'Réveil')
        elif name == 'charge_start':
            request = ('/VehCharge', {'program': self.charge_program(vehicle), 'type': 'immediate'}, 'Démarrer la charge')
        elif name == 'charge_stop':
            request = ('/VehCharge', {'program': self.charge_program(vehicle), 'type': 'delayed'}, 'Arrêter la charge')
        elif name == 'charge_start_time_set':
            match = re.fullmatch(r'\s*([01]?\d|2[0-3])\s*[:hH]\s*([0-5]\d)\s*', str(value or ''))
            if not match:
                raise PsaError('Heure invalide : écrivez par exemple 22:30')
            kind = 'immediate' if vehicle.values.get('charging') else 'delayed'
            request = ('/VehCharge', {'program': {'hour': int(match.group(1)), 'minute': int(match.group(2))},
                                      'type': kind}, 'Heure de charge')
        elif name == 'charge_daily':
            request = ('/VehCharge/limit', {'action': 'daily'}, 'Charge limitée')
        elif name == 'charge_trip':
            request = ('/VehCharge/limit', {'action': 'trip'}, 'Charge complète')
        elif name in ('precond_start', 'precond_stop'):
            start = name == 'precond_start'
            request = ('/ThermalPrecond', {'asap': 'activate' if start else 'deactivate',
                                           'programs': vehicle.programs_pending or self.programs(vehicle)},
                       'Démarrer la climatisation' if start else 'Arrêter la climatisation')
        elif name in ('lock', 'unlock'):
            request = ('/Doors', {'action': name}, 'Verrouiller' if name == 'lock' else 'Déverrouiller')
        elif name == 'horn':
            request = ('/Horn', {'nb_horn': '2', 'action': 'activate'}, 'Klaxon')
        elif name == 'lights':
            request = ('/Lights', {'duration': '10', 'action': 'activate'}, 'Feux')
        else:
            raise PsaError(f'Commande inconnue : {name}')
        self.remote.send(vehicle.vin, *request)
        if name == 'charge_start' and vehicle.stop_at and time.time() >= vehicle.stop_at:
            self.offpeak_done(vehicle)  # charge relancée exprès après les heures creuses

    # -- demandes de Jeedom --------------------------------------------------------

    def handle(self, request):
        action = request.get('action')
        if action == 'ping':
            return {'account': self.api.logged_in, 'remote': self.api.remote_enabled,
                    'connected': self.remote.connected, 'evcnet': self.evcnet.state}
        if action == 'reload':
            self.reload_wanted = True
            self.wakeup.set()
            return {}
        if action == 'auth_url':
            return {'url': self.api.auth_url(request.get('country') or self.country)}
        if not self.session_loaded:
            raise PsaError('Le démon termine son démarrage : réessayez dans un instant')
        if action == 'evc_connect':
            self.evcnet.configure(None)  # oublie l'ancienne session
            self.evcnet.configure(request)
            return self.evc_login(self.evcnet.login)
        if action == 'evc_code':
            return self.evc_login(self.evcnet.verify, str(request.get('code') or ''))
        if action == 'evc_sync':
            if self.evcnet.state == 'off':
                raise PsaError('Compte de recharge non connecté : voir la configuration du plugin')
            return dict({'count': self.read_charges(force=True)}, **self.evcnet.found)
        if action == 'login':
            self.api.login(request.get('country') or self.country, request.get('code') or '')
            self.remote.close()
            self.wakeup.set()
            return {'vehicles': self.list_vehicles()}
        if action == 'vehicles':
            return {'vehicles': self.list_vehicles()}
        if action == 'sms':
            self.api.request_sms()
            return {}
        if action == 'activate':
            self.api.activate_remote(str(request.get('sms') or ''), str(request.get('pin') or ''))
            self.remote.close()
            self.next_connect = 0
            self.wakeup.set()
            return {}
        if action == 'logout':
            self.remote.close()
            self.api.session.clear()
            self.session_changed()
            self.wakeup.set()
            return {}
        if action == 'command':
            vehicle = self.vehicles.get(request.get('vin'))
            if not vehicle:
                raise PsaError('Véhicule inconnu du démon : vérifiez que son équipement est activé')
            self.command(vehicle, request.get('cmd'), request.get('value'))
            return {}
        if action in ('programs', 'save_programs'):
            vehicle = self.vehicles.get(request.get('vin'))
            if not vehicle:
                raise PsaError('Véhicule inconnu du démon : vérifiez que son équipement est activé')
            if action == 'save_programs':
                self.save_programs(vehicle, request.get('programs'))
            return self.show_programs(vehicle)
        raise PsaError(f'Action inconnue : {action}')

    def list_vehicles(self):
        vehicles = self.api.vehicles()
        for vehicle in vehicles:
            try:
                vehicle['services'] = self.api.rights(vehicle['vin'])
            except PsaError as e:
                LOG.info('Services du véhicule non lus : %s', e)
                vehicle['services'] = []
        return vehicles


class Server(socketserver.ThreadingTCPServer):
    allow_reuse_address = os.name != 'nt'
    daemon_threads = True

    def __init__(self, port, apikey, daemon):
        self.apikey, self.daemon = apikey, daemon
        super().__init__(('127.0.0.1', port), Handler)


class Handler(socketserver.StreamRequestHandler):
    timeout = 10

    def handle(self):
        try:
            request = json.loads(self.rfile.readline(65536))
            if not hmac.compare_digest(str(request.get('apikey', '')).encode(), self.server.apikey.encode()):
                LOG.error('Demande refusée : clé API incorrecte')
                return
        except (ValueError, OSError, AttributeError):
            return
        try:
            answer = {'state': 'ok', 'result': self.server.daemon.handle(request)}
        except PsaError as e:
            LOG.warning('%s', e)
            answer = {'state': 'error', 'message': str(e)}
        except Exception as e:
            LOG.exception('Erreur inattendue')
            answer = {'state': 'error', 'message': f'Erreur inattendue ({type(e).__name__}) : voir le log epeugeotd'}
        self.wfile.write(json.dumps(answer).encode() + b'\n')


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--loglevel', default='error')
    parser.add_argument('--port', type=int, default=55137)
    parser.add_argument('--callback', required=True)
    parser.add_argument('--pid', required=True)
    args = parser.parse_args()
    apikey = os.environ.pop('EPEUGEOT_APIKEY', '')  # pas dans les arguments : ils sont visibles de tous
    if not apikey:
        sys.exit('EPEUGEOT_APIKEY absente')

    level = {'debug': logging.DEBUG, 'info': logging.INFO, 'notice': logging.INFO, 'warning': logging.WARNING,
             'error': logging.ERROR}.get(args.loglevel, logging.CRITICAL)
    logging.basicConfig(level=logging.WARNING, format='[%(asctime)s][%(levelname)s] : %(message)s',
                        datefmt='%Y-%m-%d %H:%M:%S', stream=sys.stdout)
    LOG.setLevel(level)  # les bibliothèques restent à « warning » : en debug, elles écriraient les jetons

    daemon = Daemon(Jeedom(args.callback, apikey))

    def stop(*_):
        daemon.stopping.set()
        daemon.wakeup.set()

    signal.signal(signal.SIGTERM, stop)
    signal.signal(signal.SIGINT, stop)
    server = Server(args.port, apikey, daemon)
    threading.Thread(target=server.serve_forever, daemon=True).start()
    with open(args.pid, 'w', encoding='ascii') as file:
        file.write(str(os.getpid()))
    LOG.info('Démon démarré')
    try:
        daemon.run()
    finally:
        server.shutdown()
        if os.path.exists(args.pid):
            os.remove(args.pid)
        LOG.info('Démon arrêté')


if __name__ == '__main__':
    main()
