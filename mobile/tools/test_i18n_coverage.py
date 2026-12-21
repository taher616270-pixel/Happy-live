"""Tests for tools/i18n_coverage.py: python tools/test_i18n_coverage.py

Each test builds a small app (lib/src/...) and a small server (database/i18n/app/ar.json) in a temp folder, points the tool at them and
reads what it reports. The Dart is written the way lib writes it."""
import json
import os
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import ui_kit_guard as kit  # noqa: E402
import i18n_coverage as ic  # noqa: E402

LIVE_STRINGS = '''abstract final class LiveStrings {
  static const String muteUser = "Mute User";
  static const String unMuteUser = "UnMute User";
  static const String follow = "Follow";
  static const String live = "Live";
}
'''


class App:
    """A temp app and a temp server; the tool's roots are pointed at them while the block runs."""

    def __init__(self, files, arabic=None, modules=None):
        """[files] the app (path under lib/src -> Dart); [arabic] the server's base ar.json; [modules] {name: ar.json} of server modules."""
        self.files, self.arabic, self.modules = files, arabic or {}, modules or {}

    def __enter__(self):
        self.tmp = tempfile.TemporaryDirectory()
        base = Path(self.tmp.name)
        self.root, self.server = base / "app", base / "server"
        for rel, text in self.files.items():
            path = self.root / "lib" / "src" / rel
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_text(text, encoding="utf-8")
        ar = self.server / "database" / "i18n" / "app"
        ar.mkdir(parents=True)
        (ar / "ar.json").write_text(json.dumps(self.arabic, ensure_ascii=False), encoding="utf-8")
        for name, data in self.modules.items():
            module = self.server / "Modules" / name / "Resources" / "i18n" / "app"
            module.mkdir(parents=True)
            (module / "ar.json").write_text(json.dumps(data, ensure_ascii=False), encoding="utf-8")
        self.saved = (kit.ROOT, kit.SRC, kit.KIT, ic.ROOT, ic.SRC)
        kit.ROOT, kit.SRC = self.root, self.root / "lib" / "src"
        kit.KIT = kit.SRC / "core" / "ui"
        ic.ROOT, ic.SRC = kit.ROOT, kit.SRC
        try:
            self.ctx = ic.Ctx(str(self.server))
        except BaseException:
            self.__exit__()
            raise
        return self

    def __exit__(self, *exc):
        kit.ROOT, kit.SRC, kit.KIT, ic.ROOT, ic.SRC = self.saved
        self.tmp.cleanup()

    def found(self, rule="missing_ar"):
        """The keys the tool reports as having no Arabic on the server."""
        files = list(kit.dart_files(kit.ROOT / "lib"))
        prefix = "no Arabic on the server for key: "
        return sorted(m[len(prefix):] for _, _, r, m in ic.scan(self.ctx, files) if r == rule and m.startswith(prefix))


def missing(*keys):
    return sorted(keys)


class Blindness(unittest.TestCase):
    """The old reading saw `Strings.member.tr()` and a member handed straight to a text argument, nothing else."""

    def test_a_member_in_a_ternary_is_checked_against_the_server(self):
        # live_profile_permission_menu.dart:187-190
        menu = """
Widget item(bool isTargetMuted) => ListTileBody(
  icon: LiveAssets.muteUser,
  title: (isTargetMuted
          ? LiveStrings.unMuteUser
          : LiveStrings.muteUser)
      .tr(),
);"""
        with App({"features/live/live_strings.dart": LIVE_STRINGS, "features/live/menu.dart": menu}) as app:
            self.assertEqual(app.found(), missing("Mute User", "UnMute User"))

    def test_only_the_member_without_arabic_is_reported(self):
        menu = "Widget item(bool m) => Text((m ? LiveStrings.unMuteUser : LiveStrings.muteUser).tr());"
        with App({"features/live/live_strings.dart": LIVE_STRINGS, "features/live/menu.dart": menu}, {"Mute User": "كتم"}) as app:
            self.assertEqual(app.found(), missing("UnMute User"))

    def test_a_coalesce_before_tr(self):
        with App({"features/live/live_strings.dart": LIVE_STRINGS,
                  "features/live/page.dart": "Widget w(String? t) => Text((t ?? LiveStrings.follow).tr());"}) as app:
            self.assertEqual(app.found(), missing("Follow"))

    def test_a_variable_that_is_translated_later(self):
        page = """
Widget w(bool x) {
  final label = x ? LiveStrings.follow : LiveStrings.live;
  return Text(label.tr());
}"""
        with App({"features/live/live_strings.dart": LIVE_STRINGS, "features/live/page.dart": page}) as app:
            self.assertEqual(app.found(), missing("Follow", "Live"))

    def test_a_constant_handed_to_a_widget_that_translates_it_inside(self):
        chip = ("class AppChip extends StatelessWidget { const AppChip({required this.heading}); final String heading;"
                " Widget build(BuildContext c) => Text(heading.tr()); }")
        page = "Widget w() => AppChip(heading: LiveStrings.follow);"
        with App({"features/live/live_strings.dart": LIVE_STRINGS, "core/ui/app_chip.dart": chip, "features/live/page.dart": page}) as app:
            self.assertEqual(app.found(), missing("Follow"))

    def test_a_constant_in_a_list_whose_field_is_translated_elsewhere(self):
        tabs = ("enum LiveTab { chat(1, LiveStrings.live), me(2, LiveStrings.follow);"
                " const LiveTab(this.index, this.titleKey); final int index; final String titleKey; }"
                " Widget w(LiveTab t) => Text(t.titleKey.tr());")
        with App({"features/live/live_strings.dart": LIVE_STRINGS, "features/live/tabs.dart": tabs}) as app:
            self.assertEqual(app.found(), missing("Follow", "Live"))


class StillSeen(unittest.TestCase):
    def test_the_old_shapes_are_still_checked(self):
        page = """
Widget w() => Column(children: [
  Text(LiveStrings.follow.tr()),
  TextWidget(LiveStrings.live),
]);"""
        with App({"features/live/live_strings.dart": LIVE_STRINGS, "features/live/page.dart": page}) as app:
            self.assertEqual(app.found(), missing("Follow", "Live"))

    def test_a_key_with_arabic_is_not_reported(self):
        page = "Widget w(bool x) => Text((x ? LiveStrings.follow : LiveStrings.live).tr());"
        with App({"features/live/live_strings.dart": LIVE_STRINGS, "features/live/page.dart": page},
                 {"Follow": "تابع", "Live": "مباشر"}) as app:
            self.assertEqual(app.found(), [])

    def test_commented_out_code_is_not_a_read(self):
        page = "// Text(LiveStrings.follow.tr());\n/* Text((a ? LiveStrings.live : LiveStrings.muteUser).tr()); */\n"
        with App({"features/live/live_strings.dart": LIVE_STRINGS, "features/live/page.dart": page}) as app:
            self.assertEqual(app.found(), [])

    def test_a_literal_that_is_hardcoded_text_is_not_also_asked_of_the_server(self):
        # `title` is translated in this file, so the literal given to it is a key as well: one finding, the one that says what to fix
        page = ("class Item { const Item({this.title}); final String? title; }\n"
                "Widget w(Item item) => Text(item.title!.tr());\nfinal i = Item(title: 'Some plain words');\n")
        with App({"features/live/page.dart": page}) as app:
            files = list(kit.dart_files(kit.ROOT / "lib"))
            self.assertEqual([rule for _, _, rule, _ in ic.scan(app.ctx, files)], ["raw_text"])

    def test_a_literal_made_of_glossary_terms_is_not_hardcoded_text(self):
        with App({"features/live/page.dart": "Widget w() => Row(children: [Text('ID'), Text('App Go')]);"}) as app:
            self.assertEqual(ic.scan(app.ctx, list(kit.dart_files(kit.ROOT / "lib"))), [])

    def test_an_arabic_value_that_is_a_glossary_term_counts_as_translated(self):
        # "ID" is the same word in Arabic: the server holds it as it is, and that is a translation; plain English is not
        strings = "abstract final class IdStrings {\n  static const String idLabel = 'ID';\n  static const String other = 'Other thing';\n}\n"
        page = "Widget w() => Column(children: [Text(IdStrings.idLabel.tr()), Text(IdStrings.other.tr())]);"
        with App({"features/id/id_strings.dart": strings, "features/id/page.dart": page},
                 {"ID": "ID", "Other thing": "Other thing"}) as app:
            self.assertEqual(app.found(), missing("Other thing"))

    def test_a_blank_value_in_one_server_file_does_not_hide_the_one_written_in_another(self):
        # the base file is read last and wins, except with a blank value (tools/i18n_coverage.py load_ar)
        with App({"features/live/live_strings.dart": LIVE_STRINGS, "features/live/page.dart": "Widget w() => Text(LiveStrings.follow.tr());"},
                 {"Follow": "   "}, modules={"Live": {"Follow": "تابع"}}) as app:
            self.assertEqual(app.found(), [])


class Declarations(unittest.TestCase):
    """A declaration in a comment is none: the key asked of the server is the one the code declares."""

    def test_a_commented_out_copy_of_a_declaration_does_not_change_the_key_that_is_asked_for(self):
        strings = "abstract final class LiveStrings {\n  static const String follow = 'Follow';\n  // static const String follow = 'Old follow';\n}\n"
        with App({"features/live/live_strings.dart": strings,
                  "features/live/page.dart": "Widget w() => Text(LiveStrings.follow.tr());"}) as app:
            self.assertEqual(app.found(), missing("Follow"))

    def test_a_brace_in_a_comment_does_not_end_the_strings_class_of_a_file_outside_the_scan(self):
        # spans_of() answers for a file the tool did not read at the start (a generated one): the same blanked text
        strings = "class XStrings {\n  // a stray }\n  static const String a = 'A text here';\n}\nconst tail = 1;\n"
        with App({"features/x/x_strings.g.dart": strings}) as app:
            path = kit.SRC / "features" / "x" / "x_strings.g.dart"
            self.assertNotIn(path, app.ctx.lib)
            self.assertEqual(app.ctx.spans_of(path), [(0, strings.index("}\nconst tail") + 1)])


class Unseen(unittest.TestCase):
    def test_a_member_that_reaches_no_translator_is_listed_not_flagged(self):
        page = "void f(BuildContext c) { AppToast.error(c, LiveStrings.follow); }"
        with App({"features/live/live_strings.dart": LIVE_STRINGS, "features/live/page.dart": page}) as app:
            self.assertEqual(app.found(), [])
            files = list(kit.dart_files(kit.ROOT / "lib"))
            unproven, dynamic = ic.unseen(app.ctx, files)
            self.assertEqual([(u[2], u[3]) for u in unproven], [("Follow", "argument 2 of error() is never translated")])
            self.assertEqual(dynamic, [])

    def test_a_key_built_at_run_time_is_listed(self):
        page = "Widget w(String name) => Text('Hello $name today'.tr());"
        with App({"features/live/live_strings.dart": LIVE_STRINGS, "features/live/page.dart": page}) as app:
            files = list(kit.dart_files(kit.ROOT / "lib"))
            self.assertEqual(len(ic.unseen(app.ctx, files)[1]), 1)


if __name__ == "__main__":
    unittest.main()
