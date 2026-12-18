import importlib.util
import os
import shutil
import subprocess
import sys
import tempfile
import unittest

from PIL import Image

HERE = os.path.dirname(os.path.abspath(__file__))
SRC = os.path.join(HERE, 'gen-stat-icon.py')


def glyph(path, box):
    im = Image.new('RGBA', (64, 64), (0, 0, 0, 0))
    im.paste((255, 255, 255, 255), box)
    im.save(path)


class GenStatIcon(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = self.tmp.name
        os.makedirs(os.path.join(self.root, 'tools', 'brand', 'acme'))
        shutil.copy(SRC, os.path.join(self.root, 'tools', 'gen-stat-icon.py'))
        glyph(os.path.join(self.root, 'tools', 'brand', 'stat-icon.default.png'), (8, 8, 56, 56))

    def run_gen(self, client, *extra, env=None):
        e = {k: v for k, v in os.environ.items() if k != 'REQUIRE_OWN_STAT_ICON'}
        e.update(env or {})
        return subprocess.run([sys.executable, '-I', os.path.join(self.root, 'tools', 'gen-stat-icon.py'), client, *extra],
                              capture_output=True, text=True, env=e)

    def out(self):
        return os.path.join(self.root, 'android', 'app', 'src', 'main', 'res', 'drawable-xxhdpi', 'ic_stat_notification.png')

    def test_client_without_own_glyph_fails_when_required(self):
        r = self.run_gen('acme', '--require-own')
        self.assertNotEqual(r.returncode, 0)
        self.assertIn('default (App Go)', r.stderr)
        self.assertFalse(os.path.exists(self.out()))

    def test_env_switch_is_equivalent(self):
        r = self.run_gen('acme', env={'REQUIRE_OWN_STAT_ICON': '1'})
        self.assertNotEqual(r.returncode, 0)

    def test_own_glyph_copied_from_default_fails(self):
        shutil.copy(os.path.join(self.root, 'tools', 'brand', 'stat-icon.default.png'),
                    os.path.join(self.root, 'tools', 'brand', 'acme', 'stat-icon.png'))
        r = self.run_gen('acme', '--require-own')
        self.assertNotEqual(r.returncode, 0)

    def test_default_with_one_pixel_changed_fails(self):
        d = os.path.join(self.root, 'tools', 'brand')
        im = Image.open(os.path.join(d, 'stat-icon.default.png')).convert('RGBA')
        im.putpixel((32, 32), (255, 255, 255, 200))
        im.save(os.path.join(d, 'acme', 'stat-icon.png'))
        self.assertNotEqual(self.run_gen('acme', '--require-own').returncode, 0)

    def test_default_scaled_down_on_a_bigger_canvas_fails(self):
        d = os.path.join(self.root, 'tools', 'brand')
        small = Image.open(os.path.join(d, 'stat-icon.default.png')).convert('RGBA').resize((20, 20), Image.LANCZOS)
        big = Image.new('RGBA', (128, 128), (0, 0, 0, 0))
        big.paste(small, (54, 54))
        big.save(os.path.join(d, 'acme', 'stat-icon.png'))
        self.assertNotEqual(self.run_gen('acme', '--require-own').returncode, 0)

    def test_apply_identity_passes_the_flag_only_when_asked(self):
        git = shutil.which('git')
        self.assertTrue(git)
        subprocess.run([git, 'init', '-q', self.root], check=True)
        shutil.copy(os.path.join(HERE, 'apply-identity.sh'), os.path.join(self.root, 'tools', 'apply-identity.sh'))
        with open(os.path.join(self.root, 'tools', 'set_app_identity.py'), 'w') as f:
            f.write('raise SystemExit(0)' + chr(10))
        bash = shutil.which('bash')
        self.assertTrue(bash)

        def apply(env):
            e = {k: v for k, v in os.environ.items() if k != 'REQUIRE_OWN_STAT_ICON'}
            e.update(env)
            return subprocess.run([bash, 'tools/apply-identity.sh', 'acme'], cwd=self.root, capture_output=True, text=True, env=e)
        r = apply({'REQUIRE_OWN_STAT_ICON': '1'})
        self.assertNotEqual(r.returncode, 0)
        self.assertIn('default (App Go)', r.stderr + r.stdout)
        self.assertFalse(os.path.exists(self.out()))
        self.assertEqual(apply({}).returncode, 0)
        self.assertTrue(os.path.exists(self.out()))

    def test_own_glyph_passes_and_differs_from_default_output(self):
        glyph(os.path.join(self.root, 'tools', 'brand', 'acme', 'stat-icon.png'), (20, 4, 44, 60))
        r = self.run_gen('acme', '--require-own')
        self.assertEqual(r.returncode, 0, r.stderr)
        own = Image.open(self.out()).split()[3].tobytes()
        os.remove(os.path.join(self.root, 'tools', 'brand', 'acme', 'stat-icon.png'))
        self.assertEqual(self.run_gen('acme').returncode, 0)
        self.assertNotEqual(own, Image.open(self.out()).split()[3].tobytes())

    def test_without_flag_buyer_keeps_default_fallback(self):
        r = self.run_gen('acme')
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertTrue(os.path.exists(self.out()))


if __name__ == '__main__':
    unittest.main()
