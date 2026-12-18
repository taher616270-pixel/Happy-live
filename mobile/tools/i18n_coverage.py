#!/usr/bin/env python3
"""Fails when the app shows a text that does not go through the translation system, or goes through it but has no Arabic on the
server. The only exception is the glossary KEEP list (ID, UID, URL, product names...). The count must be zero, there is no allowance.

  python tools/i18n_coverage.py --server-repo <backend> --feature profile
  python tools/i18n_coverage.py --server-repo <backend>                      # the base (what apply_features always keeps)
  python tools/i18n_coverage.py --server-repo <backend> --component person_look
  python tools/i18n_coverage.py --server-repo <backend> --json --feature profile
  python tools/i18n_coverage.py --server-repo <backend> --table              # per base/feature/component, exit 0
  python tools/i18n_coverage.py --server-repo <backend> --backend-slug live  # JSON verdict input for one backend slug
  python tools/i18n_coverage.py --server-repo <backend> --unproven           # what the key reading cannot follow (below)

--server-repo (or env I18N_SERVER_REPO) is the backend checkout: its Modules/*/Resources/i18n/app/ar.json and
database/i18n/app/ar.json are the Arabic the app can get. A line is exempt with `// i18n-ok` (a reason after it).

A key is looked up in every form the code really uses (tools/i18n_key_reads.py): `Strings.x.tr()`, a member that is one branch of a
ternary or `??` that is translated, a variable / field / getter / parameter default that is translated, a member handed to a
widget or a field that translates it inside, a list / map / record / enum constant whose field is translated, a switch arm, a `${}`.
What it cannot follow is listed by --unproven and counted at the end of every run: a member that reaches no translator
(UNPROVEN), a key built at run time (DYNAMIC), a translated name that nothing in lib writes a text to (NO SOURCE).

Rules
  missing_ar   a key the code looks up (.tr(), a *Strings / StringManager member) has no Arabic value on the server
  raw_text     a literal drawn as text without a key: Text(...), hint/label/title/tooltip/semanticLabel/message...: arguments, toast
               calls, validator results, `this.x = '...'` defaults and text constants outside the *Strings classes
Exit 1 when there is any violation (except --table)."""
import argparse, collections, glob, json, os, re, sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import ui_kit_guard as kit
import export_i18n_keys as ex
import i18n_key_reads as kr

ROOT, SRC = kit.ROOT, kit.SRC
FALLBACK_KEEP = ['ID', 'UID', 'URL', 'URI', 'API', 'Firebase', 'FCM', 'OTP', 'App Go', 'App Go Market', 'UTD', 'UTD Stream', 'UTD Games']

POSITIONAL = re.compile(r"(?<![\w.])(Text|TextWidget|SelectableText|AutoSizeText|showToast|AppToast\s*\.\s*(?:show|success|error|warning|info))\s*\(")
NAMED = re.compile(r"(?<![\w.])(" + "|".join(kr.SHOWN_NAMES) + r")\s*:\s*")
DEFAULT = re.compile(r"(?:this\.\w+|\bString\??\s+\w+)\s*=\s*")
CONSTANT = re.compile(r"\bstatic\s+(?:const|final)\s+(?:String\s+)?\w+\s*=\s*")
VALIDATOR = re.compile(r"(?<![\w.])validator\s*:")
TR_AFTER = re.compile(r"\s*\.\s*tr\s*\(")
ARABIC = kr.ARABIC


def keep_terms(server):
    p = Path(server) / "app" / "Support" / "I18n" / "Glossary.php"
    try:
        m = re.search(r"const\s+KEEP\s*=\s*\[(.*?)\]\s*;", p.read_text(encoding="utf-8"), re.S)
        if m:
            return re.findall(r"'((?:[^'\\]|\\.)*)'", m.group(1))
    except OSError:
        pass
    return FALLBACK_KEEP


def installed_feature_servers(roots):
    """The server/Resources/i18n/app/ar.json of every feature repo in [roots] that is installed in this tree.

    A root is a feature repo (app/ and server/ side by side). It is installed when one of the feature folders or components it carries under
    app/lib/src/{features,components} is in lib/src of this tree; a root with no such folder, or none present, is not read. The roots come from
    --feature-root, from I18N_FEATURE_ROOTS (os.pathsep list) and, as the CI lays them, from ../deps/* next to the tree."""
    found = []
    for root in roots:
        names = []
        for sub in ("features", "components"):
            d = os.path.join(root, "app", "lib", "src", sub)
            if os.path.isdir(d):
                names += [(sub, n) for n in os.listdir(d) if os.path.isdir(os.path.join(d, n))]
        if not any((ROOT / "lib" / "src" / sub / n).is_dir() for sub, n in names):
            continue
        f = os.path.join(root, "server", "Resources", "i18n", "app", "ar.json")
        if os.path.isfile(f):
            found.append(f)
    return found


def feature_roots(extra=()):
    roots = list(extra) + [r for r in os.environ.get("I18N_FEATURE_ROOTS", "").split(os.pathsep) if r]
    roots += sorted(glob.glob(os.path.join(os.path.dirname(str(ROOT)), "deps", "*")))
    return roots


def load_ar(server, feature_roots_list=()):
    files = glob.glob(os.path.join(server, "Modules", "*", "Resources", "i18n", "app", "ar.json"))
    files.append(os.path.join(server, "database", "i18n", "app", "ar.json"))
    files += installed_feature_servers(feature_roots(feature_roots_list))
    ar = {}
    found = 0
    for f in files:
        try:
            with open(f, encoding="utf-8") as fh:
                data = json.load(fh)
        except (OSError, ValueError):
            continue
        found += 1
        for k, v in data.items():
            if isinstance(v, str) and (v.strip() or k not in ar):
                ar[k] = v
    if not found:
        raise SystemExit("i18n_coverage: no i18n/app/ar.json under --server-repo %s" % server)
    return ar


class Ctx:
    def __init__(self, server, feature_roots_list=()):
        self.ar = load_ar(server, feature_roots_list)
        self.keep = keep_terms(server)
        # one pass over the glossary terms, longest first (a term is removed only as a whole word); answers are kept per string
        self.kept_words = re.compile(
            r"(?<![A-Za-z0-9])(?:%s)(?![A-Za-z0-9])" % "|".join(re.escape(t) for t in sorted(self.keep, key=len, reverse=True))) if self.keep else None
        self.only_kept_cache = {}
        self.cache = {}
        # all of lib, the kit included: a widget of the kit that translates its parameter is what makes a text handed to it a key
        self.lib = ex.lib_files(ROOT / "lib")
        # the dir a test hands in GUARD_EXTRA_ROOT (its probes, outside lib: see ui_kit_guard.base_files) is read like lib
        extra = os.environ.get("GUARD_EXTRA_ROOT", "")
        if extra:
            self.lib += ex.lib_files(Path(extra))
        declared = ex.declared_members({p: self.read(p) for p in self.lib})
        # (class, member) -> [keys]; the spans of the *Strings / StringManager classes; the spans of the declarations of an alias
        self.members, self.spans, self.alias_spans = declared.members, declared.spans, declared.aliases
        self.reader = None

    def read(self, p):
        if p not in self.cache:
            self.cache[p] = p.read_text(encoding="utf-8", errors="replace")
        return self.cache[p]

    def key_reads(self):
        """Where the code reads each key (tools/i18n_key_reads.py). Built once: it reads the whole of lib."""
        if self.reader is None:
            sources = {p: self.read(p) for p in self.lib}
            self.reader = kr.KeyReads(self.members, sources, texty=lambda k: texty(self, k, True),
                                      skip={p: self.spans_of(p) for p in sources}, ignore=self.alias_spans)
        return self.reader

    def spans_of(self, p):
        """The spans of the *Strings / StringManager class bodies of the file [p]."""
        if p not in self.spans:
            self.spans[p] = ex.strings_spans(kr.blank_comments(self.read(p)))
        return self.spans[p]

    def only_kept(self, s):
        got = self.only_kept_cache.get(s)
        if got is None:
            t = re.sub(r"\$\{[^}]*\}|\$\w+|\{\w+\}|%[sd]", "", s)
            if self.kept_words:
                t = self.kept_words.sub("", t)
            got = self.only_kept_cache[s] = not re.search(r"[A-Za-z؀-ۿ]", t)
        return got

    def arabic_ok(self, key):
        v = self.ar.get(key)
        if v is None or not v.strip():
            return False
        if ARABIC.search(v):
            return True
        return self.only_kept(v)  # "ID", "App Go": Arabic is the same word


def texty(ctx, s, strict):
    """A literal that is text a person reads (not an id, route, path or colour) and that is not only glossary terms."""
    return not ctx.only_kept(s) and kr.text_like(s, strict)


def read_literal(text, i):
    """The Dart string literal starting at [i] (a quote or r+quote) -> (end, value) or None. Triple quotes and raw are handled."""
    j = i
    raw = False
    if text[j] == "r" and j + 1 < len(text) and text[j + 1] in "'\"":
        raw, j = True, j + 1
    q = text[j]
    if q not in "'\"":
        return None
    trip = text.startswith(q * 3, j)
    j += 3 if trip else 1
    out = []
    while j < len(text):
        c = text[j]
        if c == "\\" and not raw and j + 1 < len(text):
            out.append(text[j:j + 2])
            j += 2
            continue
        if trip and text.startswith(q * 3, j):
            return j + 3, "".join(out)
        if not trip and c == q:
            return j + 1, "".join(out)
        if not trip and c == "\n":
            return None
        out.append(c)
        j += 1
    return None


def top_level(text, start, stop_comma=True, any_depth=False):
    """Literals of the expression that begins at [start], at bracket depth 0, until its end (a top-level `,`/`;` or the bracket
    that closes it). Yields (offset, end, value). A `.tr(` after a literal makes it a key: yielded with is_key=True."""
    depth, i, n = 0, start, len(text)
    while i < n:
        c = text[i]
        if c in "([{":
            depth += 1
        elif c in ")]}":
            depth -= 1
            if depth < 0:
                return
        elif c in ",;" and depth == 0 and stop_comma:
            return
        elif c in "'\"" or (c == "r" and i + 1 < n and text[i + 1] in "'\"" and not (text[i - 1].isalnum() or text[i - 1] == "_")):
            lit = read_literal(text, i)
            if lit:
                end, val = lit
                if depth == 0 or any_depth:
                    yield i, end, val, bool(TR_AFTER.match(text, end))
                i = end
                continue
        elif c == "/" and text.startswith("//", i):
            i = text.find("\n", i)
            if i < 0:
                return
            continue
        i += 1


def line_of(text, off):
    return text.count("\n", 0, off) + 1


def scan(ctx, files):
    out, used = [], collections.defaultdict(list)  # used: key -> [(file, line)]
    for p in files:
        text = ctx.read(p)
        rel = kit.rel_path(p)
        lines = text.splitlines()
        spans = ctx.spans_of(p)
        in_strings = lambda off: any(a <= off < b for a, b in spans)

        def add(rule, off, msg):
            ln = line_of(text, off)
            if "i18n-ok" in lines[ln - 1] or lines[ln - 1].lstrip().startswith("//"):
                return
            out.append((rel, ln, rule, msg))

        seen_raw = set()

        def raw(rule_off, litoff, val, strict, rule="raw_text", what=""):
            if litoff in seen_raw or in_strings(litoff) or not texty(ctx, val, strict):
                return
            seen_raw.add(litoff)
            add(rule, litoff, "%s hardcoded text not in the translation system: %s" % (what, val[:70]))

        for m in POSITIONAL.finditer(text):
            for off, end, val, is_key in top_level(text, m.end()):
                if not is_key:
                    raw(m.start(), off, val, False, what=m.group(1).split("(")[0].strip())
        for m in NAMED.finditer(text):
            name = m.group(1)
            for off, end, val, is_key in top_level(text, m.end()):
                if not is_key:
                    raw(m.start(), off, val, True, what=name + ":")
        for m in DEFAULT.finditer(text):
            for off, end, val, is_key in top_level(text, m.end()):
                if not is_key and (" " in val.strip() or ARABIC.search(val)):
                    raw(m.start(), off, val, True, what="default")
        for m in CONSTANT.finditer(text):
            if in_strings(m.start()):
                continue
            for off, end, val, is_key in top_level(text, m.end()):
                if not is_key and (" " in val.strip() or ARABIC.search(val)):
                    raw(m.start(), off, val, True, what="constant")
        for m in VALIDATOR.finditer(text):
            ln = line_of(text, m.start())
            indent = len(lines[ln - 1]) - len(lines[ln - 1].lstrip())
            end = m.end()
            for k in range(ln, min(ln + 40, len(lines))):
                s = lines[k]
                if k > ln and s.strip() and len(s) - len(s.lstrip()) <= indent:
                    break
                end += len(s) + 1
            window = text[m.end():end]
            for off, e2, val, is_key in top_level(window, 0, stop_comma=False, any_depth=True):
                if not is_key:
                    raw(m.start(), m.end() + off, val, True, what="validator")
        for r in ctx.key_reads().of(p).reads:
            if r.offset not in seen_raw:
                used[r.key].append((rel, line_of(text, r.offset)))
    for key, locs in used.items():
        if not ctx.arabic_ok(key):
            f, ln = locs[0]
            out.append((f, ln, "missing_ar", "no Arabic on the server for key: %s" % key[:80]))
    out = sorted(set(out))
    return out


def unseen(ctx, files):
    """What the key reading cannot follow in [files]: ([(file, line, key, why)] unproven members, [(file, line, text)] dynamic keys)."""
    reader = ctx.key_reads()
    unproven, dynamic = [], []
    for p in files:
        text, rel = ctx.read(p), kit.rel_path(p)
        found = reader.of(p)
        unproven += [(rel, line_of(text, u.offset), u.key, u.why) for u in found.unproven]
        dynamic += [(rel, line_of(text, d.offset), d.text) for d in found.dynamic]
    return sorted(set(unproven)), sorted(set(dynamic))


def print_unseen(ctx, files, details):
    unproven, dynamic = unseen(ctx, files)
    nosrc = ctx.key_reads().without_source()
    if details:
        for f, i, key, why in unproven:
            print(f"{f}:{i}: [unproven] {key[:60]!r}: {why}")
        for f, i, t in dynamic:
            print(f"{f}:{i}: [dynamic] {t}")
        for name, calls, (path, off) in nosrc:
            print(f"{kit.rel_path(path)}:{line_of(ctx.read(path), off)}: [no source] {name} ({calls} .tr() call(s))")
    print("i18n_coverage: %d unproven member(s), %d key(s) built at run time, %d translated name(s) with no source in lib%s"
          % (len(unproven), len(dynamic), len(nosrc), "" if details else " (--unproven lists them)"))


def files_for(a):
    if a.feature:
        return list(kit.dart_files(SRC / "features" / a.feature))
    if a.component:
        return list(kit.dart_files(SRC / "components" / a.component))
    return list(kit.base_files())


def rows(v):
    return [{"file": f, "line": i, "rule": r, "message": "i18n: " + t} for f, i, r, t in v]


def main():
    sys.stdout.reconfigure(encoding="utf-8")
    ap = argparse.ArgumentParser()
    ap.add_argument("--server-repo", default=os.environ.get("I18N_SERVER_REPO"))
    ap.add_argument("--feature-root", action="append", default=[], help="a feature repo (app/ and server/) whose server ar.json counts when the feature is installed; repeatable, also I18N_FEATURE_ROOTS and ../deps/*")
    ap.add_argument("--feature")
    ap.add_argument("--component")
    ap.add_argument("--table", action="store_true")
    ap.add_argument("--list", action="store_true")
    ap.add_argument("--unproven", action="store_true", help="list what the key reading cannot follow (never a violation)")
    ap.add_argument("--json", action="store_true")
    ap.add_argument("--backend-slug", metavar="SLUG", help="JSON verdict input for one backend feature slug (exit 0; exit 2 when a mapped folder is not in this checkout)")
    a = ap.parse_args()
    if not a.server_repo:
        ap.error("--server-repo (or env I18N_SERVER_REPO) is required")
    ctx = Ctx(a.server_repo, a.feature_root)
    if a.backend_slug:
        refusal = kit.not_in_checkout(a.backend_slug)
        if refusal:
            print("i18n_coverage: " + refusal, file=sys.stderr)
            return 2
        covered = a.backend_slug in kit.BACKEND_SLUGS
        v = []
        if covered:
            g = kit.groups()
            for i in kit.BACKEND_SLUGS[a.backend_slug]:
                for key in ("feature:" + i, "component:" + i):
                    v += scan(ctx, g.get(key, []))
        print(json.dumps({"covered": covered, "violations": rows(v)}, ensure_ascii=False))
        return 0
    if a.table:
        total, res = 0, []
        for k, files in kit.groups().items():
            v = scan(ctx, files)
            c = collections.Counter(r for _, _, r, _ in v)
            res.append((k, len(v), c))
            total += len(v)
        res.sort(key=lambda r: (r[0] != "base", -r[1]))
        for k, n, c in res:
            print(f"{k}\t{n}\t" + ", ".join(f"{x}:{y}" for x, y in c.most_common()))
        print("TOTAL\t%d" % total)
        return 0
    files = files_for(a)
    v = scan(ctx, files)
    if a.json:
        print(json.dumps(rows(v), ensure_ascii=False))
        return 1 if v else 0
    for f, i, r, t in v:
        print(f"{f}:{i}: [{r}] {t[:120]}")
    print(f"i18n_coverage: {len(v)} violation(s) in {len(files)} files")
    print_unseen(ctx, files, a.unproven)
    return 1 if v else 0


if __name__ == "__main__":
    sys.exit(main())
