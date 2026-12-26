#!/usr/bin/env python3
"""Fails when a file outside lib/src/core/ui uses a raw Material widget, a hex colour or a raw size
instead of the kit (lib/src/core/ui). The count must be zero, there is no allowance.

  python3 tools/ui_kit_guard.py                  # the base (what apply_features keeps always)
  python3 tools/ui_kit_guard.py --feature live   # one feature (lib/src/features/live) alone
  python3 tools/ui_kit_guard.py --component person_look
  python3 tools/ui_kit_guard.py --json --feature live   # machine readable
  python3 tools/ui_kit_guard.py --table          # violations per base/feature/component, exit 0
  python3 tools/ui_kit_guard.py --list           # with --feature/base: every violation line

  python3 tools/ui_kit_guard.py --ratchet         # every rule against test/architecture/ui_kit_guard_baseline.json
  python3 tools/ui_kit_guard.py --write-baseline  # rewrite the baseline to the real counts (after a count went down)
  python3 tools/ui_kit_guard.py --write-baseline --feature live   # only that group (a branch that lowers its own feature does this)
  python3 tools/ui_kit_guard.py --self-test       # every rule catches its sample and lets its clean line through

A ratchet: each base/feature/component has a recorded count per rule in the baseline (what is not listed is zero). A count above it fails,
and a count below it fails too until the baseline is lowered, so spare room never builds up (same shape as i18n_coverage_baseline.json).
The plain run, --json and the backend reports show the lines of a rule whose count is above the baseline.

Exit 1 when there is any violation (except --table)."""
import argparse, collections, os, re, sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SRC = ROOT / "lib" / "src"
KIT = SRC / "core" / "ui"

RULES = [
    ("button", r"(?<![\w.])(ElevatedButton|TextButton|OutlinedButton|FilledButton)\b"),
    ("textfield", r"(?<![\w.])(TextField|TextFormField)\b"),
    ("dialog", r"(?<![\w.])(showDialog|AlertDialog|SimpleDialog|showCupertinoDialog|CupertinoAlertDialog)\b"),
    ("sheet", r"(?<![\w.])(showModalBottomSheet|showBottomSheet)\b"),
    ("snackbar", r"(?<![\w.])(SnackBar|showSnackBar)\b"),
    ("progress", r"(?<![\w.])(CircularProgressIndicator|LinearProgressIndicator|CupertinoActivityIndicator)\b"),
    ("card", r"(?<![\w.])Card\("),
    ("divider", r"(?<![\w.])(Divider|VerticalDivider)\("),
    ("checkbox_radio", r"(?<![\w.])(Checkbox|Radio|RadioListTile|CheckboxListTile)\b(?!\w)"),
    ("tabbar", r"(?<![\w.])(TabBar|TabBarView)\("),
    ("listtile", r"(?<![\w.])ListTile\("),
    ("datepicker", r"(?<![\w.])(showDatePicker|showTimePicker)\b"),
    ("hex_color", r"\bColor\(\s*(?:0x[0-9A-Fa-f]{6,8}|\d+)\s*\)|\bColor\.from(ARGB|RGBO)\("),
    ("raw_size", r"EdgeInsets(Directional)?\.(all|symmetric|only|fromSTEB|fromLTRB)\([^)]*\d+(\.\d+)?(\.(w|h|r|sp))?\b[^)]*\)|BorderRadius\.circular\(\s*\d|Radius\.circular\(\s*\d"),
    ("raw_gap", r"(?<![\w.])\d+(\.\d+)?\.(h|w)Box\b|SizedBox\(\s*(height|width):\s*\d"),
    ("non_material_icon", r"(?<![\w.])(CupertinoIcons|FontAwesomeIcons|FaIcon|LineIcons|MdiIcons|Iconsax)\b"),
    ("scaffold", r"(?<![\w.])Scaffold\("),
    ("appbar", r"(?<![\w.])(AppBar|SliverAppBar)\("),
    ("icon_button", r"(?<![\w.])IconButton\("),
    ("chip", r"(?<![\w.])(Chip|ActionChip|ChoiceChip|FilterChip|InputChip)\("),
    ("switch", r"(?<![\w.])(Switch|CupertinoSwitch|SwitchListTile)(\.adaptive)?\("),
    ("dialog_widget", r"(?<![\w.])(Dialog|showGeneralDialog)\("),
    ("circle_avatar", r"(?<![\w.])CircleAvatar\("),
    ("raw_color", r"(?<![\w.])Colors\.(?!transparent\b)\w+"),
    ("raw_fontsize", r"(?<![\w.])fontSize:\s*\d"),
]
# Every rule is counted per base/feature/component in test/architecture/ui_kit_guard_baseline.json and may only go down; what is not listed there is zero.
RATCHET = {n for n, _ in RULES}
BASELINE = ROOT / "test" / "architecture" / "ui_kit_guard_baseline.json"
# For every rule one line it must catch and one it must let through: a rule that stops matching (the backspace in raw_gap) shows at once.
SAMPLES = {
    "button": ("ElevatedButton(onPressed: f)", "AppButton(onPressed: f)"),
    "textfield": ("TextFormField(controller: c)", "AppTextField(controller: c)"),
    "dialog": ("showDialog(context: context)", "AppDialog.show(context)"),
    "sheet": ("showModalBottomSheet(context: c)", "AppSheet.show(c)"),
    "snackbar": ("SnackBar(content: c)", "AppToast.show('x')"),
    "progress": ("CircularProgressIndicator()", "AppSpinner()"),
    "card": ("Card(child: x)", "AppCard(child: x)"),
    "divider": ("Divider(height: 1)", "AppDivider()"),
    "checkbox_radio": ("Checkbox(value: v)", "AppCheckbox(value: v)"),
    "tabbar": ("TabBar(tabs: t)", "AppTabBar(tabs: t)"),
    "listtile": ("ListTile(title: t)", "AppListTile(title: t)"),
    "datepicker": ("showDatePicker(context: c)", "AppDatePicker.show(c)"),
    "hex_color": ("Color(0xFF112233)", "AppRole.surface"),
    "raw_size": ("EdgeInsets.all(8)", "context.paddingAll(AppSpace.s)"),
    "raw_gap": ("8.hBox", "AppGap.s"),
    "non_material_icon": ("Icon(CupertinoIcons.add)", "Icon(Icons.add)"),
    "scaffold": ("return Scaffold(body: b);", "return AppScaffold(body: b);"),
    "appbar": ("appBar: AppBar(title: t)", "appBar: AppHeader(title: t)"),
    "icon_button": ("IconButton(onPressed: f, icon: i)", "AppIconButton(onPressed: f, icon: i)"),
    "chip": ("Chip(label: l)", "AppChip(label: l)"),
    "switch": ("Switch.adaptive(value: v)", "AppSwitch(value: v)"),
    "dialog_widget": ("Dialog(child: c)", "AppDialog(child: c)"),
    "circle_avatar": ("CircleAvatar(radius: 4)", "AppAvatar(radius: 4)"),
    "raw_color": ("color: Colors.red,", "color: Colors.transparent,"),
    "raw_fontsize": ("TextStyle(fontSize: 14)", "TextStyle(fontSize: size)"),
}
RULES = [(n, re.compile(p)) for n, p in RULES]
COMMENT = re.compile(r"^\s*//")


def rel_path(p: Path):
    try:
        return p.relative_to(ROOT).as_posix()
    except ValueError:
        return p.as_posix()


def dart_files(base: Path):
    for p in sorted(base.rglob("*.dart")):
        if KIT in p.parents or p.name.endswith((".g.dart", ".freezed.dart")):
            continue
        yield p


def scan(files):
    out = []
    for p in files:
        try:
            lines = p.read_text(encoding="utf-8", errors="replace").splitlines()
        except OSError:
            continue
        for i, line in enumerate(lines, 1):
            if COMMENT.match(line) or "ui-kit-ok" in line:
                continue
            for name, rx in RULES:
                if rx.search(line):
                    out.append((rel_path(p), i, name, line.strip()))
    return out


def baseline():
    import json
    try:
        return json.loads(BASELINE.read_text(encoding="utf-8")).get("counts", {})
    except (OSError, ValueError):
        return {}


def ratchet_counts(violations):
    return collections.Counter(n for _, _, n, _ in violations)


def reportable(violations, group):
    """What is a violation now: every line of a rule whose count in [group] is above the baseline."""
    allowed = baseline().get(group, {})
    counts = ratchet_counts(violations)
    return [v for v in violations if counts[v[2]] > allowed.get(v[2], 0)]


def self_test():
    """The problems with the rules themselves (empty list = every rule works)."""
    bad = []
    rules = dict(RULES)
    for n in sorted(set(rules) ^ set(SAMPLES)):
        bad.append(f"{n}: a rule without a sample, or a sample without a rule")
    for n, rx in rules.items():
        if any(ord(c) < 32 for c in rx.pattern):
            bad.append(f"{n}: the pattern holds a control character (a backspace instead of \\b?)")
        if n in SAMPLES:
            hit, clean = SAMPLES[n]
            if not rx.search(hit):
                bad.append(f"{n}: does not catch {hit!r}")
            if rx.search(clean):
                bad.append(f"{n}: catches the clean line {clean!r}")
    return bad


def ratchet_problems():
    """Groups whose ratchet counts differ from the baseline (a group the tree no longer has is not asked for)."""
    base = baseline()
    out = []
    for k, files in groups().items():
        counts = ratchet_counts(scan(files))
        want = base.get(k, {})
        for n in sorted(set(counts) | set(want)):
            have, allowed = counts.get(n, 0), want.get(n, 0)
            if have > allowed:
                out.append(f"{k}: {n} {have} > {allowed}")
            elif have < allowed:
                out.append(f"{k}: {n} {have} < {allowed} (lower the baseline to {have})")
    return out


def write_baseline(only=None):
    """Rewrite the baseline to the real counts: of every group, or only of [only] ("feature:x") leaving the other groups as they are.
    One key per line, groups and rules sorted, LF endings: branches that each lower their own group merge without a conflict."""
    import json
    all_groups = groups()
    counts = dict(baseline()) if only else {}
    for k, files in all_groups.items():
        if only and k != only:
            continue
        c = ratchet_counts(scan(files))
        if c:
            counts[k] = {n: c[n] for n in sorted(c)}
        else:
            counts.pop(k, None)
    counts = {k: counts[k] for k in sorted(counts) if k in all_groups}
    note = ("Violations of the rules of tools/ui_kit_guard.py per base/feature/component; a group or rule that is not listed is zero. "
            "A count may only go down: above it the test fails, and below it the test fails too until this file is lowered, so spare room never builds up. "
            "A branch that lowers the violations of its own feature runs `python tools/ui_kit_guard.py --write-baseline --feature <name>` "
            "(or --component <name>), which rewrites that group only, so branches of different features merge without a conflict.")
    text = json.dumps({"_note": note, "counts": counts}, indent=1, ensure_ascii=False, sort_keys=True) + "\n"
    with open(BASELINE, "w", encoding="utf-8", newline="\n") as fh:
        fh.write(text)
    print(f"ui_kit_guard: wrote {BASELINE.name} ({sum(sum(v.values()) for v in counts.values())} in {len(counts)} groups{', only ' + only if only else ''})")


def base_files():
    feats = SRC / "features"
    keep_feats = {"layout", "ui_theme", "home", "auth", "setting"}
    for p in dart_files(SRC):
        rel = p.relative_to(SRC).parts
        if rel[0] == "core" or rel[0] == "app_modules.dart" or p.name == "app_modules.dart" and len(rel) == 1:
            yield p
        elif rel[0] == "features" and rel[1] in keep_feats:
            yield p
    # lib/main.dart
    m = ROOT / "lib" / "main.dart"
    if m.exists():
        yield m
    # A test that needs a file the guard must see writes it in its own temp dir (never in lib, where a parallel test reads the tree) and hands the dir in
    # GUARD_EXTRA_ROOT: its *.dart files count as the base, for that run only.
    extra = os.environ.get("GUARD_EXTRA_ROOT", "")
    if extra:
        yield from sorted(Path(extra).rglob("*.dart"))


def groups():
    g = {"base": list(base_files())}
    for d in sorted((SRC / "features").iterdir()) if (SRC / "features").is_dir() else []:
        if d.is_dir() and d.name not in {"layout", "ui_theme", "home", "auth", "setting"}:
            g["feature:" + d.name] = list(dart_files(d))
    for d in sorted((SRC / "components").iterdir()) if (SRC / "components").is_dir() else []:
        if d.is_dir():
            g["component:" + d.name] = list(dart_files(d))
    return g


# Backend feature.json slug -> the ids of the app features (lib/src/features/<id>) and components that carry its screens.
# A slug with no screens in the app is [] (nothing to violate). A folder is the feature's own, or one of a feature it requires: a signing
# checkout holds nothing else. tools/test_ui_kit_guard.py compares this map with tools/app_folders.json (the feature repos on GitHub).
BACKEND_SLUGS = {
    "animated_media": ["animated_media"],
    "agencies": ["agency"], "badges": ["badges"], "banners_splash": ["banners"],
    "charizma": ["charizma"], "charge_king": ["charge_king"], "chat": ["chats", "messages"], "chat_groups": ["groups"], "chat_channels": ["channels"], "chat_stories": ["chat_stories"], "customer_service": ["customer_service"],
    "cp": ["cp"], "daily_prize": ["daily_prize"], "events": ["events"], "event_weekly_cp": ["event_weekly_cp"],
    "families": ["family"], "games": ["games"], "games_utd": ["games", "games_utd"], "catalog2_utd_games": ["catalog2_utd_games"], "games_world": ["games_world"], "game_welfare": [],
    "gifts": ["gift"], "host_level": ["host_level"], "invite_code": ["invitation"],
    "levels": ["levels"], "levels_charge": ["levels_charge"], "live": ["live"], "live_beauty": ["live_beauty"], "live_team_pk": [],
    "login_apple": ["login_apple"], "login_huawei": ["login_huawei"],
    "login_facebook": ["login_facebook"], "login_snapchat": ["login_snapchat"], "login_tiktok": ["login_tiktok"], "login_x": ["login_x"],
    "login_phone": ["login_phone"], "advanced_login": ["advanced_login"], "lucky_box": ["lucky_box"], "lucky": ["lucky_gift"],
    "mall": ["mall"],
    "moments": ["moment"], "music": ["music"], "payment_gateways": ["payment_gateways"],
    "payment_google_play": ["payment_google_play"], "payment_stripe": [], "payment_paypal": [], "payment_codapay": [], "payment_opay": [], "payment_cashfree": [], "payment_nowpayments": [], "pk_event": ["pk_event"], "pk_live": ["pk_live"],
    "pk_room": ["room_pk"], "profile": ["profile"], "ranking": ["ranking"], "ranking_rewards": [], "rewards": [],
    "reel": ["reels"], "room_backgrounds": ["room_backgrounds"], "room_boom": ["room_boom"], "room_cinema": ["room_cinema"],
    "room_medals": ["room_medals"], "room_mode_12": ["room_mode_12"], "room_mode_22": ["room_mode_22"],
    "room_mode_8": ["room_mode_8"], "room_mode_cp": ["room_mode_cp"], "room_mode_date": ["room_mode_date"],
    "room_mode_party": ["room_mode_party"], "room_mode_star20": ["room_mode_star20"], "room_mode_star30": ["room_mode_star30"], "room_mode_star40": ["room_mode_star40"], "room_target": ["room_target"],
    "special_message": ["special_message"], "special_message_live": ["special_message_live"], "onboarding": ["onboarding"], "special_id": ["special_id"],
    "account_switch": ["account_switch"], "targets": ["targets"], "vip": ["vip"], "voice_rooms": ["room"],
    "admin_positions": [], "application_forms": [], "bd": ["bd"], "animated_media": ["animated_media"], "salary_withdrawal": [], "wallet": ["wallet"], "withdrawal": ["withdrawal"], "themes": ["themes"], "weekly_star": ["weekly_star"], "word_filter": ["word_filter"],
    "achievement": ["achievement"], "gift_medals": ["achievement"], "recharge_medals": ["achievement"], "emoji": ["room_emoji"],
    # server features with no screen in the app (admin panel, web page, job or an API the app does not call yet): no folder and no endpoint of theirs under lib/src
    "custom_pages": [], "daily_tasks": ["daily_tasks"], "landing_page": [], "milestones": [], "role_rewards": [], "tribe_reward": [],
}


def backend_report(path):
    import datetime, json
    g = groups()
    out = {}
    for slug, ids in BACKEND_SLUGS.items():
        rows = []
        for i in ids:
            for key in ("feature:" + i, "component:" + i):
                for f, line, n, t in reportable(scan(g.get(key, [])), key):
                    rows.append({"file": f, "line": line, "rule": n, "message": f"ui_kit: {n} outside the kit: {t[:100]}"})
        out[slug] = rows
    Path(path).write_text(json.dumps({"generated_at": datetime.datetime.now(datetime.timezone.utc).isoformat(), "features": out}, indent=1), encoding="utf-8")
    print(f"ui_kit_guard: wrote {path} ({sum(len(v) for v in out.values())} violations over {len(out)} slugs)")


def not_in_checkout(slug):
    """Why [slug] cannot be judged here, or "". A mapped folder that is not in this checkout (the base repo alone, or a tree without that feature)
    was never scanned: refuse instead of answering "covered" with no violations, so a signature never rests on an empty check."""
    missing = [f"lib/src/features/{i} (or lib/src/components/{i})" for i in BACKEND_SLUGS.get(slug, [])
               if not (SRC / "features" / i).is_dir() and not (SRC / "components" / i).is_dir()]
    return (f"{slug}: not in this checkout, so nothing was checked: " + ", ".join(missing)
            + ". Run it on the base with the app/ of the feature and of the features it requires.") if missing else ""


def backend_slug(slug):
    import json, subprocess

    def git(*a):
        return subprocess.run(["git", *a], cwd=ROOT, capture_output=True, text=True).stdout.strip()

    covered = slug in BACKEND_SLUGS
    refusal = not_in_checkout(slug)
    if refusal:
        print("ui_kit_guard: " + refusal, file=sys.stderr)
        return 2
    rows = []
    if covered:
        g = groups()
        for i in BACKEND_SLUGS[slug]:
            for key in ("feature:" + i, "component:" + i):
                for f, line, n, t in reportable(scan(g.get(key, [])), key):
                    rows.append({"file": f, "line": line, "rule": n, "message": f"ui_kit: {n} outside the kit: {t[:100]}"})
    print(json.dumps({"covered": covered, "commit": git("rev-parse", "HEAD"), "dirty": bool(git("status", "--porcelain")), "violations": rows}))
    return 0


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--feature")
    ap.add_argument("--component")
    ap.add_argument("--table", action="store_true")
    ap.add_argument("--list", action="store_true")
    ap.add_argument("--ratchet", action="store_true", help="the ratchet rules against the baseline")
    ap.add_argument("--write-baseline", action="store_true")
    ap.add_argument("--self-test", action="store_true")
    ap.add_argument("--json", action="store_true", help='[{"file","line","message"}] on stdout (for feature:contract)')
    ap.add_argument("--backend-report", metavar="PATH", help="write app-kit-report.json for the backend (keys = backend feature slugs)")
    ap.add_argument("--backend-slug", metavar="SLUG", help="JSON verdict input for one backend feature slug (exit 0; exit 2 when a mapped folder is not in this checkout)")
    a = ap.parse_args()
    if a.self_test:
        bad = self_test()
        for b in bad:
            print("ui_kit_guard self-test: " + b)
        print(f"ui_kit_guard self-test: {len(bad)} problem(s) in {len(RULES)} rules")
        return 1 if bad else 0
    if a.ratchet:
        bad = ratchet_problems()
        for b in bad:
            print(b)
        print(f"ui_kit_guard ratchet: {len(bad)} group(s) off the baseline")
        return 1 if bad else 0
    if a.write_baseline:
        write_baseline("feature:" + a.feature if a.feature else "component:" + a.component if a.component else None)
        return 0
    if a.backend_slug:
        return backend_slug(a.backend_slug)
    if a.backend_report:
        backend_report(a.backend_report)
        return 0
    if a.table:
        rows = []
        for k, files in groups().items():
            v = scan(files)
            c = collections.Counter(n for _, _, n, _ in v)
            rows.append((k, len(v), c))
        rows.sort(key=lambda r: (r[0] != "base", -r[1]))
        for k, n, c in rows:
            print(f"{k}\t{n}\t" + ", ".join(f"{a}:{b}" for a, b in c.most_common()))
        print("TOTAL\t%d" % sum(r[1] for r in rows))
        return 0
    if a.feature:
        files, group = list(dart_files(SRC / "features" / a.feature)), "feature:" + a.feature
    elif a.component:
        files, group = list(dart_files(SRC / "components" / a.component)), "component:" + a.component
    else:
        files, group = list(base_files()), "base"
    v = reportable(scan(files), group)
    if a.json:
        import json
        print(json.dumps([{"file": f, "line": i, "rule": n, "message": f"ui_kit: {n} outside the kit: {t[:100]}"} for f, i, n, t in v]))
        return 1 if v else 0
    if a.list or v:
        for f, i, n, t in v:
            print(f"{f}:{i}: [{n}] {t[:110]}")
    print(f"ui_kit_guard: {len(v)} violation(s) in {len(files)} files")
    return 1 if v else 0


if __name__ == "__main__":
    sys.exit(main())
