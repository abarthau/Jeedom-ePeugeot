"""Serveurs Peugeot simulés : OTP (inWebo), API et MQTT. Aucun accès à Internet."""

import hashlib
import json
import re
import os
import socket
import struct
import sys
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlparse

from Crypto.Cipher import AES, PKCS1_OAEP
from Crypto.Hash import SHA256
from Crypto.PublicKey import RSA
from Crypto.Random import get_random_bytes
from Crypto.Signature.pss import MGF1
from Crypto.Util.strxor import strxor

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'resources', 'epeugeotd'))


def sha(text):
    return hashlib.sha256(text.encode()).hexdigest()


def serve(handler):
    server = ThreadingHTTPServer(('127.0.0.1', 0), handler)
    server.daemon_threads = True
    threading.Thread(target=server.serve_forever, daemon=True).start()
    return server


class FakeOtp:
    """Côté serveur du protocole inWebo : vérifie chaque preuve envoyée par le client."""

    def __init__(self, sms='123456', pin='4321'):
        self.sms, self.pin = sms, pin
        self.fact, self.iw, self.ms = (RSA.generate(1024, e=17) for _ in range(3))
        self.k0 = self.k1 = self.challenge = self.kma = self.serial = ''
        self.secret = None
        self.twice = False      # demande un second tour, comme le vrai service
        self.error = None
        self.errors = []
        fake = self

        class Handler(BaseHTTPRequestHandler):
            def log_message(self, *args):
                pass

            def do_GET(self):
                params = {k: v[0] for k, v in parse_qs(urlparse(self.path).query, keep_blank_values=True).items()}
                try:
                    answer = {'err': fake.error} if fake.error else fake.answer(params)
                except Exception as e:
                    fake.errors.append(repr(e))
                    answer = {'err': 'NOK:TEST'}
                body = ''.join(f'<{k}>{v}</{k}>' for k, v in answer.items())
                data = f'<?xml version="1.0"?>\n<{params["action"]}>{body}</{params["action"]}>'.encode()
                self.send_response(200)
                self.send_header('Content-Length', str(len(data)))
                self.end_headers()
                self.wfile.write(data)

        self.server = serve(Handler)
        self.host = f'http://127.0.0.1:{self.server.server_port}'
        self.url = self.host + '/iwws/MAC'

    def seal(self, hex_text):
        """OAEP SHA-256 puis clé privée, par blocs de 128 octets."""
        data, result = bytes.fromhex(hex_text), b''
        for i in range(0, len(data), 62):
            part = data[i:i + 62]
            db = SHA256.new(b'').digest() + b'\0' * (128 - len(part) - 66) + b'\1' + part
            seed = get_random_bytes(32)
            masked = strxor(db, MGF1(seed, 95, SHA256))
            em = b'\0' + strxor(seed, MGF1(masked, 32, SHA256)) + masked
            result += pow(int.from_bytes(em, 'big'), int(self.fact.d), int(self.fact.n)).to_bytes(128, 'big')
        return result.hex()

    @staticmethod
    def open(key, hex_text):
        return PKCS1_OAEP.new(key, hashAlgo=SHA256).decrypt(bytes.fromhex(hex_text))

    def aes(self):
        return AES.new(bytes.fromhex(self.kma), AES.MODE_ECB)

    def check(self, p, last):
        prefix = f'{self.challenge};{self.k0};'
        for name, end in (('R0', self.serial), ('R1', self.k1), ('R2', last)):
            assert p[name] == sha(prefix + end), name

    def answer(self, p):
        step = (p['action'], p['mode'])
        if step == ('ActionSetup', 'activate'):
            assert p['code'] == self.sms
            return {'err': 'OK', 'Kiw': self.seal(f'{int(self.iw.n):0256x}'), 'Kfact': f'{int(self.fact.n):x}', 'pinmode': '1'}
        if step == ('ActionFinalize', 'activate'):
            self.serial = p['serial']
            self.kma = self.open(self.iw, p['Kma']).hex()
            assert self.open(self.iw, p['pin']).decode() == self.pin, 'pin'
            assert self.kma == sha(f'{self.pin};{self.serial}')[:32], 'kma'
            self.challenge = self.k0 = self.k1 = ''
            self.check(p, '')
            self.k0, self.k1 = get_random_bytes(16).hex(), get_random_bytes(16).hex()
            self.challenge = get_random_bytes(8).hex()
            return {'err': 'OK', 'id': 'ID1', 'K0': self.aes().encrypt(bytes.fromhex(self.k0)).hex(),
                    'K1': self.aes().encrypt(bytes.fromhex(self.k1)).hex(), 's_n': '1', 's_id': 'SID', 'Tsync': '77',
                    'ms_n': '1', 'ms_id': 'MS1', 'ms_key': self.seal(f'{int(self.ms.n):0256x}'), 'challenge': self.challenge}
        assert p['id'] == 'ID1' and p['lastsync'] == '77', 'identité'
        if step == ('ActionFinalize', 'ms'):
            assert p['ms_id0'] == 'MS1' and p['ms_n'] == '1'
            self.check(p, self.pin)
            self.secret = self.open(self.ms, p['ms_val0'])
            return {'err': 'OK'}
        assert p['sid'] == 'SID'
        if step == ('ActionSetup', 'otp'):
            self.challenge = get_random_bytes(8).hex()
            return {'err': 'OK', 'challenge': self.challenge}
        assert step == ('ActionFinalize', 'otp')
        self.check(p, self.pin)
        self.defi = str(int.from_bytes(get_random_bytes(2), 'big'))
        answer = {'err': 'OK', 'defi': self.defi, 'dK1': get_random_bytes(8).hex()}
        self.k1 = sha(f"{self.k1};{answer['dK1']}")[:32]
        if self.twice:
            self.twice = False
            answer['J'] = '1'
        return answer

    def expected(self):
        value = f'{self.k1}:{self.defi}:{self.aes().encrypt(self.secret).hex()}'
        digest = hashlib.sha256(value.encode()).digest()
        number = (int.from_bytes(digest[:4], 'big') & 0xfffffff) * 1024 + (int.from_bytes(digest[4:8], 'big') & 1023)
        text = ''
        while number:
            number, digit = divmod(number, 36)
            text += 'abcdefghijklmnopqrstuvwxyz0123456789'[digit]
        return text


class FakeApi:
    """API Peugeot et page de rappel de Jeedom, sur le même serveur."""

    def __init__(self, status):
        self.status = status
        self.valid = None          # jeton du compte accepté
        self.refresh = None
        self.remote_refresh = None
        self.remote_valid = None
        self.counter = 0
        self.grants = []
        self.otp_check = None
        self.calls = []
        self.trip_queries = []
        self.messages = []         # messages reçus par Jeedom
        self.config = {}
        self.jeedom_down = False
        fake = self

        class Handler(BaseHTTPRequestHandler):
            def log_message(self, *args):
                pass

            def reply(self, code, data):
                body = json.dumps(data).encode()
                self.send_response(code)
                self.send_header('Content-Length', str(len(body)))
                self.end_headers()
                self.wfile.write(body)

            def handle_any(self):
                body = self.rfile.read(int(self.headers.get('Content-Length') or 0)).decode()
                url = urlparse(self.path)
                query = {k: v[0] for k, v in parse_qs(url.query).items()}
                self.reply(*fake.route(self.command, url.path, query, body, self.headers))

            do_GET = do_POST = handle_any

        self.server = serve(Handler)
        self.url = f'http://127.0.0.1:{self.server.server_port}'

    def token(self, kind):
        self.counter += 1
        return f'{kind}-{self.counter:04d}-abcdefghijklmnop'

    def route(self, method, path, query, body, headers):
        if path == '/jeedom':
            if self.jeedom_down or headers.get('X-Epeugeot-Key') != 'KEY' or query:  # jamais la clé dans l'adresse
                return 500, {}
            message = json.loads(body)
            self.messages.append(message)
            return 200, {'state': 'ok', 'result': self.config if message['type'] == 'hello' else []}
        self.calls.append(path)
        if path.endswith('/am/oauth2/access_token'):
            form = {k: v[0] for k, v in parse_qs(body).items()}
            good = form.get('code') == 'GOODCODE' if form['grant_type'] == 'authorization_code' \
                else form.get('refresh_token') == self.refresh
            if not good or not headers.get('Authorization', '').startswith('Basic '):
                return 400, {'error': 'invalid_grant', 'error_description': 'x'}
            self.valid, self.refresh = self.token('access'), self.token('refresh')
            return 200, {'access_token': self.valid, 'refresh_token': self.refresh, 'expires_in': 900}
        if headers.get('Authorization') != f'Bearer {self.valid}' or headers.get('x-introspect-realm') != 'clientsB2CPeugeot':
            return 401, {'message': 'Unauthorized', 'code': 40100}
        if path.endswith('/car-associations'):
            return 200, [{'customer': 'AP-CUSTOMER', 'vehicle': 'VINTEST0000001234'}]
        if path.endswith('/smsCode'):
            return 202, {}
        if path.endswith('/remoteaccess/token'):
            data = json.loads(body)
            self.grants.append(data['grant_type'])
            good = data['password'] == self.otp_check() if data['grant_type'] == 'password' \
                else data['refresh_token'] == self.remote_refresh
            if not good:
                return 400, {'error': 'invalid_grant'}
            self.remote_valid, self.remote_refresh = self.token('remote'), self.token('rrefresh')
            return 200, {'access_token': self.remote_valid, 'refresh_token': self.remote_refresh, 'expires_in': 890}
        if '/rights/vehicle/' in path:
            return 200, {'services': {'BTA': [{'code': 'NCG01', 'name': 'E-Remote'}]}}
        if path.endswith('/vehicles'):
            return 200, {'_embedded': {'vehicles': [{'id': 'api1', 'vin': 'VINTEST0000001234', 'brand': 'AP',
                                                     'label': 'e-Rifter', 'motorization': 'Electric',
                                                     'pictures': ['https://example.test/car.png']}]}}
        if path.endswith('/status'):
            return (200, self.status) if self.status else (404, {'code': 40400})
        if path.endswith('/trips'):
            self.trip_queries.append(query.get('timestamps'))
            old = {'id': '1', 'distance': 3, 'duration': 600, 'startedAt': '2026-12-30T08:00:00Z'}
            new = {'id': '2', 'startPosition': {'geometry': {'coordinates': [2.1, 48.1]}}, 'distance': 30.04, 'duration': 1800, 'startedAt': '2026-12-31T08:00:00Z', 'done': True,
                   'energyConsumptions': [{'type': 'Electric', 'consumption': 5400, 'avgConsumption': 18000}]}
            if query.get('pageToken') == 'p/2':
                return 200, {'_embedded': {'trips': [new]}, '_links': {'last': {'href': 'x?pageToken=p%2F2'}}}
            return 200, {'_embedded': {'trips': [old]}, '_links': {'last': {'href': 'x?pageToken=p%2F2'}}}
        if path.endswith('/maintenance'):
            return 200, {'mileageBeforeMaintenance': 12000, 'daysBeforeMaintenance': 200}
        if path.endswith('/alerts'):
            return 404, {}
        return 500, {'message': 'route inconnue ' + path}

    def values(self):
        """Dernière valeur de chaque information reçue par Jeedom."""
        result = {}
        for message in list(self.messages):
            if message['type'] == 'update':
                result.update(message['values'])
        return result


class FakePortal:
    """Portail EVC-net : session par cookie, code par e-mail, redirections vers l'autre protocole."""

    PAGE = ("<form method='POST'><input type='hidden' name='_token' value='T1'><input name='emailField'>"
            "<input name='passwordField' type='password'></form>")
    CODE = ("<form method='POST' action='/2fa_check'><input type='hidden' name='_token' value='T2'>"
            "<input name='_auth_code' autocomplete='one-time-code'><input type='checkbox' name='trust_device' value='1'>"
            "<button type='submit' name='VerifyOtp' value='Verify'></button></form>")
    CARDS = ("<table><tr><th>Card</th></tr><tr><td>FR-EMO-C123</td><td><a href='/Cards/DeactivateCard/501'>x</a></td></tr>"
             "<tr><td>FR-EMO-C999</td><td><a href='/Cards/DeactivateCard/502'>x</a></td></tr></table>")

    def __init__(self, two_factor=False, spots=()):
        self.two_factor, self.spots = two_factor, list(spots)
        self.sessions, self.posts, self.queries = {}, [], []
        self.evil = False
        self.no_overview = False
        self.broken_spots = False
        self.rows = {'501': [self.row(11, 20.5, 8.2, 'FR-EMO-C123'), dict(self.row(12, 3, 1, 'FR-EMO-C123'), ENDDATE_ISO=None)],
                     '502': [self.row(13, 7, None, 'FR-EMO-C999')]}
        fake = self

        class Handler(BaseHTTPRequestHandler):
            def log_message(self, *args):
                pass

            def reply(self, code, body='', location=None, cookie=None):
                self.send_response(code)
                if location:
                    self.send_header('Location', location)
                if cookie:
                    self.send_header('Set-Cookie', f'PHPSESSID={cookie}; path=/')
                self.send_header('Content-Length', str(len(body.encode())))
                self.end_headers()
                self.wfile.write(body.encode())

            def handle_any(self):
                body = self.rfile.read(int(self.headers.get('Content-Length') or 0)).decode()
                url = urlparse(self.path)
                fake.route(self, url.path, {k: v[0] for k, v in parse_qs(url.query).items()}, body)

            do_GET = do_POST = handle_any

        self.server = serve(Handler)
        self.url = f'http://127.0.0.1:{self.server.server_port}'

    @staticmethod
    def row(idx, kwh, price, card):
        return {'IDX': idx, 'EVENTDATE_ISO': '2026-12-20T10:00:00Z', 'ENDDATE_ISO': '2026-12-20T12:00:00Z', 'EXTERNALID': card,
                'SPOT_FULL_NAME': 'Borne du marché', 'ENERGY_CONSUMED_KWH': kwh, 'CUSTOMER_PRICE': 1,
                'CUSTOMER_PRICE_INCL_VAT': price, 'CURRENCY': 'EUR', 'HOME_CHARGING': False}

    def route(self, http, path, query, body):
        # Comme le vrai portail, l'adresse renvoyée change de protocole : la suivre telle quelle échouerait
        base = self.url.replace('http:', 'https:')
        cookie = (http.headers.get('Cookie') or '').partition('PHPSESSID=')[2].split(';')[0]
        state = self.sessions.get(cookie)
        fields = dict(re.findall(r'name="(\w+)"\r\n\r\n(.*?)\r\n--', body, re.S))
        if http.command == 'POST':
            self.posts.append((path, fields))
        if path == '/Login/Login' and http.command == 'POST':
            if fields.get('passwordField') != 'secret' or fields.get('_token') != 'T1':
                return http.reply(302, location=base + '/Login/Login')
            new = f's{len(self.posts)}'
            self.sessions[new] = 'code' if self.two_factor else 'ok'
            target = 'https://evil.test/' if self.evil else base + ('/2fa' if self.two_factor else '/Overview')
            return http.reply(302, location=target, cookie=new)
        if path == '/Login/Login':
            return http.reply(200, self.PAGE, cookie=None if cookie else 'anonyme')
        if path == '/2fa_check' and state == 'code':
            if fields.get('_auth_code') != '123456' or fields.get('_token') != 'T2':
                return http.reply(302, location=base + '/2fa')
            self.sessions[cookie] = 'ok'
            return http.reply(302, location=base + '/Overview')
        if path == '/2fa':
            return http.reply(200, self.CODE)
        if path == '/api/ajax':
            # Le vrai site refuse tout le lot si une demande porte sur une carte ou sur une liste de bornes vide
            for call in json.loads(query['requests']).values():
                params = call['params']
                if params.get('cardId') or params.get('rechargeSpotIds') == [] or (self.broken_spots and params.get('rechargeSpotIds')):
                    return http.reply(500)
            return http.reply(200, json.dumps(self.ajax(json.loads(query['requests'])) if state == 'ok' else []))
        if state != 'ok':
            return http.reply(302, location=base + '/Login/Login')
        return http.reply(200, self.CARDS if path == '/Cards/List' else 'ok')

    def ajax(self, calls):
        answers = []
        if self.no_overview and any(call['method'] == 'networkOverview' for call in calls.values()):
            return []
        for call in calls.values():
            if call['method'] == 'networkOverview':
                answers.append([{'IDX': spot} for spot in self.spots])
                continue
            self.queries.append(call['params'])
            answers.append([] if call['params'].get('rechargeSpotIds') else sum(self.rows.values(), []))
        return answers


class FakeBroker:
    """Serveur MQTT 3.1.1 minimal (QoS 0)."""

    def __init__(self, accept):
        self.accept = accept
        self.topics, self.commands = [], []
        self.client = None
        self.refused = 0
        self.socket = socket.create_server(('127.0.0.1', 0))
        self.port = self.socket.getsockname()[1]
        threading.Thread(target=self.listen, daemon=True).start()

    def listen(self):
        while True:
            client, _ = self.socket.accept()
            threading.Thread(target=self.serve, args=(client,), daemon=True).start()

    def serve(self, client):
        try:
            with client:
                self.talk(client)
        except OSError:
            pass  # client parti en cours d'échange

    @staticmethod
    def text(data, at):
        size = struct.unpack('>H', data[at:at + 2])[0]
        return data[at + 2:at + 2 + size].decode(), at + 2 + size

    def talk(self, client):
        stream = client.makefile('rb')
        while True:
            head = stream.read(1)
            if not head:
                return
            size, shift = 0, 0
            while True:
                byte = stream.read(1)[0]
                size |= (byte & 127) << shift
                shift += 7
                if byte < 128:
                    break
            data, kind = stream.read(size), head[0] >> 4
            if kind == 1:
                _, at = self.text(data, 10)
                user, at = self.text(data, at)
                password, _ = self.text(data, at)
                good = user == 'IMA_OAUTH_ACCESS_TOKEN' and self.accept(password)
                client.sendall(bytes([0x20, 2, 0, 0 if good else 5]))
                if not good:
                    self.refused += 1
                    client.close()
                    return
                self.client = client
            elif kind == 8:
                topic, _ = self.text(data, 2)
                self.topics.append(topic)
                client.sendall(bytes([0x90, 3]) + data[:2] + b'\0')
            elif kind == 3:
                topic, at = self.text(data, 0)
                self.commands.append((topic, json.loads(data[at:])))
            elif kind == 12:
                client.sendall(b'\xd0\0')
            elif kind == 14:
                return

    def publish(self, topic, data):
        body = struct.pack('>H', len(topic)) + topic.encode() + json.dumps(data).encode()
        size, head = len(body), b'\x30'
        while True:
            size, digit = divmod(size, 128)
            head += bytes([digit | (128 if size else 0)])
            if not size:
                break
        self.client.sendall(head + body)
