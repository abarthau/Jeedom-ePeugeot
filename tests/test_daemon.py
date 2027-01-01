"""Le vrai démon face à une API, un serveur OTP, un serveur MQTT et un Jeedom simulés."""
import copy
import json
import logging
import socket
import threading
import time
import unittest
from unittest.mock import patch

from fakes import FakeApi, FakeBroker, FakeOtp, FakePortal
from test_mapper import RECENT

import epeugeotd
import psa
import remote

VIN = 'VINTEST0000001234'
logging.disable(logging.CRITICAL)


def wait(check, seconds=8):
    end = time.time() + seconds
    while time.time() < end:
        if check():
            return True
        time.sleep(0.02)
    return False


class DaemonTest(unittest.TestCase):
    def setUp(self):
        self.otp = FakeOtp()
        self.api = FakeApi(copy.deepcopy(RECENT))
        self.api.otp_check = self.otp.expected
        self.broker = FakeBroker(lambda token: token == self.api.remote_valid)
        self.api.config = {'session': None, 'country': 'FR', 'poll': 300, 'wake': 0,
                           'vehicles': [{'vin': VIN, 'id': 'api1', 'charge_limit': 100}]}
        for patcher in (patch.object(psa, 'API', self.api.url), patch.dict(psa.APP, {'oauth_url': self.api.url}),
                        patch('otp.Otp.__init__.__defaults__', ('', self.otp.url)),
                        patch('otp.Otp.load.__func__.__defaults__', (self.otp.url,))):
            patcher.start()
            self.addCleanup(patcher.stop)
        self.daemon = self.start()

    def start(self):
        daemon = epeugeotd.Daemon(epeugeotd.Jeedom(self.api.url + '/jeedom', 'KEY'))
        daemon.remote.host, daemon.remote.port, daemon.remote.tls = '127.0.0.1', self.broker.port, False
        self.addCleanup(daemon.remote.close)
        return daemon

    def login(self, activate=True):
        self.daemon.tick()
        result = self.daemon.handle({'action': 'login', 'country': 'FR',
                                     'code': 'mymap://oauth2redirect/fr?code=GOODCODE&scope=openid'})
        if activate:
            self.daemon.handle({'action': 'sms'})
            self.daemon.handle({'action': 'activate', 'sms': '123456', 'pin': '4321'})
        self.daemon.tick()
        return result

    def command(self, name, value=None):
        before = len(self.broker.commands)
        self.daemon.handle({'action': 'command', 'vin': VIN, 'cmd': name, 'value': value})
        self.assertTrue(wait(lambda: len(self.broker.commands) > before))
        return self.broker.commands[-1]

    def answer(self, command, **fields):
        self.broker.publish('psa/RemoteServices/to/cid/AP-CUSTOMER/x',
                            dict(fields, correlation_id=command[1]['correlation_id'], vin=VIN))

    def status_is(self, text):
        return wait(lambda: text in self.api.values().get('command_status', ''))

    def test_login_and_reading(self):
        self.assertIn('/am/oauth2/authorize?client_id=', self.daemon.handle({'action': 'auth_url', 'country': 'FR'})['url'])
        vehicle = self.login(activate=False)['vehicles'][0]
        self.assertEqual((vehicle['vin'], vehicle['services']), (VIN, ['E-Remote']))
        values = self.api.values()
        self.assertEqual((values['battery_level'], values['online'], values['maintenance_km']), (63, 1, 12000))
        self.assertEqual((values['trip_distance'], values['trip_duration']), (30.0, 30))
        with self.assertRaisesRegex(psa.PsaError, 'non activées'):
            self.daemon.handle({'action': 'command', 'vin': VIN, 'cmd': 'lock'})

    def test_trip_history(self):
        self.login(activate=False)
        trips = [trip for message in self.api.messages if message['type'] == 'trips' for trip in message['trips']]
        self.assertEqual([(t['id'], t['distance'], t['end'] - t['start']) for t in trips], [('1', 3.0, 600), ('2', 30.0, 1800)])
        self.assertEqual((trips[1]['from_lat'], trips[1]['from_lon'], trips[1]['energy']), (48.1, 2.1, 5.4))
        first = self.api.trip_queries[0]
        self.daemon.vehicles[VIN].trip_mileage = None
        self.daemon.poll(self.daemon.vehicles[VIN])
        self.assertLess(first, self.api.trip_queries[-1])  # un an la première fois, puis seulement les derniers jours

    def test_charging_account(self):
        portal = FakePortal(two_factor=True)
        self.daemon.tick()
        account = {'url': portal.url, 'user': 'moi', 'password': 'secret'}
        self.assertEqual(self.daemon.handle(dict(account, action='evc_connect')), {'code': True, 'count': 0})
        with self.assertRaisesRegex(psa.PsaError, 'refusé'):
            self.daemon.handle({'action': 'evc_code', 'code': '999999'})
        self.assertEqual(self.daemon.handle({'action': 'evc_code', 'code': '123456'}),
                         {'code': False, 'count': 2, 'spots': 0, 'rows': 3})
        self.assertEqual(self.daemon.handle({'action': 'ping'})['evcnet'], 'ok')
        charges = [charge for message in self.api.messages if message['type'] == 'charges' for charge in message['charges']]
        self.assertEqual(sorted(charge['id'] for charge in charges), ['evc:11', 'evc:13'])
        service = [message['values'] for message in self.api.messages if message['type'] == 'service'][-1]
        self.assertEqual((service['total_count'], service['total_energy']), (2, 27.5))
        # Après un redémarrage : session reprise ; une fois expirée, un seul message et aucune connexion
        session = [message['session'] for message in self.api.messages if message['type'] == 'evc_session'][-1]
        self.api.config['evcnet'] = dict(account, session=session)
        other = self.start()
        other.tick()
        self.assertEqual(other.evcnet.state, 'ok')
        portal.sessions.clear()
        posts = len(portal.posts)
        for _ in range(3):
            other.next_evc = 0
            other.tick()
        alerts = [message for message in self.api.messages if message.get('scope') == 'evcnet' and message['expired']]
        self.assertEqual((len(portal.posts), len(alerts)), (posts, 1))

    def test_bad_code(self):
        self.daemon.tick()
        with self.assertRaises(psa.LoginRequired):
            self.daemon.handle({'action': 'login', 'country': 'FR', 'code': 'BAD'})

    def test_commands(self):
        self.login()
        self.assertEqual(self.otp.errors, [])
        self.assertTrue(wait(lambda: len(self.broker.topics) == 2))
        self.assertEqual(self.broker.topics, ['psa/RemoteServices/to/cid/AP-CUSTOMER/#',
                                              'psa/RemoteServices/events/MPHRTServices/' + VIN])
        expected = {
            'wakeup': ('/VehCharge/state', {'action': 'state'}),
            'charge_start': ('/VehCharge', {'program': {'hour': 22, 'minute': 30}, 'type': 'immediate'}),
            'charge_stop': ('/VehCharge', {'program': {'hour': 22, 'minute': 30}, 'type': 'delayed'}),
            'charge_daily': ('/VehCharge/limit', {'action': 'daily'}),
            'charge_trip': ('/VehCharge/limit', {'action': 'trip'}),
            'lock': ('/Doors', {'action': 'lock'}), 'unlock': ('/Doors', {'action': 'unlock'}),
            'horn': ('/Horn', {'nb_horn': '2', 'action': 'activate'}),
            'lights': ('/Lights', {'duration': '10', 'action': 'activate'}),
        }
        for name, (service, parameters) in expected.items():
            topic, data = self.command(name)
            self.assertEqual(topic, 'psa/RemoteServices/from/cid/AP-CUSTOMER' + service)
            self.assertEqual((data['req_parameters'], data['vin'], data['access_token']),
                             (parameters, VIN, self.api.remote_valid))
        _, data = self.command('precond_start')
        self.assertEqual(data['req_parameters']['asap'], 'activate')
        self.assertEqual(data['req_parameters']['programs']['program2']['hour'], 7)
        _, data = self.command('charge_start_time_set', '6h05')
        self.assertEqual(data['req_parameters']['program'], {'hour': 6, 'minute': 5})
        with self.assertRaisesRegex(psa.PsaError, 'Heure invalide'):
            self.daemon.handle({'action': 'command', 'vin': VIN, 'cmd': 'charge_start_time_set', 'value': '25:00'})

    def test_programs(self):
        self.login()
        show = lambda **more: self.daemon.handle(dict({'action': 'programs', 'vin': VIN}, **more))
        first = show()
        self.assertEqual((first['known'], first['state'], len(first['programs'])), (True, '', 4))
        self.assertEqual(first['programs'][1], {'time': '07:30', 'days': [1, 0, 0, 0, 1, 0, 0], 'on': 1})
        self.assertEqual(first['programs'][0]['time'], '')
        rows = copy.deepcopy(first['programs'])
        rows[0] = {'time': '06:45', 'days': [0, 1, 1, 0, 0, 0, 0], 'on': 1}
        rows[1]['on'] = 0

        def save(value):
            before = len(self.broker.commands)
            self.daemon.handle({'action': 'save_programs', 'vin': VIN, 'programs': value})
            self.assertTrue(wait(lambda: len(self.broker.commands) > before))
            return self.broker.commands[-1]

        command = save(rows)
        sent = command[1]['req_parameters']
        self.assertTrue(command[0].endswith('/ThermalPrecond'))
        self.assertEqual((sent['asap'], sorted(sent['programs'])), ('deactivate', ['program1', 'program2', 'program3', 'program4']))
        self.assertEqual(sent['programs']['program1'], {'day': [0, 1, 1, 0, 0, 0, 0], 'hour': 6, 'minute': 45, 'on': 1})
        self.assertEqual((sent['programs']['program2']['on'], sent['programs']['program3']['hour']), (0, 34))
        self.assertEqual(show()['state'], 'sending')
        with self.assertRaisesRegex(psa.PsaError, 'déjà en cours'):
            self.daemon.handle({'action': 'save_programs', 'vin': VIN, 'programs': rows})
        # Refus : les programmes de la voiture restent ceux d'avant
        self.answer(command, return_code='300')
        self.assertTrue(wait(lambda: show()['state'] == 'failed'))
        self.assertEqual(show()['programs'], first['programs'])
        # Accord : ils comptent aussitôt, et un démarrage de la climatisation ne les efface pas
        self.answer(save(rows), return_code='0')
        self.assertTrue(wait(lambda: show()['state'] == 'done'))
        self.assertEqual(show()['programs'], rows)
        self.assertTrue(wait(lambda: '06:45 mar mer' in self.api.values().get('precond_programs', '')))
        self.daemon.poll(self.daemon.vehicles[VIN])  # Peugeot donne encore les anciens
        self.assertIn('06:45 mar mer', self.api.values()['precond_programs'])
        _, data = self.command('precond_start')
        self.assertEqual(data['req_parameters']['programs']['program1']['hour'], 6)
        # Climatisation en marche : l'enregistrement ne l'arrête pas
        self.daemon.vehicles[VIN].values['precond'] = 1
        self.assertEqual(save(rows)[1]['req_parameters']['asap'], 'activate')

    def test_wrong_programs(self):
        self.login()
        empty = {'time': '', 'days': [0] * 7, 'on': 0}
        for rows, text in ((None, 'Quatre'), ([empty] * 3, 'Quatre'), ([dict(empty, time='25:00')] + [empty] * 3, 'heure'),
                           ([empty, dict(empty, time='07:00')] + [empty] * 2, 'au moins un jour'), ([dict(empty, time='07:00', days='x')] + [empty] * 3, 'jours')):
            with self.assertRaisesRegex(psa.PsaError, text):
                self.daemon.handle({'action': 'save_programs', 'vin': VIN, 'programs': rows})
        self.assertEqual(self.broker.commands, [])

    def test_answers(self):
        self.login()
        command = self.command('lock')
        self.answer(command, process_code='901')
        self.assertTrue(self.status_is('Réveil du véhicule'))
        self.answer(command, return_code='0')
        self.assertTrue(self.status_is('Verrouiller : Réussie'))
        self.answer(self.command('lock'), return_code='300', resp_data={'lock_resp_state': 2})
        self.assertTrue(self.status_is('une porte est ouverte'))
        # Jeton refusé : renouvelé, et la même commande repart une seule fois
        command, token = self.command('lights'), self.api.remote_valid
        self.answer(command, return_code='400')
        self.assertTrue(wait(lambda: self.broker.commands[-1][1]['access_token'] != token))
        self.assertEqual(self.broker.commands[-1][1]['correlation_id'], command[1]['correlation_id'])
        self.answer(command, return_code='400')
        self.assertTrue(self.status_is('Feux : Échec'))
        self.answer(self.command('horn'), return_code='400',
                    reason='[authorization.denied.cvs.response.no.matching.service.key]')
        self.assertTrue(self.status_is("abonnement"))
        self.command('lock')
        for request in self.daemon.remote.pending.values():
            request['sent'] -= 1000
        self.daemon.remote.expire()
        self.assertTrue(self.status_is('aucune réponse'))

    def test_wakeup_limit(self):
        self.login()
        for _ in range(6):
            self.command('wakeup')
        with self.assertRaisesRegex(psa.PsaError, 'Trop de réveils'):
            self.daemon.handle({'action': 'command', 'vin': VIN, 'cmd': 'wakeup'})

    def test_charge_plan_follows_events(self):
        self.login()
        vehicle = self.daemon.vehicles[VIN]
        sent = lambda: [m['values'] for m in self.api.messages if m['type'] == 'update'][-1]
        self.daemon.send_values(vehicle, {'plugged': 1, 'charging': 0, 'charging_status': 'Arrêtée', 'charge_start_time': '22:30'})
        self.assertEqual((sent()['charge_scheduled'], sent()['charge_plan']), (1, 'Programmée à 22:30'))
        self.daemon.send_values(vehicle, {'mileage': 12})
        self.assertNotIn('charge_plan', sent())
        self.daemon.send_values(vehicle, {'plugged': 0})
        self.assertEqual((sent()['charge_scheduled'], sent()['charge_plan']), (0, 'Prise non branchée'))

    def test_events(self):
        self.login()
        wait(lambda: len(self.broker.topics) == 2)
        topic = 'psa/RemoteServices/events/MPHRTServices/' + VIN

        def event(date, counter, lock):
            self.broker.publish(topic, {'vin': VIN, 'date': date, 'obj_counter': counter,
                                        'doors_state': {'doors_locking_state': lock}})

        vehicle = self.daemon.vehicles[VIN]
        event('2027-01-01T10:05:00Z', 1, 3)
        self.assertTrue(wait(lambda: vehicle.event))
        event('2027-01-01T10:06:00Z', 2, 1)
        self.assertTrue(wait(lambda: self.api.values()['locked'] == 1))
        event('2027-01-01T10:04:00Z', 9, 3)  # en retard : ignoré
        time.sleep(0.2)
        self.daemon.poll(vehicle)            # API encore sur l'ancien état : le temps réel l'emporte
        self.assertEqual(self.api.values()['locked'], 1)
        self.api.status['doorsState'].update(updatedAt='2027-01-01T10:07:00Z')
        self.daemon.poll(vehicle)            # API plus récente : elle reprend la main
        self.assertEqual(self.api.values()['locked'], 0)

    def test_charge_limit(self):
        self.api.config['vehicles'][0]['charge_limit'] = 80
        self.login()
        vehicle = self.daemon.vehicles[VIN]
        self.assertEqual(self.broker.commands, [])
        self.api.status['energies'][0]['level'] = 80
        self.daemon.poll(vehicle)
        self.daemon.poll(vehicle)
        self.assertTrue(wait(lambda: self.broker.commands))
        time.sleep(0.2)
        self.assertEqual(len(self.broker.commands), 1)  # un seul ordre malgré deux lectures
        self.assertEqual(self.broker.commands[0][1]['req_parameters']['type'], 'delayed')

    def test_offpeak_stop(self):
        self.login()
        vehicle = self.daemon.vehicles[VIN]
        done = lambda: [m['stop_at'] for m in self.api.messages if m['type'] == 'offpeak_done']
        vehicle.stop_at = time.time() + 60
        self.daemon.offpeak_stop(vehicle)
        self.assertEqual(self.broker.commands, [])    # pas encore l'heure
        vehicle.stop_at = at = int(time.time()) - 1
        for _ in range(3):
            self.daemon.offpeak_stop(vehicle)
        self.assertTrue(wait(lambda: self.broker.commands))
        time.sleep(0.2)
        self.assertEqual(len(self.broker.commands), 1)
        self.assertEqual((self.broker.commands[0][1]['req_parameters']['type'], done()), ('delayed', []))
        vehicle.stop_next = 0
        self.daemon.offpeak_stop(vehicle)             # la charge continue : nouvel essai
        self.assertTrue(wait(lambda: len(self.broker.commands) == 2))
        vehicle.values['charging'] = 0
        self.daemon.offpeak_stop(vehicle)
        self.assertEqual((done(), vehicle.stop_at), ([at], 0))
        # Charge relancée exprès juste après : elle n'est pas arrêtée
        vehicle.stop_at = at = int(time.time()) - 2
        self.command('charge_start')
        self.assertEqual((done()[-1], vehicle.stop_at), (at, 0))
        # Aucune charge, ou démon relancé trop tard : la demande est oubliée sans ordre
        count = len(self.broker.commands)
        vehicle.stop_at = at = int(time.time()) - 1000
        self.daemon.offpeak_stop(vehicle)
        self.assertEqual((done()[-1], vehicle.stop_at, len(self.broker.commands)), (at, 0, count))

    def test_tokens(self):
        self.login()
        session = self.daemon.api.session
        # Jeton refusé par l'API : renouvelé une fois, et la session est aussitôt confiée à Jeedom
        self.api.valid = 'autre'
        self.daemon.poll(self.daemon.vehicles[VIN])
        self.assertEqual(self.daemon.vehicles[VIN].values['online'], 1)
        saved = [m for m in self.api.messages if m['type'] == 'session'][-1]['session']
        self.assertEqual(saved['refresh_token'], self.api.refresh)
        # Jeedom indisponible pendant un renouvellement : la session est renvoyée plus tard
        self.api.jeedom_down = True
        session['expires_at'] = 0
        self.daemon.api.access_token()
        self.assertTrue(self.daemon.session_dirty)
        self.api.jeedom_down = False
        self.daemon.tick()
        self.assertFalse(self.daemon.session_dirty)
        # Jeton de renouvellement des commandes révoqué : un code OTP suffit, sans SMS
        self.api.remote_refresh = 'revoque'
        session['remote_expires_at'] = 0
        self.daemon.api.remote_token()
        self.assertEqual(self.api.grants[-2:], ['refresh_token', 'password'])
        # Pas plus de 6 codes par jour
        session['otp_uses'] = [int(time.time())] * 6
        session['remote_expires_at'], self.api.remote_refresh = 0, 'revoque'
        with self.assertRaisesRegex(psa.PsaError, '6 codes par jour'):
            self.daemon.api.remote_token()
        self.assertTrue(self.daemon.api.remote_enabled)

    def test_restart_keeps_session(self):
        self.login()
        self.api.config['session'] = json.loads(json.dumps(
            [m for m in self.api.messages if m['type'] == 'session'][-1]['session']))
        self.daemon.remote.close()
        self.daemon = self.start()
        self.daemon.tick()
        self.assertTrue(self.daemon.remote.connected)
        self.daemon.api.session['remote_expires_at'] = 0
        self.api.remote_refresh = 'revoque'
        self.daemon.api.remote_token()
        self.assertEqual(self.otp.errors, [])

    def test_expired_login(self):
        self.login()
        self.api.refresh, self.api.valid = 'x', 'x'
        self.daemon.poll(self.daemon.vehicles[VIN])
        calls = len(self.api.calls)
        self.daemon.vehicles[VIN].next_poll = 0
        self.daemon.tick()
        self.assertEqual(len(self.api.calls), calls)  # Peugeot n'est plus sollicité
        auth = [m for m in self.api.messages if m['type'] == 'auth' and m['scope'] == 'account'][-1]
        self.assertEqual((auth['ok'], auth['expired']), (False, True))

    def test_reconnection(self):
        self.login()
        wait(lambda: len(self.broker.topics) == 2)
        self.broker.client.shutdown(socket.SHUT_RDWR)
        self.assertTrue(wait(lambda: not self.daemon.remote.connected))
        self.api.remote_valid = 'perime'     # le serveur refuse le jeton : il doit être renouvelé
        with patch.object(remote, 'CONNECT_TIMEOUT', 1), self.assertRaises(psa.PsaError):
            self.daemon.remote.connect()
        self.daemon.remote.connect()
        self.assertTrue(self.daemon.remote.connected)
        self.assertEqual(self.broker.refused, 1)

    def test_socket(self):
        server = epeugeotd.Server(0, 'KEY', self.daemon)
        threading.Thread(target=server.serve_forever, daemon=True).start()
        self.addCleanup(server.server_close)
        self.addCleanup(server.shutdown)

        def ask(**request):
            with socket.create_connection(server.server_address, timeout=5) as client:
                client.sendall(json.dumps(request).encode() + b'\n')
                return client.makefile().read()

        self.assertEqual(ask(apikey='BAD', action='ping'), '')
        self.assertEqual(json.loads(ask(apikey='KEY', action='ping')),
                         {'state': 'ok', 'result': {'account': False, 'remote': False, 'connected': False, 'evcnet': 'off'}})
        self.assertEqual(json.loads(ask(apikey='KEY', action='zzz'))['state'], 'error')


if __name__ == '__main__':
    unittest.main()
