"""Échange réel entre la classe PHP et la socket du démon."""
import logging
import os
import shutil
import subprocess
import tempfile
import threading
import unittest

import fakes  # noqa: F401  (chemin du démon)
import epeugeotd
from psa import PsaError

logging.disable(logging.CRITICAL)


@unittest.skipUnless(shutil.which('php'), 'php absent')
class LinkTest(unittest.TestCase):
    def test_commands(self):
        received = []

        class FakeDaemon:
            def handle(self, request):
                received.append({k: v for k, v in request.items() if k != 'apikey'})
                if request.get('cmd') == 'lock':
                    raise PsaError('Refusé : été')
                return {}

        server = epeugeotd.Server(0, 'KEY', FakeDaemon())
        threading.Thread(target=server.serve_forever, daemon=True).start()
        with tempfile.TemporaryDirectory() as folder:
            with open(os.path.join(folder, 'deamon.pid'), 'w', encoding='ascii') as file:
                file.write(str(os.getpid()))
            script = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'link.php')
            result = subprocess.run([shutil.which('php'), script, str(server.server_address[1])], timeout=30,
                                    env=dict(os.environ, EP_TMP=folder), capture_output=True)
        server.shutdown()
        server.server_close()
        self.assertEqual(result.stdout.decode(), 'Refusé : été', result.stderr)
        self.assertEqual(received, [
            {'action': 'reload'},
            {'action': 'command', 'vin': 'VINTEST0000001234', 'cmd': 'charge_start_time_set', 'value': '22:30'},
            {'action': 'command', 'vin': 'VINTEST0000001234', 'cmd': 'lock', 'value': None}])


if __name__ == '__main__':
    unittest.main()
