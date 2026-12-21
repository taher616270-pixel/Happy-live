"""Tests for tools/feature.sh: python3 -m unittest tools/test_feature_sh.py

feature.sh runs in a throw-away tree with a fake `flutter` on the PATH, so the
analyze gate is exercised without a real project.
"""
import os
import shutil
import stat
import subprocess
import tempfile
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))

FAKE_FLUTTER = """#!/usr/bin/env bash
case "$1" in
  pub) exit 0 ;;
  analyze)
    case "$FAKE_ANALYZE" in
      errors) echo "Analyzing lib..."; echo "  error - x - lib/a.dart:1:1 - boom - bad"; exit 1 ;;
      crash) echo "analyzer crashed" >&2; exit 3 ;;
      warnings) echo "  warning - y - lib/a.dart:2:1 - meh - unused"; echo "   info - z - lib/a.dart:3:1 - fyi - lint"; exit 0 ;;
    esac ;;
  test) exit 0 ;;
esac
exit 0
"""

# every file apply_features.py rewrites (its PUBSPEC, APP_MODULES, MANIFEST, PROGUARD, PLIST, ENTITLEMENTS, PODFILE, GRADLE, ROOT_GRADLE)
GENERATED_BY_APPLY = [
    'pubspec.yaml', 'pubspec.lock', 'lib/src/app_modules.dart', 'android/app/src/main/AndroidManifest.xml',
    'android/app/proguard-rules.pro', 'android/app/build.gradle', 'android/build.gradle', 'ios/Runner/Info.plist',
    'ios/Runner/Runner.entitlements', 'ios/Podfile',
]

FAKE_APPLY = """import sys
if '--set' in sys.argv:
    for rel in %r:
        with open(rel, 'a') as f:
            f.write('# generated\\n')
    with open('lib/src/features/x/feature.yaml', 'w') as f:
        f.write('enabled: false\\n')
""" % (GENERATED_BY_APPLY,)


def find_bash():
    for d in os.environ.get('PATH', '').split(os.pathsep):
        if 'system32' in d.lower():  # WSL launcher, not a real bash here
            continue
        for name in ('bash.exe', 'bash'):
            p = os.path.join(d, name)
            if os.path.isfile(p):
                return p
    return shutil.which('bash')


class AnalyzeGate(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp()
        self.addCleanup(shutil.rmtree, self.tmp, True)
        root = self.tmp
        os.makedirs(os.path.join(root, 'tools'))
        shutil.copy(os.path.join(HERE, 'feature.sh'), os.path.join(root, 'tools', 'feature.sh'))
        with open(os.path.join(root, 'tools', 'apply_features.py'), 'w') as f:
            f.write(FAKE_APPLY)
        self.originals = {rel: 'original of %s\n' % rel for rel in GENERATED_BY_APPLY}
        self.originals['lib/src/features/x/feature.yaml'] = 'enabled: true\n'
        for rel, text in self.originals.items():
            p = os.path.join(root, *rel.split('/'))
            os.makedirs(os.path.dirname(p), exist_ok=True)
            with open(p, 'w', newline='') as f:
                f.write(text)
        bin_dir = os.path.join(root, 'fakebin')
        os.makedirs(bin_dir)
        flutter = os.path.join(bin_dir, 'flutter')
        with open(flutter, 'w', newline='\n') as f:
            f.write(FAKE_FLUTTER)
        os.chmod(flutter, os.stat(flutter).st_mode | stat.S_IEXEC)
        self.bin_dir = bin_dir

    def run_feature(self, mode):
        env = dict(os.environ, FAKE_ANALYZE=mode,
                   PATH=self.bin_dir + os.pathsep + os.environ.get('PATH', ''))
        return subprocess.run([find_bash(), 'tools/feature.sh', 'remove', 'x'], cwd=self.tmp,
                              env=env, capture_output=True, text=True, timeout=120)

    def read(self, rel):
        with open(os.path.join(self.tmp, *rel.split('/')), newline='') as f:
            return f.read()

    def assert_rolled_back(self):
        for rel, text in self.originals.items():
            self.assertEqual(self.read(rel), text, rel)

    def test_analyze_errors_roll_back_and_exit_non_zero(self):
        r = self.run_feature('errors')
        self.assertNotEqual(r.returncode, 0, r.stdout + r.stderr)
        self.assertIn('error - x', r.stdout)
        self.assertIn('restoring the generated files', r.stderr)
        self.assert_rolled_back()

    def test_analyze_failing_without_an_error_line_rolls_back(self):
        r = self.run_feature('crash')
        self.assertNotEqual(r.returncode, 0, r.stdout + r.stderr)
        self.assert_rolled_back()

    def test_warnings_and_infos_do_not_stop_the_install(self):
        r = self.run_feature('warnings')
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        self.assertIn('remove x: done', r.stdout)
        self.assertIn('# generated', self.read('pubspec.yaml'))


if __name__ == '__main__':
    unittest.main()
