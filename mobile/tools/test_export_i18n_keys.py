"""Tests for tools/export_i18n_keys.py: python -I tools/test_export_i18n_keys.py

Each test builds a small lib in a temp folder, exports it and reads keys.json. The Dart is written the way lib writes it."""
import json
import os
import sys
import tempfile
import unittest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import export_i18n_keys as ex  # noqa: E402

SM = r'''
class StringManager {
  static const String appName =
      String.fromEnvironment('APP_BRAND_NAME', defaultValue: 'App');
  static const String hello = 'Hello';
  static const String wrapped = 'A long '
      "sentence";
  static const String quote = 'It\'s é here';
  static const String about = 'About $appName';
  static const String boxName = 'users_box';
  static const List<String> titles = [hello];
  static String get content =>
      ConstantsManager.someFlag ? 'Enter news' : 'Enter text';
}
'''

LIVE = '''
abstract final class LiveStrings {
  static const String mute = 'Mute';
  static const String unMute = 'Unmute';
  static const String follow = 'Follow';
  static const String never = 'Never shown';
  static const String route = 'live_room';
  static const String shout = LiveStrings.follow;
  static const String subscribe = LiveStrings.follow;
}
'''

CHIP = '''
class AppChip extends StatelessWidget {
  const AppChip({super.key, required this.label});
  final String label;
  @override
  Widget build(BuildContext context) => Text(label.tr());
}
'''


class Keys(unittest.TestCase):
    def members(self):
        return ex.string_manager_members(SM)

    def test_adjacent_literals_join(self):
        self.assertEqual(self.members()['wrapped'], ['A long sentence'])

    def test_escapes_are_decoded(self):
        self.assertEqual(self.members()['quote'], ["It's é here"])

    def test_brand_stays_a_token(self):
        self.assertEqual(self.members()['about'], ['About {appName}'])
        self.assertEqual(self.members()['appName'], ['{appName}'])

    def test_a_theme_getter_yields_both_wordings(self):
        self.assertEqual(self.members()['content'], ['Enter news', 'Enter text'])

    def test_lists_are_not_keys(self):
        self.assertNotIn('titles', self.members())


class App:
    """A temp lib made of [files] (path under lib -> Dart); export() writes into out/."""

    def __init__(self, files):
        self.tmp = tempfile.TemporaryDirectory()
        self.lib = os.path.join(self.tmp.name, 'lib')
        self.out = os.path.join(self.tmp.name, 'out')
        for rel, text in files.items():
            path = os.path.join(self.lib, *rel.split('/'))
            os.makedirs(os.path.dirname(path), exist_ok=True)
            with open(path, 'w', encoding='utf-8') as f:
                f.write(text)

    def export(self):
        return ex.export(self.out, lib_dir=self.lib)

    def keys(self):
        self.export()
        with open(os.path.join(self.out, 'keys.json'), encoding='utf-8') as f:
            return json.load(f)['keys']


class FromLib(unittest.TestCase):
    """The keys exported from a small lib."""

    def keys(self, files):
        app = App(files)
        self.addCleanup(app.tmp.cleanup)
        return app.keys()

    def live(self, use, **more):
        """The keys of a lib with LiveStrings, a file that holds [use] and the [more] files."""
        return self.keys({'src/features/live/live_strings.dart': LIVE, 'src/features/live/use.dart': use, **more})


class Reading(FromLib):
    """What the exporter writes is what the code reads, in every form lib writes a key in (tools/i18n_key_reads.py). The old exporter
    saw only `Strings.member.tr()` and `TextWidget(Strings.member)`."""

    def test_the_old_shapes_are_still_keys(self):
        keys = self.live('Widget w() => Column(children: [Text(LiveStrings.follow.tr()), TextWidget(LiveStrings.mute)]);')
        self.assertEqual(keys, ['Follow', 'Mute'])

    def test_both_members_of_a_ternary_that_is_translated(self):
        keys = self.live('Widget item(bool muted) => Text((muted ? LiveStrings.unMute : LiveStrings.mute).tr());')
        self.assertEqual(keys, ['Mute', 'Unmute'])

    def test_a_coalesce_before_tr(self):
        self.assertEqual(self.live('Widget w(String? t) => Text((t ?? LiveStrings.follow).tr());'), ['Follow'])

    def test_a_variable_that_is_translated_later(self):
        keys = self.live('''
Widget w(bool x) {
  final label = x ? LiveStrings.follow : LiveStrings.mute;
  return Text(label.tr());
}''')
        self.assertEqual(keys, ['Follow', 'Mute'])

    def test_a_member_handed_to_a_widget_that_translates_it_inside(self):
        keys = self.live('Widget w() => AppChip(label: LiveStrings.follow);', **{'src/core/ui/app_chip.dart': CHIP})
        self.assertEqual(keys, ['Follow'])

    def test_members_of_an_enum_whose_field_is_translated_elsewhere(self):
        keys = self.live('''
enum LiveTab {
  chat(1, LiveStrings.follow), me(2, LiveStrings.mute);
  const LiveTab(this.index, this.titleKey);
  final int index;
  final String titleKey;
}
Widget w(LiveTab t) => Text(t.titleKey.tr());''')
        self.assertEqual(keys, ['Follow', 'Mute'])

    def test_a_member_handed_to_a_text_argument_is_a_key_and_an_id_is_not(self):
        keys = self.live('Widget w() => Chip(title: LiveStrings.follow, tag: LiveStrings.route, label: LiveStrings.route);')
        self.assertEqual(keys, ['Follow'])

    def test_a_literal_that_is_translated_where_it_is_written(self):
        self.assertEqual(self.live("final a = Text('Plain words'.tr());"), ['Plain words'])

    def test_a_member_that_is_an_alias_of_another_member_has_its_key(self):
        self.assertEqual(self.live('Widget w() => Text(LiveStrings.subscribe.tr());'), ['Follow'])

    def test_an_alias_of_an_alias_declared_before_its_target(self):
        chain = LIVE.replace("  static const String shout = LiveStrings.follow;",
                             "  static const String loud = LiveStrings.louder;\n  static const String louder = LiveStrings.loudest;\n"
                             "  static const String loudest = LiveStrings.follow;")
        self.assertEqual(self.keys({'src/features/live/live_strings.dart': chain,
                                    'src/features/live/use.dart': 'Widget w() => Text(LiveStrings.loud.tr());'}), ['Follow'])

    def test_an_alias_nobody_reads_is_not_a_read_of_its_target(self):
        # `shout` is translated somewhere else (the field of another class): the declaration that makes it an alias is no write to it
        self.assertEqual(self.live('Widget w(Item item) => Text(item.shout.tr());'), [])

    def test_the_string_manager_and_a_theme_getter_in_a_ternary(self):
        keys = self.keys({'string_manager.dart': SM,
                          'use.dart': 'Widget w(bool a) => Text((a ? StringManager.hello : StringManager.content).tr());'})
        self.assertEqual(keys, ['Enter news', 'Enter text', 'Hello'])


class NotKeys(FromLib):
    def test_only_members_that_reach_the_translator_are_keys(self):
        keys = self.keys({'string_manager.dart': SM,
                          'use.dart': 'Text(StringManager.hello.tr());\nText(StringManager.content.tr());\nHive.openBox(StringManager.boxName);'})
        self.assertEqual(keys, ['Enter news', 'Enter text', 'Hello'])

    def test_a_member_nobody_uses_is_not_a_key(self):
        self.assertEqual(self.live('Widget w() => Text(LiveStrings.follow.tr());'), ['Follow'])

    def test_the_text_a_strings_class_declares_is_no_read_even_when_a_field_has_the_name_of_the_member(self):
        # `never` is translated in this file (the field of another class): the literal that declares LiveStrings.never is not a write to it
        keys = self.keys({'src/features/live/live_strings.dart': LIVE + 'Widget w(Item item) => Text(item.never.tr());'})
        self.assertEqual(keys, [])

    def test_a_key_read_in_two_places_is_listed_once(self):
        keys = self.live('Widget a() => Text(LiveStrings.follow.tr());\nWidget b() => Text(LiveStrings.follow.tr());',
                         **{'src/features/live/more.dart': 'Widget c() => Text(LiveStrings.follow.tr());'})
        self.assertEqual(keys, ['Follow'])

    def test_commented_out_code_is_not_a_read(self):
        keys = self.live('''
// Text(LiveStrings.mute.tr());
/*
class Old extends StatelessWidget {
  Widget build(BuildContext c) => Text(LiveStrings.follow.tr());
}
*/
Widget w() => Text(LiveStrings.never.tr());''')
        self.assertEqual(keys, ['Never shown'])

    def test_a_member_that_reaches_no_translator_is_not_a_key(self):
        # the toast shows the English text as it is: nothing looks it up (tools/i18n_coverage.py --unproven lists it)
        self.assertEqual(self.live('void f(BuildContext context) { AppToast.error(context, LiveStrings.mute); }'), [])

    def test_a_text_built_at_run_time_is_not_a_key(self):
        self.assertEqual(self.live("final t = '$name items'.tr();"), [])

    def test_a_file_that_is_not_utf8_is_read_the_way_the_coverage_check_reads_it(self):
        app = App({'src/features/live/live_strings.dart': LIVE})
        self.addCleanup(app.tmp.cleanup)
        with open(os.path.join(app.lib, 'src', 'features', 'live', 'use.dart'), 'wb') as f:
            f.write(b"// caf\xe9\nWidget w() => Text(LiveStrings.follow.tr());\n")
        self.assertEqual(app.keys(), ['Follow'])

    def test_a_generated_file_is_not_read(self):
        keys = self.live('Widget w() => Text(LiveStrings.never.tr());',
                         **{'src/features/live/live.g.dart': 'final a = LiveStrings.mute.tr();',
                            'src/features/live/live.freezed.dart': 'final a = LiveStrings.unMute.tr();'})
        self.assertEqual(keys, ['Never shown'])

    # What a Strings class declares is read from its code: a declaration in a comment is none, and the class ends at its own brace.

    def hello(self, body):
        """The keys of a lib whose HelloStrings holds [body] and whose code translates HelloStrings.hello."""
        return self.keys({'src/features/hello/hello_strings.dart': 'class HelloStrings {\n' + body + '\n}\n',
                          'src/features/hello/use.dart': 'Widget w() => Text(HelloStrings.hello.tr());'})

    def test_a_commented_out_copy_of_the_declaration_does_not_replace_it(self):
        self.assertEqual(self.hello("  static const String hello = 'Hello';\n  // static const String hello = 'Old hello';"), ['Hello'])

    def test_the_same_with_a_block_comment(self):
        self.assertEqual(self.hello("  static const String hello = 'Hello';\n  /* static const String hello = 'Old hello'; */"), ['Hello'])

    def test_a_member_declared_only_in_a_comment_is_no_member(self):
        # lib/src/features/lucky_box/lucky_box_strings.dart has `// static const String hardLuck = "Hard Luck";`
        self.assertEqual(self.hello("  // static const String hello = 'Gone';"), [])

    def test_a_comment_between_two_literals_of_one_text(self):
        keys = self.hello("  static const String hello = 'Hello '\n      // don't break the line\n      'world';")
        self.assertEqual(keys, ['Hello world'])

    def test_a_semicolon_in_a_comment_does_not_end_the_declaration(self):
        self.assertEqual(self.hello("  static const String hello = 'Hello ' // one; two\n      'world';"), ['Hello world'])

    def test_the_string_manager_file_is_read_the_same_way(self):
        manager = SM.replace("  static const String boxName", "  // static const String hello = 'Old hello';\n  static const String boxName")
        self.assertEqual(self.keys({'string_manager.dart': manager, 'use.dart': 'Text(StringManager.hello.tr());'}), ['Hello'])

    def test_a_string_manager_file_with_no_class_around_its_declarations(self):
        bare = "static const String hello = 'Hello';\n// static const String hello = 'Old hello';\n"
        self.assertEqual(self.keys({'string_manager.dart': bare, 'use.dart': 'Text(StringManager.hello.tr());'}), ['Hello'])

    def test_a_map_constant_is_not_a_key(self):
        text = "abstract final class MapStrings {\n  static const labels = {'a': 'Alpha text', 'b': 'Beta text'};\n}\n"
        keys = self.keys({'src/features/m/map_strings.dart': text,
                          'src/features/m/use.dart': 'Widget w() => Text(MapStrings.labels.tr());'})
        self.assertEqual(keys, [])

    def test_a_commented_out_alias_is_no_alias(self):
        # `shout` is declared nowhere, so LiveStrings.shout has no key; the alias in the comment would give it Follow's
        body = LIVE.replace("  static const String shout", "  // static const String shout2 = LiveStrings.mute;\n  static const String shout")
        keys = self.keys({'src/features/live/live_strings.dart': body, 'src/features/live/use.dart': 'Widget w() => Text(LiveStrings.shout2.tr());'})
        self.assertEqual(keys, [])

    def test_a_brace_in_a_comment_does_not_end_the_class_early(self):
        # `never` is translated in this file (the field of another class): its declaration, inside LiveStrings, is no read of it
        text = LIVE.replace("  static const String never", "  // a stray }\n  static const String never")
        self.assertEqual(self.keys({'src/features/live/live_strings.dart': text + 'Widget w(Item item) => Text(item.never.tr());'}), [])

    def test_a_brace_in_a_comment_does_not_keep_the_class_open(self):
        text = LIVE.replace("  static const String never", "  /* an open { */\n  static const String never")
        self.assertEqual(self.keys({'src/features/live/live_strings.dart': text + "final t = 'Plain words here'.tr();"}),
                         ['Plain words here'])

    def test_the_string_manager_class_in_a_file_of_another_name(self):
        text = "class StringManager {\n  // a stray }\n  static const String never = 'Never shown';\n}\nWidget w(Item item) => Text(item.never.tr());\n"
        self.assertEqual(self.keys({'src/core/other_manager.dart': text}), [])

    def test_a_literal_after_the_class_is_a_read_and_a_literal_inside_it_is_not(self):
        # a method (braces in the braces of the class), a declaration after it, then code of the file's own
        text = ("class XStrings {\n  static const String a = 'A text';\n  static String b(int n) { return '$n items'; }\n"
                "  static const String never = 'Never shown';\n}\n"
                "final t = 'Plain words here'.tr();\nWidget w(Item item) => Text(item.never.tr());\n")
        self.assertEqual(self.keys({'src/features/x/x_strings.dart': text}), ['Plain words here'])


class Export(unittest.TestCase):
    def setUp(self):
        self.app = App({'string_manager.dart': SM, 'use.dart': 'StringManager.hello.tr();'})
        self.addCleanup(self.app.tmp.cleanup)

    def read(self, name):
        with open(os.path.join(self.app.out, name), encoding='utf-8') as f:
            return f.read()

    def test_writes_the_key_list_and_no_language_file(self):
        self.assertEqual(self.app.export(), 1)
        self.assertEqual(json.loads(self.read('keys.json')),
                         {'version': 1, 'source': 'app', 'keys': ['Hello']})
        self.assertEqual(os.listdir(self.app.out), ['keys.json'])

    def test_an_unknown_escape_is_the_character_itself(self):
        # Dart has no \0: '\0' is the string "0".
        self.assertEqual(ex.literal_runs(r"'a\0b'"), ['a0b'])

    def test_a_folder_with_language_files_is_refused(self):
        os.makedirs(self.app.out)
        with open(os.path.join(self.app.out, 'fr.json'), 'w', encoding='utf-8') as f:
            f.write('{}')
        with self.assertRaisesRegex(ValueError, 'empty folder'):
            self.app.export()
        self.assertFalse(os.path.exists(os.path.join(self.app.out, 'keys.json')))

    def test_exporting_twice_into_the_same_folder_works(self):
        self.app.export()
        self.app.export()
        self.assertEqual(sorted(os.listdir(self.app.out)), ['keys.json'])

    def test_the_app_has_no_language_file_to_read(self):
        # the app ships no translation file: nothing may bring one back through this tool
        self.assertFalse(hasattr(ex, 'load_languages'))
        self.assertFalse(hasattr(ex, 'feature_parts'))


class RealApp(unittest.TestCase):
    def test_the_real_app_exports_sorted_unique_keys(self):
        with tempfile.TemporaryDirectory() as out:
            key_count = ex.export(out)
            with open(os.path.join(out, 'keys.json'), encoding='utf-8') as f:
                keys = json.load(f)['keys']
            self.assertGreater(key_count, 0)
            self.assertEqual(len(keys), key_count)
            self.assertEqual(keys, sorted(set(keys)))
            self.assertEqual(os.listdir(out), ['keys.json'])

    def test_every_key_the_coverage_check_looks_up_is_exported(self):
        # keys.json is the server's list of what the app asks for: a key the coverage tool demands Arabic for, and that is missing
        # here, never reaches the server unless somebody types it in
        import i18n_coverage as ic
        with tempfile.TemporaryDirectory() as tmp:
            os.makedirs(os.path.join(tmp, 'database', 'i18n', 'app'))
            with open(os.path.join(tmp, 'database', 'i18n', 'app', 'ar.json'), 'w', encoding='utf-8') as f:
                f.write('{}')
            ctx = ic.Ctx(tmp)
            reader = ctx.key_reads()
            looked_up = {r.key for p in ctx.lib for r in reader.of(p).reads}
            ex.export(os.path.join(tmp, 'out'))
            with open(os.path.join(tmp, 'out', 'keys.json'), encoding='utf-8') as f:
                exported = set(json.load(f)['keys'])
            missing = sorted(looked_up - exported)
            self.assertEqual(missing[:8], [], '%d keys the code looks up are not in keys.json' % len(missing))
            # the export adds only what coverage exempts: a text made of glossary terms (ID, URL, a product name)
            extra = sorted(k for k in exported - looked_up if not ctx.only_kept(k))
            self.assertEqual(extra[:8], [], '%d keys are exported that no code reads' % len(extra))


class Help(unittest.TestCase):
    def test_help_prints_and_writes_nothing(self):
        import subprocess
        tool = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'export_i18n_keys.py')
        with tempfile.TemporaryDirectory() as tmp:
            r = subprocess.run([sys.executable, '-I', tool, '--help'], cwd=tmp, capture_output=True, text=True)
            self.assertEqual(r.returncode, 0)
            self.assertIn('export_i18n_keys.py <out_dir>', r.stdout)
            self.assertEqual(os.listdir(tmp), [])


if __name__ == '__main__':
    unittest.main()
