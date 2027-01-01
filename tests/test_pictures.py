"""Photos du véhicule en double."""
import struct
import sys
import os
import threading
import unittest
import zlib
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'resources', 'epeugeotd'))

import psa  # noqa: E402


def png(color, text=b''):
    def chunk(name, data):
        return struct.pack('>I', len(data)) + name + data + struct.pack('>I', zlib.crc32(name + data))
    return (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', 1, 1, 8, 2, 0, 0, 0)) + chunk(b'tEXt', b'date\0' + text)
            + chunk(b'IDAT', zlib.compress(b'\0' + color)) + chunk(b'IEND', b''))


PAGES = {'/a': png(b'abc', b'1'), '/a2': png(b'abc', b'2'), '/b': png(b'xyz'), '/j': b'jpeg', '/j2': b'jpeg'}


class Pictures(unittest.TestCase):
    def setUp(self):
        class Handler(BaseHTTPRequestHandler):
            def do_GET(self):
                found = PAGES.get(self.path)
                self.send_response(200 if found else 404)
                self.send_header('Content-Type', 'image/png' if found else 'text/html')
                self.end_headers()
                self.wfile.write(found or b'absent')

            def log_message(self, *args):
                pass
        self.server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
        threading.Thread(target=self.server.serve_forever, daemon=True).start()
        self.addCleanup(self.server.server_close)
        self.addCleanup(self.server.shutdown)

    def urls(self, *names):
        return [f'http://127.0.0.1:{self.server.server_port}/{name}' for name in names]

    def test_same_image_kept_once(self):
        unique, same = psa.unique_pictures(self.urls('a', 'a2', 'b', 'j', 'j2', 'a'))
        self.assertEqual(unique, self.urls('a', 'b', 'j'))
        self.assertEqual(same, dict(zip(self.urls('a2', 'j2'), self.urls('a', 'j'))))

    def test_unreadable_images_are_kept(self):
        urls = self.urls('absent1', 'absent2', 'b')
        self.assertEqual(psa.unique_pictures(urls), (urls, {}))


if __name__ == '__main__':
    unittest.main()
