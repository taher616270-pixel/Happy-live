"""Tests for tools/apply_features.py: python3 -m unittest tools/test_apply_features.py"""
import contextlib
import io
import os
import re
import sys
import tempfile
import unittest
from unittest import mock

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import apply_features as af  # noqa: E402


def native_file(directory, text):
    path = os.path.join(directory, 'native.yaml')
    with open(path, 'w', encoding='utf-8', newline='') as f:
        f.write(text)
    return path


class NativeParsing(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)

    def sub(self, name):
        d = os.path.join(self.tmp.name, name)
        os.makedirs(d)
        return d

    def test_reads_every_section(self):
        d = self.sub('a')
        path = native_file(d, (
            'android_permissions:\n'
            '  - android.permission.RECORD_AUDIO\n'
            '  - android.permission.READ_EXTERNAL_STORAGE max_sdk=32\n'
            'android_features:\n'
            '  - android.hardware.camera\n'
            'android_proguard: |\n'
            '  -keep class a.** { *; }\n'
            'ios_plist:\n'
            '  NSCameraUsageDescription: "camera & more"\n'))
        n = af.parse_native(path)
        self.assertEqual(n['permissions'], [('android.permission.RECORD_AUDIO', None),
                                            ('android.permission.READ_EXTERNAL_STORAGE', '32')])
        self.assertEqual(n['features'], ['android.hardware.camera'])
        self.assertEqual(n['proguard'], ['-keep class a.** { *; }'])
        self.assertEqual(n['plist'], {'NSCameraUsageDescription': 'camera & more'})

    def test_gradle_dependencies_are_read_and_written_once(self):
        a, b = self.sub('g1'), self.sub('g2')
        text = "android_dependencies: |\n  implementation 'x:y:1'\n"
        pa, pb = native_file(a, text), native_file(b, text + "  implementation 'z:w:2'\n")
        self.assertEqual(af.parse_native(pa)['gradle'], ["implementation 'x:y:1'"])
        blocks = af.merge_gradle([('feature_k', pa), ('folder_h', pb)])
        self.assertEqual(blocks, [('feature_k', ["implementation 'x:y:1'"]),
                                  ('folder_h', ["implementation 'z:w:2'"])])
        self.assertEqual(af.gradle_body(blocks), [
            '    // from feature_k',
            "    implementation 'x:y:1'",
            '',
            '    // from folder_h',
            "    implementation 'z:w:2'",
        ])

    def test_a_typo_is_an_error_not_a_dropped_permission(self):
        d = self.sub('b')
        path = native_file(d, 'android_permisions:\n  - android.permission.CAMERA\n')
        with self.assertRaises(SystemExit):
            af.parse_native(path)

    def test_two_features_may_declare_the_same_permission(self):
        a, b = self.sub('c'), self.sub('d')
        text = 'android_permissions:\n  - android.permission.RECORD_AUDIO\n'
        perms, _, _, _ = af.merge_native([('feature_l', native_file(a, text)), ('folder_g', native_file(b, text))])
        self.assertEqual(list(perms), ['android.permission.RECORD_AUDIO'])

    def test_the_same_permission_with_different_caps_is_refused(self):
        a, b = self.sub('e'), self.sub('f')
        pa = native_file(a, 'android_permissions:\n  - android.permission.READ_EXTERNAL_STORAGE max_sdk=32\n')
        pb = native_file(b, 'android_permissions:\n  - android.permission.READ_EXTERNAL_STORAGE\n')
        with self.assertRaises(SystemExit):
            af.merge_native([('feature_i', pa), ('feature_l', pb)])

    def test_two_features_wording_one_usage_string_differently_is_refused(self):
        a, b = self.sub('g'), self.sub('h')
        pa = native_file(a, 'ios_plist:\n  NSCameraUsageDescription: "one"\n')
        pb = native_file(b, 'ios_plist:\n  NSCameraUsageDescription: "two"\n')
        with self.assertRaises(SystemExit):
            af.merge_native([('feature_l', pa), ('folder_h', pb)])

    def test_manifest_lines(self):
        body = af.manifest_body({'android.permission.READ_EXTERNAL_STORAGE': ('32', 'feature_i'),
                                 'android.permission.CAMERA': (None, 'feature_l')},
                                ['android.hardware.camera'])
        self.assertEqual(body, [
            '    <uses-permission android:name="android.permission.CAMERA"/>',
            '    <uses-permission android:name="android.permission.READ_EXTERNAL_STORAGE" android:maxSdkVersion="32"/>',
            '    <uses-feature android:name="android.hardware.camera" />',
        ])

    def test_an_opengl_requirement_is_a_feature_line(self):
        d = self.sub('gl')
        n = af.parse_native(native_file(d, 'android_features:\n  - glEsVersion=0x00020000\n  - android.hardware.camera\n'))
        self.assertEqual(n['features'], ['glEsVersion=0x00020000', 'android.hardware.camera'])
        self.assertEqual(af.manifest_body({}, n['features']), [
            '    <uses-feature android:name="android.hardware.camera" />',
            '    <uses-feature android:glEsVersion="0x00020000" android:required="true" />',
        ])
        with self.assertRaises(SystemExit):
            af.parse_native(native_file(self.sub('gl2'), 'android_features:\n  - glEsVersion=2\n'))

    def test_application_gradle_repository_blocks_and_ios_background_modes(self):
        a, b = self.sub('bm1'), self.sub('bm2')
        pa = native_file(a, 'android_application: |\n  <activity android:name="x.Y"/>\n'
                            'android_repositories: |\n  maven { url \'https://r/\' }\n'
                            'android_gradle: |\n  println "a"\n'
                            'ios_background_modes:\n  - fetch\n  - audio\n'
                            'ios_plist:\n  SomeFlag: true\n')
        pb = native_file(b, 'ios_background_modes:\n  - audio\n  - remote-notification\n')
        sources = [('feature_j', pa), ('base', pb)]
        self.assertEqual(af.merge_blocks(sources, 'application'), [('feature_j', ['<activity android:name="x.Y"/>'])])
        self.assertEqual(af.blocks_body(af.merge_blocks(sources, 'repositories'), '    ', '//'),
                         ['    // from feature_j', "    maven { url 'https://r/' }"])
        self.assertEqual(af.blocks_body(af.merge_blocks(sources, 'gradle_top'), '', '//'),
                         ['// from feature_j', 'println "a"'])
        _, _, plist, _ = af.merge_native(sources)
        self.assertEqual(af.plist_body(plist), [
            '\t\t<key>SomeFlag</key>', '\t\t<true/>',
            '\t\t<key>UIBackgroundModes</key>', '\t\t<array>',
            '\t\t\t<string>audio</string>', '\t\t\t<string>fetch</string>',
            '\t\t\t<string>remote-notification</string>', '\t\t</array>'])

    def test_an_activity_two_features_both_declare_is_written_once(self):
        act = ('android_application: |\n  <activity\n      android:name="com.yalantis.ucrop.UCropActivity"\n'
               '      android:screenOrientation="portrait"/>\n')
        pa = native_file(self.sub('d1'), act)
        pb = native_file(self.sub('d2'), act + '  <activity android:name="x.Other"/>\n')
        blocks = af.merge_blocks([('chats', pa), ('profile', pb)], 'application')
        body = '\n'.join('\n'.join(l) for _, l in blocks)
        self.assertEqual(body.count('UCropActivity'), 1)
        self.assertEqual(body.count('x.Other'), 1)
        self.assertEqual([label for label, _ in blocks], ['chats', 'profile'])

    def test_the_same_activity_with_other_attributes_stops_the_tool(self):
        pa = native_file(self.sub('c1'), 'android_application: |\n  <activity android:name="x.Y" android:exported="false"/>\n')
        pb = native_file(self.sub('c2'), 'android_application: |\n  <activity android:name="x.Y" android:exported="true"/>\n')
        with self.assertRaises(SystemExit) as ctx:
            af.merge_blocks([('chats', pa), ('profile', pb)], 'application')
        self.assertIn('x.Y', str(ctx.exception))
        self.assertIn('chats', str(ctx.exception))

    def test_attribute_order_and_layout_do_not_make_a_duplicate_a_conflict(self):
        pa = native_file(self.sub('o1'), 'android_application: |\n  <activity android:name="x.Y" android:exported="false"/>\n')
        pb = native_file(self.sub('o2'), 'android_application: |\n  <activity\n      android:exported="false"\n      android:name="x.Y"/>\n')
        blocks = af.merge_blocks([('a', pa), ('b', pb)], 'application')
        self.assertEqual([label for label, _ in blocks], ['a'])

    def test_a_nested_element_is_compared_with_its_children(self):
        one = 'android_application: |\n  <service android:name="x.S">\n    <intent-filter><action android:name="A"/></intent-filter>\n  </service>\n'
        pa = native_file(self.sub('n1'), one)
        pb = native_file(self.sub('n2'), one.replace('"A"', '"B"'))
        with self.assertRaises(SystemExit):
            af.merge_blocks([('a', pa), ('b', pb)], 'application')

    def test_a_feature_repository_reaches_the_generated_root_gradle(self):
        # the shape animated_media ships (its folder lives in its own repo, not in the base)
        path = native_file(self.sub('jitpack'), "android_repositories: |\n  maven { url 'https://jitpack.io' }\n")
        blocks = af.merge_blocks([('animated_media', path)], 'repositories')
        self.assertIn("maven { url 'https://jitpack.io' }",
                      ''.join(af.blocks_body(blocks, '    ', '//')))

    def test_two_regions_in_one_file_are_swapped_independently(self):
        text = ('<!-- >>> native: x >>> -->\nA\n<!-- <<< native <<< -->\n'
                '<!-- >>> native-application: x >>> -->\nB\n<!-- <<< native-application <<< -->')
        out = af.replace_region(text, ['N'], '<!--', '-->', '', 'native-application')
        self.assertIn('A\n', out)
        self.assertTrue(out.endswith('N\n<!-- <<< native-application <<< -->'))
        self.assertNotIn('B', out)

    def test_dev_dependencies_of_enabled_features_only(self):
        decls = {'feature_a': {'dev': [('drift_dev', ['drift_dev: ^2.0.0'])]},
                 'off': {'dev': [('zzz', ['zzz: ^1.0.0'])]}}
        feats = {'feature_a': {'enabled': True}, 'off': {'enabled': False}}
        self.assertEqual(af.merge_dev_dependencies(decls, feats), ['  drift_dev: ^2.0.0'])

    def test_unreferenced_local_plugins_are_pruned(self):
        work = tempfile.mkdtemp()
        for rel in ('packages/base_one', 'packages/feature_l/feature_l_native', 'packages/feature_i/meta'):
            os.makedirs(os.path.join(work, rel))
            open(os.path.join(work, rel, 'pubspec.yaml'), 'w').write('name: x\n')
        open(os.path.join(work, 'pubspec.yaml'), 'w').write('dependency_overrides:\n  a:\n    path: packages/base_one\n')
        self.assertEqual(af.prune_unreferenced_packages(work), ['packages/feature_i/meta', 'packages/feature_l/feature_l_native'])
        self.assertEqual(sorted(os.listdir(os.path.join(work, 'packages'))), ['base_one'])

    def test_region_swap_keeps_everything_outside(self):
        text = 'a\n    <!-- >>> native: old >>> -->\n    old\n    <!-- <<< native <<< -->\nb'
        out = af.replace_region(text, ['    new'], '<!--', '-->', '    ')
        self.assertTrue(out.startswith('a\n    <!-- >>> native: generated'))
        self.assertTrue(out.endswith('    new\n    <!-- <<< native <<< -->\nb'))
        self.assertNotIn('old', out.split('\n', 2)[2])

    def test_missing_markers_stop_the_script(self):
        with self.assertRaises(SystemExit):
            af.replace_region('no markers here', [], '#', '', '')


FEATURES_TEXT = (
    'base_components: [comp_a]\n'
    'base: [core]\n'
    'features:\n'
    '  alpha: {enabled: true, paths: [features/alpha], components: []}\n'
    '  beta: {enabled: true, paths: [features/beta], components: [comp_a]}\n'
    'modules:\n'
    '  - {class: CoreModule, path: features/core/core_module.dart}\n'
    '  - {class: AlphaModule, path: features/alpha/alpha_module.dart, feature: alpha}\n'
    '  - {class: BetaModule, path: features/beta/beta_module.dart, feature: beta}\n'
    '  - {class: PagModule, path: components/comp_a/pag/pag_module.dart, component: comp_a}\n'
)


class Switching(unittest.TestCase):
    def test_a_feature_is_switched_by_editing_its_own_line(self):
        out = af.with_enabled(FEATURES_TEXT, 'alpha', False)
        self.assertIn('alpha: {enabled: false,', out)
        self.assertIn('beta: {enabled: true,', out)

    def test_an_unknown_feature_stops(self):
        with self.assertRaises(SystemExit):
            af.with_enabled(FEATURES_TEXT, 'gamma', False)

    def test_app_modules_lists_only_what_is_on(self):
        mods = af.parse_modules(FEATURES_TEXT)
        on = {'beta': {}}
        text = af.app_modules_text(mods, on, [{'id': 'comp_a'}])
        self.assertIn('  CoreModule(),', text)
        self.assertIn('  BetaModule(),', text)
        self.assertIn('  PagModule(),', text)
        self.assertNotIn('AlphaModule', text)
        text = af.app_modules_text(mods, on, [])
        self.assertNotIn('PagModule', text)

    def test_two_packages_with_the_same_module_are_refused_by_folder(self):
        mods = [{'class': 'WordFilterModule', 'path': 'components/word_filter/word_filter_module.dart', 'kind': 'component', 'target': 'word_filter'},
                {'class': 'WordFilterModule', 'path': 'features/word_filter/word_filter_module.dart', 'kind': 'feature', 'target': 'word_filter'}]
        with self.assertRaises(SystemExit) as refused:
            af.app_modules_text(mods, {'word_filter': {}}, [{'id': 'word_filter'}])
        for path in ('components/word_filter', 'features/word_filter'):
            self.assertIn('lib/src/' + path, str(refused.exception))
        self.assertEqual(af.app_modules_text(mods, {'word_filter': {}}, []).count('  WordFilterModule(),'), 1)


class Dependents(unittest.TestCase):
    def test_who_breaks_when_a_feature_goes(self):
        with tempfile.TemporaryDirectory() as tmp:
            def put(rel, body):
                full = os.path.join(tmp, rel)
                os.makedirs(os.path.dirname(full), exist_ok=True)
                with open(full, 'w', encoding='utf-8') as f:
                    f.write(body)
            put('features/alpha/a.dart', "class A {}\n")
            put('features/beta/b.dart', "import 'package:general/src/features/alpha/a.dart';\n")
            put('features/beta/c.dart', "import 'b.dart';\n")
            put('core/x.dart', "import '../features/alpha/a.dart';\n")
            put('features/alpha/inner.dart', "import 'a.dart';\n")
            old = af.SRC
            af.SRC = tmp
            try:
                features = {'alpha': {'paths': ['features/alpha']}, 'beta': {'paths': ['features/beta']}}
                out = af.dependents('alpha', features, ['core'])
            finally:
                af.SRC = old
            self.assertEqual(out, {'beta': ['features/beta/b.dart'], 'base': ['core/x.dart']})


class NestedFeatures(unittest.TestCase):
    def test_a_nested_feature_importing_its_own_file_is_no_leak_of_the_parent(self):
        with tempfile.TemporaryDirectory() as tmp:
            def put(rel, body):
                full = os.path.join(tmp, rel)
                os.makedirs(os.path.dirname(full), exist_ok=True)
                with open(full, 'w', encoding='utf-8') as f:
                    f.write(body)
            put('features/feature_l/r.dart', "class R {}\n")
            put('features/feature_l/feature_d/a.dart', "import 'b.dart';\n")
            put('features/feature_l/feature_d/b.dart', "class B {}\n")
            put('features/feature_l/feature_d/c.dart', "import '../r.dart';\n")
            features = {
                'feature_l': {'paths': ['features/feature_l']},
                'feature_d': {'paths': ['features/feature_l/feature_d']},
            }
            old = af.SRC
            af.SRC = tmp
            try:
                feature_l = af.dependents('feature_l', features, ['core'])
                feature_d = af.dependents('feature_d', features, ['core'])
            finally:
                af.SRC = old
            # a.dart -> b.dart stays inside feature_d: nothing lists feature_l for it
            self.assertEqual(feature_l, {'feature_d': ['features/feature_l/feature_d/c.dart']})
            # nothing outside feature_d imports feature_d
            self.assertEqual(feature_d, {})


class Addons(unittest.TestCase):
    TEXT = (
        'base_components: []\n'
        'base: [core]\n'
        'features:\n'
        '  feature_l: {enabled: true, paths: [features/feature_l], components: []}\n'
        '  feature_b: {enabled: true, paths: [features/feature_b], components: [], of: feature_l}\n'
        '  feature_k: {enabled: true, paths: [features/feature_k], components: []}\n'
    )

    def test_of_is_parsed(self):
        _, features = af.parse_features(self.TEXT)
        self.assertEqual(features['feature_b']['of'], 'feature_l')
        self.assertIsNone(features['feature_l']['of'])

    def test_an_addon_importing_its_parent_is_not_a_leak_but_the_parent_importing_it_is(self):
        with tempfile.TemporaryDirectory() as tmp:
            def put(rel, body):
                full = os.path.join(tmp, rel)
                os.makedirs(os.path.dirname(full), exist_ok=True)
                with open(full, 'w', encoding='utf-8') as f:
                    f.write(body)
            put('features/feature_l/r.dart', "import '../feature_b/g.dart';\n")
            put('features/feature_b/g.dart', "import '../feature_l/r.dart';\n")
            put('features/feature_k/x.dart', "import '../feature_b/g.dart';\n")
            put('app_modules.dart', "import 'features/feature_l/r.dart';\nimport 'features/feature_b/g.dart';\n")
            _, features = af.parse_features(self.TEXT)
            old = af.SRC
            af.SRC = tmp
            try:
                feature_l = af.dependents('feature_l', features, ['core'])
                feature_b = af.dependents('feature_b', features, ['core'])
            finally:
                af.SRC = old
            # removing feature_l takes feature_b with it, so only feature_k (which imports feature_b) is left standing
            self.assertEqual(feature_l, {'feature_k': ['features/feature_k/x.dart']})
            # removing feature_b alone leaves feature_l (its parent) and feature_k importing it
            self.assertEqual(feature_b, {'feature_l': ['features/feature_l/r.dart'], 'feature_k': ['features/feature_k/x.dart']})


class RemovePath(unittest.TestCase):
    def test_a_folder_a_file_and_a_path_outside_src_all_go(self):
        with tempfile.TemporaryDirectory() as tmp:
            src = os.path.join(tmp, 'lib', 'src')
            for rel in ('features/x/a.dart', 'features/x/sub/b.dart', 'features/y/keep.dart',
                        '../outside/models/keep.dart', '../outside/src/c.dart', '../outside/barrel.dart'):
                full = os.path.normpath(os.path.join(src, rel))
                os.makedirs(os.path.dirname(full), exist_ok=True)
                open(full, 'w').close()
            for path in ('features/x', '../outside/src', '../outside/barrel.dart', 'features/not/there'):
                af.remove_path(os.path.join(src, path))
            left = sorted(os.path.relpath(os.path.join(d, f), tmp).replace(os.sep, '/')
                          for d, _, fs in os.walk(tmp) for f in fs)
            self.assertEqual(left, ['lib/outside/models/keep.dart', 'lib/src/features/y/keep.dart'])


class AnalyzerResult(unittest.TestCase):
    def test_a_finished_clean_run_has_no_errors(self):
        self.assertEqual(af.analyzer_errors(0, 'Analyzing lib...\nNo issues found!\n'), [])

    def test_errors_are_listed_by_file(self):
        out = '  error - src/a.dart:1:1 - x - y\n  error - src/b.dart:2:3 - z\n2 issues found.\n'
        self.assertEqual(af.analyzer_errors(3, out), ['src/a.dart', 'src/b.dart'])

    def test_a_missing_or_crashed_analyzer_is_not_a_clean_run(self):
        for code, out in [(1, ''), (0, ''), (127, 'No issues found!'), (0, 'Analyzing lib...')]:
            with self.assertRaises(SystemExit):
                af.analyzer_errors(code, out, 'dart: not found')


def put(root, rel, body=''):
    full = os.path.join(root, rel)
    os.makedirs(os.path.dirname(full), exist_ok=True)
    with open(full, 'w', encoding='utf-8') as f:
        f.write(body)
    return full


def fake_catalog():
    """The base lines of this copy plus two made-up features: what base_only() is given, whatever
    tree runs the tests (the base alone declares no feature)."""
    base = af.read(af.FEATURES)
    head = [l for l in base.splitlines() if l.startswith(('base_components:', 'base:'))]
    mods = ['  - {class: %s, path: %s}' % (c, p) for _, c, p in af.declared_modules(base)]
    return '\n'.join(head + [
        'features:',
        '  feature_a: {enabled: true, paths: [features/feature_a], components: []}',
        '  feature_b: {enabled: true, paths: [features/feature_b], components: [], of: feature_a}',
        'modules:'] + mods + [
        '  - {class: FeatureAModule, path: features/feature_a/feature_a_module.dart, feature: feature_a}',
        '  - {class: FeatureBModule, path: features/feature_b/feature_b_module.dart, feature: feature_b}',
    ]) + '\n'


BASE_ONLY_TEXT = (
    'base_components: []\n'
    'base: [core, features/feature_a/presentation/notification]\n'
    'features:\n'
    '  feature_a: {enabled: true, paths: [features/feature_a, features/folder_g], components: []}\n'
    '  feature_b: {enabled: true, paths: [features/feature_b], components: []}\n'
    '  nested: {enabled: true, paths: [features/feature_a/nested], components: []}\n'
    '  feature_k: {enabled: true, paths: [features/feature_k, ../pkg_viewer/src], components: []}\n'
)


class BaseOnly(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.work = self.tmp.name
        _, self.features = af.parse_features(BASE_ONLY_TEXT)
        self.base = af.parse_base_paths(BASE_ONLY_TEXT)

    def test_the_longest_path_owns_a_file_so_a_base_folder_inside_a_feature_stays(self):
        own = lambda rel: af.is_feature_file(rel, self.features, self.base)
        self.assertTrue(own('features/feature_a/feature_a.dart'))
        self.assertTrue(own('features/folder_g/m.dart'))
        self.assertFalse(own('features/feature_a/presentation/notification/n.dart'))
        self.assertTrue(own('../pkg_viewer/src/r.dart'))
        self.assertFalse(own('core/x.dart'))
        self.assertFalse(own('features/unlisted/x.dart'))
        # a path is a folder: feature_b2 is not inside feature_b
        self.assertFalse(own('features/feature_b2/x.dart'))
        # ...and the same for a base folder: notification2 is a feature_a folder
        self.assertTrue(own('features/feature_a/presentation/notification2/x.dart'))

    def test_prune_deletes_every_feature_file_and_nothing_of_the_base(self):
        for rel in ('lib/main.dart', 'lib/src/core/x.dart', 'lib/src/features/feature_b/g.dart',
                    'lib/src/features/feature_a/c.dart',
                    'lib/src/features/feature_a/presentation/notification/n.dart',
                    'lib/pkg_viewer/src/r.dart', 'lib/pkg_viewer/other.dart'):
            put(self.work, rel)
        removed = af.prune_to_base(self.work, self.features, self.base)
        self.assertEqual(removed, ['../pkg_viewer/src/r.dart', 'features/feature_a/c.dart',
                                   'features/feature_b/g.dart'])
        left = sorted(os.path.relpath(os.path.join(d, f), self.work).replace(os.sep, '/')
                      for d, _, fs in os.walk(self.work) for f in fs)
        self.assertEqual(left, ['lib/main.dart', 'lib/pkg_viewer/other.dart', 'lib/src/core/x.dart',
                                'lib/src/features/feature_a/presentation/notification/n.dart'])

    def test_folders_a_deleted_feature_left_empty_are_removed_and_the_rest_stay(self):
        for rel in ('lib/src/core/x.dart', 'lib/src/features/feature_b/deep/nest/g.dart'):
            put(self.work, rel)
        os.makedirs(os.path.join(self.work, 'lib', 'src', 'core', 'database'))
        os.makedirs(os.path.join(self.work, 'lib', 'src', 'features', 'feature_c', 'ui'))
        af.prune_to_base(self.work, self.features, self.base)
        self.assertGreater(af.remove_empty_dirs(self.work), 0)
        names = sorted(os.path.relpath(os.path.join(d, n), self.work).replace(os.sep, '/')
                       for d, ds, _ in os.walk(self.work) for n in ds)
        self.assertEqual(names, ['lib', 'lib/src', 'lib/src/core'])
        self.assertTrue(os.path.isdir(self.work))

    def test_a_test_importing_deleted_code_goes_and_so_does_one_importing_its_helper(self):
        put(self.work, 'lib/src/core/x.dart')
        put(self.work, 'test/keeps_test.dart', "import 'package:general/src/core/x.dart';\n")
        put(self.work, 'test/pure_test.dart', "import 'package:flutter_test/flutter_test.dart';\n")
        put(self.work, 'test/feature_b_test.dart', "import 'package:general/src/features/feature_b/g.dart';\n")
        put(self.work, 'test/helper/uses_feature_b.dart', "import '../../lib/src/features/feature_b/g.dart';\n")
        put(self.work, 'test/via_helper_test.dart', "import 'helper/uses_feature_b.dart';\n")
        dropped = af.drop_broken_tests(self.work)
        self.assertEqual(dropped, ['test/feature_b_test.dart', 'test/helper/uses_feature_b.dart',
                                   'test/via_helper_test.dart'])
        self.assertTrue(os.path.exists(os.path.join(self.work, 'test', 'keeps_test.dart')))
        self.assertTrue(os.path.exists(os.path.join(self.work, 'test', 'pure_test.dart')))

    def test_a_test_reading_a_deleted_file_by_path_goes_with_it(self):
        put(self.work, 'lib/src/core/index.dart')
        put(self.work, 'test/reads_base_test.dart', "File('lib/src/core/index.dart');\n")
        put(self.work, 'test/reads_feature_test.dart',
            "File('lib/src/features/feature_b/feature_b_module.dart');\nFile('lib/src/core/index.dart');\n")
        put(self.work, 'test/reads_nowhere_test.dart', "File('lib/src/no_such_file_anywhere.dart');\n")
        # the app the tests belong to: the feature file exists there, not in the copy
        with tempfile.TemporaryDirectory() as real:
            put(real, 'lib/src/features/feature_b/feature_b_module.dart')
            original_root, af.ROOT = af.ROOT, real
            try:
                dropped = af.drop_tests_reading_deleted(self.work)
            finally:
                af.ROOT = original_root
        self.assertEqual(dropped, ['test/reads_feature_test.dart'])
        self.assertTrue(os.path.exists(os.path.join(self.work, 'test', 'reads_base_test.dart')))
        self.assertTrue(os.path.exists(os.path.join(self.work, 'test', 'reads_nowhere_test.dart')))

    def test_test_events_count_passes_and_name_the_failures(self):
        events = [
            '{"type":"start"}',
            '{"type":"suite","suite":{"id":0,"path":"test/a_test.dart"}}',
            '{"type":"suite","suite":{"id":9,"path":"test/b_test.dart"}}',
            '{"type":"testStart","test":{"id":1,"name":"loading test/a_test.dart","suiteID":0}}',
            '{"type":"testDone","testID":1,"result":"success","hidden":true,"skipped":false}',
            '{"type":"testStart","test":{"id":2,"name":"a works","suiteID":0}}',
            '{"type":"testDone","testID":2,"result":"success","hidden":false,"skipped":false}',
            '{"type":"testStart","test":{"id":3,"name":"b breaks","suiteID":9}}',
            '{"type":"testDone","testID":3,"result":"failure","hidden":false,"skipped":false}',
            '{"type":"testStart","test":{"id":4,"name":"loading test/c_test.dart","suiteID":9}}',
            '{"type":"testDone","testID":4,"result":"error","hidden":true,"skipped":false}',
            '{"type":"testStart","test":{"id":5,"name":"skipped one","suiteID":0}}',
            '{"type":"testDone","testID":5,"result":"success","hidden":false,"skipped":true}',
            'Waiting for another flutter command',
            '{"type":"done","success":false}',
        ]
        passed, bad = af.parse_test_events('\n'.join(events))
        self.assertEqual(passed, 1)
        self.assertEqual(bad, ['b_test.dart :: b breaks', 'b_test.dart :: loading test/c_test.dart'])

    def test_a_test_run_that_never_finished_is_not_a_green_one(self):
        with self.assertRaises(SystemExit):
            af.parse_test_events('{"type":"start"}\n{"type":"testDone","testID":1,"result":"success"}')

    def test_error_lines_are_read_with_file_line_and_message(self):
        out = ("  error - lib\\src\\a.dart:3:8 - Target of URI doesn't exist: "
               "'package:general/src/features/feature_b/g.dart'. Try x. - uri_does_not_exist\n"
               "warning - lib\\src\\b.dart:1:1 - unused\n"
               "  error - lib\\src\\a.dart:9:1 - Undefined name 'G'. - undefined_identifier\n")
        errors = af.analyzer_error_list(out)
        self.assertEqual([(f, l) for f, l, _ in errors], [('lib/src/a.dart', 3), ('lib/src/a.dart', 9)])
        self.assertEqual(af.leaked_feature(errors[0][2], self.features, self.base), 'feature_b')
        self.assertIsNone(af.leaked_feature(errors[1][2], self.features, self.base))
        # the longest path names the feature: nested sits inside feature_a
        self.assertEqual(af.leaked_feature("URI doesn't exist: 'package:general/src/features/feature_a/nested/n.dart'",
                                           self.features, self.base), 'nested')

    def test_url_types_are_read_merged_by_name_and_rendered_as_plist_dicts(self):
        nl, tab = chr(10), chr(9)
        one = nl.join(['ios_url_types:', '  - name: com.example.one', '    schemes:', '      - one', '      - uno', ''])
        two = nl.join(['ios_url_types:', '  - name: com.example.one', '    schemes:', '      - other',
                       '  - name: com.example.two', '    schemes:', '      - two', ''])
        a = native_file(os.path.dirname(put(self.work, 'a/x')), one)
        b = native_file(os.path.dirname(put(self.work, 'b/x')), two)
        self.assertEqual(af.parse_native(a)['url_types'], [('com.example.one', ['one', 'uno'])])
        merged = af.merge_url_types([('a', a), ('b', b)])
        self.assertEqual(merged, [('com.example.one', ['one', 'uno']), ('com.example.two', ['two'])])
        body = nl.join(af.url_types_body(merged))
        self.assertIn('<string>com.example.two</string>', body)
        self.assertEqual(body.count('<dict>'), 2)
        ind = tab * 3
        text = nl.join(['<array>', ind + '<!-- >>> native-url-types: x >>> -->',
                        ind + '<!-- <<< native-url-types <<< -->', '</array>'])
        out = af.replace_region(text, af.url_types_body(merged), '<!--', '-->', ind, 'native-url-types')
        self.assertIn('<string>uno</string>', out)
        bad = native_file(os.path.dirname(put(self.work, 'c/x')), 'ios_url_types:' + nl + '  - stray' + nl)
        with self.assertRaises(SystemExit):
            af.parse_native(bad)

    def test_two_jobs_on_one_file_both_land_in_the_copy(self):
        orig = os.path.join(self.work, 'orig')
        copy = os.path.join(self.work, 'copy')
        src = put(orig, 'probe.txt', 'one two')
        put(copy, 'probe.txt', 'one two')
        old_root, af.ROOT = af.ROOT, orig
        try:
            af.apply_jobs_to_copy([(src, lambda s: s.replace('one', '1')),
                                   (src, lambda s: s.replace('two', '2'))], copy)
        finally:
            af.ROOT = old_root
        with open(os.path.join(copy, 'probe.txt'), encoding='utf-8') as f:
            self.assertEqual(f.read(), '1 2')

    def test_the_flag_reaches_base_only_with_its_switches(self):
        calls = []
        old_argv, old_fn = sys.argv, af.base_only
        af.base_only = lambda text, tests, build, keep, release=False, with_features=(), export=None: calls.append((tests, build, keep, release, export)) or 0
        try:
            for argv, want in ((['--base-only'], (True, True, False, False, None)),
                                (['--base-only', '--no-tests'], (False, True, False, False, None)),
                                (['--base-only', '--no-build'], (True, False, False, False, None)),
                                (['--base-only', '--keep'], (True, True, True, False, None)),
                                (['--base-only', '--release'], (True, True, False, True, None)),
                                (['--base-only', '--export', 'out'], (True, True, False, False, os.path.abspath('out')))):
                sys.argv = ['apply_features.py'] + argv
                self.assertEqual(af.main(), 0)
                self.assertEqual(calls[-1], want)
        finally:
            sys.argv, af.base_only = old_argv, old_fn


class BaseOnlyVerdict(unittest.TestCase):
    """base_only with the analyzer and flutter faked: the exit code is the verdict,
    and the folder it analyzes has every feature off."""

    ERROR = ("  error - lib\\src\\a.dart:3:8 - Target of URI doesn't exist: "
             "'package:general/src/features/feature_b/g.dart'. Try x. - uri_does_not_exist\n"
             "1 issue found.\n")

    def run_base_only(self, analyzer_stdout, analyzer_code):
        import subprocess
        seen = {}
        real = subprocess.run

        class Done:
            def __init__(self, code, out):
                self.returncode, self.stdout, self.stderr = code, out, ''

        def fake(cmd, cwd=None, **kw):
            if cmd[0] == 'git':
                return real(cmd, cwd=cwd, **kw)
            if cmd[:2] == ['flutter', 'pub']:
                return Done(0, '')
            if cmd[0] == 'dart':
                with open(os.path.join(cwd, 'lib/src/app_modules.dart'), encoding='utf-8') as f:
                    seen['lib/src/app_modules.dart'] = f.read()
                return Done(analyzer_code, analyzer_stdout)
            raise AssertionError('unexpected command ' + ' '.join(cmd))

        subprocess.run = fake
        try:
            text = fake_catalog()
            code = af.base_only(text, run_tests=False, run_build=False)
        finally:
            subprocess.run = real
        return code, seen

    def test_a_base_with_analyzer_errors_exits_1(self):
        code, _ = self.run_base_only(self.ERROR, 3)
        self.assertEqual(code, 1)

    def test_a_base_that_analyzes_clean_exits_0(self):
        code, _ = self.run_base_only('No issues found!\n', 0)
        self.assertEqual(code, 0)

    def test_the_analyzed_copy_has_every_feature_off(self):
        _, seen = self.run_base_only('No issues found!\n', 0)
        _, features = af.parse_features(fake_catalog())
        self.assertTrue(features)
        self.assertIn("AuthModule", fake_catalog())
        for slug, spec in features.items():
            for path in spec['paths']:
                self.assertNotIn('src/%s/' % path, seen['lib/src/app_modules.dart'], slug)

    def test_base_only_deletes_the_skip_list_before_flutter_test_runs(self):
        import subprocess
        import json as _json
        present = {}
        real = subprocess.run
        order = []
        real_drop = af.drop_feature_tests

        def spy_drop(work, features):
            order.append('drop_feature_tests')
            present['features'] = sorted(features)
            return real_drop(work, features)

        class Done:
            def __init__(self, out):
                self.returncode, self.stdout, self.stderr = 0, out, ''

        def fake(cmd, cwd=None, **kw):
            if cmd[0] == 'git':
                return real(cmd, cwd=cwd, **kw)
            if cmd[0] == 'dart' or cmd[:2] == ['flutter', 'pub']:
                return Done('No issues found!\n')
            if cmd[:2] == ['flutter', 'test']:
                order.append('flutter test')
                present['cmd'] = cmd
                present['tag declared'] = os.path.exists(os.path.join(cwd, 'dart_test.yaml'))
                return Done(_json.dumps({'type': 'done', 'success': True}) + '\n')
            raise AssertionError('unexpected command ' + ' '.join(cmd))

        subprocess.run = fake
        af.drop_feature_tests = spy_drop
        try:
            text = fake_catalog()
            code = af.base_only(text, run_tests=True, run_build=False)
        finally:
            subprocess.run = real
            af.drop_feature_tests = real_drop
        self.assertEqual(code, 0)
        self.assertEqual(order, ['drop_feature_tests', 'flutter test'])
        self.assertEqual(present.pop('features'), sorted(af.parse_features(text)[1]))
        self.assertIn('skip-base-only', present.pop('cmd'))
        self.assertTrue(present.pop('tag declared'))
        self.assertEqual(present, {})


class BaseOnlyRelease(unittest.TestCase):
    def _run(self, release, make_apk=True):
        import contextlib
        import io
        import subprocess
        built = []
        real = subprocess.run

        class Done:
            def __init__(self, code=0, out=''):
                self.returncode, self.stdout, self.stderr = code, out, ''

        def fake(cmd, cwd=None, **kw):
            if cmd[0] == 'git':
                return real(cmd, cwd=cwd, **kw)
            if cmd[0] == 'dart' or cmd[:2] == ['flutter', 'pub']:
                return Done(0, 'No issues found!' + chr(10))
            if cmd[:3] == ['flutter', 'build', 'apk']:
                built.append(cmd[3])
                if make_apk:
                    out = os.path.join(cwd, 'build', 'app', 'outputs', 'flutter-apk')
                    os.makedirs(out)
                    with open(os.path.join(out, 'app-%s.apk' % cmd[3][2:]), 'wb') as f:
                        f.write(b'x' * 2097152)
                return Done(0)
            raise AssertionError('unexpected command ' + ' '.join(cmd))

        subprocess.run = fake
        out = io.StringIO()
        try:
            with contextlib.redirect_stdout(out):
                code = af.base_only(fake_catalog(), run_tests=False, run_build=True, release=release)
        finally:
            subprocess.run = real
        return code, built, out.getvalue()

    def test_release_builds_the_release_apk_and_prints_its_size(self):
        code, built, text = self._run(True)
        self.assertEqual((code, built), (0, ['--release']))
        self.assertIn('BUILD apk --release: OK', text)
        self.assertIn('APK size: 2097152 bytes (2.0 MB)', text)

    def test_the_default_build_stays_debug(self):
        code, built, text = self._run(False)
        self.assertEqual((code, built), (0, ['--debug']))
        self.assertIn('BUILD apk --debug: OK', text)

    def test_a_release_build_that_leaves_no_apk_is_not_green(self):
        code, _, text = self._run(True, make_apk=False)
        self.assertEqual(code, 1)
        self.assertIn('BUILD apk --release: FAILED', text)


class DroppedTests(unittest.TestCase):
    def _drop(self, body):
        with tempfile.TemporaryDirectory() as w:
            put(w, 'lib/src/core/x.dart', 'class X {}\n')
            put(w, 'test/t_test.dart', body)
            return af.drop_broken_tests(w)

    def test_a_test_importing_deleted_code_is_dropped(self):
        self.assertEqual(
            self._drop("import 'package:general/src/features/gone/a.dart';\nvoid main() {}\n"),
            ['test/t_test.dart'])

    def test_sample_imports_inside_a_multiline_string_are_not_imports(self):
        body = ("import 'package:general/src/core/x.dart';\n"
                "const s = '''\nimport 'package:general/src/features/gone/a.dart';\n''';\n"
                "const d = \"\"\"\nexport '../../features/b.dart';\n\"\"\";\nvoid main() {}\n")
        self.assertEqual(self._drop(body), [])

class UsageReports(unittest.TestCase):
    FEATURES = {'feature_b': {'paths': ['features/feature_b']}, 'feature_l': {'paths': ['features/feature_l']}}

    def _tree(self, w):
        put(w, 'pubspec.yaml', 'name: x\ndependencies:\n  flutter:\n    sdk: flutter\n  foo: ^1.0.0\n'
                               '  bar: ^1.0.0\n  both: ^1.0.0\n  idle: ^1.0.0\n  pair: ^1.0.0\n'
                               'dependency_overrides:\n  pin: ^2.0.0\ndev_dependencies:\n  t: any\n')
        put(w, 'lib/src/features/feature_b/a.dart', "import 'package:foo/foo.dart';\nimport 'package:both/b.dart';\n"
                                               "import 'package:pair/p.dart';\n")
        put(w, 'lib/src/features/feature_l/r.dart', "import 'package:pair/p.dart';\n")
        put(w, 'lib/src/core/c.dart', "import 'package:bar/bar.dart';\nimport 'package:both/b.dart';\n")
        put(w, 'lib/main.dart', "import 'package:pin/pin.dart';\n")

    def test_each_package_is_attributed_to_the_files_that_import_it(self):
        with tempfile.TemporaryDirectory() as w:
            self._tree(w)
            usage = af.dep_usage(w, self.FEATURES)
        self.assertEqual(usage['foo'], {'feature_b': 1})
        self.assertEqual(af.usage_class(usage['foo']), 'one:feature_b')
        self.assertEqual(af.usage_class(usage['bar']), 'base')
        self.assertEqual(af.usage_class(usage['both']), 'mixed')
        self.assertEqual(af.usage_class(usage['pair']), 'shared:feature_b,feature_l')
        self.assertEqual(af.usage_class(usage['idle']), 'none')
        self.assertEqual(af.usage_class(usage['pin']), 'base')
        self.assertNotIn('flutter', usage)
        self.assertNotIn('t', usage)

    def test_assets_are_attributed_by_path_constant_and_getter(self):
        with tempfile.TemporaryDirectory() as w:
            for name in ('lit', 'const', 'built', 'shared', 'dyn', 'idle'):
                put(w, 'assets/images/%s.png' % name, 'x')
            put(w, 'assets/fonts/f.ttf', 'x')
            put(w, 'lib/src/core/constants/extensions.dart',
                'extension E on String {\n  String get pngImg => "assets/images/$this.png";\n}\n')
            put(w, 'lib/src/core/constants/asset_manager.dart',
                'class AssetsManager {\n  static String get viaConst => "assets/images/const.png";\n'
                '  static String get viaGetter => "built".pngImg;\n}\n')
            put(w, 'lib/src/features/feature_b/a.dart',
                'final a = "assets/images/lit.png";\nfinal b = AssetsManager.viaConst;\n'
                'final c = AssetsManager.viaGetter;\nfinal s = "assets/images/shared.png";\n')
            put(w, 'lib/src/features/feature_l/r.dart', 'final s = "assets/images/shared.png";\n'
                                                  'String f(String n) => n.pngImg;\n')
            usage = af.asset_usage(w, self.FEATURES)
        cls = {p.split('/')[-1]: af.asset_class(p, usage[p]) for p in usage}
        self.assertEqual(cls['lit.png'], 'one:feature_b')
        self.assertEqual(cls['const.png'], 'one:feature_b')
        self.assertEqual(cls['built.png'], 'one:feature_b')
        self.assertEqual(cls['shared.png'], 'shared:feature_b,feature_l')
        self.assertEqual(cls['idle.png'], 'dynamic:feature_l')
        self.assertEqual(cls['f.ttf'], 'base (by definition)')

    def test_an_asset_nobody_names_is_unreferenced(self):
        with tempfile.TemporaryDirectory() as w:
            put(w, 'assets/images/a.png', 'x')
            put(w, 'lib/src/core/c.dart', 'void main() {}\n')
            usage = af.asset_usage(w, self.FEATURES)
        self.assertEqual(af.asset_class('assets/images/a.png', usage['assets/images/a.png']), 'unreferenced')

    EXT = 'extension E on String {\n  String get pngImg => "assets/images/$this.png";\n}\n'
    ICON_EXT = ('extension E on String {\n  String get webPIcon => "assets/icons/$this.webp";\n'
                '  String get pngIcon => "assets/icons/$this.png";\n}\n')

    def _usage(self, files, assets):
        with tempfile.TemporaryDirectory() as w:
            for a in assets:
                put(w, a, 'x')
            for rel, src in files.items():
                put(w, rel, src)
            usage = af.asset_usage(w, self.FEATURES)
            return {p: af.asset_class(p, usage[p]) for p in usage}, af.named_without_file(w)

    def test_a_constant_split_over_two_lines_is_still_a_reference(self):
        cls, _ = self._usage({
            'lib/src/core/constants/extensions.dart': self.EXT,
            'lib/src/core/constants/asset_manager.dart':
                'class AssetsManager {\n  static String get arrow =>\n      "arrow".pngImg;\n}\n',
            'lib/src/features/feature_b/g.dart':
                'final a = AssetsManager\n    .arrow;\nfinal b = AssetsManager.\n    arrow;\n',
        }, ['assets/images/arrow.png'])
        self.assertEqual(cls['assets/images/arrow.png'], 'one:feature_b')

    def test_a_path_without_the_assets_prefix_is_a_reference(self):
        cls, _ = self._usage({
            'lib/src/features/feature_l/s.dart': "final p = AssetSource('sounds/ping.wav');\n",
        }, ['assets/sounds/ping.wav', 'assets/sounds/other.wav'])
        self.assertEqual(cls['assets/sounds/ping.wav'], 'one:feature_l')
        self.assertEqual(cls['assets/sounds/other.wav'], 'unreferenced')

    def test_a_name_built_with_an_interpolation_marks_what_it_could_be_dynamic(self):
        cls, _ = self._usage({
            'lib/src/core/constants/extensions.dart': self.EXT,
            'lib/src/core/constants/asset_manager.dart':
                'class AssetsManager {\n  static String feature_m({required int n}) =>\n      "feature_m_bg$n".pngImg;\n}\n',
        }, ['assets/images/feature_m_bg4.png', 'assets/images/feature_m_bg6.png', 'assets/images/other.png'])
        self.assertEqual(cls['assets/images/feature_m_bg4.png'], 'dynamic:base')
        self.assertEqual(cls['assets/images/feature_m_bg6.png'], 'dynamic:base')
        self.assertEqual(cls['assets/images/other.png'], 'unreferenced')

    def test_a_getter_for_png_while_the_file_is_svg_names_nothing(self):
        cls, missing = self._usage({
            'lib/src/core/constants/extensions.dart': self.ICON_EXT,
            'lib/src/core/constants/asset_manager.dart':
                'class AssetsManager {\n  static String get feature_b => "feature_b".pngIcon;\n}\n',
            'lib/src/features/feature_b/g.dart': 'final a = AssetsManager.feature_b;\n',
        }, ['assets/icons/feature_b.svg'])
        self.assertEqual(missing, {'AssetsManager.feature_b': 'assets/icons/feature_b.png'})
        self.assertEqual(cls['assets/icons/feature_b.svg'], 'unreferenced')

    def test_a_file_the_pubspec_names_is_base(self):
        cls, _ = self._usage({'pubspec.yaml': 'flutter_launcher_icons:'+chr(10)+'  image_path: "assets/images/icon.png"'+chr(10)},
                             ['assets/images/icon.png'])
        self.assertEqual(cls['assets/images/icon.png'], 'base')

    def test_an_interpolated_path_literal_marks_what_it_could_be_dynamic(self):
        cls, _ = self._usage({'lib/src/features/feature_l/r.dart': 'final p = "assets/images/seat$i.png";'+chr(10)},
                             ['assets/images/seat1.png', 'assets/images/seat2.png', 'assets/images/other.png'])
        self.assertEqual(cls['assets/images/seat1.png'], 'dynamic:feature_l')
        self.assertEqual(cls['assets/images/seat2.png'], 'dynamic:feature_l')
        self.assertEqual(cls['assets/images/other.png'], 'unreferenced')


PUBSPEC_FIXTURE = (
    'name: x\n'
    'dependencies:\n'
    '  flutter:\n    sdk: flutter\n'
    '  base_pkg: ^1.0.0\n'
    'dependency_overrides:\n'
    '  base_pin: ^1.0.0\n'
    'flutter:\n'
    '  uses-material-design: true\n'
    '  assets:\n'
    '    - assets/base/\n'
    '\n'
    '  fonts:\n'
    '    - family: F\n')


class FeatureDeclarations(unittest.TestCase):
    """deps.yaml / assets.yaml of the features -> the three generated pubspec blocks."""

    def _world(self, w, decls):
        put(w, 'assets/base/b.png', 'x')
        put(w, 'assets/a/a.png', 'x')
        put(w, 'assets/b/b.png', 'x')
        put(w, 'assets/b/file.png', 'x')
        features = {}
        for slug, files in decls.items():
            features[slug] = {'enabled': True, 'paths': ['features/' + slug]}
            for name, body in files.items():
                put(w, 'src/features/%s/%s' % (slug, name), body)
        return features

    def _merge(self, w, features, pubspec=PUBSPEC_FIXTURE, comps=()):
        decls = af.feature_declarations(features, src=os.path.join(w, 'src'))
        return af.merge_declarations(decls, features, list(comps), pubspec, root=w)

    A_DEPS = ('pubspec_dependencies: |\n  zeta: ^1.0.0\n  alpha: ^2.0.0\n'
              'pubspec_overrides: |\n  # why the pin\n  pin_a:\n    git:\n      url: u\n      ref: v1\n')
    B_DEPS = 'pubspec_dependencies: |\n  alpha: ^2.0.0\n  beta: ^3.0.0\n'

    def test_enabled_features_are_merged_sorted_with_reasons_and_union(self):
        with tempfile.TemporaryDirectory() as w:
            feats = self._world(w, {'a': {'deps.yaml': self.A_DEPS,
                                          'assets.yaml': 'assets:\n  - assets/a/\n  - assets/b/file.png  # one file\n'},
                                    'b': {'deps.yaml': self.B_DEPS,
                                          'assets.yaml': 'assets:\n  - assets/b/\ndynamic:\n'
                                                         '  - {path: assets/a/, reason: "built from $level"}\n'}})
            deps, over, assets = self._merge(w, feats)
        self.assertEqual(deps, ['  alpha: ^2.0.0', '  beta: ^3.0.0', '  zeta: ^1.0.0'])
        self.assertEqual(over, ['  # why the pin', '  pin_a:', '    git:', '      url: u', '      ref: v1'])
        self.assertEqual(assets, ['    - assets/a/', '    - assets/b/', '    - assets/b/file.png'])

    def test_a_disabled_feature_leaves_only_its_own_lines(self):
        with tempfile.TemporaryDirectory() as w:
            feats = self._world(w, {'a': {'deps.yaml': self.A_DEPS}, 'b': {'deps.yaml': self.B_DEPS}})
            feats['a']['enabled'] = False
            deps, over, _ = self._merge(w, feats)
        self.assertEqual(deps, ['  alpha: ^2.0.0', '  beta: ^3.0.0'])
        self.assertEqual(over, [])

    def test_an_enabled_feature_dynamic_asset_is_written_to_the_assets_block(self):
        nl = chr(10)
        with tempfile.TemporaryDirectory() as w:
            feats = self._world(w, {'b': {'assets.yaml': 'dynamic:' + nl + '  - {path: assets/a/, reason: "built from $level"}' + nl}})
            _, _, assets = self._merge(w, feats)
        self.assertEqual(assets, ['    - assets/a/'])

    def test_a_disabled_feature_leaves_none_of_its_assets_in_the_block(self):
        nl = chr(10)
        a = ('assets:' + nl + '  - assets/a/' + nl + 'dynamic:' + nl +
             '  - {path: assets/b/, reason: "built from $level"}' + nl)
        with tempfile.TemporaryDirectory() as w:
            feats = self._world(w, {'a': {'assets.yaml': a},
                                    'b': {'assets.yaml': 'assets:' + nl + '  - assets/b/file.png' + nl}})
            feats['a']['enabled'] = False
            _, _, assets = self._merge(w, feats)
        self.assertEqual(assets, ['    - assets/b/file.png'])

    def test_two_different_definitions_fail_naming_both_features_even_when_one_is_off(self):
        with tempfile.TemporaryDirectory() as w:
            feats = self._world(w, {'a': {'deps.yaml': 'pubspec_dependencies: |\n  alpha: ^2.0.0\n'},
                                    'b': {'deps.yaml': 'pubspec_dependencies: |\n  alpha: ^9.0.0\n'}})
            feats['b']['enabled'] = False
            with self.assertRaises(SystemExit) as caught:
                self._merge(w, feats)
        message = str(caught.exception)
        for word in ('alpha', '"a"', '"b"', '^2.0.0', '^9.0.0'):
            self.assertIn(word, message)

    def test_a_package_the_base_declares_is_refused(self):
        with tempfile.TemporaryDirectory() as w:
            feats = self._world(w, {'a': {'deps.yaml': 'pubspec_dependencies: |\n  base_pkg: ^1.0.0\n'}})
            with self.assertRaises(SystemExit) as caught:
                self._merge(w, feats)
        self.assertIn('base_pkg', str(caught.exception))

    def test_an_asset_the_base_lists_is_refused(self):
        with tempfile.TemporaryDirectory() as w:
            feats = self._world(w, {'a': {'assets.yaml': 'assets:\n  - assets/base/\n'}})
            with self.assertRaises(SystemExit) as caught:
                self._merge(w, feats)
        self.assertIn('assets/base/', str(caught.exception))

    def test_dynamic_without_a_reason_and_missing_assets_are_refused(self):
        with tempfile.TemporaryDirectory() as w:
            feats = self._world(w, {'a': {'assets.yaml': 'dynamic:\n  - {path: assets/a/, reason: ""}\n'}})
            with self.assertRaises(SystemExit):
                self._merge(w, feats)
        with tempfile.TemporaryDirectory() as w:
            feats = self._world(w, {'a': {'assets.yaml': 'assets:\n  - assets/nope/\n'}})
            with self.assertRaises(SystemExit) as caught:
                self._merge(w, feats)
        self.assertIn('assets/nope/', str(caught.exception))
        with tempfile.TemporaryDirectory() as w:
            feats = self._world(w, {'a': {'assets.yaml': 'assets:\n  - assets/b/file.png/\n'}})
            with self.assertRaises(SystemExit):
                self._merge(w, feats)

    def test_a_component_and_a_feature_agree_or_fail(self):
        comp = {'id': 'c', 'pubspec_dependencies': ['alpha: ^2.0.0'], 'pubspec_overrides': []}
        with tempfile.TemporaryDirectory() as w:
            feats = self._world(w, {'a': {'deps.yaml': 'pubspec_dependencies: |\n  alpha: ^2.0.0\n'}})
            deps, _, _ = self._merge(w, feats, comps=[comp])
            self.assertEqual(deps, [])
            feats = self._world(w, {'a': {'deps.yaml': 'pubspec_dependencies: |\n  alpha: ^7.0.0\n'}})
            with self.assertRaises(SystemExit):
                self._merge(w, feats, comps=[comp])

    def test_the_blocks_are_written_idempotently_and_all_off_matches_the_committed_pubspec(self):
        with tempfile.TemporaryDirectory() as w:
            feats = self._world(w, {'a': {'deps.yaml': self.A_DEPS, 'assets.yaml': 'assets:\n  - assets/a/\n'}})
            deps, over, assets = self._merge(w, feats)
        s = af.replace_feature_block(PUBSPEC_FIXTURE, 'dependencies', deps, af.FEAT_DEPS_START, af.FEAT_DEPS_END)
        s = af.replace_feature_block(s, 'dependency_overrides', over, af.FEAT_DEPS_START, af.FEAT_DEPS_END)
        s = af.replace_assets_block(s, assets)
        again = af.replace_feature_block(s, 'dependencies', deps, af.FEAT_DEPS_START, af.FEAT_DEPS_END)
        again = af.replace_feature_block(again, 'dependency_overrides', over, af.FEAT_DEPS_START, af.FEAT_DEPS_END)
        again = af.replace_assets_block(again, assets)
        self.assertEqual(again, s)
        self.assertIn('  ' + af.FEAT_DEPS_START + '\n  alpha: ^2.0.0\n  zeta: ^1.0.0\n  ' + af.FEAT_DEPS_END + '\n', s)
        self.assertIn('    - assets/base/\n    ' + af.FEAT_ASSETS_START + '\n    - assets/a/\n    ' + af.FEAT_ASSETS_END + '\n\n  fonts:', s)
        off = af.replace_feature_block(s, 'dependencies', [], af.FEAT_DEPS_START, af.FEAT_DEPS_END)
        off = af.replace_feature_block(off, 'dependency_overrides', [], af.FEAT_DEPS_START, af.FEAT_DEPS_END)
        off = af.replace_assets_block(off, [])
        self.assertEqual(af.strip_generated(off).replace('  \n', '').count('base_pkg'), 1)
        self.assertNotIn('alpha', af.strip_generated(off))
        self.assertNotIn('assets/a/', af.strip_generated(off))
        # nothing declared and no block yet: the pubspec is left exactly as committed
        none = af.replace_feature_block(PUBSPEC_FIXTURE, 'dependencies', [], af.FEAT_DEPS_START, af.FEAT_DEPS_END)
        none = af.replace_assets_block(none, [])
        self.assertEqual(none, PUBSPEC_FIXTURE)

    def test_the_real_tree_has_nothing_stale(self):
        features_text = af.catalog_text()
        jobs, _, _ = af.build_jobs(features_text)
        pubspec = [fn for path, fn in jobs if path == af.PUBSPEC][0]
        old, new = af.rewrite(af.PUBSPEC, pubspec)
        self.assertEqual(old, new)


class FeatureTests(unittest.TestCase):
    def test_the_tests_of_a_feature_and_the_integration_ones_are_deleted(self):
        with tempfile.TemporaryDirectory() as w:
            for rel in ('test/features/feature_b/a_test.dart', 'test/features/feature_b/sub/b_test.dart',
                        'test/integration/c_test.dart', 'test/features/home/keep_test.dart',
                        'test/core/keep_test.dart'):
                put(w, rel, 'void main() {}')
            gone = af.drop_feature_tests(w, {'feature_b': {}})
            self.assertEqual(gone, ['test/features/feature_b/a_test.dart', 'test/features/feature_b/sub/b_test.dart',
                                    'test/integration/c_test.dart'])
            self.assertTrue(os.path.exists(os.path.join(w, 'test/features/home/keep_test.dart')))
            self.assertTrue(os.path.exists(os.path.join(w, 'test/core/keep_test.dart')))

    def test_a_feature_whose_folder_is_not_its_slug_loses_its_tests_too(self):
        with tempfile.TemporaryDirectory() as w:
            for rel in ('test/features/folder_h/a_test.dart', 'test/features/home/keep_test.dart'):
                put(w, rel, 'void main() {}')
            gone = af.drop_feature_tests(w, {'feature_h': {'paths': ['features/folder_h']}})
            self.assertEqual(gone, ['test/features/folder_h/a_test.dart'])
            self.assertTrue(os.path.exists(os.path.join(w, 'test/features/home/keep_test.dart')))


class WithFeatures(unittest.TestCase):
    features = {'feature_b': {'of': None}, 'feature_e': {'of': 'feature_b'}, 'x': {'of': None},
                'deep': {'of': 'feature_e'}}

    def test_a_feature_keeps_what_it_hangs_under_and_nothing_else(self):
        self.assertEqual(af.features_to_keep(self.features, ['feature_e']), {'feature_e', 'feature_b'})
        self.assertEqual(af.features_to_keep(self.features, ['deep']), {'deep', 'feature_e', 'feature_b'})
        self.assertEqual(af.features_to_keep(self.features, ['x']), {'x'})
        self.assertEqual(af.features_to_keep(self.features, []), set())

    def test_an_unknown_feature_is_refused(self):
        with self.assertRaises(SystemExit):
            af.features_to_keep(self.features, ['nope'])


class AddonsOf(unittest.TestCase):
    def test_an_addon_of_an_addon_goes_with_the_feature_it_hangs_under(self):
        features = {
            'feature_c': {},
            'feature_f': {'of': 'feature_c'},
            'feature_f_special_id': {'of': 'feature_f'},
            'other': {},
        }
        self.assertEqual(af.addons_of('feature_c', features), ['feature_f', 'feature_f_special_id'])
        self.assertEqual(af.addons_of('feature_f', features), ['feature_f_special_id'])
        self.assertEqual(af.addons_of('other', features), [])


class IosInBaseOnly(unittest.TestCase):
    def test_ios_flags_and_entitlements_come_from_native_yaml(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        a, b = os.path.join(tmp.name, 'a'), os.path.join(tmp.name, 'b')
        os.makedirs(a)
        os.makedirs(b)
        pa = native_file(a, 'ios_permissions:\n  - PERMISSION_CAMERA\n  - PERMISSION_MICROPHONE\n'
                            'ios_entitlements:\n  aps-environment: "development"\n')
        pb = native_file(b, 'ios_permissions:\n  - PERMISSION_MICROPHONE\n')
        flags, ents = af.merge_ios_extras([('base', pa), ('f', pb)])
        self.assertEqual(flags, ['PERMISSION_CAMERA', 'PERMISSION_MICROPHONE'])
        self.assertEqual(af.podfile_body(flags)[0], "          'PERMISSION_CAMERA=1',")
        self.assertEqual(af.plist_body(ents, '\t'), ['\t<key>aps-environment</key>', '\t<string>development</string>'])
        with self.assertRaises(SystemExit):
            af.parse_native(native_file(a, 'ios_permissions:\n  - camera\n'))

    def test_base_only_copies_ios_and_the_base_has_no_feature_permission(self):
        import shutil
        self.assertIn('ios', af.BASE_ONLY_COPY)
        off = af.catalog_text()
        _, feats = af.parse_features(off)
        for slug in feats:
            off = af.with_enabled(off, slug, False)
        jobs, _, _ = af.build_jobs(off)
        with tempfile.TemporaryDirectory() as work:
            shutil.copytree(os.path.join(af.ROOT, 'ios'), os.path.join(work, 'ios'))
            af.apply_jobs_to_copy(jobs, work)
            plist = af.read(os.path.join(work, 'ios', 'Runner', 'Info.plist'))
            pod = af.read(os.path.join(work, 'ios', 'Podfile'))
            ent = af.read(os.path.join(work, 'ios', 'Runner', 'Runner.entitlements'))
        # whatever a feature's own native.yaml puts into the plist is absent from the base's
        from_features = set()
        for slug, spec in feats.items():
            declared = os.path.join(af.SRC, spec['paths'][0], 'native.yaml')
            if os.path.isfile(declared):
                from_features |= set(af.parse_native(declared)['plist'])
        from_features -= set(af.parse_native(os.path.join(af.SRC, 'core', 'native.yaml'))['plist'])
        # the base repo has no feature folders (each feature is its own repo), so this set is empty there and full in an assembled tree
        for needle in sorted(from_features) + ['<string>audio</string>']:
            self.assertNotIn(needle, plist)
        self.assertNotIn('<string>fetch</string>', plist)
        self.assertNotIn('NSCameraUsageDescription', plist)
        self.assertIn('NSPhotoLibraryUsageDescription', plist)
        self.assertIn('remote-notification', plist)
        self.assertNotIn('PERMISSION_CAMERA', pod)
        self.assertNotIn('PERMISSION_MICROPHONE', pod)
        self.assertIn('aps-environment', ent)



class ExportOnlyTracked(unittest.TestCase):
    """What leaves the tool is what git tracks: no local.properties, no generated or ignored file."""

    def git(self, root, *args):
        import subprocess
        subprocess.run(['git', '-C', root] + list(args), check=True, capture_output=True)

    def test_tracked_files_leaves_out_local_and_generated_files(self):
        with tempfile.TemporaryDirectory() as root, tempfile.TemporaryDirectory() as out:
            files = {
                'lib/main.dart': 'void main() {}',
                'android/app/build.gradle': 'x',
                'android/local.properties': 'sdk.dir=C:/Users/someone/sdk',
                'android/.gitignore': 'local.properties\n',
                '.dart_tool/package_config.json': '{}',
                'build/app/out.apk': 'x',
                'lib/generated/Generated.dart': 'x',
                'tools/__pycache__/a.pyc': 'x',
            }
            for rel, text in files.items():
                path = os.path.join(root, *rel.split('/'))
                os.makedirs(os.path.dirname(path), exist_ok=True)
                with open(path, 'w') as f:
                    f.write(text)
            with open(os.path.join(root, '.gitignore'), 'w') as f:
                f.write('.dart_tool/\nbuild/\n__pycache__/\nGenerated.dart\n')
            self.git(root, 'init', '-q')
            self.git(root, 'add', '-A')
            tracked = af.tracked_files(root, ('lib', 'android', 'tools', '.dart_tool', 'build'))
            self.assertEqual(tracked, ['android/.gitignore', 'android/app/build.gradle', 'lib/main.dart'])
            af.copy_files(root, out, tracked)
            self.assertEqual(sorted(af.all_files(out)), tracked)
            self.assertFalse(os.path.exists(os.path.join(out, 'android', 'local.properties')))

    def test_a_tracked_file_deleted_on_disk_is_skipped(self):
        with tempfile.TemporaryDirectory() as root:
            for rel in ('a.txt', 'b.txt'):
                with open(os.path.join(root, rel), 'w') as f:
                    f.write('x')
            self.git(root, 'init', '-q')
            self.git(root, 'add', '-A')
            os.remove(os.path.join(root, 'b.txt'))
            self.assertEqual(af.tracked_files(root, ('a.txt', 'b.txt')), ['a.txt'])


class DropInCatalog(unittest.TestCase):
    """Features declare themselves in their own folder; the tool finds them by scanning."""

    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        root = self.tmp.name
        put(root, 'tools/features.yaml',
            'base_components: []\nbase: [core]\nmodules:\n'
            '  - {class: CoreModule, path: core/core_module.dart, order: 10}\n'
            '  - {class: LastModule, path: features/last/last_module.dart, order: 90}\n')
        put(root, 'lib/src/features/a/feature.yaml',
            'id: feature_a\nenabled: true\npaths: [features/a, features/a2]\ncomponents: [comp_a]\n'
            'guard: a ~ [Aa]lpha\nmodules:\n'
            '  - {class: AModule, path: features/a/a_module.dart, order: 40}\n')
        put(root, 'lib/src/features/b/nested/feature.yaml',
            'id: feature_b\nenabled: false\npaths: [features/b/nested]\ncomponents: []\nof: feature_a\n')
        put(root, 'lib/src/components/comp_a/component.yaml',
            'id: comp_a\nrequires: []\nmodules:\n  - {class: CompModule, path: components/comp_a/c.dart, order: 20}\n')
        saved = (af.ROOT, af.FEATURES, af.SRC, af.COMPONENTS)
        af.ROOT, af.FEATURES = root, os.path.join(root, 'tools', 'features.yaml')
        af.SRC = os.path.join(root, 'lib', 'src')
        af.COMPONENTS = os.path.join(af.SRC, 'components')
        self.addCleanup(restore_paths, saved)

    def test_features_are_found_by_scanning_and_modules_follow_their_order(self):
        base_components, features = af.parse_features(af.catalog_text())
        self.assertEqual(base_components, [])
        self.assertEqual(sorted(features), ['feature_a', 'feature_b'])
        self.assertEqual(features['feature_a']['paths'], ['features/a', 'features/a2'])
        self.assertEqual(features['feature_a']['components'], ['comp_a'])
        self.assertEqual(features['feature_b']['of'], 'feature_a')
        self.assertFalse(features['feature_b']['enabled'])
        self.assertEqual([m['class'] for m in af.parse_modules(af.catalog_text())],
                         ['CoreModule', 'CompModule', 'AModule', 'LastModule'])

    def test_switching_a_feature_edits_its_own_file_only(self):
        old = af.parse_features(af.catalog_text())[1]
        new = af.parse_features(af.with_enabled(af.catalog_text(), 'feature_b', True))[1]
        af.set_enabled_in_files(old, new)
        self.assertTrue(af.parse_features(af.catalog_text())[1]['feature_b']['enabled'])
        self.assertIn('enabled: true', af.read(os.path.join(af.SRC, 'features', 'b', 'nested', 'feature.yaml')))
        self.assertIn('enabled: true', af.read(os.path.join(af.SRC, 'features', 'a', 'feature.yaml')))

    def test_a_base_without_features_has_an_empty_catalog(self):
        import shutil
        shutil.rmtree(os.path.join(af.SRC, 'features'))
        self.assertEqual(af.parse_features(af.catalog_text())[1], {})

    def test_two_features_with_one_id_are_refused(self):
        put(af.ROOT, 'lib/src/features/c/feature.yaml', 'id: feature_a\npaths: [features/c]\ncomponents: []\n')
        with self.assertRaises(SystemExit):
            af.catalog_text()

    def generate(self):
        """What `tools/apply-features.sh` does, up to the files: (the classes it registers, what it said)."""
        registered = []

        def jobs(text):
            enabled = {s: f for s, f in af.parse_features(text)[1].items() if f['enabled']}
            registered.extend(re.findall(r'^  (\w+)\(\),', af.app_modules_text(af.parse_modules(text), enabled, []), re.M))
            return [], [], enabled
        said = io.StringIO()
        with mock.patch.object(af, 'build_jobs', jobs), mock.patch.object(sys, 'argv', ['apply_features.py']), \
                contextlib.redirect_stderr(said), contextlib.redirect_stdout(io.StringIO()):
            af.SKIPPED_PARTS.clear()
            af.main()
        return registered, said.getvalue()

    def a_part(self, folder, slug, parent):
        put(af.ROOT, 'lib/src/features/%s/feature.yaml' % folder,
            'id: %s\nenabled: true\npaths: [features/%s]\ncomponents: []\nof: %s\nmodules:\n'
            '  - {class: PartModule, path: features/%s/part_module.dart, order: 50}\n' % (slug, folder, parent, folder))

    def test_a_part_inside_another_feature_is_skipped_by_name_when_its_parent_is_not_here(self):
        self.a_part('a/part', 'a_part', 'absent')
        registered, said = self.generate()
        self.assertEqual(registered, ['CoreModule', 'AModule', 'LastModule'])
        self.assertEqual(said, 'skipped a_part (a part of feature_a): it needs the feature absent, which is not in this project\n')
        self.assertIn('enabled: true', af.read(os.path.join(af.SRC, 'features', 'a', 'part', 'feature.yaml')))

    def counted(self, *analyzed):
        """The lines `tools/feature.sh` stops on, out of an analyzer run that printed `analyzed`."""
        out = os.path.join(af.ROOT, 'analyze.txt')
        with open(out, 'w', encoding='utf-8') as f:
            f.write('\n'.join(analyzed) + '\n')
        said = io.StringIO()
        with mock.patch.object(sys, 'argv', ['apply_features.py', '--errors-that-count', out]), \
                contextlib.redirect_stderr(io.StringIO()), contextlib.redirect_stdout(said):
            af.SKIPPED_PARTS.clear()
            af.main()
        return [l for l in said.getvalue().splitlines() if l.strip()]

    @staticmethod
    def broken(rel):
        return "  error • Target of URI doesn't exist: 'package:own/own.dart' • lib/src/%s:1:8 • uri_does_not_exist" % rel

    def two_features_with_files(self):
        """feature_a is on, feature_b (features/b) is off and its player needs a package that left pubspec.yaml with it."""
        put(af.ROOT, 'lib/src/features/a/a.dart', "import 'a2.dart';\n")
        put(af.ROOT, 'lib/src/features/a/a2.dart', '')
        put(af.ROOT, 'lib/src/features/b/nested/player.dart', "import 'package:own/own.dart';\n")
        put(af.ROOT, 'lib/src/features/b/nested/screen.dart', "import 'player.dart';\n")

    def test_the_errors_of_a_feature_that_is_off_do_not_count(self):
        self.two_features_with_files()
        player = self.broken('features/b/nested/player.dart')
        self.assertEqual(self.counted(player, player.replace('/', chr(92))), [])

    def test_the_same_errors_count_when_the_feature_is_on(self):
        self.two_features_with_files()
        af.set_enabled_in_files(af.parse_features(af.catalog_text())[1],
                                af.parse_features(af.with_enabled(af.catalog_text(), 'feature_b', True))[1])
        player = self.broken('features/b/nested/player.dart')
        self.assertEqual(self.counted(player), [player])

    def test_an_error_the_app_reaches_through_an_import_counts_wherever_the_file_lives(self):
        self.two_features_with_files()
        player = self.broken('features/b/nested/player.dart')
        for line in ("import '../b/nested/screen.dart';", "export 'package:general/src/features/b/nested/screen.dart' show X;",
                     "import 'a2.dart'\n    if (dart.library.io) '../b/nested/screen.dart';"):
            put(af.ROOT, 'lib/src/features/a/a.dart', line + '\n')
            self.assertEqual(self.counted(player), [player], line)

    def test_an_error_in_the_app_itself_always_counts(self):
        self.two_features_with_files()
        put(af.ROOT, 'lib/main.dart', '')
        for rel in ('features/a/a.dart', 'not_there.dart'):
            self.assertEqual(self.counted(self.broken(rel)), [self.broken(rel)])
        main = '  error - boom - lib/main.dart:1:1 - x'
        self.assertEqual(self.counted(main, '  error: no file named here', '  warning - meh - lib/main.dart:1:1 - y'),
                         [main, '  error: no file named here'])

    def test_the_errors_of_a_part_that_was_left_off_do_not_count_and_its_host_still_does(self):
        self.two_features_with_files()
        self.a_part('a/part', 'a_part', 'absent')
        put(af.ROOT, 'lib/src/features/a/part/part_module.dart', '')
        host = self.broken('features/a/a.dart')
        self.assertEqual(self.counted(self.broken('features/a/part/part_module.dart'), host), [host])

    def test_the_same_part_is_registered_when_its_parent_is_here(self):
        self.a_part('a/part', 'a_part', 'absent')
        put(af.ROOT, 'lib/src/features/absent/feature.yaml', 'id: absent\nenabled: true\npaths: [features/absent]\ncomponents: []\n')
        registered, said = self.generate()
        self.assertEqual((registered, said), (['CoreModule', 'AModule', 'PartModule', 'LastModule'], ''))

    def test_a_feature_in_its_own_folder_stops_the_tool_when_its_parent_is_not_here(self):
        self.a_part('a_side', 'side', 'absent')
        with self.assertRaises(SystemExit) as refused:
            self.generate()
        self.assertEqual(str(refused.exception),
                         'side needs the feature absent, which is not in this project: install absent, or remove side')

    def test_an_addon_of_a_skipped_part_stops_too_and_names_the_missing_feature(self):
        self.a_part('a/part', 'a_part', 'absent')
        self.a_part('side', 'side', 'a_part')
        with self.assertRaises(SystemExit) as refused:
            self.generate()
        self.assertIn('side needs the feature absent', str(refused.exception))
        self.assertNotIn('a_part needs', str(refused.exception))

    def test_a_feature_that_is_off_needs_no_parent_and_can_not_be_switched_on_without_it(self):
        self.a_part('side', 'side', 'absent')
        path = os.path.join(af.SRC, 'features', 'side', 'feature.yaml')
        put(af.ROOT, 'lib/src/features/side/feature.yaml', af.read(path).replace('enabled: true', 'enabled: false'))
        self.assertNotIn('PartModule', self.generate()[0])
        with mock.patch.object(sys, 'argv', ['apply_features.py', '--set', 'side', 'on']), \
                self.assertRaises(SystemExit) as refused:
            af.main()
        self.assertIn('side needs the feature absent', str(refused.exception))


def restore_paths(saved):
    af.ROOT, af.FEATURES, af.SRC, af.COMPONENTS = saved


class Help(unittest.TestCase):
    def test_help_prints_and_changes_nothing(self):
        import subprocess
        root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
        paths = [os.path.join(root, 'pubspec.yaml'), os.path.join(root, 'lib', 'src', 'app_modules.dart')]
        before = [open(p, 'rb').read() for p in paths]
        r = subprocess.run([sys.executable, '-I', os.path.join(root, 'tools', 'apply_features.py'), '--help'],
                           capture_output=True, text=True)
        self.assertEqual(r.returncode, 0)
        self.assertIn('--base-only', r.stdout)
        self.assertNotIn('updated:', r.stdout)
        self.assertEqual([open(p, 'rb').read() for p in paths], before)


if __name__ == '__main__':
    unittest.main()
