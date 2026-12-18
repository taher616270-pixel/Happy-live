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
      part) echo "  error • Target of URI doesn't exist • lib/src/features/w/part/a.dart:3:8 • uri_does_not_exist"; exit 1 ;;
      part_windows) printf '%s\\n' '  error - Undefined name - lib\\src\\features\\w\\part\\a.dart:3:8 - undefined_identifier'; exit 1 ;;
      part_and_host) echo "  error • bad • lib/src/features/w/part/a.dart:3:8 • x"; echo "  error • bad 'lib/src/features/w/part/a.dart' • lib/src/features/w/host.dart:1:1 • x"; exit 1 ;;
      part_sibling) echo "  error • bad • lib/src/features/w/part_two/a.dart:3:8 • x"; exit 1 ;;
      tool_crash) echo "  error • bad • lib/src/features/w/part/a.dart:3:8 • x"; echo "  error • bad • lib/src/features/w/crash/a.dart:3:8 • x"; exit 1 ;;
      own_package) grep -q solo_player pubspec.yaml && exit 0
        echo "  error • Target of URI doesn't exist: 'package:solo_player/solo_player.dart' • lib/src/features/solo/player.dart:1:8 • uri_does_not_exist"; exit 1 ;;
      crash) echo "analyzer crashed" >&2; exit 3 ;;
      warnings) echo "  warning - y - lib/a.dart:2:1 - meh - unused"; echo "   info - z - lib/a.dart:3:1 - fyi - lint"; exit 0 ;;
    esac ;;
  test) printf "[%s]" "$@"; echo; exit 0 ;;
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
if '--errors-that-count' in sys.argv:
    if 'w/crash/' in open(sys.argv[-1]).read():
        sys.exit('boom')
    for line in open(sys.argv[-1], encoding='utf-8'):
        if 'error' in line and 'w/part/' not in line.replace(chr(92), '/').rsplit('lib/', 1)[-1]:
            print(line.rstrip())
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
        with open(flutter, 'w', encoding='utf-8', newline='\n') as f:
            f.write(FAKE_FLUTTER)
        os.chmod(flutter, os.stat(flutter).st_mode | stat.S_IEXEC)
        self.bin_dir = bin_dir

    def run_feature(self, mode):
        env = dict(os.environ, FAKE_ANALYZE=mode,
                   PATH=self.bin_dir + os.pathsep + os.environ.get('PATH', ''))
        return subprocess.run([find_bash(), 'tools/feature.sh', 'remove', 'x'], cwd=self.tmp,
                              env=env, capture_output=True, text=True, encoding='utf-8', timeout=120)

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

    def test_the_guards_run_without_the_whole_app_tests_and_the_look_counts(self):
        os.makedirs(os.path.join(self.tmp, 'test', 'architecture'))
        r = self.run_feature('warnings')
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        self.assertIn('[test][--exclude-tags][monorepo-only || look-ratchet][test/architecture]\n', r.stdout)

    def test_errors_inside_a_part_that_was_left_off_do_not_stop_the_install(self):
        for mode in ('part', 'part_windows'):
            r = self.run_feature(mode)
            self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
            self.assertIn('remove x: done', r.stdout)

    def test_an_error_outside_the_part_that_was_left_off_still_rolls_back(self):
        for mode in ('part_and_host', 'part_sibling', 'tool_crash'):
            r = self.run_feature(mode)
            self.assertNotEqual(r.returncode, 0, r.stdout + r.stderr)
            self.assert_rolled_back()

    def test_warnings_and_infos_do_not_stop_the_install(self):
        r = self.run_feature('warnings')
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        self.assertIn('remove x: done', r.stdout)
        self.assertIn('# generated', self.read('pubspec.yaml'))


class AFeatureWithItsOwnPackage(unittest.TestCase):
    """The real tool on a copy of this app plus one feature that brings a package: removing it drops the package and
    leaves the files, which no longer analyze."""

    def setUp(self):
        self.tmp = tempfile.mkdtemp()
        self.addCleanup(shutil.rmtree, self.tmp, True)
        for rel in GENERATED_BY_APPLY:
            if os.path.isfile(os.path.join(HERE, '..', rel)):
                os.makedirs(os.path.dirname(os.path.join(self.tmp, rel)), exist_ok=True)
                shutil.copy(os.path.join(HERE, '..', rel), os.path.join(self.tmp, rel))
        for d in ('tools', 'lib'):
            shutil.copytree(os.path.join(HERE, '..', d), os.path.join(self.tmp, d), dirs_exist_ok=True,
                            ignore=shutil.ignore_patterns('__pycache__'))
        self.put('lib/src/features/solo/feature.yaml', 'id: solo\nenabled: false\npaths: [features/solo]\ncomponents: []\n')
        self.put('lib/src/features/solo/deps.yaml', 'pubspec_dependencies: |\n  solo_player: ^1.0.0\n')
        self.put('lib/src/features/solo/player.dart', "import 'package:solo_player/solo_player.dart';\n")
        self.put('fakebin/flutter', FAKE_FLUTTER)
        os.chmod(os.path.join(self.tmp, 'fakebin', 'flutter'), 0o755)
        self.put('fakebin/flutter.bat', '@exit /b 0\r\n')  # what python itself runs on Windows
        installed = self.feature('install')
        self.assertEqual(installed.returncode, 0, installed.stdout + installed.stderr)
        self.assertIn('solo_player', self.read('pubspec.yaml'))

    def put(self, rel, text):
        full = os.path.join(self.tmp, *rel.split('/'))
        os.makedirs(os.path.dirname(full), exist_ok=True)
        with open(full, 'w', encoding='utf-8', newline='\n') as f:
            f.write(text)

    def read(self, rel):
        with open(os.path.join(self.tmp, *rel.split('/')), encoding='utf-8') as f:
            return f.read()

    def feature(self, action):
        env = dict(os.environ, FAKE_ANALYZE='own_package',
                   PATH=os.path.join(self.tmp, 'fakebin') + os.pathsep + os.environ.get('PATH', ''))
        return subprocess.run([find_bash(), 'tools/feature.sh', action, 'solo'], cwd=self.tmp,
                              env=env, capture_output=True, text=True, encoding='utf-8', errors='replace', timeout=120)

    def test_it_can_be_removed(self):
        r = self.feature('remove')
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        self.assertNotIn('solo_player', self.read('pubspec.yaml'))
        self.assertIn('enabled: false', self.read('lib/src/features/solo/feature.yaml'))

    def test_it_stays_when_the_app_still_imports_it(self):
        self.put('lib/src/core/leak.dart', "import 'package:general/src/features/solo/player.dart';\n")
        r = self.feature('remove')
        self.assertNotEqual(r.returncode, 0, r.stdout + r.stderr)
        self.assertIn('solo_player', self.read('pubspec.yaml'))
        self.assertIn('enabled: true', self.read('lib/src/features/solo/feature.yaml'))


if __name__ == '__main__':
    unittest.main()
