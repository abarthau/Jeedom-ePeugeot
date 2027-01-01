# This file is part of the Jeedom plugin epeugeot.
# Licensed under the GNU General Public License v3 or later.
"""
Code à usage unique (OTP) exigé par Peugeot pour les commandes à distance.

Le service est fourni par inWebo (otp.mpsa.com). Le protocole est repris du projet
psa_car_controller (GPL v3, https://github.com/flobz/psa_car_controller). Ici l'état est
conservé en JSON, dans la configuration chiffrée de Jeedom, et non dans un fichier pickle.
"""

import hashlib
from math import ceil
from secrets import token_bytes, token_hex
from xml.etree import ElementTree

import requests
from Crypto.Cipher import AES, PKCS1_OAEP
from Crypto.Hash import SHA256
from Crypto.PublicKey import RSA
from Crypto.Signature.pss import MGF1
from Crypto.Util.strxor import strxor

URL = 'https://otp.mpsa.com/iwws/MAC'
MACID = 'bb8e981582b0f31353108fb020bead1c'
VERSION = 'Generator-1.0/0.2.11'
DEVICE_NAME = 'Android SDK built for x86_64 / UNKNOWN'
USER_AGENT = 'Dalvik/2.1.0 (Linux; U; Android 8.0.0; Android SDK built for x86_64 Build/OSR1.180418.004)'
EXPONENT = 17
BLOCK = 128
ALPHABET = 'abcdefghijklmnopqrstuvwxyz0123456789'

# Champs à conserver d'un lancement à l'autre
STATE_FIELDS = ('device_id', 'alea', 'pin', 'kfact', 'id', 'tsync', 'k0', 'k1', 'sec_id', 'sec_val', 'action', 'defi')

ERRORS = {
    'MAXNBTOOLS': "nombre maximal d'appareils associés atteint. Réinitialisez le code PIN dans l'application MyPeugeot, puis recommencez",
    'BLOCKED': 'compte bloqué après trop de codes PIN erronés. Réinitialisez le code PIN dans l\'application MyPeugeot',
    'FORBIDDEN': "activation refusée par Peugeot. Vérifiez que le service E-Remote ou Connect Plus est actif dans l'application MyPeugeot",
}


class OtpError(Exception):
    """Activation refusée, ou session OTP inutilisable."""


class Reply(dict):
    def __missing__(self, key):
        raise OtpError(f'réponse incomplète du service OTP ({key} absent)')


def sha256(text):
    return hashlib.sha256(text.encode('utf-8')).hexdigest()


def explain(error):
    for key, text in ERRORS.items():
        if key in error:
            return f'{text} ({error})'
    return f'réponse du service OTP : {error}'


def oaep_open(block, modulus):
    """Retire le chiffrement d'un bloc produit avec la clé privée du serveur (exposant public, OAEP SHA-256)."""
    size = (modulus.bit_length() + 7) // 8
    if len(block) != size:
        raise OtpError('bloc chiffré de longueur inattendue')
    em = pow(int.from_bytes(block, 'big'), EXPONENT, modulus).to_bytes(size, 'big')
    h_len = SHA256.digest_size
    masked_seed, masked_db = em[1:h_len + 1], em[h_len + 1:]
    seed = strxor(masked_seed, MGF1(masked_db, h_len, SHA256))
    db = strxor(masked_db, MGF1(seed, size - h_len - 1, SHA256))
    end = db.find(b'\x01', h_len)
    if em[0] != 0 or end < 0 or db[:h_len] != SHA256.new(b'').digest() or any(db[h_len:end]):
        raise OtpError('déchiffrement impossible')
    return db[end + 1:]


def decode(hex_text, hex_modulus):
    data = bytes.fromhex(hex_text)
    modulus = int(hex_modulus, 16)
    return b''.join(oaep_open(data[i * BLOCK:(i + 1) * BLOCK], modulus) for i in range(ceil(len(data) / BLOCK))).hex()


def encrypt(data, hex_modulus):
    return PKCS1_OAEP.new(RSA.construct((int(hex_modulus, 16), EXPONENT)), hashAlgo=SHA256).encrypt(data).hex()


def base36(number):
    if number == 0:
        return 'a'
    digits = ''
    while number:
        digits += ALPHABET[number % 36]
        number //= 36
    return digits


class Otp:
    def __init__(self, device_id='', url=URL):
        self.url = url
        self.device_id = device_id or token_hex(8)
        self.alea = token_hex(16)
        self.pin = ''
        self.kfact = ''
        self.id = ''
        self.tsync = 0
        self.k0 = ''
        self.k1 = ''
        self.sec_id = ''
        self.sec_val = ''
        self.action = ''
        self.defi = '0'
        self.challenge = ''

    # -- état ---------------------------------------------------------------

    def dump(self):
        return {name: getattr(self, name) for name in STATE_FIELDS}

    @classmethod
    def load(cls, state, url=URL):
        otp = cls(state['device_id'], url)
        for name in STATE_FIELDS:
            setattr(otp, name, state[name])
        return otp

    # -- échanges -----------------------------------------------------------

    def _serial(self):
        return f'{self.device_id}/_/{self.alea}'

    def _kma(self):
        return sha256(f'{self.pin};{self._serial()}')[:32]

    def _proofs(self):
        prefix = f'{self.challenge};{self.k0};'
        return {
            'R0': sha256(prefix + self._serial()),
            'R1': sha256(prefix + self.k1),
            'R2': sha256(prefix + (self.pin if self.action == 'synchro' else '')),
        }

    def _request(self, **params):
        params.update({'id': self.id, 'lastsync': self.tsync, 'macid': MACID})
        response = requests.get(self.url, params=params, timeout=20,
                                headers={'User-Agent': USER_AGENT, 'Connection': 'Keep-Alive'})
        try:
            root = ElementTree.fromstring(response.text[response.text.index('?>') + 2:].strip())
        except (ValueError, ElementTree.ParseError) as e:
            raise OtpError(f'réponse illisible du service OTP (HTTP {response.status_code})') from e
        values = {child.tag: (child.text or '').strip() for child in root}
        if values.get('err', 'OK') != 'OK':
            raise OtpError(explain(values['err']))
        return Reply(values)

    def _synchro(self, values):
        aes = AES.new(bytes.fromhex(self._kma()), AES.MODE_ECB)
        if values.get('id'):
            self.id = values['id']
        if values.get('K0'):
            self.k0 = aes.decrypt(bytes.fromhex(values['K0'])).hex()
        if values.get('K1'):
            self.k1 = aes.decrypt(bytes.fromhex(values['K1'])).hex()
        if values.get('dK1'):
            self.k1 = sha256(f"{self.k1};{values['dK1']}")[:32]
        if values.get('s_n'):
            self.tsync = values.get('Tsync')

    def activate(self, sms_code, pin):
        """Associe Jeedom au compte, avec le code reçu par SMS et le code PIN choisi dans MyPeugeot."""
        self.pin = pin
        setup = self._request(action='ActionSetup', mode='activate', version=VERSION, code=sms_code)
        self.kfact = setup['Kfact']
        kiw = decode(setup['Kiw'], self.kfact)
        values = self._request(
            action='ActionFinalize', mode='activate', version=VERSION, lang='fr', ack='',
            serial=self._serial(), code=sms_code, name=DEVICE_NAME,
            Kma=encrypt(bytes.fromhex(self._kma()), kiw), pin=encrypt(pin.encode('utf-8'), kiw),
            **self._proofs())
        self._synchro(values)
        if int(values.get('ms_n') or 0) != 1:
            raise OtpError("le service OTP n'a pas fourni de clé d'appareil")

        self.challenge = values['challenge']
        self.action = 'synchro'
        secret = token_bytes(16)
        self.sec_val = AES.new(bytes.fromhex(self._kma()), AES.MODE_ECB).encrypt(secret).hex()
        self.sec_id = values['s_id']
        self._synchro(self._request(
            action='ActionFinalize', mode='ms', ms_n=1, ms_id0=values['ms_id'],
            ms_val0=encrypt(secret, decode(values['ms_key'], self.kfact)), **self._proofs()))

    def code(self):
        """Nouveau code à usage unique. L'état change à chaque appel : il faut le sauvegarder ensuite."""
        for _ in range(2):
            setup = self._request(action='ActionSetup', mode='otp', version=VERSION, sid=self.sec_id)
            self.challenge = setup['challenge']
            values = self._request(action='ActionFinalize', mode='otp', version=VERSION, lang='fr', ack='',
                                   keytype='0', sid=self.sec_id, **self._proofs())
            self._synchro(values)
            self.defi = values['defi']
            if 'J' not in values:
                break
        else:
            raise OtpError('le service OTP demande une synchronisation sans fin')
        digest = hashlib.sha256(f'{self.k1}:{self.defi}:{self.sec_val}'.encode('utf-8')).digest()
        number = (int.from_bytes(digest[:4], 'big') & 0xfffffff) * 1024 + (int.from_bytes(digest[4:8], 'big') & 1023)
        return base36(number)
