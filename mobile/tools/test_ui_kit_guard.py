"""Tests for tools/ui_kit_guard.py: python3 -m unittest tools/test_ui_kit_guard.py

BACKEND_SLUGS and the feature repos must name the same slugs and folders. A feature the map does not name stops its signing at
"the app guard has no mapping for '<slug>'"; a folder that is not the feature's is never scanned, and the slug looks clean. The base repo
holds no feature, so the map is compared with tools/app_folders.json, the folders of every feature repo (tools/app_folders.py writes it)."""
import json
import os
import sys
import tempfile
import unittest
from unittest import mock
from pathlib import Path

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import app_folders  # noqa: E402
import ui_kit_guard as g  # noqa: E402

# Slugs in the map with no repo of their own. An old server still sends them as open switches, and a client build stops at a switch the map
# does not name (client-builds, scripts/check-server-features.py).
OLD_SWITCHES = {
    'games': 'now in games_utd, which holds the folder',
    'salary_withdrawal': 'the module is retired, it has no screen',
    'tribe_reward': 'the module is retired, it has no screen',
}


def repos():
    return json.loads((Path(__file__).resolve().parent / 'app_folders.json').read_text(encoding='utf-8'))


def within_reach(slug, repos):
    """The folders a signing checkout of [slug] holds: its own, and those of every feature it requires, directly or not."""
    seen, todo = set(), [slug]
    while todo:
        s = todo.pop()
        if s not in seen and s in repos:
            seen.add(s)
            todo += repos[s]['requires']
    return {f for s in seen for f in repos[s]['folders']}


def compare(mapping, repos, old=()):
    """What is wrong with the map, one line each."""
    everywhere = {f for r in repos.values() for f in r['folders']}
    out = [f'{s}: not in BACKEND_SLUGS' for s in repos if s not in mapping]
    for s, ids in mapping.items():
        if s not in repos and s not in old:
            out.append(f'{s}: no feature repo has this slug')
        reach = within_reach(s, repos) if s in repos else everywhere
        out += [f'{s}: {i} is not a folder of the feature or of one it requires' for i in ids if i not in reach]
    out += [f'{s}: its folder {f} is not in BACKEND_SLUGS' for s, r in repos.items() if s in mapping for f in r['folders'] if f not in mapping[s]]
    return sorted(out)


class HexColour(unittest.TestCase):
    rule = dict(g.RULES)['hex_color']

    def test_a_colour_written_in_hex_or_in_decimal_is_found(self):
        for line in ('const Color(0xFF808000),', 'Color( 0x80808000 )', 'const Color(4286611584),', 'Color(0)', 'Color(  255 )', 'Color.fromARGB(255, 1, 2, 3)'):
            self.assertTrue(self.rule.search(line), line)

    def test_a_colour_built_from_a_value_is_not_a_literal(self):
        for line in ('final c = Color(seed);', 'Color(value.toInt())', 'final c = AppRole.surface;', 'MaterialColor(1, {})'):
            self.assertFalse(self.rule.search(line), line)


class BackendSlugs(unittest.TestCase):
    def test_the_map_is_the_folders_of_the_feature_repos(self):
        self.assertGreater(len(repos()), 90, 'tools/app_folders.json lost features')
        self.assertEqual(compare(g.BACKEND_SLUGS, repos(), OLD_SWITCHES), [])

    def test_an_old_switch_has_no_repo(self):
        self.assertEqual([s for s in OLD_SWITCHES if s in repos()], [], 'a repo has this slug again: take it out of OLD_SWITCHES')

    def test_the_comparison_finds_each_mistake(self):
        tree = {'a': {'folders': ['a', 'a2'], 'requires': ['b']}, 'b': {'folders': ['b'], 'requires': ['c']}, 'c': {'folders': ['c'], 'requires': []}}
        good = {'a': ['a', 'a2', 'c'], 'b': ['b'], 'c': ['c']}
        self.assertEqual(compare(good, tree), [], 'a folder of a feature it requires, directly or not, is in the checkout')
        self.assertEqual(compare({**good, 'old': []}, tree, ['old']), [])
        for mapping, wrong in (({**good, 'gone': []}, ['gone: no feature repo has this slug']),
                               ({'a': ['a', 'a2'], 'b': ['b']}, ['c: not in BACKEND_SLUGS']),
                               ({**good, 'a': ['a']}, ['a: its folder a2 is not in BACKEND_SLUGS']),
                               ({**good, 'c': ['c', 'a']}, ['c: a is not a folder of the feature or of one it requires']),
                               ({**good, 'b': ['b', 'zz']}, ['b: zz is not a folder of the feature or of one it requires'])):
            self.assertEqual(compare(mapping, tree), wrong)

    def test_the_folder_list_is_read_from_the_repos(self):
        def repo(name, meta, *folders, archived=False):
            return {'name': name, 'isArchived': archived, 'repo': meta and {'text': json.dumps(meta)},
                    'features': {'entries': [{'name': f, 'type': 'tree'} for f in folders] + [{'name': 'x.dart', 'type': 'blob'}]} if folders else None}
        nodes = [repo('appgo-app', None), repo('feature-b', {'slug': 'b', 'requires': ['base:users@1', 'a@^1.2']}, 'b2', 'b1'),
                 repo('addon-a', {'slug': 'a'}), repo('addon-old', {'slug': 'old'}, 'old', archived=True)]
        self.assertEqual(app_folders.folders_of(nodes), {'b': {'repo': 'feature-b', 'folders': ['b1', 'b2'], 'requires': ['a']},
                                                         'a': {'repo': 'addon-a', 'folders': [], 'requires': []}})
        with self.assertRaises(SystemExit):
            app_folders.folders_of(nodes + [repo('feature-a', {'slug': 'a'})])

    def test_the_gift_and_recharge_medal_tabs_are_scanned_as_the_achievement_feature(self):
        # their screens are tabs of lib/src/features/achievement (medals_page); the server modules GiftMedals/RechargeMedals have no folder of their own
        for slug in ('gift_medals', 'recharge_medals'):
            self.assertEqual(g.BACKEND_SLUGS.get(slug), ['achievement'], slug)

    def test_the_room_backgrounds_slug_is_the_one_named_and_room_store_is_not(self):
        # the store of the room looks ships as the server feature room_backgrounds; no server feature has the slug room_store
        self.assertEqual(g.BACKEND_SLUGS.get('room_backgrounds'), ['room_backgrounds'])
        self.assertNotIn('room_store', g.BACKEND_SLUGS)


class EveryRuleWorks(unittest.TestCase):
    def test_every_rule_catches_its_sample_and_passes_its_clean_line(self):
        self.assertEqual(g.self_test(), [])

    def test_a_backspace_in_a_pattern_is_found_even_if_the_sample_still_matches(self):
        rx = g.re.compile(r'8\.hBox' + chr(8) + '|SizedBox')
        saved = g.RULES
        g.RULES = [('raw_gap', rx)]
        try:
            self.assertTrue(any('control character' in b for b in g.self_test()))
        finally:
            g.RULES = saved

    def test_the_gap_rule_catches_the_extension_form(self):
        rx = dict(g.RULES)['raw_gap']
        self.assertTrue(rx.search('child: 8.hBox,'))
        self.assertTrue(rx.search('4.5.wBox'))
        self.assertFalse(rx.search('gap.hBoxes'))


def fixture_tree(test):
    """A tree of its own for [test]: two features with known raw_gap counts (room 2, live 1) and a baseline on exactly those
    counts, so the ratchet tests do not lean on which features this repo happens to hold."""
    tmp = tempfile.TemporaryDirectory()
    test.addCleanup(tmp.cleanup)
    root = Path(tmp.name)
    src = root / 'lib' / 'src'
    for rel, body in (('core/a.dart', 'final a = 1;\n'),
                      ('features/room/r.dart', 'final x = 8.hBox;\nfinal y = 4.wBox;\n'),
                      ('features/live/l.dart', 'final z = 8.hBox;\n')):
        (src / rel).parent.mkdir(parents=True, exist_ok=True)
        (src / rel).write_text(body, encoding='utf-8')
    baseline = root / 'baseline.json'
    baseline.write_text(json.dumps({'counts': {'feature:live': {'raw_gap': 1}, 'feature:room': {'raw_gap': 2}}}), encoding='utf-8')
    saved = (g.ROOT, g.SRC, g.KIT, g.BASELINE, g.baseline)
    g.ROOT, g.SRC, g.KIT, g.BASELINE = root, src, src / 'core' / 'ui', baseline

    def restore():
        g.ROOT, g.SRC, g.KIT, g.BASELINE, g.baseline = saved
    test.addCleanup(restore)
    env = mock.patch.dict(os.environ)
    env.start()
    test.addCleanup(env.stop)
    os.environ.pop('GUARD_EXTRA_ROOT', None)
    return root


class Ratchet(unittest.TestCase):
    def test_the_tree_is_on_its_baseline(self):
        self.assertEqual(g.ratchet_problems(), [])

    def test_the_fixture_is_on_its_baseline(self):
        fixture_tree(self)
        self.assertEqual(g.ratchet_problems(), [])

    def test_a_baseline_above_the_real_count_fails(self):
        fixture_tree(self)
        raised = {k: dict(v) for k, v in g.baseline().items()}
        raised['feature:room']['raw_gap'] += 5
        g.baseline = lambda: raised
        self.assertTrue(any(p.startswith('feature:room: raw_gap') and '(lower the baseline to' in p for p in g.ratchet_problems()))

    def test_a_baseline_below_the_real_count_fails_and_shows_the_lines(self):
        fixture_tree(self)
        lowered = {k: dict(v) for k, v in g.baseline().items()}
        lowered['feature:room']['raw_gap'] -= 1
        g.baseline = lambda: lowered
        self.assertTrue(any('feature:room: raw_gap' in p and ' > ' in p for p in g.ratchet_problems()))
        files = g.groups()['feature:room']
        self.assertTrue(any(v[2] == 'raw_gap' for v in g.reportable(g.scan(files), 'feature:room')))


class WriteBaseline(unittest.TestCase):
    def test_the_file_is_sorted_one_key_per_line_and_lf(self):
        raw = g.BASELINE.read_bytes()
        self.assertNotIn(bytes([13]), raw)
        data = json.loads(raw)
        self.assertEqual(list(data['counts']), sorted(data['counts']))
        for rules in data['counts'].values():
            self.assertEqual(list(rules), sorted(rules))
        self.assertEqual(raw.decode('utf-8'), json.dumps(data, indent=1, ensure_ascii=False, sort_keys=True) + chr(10))

    def test_writing_one_group_leaves_the_others_as_they_are(self):
        fixture_tree(self)
        g.BASELINE.write_text(json.dumps({'counts': {'feature:live': {'raw_gap': 8}, 'feature:room': {'raw_gap': 5}}}), encoding='utf-8')
        g.write_baseline('feature:live')
        after = json.loads(g.BASELINE.read_text(encoding='utf-8'))['counts']
        self.assertEqual(after['feature:live'], {'raw_gap': 1})
        self.assertEqual(after['feature:room'], {'raw_gap': 5})


class BaseWithoutComponents(unittest.TestCase):
    """A buyer's base has no lib/src/components (and a bare copy may have no features either): a missing folder is an empty one."""

    def _groups_of(self, make_features, make_components):
        saved = g.SRC
        with tempfile.TemporaryDirectory() as d:
            src = Path(d) / 'lib' / 'src'
            (src / 'core').mkdir(parents=True)
            (src / 'core' / 'a.dart').write_text('final x = 1;\n', encoding='utf-8')
            if make_features:
                (src / 'features' / 'room').mkdir(parents=True)
                (src / 'features' / 'room' / 'r.dart').write_text('final y = 1;\n', encoding='utf-8')
            if make_components:
                (src / 'components' / 'c1').mkdir(parents=True)
                (src / 'components' / 'c1' / 'c.dart').write_text('final z = 1;\n', encoding='utf-8')
            g.SRC = src
            try:
                return g.groups()
            finally:
                g.SRC = saved

    def test_no_components_folder_gives_no_component_group(self):
        groups = self._groups_of(True, False)
        self.assertIn('base', groups)
        self.assertIn('feature:room', groups)
        self.assertEqual([k for k in groups if k.startswith('component:')], [])

    def test_no_features_folder_gives_only_the_base(self):
        self.assertEqual(list(self._groups_of(False, False)), ['base'])

    def test_a_components_folder_still_gives_its_groups(self):
        self.assertIn('component:c1', self._groups_of(True, True))


class BackendSlugAnswer(unittest.TestCase):
    """--backend-slug is what the server's signing runs (AppKitGuard): a mapped folder that is not in the checkout was never scanned,
    so the answer must be a refusal (exit not zero), never "covered" with no violations."""

    def _answer(self, slug, folders):
        import contextlib
        import io
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        src = Path(tmp.name) / 'lib' / 'src'
        (src / 'core').mkdir(parents=True)
        for f in folders:
            (src / f).mkdir(parents=True)
            (src / f / 'a.dart').write_text('final a = 1;\n', encoding='utf-8')
        saved = (g.ROOT, g.SRC, g.KIT, sys.argv)
        g.ROOT, g.SRC, g.KIT = Path(tmp.name), src, src / 'core' / 'ui'
        sys.argv = ['ui_kit_guard.py', '--backend-slug', slug]
        out, err = io.StringIO(), io.StringIO()
        try:
            with contextlib.redirect_stdout(out), contextlib.redirect_stderr(err):
                code = g.main()
        finally:
            g.ROOT, g.SRC, g.KIT, sys.argv = saved
        return code, out.getvalue(), err.getvalue()

    def test_a_mapped_folder_missing_from_the_checkout_is_refused(self):
        code, out, err = self._answer('voice_rooms', [])
        self.assertNotEqual(code, 0)
        self.assertNotIn('"covered": true', out)
        self.assertIn('features/room', err)

    def test_one_of_two_mapped_folders_missing_is_refused(self):
        code, out, err = self._answer('chat', ['features/chats'])
        self.assertNotEqual(code, 0)
        self.assertIn('features/messages', err)

    def test_a_present_folder_is_answered(self):
        code, out, _ = self._answer('voice_rooms', ['features/room'])
        self.assertEqual(code, 0)
        self.assertEqual(json.loads(out)['covered'], True)

    def test_a_folder_found_as_a_component_is_answered(self):
        code, out, _ = self._answer('voice_rooms', ['components/room'])
        self.assertEqual(code, 0)
        self.assertEqual(json.loads(out)['covered'], True)

    def test_every_feature_is_answered_on_the_tree_its_signing_builds(self):
        # the base, the app/ of the feature and of the features it requires (ci-feature.sh of the server): a map that asks for more stops the signing
        refused = {}
        for slug in repos():
            code, out, err = self._answer(slug, ['features/' + f for f in sorted(within_reach(slug, repos()))])
            if code != 0 or json.loads(out)['covered'] is not True:
                refused[slug] = err or out
        self.assertEqual(refused, {})

    def test_a_slug_with_no_app_screens_is_answered(self):
        code, out, _ = self._answer('game_welfare', [])
        self.assertEqual(code, 0)
        answer = json.loads(out)
        self.assertEqual((answer['covered'], answer['violations']), (True, []))

    def test_an_unmapped_slug_is_answered_not_covered(self):
        code, out, _ = self._answer('zz_not_mapped', [])
        self.assertEqual(code, 0)
        self.assertEqual(json.loads(out)['covered'], False)


if __name__ == '__main__':
    unittest.main()
