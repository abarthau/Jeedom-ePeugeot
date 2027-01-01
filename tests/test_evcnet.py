"""Lecture des recharges face à un portail EVC-net simulé."""
import logging
import unittest

from fakes import FakePortal

from evcnet import EvcCode, EvcError, EvcLogin, EvcNet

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
        self.assertEqual(charges['evc:13']['cost'], 1)  # prix hors taxe à défaut du prix TTC
        self.assertEqual([query['cardId'] for query in portal.queries], ['501', '502'])
        client.charges()
        self.assertEqual(len(portal.posts), 1)  # une seule connexion

    def test_one_card_and_spots(self):
        portal = FakePortal(spots=['77'])
        self.assertEqual([c['id'] for c in self.client(portal, card='fr emo c123').charges()], ['evc:11'])
        self.assertEqual([(q['cardId'], q['rechargeSpotIds']) for q in portal.queries], [('501', []), (None, ['77'])])

    def test_card_only_account(self):
        portal = FakePortal()
        portal.no_overview = True
        client = self.client(portal)
        for _ in range(3):
            self.assertEqual(len(client.charges()), 2)
        self.assertEqual(len(portal.posts), 1)  # session reconnue malgré la réponse vide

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
