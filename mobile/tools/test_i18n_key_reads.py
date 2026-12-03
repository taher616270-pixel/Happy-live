"""Tests for tools/i18n_key_reads.py: python -m unittest tools/test_i18n_key_reads.py

Every test writes the Dart the way lib really writes it (the shapes were found in lib, not invented) and asks which keys the reading
sees, in which form."""
import os
import sys
import unittest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import i18n_key_reads as kr  # noqa: E402

MEMBERS = {
    ("S", "muteUser"): ["Mute User"], ("S", "unMuteUser"): ["UnMute User"],
    ("S", "a"): ["Alpha text"], ("S", "b"): ["Beta text"], ("S", "c"): ["Gamma text"], ("S", "d"): ["Delta text"],
    ("S", "font"): ["AppFont"], ("S", "android"): ["Android"],
}


def build(sources, members=None, **kw):
    if isinstance(sources, str):
        sources = {"a.dart": sources}
    return kr.KeyReads(members or MEMBERS, sources, **kw)


def forms(reader, path="a.dart"):
    return sorted((r.key, r.form) for r in reader.of(path).reads)


def keys(reader, path="a.dart"):
    return sorted(r.key for r in reader.of(path).reads)


class Ternary(unittest.TestCase):
    def test_the_member_of_a_ternary_that_is_translated(self):
        # live_profile_permission_menu.dart:187: the shape the old reading was blind to
        r = build("""
Widget item(bool isTargetMuted) => ListTileBody(
  title: (isTargetMuted
          ? S.unMuteUser
          : S.muteUser)
      .tr(),
);""")
        self.assertEqual(forms(r), [("Mute User", "ternary"), ("UnMute User", "ternary")])

    def test_a_ternary_inside_a_widget_argument(self):
        r = build("Widget w(bool x) => TextWidget((x ? S.a : S.b).tr(), style: s);")
        self.assertEqual(keys(r), ["Alpha text", "Beta text"])

    def test_the_condition_is_not_a_branch(self):
        r = build("""
final t = (isMuted ? S.a : S.b).tr();
final u = Chip(isMuted: S.c);""")
        self.assertEqual(keys(r), ["Alpha text", "Beta text"])  # S.c goes to `isMuted:`, a name nothing translates
        self.assertNotIn("isMuted", r.facts.names)

    def test_a_nested_ternary_and_a_coalesce(self):
        r = build("final t = (x ? S.a : y ? S.b : name ?? S.c).tr();")
        self.assertEqual(forms(r), [("Alpha text", "ternary"), ("Beta text", "ternary"), ("Gamma text", "coalesce")])

    def test_a_ternary_in_the_branch_of_a_ternary(self):
        r = build("final t = (x ? (y ? S.a : S.b) : S.c).tr();")
        self.assertEqual(keys(r), ["Alpha text", "Beta text", "Gamma text"])

    def test_a_ternary_that_is_not_translated_is_not_a_read(self):
        r = build("final t = x ? S.a : S.b;")
        self.assertEqual(keys(r), [])


class Coalesce(unittest.TestCase):
    def test_coalesce_before_tr(self):
        r = build("final t = (title ?? S.a).tr();")
        self.assertEqual(forms(r), [("Alpha text", "coalesce")])

    def test_the_free_function_tr(self):
        r = build("final t = tr(title ?? S.a);")
        self.assertEqual(forms(r), [("Alpha text", "coalesce")])


class Assigned(unittest.TestCase):
    def test_a_local_variable_translated_later(self):
        r = build("""
Widget w() {
  final label = x ? S.a : S.b;
  return Text(label.tr());
}""")
        self.assertEqual(forms(r), [("Alpha text", "ternary+assigned:label"), ("Beta text", "ternary+assigned:label")])

    def test_a_parameter_default(self):
        r = build("""
class Bar { const Bar({this.hint = S.a}); final String hint; Widget build() => Text(hint.tr()); }""")
        self.assertEqual(forms(r), [("Alpha text", "assigned:hint")])

    def test_a_getter_with_an_arrow(self):
        r = build("""
class V { String get heading => big ? S.a : S.b; Widget w() => Text(heading.tr()); }""")
        self.assertEqual(keys(r), ["Alpha text", "Beta text"])

    def test_a_function_that_returns_members(self):
        r = build("""
String reason(int c) { if (c == 1) return S.a; return S.b; }
Widget w() => Text(reason(1).tr());""")
        self.assertEqual(forms(r), [("Alpha text", "return:reason"), ("Beta text", "return:reason")])

    def test_a_function_whose_result_is_stored_in_a_translated_name_in_another_file(self):
        r = build({"a.dart": "String labelOf(String t) => switch (t) { 'x' => S.a, _ => S.b };",
                   "b.dart": "Widget w() { final key = labelOf('x'); return Text(key.tr()); }"})
        self.assertEqual(keys(r), ["Alpha text", "Beta text"])

    def test_a_function_that_is_translated_only_through_another_function(self):
        # fy() is translated where it is used; ga() flows into fy(), so it is known to be translated one round of the search later
        r = build("""
String ga() => S.c;
String fy(bool x) { if (x) return S.b; return ga(); }
Widget w() { final k = fy(true); return Text(k.tr()); }""")
        self.assertEqual(forms(r), [("Beta text", "return:fy"), ("Gamma text", "assigned:ga")])

    def test_a_switch_arm(self):
        r = build("""
class M {
  static String title(String? p) => switch (p) {
        'daily' => S.a,
        'weekly' => S.b,
        _ => S.c,
      };
  Widget w() => TextWidget((big ? S.d : title(p)).tr());
}""")
        self.assertEqual(keys(r), ["Alpha text", "Beta text", "Delta text", "Gamma text"])

    def test_a_record_taken_apart_by_a_pattern(self):
        r = build("""
String size(int n) {
  final (number, unit) = n < 1024 ? ('$n', S.a) : ('${n ~/ 1024}', S.b);
  return '$number ${unit.tr()}';
}""")
        self.assertEqual(forms(r), [("Alpha text", "element:$2"), ("Beta text", "element:$2")])

    def test_a_record_taken_apart_in_a_for_loop(self):
        r = build("""
List<Widget> rows() {
  final entries = <(String, Uri?)>[(S.a, one), (S.b, two)];
  return [for (final (title, uri) in entries) if (uri != null) Btn(label: title.tr())];
}""")
        self.assertEqual(keys(r), ["Alpha text", "Beta text"])


class Arguments(unittest.TestCase):
    def test_a_member_handed_to_a_widget_that_translates_its_parameter(self):
        r = build({"chip.dart": "class AppChip extends StatelessWidget { const AppChip({required this.label}); final String label;"
                                " Widget build(BuildContext c) => Text(label.tr()); }",
                   "page.dart": "Widget w() => AppChip(label: S.a);"})
        self.assertEqual([(x.key, x.form) for x in r.of("page.dart").reads], [("Alpha text", "argument:label")])

    def test_a_positional_argument_of_a_widget_that_translates(self):
        r = build({"tw.dart": "class TextWidget extends StatelessWidget { const TextWidget(this.text, {this.style}); final String text;"
                              " Widget build(BuildContext c) => Text(tr(text)); }",
                   "page.dart": "Widget w() => TextWidget(S.a, style: s);"})
        self.assertEqual([(x.key, x.form) for x in r.of("page.dart").reads], [("Alpha text", "argument:TextWidget")])

    def test_a_widget_that_hands_the_parameter_on(self):
        # AppAsyncView(subTitle:) -> AppEmptyState(text: subTitle) -> tr(text)
        r = build({"empty.dart": "class AppEmptyState { const AppEmptyState({this.text}); final String? text;"
                                 " Widget build() => Text(tr(text)); }",
                   "view.dart": "class AppAsyncView { const AppAsyncView({this.subTitle}); final String? subTitle;"
                                " Widget build() => AppEmptyState(text: subTitle); }",
                   "page.dart": "Widget w() => AppAsyncView(subTitle: S.a);"})
        self.assertEqual(keys(r, "page.dart"), ["Alpha text"])

    def test_the_first_argument_of_a_call_is_shown(self):
        # the old reading counted it; so does this one, as `shown`
        r = build("Widget w() => FancyLabel(S.a);")
        self.assertEqual(forms(r), [("Alpha text", "argument:FancyLabel")])

    def test_a_text_argument_name_is_shown(self):
        r = build("Widget w() => Thing(count: 1, title: S.a);")
        self.assertEqual(forms(r), [("Alpha text", "argument:title")])

    def test_an_argument_of_an_unknown_name_is_not_a_read(self):
        r = build("Widget w() => Thing(count: 1, other: S.a);")
        self.assertEqual(keys(r), [])
        self.assertEqual([u.key for u in r.of("a.dart").unproven], ["Alpha text"])

    def test_a_font_name_and_a_comparison_are_not_listed_as_unproven(self):
        r = build("Widget w(p) => Thing(fontFamily: S.font, on: p == S.android);")
        self.assertEqual(keys(r), [])
        self.assertEqual(r.of("a.dart").unproven, [])

    def test_a_toast_that_gets_the_key_untranslated_is_unproven(self):
        # AppToast.error(context, key): "message arrives already translated", so the English reaches the screen
        r = build("void f(BuildContext c) { AppToast.error(c, S.a); }")
        self.assertEqual(keys(r), [])
        self.assertEqual([(u.key, u.why) for u in r.of("a.dart").unproven], [("Alpha text", "argument 2 of error() is never translated")])

    def test_a_name_that_is_translated_after_a_bang_is_learnt(self):
        # `heading` is not one of the argument names that are shown anyway: only the .tr() on it makes the member a read
        r = build({"use.dart": "Widget w(Item i) => Text(i.heading!.tr());", "item.dart": "final i = Item(heading: S.a);"})
        self.assertEqual(forms(r, "item.dart"), [("Alpha text", "argument:heading")])

    def test_id_is_not_a_text_name(self):
        r = build("""
final t = (mode.displayName ?? mode.id).tr();
final e = Entry(id: S.a);""")
        self.assertEqual(keys(r), [])


class Elements(unittest.TestCase):
    def test_an_enum_constant_whose_field_is_translated_elsewhere(self):
        r = build({"tab.dart": "enum Tab { home(S.a), me(S.b); const Tab(this.titleKey); final String titleKey; }",
                   "bar.dart": "Widget w(Tab tab) => Text(tab.titleKey.tr());"})
        self.assertEqual(keys(r, "tab.dart"), ["Alpha text", "Beta text"])

    def test_a_map_written_with_string_keys(self):
        r = build({"entry.dart": "final e = PlaceEntry(id: 'x', data: {'titleKey': S.a, 'builder': build});",
                   "use.dart": "Widget w(PlaceEntry p) => Text(p.data['titleKey'].tr());"})
        self.assertEqual(forms(r, "entry.dart"), [("Alpha text", "element:titleKey")])

    def test_a_list_whose_items_are_translated_by_index(self):
        r = build("""
class T { static const tabs = [S.a, S.b]; Widget w(int i) => Text(tabs[i].tr()); }""")
        self.assertEqual(forms(r), [("Alpha text", "element+assigned:tabs"), ("Beta text", "element+assigned:tabs")])

    def test_a_record_with_named_fields(self):
        r = build("""
List<({String label, String? op})> actions() => [(label: S.a, op: 'a'), (label: S.b, op: 'b')];
Widget w(({String label, String? op}) action) => Btn(label: action.label.tr());""")
        self.assertEqual(keys(r), ["Alpha text", "Beta text"])

    def test_a_record_with_positional_fields_read_by_dollar(self):
        r = build("""
final perms = [(muteUsers, S.a, Icons.volume_off), (playMusic, S.b, Icons.music_note)];
Widget w(p) => Text(p.$2.tr());""")
        self.assertEqual(forms(r), [("Alpha text", "element:$2"), ("Beta text", "element:$2")])

    def test_a_const_map_keyed_by_an_enum_then_looked_up(self):
        r = build({"entry.dart": "final e = ProfileMenuEntry(titleKey: S.b, titleKeys: const {ProfileMenuSkin.classicCard: S.a});",
                   "slots.dart": "class ProfileMenuEntry { final Map<ProfileMenuSkin, String> titleKeys; final String titleKey;"
                                 " String titleIn(ProfileMenuSkin skin) => titleKeys[skin] ?? titleKey; }",
                   "menu.dart": "Widget w(e, skin) => Text(e.titleIn(skin).tr());"})
        self.assertEqual(keys(r, "entry.dart"), ["Alpha text", "Beta text"])

    def test_a_map_looked_up_by_a_server_value_and_shown(self):
        r = build({"s.dart": "abstract final class PayStrings { static const Map<String, String> labels = {'strip': S.a, 'opay': S.b}; }",
                   "page.dart": "Widget w(t) => TextWidget(PayStrings.labels[t] ?? t ?? '');",
                   "tw.dart": "class TextWidget { const TextWidget(this.text); final String text; Widget build() => Text(tr(text)); }"})
        self.assertEqual(keys(r, "s.dart"), ["Alpha text", "Beta text"])


class Interpolation(unittest.TestCase):
    def test_tr_inside_an_interpolation(self):
        r = build("""final s = '${S.a.tr()} ${n}';""")
        self.assertEqual(forms(r), [("Alpha text", "direct")])

    def test_a_member_interpolated_into_a_translated_widget_text(self):
        # TextWidget("${MomentStrings.publishedOn} ${date}") translates the whole composed string: the English reaches the screen
        r = build({"tw.dart": "class TextWidget { const TextWidget(this.text); final String text; Widget build() => Text(tr(text)); }",
                   "page.dart": 'Widget w() => TextWidget("${S.a} ${date}");'})
        self.assertEqual([(x.key, x.form) for x in r.of("page.dart").reads], [("Alpha text", "interpolated+argument:TextWidget")])

    def test_a_member_interpolated_into_an_id_is_not_a_read(self):
        r = build("""final line = RoomChatLine(id: 'game.${S.a}', feature: 'x');""")
        self.assertEqual(keys(r), [])

    def test_a_dollar_name_interpolation_keeps_its_region(self):
        r = build("""final s = 'Hello $name ${S.b.tr()}';""")
        self.assertEqual(keys(r), ["Beta text"])


class Literals(unittest.TestCase):
    def test_a_ternary_of_literals_before_tr(self):
        r = build("final t = (x ? 'Alpha literal' : 'Beta literal').tr();")
        self.assertEqual(forms(r), [("Alpha literal", "ternary"), ("Beta literal", "ternary")])

    def test_adjacent_literals_are_one_key(self):
        r = build("final t = ('A long ' 'sentence here').tr();")
        self.assertEqual(keys(r), ["A long sentence here"])

    def test_a_literal_in_a_log_call_is_not_a_read_even_when_message_is_a_translated_name(self):
        r = build({"a.dart": "void printLog(String message) {} void f() { printLog('Starting the initialization'); }",
                   "b.dart": "Widget w(s) => Text(s.message.tr());"})
        self.assertEqual(keys(r, "a.dart"), [])

    def test_a_literal_assigned_to_a_name_translated_in_the_same_file(self):
        r = build("final label = x ? 'Alpha literal' : 'Beta literal'; Widget w() => Text(label.tr());")
        self.assertEqual(keys(r), ["Alpha literal", "Beta literal"])

    def test_a_literal_field_of_a_value_class(self):
        # MomentWords(moment: "News", ...): the texts of a look, translated by the screens through MomentWords.of(..).moment.tr()
        r = build({"w.dart": 'class MomentWords { const MomentWords({required this.moment}); final String moment;'
                             ' static const news = MomentWords(moment: "Fresh news"); }',
                   "use.dart": "Widget w() => Text(MomentWords.of(id).moment.tr());"})
        self.assertEqual(keys(r, "w.dart"), ["Fresh news"])

    def test_a_key_built_at_run_time_is_dynamic(self):
        r = build("final t = 'Hello $name today'.tr();")
        self.assertEqual(keys(r), [])
        self.assertEqual(len(r.of("a.dart").dynamic), 1)
        self.assertIn("Hello", r.of("a.dart").dynamic[0].text)

    def test_escapes_in_a_literal_key_are_decoded(self):
        r = build(r"final t = 'Line one\nLine two\tdone, it\'s ok'.tr();")
        self.assertEqual(keys(r), ["Line one\nLine two\tdone, it's ok"])

    def test_the_brand_is_a_token_not_a_dynamic_key(self):
        r = build("final t = 'Welcome to $appName'.tr();")
        self.assertEqual(keys(r), ["Welcome to {appName}"])
        self.assertEqual(r.of("a.dart").dynamic, [])


class NotReads(unittest.TestCase):
    def test_comments_are_not_code(self):
        r = build("""
// final a = S.a.tr();
/* final b = S.b.tr();
   final c = (x ? S.c : S.d).tr(); */
final real = S.muteUser.tr();""")
        self.assertEqual(keys(r), ["Mute User"])

    def test_several_line_comments_in_a_row_are_all_comments(self):
        r = build("// first\n// second: final b = S.b.tr();\n// third\nfinal real = S.muteUser.tr();")
        self.assertEqual(keys(r), ["Mute User"])

    def test_a_block_comment_that_runs_to_the_end_of_the_file(self):
        r = build("final a = S.a.tr();\n/*\nfinal b = S.b.tr();\n")
        self.assertEqual(keys(r), ["Alpha text"])

    def test_a_comparison_is_not_a_read(self):
        r = build("bool f(p) => p == S.android;")
        self.assertEqual(keys(r), [])
        self.assertEqual(r.of("a.dart").unproven, [])

    def test_a_member_in_a_declaration_of_an_alias_is_ignored(self):
        text = "abstract final class P { static const String mine = S.a; }"
        r = build(text, ignore={"a.dart": [(0, len(text))]})
        self.assertEqual(r.of("a.dart").reads, [])
        self.assertEqual(r.of("a.dart").unproven, [])

    def test_a_literal_inside_the_strings_class_is_a_declaration_not_a_read(self):
        text = "abstract final class XStrings { static const String title = 'A title here'; } final label = 'x y z'; Widget w() => Text(title.tr());"
        r = build(text, skip={"a.dart": [(0, text.index("final label"))]})
        self.assertEqual(keys(r), [])

    def test_import_paths_are_not_literals(self):
        r = build("import 'package:x/Alpha text.dart'; final t = S.a.tr();")
        self.assertEqual(keys(r), ["Alpha text"])


class BlankComments(unittest.TestCase):
    """blank_comments: every comment becomes blanks and nothing else moves, so a regular expression over the result finds no
    commented-out declaration and an offset in it is an offset in the source."""

    def blanked(self, text):
        out = kr.blank_comments(text)
        self.assertEqual(len(out), len(text))
        self.assertEqual([i for i, c in enumerate(out) if c in "\r\n"], [i for i, c in enumerate(text) if c in "\r\n"])
        # what is code stays exactly where it was (a string keeps its place; its own text differs only by a comment in a `${}`)
        self.assertEqual([(t.kind, t.s, t.e, t.t if t.kind != "str" else None) for t in kr.tokenize(out)],
                         [(t.kind, t.s, t.e, t.t if t.kind != "str" else None) for t in kr.tokenize(text)])
        self.assertEqual(list(kr.comment_spans(out)), [])
        return out

    def test_a_line_comment_after_code(self):
        comment = "// static const String x = 'X';"
        out = self.blanked("final a = 1; " + comment + "\nfinal b = 2;\n")
        self.assertEqual(out, "final a = 1; " + " " * len(comment) + "\nfinal b = 2;\n")

    def test_a_doc_comment_and_a_comment_on_the_last_line_with_no_code_after_it(self):
        doc, last = "/// the title", "// the end: static const String y = 'Y';"
        out = self.blanked(doc + "\nfinal a = 1;\n" + last)
        self.assertEqual(out, " " * len(doc) + "\nfinal a = 1;\n" + " " * len(last))

    def test_several_comments_in_a_row(self):
        one, two, three = "// one: static const String a = 'A';", "/// two", "// three"
        out = self.blanked(one + "\n" + two + "\n" + three + "\nfinal b = 1;")
        self.assertEqual(out, " " * len(one) + "\n" + " " * len(two) + "\n" + " " * len(three) + "\nfinal b = 1;")

    def test_a_block_comment_over_several_lines_keeps_its_line_breaks(self):
        out = self.blanked("a /* one\n  two\n three */ b")
        self.assertEqual(out, "a " + " " * len("/* one") + "\n" + " " * len("  two") + "\n" + " " * len(" three */") + " b")

    def test_a_block_comment_inside_a_block_comment_is_one_comment(self):
        comment = "/* x /* y */ z */"
        self.assertEqual(self.blanked("a " + comment + " b"), "a " + " " * len(comment) + " b")

    def test_a_block_comment_that_never_ends_runs_to_the_end(self):
        self.assertEqual(self.blanked("a /* x\nb"), "a " + " " * len("/* x") + "\n ")

    def test_a_comment_in_the_code_of_an_interpolation(self):
        out = self.blanked("final s = 'a ${b /* c */ + d} e'; // f")
        self.assertEqual(out, "final s = 'a ${b " + " " * len("/* c */") + " + d} e'; " + " " * len("// f"))

    def test_slashes_in_the_text_of_a_string_are_no_comment(self):
        code = "final u = 'http://x.y/*not*/'; final r = r'//also not'; final v = \"/* no\"; "
        self.assertEqual(self.blanked(code + "// yes"), code + " " * len("// yes"))

    def test_crlf_line_breaks_stay(self):
        out = self.blanked("a // c\r\nb /* d\r\n e */\r\nc\r\n")
        self.assertEqual(out, "a " + " " * len("// c") + "\r\nb " + " " * len("/* d") + "\r\n" + " " * len(" e */") + "\r\nc\r\n")

    def test_a_text_without_a_comment_is_the_same_text(self):
        self.assertEqual(self.blanked("final a = 'x';\n"), "final a = 'x';\n")

    def test_the_real_shape_that_broke_a_declaration(self):
        # a literal, a comment with an apostrophe, a literal: they are one text for a regular expression only if the comment is gone
        out = self.blanked("static const String hello = 'Hello '\n    // don't break\n    'world';")
        self.assertNotIn("don't", out)
        self.assertIn("'Hello '", out)
        self.assertIn("'world';", out)


class Report(unittest.TestCase):
    def test_a_translated_name_that_nothing_writes_to_has_no_source(self):
        r = build("Widget w(state) => Text(state.message.tr()); Widget v() => Text(S.a.tr());")
        self.assertEqual([n for n, _, _ in r.without_source()], ["message"])

    def test_a_translated_name_that_a_member_is_written_to_has_a_source(self):
        r = build("Widget w(state) => Text(state.message.tr()); final s = State(message: S.a);")
        self.assertEqual(r.without_source(), [])


class Robust(unittest.TestCase):
    SRC = """
class W extends StatelessWidget {
  const W({this.t = S.a, super.key});
  final String t;
  Widget build(BuildContext c) => Column(children: [
    TextWidget((x ? S.a : S.b).tr()),
    ...[for (final (a, b) in rows) Chip(label: '${S.c.tr()} $a')],
    switch (n) { 1 => Text(S.d.tr()), _ => Text(tr(t ?? S.c)) },
  ]);
}
"""

    def test_a_file_cut_anywhere_never_raises(self):
        for cut in range(0, len(self.SRC), 3):
            r = build(self.SRC[:cut])
            r.of("a.dart")
            r.without_source()

    def test_a_file_with_a_hole_never_raises(self):
        for i in range(0, len(self.SRC), 7):
            r = build(self.SRC[:i] + self.SRC[i + 11:])
            r.of("a.dart")


class TextLike(unittest.TestCase):
    """What the reading takes for text a person reads when nothing proves that a member is translated (the exporter and the coverage
    tool share it)."""

    def test_sentences_and_capitalised_words_are_text(self):
        for s in ("Mute User", "Follow", "Add a comment (optional)", "{amount}$ will be deducted", "You can't challenge your own room"):
            self.assertTrue(kr.text_like(s), s)

    def test_arabic_is_text(self):
        self.assertTrue(kr.text_like("مرحبا"))
        self.assertTrue(kr.text_like("مرحبا", strict=False))

    def test_ids_routes_paths_and_formats_are_not_text(self):
        for s in ("users_box", "live_room", "tabs.title", "yyyy-MM-dd", "/live/room", "#ff0000", "assets/images/a.png", "https://x.y",
                  "icon.svg", "ALL_CAPS", "HH:mm"):
            self.assertFalse(kr.text_like(s), s)

    def test_without_a_letter_it_is_not_text(self):
        for s in ("", "12345", "$name", "${a.b}", " - "):
            self.assertFalse(kr.text_like(s), s)
            self.assertFalse(kr.text_like(s, strict=False), s)

    def test_not_strict_takes_anything_with_a_letter(self):
        for s in ("users_box", "/live/room", "ALL_CAPS"):
            self.assertTrue(kr.text_like(s, strict=False), s)


if __name__ == "__main__":
    unittest.main()
