# This file is part of the Jeedom plugin epeugeot.
# Licensed under the GNU General Public License v3 or later.
"""
Lecture des recharges sur un portail EVC-net (Electro-Mob, 50five...).

EVC-net n'a pas d'API publique : ce module fait comme la page web, avec le compte de l'utilisateur.
Le fonctionnement du portail est repris de deux projets libres (MIT) :
bgoncal/ha-evcnet et Platzii/homeassistant-evcnet.

Seule la lecture est utilisée : aucune commande n'est envoyée à une borne.
"""

import json
import logging
import re
import threading
from datetime import datetime
from html.parser import HTMLParser
from urllib.parse import urljoin, urlsplit, urlunsplit

import requests

from mapper import parse_date

LOG = logging.getLogger('epeugeotd')

TIMEOUT = 25
DASHBOARD = '\\LMS\\EV\\AsyncServices\\DashboardAsyncService'
MAX_ROWS = 2000
RUNNING_MAX = 3 * 86400


class EvcError(Exception):
    """Lecture impossible ; un nouvel essai peut réussir."""


class EvcLogin(EvcError):
    """Il faut une action de l'utilisateur : plus aucun essai automatique."""


class EvcCode(EvcLogin):
    """Le portail a envoyé un code par e-mail."""


class Page(HTMLParser):
    """Formulaires, et liens de chaque ligne de tableau."""

    def __init__(self, text):
        super().__init__()
        self.forms, self.rows = [], []
        self.feed(text)

    def handle_starttag(self, tag, attrs):
        attrs = {key: value or '' for key, value in attrs}
        if tag == 'form':
            self.forms.append((attrs.get('action', ''), []))
        elif tag in ('input', 'button') and self.forms and attrs.get('name'):
            self.forms[-1][1].append(attrs)
        elif tag == 'tr':
            self.rows.append([[], []])
        elif tag == 'a' and self.rows:
            self.rows[-1][1].append(attrs.get('href', ''))

    def handle_data(self, data):
        if self.rows and data.strip():
            self.rows[-1][0].append(data.strip())


def clean_card(text):
    return re.sub(r'[^A-Z0-9]', '', str(text or '').upper())


def convert(row):
    """Recharge terminée du portail, au format attendu par Jeedom. None si elle est incomplète."""
    start, end = parse_date(row.get('EVENTDATE_ISO')), parse_date(row.get('ENDDATE_ISO'))
    try:
        energy = float(row.get('ENERGY_CONSUMED_KWH'))
    except (TypeError, ValueError):
        return None
    if not start or not end or energy <= 0 or row.get('IDX') is None:
        return None
    cost = None
    if row.get('CURRENCY') in (None, '', 'EUR'):
        for name in ('CUSTOMER_PRICE_INCL_VAT', 'CUSTOMER_PRICE'):
            try:
                cost = round(float(row[name]), 2)
                break
            except (KeyError, TypeError, ValueError):
                continue
    return {'id': f"evc:{row['IDX']}", 'start': int(start.timestamp()), 'end': int(end.timestamp()),
            'kwh': round(energy, 3), 'cost': cost, 'place': row.get('SPOT_FULL_NAME') or None,
            'home': row.get('HOME_CHARGING') in (True, 1, '1')}


def parse_running(row, now):
    """Recharge commencée et pas encore terminée. Les lignes anciennes restées sans fin sont ignorées."""
    start = parse_date(row.get('EVENTDATE_ISO'))
    if not start or row.get('ENDDATE_ISO') or not 0 <= now.timestamp() - start.timestamp() < RUNNING_MAX:
        return None
    try:
        energy = round(float(row.get('ENERGY_CONSUMED_KWH')), 2)
    except (TypeError, ValueError):
        energy = 0
    return {'start': start.timestamp(), 'energy': energy, 'place': row.get('SPOT_FULL_NAME') or ''}


def summary(charges, running, now):
    """Informations de l'équipement Jeedom du compte. Dates à l'heure locale."""
    def text(stamp):
        return datetime.fromtimestamp(stamp).strftime('%d/%m/%Y %H:%M')

    values = {'now_charging': int(bool(running)),
              'now_start': text(running['start']) if running else '',
              'now_duration': round((now.timestamp() - running['start']) / 60) if running else 0,
              'now_energy': running['energy'] if running else 0,
              'now_place': running['place'] if running else ''}
    if charges:
        last = max(charges, key=lambda charge: charge['start'])
        values.update(last_date=text(last['start']), last_duration=round((last['end'] - last['start']) / 60),
                      last_energy=round(last['kwh'], 2), last_place=last['place'] or '',
                      last_cost='' if last['cost'] is None else last['cost'],
                      last_price='' if last['cost'] is None else round(last['cost'] / last['kwh'], 3))
    month = (now.year, now.month)
    previous = (now.year, now.month - 1) if now.month > 1 else (now.year - 1, 12)
    groups = {'this_month': [], 'prev_month': [], 'this_year': [], 'total': charges}
    for charge in charges:
        day = datetime.fromtimestamp(charge['start'])
        for name, wanted in (('this_month', (day.year, day.month) == month), ('prev_month', (day.year, day.month) == previous),
                             ('this_year', day.year == now.year)):
            if wanted:
                groups[name].append(charge)
    for name, group in groups.items():
        values[name + '_count'] = len(group)
        values[name + '_energy'] = round(sum(charge['kwh'] for charge in group), 2)
        values[name + '_cost'] = round(sum(charge['cost'] or 0 for charge in group), 2)
    return values


class EvcNet:
    """Une seule connexion par expiration : chaque connexion peut envoyer un code par e-mail."""

    def __init__(self, changed):
        self.changed = changed      # appelé quand la session est à conserver
        self.lock = threading.RLock()
        self.url = self.user = self.password = self.card = ''
        self.cookies = {}
        self.uses_code = False
        self.state = 'off'          # off, ok, code, login
        self.form = None
        self.running = None         # recharge en cours au dernier relevé
        self.found = {}             # ce que contenait le compte au dernier relevé

    def configure(self, config):
        """Réglages lus au démarrage. Une session en cours n'est pas perdue."""
        with self.lock:
            config = config or {}
            account = (config.get('url') or '', config.get('user') or '', config.get('password') or '')
            self.card = clean_card(config.get('card'))
            if account == (self.url, self.user, self.password):
                return
            self.url, self.user, self.password = account
            session = config.get('session') or {}
            self.cookies = dict(session.get('cookies') or {})
            self.uses_code = bool(session.get('uses_code'))
            self.form = None
            self.state = 'ok' if all(account) else 'off'

    def session(self):
        return {'cookies': self.cookies, 'uses_code': self.uses_code}

    # -- échanges ----------------------------------------------------------------

    def _send(self, method, url, **options):
        """Une requête, sans suivre les redirections."""
        try:
            response = requests.request(method, url, cookies=self.cookies, timeout=TIMEOUT, allow_redirects=False, **options)
        except requests.RequestException as e:
            raise EvcError(f'Portail de recharge injoignable ({type(e).__name__})') from e
        before = dict(self.cookies)
        for cookie in response.cookies:
            self.cookies[cookie.name] = cookie.value
        if self.cookies != before:
            self.changed()
        if response.status_code >= 400:
            raise EvcError(f'Portail de recharge : HTTP {response.status_code}')
        return response

    def _follow(self, response):
        """Suit les redirections du portail, toujours chez lui et jamais en clair."""
        base = urlsplit(self.url)
        for _ in range(6):
            location = response.headers.get('Location')
            if not 300 <= response.status_code < 400 or not location:
                return response
            target = urlsplit(urljoin(response.url, location))
            if target.hostname != base.hostname:
                raise EvcError('Le portail de recharge renvoie vers une autre adresse : vérifiez celle du plugin')
            response = self._send('GET', urlunsplit((base.scheme, base.netloc, target.path, target.query, '')))
        raise EvcError('Le portail de recharge tourne en boucle')

    def _post_form(self, url, fields):
        # Le portail attend un formulaire « multipart »
        return self._follow(self._send('POST', url, files={name: (None, value) for name, value in fields.items()}))

    @staticmethod
    def _path(response):
        return urlsplit(response.url).path.lower()

    def login(self):
        with self.lock:
            if not (self.url and self.user and self.password):
                raise EvcLogin('Compte de recharge non renseigné')
            self.cookies.pop('PHPSESSID', None)  # les autres peuvent éviter un nouveau code
            self.state, self.form = 'login', None
            page = Page(self._follow(self._send('GET', self.url + '/Login/Login')).text)
            fields = {}
            for _, inputs in page.forms:
                if any(field['name'] == 'passwordField' for field in inputs):
                    fields = {field['name']: field.get('value', '') for field in inputs if field.get('type') == 'hidden'}
            fields.update(emailField=self.user, passwordField=self.password, Login='Log in')
            self._landed(self._post_form(self.url + '/Login/Login', fields))

    def _landed(self, response):
        path = self._path(response)
        if path.startswith('/2fa'):
            self._read_code_form(response)
            self.state, self.uses_code = 'code', True
            self.changed()
            raise EvcCode('Le portail de recharge a envoyé un code par e-mail')
        if path.startswith('/login'):
            self.state = 'login'
            raise EvcLogin('Identifiant ou mot de passe refusé par le portail de recharge')
        if self._spots() is None:
            raise EvcError('Le portail de recharge a accepté le compte mais pas la session')
        self.state, self.form = 'ok', None
        self.changed()

    def _read_code_form(self, response):
        for action, inputs in Page(response.text).forms:
            code = next((f['name'] for f in inputs if f.get('autocomplete') == 'one-time-code' or 'auth_code' in f['name']), None)
            if code:
                # Cases « se souvenir de cet appareil » comprises : elles évitent un code à chaque connexion
                fields = {f['name']: f.get('value') or '1' for f in inputs
                          if f.get('type') in ('hidden', 'checkbox', 'submit')}
                self.form = (urljoin(response.url, action or '/2fa_check'), fields, code)
                return
        raise EvcError('Page de vérification du portail de recharge non reconnue')

    def verify(self, text):
        with self.lock:
            if not self.form:
                raise EvcLogin("Aucun code attendu : reconnectez d'abord le compte de recharge")
            url, fields, name = self.form
            response = self._post_form(url, dict(fields, **{name: re.sub(r'\s', '', text)}))
            if self._path(response).startswith('/2fa'):
                self._read_code_form(response)
                raise EvcCode('Code refusé ou expiré')
            self._landed(response)

    def _ajax(self, *calls):
        """Réponses du portail, une par appel. Liste vide : session terminée."""
        payload = {str(i): {'handler': DASHBOARD, 'method': method, 'params': params} for i, (method, params) in enumerate(calls)}
        response = self._send('GET', self.url + '/api/ajax', params={'requests': json.dumps(payload)})
        if 300 <= response.status_code < 400:
            return []
        try:
            data = response.json()
        except ValueError:
            return []
        return data if isinstance(data, list) else []

    # -- recharges ---------------------------------------------------------------

    def charges(self):
        """Recharges terminées du compte, sans doublon."""
        with self.lock:
            if self.state in ('code', 'login'):
                raise EvcLogin('Compte de recharge à reconnecter dans la configuration du plugin')
            spots = self._spots() if self.cookies else None
            if spots is None:
                if self.uses_code:
                    # Se reconnecter enverrait un code que personne n'attend
                    self.state = 'login'
                    raise EvcLogin('La session du compte de recharge a expiré')
                self.login()
                spots = self._spots() or []
            cards = self._cards()

            def query(spot_list, card):
                return ('transactions', {'rechargeSpotIds': spot_list, 'customerId': None, 'cardId': card,
                                         'transactions': MAX_ROWS, 'transactionsMaxAge': None, 'mode': None, 'maxCache': 0})

            # Un titulaire de carte n'a pas forcément de borne : l'historique est donc demandé des deux façons
            calls = [query([], card) for card in cards] + ([query(spots, None)] if spots else []) or [query([], None)]
            rows = {}
            for answer in self._answers(calls):
                for row in answer if isinstance(answer, list) else []:
                    if isinstance(row, dict) and row.get('IDX') is not None:
                        rows[str(row['IDX'])] = row
            LOG.debug('Portail de recharge : %d carte(s), %d borne(s), %d recharge(s), champs %s', len(cards), len(spots),
                      len(rows), sorted(next(iter(rows.values()), {})))
            if self.card:
                rows = {key: row for key, row in rows.items() if clean_card(row.get('EXTERNALID')) in ('', self.card)}
            now = datetime.now()
            running = [charge for charge in (parse_running(row, now) for row in rows.values()) if charge]
            self.running = max(running, key=lambda charge: charge['start'], default=None)
            charges = [charge for charge in map(convert, rows.values()) if charge]
            self.found = {'cards': len(cards), 'spots': len(spots), 'rows': len(rows)}
            if not charges:
                # De quoi comprendre un compte organisé autrement : noms de champs et de pages, sans aucune valeur
                LOG.warning('Portail de recharge : aucune recharge terminée. Cartes %d, bornes %d, lignes %d, champs %s, pages %s',
                            len(cards), len(spots), len(rows), sorted(next(iter(rows.values()), {})), self._pages())
            return charges

    def _answers(self, calls):
        """Réponses aux appels. Si le portail refuse l'ensemble, chacun est tenté seul : un refus ne bloque pas les autres."""
        try:
            answers = self._ajax(*calls)
            if len(calls) == 1 or any(isinstance(answer, list) for answer in answers):
                return answers
        except EvcError as e:
            if len(calls) == 1:
                raise
            LOG.info('Lecture groupée refusée : %s', e)
        answers, error = [], None
        for call in calls:
            try:
                answers += self._ajax(call)
            except EvcError as e:
                error = e
        if error and not answers:
            raise error
        return answers

    def _pages(self):
        try:
            text = self._follow(self._send('GET', self.url + '/')).text
        except EvcError:
            return []
        return sorted({re.sub(r'\d+', 'N', link) for link in re.findall(r'href=["\'](/[A-Za-z][\w/-]*)["\'?]', text)})[:40]

    def _spots(self):
        """Bornes du compte, ou None si la session est terminée."""
        answer = self._ajax(('networkOverview', {'mode': 'id'}))
        if not answer:
            # Session terminée, ou compte sans borne : une page du portail départage les deux
            if self._path(self._follow(self._send('GET', self.url + '/Cards/List'))).startswith(('/login', '/2fa')):
                return None
            return []
        rows = answer[0] if isinstance(answer[0], list) else []
        return sorted({str(row['IDX']) for row in rows if isinstance(row, dict) and row.get('IDX') is not None})

    def _cards(self):
        try:
            page = Page(self._follow(self._send('GET', self.url + '/Cards/List')).text)
        except EvcError as e:
            LOG.info('Cartes de recharge non lues : %s', e)
            return []
        cards = []
        for texts, links in page.rows:
            match = next(filter(None, (re.search(r'/Cards/\w+/(\d+)', link) for link in links)), None)
            if match and (not self.card or self.card in [clean_card(text) for text in texts]):
                cards.append(match.group(1))
        return cards
