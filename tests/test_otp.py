"""Protocole OTP face à un serveur simulé qui vérifie toutes les preuves : python -m unittest discover tests"""
import json
import unittest

from fakes import FakeOtp

from otp import Otp, OtpError


class OtpTest(unittest.TestCase):
    def test_activation_and_codes(self):
        fake = FakeOtp()
        otp = Otp('device', fake.url)
        otp.activate('123456', '4321')
        self.assertEqual(fake.errors, [])
        for turn in range(3):
            # L'état passe par du JSON, comme dans la configuration de Jeedom
            otp = Otp.load(json.loads(json.dumps(otp.dump())), fake.url)
            fake.twice = turn == 1
            self.assertEqual(otp.code(), fake.expected())
        self.assertEqual(fake.errors, [])

    def test_refusals(self):
        fake = FakeOtp()
        with self.assertRaises(OtpError):
            Otp('device', fake.url).activate('123456', '0000')
        fake.error = 'NOK:MAXNBTOOLS'
        with self.assertRaisesRegex(OtpError, "nombre maximal d'appareils"):
            Otp('device', fake.url).activate('123456', '4321')


if __name__ == '__main__':
    unittest.main()
