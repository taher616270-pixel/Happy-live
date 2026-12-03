"""Tests for tools/ui_kit_guard.py: python3 -m unittest tools/test_ui_kit_guard.py

BACKEND_SLUGS and the server's features (Modules/*/feature.json) must name the same slugs. A server feature the map does not name
stops its signing at "the app guard has no mapping for '<slug>'"; a mapping for a feature the server removed is dead weight.
The two server tests need the server's Modules directory in BACKEND_MODULES (a backend checkout at the same time as this app);
without it they are skipped."""
import json
import os
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import ui_kit_guard as g  # noqa: E402

needs_server = unittest.skipUnless(os.environ.get('BACKEND_MODULES'), 'set BACKEND_MODULES to the server Modules directory')


def server_slugs(modules):
    return [json.loads(f.read_text(encoding='utf-8'))['slug'] for f in sorted(Path(modules).glob('*/feature.json'))]


def compare(modules, mapping=None):
    """(server slugs the mapping does not name, mapping slugs the server does not have)."""
    mapping = g.BACKEND_SLUGS if mapping is None else mapping
    slugs = server_slugs(modules)
    return [s for s in slugs if s not in mapping], [s for s in mapping if s not in slugs]


class HexColour(unittest.TestCase):
    rule = dict(g.RULES)['hex_color']

    def test_a_colour_written_in_hex_or_in_decimal_is_found(self):
        for line in ('const Color(0xFF808000),', 'Color( 0x80808000 )', 'const Color(4286611584),', 'Color(0)', 'Color(  255 )', 'Color.fromARGB(255, 1, 2, 3)'):
            self.assertTrue(self.rule.search(line), line)

    def test_a_colour_built_from_a_value_is_not_a_literal(self):
        for line in ('final c = Color(seed);', 'Color(value.toInt())', 'final c = AppRole.surface;', 'MaterialColor(1, {})'):
            self.assertFalse(self.rule.search(line), line)


class BackendSlugs(unittest.TestCase):
    @needs_server
    def test_every_server_feature_has_a_mapping(self):
        modules = os.environ['BACKEND_MODULES']
        self.assertGreater(len(server_slugs(modules)), 0, 'no Modules/*/feature.json under ' + modules)
        self.assertEqual(compare(modules)[0], [], 'add these to BACKEND_SLUGS in tools/ui_kit_guard.py (their app folders, or [])')

    @needs_server
    def test_no_mapping_for_a_feature_the_server_does_not_have(self):
        self.assertEqual(compare(os.environ['BACKEND_MODULES'])[1], [], 'the module is gone: delete these from BACKEND_SLUGS')

    def test_the_comparison_finds_both_directions(self):
        with tempfile.TemporaryDirectory() as d:
            for slug in ('landing_page', 'zz_not_mapped'):
                (Path(d) / slug).mkdir()
                (Path(d) / slug / 'feature.json').write_text(json.dumps({'slug': slug}), encoding='utf-8')
            self.assertEqual(compare(d, {'landing_page': [], 'zz_removed': []}), (['zz_not_mapped'], ['zz_removed']))

    def test_the_gift_and_recharge_medal_tabs_are_scanned_as_the_achievement_feature(self):
        # their screens are tabs of lib/src/features/achievement (medals_page); the server modules GiftMedals/RechargeMedals have no folder of their own
        for slug in ('gift_medals', 'recharge_medals'):
            self.assertEqual(g.BACKEND_SLUGS.get(slug), ['achievement'], slug)

    def test_every_mapped_folder_exists(self):
        features = {d.name for d in (g.SRC / 'features').iterdir() if d.is_dir()}
        components = {d.name for d in (g.SRC / 'components').iterdir() if d.is_dir()}
        gone = {s: [i for i in ids if i not in features and i not in components] for s, ids in g.BACKEND_SLUGS.items()}
        self.assertEqual({s: ids for s, ids in gone.items() if ids}, {}, 'a folder that does not exist is never scanned: the slug looks clean')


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


class Ratchet(unittest.TestCase):
    def setUp(self):
        self.saved = g.baseline

    def tearDown(self):
        g.baseline = self.saved

    def test_the_tree_is_on_its_baseline(self):
        self.assertEqual(g.ratchet_problems(), [])

    def test_a_baseline_above_the_real_count_fails(self):
        raised = {k: dict(v) for k, v in self.saved().items()}
        raised['feature:room']['raw_gap'] += 5
        g.baseline = lambda: raised
        self.assertTrue(any(p.startswith('feature:room: raw_gap') and '(lower the baseline to' in p for p in g.ratchet_problems()))

    def test_a_baseline_below_the_real_count_fails_and_shows_the_lines(self):
        lowered = {k: dict(v) for k, v in self.saved().items()}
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
        saved = g.BASELINE
        with tempfile.TemporaryDirectory() as d:
            real = json.loads(saved.read_text(encoding='utf-8'))['counts']
            g.BASELINE = Path(d) / 'b.json'
            try:
                raw = json.loads(saved.read_text(encoding='utf-8'))
                raw['counts']['feature:room']['raw_gap'] = raw['counts']['feature:room'].get('raw_gap', 0) + 3
                raw['counts']['feature:live']['raw_gap'] = raw['counts']['feature:live'].get('raw_gap', 0) + 7
                g.BASELINE.write_text(json.dumps(raw), encoding='utf-8')
                g.write_baseline('feature:live')
                after = json.loads(g.BASELINE.read_text(encoding='utf-8'))['counts']
                self.assertEqual(after['feature:live'], real['feature:live'])
                self.assertEqual(after['feature:room']['raw_gap'], real['feature:room'].get('raw_gap', 0) + 3)
            finally:
                g.BASELINE = saved


if __name__ == '__main__':
    unittest.main()
