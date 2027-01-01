"""Lecture des recharges face à un portail EVC-net simulé."""
import logging
import re
import unittest
from datetime import datetime, timedelta, timezone
from pathlib import Path

from fakes import FakePortal

from evcnet import EvcCode, EvcError, EvcLogin, EvcNet, summary

logging.disable(logging.CRITICAL)


class EvcNetTest(unittest.TestCase):
    def client(self, portal, password='secret', **extra):
        self.saved = []
        client = EvcNet(lambda: self.saved.append(1))
        client.configure(dict({'url': portal.url, 'user': 'moi', 'password': password}, **extra))
        return client

    def test_charges(self):
        portal = FakePortal()
        client = self.client(portal)
        charges = {charge['id']: charge for charge in client.charges()}
        self.assertEqual(sorted(charges), ['evc:11', 'evc:13'])  # la recharge en cours attend sa fin
        self.assertEqual((charges['evc:11']['kwh'], charges['evc:11']['cost'], charges['evc:11']['place']), (20.5, 8.2, 'Borne du marché'))
        self.assertEqual(charges['evc:11']['end'] - charges['evc:11']['start'], 7200)
        self.assertEqual((charges['evc:11']['taxed'], charges['evc:13']['taxed']), (True, False))
        self.assertEqual(charges['evc:13']['cost'], 1)  # prix hors taxe à défaut du prix TTC
        self.assertEqual(portal.queries, [{'transactions': 2000, 'transactionsMaxAge': None, 'maxCache': 0}])  # comme le site
        client.charges()
        self.assertEqual(len(portal.posts), 1)  # une seule connexion

    def test_one_card_and_spots(self):
        portal = FakePortal(spots=['77'])
        self.assertEqual([c['id'] for c in self.client(portal, card='fr emo c123').charges()], ['evc:11'])
        self.assertEqual([q.get('rechargeSpotIds') for q in portal.queries], [None, ['77']])

    def test_card_only_account(self):
        portal = FakePortal()
        portal.no_overview = True
        client = self.client(portal)
        for _ in range(3):
            self.assertEqual(len(client.charges()), 2)
        self.assertEqual(len(portal.posts), 1)  # session reconnue malgré la réponse vide

    def test_one_refused_query(self):
        portal = FakePortal(spots=['77'])
        client = self.client(portal)
        portal.broken_spots = True  # le portail répond 500 dès que les bornes sont demandées
        self.assertEqual([c['id'] for c in client.charges()], ['evc:11', 'evc:13'])
        self.assertEqual(client.found, {'spots': 1, 'rows': 3})
        portal.rows = {}
        self.assertEqual(client.charges(), [])
        self.assertEqual(client.found['rows'], 0)

    def test_expired_session(self):
        portal = FakePortal()
        client = self.client(portal)
        client.charges()
        portal.sessions.clear()
        self.assertEqual(len(client.charges()), 2)
        self.assertEqual(len(portal.posts), 2)

    def test_code(self):
        portal = FakePortal(two_factor=True)
        client = self.client(portal)
        with self.assertRaises(EvcCode):
            client.login()
        self.assertEqual(client.state, 'code')
        with self.assertRaises(EvcCode):
            client.verify('000000')
        client.verify(' 123 456 ')
        self.assertEqual((client.state, portal.posts[-1][1]['trust_device']), ('ok', '1'))
        self.assertEqual(len(client.charges()), 2)
        # La session reprend après un redémarrage, sans nouveau code
        again = self.client(portal, session=client.session())
        self.assertEqual(len(again.charges()), 2)
        # Expirée, elle n'envoie pas de code que personne n'attend
        portal.sessions.clear()
        before = len(portal.posts)
        for _ in range(2):
            with self.assertRaises(EvcLogin):
                again.charges()
        self.assertEqual((len(portal.posts), again.state), (before, 'login'))

    def test_running(self):
        portal = FakePortal()
        client = self.client(portal)
        client.charges()
        self.assertIsNone(client.running)  # ligne ancienne restée sans fin
        start = datetime.now(timezone.utc) - timedelta(minutes=30)
        portal.rows['501'][1]['EVENTDATE_ISO'] = start.isoformat()
        self.assertEqual(len(client.charges()), 2)
        self.assertEqual((client.running['energy'], client.running['place']), (3, 'Borne du marché'))
        values = summary([], client.running, datetime.now())
        self.assertEqual((values['now_charging'], values['now_duration'], values['total_count']), (1, 30, 0))

    def test_summary(self):
        def charge(year, month, day, kwh, cost):
            start = datetime(year, month, day, 12).timestamp()
            return {'start': start, 'end': start + 5400, 'kwh': kwh, 'cost': cost, 'taxed': True, 'place': 'Gare'}
        charges = [charge(2027, 1, 5, 20, 8), charge(2027, 1, 2, 10, None), charge(2026, 12, 31, 5, 2), charge(2025, 1, 5, 1, 1)]
        values = summary(charges, None, datetime(2027, 1, 20))
        self.assertEqual([values[f'this_month_{x}'] for x in ('count', 'energy', 'cost')], [2, 30, 8])
        self.assertEqual([values[f'prev_month_{x}'] for x in ('count', 'energy', 'cost')], [1, 5, 2])
        self.assertEqual((values['this_year_count'], values['total_count'], values['total_cost']), (2, 4, 11))
        self.assertEqual((values['last_date'], values['last_duration'], values['last_price']), ('05/01/2027 12:00', 90, 0.4))
        for item in charges:
            item['taxed'] = False  # prix hors taxe : il n'est pas annoncé comme TTC
        self.assertEqual(summary(charges, None, datetime(2027, 1, 20))['last_price'], '')
        # Chaque valeur a son info dans Jeedom
        source = (Path(__file__).parents[1] / 'core/class/epeugeot.class.php').read_text(encoding='utf-8')
        block = source.split('function serviceDefinitions')[1].split('function serviceActions')[0]
        names = set(re.findall(r"^      '(\w+)' => array\(", block, re.M))
        self.assertEqual(names - set(values), {'service_connected', 'service_synced'})
        self.assertEqual(set(values) - names, set())

    def test_bad_password_is_tried_once(self):
        portal = FakePortal()
        client = self.client(portal, password='faux')
        for _ in range(3):
            with self.assertRaises(EvcLogin):
                client.charges()
        self.assertEqual(len(portal.posts), 1)

    def test_other_site(self):
        portal = FakePortal()
        portal.evil = True
        with self.assertRaisesRegex(EvcError, 'autre adresse'):
            self.client(portal).login()


if __name__ == '__main__':
    unittest.main()
