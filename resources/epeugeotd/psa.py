# This file is part of the Jeedom plugin epeugeot.
# Licensed under the GNU General Public License v3 or later.
"""
Accès à l'API « connected car » de Peugeot, avec le même parcours que l'application MyPeugeot.

Peugeot ne propose pas d'API aux particuliers. Le fonctionnement est repris des projets libres
psa_car_controller (GPL v3) et homeassistant-stellantis-vehicles (MIT).
"""

import hashlib
import json
import logging
import os
import re
import threading
import time
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timedelta, timezone
from urllib.parse import unquote, urlencode

import requests

from otp import Otp, OtpError

LOG = logging.getLogger('epeugeotd')

API = 'https://api.groupe-psa.com'
TIMEOUT = 45
OAUTH_MARGIN = 300  # le jeton du compte est renouvelé 5 minutes avant son expiration
REMOTE_MARGIN = 180
OTP_PER_DAY = 6  # au-delà, Peugeot bloque le compte

with open(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'peugeot_apps.json'), encoding='utf-8') as _file:
    APP = json.load(_file)


class PsaError(Exception):
    """Erreur passagère ou refus ponctuel : on réessaiera."""


class LoginRequired(PsaError):
    """Le compte doit être reconnecté par l'utilisateur."""


class RemoteRequired(PsaError):
    """Les commandes à distance doivent être (ré)activées par l'utilisateur."""


def extract_code(text):
    """L'utilisateur colle l'adresse complète (mymap://...?code=...) ou le code seul."""
    text = text.strip().strip('"\'')
    match = re.search(r'(?:^|[?&])code=([^&#\s"\']+)', text)
    return unquote(match.group(1) if match else text.split('&', 1)[0])


def picture_key(url):
    """Empreinte de l'image, ou None si elle n'est pas lisible."""
    try:
        response = requests.get(url, timeout=10)
    except requests.RequestException:
        return None
    data = response.content
    if not response.ok or not response.headers.get('Content-Type', '').startswith('image/'):
        return None
    if data.startswith(b'\x89PNG\r\n\x1a\n'):
        # Seuls les blocs de l'image comptent : une date de création peut changer à chaque téléchargement
        kept, position = [], 8
        while position + 8 <= len(data):
            end = position + 12 + int.from_bytes(data[position:position + 4], 'big')
            if data[position + 4:position + 8] in (b'IHDR', b'PLTE', b'tRNS', b'IDAT'):
                kept.append(data[position:end])
            position = end
        data = b''.join(kept)
    return hashlib.sha256(data).hexdigest()


def unique_pictures(urls):
    """Peugeot donne parfois la même image à plusieurs adresses. Retourne les photos différentes, et {doublon: photo gardée}."""
    urls = list(dict.fromkeys(urls))
    if len(urls) < 2:
        return urls, {}
    with ThreadPoolExecutor(max_workers=4) as pool:
        keys = list(pool.map(picture_key, urls))
    first, unique, same = {}, [], {}
    for url, key in zip(urls, keys):
        if key is not None and key in first:
            same[url] = first[key]
            continue
        if key is not None:
            first[key] = url
        unique.append(url)
    return unique, same


class Psa:
    """Jetons et requêtes. `session` est le dictionnaire à conserver ; `on_change` est appelé dès qu'il change."""

    def __init__(self, on_change):
        self.session = {}
        self.on_change = on_change
        self.lock = threading.RLock()

    # -- compte -------------------------------------------------------------

    @staticmethod
    def app(country):
        if country not in APP['configs']:
            raise PsaError(f'Pays non pris en charge : {country}')
        return APP['configs'][country]

    def _redirect(self, country):
        return f"{APP['scheme']}://oauth2redirect/{country.lower()}"

    def auth_url(self, country):
        app = self.app(country)
        return f"{APP['oauth_url']}/am/oauth2/authorize?" + urlencode({
            'client_id': app['client_id'], 'response_type': 'code', 'redirect_uri': self._redirect(country),
            'scope': 'openid profile email', 'locale': app['locale'],
        })

    @property
    def logged_in(self):
        return bool(self.session.get('refresh_token')) and not self.session.get('login_expired')

    @property
    def remote_enabled(self):
        return bool(self.session.get('otp')) and not self.session.get('remote_expired')

    def _save(self, **values):
        self.session.update(values)
        self.on_change()

    def _oauth(self, country, **form):
        app = self.app(country)
        try:
            response = requests.post(f"{APP['oauth_url']}/am/oauth2/access_token", data=form,
                                     auth=(app['client_id'], app['client_secret']), timeout=TIMEOUT)
        except requests.RequestException as e:
            raise PsaError(f'Serveur de connexion Peugeot injoignable ({type(e).__name__})') from e
        data = self._json(response)
        if response.status_code == 400 and data.get('error') == 'invalid_grant':
            raise LoginRequired('Code ou session refusé par Peugeot')
        if not response.ok or 'access_token' not in data:
            raise PsaError(f'Connexion Peugeot refusée (HTTP {response.status_code} {self._reason(data)})')
        return data

    def _store_oauth(self, data, **extra):
        self._save(access_token=data['access_token'],
                   refresh_token=data.get('refresh_token') or self.session.get('refresh_token'),
                   expires_at=int(time.time()) + int(data.get('expires_in', 900)), login_expired=False, **extra)

    def login(self, country, text):
        code = extract_code(text)
        if not code:
            raise PsaError('Code de connexion vide')
        with self.lock:
            data = self._oauth(country, grant_type='authorization_code', code=code,
                               redirect_uri=self._redirect(country))
            self._store_oauth(data, country=country)
            accounts = self.get(f'{API}/applications/cvs/v4/mauv/car-associations', mobile=True)
            customer = next((a['customer'] for a in accounts if a.get('customer')), None) \
                if isinstance(accounts, list) else None
            if customer and customer != self.session.get('customer'):
                # Autre compte : l'activation des commandes précédente ne vaut plus
                for key in ('otp', 'remote_token', 'remote_refresh', 'remote_expires_at'):
                    self.session.pop(key, None)
                self._save(customer=customer)
            elif not customer:
                LOG.warning("Peugeot n'a pas donné l'identifiant client : les commandes à distance seront impossibles")

    def access_token(self, rejected=None):
        """Jeton du compte, renouvelé si besoin. `rejected` : jeton que l'API vient de refuser."""
        with self.lock:
            if not self.logged_in:
                raise LoginRequired('Compte Peugeot non connecté')
            token = self.session['access_token']
            if token != rejected and self.session['expires_at'] - time.time() > OAUTH_MARGIN:
                return token
            try:
                data = self._oauth(self.session['country'], grant_type='refresh_token',
                                   refresh_token=self.session['refresh_token'])
            except LoginRequired:
                self._save(login_expired=True)
                raise
            self._store_oauth(data)
            return data['access_token']

    # -- requêtes -----------------------------------------------------------

    @staticmethod
    def _json(response):
        try:
            return response.json() if response.content else {}
        except ValueError:
            return {}

    @staticmethod
    def _reason(data):
        if not isinstance(data, dict):
            return ''
        return ' '.join(str(data[k]) for k in ('error', 'error_description', 'message', 'httpMessage',
                                               'moreInformation', 'code') if data.get(k))[:200]

    def _call(self, method, url, mobile=False, params=None, payload=None):
        params = dict(params or {}, client_id=self.app(self.session['country'])['client_id'])
        token = None
        for attempt in range(2):
            token = self.access_token(rejected=token)
            headers = {'Authorization': f'Bearer {token}', 'x-introspect-realm': APP['realm'],
                       'Accept': 'application/hal+json', 'User-Agent': 'okhttp/4.8.0'}
            if mobile:
                params['locale'] = self.app(self.session['country'])['locale']
                headers['x-transaction-id'] = '1234'
            try:
                response = requests.request(method, url, params=params, json=payload, headers=headers, timeout=TIMEOUT)
            except requests.RequestException as e:
                raise PsaError(f'API Peugeot injoignable ({type(e).__name__})') from e
            if response.status_code != 401 or attempt:
                return response, self._json(response)
        raise AssertionError('inaccessible')

    def get(self, url, mobile=False, params=None, missing_ok=False):
        response, data = self._call('GET', url, mobile, params)
        if missing_ok and response.status_code == 404:
            return None
        if not response.ok:
            raise PsaError(f'API Peugeot : HTTP {response.status_code} {self._reason(data)}')
        return data

    def vehicles(self):
        data = self.get(f'{API}/connectedcar/v4/user/vehicles')
        result = []
        for vehicle in ((data or {}).get('_embedded') or {}).get('vehicles') or []:
            pictures = [url for url in vehicle.get('pictures') or [] if str(url).startswith('https://')]
            pictures, same = unique_pictures(pictures)
            result.append({
                'id': vehicle['id'], 'vin': vehicle['vin'], 'brand': vehicle.get('brand') or '',
                'label': vehicle.get('label') or '', 'motorization': vehicle.get('motorization') or '',
                'picture': next(iter(pictures), ''), 'pictures': pictures, 'same_pictures': same,
            })
        return result

    def status(self, vehicle_id):
        return self.get(f'{API}/connectedcar/v4/user/vehicles/{vehicle_id}/status', missing_ok=True)

    def maintenance(self, vehicle_id):
        return self.get(f'{API}/connectedcar/v4/user/vehicles/{vehicle_id}/maintenance', missing_ok=True)

    def alerts(self, vehicle_id):
        return self.get(f'{API}/connectedcar/v4/user/vehicles/{vehicle_id}/alerts', missing_ok=True)

    def rights(self, vin):
        """Noms des services à distance compris dans l'abonnement du véhicule."""
        data = self.get(f'{API}/applications/cvs/v4/rights/vehicle/{vin}', mobile=True, missing_ok=True)
        names = []
        for services in ((data or {}).get('services') or {}).values():
            for service in services or []:
                name = service.get('name') or service.get('code')
                if name and name not in names:
                    names.append(str(name))
        return names

    def trips(self, vehicle_id, since):
        """Trajets terminés depuis une date, du plus ancien au plus récent."""
        params = {'timestamps': since.astimezone(timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ') + '/', 'distance': '0.1-'}
        trips, tokens = {}, {None}
        for _ in range(100):
            data = self.get(f'{API}/connectedcar/v4/user/vehicles/{vehicle_id}/trips', params=params, missing_ok=True) or {}
            for trip in (data.get('_embedded') or {}).get('trips') or []:
                if trip.get('done') is not False:
                    trips[str(trip.get('id') or trip.get('startedAt') or '')] = trip
            links = data.get('_links') or {}
            # Sans lien vers la page suivante, la dernière contient au moins les trajets les plus récents
            following = next((page.group(1) for page in (re.search(r'pageToken=([^&]+)', (links.get(name) or {}).get('href') or '')
                                                         for name in ('next', 'last')) if page), None)
            token = unquote(following) if following else None
            if token in tokens:
                break
            tokens.add(token)
            params['pageToken'] = token
        return sorted(trips.values(), key=lambda trip: str(trip.get('startedAt') or trip.get('createdAt') or ''))

    # -- jeton des commandes à distance ---------------------------------------

    def request_sms(self):
        response, data = self._call('POST', f'{API}/applications/cvs/v4/mobile/smsCode', mobile=True)
        if not response.ok:
            raise PsaError(f'Envoi du SMS refusé (HTTP {response.status_code} {self._reason(data)})')

    def activate_remote(self, sms_code, pin):
        with self.lock:
            if not self.session.get('customer'):
                raise LoginRequired("Identifiant client inconnu : reconnectez d'abord le compte Peugeot")
            otp = Otp(device_id=self.access_token()[:16])
            try:
                otp.activate(sms_code.strip(), pin.strip())
            except OtpError as e:
                raise RemoteRequired(f'Activation impossible : {e}') from e
            except requests.RequestException as e:
                raise PsaError(f'Service OTP Peugeot injoignable ({type(e).__name__})') from e
            self._save(otp=otp.dump(), remote_expired=False, remote_token=None, remote_refresh=None)
            self._remote_with_otp()

    def _remote_grant(self, **payload):
        response, data = self._call('POST', f'{API}/connectedcar/v4/virtualkey/remoteaccess/token',
                                    mobile=True, payload=payload)
        if response.ok and data.get('access_token'):
            values = {'remote_token': data['access_token'],
                      'remote_expires_at': int(time.time()) + int(data.get('expires_in', 890))}
            if data.get('refresh_token'):
                values['remote_refresh'] = data['refresh_token']
            self._save(**values)
            return True
        if response.status_code in (400, 401, 403):
            LOG.warning('Jeton des commandes refusé (HTTP %s %s)', response.status_code, self._reason(data))
            return False
        raise PsaError(f'Jeton des commandes indisponible (HTTP {response.status_code} {self._reason(data)})')

    def _remote_with_otp(self):
        now = int(time.time())
        recent = [t for t in self.session.get('otp_uses', []) if now - t < 86400]
        if len(recent) >= OTP_PER_DAY:
            raise PsaError(f'Limite de {OTP_PER_DAY} codes par jour atteinte, pour ne pas bloquer le compte Peugeot')
        self._save(otp_uses=recent + [now])
        otp = Otp.load(self.session['otp'])
        try:
            code = otp.code()
        except requests.RequestException as e:
            raise PsaError(f'Service OTP Peugeot injoignable ({type(e).__name__})') from e
        except OtpError as e:
            self._save(remote_expired=True)
            raise RemoteRequired(f'Commandes à distance à réactiver : {e}') from e
        self._save(otp=otp.dump())
        if not self._remote_grant(grant_type='password', password=code):
            self._save(remote_expired=True)
            raise RemoteRequired('Commandes à distance refusées par Peugeot : réactivez-les')

    def remote_token(self, rejected=None):
        """Jeton des commandes, renouvelé si besoin."""
        with self.lock:
            if not self.remote_enabled:
                raise RemoteRequired('Commandes à distance non activées : voir la configuration du plugin')
            token = self.session.get('remote_token')
            if token and token != rejected and self.session['remote_expires_at'] - time.time() > REMOTE_MARGIN:
                return token
            refresh = self.session.get('remote_refresh')
            if not (refresh and self._remote_grant(grant_type='refresh_token', refresh_token=refresh)):
                self._remote_with_otp()
            return self.session['remote_token']
