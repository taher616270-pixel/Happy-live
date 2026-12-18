"""Tests for tools/i18n_coverage.py: python tools/test_i18n_coverage.py

Each test builds a small app (lib/src/...) and a small server (database/i18n/app/ar.json) in a temp folder, points the tool at them and
reads what it reports. The Dart is written the way lib writes it."""
import contextlib
import io
import json
import os
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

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

    def __init__(self, files, arabic=None, modules=None, deps=None, elsewhere=None, how=None):
        """[files] the app (path under lib/src -> Dart); [arabic] the server's base ar.json; [modules] {name: ar.json} of server modules."""
        self.files, self.arabic, self.modules, self.deps = files, arabic or {}, modules or {}, deps or {}
        self.elsewhere, self.how = elsewhere or {}, how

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
        self.roots = []
        # the CI lays the repos it installs at ../deps/<name> (app/ and server/ side by side); a repo anywhere else is named by --feature-root or I18N_FEATURE_ROOTS
        for where, group in (("deps", self.deps), ("elsewhere", self.elsewhere)):
            for name, (ids, data) in group.items():
                repo = base / where / name
                self.roots.append(str(repo))
                for i in ids:
                    (repo / "app" / "lib" / "src" / "features" / i).mkdir(parents=True)
                ar_dir = repo / "server" / "Resources" / "i18n" / "app"
                ar_dir.mkdir(parents=True)
                (ar_dir / "ar.json").write_text(json.dumps(data, ensure_ascii=False), encoding="utf-8")
        self.saved = (kit.ROOT, kit.SRC, kit.KIT, ic.ROOT, ic.SRC)
        kit.ROOT, kit.SRC = self.root, self.root / "lib" / "src"
        kit.KIT = kit.SRC / "core" / "ui"
        ic.ROOT, ic.SRC = kit.ROOT, kit.SRC
        try:
            self.env = os.environ.get("I18N_FEATURE_ROOTS")
            if self.how == "env":
                os.environ["I18N_FEATURE_ROOTS"] = os.pathsep.join(str(Path(r)) for r in self.roots if "elsewhere" in r)
            self.ctx = ic.Ctx(str(self.server), [r for r in self.roots if "elsewhere" in r] if self.how == "flag" else ())
        except BaseException:
            self.__exit__()
            raise
        return self

    def __exit__(self, *exc):
        kit.ROOT, kit.SRC, kit.KIT, ic.ROOT, ic.SRC = self.saved
        if getattr(self, "env", None) is None:
            os.environ.pop("I18N_FEATURE_ROOTS", None)
        else:
            os.environ["I18N_FEATURE_ROOTS"] = self.env
        self.tmp.cleanup()

    def found(self, rule="missing_ar"):
        """The keys the tool reports as having no Arabic on the server."""
        files = list(kit.dart_files(kit.ROOT / "lib"))
        prefix = "no Arabic on the server for key: "
        return sorted(m[len(prefix):] for _, _, r, m in ic.scan(self.ctx, files) if r == rule and m.startswith(prefix))


def missing(*keys):
    return sorted(keys)


class FeatureServers(unittest.TestCase):
    """The Arabic of an installed feature comes from that feature's own server/Resources/i18n/app/ar.json, besides the base server's."""

    LIVE = {"features/live/live_strings.dart": LIVE_STRINGS,
            "features/live/page.dart": "Widget w() => Column(children: [Text(LiveStrings.follow.tr()), Text(LiveStrings.live.tr())]);"}

    def test_a_key_in_the_ar_json_of_an_installed_feature_counts(self):
        with App(self.LIVE, {"Live": "بث"}, deps={"live": (["live"], {"Follow": "متابعة"})}) as app:
            self.assertEqual(app.found(), [])

    def test_the_same_key_is_missing_without_that_feature_server(self):
        with App(self.LIVE, {"Live": "بث"}) as app:
            self.assertEqual(app.found(), missing("Follow"))

    def test_a_feature_that_is_not_installed_is_not_read(self):
        with App(self.LIVE, {"Live": "بث"}, deps={"wallet": (["wallet"], {"Follow": "متابعة"})}) as app:
            self.assertEqual(app.found(), missing("Follow"), "its folder is not under lib/src/features, so its ar.json must not hide a missing key")

    def test_a_repo_named_by_the_flag_is_read(self):
        with App(self.LIVE, {"Live": "بث"}, elsewhere={"live": (["live"], {"Follow": "متابعة"})}, how="flag") as app:
            self.assertEqual(app.found(), [])

    def test_a_repo_named_by_the_environment_is_read(self):
        with App(self.LIVE, {"Live": "بث"}, elsewhere={"live": (["live"], {"Follow": "متابعة"})}, how="env") as app:
            self.assertEqual(app.found(), [])

    def test_a_repo_nobody_names_is_not_read(self):
        with App(self.LIVE, {"Live": "بث"}, elsewhere={"live": (["live"], {"Follow": "متابعة"})}) as app:
            self.assertEqual(app.found(), missing("Follow"))

    def test_a_repo_with_two_features_one_installed_reads_the_whole_server_file(self):
        with App(self.LIVE, {"Live": "بث"}, deps={"pair": (["live", "wallet"], {"Follow": "متابعة"})}) as app:
            self.assertEqual(app.found(), [], "the repo has one server file: when one of its features is installed it is read")

    def test_a_repo_with_no_app_folder_is_not_read(self):
        with App(self.LIVE, {"Live": "بث"}, deps={"naked": ([], {"Follow": "متابعة"})}) as app:
            self.assertEqual(app.found(), missing("Follow"))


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


class BackendSlugAnswer(unittest.TestCase):
    def _answer(self, slug, files):
        with App(files) as app, mock.patch.object(sys, "argv", ["i18n_coverage.py", "--server-repo", str(app.server), "--backend-slug", slug]):
            # main() sets the encoding of the real stdout
            out, err = io.TextIOWrapper(io.BytesIO(), encoding="utf-8"), io.StringIO()
            with contextlib.redirect_stdout(out), contextlib.redirect_stderr(err):
                code = ic.main()
            out.flush()
            return code, out.buffer.getvalue().decode("utf-8"), err.getvalue()

    def test_a_mapped_folder_that_is_not_in_the_checkout_is_refused(self):
        code, out, err = self._answer("chat", {"features/chats/page.dart": "const a = 1;"})
        self.assertNotEqual(code, 0)
        self.assertNotIn("covered", out)
        self.assertIn("features/messages", err)

    def test_a_folder_that_is_there_is_answered(self):
        code, out, _ = self._answer("live", {"features/live/page.dart": "final w = Text('Hello there');"})
        answer = json.loads(out)
        self.assertEqual((code, answer["covered"], len(answer["violations"])), (0, True, 1))


if __name__ == "__main__":
    unittest.main()
