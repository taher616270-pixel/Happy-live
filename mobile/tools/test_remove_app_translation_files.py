"""Tests for tools/remove_app_translation_files.py: python -m unittest tools/test_remove_app_translation_files.py

The script deletes files, so every end-to-end case runs it as a child process on a throw-away checkout built in a temp folder
(it never sees the real one)."""
import hashlib
import io
import json
import os
import shutil
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import remove_app_translation_files as rm  # noqa: E402

SCRIPT = os.path.join(HERE, 'remove_app_translation_files.py')


def link_dir(link, target):
    """Make [link] a directory link to [target]: a junction on Windows (it needs no privilege), a symlink elsewhere. False when the
    machine does not allow one."""
    if os.name == 'nt':
        try:
            import _winapi
            _winapi.CreateJunction(target, link)
            return True
        except (ImportError, AttributeError, OSError):
            return False
    try:
        os.symlink(target, link, target_is_directory=True)
        return True
    except OSError:
        return False


def unlink_dir(link):
    """Remove the link [link] made by link_dir, never what it points at: a junction goes with rmdir (Windows), a symlink with unlink
    (rmdir refuses a symlink on Linux: NotADirectoryError)."""
    if not os.path.lexists(link):
        return
    if os.name == 'nt':
        os.rmdir(link)
    else:
        os.unlink(link)


def load_text(path):
    with open(path, encoding='utf-8') as f:
        return f.read()


def load(path):
    return json.loads(load_text(path))


def run_main(*argv):
    """rm.main(argv) in this process, for the tests that have to replace one of its steps: (exit code, what it printed)."""
    out = io.TextIOWrapper(io.BytesIO(), encoding='utf-8')
    saved, sys.stdout = sys.stdout, out
    try:
        code = rm.main(['--allow-dirty', '--no-generate', *argv])
    finally:
        sys.stdout = saved
    out.flush()
    return code, out.buffer.getvalue().decode('utf-8')

ONLY_TRANSLATION = '# Assets this feature owns.\r\nassets:\r\n  - lib/src/features/a/translations/ar.json\r\n'
MIXED = ('# Assets this feature owns.\r\nassets:\r\n  - lib/src/features/b/assets/icons/x.png\r\n'
         '  - lib/src/features/b/translations/ar.json  # texts\r\n  - lib/src/features/b/assets/icons/y.png\r\n')
DYNAMIC = ('assets:\r\n  - lib/src/features/c/translations/ar.json\r\ndynamic:\r\n'
           '  - {path: lib/src/features/c/assets/badges/, reason: "built from $level"}\r\n')
FONTS = ('assets:\r\n  - lib/src/features/d/translations/ar.json\r\nfonts: |\r\n  - family: Foo\r\n    fonts:\r\n'
         '      - asset: lib/src/features/d/assets/foo.ttf\r\n')


class StripAssetsYaml(unittest.TestCase):
    def test_a_file_that_declares_only_the_translation_goes(self):
        new, removed = rm.strip_assets_yaml(ONLY_TRANSLATION)
        self.assertIsNone(new)
        self.assertEqual(removed, ['lib/src/features/a/translations/ar.json'])

    def test_the_other_lines_comments_and_line_endings_stay(self):
        new, removed = rm.strip_assets_yaml(MIXED)
        self.assertEqual(removed, ['lib/src/features/b/translations/ar.json'])
        self.assertEqual(new, '# Assets this feature owns.\r\nassets:\r\n  - lib/src/features/b/assets/icons/x.png\r\n'
                              '  - lib/src/features/b/assets/icons/y.png\r\n')

    def test_lf_files_stay_lf(self):
        new, _ = rm.strip_assets_yaml(MIXED.replace('\r\n', '\n'))
        self.assertNotIn('\r', new)

    def test_an_assets_header_left_empty_goes_but_dynamic_stays(self):
        new, _ = rm.strip_assets_yaml(DYNAMIC)
        self.assertEqual(new, 'dynamic:\r\n  - {path: lib/src/features/c/assets/badges/, reason: "built from $level"}\r\n')

    def test_a_fonts_block_keeps_the_file(self):
        new, _ = rm.strip_assets_yaml(FONTS)
        self.assertEqual(new, 'fonts: |\r\n  - family: Foo\r\n    fonts:\r\n      - asset: lib/src/features/d/assets/foo.ttf\r\n')

    def test_a_translations_folder_declaration_goes_too(self):
        new, removed = rm.strip_assets_yaml('assets:\n  - lib/src/features/e/translations/\n  - lib/src/features/e/assets/a.png\n')
        self.assertEqual(removed, ['lib/src/features/e/translations/'])
        self.assertEqual(new, 'assets:\n  - lib/src/features/e/assets/a.png\n')

    def test_nothing_to_remove_returns_the_text_as_it_is(self):
        text = 'assets:\r\n  - lib/src/features/f/assets/a.png'
        self.assertEqual(rm.strip_assets_yaml(text), (text, []))

    def test_a_similar_looking_folder_is_not_touched(self):
        text = 'assets:\n  - lib/src/features/f/assets/translations_icons/a.png\n'
        self.assertEqual(rm.strip_assets_yaml(text), (text, []))


class StripPubspec(unittest.TestCase):
    PUBSPEC = ('flutter:\n  assets:\n    - assets/images/logo.png\n    - assets/translations/\n'
               '    # >>> features assets: generated by tools/apply-features.sh from the features\' assets.yaml, do not edit >>>\n'
               '    - lib/src/features/a/translations/ar.json\n'
               '    # <<< features assets <<<\n  fonts:\n    - family: X\n')

    def test_only_the_static_lines_are_cut_the_generated_block_is_the_generator_s(self):
        new, removed = rm.strip_pubspec_static(self.PUBSPEC)
        self.assertEqual(removed, ['- assets/translations/'])
        self.assertIn('    - lib/src/features/a/translations/ar.json', new)
        self.assertNotIn('    - assets/translations/', new)
        self.assertIn('    - assets/images/logo.png', new)


class Checkout:
    """A throw-away app checkout with the shapes the script meets."""

    def __init__(self, tmp):
        self.root = os.path.join(tmp, 'app')
        self.write('lib/src/features/a/assets.yaml', ONLY_TRANSLATION)
        self.write('lib/src/features/a/translations/ar.json', '{"Hello": "مرحبا"}')
        self.write('lib/src/features/a/a_strings.dart', "class AStrings {\n  static const String hello = 'Hello';\n"
                                                         "  static const String bye = 'Bye';\n}\n")
        self.write('lib/src/features/a/a_screen.dart', 'final w = [Text(AStrings.hello.tr()), Text(AStrings.bye.tr())];\n')
        self.write('lib/src/features/b/assets.yaml', MIXED)
        self.write('lib/src/features/b/translations/ar.json', '{"Bye": "مع السلامة"}')
        self.write('lib/src/core/translations/locale_keys.dart', 'class LocaleKeys {}\n')
        self.write('pubspec.yaml', 'name: app\nflutter:\n  assets:\n    - assets/images/logo.png\n')
        self.lost = os.path.join(tmp, 'kept.json')     # where the tool is told to keep the texts it drops (outside the checkout)

    def path(self, rel):
        return os.path.join(self.root, *rel.split('/'))

    def write(self, rel, text):
        p = self.path(rel)
        os.makedirs(os.path.dirname(p), exist_ok=True)
        with open(p, 'wb') as f:
            f.write(text.encode('utf-8'))

    def read(self, rel):
        with open(self.path(rel), 'rb') as f:
            return f.read().decode('utf-8')

    def exists(self, rel):
        return os.path.exists(self.path(rel))

    def digest(self):
        """A hash of every file of the checkout and its name (not .git: `git status` refreshes its own index)."""
        h = hashlib.sha1()
        for dp, dn, fn in sorted(os.walk(self.root)):
            if '.git' in os.path.relpath(dp, self.root).split(os.sep):
                continue
            dn.sort()
            for n in sorted(fn):
                h.update(os.path.join(dp, n).encode())
                with open(os.path.join(dp, n), 'rb') as f:
                    h.update(f.read())
        return h.hexdigest()

    def run(self, *args, allow_dirty=True, env=None, generate=False):
        """The tool as a child process on this checkout; [env] is added to the environment it gets; the generator (tools/apply_features.py
        of the checkout) runs only when [generate]."""
        flags = ['--allow-dirty'] if allow_dirty else []
        flags += [] if generate else ['--no-generate']
        # -B: the tool imports the checkout's own tools/, and a __pycache__ written there would be a change of the checkout
        r = subprocess.run([sys.executable, '-B', '-X', 'utf8', SCRIPT, '--root', self.root, *flags, *args],
                           capture_output=True, text=True, encoding='utf-8', timeout=120,
                           env=None if env is None else {**os.environ, **env})
        return r.returncode, r.stdout + r.stderr

    def accepting_loss(self, *args, **kw):
        """--apply --accept-loss, with the file the tool must be given for the texts it drops."""
        return self.run('--apply', '--accept-loss', '--lost-json', self.lost, *args, **kw)

    def git(self, *args):
        subprocess.run(['git', '-c', 'user.name=t', '-c', 'user.email=t@t', *args], cwd=self.root, check=True,
                       capture_output=True, timeout=60)


class EndToEnd(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.app = Checkout(self.tmp.name)

    def test_a_dry_run_changes_nothing(self):
        before = self.app.digest()
        code, out = self.app.run('--accept-loss')
        self.assertEqual(code, 0, out)
        self.assertIn('translation files: 2', out)
        self.assertIn('dry run', out)
        self.assertEqual(self.app.digest(), before)

    def test_apply_removes_the_files_the_declarations_and_adds_the_guard(self):
        code, out = self.app.accepting_loss()
        self.assertEqual(code, 0, out)
        self.assertFalse(self.app.exists('lib/src/features/a/translations'))
        self.assertFalse(self.app.exists('lib/src/features/b/translations'))
        self.assertFalse(self.app.exists('lib/src/features/a/assets.yaml'))
        self.assertEqual(self.app.read('lib/src/features/b/assets.yaml').count('translations'), 0)
        self.assertIn('x.png', self.app.read('lib/src/features/b/assets.yaml'))
        self.assertTrue(self.app.exists('lib/src/core/translations/locale_keys.dart'), 'code in a translations folder stays')
        self.assertTrue(self.app.exists('test/architecture/no_app_translation_files_test.dart'))
        self.assertIn('done: 2 file(s) removed', out)

    def test_running_again_finds_nothing_to_do(self):
        self.app.accepting_loss()
        before = self.app.digest()
        code, out = self.app.accepting_loss()
        self.assertEqual(code, 0, out)
        self.assertIn('nothing to do', out)
        self.assertEqual(self.app.digest(), before)

    def test_without_a_server_comparison_it_refuses_unless_told_to_drop_unchecked(self):
        before = self.app.digest()
        code, out = self.app.run('--apply')
        self.assertEqual(code, 1, out)
        self.assertIn('refused', out)
        self.assertEqual(self.app.digest(), before)

    def test_an_old_branch_that_brings_the_base_file_back_is_cleaned_too(self):
        self.app.write('assets/translations/ar.json', '{"Hi": "اهلا"}')
        self.app.write('pubspec.yaml', 'name: app\nflutter:\n  assets:\n    - assets/images/logo.png\n    - assets/translations/\n')
        code, out = self.app.accepting_loss()
        self.assertEqual(code, 0, out)
        self.assertFalse(self.app.exists('assets/translations'))
        self.assertNotIn('translations', self.app.read('pubspec.yaml'))
        self.assertIn('assets/images/logo.png', self.app.read('pubspec.yaml'))

    def test_only_the_language_file_goes_the_code_and_the_subfolder_beside_it_stay(self):
        self.app.write('lib/src/features/a/translations/locale_keys.dart', 'class K {}\n')
        self.app.write('lib/src/features/a/translations/sub/ar.json', '{"S": "s"}')
        code, out = self.app.accepting_loss()
        self.assertEqual(code, 0, out)
        self.assertFalse(self.app.exists('lib/src/features/a/translations/ar.json'))
        self.assertTrue(self.app.exists('lib/src/features/a/translations/locale_keys.dart'), 'code stays')
        self.assertTrue(self.app.exists('lib/src/features/a/translations/sub/ar.json'), 'a folder inside a translations folder is not scanned')

    def test_files_that_are_not_the_app_translation_files_stay(self):
        keep = ['lib/src/features/c/assets/lottie/en.json',            # a language file's name in a folder that is not `translations`
                'test/fixtures/translations/ar.json',                   # a fixture of a test: not under lib/ or assets/
                'android/app/src/main/assets/translations/ar.json']     # an Android asset: not under the app's assets/
        for rel in keep:
            self.app.write(rel, '{"Keep": "me"}')
        code, out = self.app.accepting_loss()
        self.assertEqual(code, 0, out)
        for rel in keep:
            self.assertTrue(self.app.exists(rel), rel)

    def test_a_file_that_is_not_a_language_file_stops_everything(self):
        self.app.write('lib/src/features/a/translations/keys.json', '{}')
        before = self.app.digest()
        code, out = self.app.accepting_loss()
        self.assertEqual(code, 2, out)
        self.assertIn('keys.json', out)
        self.assertEqual(self.app.digest(), before)

    def test_a_declaration_left_in_the_generated_pubspec_block_is_reported(self):
        self.app.write('pubspec.yaml', 'name: app\nflutter:\n  assets:\n    - assets/images/logo.png\n'
                                       '    # >>> features assets: generated >>>\n    - lib/src/features/z/translations/ar.json\n'
                                       '    # <<< features assets <<<\n')
        code, out = self.app.accepting_loss()
        self.assertEqual(code, 1, out)
        self.assertIn('left behind: pubspec.yaml', out)

    # the Arabic the run drops is written down first

    def test_accepting_the_loss_needs_a_file_to_keep_the_texts_in(self):
        before = self.app.digest()
        code, out = self.app.run('--apply', '--accept-loss')
        self.assertEqual(code, 1, out)
        self.assertIn('--lost-json', out)
        self.assertEqual(self.app.digest(), before)
        self.assertFalse(os.path.exists(self.app.lost))

    def test_without_a_server_comparison_every_text_of_every_file_is_kept_first(self):
        code, out = self.app.accepting_loss()
        self.assertEqual(code, 0, out)
        self.assertIn('written: %s (2 text(s)' % self.app.lost, out)
        self.assertEqual(sorted((x['folder'], x['key'], x['ar']) for x in load(self.app.lost)),
                         [('features/a', 'Hello', 'مرحبا'), ('features/b', 'Bye', 'مع السلامة')])
        self.assertIn('مع السلامة', load_text(self.app.lost), 'the Arabic is written as Arabic, not as \\u escapes')
        self.assertFalse(self.app.exists('lib/src/features/a/translations'), 'and then the files went')

    def test_texts_that_cannot_be_kept_stop_everything_before_a_file_goes(self):
        before = self.app.digest()
        for nowhere in (os.path.join(self.tmp.name, 'no-such-folder', 'kept.json'), self.tmp.name):    # no folder; a folder
            code, out = self.app.run('--apply', '--accept-loss', '--lost-json', nowhere)
            self.assertEqual(code, 1, out)
            self.assertIn('could not be kept', out)
            self.assertEqual(self.app.digest(), before)
        self.assertTrue(self.app.exists('lib/src/features/b/translations/ar.json'))

    def test_a_file_that_exists_is_never_overwritten(self):
        for earlier in ('["an earlier run"]', 'not json at all'):
            with open(self.app.lost, 'w', encoding='utf-8') as f:
                f.write(earlier)
            before = self.app.digest()
            code, out = self.app.accepting_loss()
            self.assertEqual(code, 1, out)
            self.assertEqual(load_text(self.app.lost), earlier)
            self.assertEqual(self.app.digest(), before)

    def test_a_language_file_cannot_be_named_as_the_place_to_keep_the_texts(self):
        ar = 'lib/src/features/b/translations/ar.json'
        before = self.app.digest()
        code, out = self.app.run('--apply', '--accept-loss', '--lost-json', self.app.path(ar))
        self.assertEqual(code, 1, out)
        self.assertEqual(self.app.read(ar), '{"Bye": "مع السلامة"}')
        self.assertEqual(self.app.digest(), before)

    def test_the_dry_run_and_the_run_that_follows_it_share_the_file(self):
        code, out = self.app.run('--lost-json', self.app.lost)
        self.assertEqual(code, 0, out)
        self.assertIn('dry run', out)
        self.assertEqual(len(load(self.app.lost)), 2)
        code, out = self.app.accepting_loss()
        self.assertEqual(code, 0, out)

    def test_the_run_that_finds_nothing_left_does_not_touch_the_file(self):
        self.app.accepting_loss()
        kept = load_text(self.app.lost)
        code, out = self.app.accepting_loss()
        self.assertIn('nothing to do', out)
        self.assertEqual(load_text(self.app.lost), kept)
        self.assertNotEqual(kept, '[]')

    def test_a_language_file_that_is_not_an_object_of_texts_stops_everything(self):
        for broken in ('[1, 2]', '{oops'):
            self.app.write('lib/src/features/a/translations/en.json', broken)
            before = self.app.digest()
            code, out = self.app.accepting_loss()
            self.assertEqual(code, 2, out)
            self.assertIn('features/a/translations/en.json', out)
            self.assertEqual(self.app.digest(), before)
            self.assertFalse(os.path.exists(self.app.lost))


class Links(unittest.TestCase):
    """A link or junction inside the checkout that leads outside it: the tool does not go there and never touches what is behind it
    (a junction is entered by os.walk and by Path.rglob, a symlink to a folder is not)."""

    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.app = Checkout(self.tmp.name)
        self.outside = os.path.join(self.tmp.name, 'outside')

    def outside_write(self, rel, text):
        path = os.path.join(self.outside, *rel.split('/'))
        os.makedirs(os.path.dirname(path), exist_ok=True)
        with open(path, 'wb') as f:
            f.write(text.encode('utf-8'))
        return path

    def outside_read(self, path):
        with open(path, 'rb') as f:
            return f.read().decode('utf-8')

    def link(self, rel, target):
        """[rel] of the checkout becomes a link to [target], which exists; skips the test where the machine allows no link."""
        path = self.app.path(rel)
        os.makedirs(os.path.dirname(path), exist_ok=True)
        if not link_dir(path, target):
            self.skipTest('this machine does not allow a directory link')
        # the link only, never what is behind it
        self.addCleanup(unlink_dir, path)
        return path

    def test_an_assets_yaml_behind_a_linked_folder_is_left_alone(self):
        declared = 'assets:\n  - lib/src/features/j/translations/ar.json\n'
        yaml = self.outside_write('j/assets.yaml', declared)
        self.link('lib/src/features/j', os.path.join(self.outside, 'j'))
        code, out = self.app.accepting_loss()
        self.assertEqual(code, 0, out)
        self.assertIn('assets.yaml: 2 declare them', out)      # a and b, not the one behind the link
        self.assertEqual(self.outside_read(yaml), declared)

    def test_lib_src_that_is_a_link_stops_everything_before_anything_goes(self):
        declared = 'assets:\n  - lib/src/features/q/translations/ar.json\n'
        yaml = self.outside_write('src/features/q/assets.yaml', declared)
        self.outside_write('src/features/q/translations/ar.json', '{"Q": "ق"}')
        shutil.rmtree(self.app.path('lib/src'))
        self.link('lib/src', os.path.join(self.outside, 'src'))
        code, out = self.app.accepting_loss()
        self.assertEqual(code, 2, out)
        self.assertIn('lib/src/features/q/assets.yaml', out)
        self.assertEqual(self.outside_read(yaml), declared)
        self.assertTrue(os.path.exists(os.path.join(self.outside, 'src', 'features', 'q', 'translations', 'ar.json')))

    def test_the_guard_test_is_not_written_through_a_link(self):
        os.makedirs(os.path.join(self.outside, 'test'))
        self.link('test', os.path.join(self.outside, 'test'))
        code, out = self.app.accepting_loss()
        self.assertEqual(code, 2, out)
        self.assertIn('no_app_translation_files_test.dart would be written outside', out)
        self.assertEqual(os.listdir(os.path.join(self.outside, 'test')), [])
        self.assertTrue(self.app.exists('lib/src/features/a/translations/ar.json'), 'nothing was removed')

    def test_a_translations_folder_that_is_a_link_is_not_entered(self):
        out_json = self.outside_write('tr/ar.json', '{"Out": "خارج"}')
        self.link('lib/src/features/x/translations', os.path.join(self.outside, 'tr'))
        code, out = self.app.accepting_loss()
        self.assertEqual(code, 0, out)
        self.assertIn('translation files: 2', out)           # a and b, not the one behind the link
        self.assertEqual(self.outside_read(out_json), '{"Out": "خارج"}')

    def test_a_feature_folder_that_is_a_link_is_not_entered(self):
        out_json = self.outside_write('y/translations/ar.json', '{"Out": "خارج"}')
        self.link('lib/src/features/y', os.path.join(self.outside, 'y'))
        code, out = self.app.accepting_loss()
        self.assertEqual(code, 0, out)
        self.assertIn('translation files: 2', out)
        self.assertEqual(self.outside_read(out_json), '{"Out": "خارج"}')

    def test_lib_that_is_a_link_stops_everything_before_anything_goes(self):
        out_json = self.outside_write('lib/src/features/q/translations/ar.json', '{"Q": "ق"}')
        shutil.rmtree(self.app.path('lib'))
        self.link('lib', os.path.join(self.outside, 'lib'))
        code, out = self.app.accepting_loss()
        self.assertEqual(code, 2, out)
        self.assertIn('lib/src/features/q/translations/ar.json', out)
        self.assertEqual(self.outside_read(out_json), '{"Q": "ق"}')


class Steps(unittest.TestCase):
    """The tool finds the files, checks them, then removes. Each step is run here with the one before it handing over what it never
    should: a file that is a link (a symlink needs a privilege Windows withholds, so the answer of is_link is replaced), and a
    folder that became a junction after the scan (the race the check right before the first removal is for)."""

    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.app = Checkout(self.tmp.name)
        self.root = Path(self.app.root).resolve()
        self.outside = os.path.join(self.tmp.name, 'outside')

    def says_link(self, path):
        """An is_link that also says yes for [path]."""
        real, wanted = rm.is_link, os.path.normcase(str(path))
        return mock.patch.object(rm, 'is_link', lambda p: os.path.normcase(str(p)) == wanted or real(p))

    def junction_to_outside(self, rel, files):
        """lib/... becomes a junction to a folder outside that holds [files] (name -> text); skips where the machine allows none."""
        target = os.path.join(self.outside, *rel.split('/'))
        for name, text in files.items():
            os.makedirs(os.path.dirname(os.path.join(target, name)), exist_ok=True)
            with open(os.path.join(target, name), 'wb') as f:
                f.write(text.encode('utf-8'))
        link = self.root / rel
        os.makedirs(link.parent, exist_ok=True)
        if not link_dir(str(link), target):
            self.skipTest('this machine does not allow a directory link')
        self.addCleanup(unlink_dir, link)
        return target

    def test_a_language_file_that_is_a_link_is_odd_not_a_file_to_delete(self):
        link = self.root / 'lib/src/features/a/translations/ar.json'
        with self.says_link(link):
            files, odd = rm.find_translation_files(self.root)
        self.assertEqual([p.parent.parent.name for p in files], ['b'])
        self.assertEqual([p.parent.parent.name for p in odd], ['a'])

    def test_an_assets_yaml_that_is_a_link_is_odd_not_a_file_to_edit(self):
        link = self.root / 'lib/src/features/b/assets.yaml'
        with self.says_link(link):
            files, odd = rm.find_assets_yaml(self.root)
        self.assertEqual([p.parent.name for p in files], ['a'])
        self.assertEqual([p.parent.name for p in odd], ['b'])

    def test_a_pubspec_that_is_a_link_stops_everything(self):
        before = self.app.digest()
        with self.says_link(self.root / 'pubspec.yaml'):
            code, out = run_main('--root', str(self.root), '--apply', '--accept-loss', '--lost-json', self.app.lost)
        self.assertEqual(code, 2, out)
        self.assertIn('pubspec.yaml', out)
        self.assertEqual(self.app.digest(), before)

    def test_a_folder_that_became_a_link_after_the_scan_is_caught_before_the_first_removal(self):
        target = self.junction_to_outside('lib/src/features/j/translations', {'ar.json': '{"Out": "خارج"}'})
        handed = [self.root / 'lib/src/features/a/translations/ar.json', self.root / 'lib/src/features/j/translations/ar.json',
                  self.root / 'lib/src/features/b/translations/ar.json']
        with mock.patch.object(rm, 'find_translation_files', return_value=(handed, [])):
            code, out = run_main('--root', str(self.root), '--apply', '--accept-loss', '--lost-json', self.app.lost)
        self.assertEqual(code, 2, out)
        self.assertIn('is not a plain file inside this checkout', out)
        self.assertTrue(os.path.exists(os.path.join(target, 'ar.json')))
        self.assertTrue(self.app.exists('lib/src/features/a/translations/ar.json'), 'the files before it were not removed either')
        self.assertTrue(self.app.exists('lib/src/features/b/translations/ar.json'), 'nor the ones after it')

    def test_an_assets_yaml_behind_a_link_that_appeared_after_the_scan_is_caught_too(self):
        declared = 'assets:\n  - lib/src/features/j/translations/ar.json\n'
        target = self.junction_to_outside('lib/src/features/j', {'assets.yaml': declared})
        handed = [self.root / 'lib/src/features/a/assets.yaml', self.root / 'lib/src/features/j/assets.yaml']
        with mock.patch.object(rm, 'find_assets_yaml', return_value=(handed, [])):
            code, out = run_main('--root', str(self.root), '--apply', '--accept-loss', '--lost-json', self.app.lost)
        self.assertEqual(code, 2, out)
        with open(os.path.join(target, 'assets.yaml'), 'rb') as f:
            self.assertEqual(f.read().decode('utf-8'), declared)
        self.assertTrue(self.app.exists('lib/src/features/a/translations/ar.json'))


class Generator(unittest.TestCase):
    """After the declarations went, the tool runs the checkout's generator (tools/apply_features.py) and then its --check: both must pass."""

    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.app = Checkout(self.tmp.name)

    def stub(self, plain, check):
        """A generator that exits with [plain] when run as it is and with [check] for --check."""
        self.app.write('tools/apply_features.py', 'import sys\nprint("stub ran", sys.argv[1:])\nsys.exit(%d if "--check" in sys.argv else %d)\n' % (check, plain))

    def test_both_runs_passing_is_done(self):
        self.stub(0, 0)
        code, out = self.app.accepting_loss(generate=True)
        self.assertEqual(code, 0, out)
        self.assertIn('generator: stub ran []', out)
        self.assertIn('done: 2 file(s) removed', out)

    def test_a_generator_that_fails_is_reported_and_the_run_is_not_done(self):
        self.stub(1, 0)
        code, out = self.app.accepting_loss(generate=True)
        self.assertEqual(code, 1, out)
        self.assertIn('generator failed', out)
        self.assertNotIn('done:', out)

    def test_a_check_that_still_sees_something_stale_is_not_done(self):
        self.stub(0, 1)
        code, out = self.app.accepting_loss(generate=True)
        self.assertEqual(code, 1, out)
        self.assertIn('generator --check still sees something stale', out)
        self.assertNotIn('done:', out)


class GuardTest(unittest.TestCase):
    """The Dart test the tool adds is what stops a translation file coming back; it cannot be run here (it needs flutter), so what it
    looks for is pinned: the two places a file can come back through."""

    def test_the_guard_looks_for_a_language_file_under_lib_and_assets_and_for_a_declaration_of_one(self):
        with tempfile.TemporaryDirectory() as tmp:
            app = Checkout(tmp)
            code, out = app.accepting_loss()
            self.assertEqual(code, 0, out)
            guard = app.read('test/architecture/no_app_translation_files_test.dart')
        for fragment in ("for (final top in const ['lib', 'assets'])",
                         "_posix(f.path).contains('/translations/') && f.path.endsWith('.json')",
                         "File('pubspec.yaml')", "_posix(f.path).endsWith('/assets.yaml')",
                         "RegExp(r'(^|[ /])translations/').hasMatch(line)", "expect(found, isEmpty", "expect(declared, isEmpty)"):
            self.assertIn(fragment, guard)


class CleanTree(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.app = Checkout(self.tmp.name)
        self.app.git('init', '-q')
        self.app.git('add', '-A')
        self.app.git('commit', '-q', '-m', 'start')

    def test_a_tree_with_uncommitted_changes_is_refused_and_nothing_is_touched(self):
        self.app.write('pubspec.yaml', 'name: other\n')
        before = self.app.digest()
        code, out = self.app.accepting_loss(allow_dirty=False)
        self.assertEqual(code, 2, out)
        self.assertIn('uncommitted', out)
        self.assertEqual(self.app.digest(), before)

    def test_a_committed_tree_goes_through(self):
        code, out = self.app.accepting_loss(allow_dirty=False)
        self.assertEqual(code, 0, out)
        self.assertFalse(self.app.exists('lib/src/features/a/translations'))

    def refused(self, env=None):
        """--apply on this checkout without --allow-dirty is refused with exit 2 and nothing is touched; returns what it printed."""
        before = self.app.digest()
        code, out = self.app.accepting_loss(allow_dirty=False, env=env)
        self.assertEqual(code, 2, out)
        self.assertEqual(self.app.digest(), before, 'nothing may be touched')
        return out

    def commit(self, message):
        self.app.git('add', '-A')
        self.app.git('commit', '-q', '-m', message)

    # git that cannot answer is not a clean tree

    def test_git_that_cannot_answer_is_a_refusal_not_a_clean_tree(self):
        out = self.refused(env={'GIT_DIR': os.path.join(self.tmp.name, 'no-such-git-dir')})
        self.assertIn('git cannot say whether the tree is clean', out)

    def test_a_folder_that_is_not_a_git_checkout_is_refused(self):
        plain = Checkout(os.path.join(self.tmp.name, 'plain'))
        alone = {'GIT_CEILING_DIRECTORIES': self.tmp.name}       # no repository above it can be found either
        probe = subprocess.run(['git', '-C', plain.root, 'rev-parse'], capture_output=True, env={**os.environ, **alone}, timeout=60)
        if probe.returncode == 0:
            self.skipTest('the temp folder is inside a git repository')
        before = plain.digest()
        code, out = plain.accepting_loss(allow_dirty=False, env=alone)
        self.assertEqual(code, 2, out)
        self.assertIn('git cannot say whether the tree is clean', out)
        self.assertEqual(plain.digest(), before)

    def test_git_missing_from_the_path_is_a_refusal(self):
        nowhere = os.path.join(self.tmp.name, 'empty-path')
        os.makedirs(nowhere)
        out = self.refused(env={'PATH': nowhere})
        self.assertIn('git could not be run', out)

    def test_allow_dirty_skips_every_git_question(self):
        code, out = self.app.accepting_loss(allow_dirty=True,
                                       env={'GIT_DIR': os.path.join(self.tmp.name, 'no-such-git-dir')})
        self.assertEqual(code, 0, out)
        self.assertFalse(self.app.exists('lib/src/features/a/translations'))

    # a file that is in no commit cannot be got back

    def test_an_untracked_language_file_is_refused(self):
        self.app.write('lib/src/features/c/translations/ar.json', '{"C": "ج"}')
        out = self.refused()
        self.assertIn('?? lib/src/features/c/translations/ar.json', out)
        self.assertIn('could not be undone', out)

    def test_an_ignored_language_file_is_refused(self):
        self.app.write('.gitignore', 'lib/src/features/c/translations/ar.json\n')
        self.commit('ignore it')
        self.app.write('lib/src/features/c/translations/ar.json', '{"C": "ج"}')
        out = self.refused()
        self.assertIn('!! lib/src/features/c/translations/ar.json', out)

    def test_an_untracked_assets_yaml_that_declares_a_translation_file_is_refused(self):
        self.app.write('lib/src/features/c/assets.yaml', ONLY_TRANSLATION.replace('/a/', '/c/'))
        out = self.refused()
        self.assertIn('?? lib/src/features/c/assets.yaml', out)

    def test_an_untracked_pubspec_that_declares_one_is_refused(self):
        self.app.git('rm', '--cached', '-q', 'pubspec.yaml')
        self.app.git('commit', '-q', '-m', 'no pubspec')
        self.app.write('pubspec.yaml', 'name: app\nflutter:\n  assets:\n    - assets/images/logo.png\n    - assets/translations/\n')
        out = self.refused()
        self.assertIn('?? pubspec.yaml', out)

    def test_git_that_fails_when_asked_about_the_files_is_a_refusal_too(self):
        # the question about the whole tree can be answered and this one not (a path git cannot place)
        root = Path(self.app.root)
        with mock.patch.object(rm, 'git_status', return_value=(None, 'boom')):
            why = rm.git_uncommitted(root, [root / 'lib/src/features/a/translations/ar.json'])
        self.assertIn('git cannot say whether these files are committed (boom)', why)

    def test_more_files_than_one_question_to_git_holds_are_all_asked_about(self):
        self.app.write('lib/src/features/c/translations/ar.json', '{"C": "ج"}')
        root = Path(self.app.root)
        asked = [root / 'lib/src/features/a/translations/ar.json', root / 'lib/src/features/b/translations/ar.json',
                 root / 'lib/src/features/c/translations/ar.json']
        with mock.patch.object(rm, 'GIT_PATHS_AT_A_TIME', 1):
            why = rm.git_uncommitted(root, asked)
        self.assertIn('?? lib/src/features/c/translations/ar.json', why)
        self.assertEqual(rm.git_uncommitted(root, asked[:2]), '')

    def test_a_language_file_that_is_modified_is_refused(self):
        self.app.write('lib/src/features/a/translations/ar.json', '{"Hello": "غيّرت"}')
        self.assertIn('uncommitted', self.refused())

    def test_a_language_file_that_is_added_but_not_committed_is_refused(self):
        self.app.write('lib/src/features/c/translations/ar.json', '{"C": "ج"}')
        self.app.git('add', 'lib/src/features/c/translations/ar.json')
        self.assertIn('uncommitted', self.refused())

    def test_a_file_the_run_would_not_touch_is_no_reason_to_refuse(self):
        self.app.write('NOTES.txt', 'nobody committed me\n')
        self.app.git('rm', '--cached', '-q', 'pubspec.yaml')     # the pubspec declares no translation file: the run leaves it alone
        self.app.git('commit', '-q', '-m', 'no pubspec')
        code, out = self.app.accepting_loss(allow_dirty=False)
        self.assertEqual(code, 0, out)
        self.assertFalse(self.app.exists('lib/src/features/a/translations'))


class AgainstTheServer(unittest.TestCase):
    """The comparison reads the server's own files, as tools/i18n_coverage.py does."""

    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.app = Checkout(self.tmp.name)
        for name in ('i18n_coverage.py', 'ui_kit_guard.py', 'export_i18n_keys.py', 'i18n_key_reads.py'):
            os.makedirs(self.app.path('tools'), exist_ok=True)
            shutil.copy(os.path.join(HERE, name), self.app.path('tools/' + name))
        self.server = os.path.join(self.tmp.name, 'server')
        os.makedirs(os.path.join(self.server, 'database', 'i18n', 'app'))
        with open(os.path.join(self.server, 'database', 'i18n', 'app', 'ar.json'), 'w', encoding='utf-8') as f:
            json.dump({'Hello': 'مرحبا (الخادم)'}, f, ensure_ascii=False)
        self.out = os.path.join(self.tmp.name, 'lost.json')

    def test_a_key_with_Arabic_only_in_the_app_file_is_listed_and_blocks_apply(self):
        before = self.app.digest()
        code, out = self.app.run('--server-repo', self.server, '--lost-json', self.out)
        self.assertEqual(code, 0, out)
        self.assertIn('(the server has none): 1 in 1 folder(s), 1 referenced by code', out)
        with open(self.out, encoding='utf-8') as f:
            lost = json.load(f)
        self.assertEqual(lost, [{'folder': 'features/b', 'key': 'Bye', 'ar': 'مع السلامة', 'referenced': True}])
        # a key the server has (even with another wording) is not lost
        self.assertNotIn('Hello', [x['key'] for x in lost])
        self.assertEqual(self.app.digest().count('\n'), before.count('\n'))
        code, out = self.app.run('--server-repo', self.server, '--apply')
        self.assertEqual(code, 1, out)
        self.assertIn('would lose their only Arabic', out)
        self.assertTrue(self.app.exists('lib/src/features/b/translations/ar.json'))

    def test_accepting_the_loss_goes_on_and_keeps_the_text_that_goes(self):
        code, out = self.app.accepting_loss('--server-repo', self.server)
        self.assertEqual(code, 0, out)
        self.assertFalse(self.app.exists('lib/src/features/b/translations'))
        # only the key whose Arabic the server lacks; `Hello` is on the server
        self.assertEqual(load(self.app.lost), [{'folder': 'features/b', 'key': 'Bye', 'ar': 'مع السلامة', 'referenced': True}])
        self.assertIn('written: %s (1 text(s)' % self.app.lost, out)

    def test_accepting_the_loss_needs_the_file_with_the_server_comparison_too(self):
        before = self.app.digest()
        code, out = self.app.run('--server-repo', self.server, '--apply', '--accept-loss')
        self.assertEqual(code, 1, out)
        self.assertIn('--lost-json', out)
        self.assertEqual(self.app.digest(), before)
        self.assertTrue(self.app.exists('lib/src/features/b/translations/ar.json'))

    def test_the_text_is_kept_before_the_file_that_holds_it_goes(self):
        before = self.app.digest()
        code, out = self.app.run('--server-repo', self.server, '--apply', '--accept-loss',
                                 '--lost-json', os.path.join(self.tmp.name, 'no-such-folder', 'kept.json'))
        self.assertEqual(code, 1, out)
        self.assertEqual(self.app.digest(), before)       # the one file that holds `Bye` is still there
        self.assertEqual(self.app.read('lib/src/features/b/translations/ar.json'), '{"Bye": "مع السلامة"}')

    def test_a_text_of_another_language_is_kept_under_its_code(self):
        self.app.write('lib/src/features/b/translations/en.json', '{"Bye": "Goodbye"}')
        code, out = self.app.accepting_loss('--server-repo', self.server)
        self.assertEqual(code, 0, out)
        self.assertIn('not compared: 1 file(s) of a language other than ar', out)
        self.assertEqual(sorted(load(self.app.lost), key=lambda x: sorted(x)),
                         sorted([{'folder': 'features/b', 'key': 'Bye', 'ar': 'مع السلامة', 'referenced': True},
                                 {'folder': 'features/b', 'key': 'Bye', 'en': 'Goodbye'}], key=lambda x: sorted(x)))
        self.assertFalse(self.app.exists('lib/src/features/b/translations'))

    def test_when_the_server_has_everything_the_file_holds_nothing(self):
        with open(os.path.join(self.server, 'database', 'i18n', 'app', 'ar.json'), 'w', encoding='utf-8') as f:
            json.dump({'Hello': 'مرحبا', 'Bye': 'إلى اللقاء'}, f, ensure_ascii=False)
        code, out = self.app.accepting_loss('--server-repo', self.server)
        self.assertEqual(code, 0, out)
        self.assertEqual(load(self.app.lost), [])

    def test_when_the_server_has_everything_apply_needs_no_flag(self):
        with open(os.path.join(self.server, 'database', 'i18n', 'app', 'ar.json'), 'w', encoding='utf-8') as f:
            json.dump({'Hello': 'مرحبا', 'Bye': 'إلى اللقاء'}, f, ensure_ascii=False)
        code, out = self.app.run('--server-repo', self.server, '--apply')
        self.assertEqual(code, 0, out)
        self.assertIn('done: 2 file(s) removed', out)


if __name__ == '__main__':
    unittest.main()
