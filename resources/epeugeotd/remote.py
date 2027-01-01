# This file is part of the Jeedom plugin epeugeot.
# Licensed under the GNU General Public License v3 or later.
"""
Commandes à distance et événements temps réel, par le serveur MQTT de Peugeot.
"""

import json
import logging
import socket
import threading
import time
from datetime import datetime, timezone
from uuid import uuid4

import paho.mqtt.client as mqtt

from psa import PsaError

LOG = logging.getLogger('epeugeotd')

HOST = 'mwa.mpsa.com'
PORT = 8885
USERNAME = 'IMA_OAUTH_ACCESS_TOKEN'
TOPIC_COMMAND = 'psa/RemoteServices/from/cid/'
TOPIC_RESPONSE = 'psa/RemoteServices/to/cid/'
TOPIC_EVENT = 'psa/RemoteServices/events/MPHRTServices/'
CONNECT_TIMEOUT = 20
ANSWER_TIMEOUT = 180  # la réponse finale peut arriver 2 minutes après l'envoi

IN_PROGRESS = {
    '900': 'Transmise à Peugeot',
    '901': 'Réveil du véhicule',
    '903': 'Transmise au véhicule',
}
FAILURES = {
    '300': "Le véhicule n'a pas répondu (veille profonde ou hors réseau)",
    '400': 'Refusée par Peugeot',
    '500': 'Erreur chez Peugeot',
}
# Raison donnée par le véhicule lui-même, selon le service
REASONS = {
    '/Doors': {
        'error': {0: "le véhicule n'est pas à l'arrêt"},
        'lock_resp_state': {2: 'une porte est ouverte', 3: 'demande refusée', 5: 'la clé est dans le véhicule'},
    },
    '/Horn': {'error': {0: "le véhicule n'est pas à l'arrêt", 1: 'patientez avant de recommencer'}},
    '/Lights': {'error': {0: "le véhicule n'est pas à l'arrêt", 2: 'patientez avant de recommencer'}},
    '/ThermalPrecond': {'error': {
        0: "le véhicule n'est pas à l'arrêt", 1: 'climatisation déjà en marche', 2: 'problème de communication',
        3: "le véhicule n'est pas à l'arrêt", 4: 'climatisation déjà arrêtée'}},
    '/VehCharge': {'error': {
        0: 'véhicule en veille', 1: 'charge déjà en cours', 2: 'problème de communication',
        3: "le véhicule n'est pas à l'arrêt"}},
}


def explain(service, code, answer):
    """Texte d'un échec, avec la raison du véhicule quand elle est donnée."""
    if 'no.matching.service.key' in str(answer.get('reason', '')):
        return "Échec : service non compris dans l'abonnement du véhicule"
    fields = REASONS.get('/VehCharge' if service.startswith('/VehCharge') else service, {})
    details = answer.get('resp_data') or {}
    for field, labels in fields.items():
        if details.get(field) in labels:
            return f'Échec : {labels[details[field]]}'
    return f"Échec : {FAILURES.get(code, 'code ' + code)}"


class MqttClient(mqtt.Client):
    """Certains serveurs de Peugeot perdent les gros paquets : la taille des segments TCP est réduite."""

    def _create_socket_connection(self):
        error = OSError('adresse introuvable')
        for family, kind, proto, _, address in socket.getaddrinfo(self._host, self._port, 0, socket.SOCK_STREAM):
            sock = socket.socket(family, kind, proto)
            try:
                try:
                    sock.setsockopt(socket.IPPROTO_TCP, socket.TCP_MAXSEG, 1456)
                except (AttributeError, OSError):
                    pass  # simple optimisation, absente de certains systèmes
                sock.settimeout(CONNECT_TIMEOUT)
                sock.connect(address)
                return sock
            except OSError as e:
                sock.close()
                error = e
        raise error


class Remote:
    """
    `on_progress(vin, label, text, done, ok)` suit une commande, `on_event(vin, event)` reçoit l'état temps réel.
    Ils sont appelés depuis le fil de paho : ils ne doivent pas bloquer longtemps.
    """

    def __init__(self, api, on_progress, on_event, host=HOST, port=PORT, tls=True):
        self.api = api
        self.on_progress = on_progress
        self.on_event = on_event
        self.host, self.port, self.tls = host, port, tls
        self.vins = []
        self.pending = {}
        self.client = None
        self.ready = threading.Event()
        self.refused_token = None
        self.lock = threading.RLock()

    @property
    def connected(self):
        return self.ready.is_set()

    # -- connexion ----------------------------------------------------------

    def connect(self):
        with self.lock:
            if self.connected:
                return
            self.close()
            token = self.api.remote_token(rejected=self.refused_token)
            # La reconnexion est gérée par le démon : paho réutiliserait un jeton périmé
            client = MqttClient(mqtt.CallbackAPIVersion.VERSION2, clean_session=True, reconnect_on_failure=False)
            if self.tls:
                client.tls_set()
            client.username_pw_set(USERNAME, token)
            client.on_connect = lambda c, u, f, reason, p: self._on_connect(c, reason, token)
            client.on_disconnect = lambda c, u, f, reason, p: self._on_disconnect(c, reason)
            client.on_message = self._on_message
            self.client = client
            try:
                client.connect(self.host, self.port, keepalive=120)
            except (OSError, ValueError) as e:
                self.client = None
                raise PsaError(f'Serveur de commandes Peugeot injoignable ({e})') from e
            client.loop_start()
            if not self.ready.wait(CONNECT_TIMEOUT):
                self.close()
                raise PsaError('Connexion au serveur de commandes Peugeot refusée')

    def close(self):
        client, self.client = self.client, None
        self.ready.clear()
        if client:
            client.disconnect()
            client.loop_stop()

    def watch(self, vins):
        """Véhicules dont on veut les événements."""
        with self.lock:
            new = [vin for vin in vins if vin not in self.vins]
            self.vins = list(vins)
            if self.connected:
                for vin in new:
                    self.client.subscribe(TOPIC_EVENT + vin)

    def _on_connect(self, client, reason, token):
        if reason.is_failure:
            LOG.warning('Serveur de commandes : connexion refusée (%s)', reason)
            self.refused_token = token
            return
        if client is not self.client:
            return
        self.refused_token = None
        client.subscribe(f"{TOPIC_RESPONSE}{self.api.session['customer']}/#")
        for vin in self.vins:
            client.subscribe(TOPIC_EVENT + vin)
        LOG.info('Connecté au serveur de commandes Peugeot')
        self.ready.set()

    def _on_disconnect(self, client, reason):
        if client is self.client:
            self.ready.clear()
            LOG.info('Déconnecté du serveur de commandes Peugeot (%s)', reason)

    # -- commandes ----------------------------------------------------------

    def send(self, vin, service, parameters, label):
        """Envoie une commande. La réponse arrive plus tard, par on_progress."""
        self.connect()
        now = datetime.now(timezone.utc)
        action = uuid4().hex + now.strftime('%Y%m%d%H%M%S%f')[:-3]
        self.pending[action] = {'vin': vin, 'service': service, 'parameters': parameters, 'label': label,
                                'sent': time.time(), 'retried': False}
        try:
            self._publish(action, self.api.remote_token())
        except Exception:
            self.pending.pop(action, None)
            raise
        self.on_progress(vin, label, 'Envoyée', False, True)
        return action

    def _publish(self, action, token):
        request = self.pending[action]
        customer = self.api.session['customer']
        LOG.debug('Commande %s %s', request['service'], request['parameters'])
        client = self.client
        if client is None:
            raise PsaError('Serveur de commandes Peugeot déconnecté')
        result = client.publish(f"{TOPIC_COMMAND}{customer}{request['service']}", json.dumps({
            'access_token': token, 'customer_id': customer, 'correlation_id': action,
            'req_date': datetime.now(timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ'),
            'vin': request['vin'], 'req_parameters': request['parameters'],
        }))
        if result.rc != mqtt.MQTT_ERR_SUCCESS:
            raise PsaError(f'Envoi de la commande impossible ({mqtt.error_string(result.rc)})')

    def expire(self):
        """Commandes restées sans réponse."""
        for action, request in list(self.pending.items()):
            if time.time() - request['sent'] > ANSWER_TIMEOUT and self.pending.pop(action, None):
                self.on_progress(request['vin'], request['label'], 'Échec : aucune réponse', True, False)

    def _on_message(self, client, userdata, message):
        try:
            data = json.loads(message.payload)
            if message.topic.startswith(TOPIC_EVENT):
                self.on_event(data.get('vin') or message.topic[len(TOPIC_EVENT):], data)
            else:
                self._on_answer(data)
        except Exception:  # une réponse inattendue ne doit pas arrêter le fil de paho
            LOG.exception('Message du serveur de commandes non traité')

    def _on_answer(self, data):
        action = data.get('correlation_id')
        request = self.pending.get(action)
        if not request:
            return  # commande envoyée par l'application MyPeugeot
        code = str(data.get('return_code') or data.get('process_code') or '')
        LOG.debug('Réponse %s : code %s %s %s', request['service'], code, data.get('reason', ''), data.get('resp_data', ''))
        if code in IN_PROGRESS:
            self.on_progress(request['vin'], request['label'], IN_PROGRESS[code], False, True)
        elif code in ('0', '1'):
            self.pending.pop(action, None)
            self.on_progress(request['vin'], request['label'], 'Réussie', True, True)
        elif code == '400' and not request['retried'] and 'no.matching.service.key' not in str(data.get('reason', '')):
            request['retried'] = True  # jeton périmé côté Peugeot : un seul nouvel essai
            threading.Thread(target=self._retry, args=(action,), daemon=True).start()
        elif code:
            self.pending.pop(action, None)
            self.on_progress(request['vin'], request['label'], explain(request['service'], code, data), True, False)

    def _retry(self, action):
        try:
            self._publish(action, self.api.remote_token(rejected=self.api.session.get('remote_token')))
        except Exception as e:
            request = self.pending.pop(action, None)
            LOG.warning('Nouvel essai impossible : %s', e)
            if request:
                self.on_progress(request['vin'], request['label'], f'Échec : {e}', True, False)
