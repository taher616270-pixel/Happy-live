import os
import shutil
import sys
import tempfile
import unittest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import set_app_identity as sai  # noqa: E402

REPO = sai.ROOT
FILES = ['android/app/build.gradle', 'ios/Flutter/AppIdentity.xcconfig',
         'ios/Runner.xcodeproj/project.pbxproj', 'pubspec.yaml']


class SetAppIdentity(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = self.tmp.name
        for rel in FILES:
            os.makedirs(os.path.dirname(os.path.join(self.root, rel)), exist_ok=True)
            shutil.copy(os.path.join(REPO, rel), os.path.join(self.root, rel))
        self.old = self.id_in_gradle()
        kotlin = os.path.join(REPO, 'android', 'app', 'src', 'main', 'kotlin', *self.old.split('.'))
        shutil.copytree(kotlin, os.path.join(self.root, 'android', 'app', 'src', 'main', 'kotlin', *self.old.split('.')))

    def text(self, rel):
        return sai.read(os.path.join(self.root, rel))

    def id_in_gradle(self):
        import re
        return re.search(r'^def appId = "([^"]+)"', sai.read(os.path.join(self.root, 'android/app/build.gradle')), re.M).group(1)

    def kotlin_dir(self, app_id):
        return os.path.join(self.root, 'android', 'app', 'src', 'main', 'kotlin', *app_id.split('.'))

    def run_with(self, *argv):
        return sai.main(list(argv), root=self.root)

    def test_every_place_follows_the_new_identity(self):
        self.run_with('--app-id', 'com.acme.shop', '--name', 'Acme Shop', '--description', 'The Acme shop app',
                      '--url-scheme', 'acme', '--deep-link-host', 'acme.com')
        gradle = self.text('android/app/build.gradle')
        self.assertIn('def appId = "com.acme.shop"', gradle)
        self.assertIn('def appLabel = "Acme Shop"', gradle)
        self.assertIn('def deepLinkHost = "acme.com"', gradle)
        self.assertFalse(os.path.exists(self.kotlin_dir(self.old)))
        main = sai.read(os.path.join(self.kotlin_dir('com.acme.shop'), 'MainActivity.kt'))
        self.assertTrue(main.startswith('package com.acme.shop'))
        pbx = self.text('ios/Runner.xcodeproj/project.pbxproj')
        self.assertNotIn(self.old, pbx)
        self.assertIn('PRODUCT_BUNDLE_IDENTIFIER = com.acme.shop;', pbx)
        self.assertIn('PRODUCT_BUNDLE_IDENTIFIER = com.acme.shop.RunnerTests;', pbx)
        xc = self.text('ios/Flutter/AppIdentity.xcconfig')
        self.assertIn('APP_DISPLAY_NAME = Acme Shop', xc)
        self.assertIn('APP_URL_SCHEME = acme', xc)
        self.assertIn('description: "The Acme shop app"', self.text('pubspec.yaml'))

    def test_a_second_run_with_the_same_values_changes_nothing_and_a_third_id_follows(self):
        self.run_with('--app-id', 'com.acme.shop', '--name', 'Acme')
        before = {rel: self.text(rel) for rel in FILES}
        self.run_with('--app-id', 'com.acme.shop', '--name', 'Acme')
        self.assertEqual(before, {rel: self.text(rel) for rel in FILES})
        self.run_with('--app-id', 'org.other.app')
        self.assertTrue(os.path.isfile(os.path.join(self.kotlin_dir('org.other.app'), 'MainActivity.kt')))
        self.assertFalse(os.path.exists(os.path.join(self.root, 'android/app/src/main/kotlin/com')))

    def test_the_identity_file_is_read_and_a_flag_wins(self):
        brand = os.path.join(self.root, 'brand')
        os.makedirs(brand)
        sai.write(os.path.join(brand, 'identity'), '# mine\napp-id: com.file.app\nname: From File\n')
        sai.main(['--brand', brand, '--name', 'From Flag'], root=self.root)
        gradle = self.text('android/app/build.gradle')
        self.assertIn('def appId = "com.file.app"', gradle)
        self.assertIn('def appLabel = "From Flag"', gradle)

    def test_the_team_id_ships_empty_and_follows_the_flag_in_every_signing_config(self):
        import re
        pbx = 'ios/Runner.xcodeproj/project.pbxproj'
        before = self.text(pbx)
        self.assertEqual(re.findall(r'DEVELOPMENT_TEAM = ([^;]*);', before), ['""'] * 3)
        self.run_with('--team-id', 'ABCDE12345')
        self.assertEqual(re.findall(r'DEVELOPMENT_TEAM = ([^;]*);', self.text(pbx)), ['ABCDE12345'] * 3)
        self.run_with('--team-id', 'ABCDE12345')
        self.assertEqual(re.findall(r'DEVELOPMENT_TEAM = ([^;]*);', self.text(pbx)), ['ABCDE12345'] * 3)
        for bad in ('abcde12345', 'SHORT', 'ABCDE1234567', 'ABCDE;1234'):
            with self.assertRaises(SystemExit, msg=bad):
                self.run_with('--team-id', bad)
        self.assertEqual(re.findall(r'DEVELOPMENT_TEAM = ([^;]*);', self.text(pbx)), ['ABCDE12345'] * 3)

    def test_the_repository_carries_no_team_id(self):
        import re
        pbx = sai.read(os.path.join(REPO, 'ios/Runner.xcodeproj/project.pbxproj'))
        self.assertEqual(set(re.findall(r'DEVELOPMENT_TEAM = ([^;]*);', pbx)), {'""'})

    def test_a_value_left_out_stays_and_a_bad_value_changes_nothing(self):
        before = {rel: self.text(rel) for rel in FILES}
        self.run_with()
        self.assertEqual(before, {rel: self.text(rel) for rel in FILES})
        for bad in (['--app-id', 'Com.Acme'], ['--app-id', 'single'], ['--name', 'a"b'], ['--name', 'x$y'],
                    ['--description', 'a\\b'], ['--url-scheme', 'Acme'], ['--deep-link-host', 'no_dot']):
            with self.assertRaises(SystemExit, msg=bad):
                self.run_with(*bad)
        self.assertEqual(before, {rel: self.text(rel) for rel in FILES})

    def test_the_repository_keeps_the_two_ids_equal_and_free_of_a_company_name(self):
        gradle = sai.read(os.path.join(REPO, 'android/app/build.gradle'))
        self.assertIn('namespace appId', gradle)
        self.assertIn('applicationId appId', gradle)
        self.assertIn('description: "App Go"', sai.read(os.path.join(REPO, 'pubspec.yaml')))


if __name__ == '__main__':
    unittest.main()
