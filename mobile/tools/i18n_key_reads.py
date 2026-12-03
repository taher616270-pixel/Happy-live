#!/usr/bin/env python3
"""Where the app reads a translation key, in every form the code really uses. tools/i18n_coverage.py asks this module which keys
the code looks up; the old reading saw only `Strings.member.tr()` and a member handed straight to a text argument, so a member
inside `(isMuted ? A.x : A.y).tr()` was never checked against the server.

A key is READ when the code reaches a translator with it. The `form` of a read:

  direct        Strings.member.tr()        'text'.tr()        tr(Strings.member)
  ternary       (c ? A.x : A.y).tr()       the member is one branch of the expression that is translated
  coalesce      (a ?? A.x).tr()            tr(title ?? A.x)
  assigned:n    final n = c ? A.x : A.y; ... n.tr()     a variable, field, parameter default, getter or return named n that is translated
  argument:n    TextWidget(A.x)   AppChip(label: A.x)   a call whose parameter n is translated inside the callee
  element:n     [A.x]  (id, A.x)  tab(A.x)  {'titleKey': A.x}   a list, map, record or enum constant whose field n is translated elsewhere
  interpolated  '${A.x}'                   inside a `${}` of a string, followed to where the whole string goes
(the tags combine: `ternary+argument:title`)

A name counts as translated when lib calls `.tr()` on it (`tab.titleKey.tr()` translates `titleKey`), or hands it to a parameter that
is translated, or returns it from a function whose result is translated. That is what makes `AppChip(label: A.x)` a read.

A member that is only handed to an argument named like text (`title:`, `label:`, ... SHOWN_NAMES) or is the first argument of a call
is SHOWN: nothing proves the callee translates it, but the old reading counted it and this one keeps doing so.

What cannot be followed is never dropped. A member that reaches no translator and is not shown is UNPROVEN (the coverage tool counts
them and `--unproven` lists them: a comparison, a font name, a toast that is given the English key untranslated), a literal built at
run time (`'$name x'.tr()`) is DYNAMIC, and a name that is translated but that nothing in lib writes a text to (`state.message.tr()`
with the text coming from the server) has NO SOURCE.

The module reads source text only (no Dart analyzer). Comments are dropped, a string is one token whose `${}` code is a region of
its own, brackets are matched, and the value is followed outwards from the member through ternary / `??` / parentheses / switch arms
to the place it goes: a translator, an argument, a name, a collection or a return. A literal is a key only where that is sure
(a `.tr()` right there, a name translated in the same file, a field of a value class): a log message handed to a `message`
parameter is not."""
import bisect
import collections
import functools
import re

# What a string literal spells: the escapes Dart decodes and the brand, which stays the token `{appName}` (LocaleKeys swaps it at run time).
BRAND_TOKEN = "{appName}"
BRAND_REF = re.compile(r"\$\{?appName\}?")
UNICODE_ESCAPE = re.compile(r"\\u\{?([0-9a-fA-F]{1,6})\}?")
ESCAPES = {"n": "\n", "r": "\r", "t": "\t", "b": "\b", "f": "\f", "v": "\v", "\\": "\\", "'": "'", '"': '"', "$": "$"}
ARABIC = re.compile(r"[\u0600-\u06ff]")

Tok = collections.namedtuple("Tok", "kind s e t info")
Lit = collections.namedtuple("Lit", "body raw interps")
Dest = collections.namedtuple("Dest", "kind name callee pos tags")
Read = collections.namedtuple("Read", "key offset form")
Unproven = collections.namedtuple("Unproven", "key offset why")
Dynamic = collections.namedtuple("Dynamic", "offset text")
FileReads = collections.namedtuple("FileReads", "reads unproven dynamic")

_TOKEN = re.compile(
    r"""
    (?=(\s*(?://[^\n]*\s*)*))\1
    (?:
      (?P<bc>/\*)
    | (?P<str>r?(?:'''|\"\"\"|'|"))
    | (?P<id>[A-Za-z_$][A-Za-z0-9_$]*)
    | (?P<num>0[xX][0-9a-fA-F]+|\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)
    | (?P<op>\.\.\.\??|\?\?=?|\?\.|\.\.|=>|==|!=|<=|>=|&&|\|\||\+\+|--|[-+*/%&|^~]=|<<=?|>>>?=?|[^\s])
    )""", re.X)
OPENERS, CLOSERS = "([{", ")]}"
PAIR = {")": "(", "]": "[", "}": "{"}
ASSIGN = {"=", "??=", "+=", "-=", "*=", "/=", "%=", "|=", "&=", "^=", "~/=", "<<=", ">>=", ">>>="}
STOP_WORDS = {"return", "case", "else", "yield", "throw", "assert", "default"}
RETURNS = {"return", "yield"}
NOT_CALLS = {"if", "for", "while", "switch", "catch", "return", "await", "case", "else", "in", "yield", "throw", "assert", "is", "as",
             "new", "const", "final", "var", "do", "with", "on", "when", "late", "static", "extends", "implements", "super", "this",
             "get", "set", "async"}
CONTROL = {"if", "for", "while", "switch", "catch"}
# The names of the arguments that hold text a person reads. A member written to one of them, or handed as the first argument of a
# call, is SHOWN even when nothing proves that the callee translates it (the old reading counted these, so does this one).
SHOWN_NAMES = ("hintText", "labelText", "helperText", "errorText", "counterText", "prefixText", "suffixText", "tooltip", "semanticLabel",
               "semanticsLabel", "title", "subtitle", "label", "hint", "text", "message", "msg", "content", "description", "buttonText",
               "confirmText", "cancelText", "placeholder", "header", "caption", "emptyText", "errorMessage", "successMessage",
               "actionLabel", "okText", "body")
PARAM_NOISE = {"required", "final", "const", "this", "super", "covariant", "late", "var"}
NOT_TEXT_NAMES = {"id"}     # translating `(m.displayName ?? m.id).tr()` does not make every `id:` argument a text
NOT_TEXT_ARGS = {"fontFamily", "fontFamilyFallback", "package"}    # an argument that holds a name, never a text: not listed as unproven
MAX_DEPTH = 8


def _skip_block_comment(text, i):
    depth, n = 0, len(text)
    while i < n:
        if text.startswith("/*", i):
            depth, i = depth + 1, i + 2
        elif text.startswith("*/", i):
            depth, i = depth - 1, i + 2
            if depth == 0:
                return i
        else:
            i += 1
    return n


def _skip_interpolation(text, i, stop):
    """[i] is just after `${`: the index just after the `}` that closes it."""
    depth = 1
    while i < stop:
        m = _TOKEN.match(text, i, stop)
        if not m:
            break
        kind, s = m.lastgroup, m.start(m.lastgroup)
        if kind == "bc":
            i = _skip_block_comment(text, s)
        elif kind == "str":
            i = scan_string(text, s, stop)[0]
        else:
            if kind == "op":
                depth += {"{": 1, "}": -1}.get(m.group(kind), 0)
                if depth == 0:
                    return m.end()
            i = m.end()
    return stop


def scan_string(text, i, stop):
    """The string literal that starts at [i] (an optional `r`, then the quote): (end, Lit). `Lit.interps` are the (start, end)
    spans of the code inside each `${}` and of the name after each `$`."""
    j, raw = i, False
    if text[j] == "r":
        raw, j = True, j + 1
    q = text[j]
    trip = text.startswith(q * 3, j)
    j += 3 if trip else 1
    body_start, interps = j, []
    while j < stop:
        c = text[j]
        if c == "\\" and not raw:
            j += 2
            continue
        if c == "$" and not raw and j + 1 < stop:
            nx = text[j + 1]
            if nx == "{":
                end = _skip_interpolation(text, j + 2, stop)
                interps.append((j + 2, end - 1))
                j = end
                continue
            if nx.isalpha() or nx == "_":
                k = j + 2
                while k < stop and (text[k].isalnum() or text[k] == "_"):
                    k += 1
                interps.append((j + 1, k))
                j = k
                continue
        if trip:
            if text.startswith(q * 3, j):
                return j + 3, Lit(text[body_start:j], raw, interps)
        elif c == q:
            return j + 1, Lit(text[body_start:j], raw, interps)
        elif c == "\n":
            return j, Lit(text[body_start:j], raw, interps)
        j += 1
    return stop, Lit(text[body_start:stop], raw, interps)


def tokenize(text, start=0, stop=None):
    """The tokens of text[start:stop]: Tok(kind, s, e, t, info). Comments and blanks are dropped; a string is one token
    ('str', info=Lit); offsets are offsets in [text]."""
    stop = len(text) if stop is None else stop
    out, i, match, new = [], start, _TOKEN.match, tuple.__new__
    append = out.append
    while i < stop:
        m = match(text, i, stop)
        if not m:
            break
        kind = m.lastgroup
        s = m.start(kind)
        if kind == "str":
            end, lit = scan_string(text, s, stop)
            append(new(Tok, ("str", s, end, text[s:end], lit)))
            i = end
        elif kind == "bc":
            i = _skip_block_comment(text, s)
        else:
            i = m.end()
            append(new(Tok, (kind, s, i, text[s:i], None)))
    return out


_LINE_COMMENT = re.compile(r"//[^\n]*")
_NOT_A_BREAK = re.compile(r"[^\r\n]")


def comment_spans(text, start=0, stop=None):
    """The (start, end) of every comment in text[start:stop], in order, found the way tokenize() skips them: a `//` up to the end of its
    line, a `/* */` (a nested one belongs to it), also the ones in the code of a `${}`. A `//` or `/*` in the text of a string is none."""
    stop = len(text) if stop is None else stop
    i = start
    while i < stop:
        m = _TOKEN.match(text, i, stop)
        if not m:   # nothing but blanks and `//` comments is left (any other character would have been a token)
            for c in _LINE_COMMENT.finditer(text, i, stop):
                yield c.span()
            return
        for c in _LINE_COMMENT.finditer(m.group(1)):
            yield m.start(1) + c.start(), m.start(1) + c.end()
        kind = m.lastgroup
        s = m.start(kind)
        if kind == "bc":
            i = _skip_block_comment(text, s)
            yield s, i
        elif kind == "str":
            i, lit = scan_string(text, s, stop)
            for a, b in lit.interps:
                yield from comment_spans(text, a, b)
        else:
            i = m.end()


def blank_comments(text):
    """[text] with every comment turned into blanks, its line breaks kept: the same length, so an offset in the result is an offset in
    [text]. For what reads a declaration with a regular expression and must not find a commented-out one."""
    out, last = [], 0
    for a, b in comment_spans(text):
        out.append(text[last:a])
        out.append(_NOT_A_BREAK.sub(" ", text[a:b]))
        last = b
    out.append(text[last:])
    return "".join(out)


def regions(text):
    """The token lists of a file: its own code, then the code inside every `${}` and `$name` of every string, at any depth.
    Yields (tokens, parent) where parent is (the tokens that hold the string, the string's index in them), None for the file's own
    code; a parent is always yielded before its children."""
    todo = [(tokenize(text), None)]
    while todo:
        toks, parent = todo.pop()
        yield toks, parent
        for i, tk in enumerate(toks):
            if tk.kind == "str" and tk.info.interps:
                todo.extend((tokenize(text, a, b), (toks, i)) for a, b in tk.info.interps)


def brand_tokens(value):
    """[value] with the brand (`$appName`, `${StringManager.appName}`) written as the token `{appName}`."""
    return BRAND_REF.sub(BRAND_TOKEN, value.replace("${StringManager.appName}", BRAND_TOKEN))


def literal_value(lit):
    """The key a string literal spells: escapes decoded, the brand as `{appName}`. None when it has any other interpolation."""
    body = lit.body
    if lit.interps:
        body = brand_tokens(body)
        if re.search(r"(?<!\\)\$", body):
            return None
    if lit.raw:
        return body
    out, i = [], 0
    while i < len(body):
        c = body[i]
        if c == "\\" and i + 1 < len(body):
            nxt = body[i + 1]
            if nxt == "u":
                m = UNICODE_ESCAPE.match(body, i)
                if m:
                    out.append(chr(int(m.group(1), 16)))
                    i = m.end()
                    continue
            out.append(ESCAPES.get(nxt, nxt))
            i += 2
            continue
        out.append(c)
        i += 1
    return "".join(out)


def text_like(s, strict=True):
    """[s] is text a person reads: it has a letter in it and, when [strict], is not an id, a route, a path, a colour or a date format."""
    t = re.sub(r"\$\{[^}]*\}|\$\w+", "", s).strip()
    if not (re.search(r"[A-Za-z]", t) or ARABIC.search(t)):
        return False
    if not strict:
        return True
    if ARABIC.search(t):
        return True
    if "://" in t or t.startswith(("/", "#", "assets/", "lib/")) or re.search(r"\.(png|jpg|jpeg|webp|svg|json|mp3|svga|mp4|dart)$", t, re.I):
        return False
    if re.fullmatch(r"[a-z][A-Za-z0-9_.\-:]*", t):  # identifier / snake / camel: a key, an id, an event name
        return False
    if re.fullmatch(r"[A-Z0-9_]+", t) and " " not in t:
        return False
    if re.fullmatch(r"[hHmsSdyMEaKkz:/.,\- ]+", t):  # a date/time format
        return False
    return " " in t or t[0].isupper()


class Region:
    """One piece of code with its brackets matched. The walkers follow a value outwards from where it is written."""

    def __init__(self, toks, parent=None):
        self.t = toks
        self.parent = parent    # (the Region that holds the string, its index) for the code inside a `${}`
        self.match = {}
        self.enclosing = [None] * len(toks)     # the innermost opener that holds token i
        self.commas = {}                        # opener -> the commas that sit directly in it
        stack = []
        for i, tk in enumerate(toks):
            if stack:
                self.enclosing[i] = stack[-1]
            if tk.kind != "op":
                continue
            if tk.t in OPENERS:
                stack.append(i)
            elif tk.t in CLOSERS:
                want = PAIR[tk.t]
                for d in range(len(stack) - 1, -1, -1):
                    if toks[stack[d]].t == want:
                        o = stack[d]
                        del stack[d:]
                        self.match[o], self.match[i] = i, o
                        break

    def op(self, i, *ops):
        return 0 <= i < len(self.t) and self.t[i].kind == "op" and self.t[i].t in ops

    def id(self, i, *names):
        return 0 <= i < len(self.t) and self.t[i].kind == "id" and (not names or self.t[i].t in names)

    def question_before(self, j):
        """The index of the `?` that the ternary `:` at [j] closes; None when the colon is a label (named argument, map key, case)."""
        t, need, k = self.t, 1, j - 1
        while k >= 0:
            tk = t[k]
            if tk.kind == "op":
                s = tk.t
                if s in CLOSERS:
                    k = self.match.get(k, k) - 1
                    continue
                if s in OPENERS or s in (",", ";", "=>") or s in ASSIGN:
                    return None
                if s == ":":
                    need += 1
                elif s == "?":
                    need -= 1
                    if need == 0:
                        return k
            elif tk.kind == "id" and tk.t in STOP_WORDS:
                return None
            k -= 1
        return None

    def slot(self, a, b):
        """The ternary / `??` expression that holds tokens a..b: (left, right). [left] is the token that bounds it on the left (an
        opener, `,`, `;`, `=`, `=>`, a label `:`, a keyword; -1 at the start) and [right] the one that bounds it on the right (a
        closer, `,`, `;`, ...; len(t) at the end)."""
        t, n = self.t, len(self.t)
        j, pending = a - 1, 0
        while j >= 0:
            tk = t[j]
            if tk.kind == "op":
                s = tk.t
                if s in CLOSERS:
                    m = self.match.get(j)
                    if m is None:
                        break
                    j = m - 1
                    continue
                if s in OPENERS or s in (",", ";", "=>") or s in ASSIGN:
                    break
                if s == ":":
                    q = self.question_before(j)
                    if q is None:
                        break
                    j = q - 1
                    continue
                if s == "?":
                    pending += 1
            elif tk.kind == "id" and tk.t in STOP_WORDS:
                break
            j -= 1
        return j, self.expression_end(b + 1, pending)

    def expression_end(self, k, need=0):
        """From [k] forwards: the index of the token that ends the ternary / `??` expression (a closer, `,`, `;`, ...)."""
        t, n = self.t, len(self.t)
        while k < n:
            tk = t[k]
            if tk.kind == "op":
                s = tk.t
                if s in OPENERS:
                    m = self.match.get(k)
                    if m is None:
                        break
                    k = m + 1
                    continue
                if s in CLOSERS or s in (",", ";", "=>") or s in ASSIGN:
                    break
                if s == "?":
                    need += 1
                elif s == ":":
                    if need == 0:
                        break
                    need -= 1
            k += 1
        return k

    def commas_of(self, o):
        """The indices of the commas that sit directly in the bracket opened at [o] (not in a bracket inside it)."""
        if o not in self.commas:
            close = self.match.get(o, len(self.t))
            self.commas[o] = [i for i in range(o + 1, close) if self.t[i].kind == "op" and self.t[i].t == "," and self.enclosing[i] == o]
        return self.commas[o]

    def container(self, left):
        """The bracket that holds an expression bounded on the left by [left]: (opener or None, label or None, position). The label
        is the name before a `:` (a named argument, or the key of a map written with a string)."""
        t = self.t
        if self.op(left, *OPENERS):
            return left, None, 0
        if self.op(left, ":"):
            label = None
            if left > 0 and t[left - 1].kind == "id" and not self.op(left - 2, ".", "?."):
                label = t[left - 1].t
            elif left > 0 and t[left - 1].kind == "str":
                label = literal_value(t[left - 1].info)
            return self.enclosing[left], label, 0
        if self.op(left, ","):
            o = self.enclosing[left]
            return o, None, (bisect.bisect_left(self.commas_of(o), left) + 1) if o is not None else 0
        return None, None, 0

    def is_call_paren(self, o):
        return o > 0 and self.t[o - 1].kind == "id" and self.t[o - 1].t not in NOT_CALLS

    def has_top_comma(self, o, close):
        return bool(self.commas_of(o))

    def is_literal_brace(self, o):
        """`{` opens a set / map literal rather than a block."""
        if o == 0:
            return False
        tk = self.t[o - 1]
        if tk.kind == "op":
            return tk.t in ("=", "(", ",", ":", "[", "?", "??", "=>", ">")
        return tk.kind == "id" and tk.t in ("const", "return")

    def enclosing_function(self, i):
        """The name of the function or method whose body holds token [i]; None when it is not found."""
        t, j = self.t, i - 1
        while j >= 0:
            tk = t[j]
            if tk.kind == "op":
                if tk.t in CLOSERS:
                    j = self.match.get(j, j) - 1
                    continue
                if tk.t == "{":
                    k = j - 1
                    while self.id(k, "async", "sync") or self.op(k, "*"):
                        k -= 1
                    if self.op(k, ")"):
                        o = self.match.get(k)
                        if o is not None and self.id(o - 1) and t[o - 1].t not in CONTROL:
                            return t[o - 1].t
                    elif self.id(k) and self.id(k - 1, "get", "set"):
                        return t[k].t
                    j = k
                    continue
            j -= 1
        return None

    def arrow_name(self, left):
        """The function or getter an `=>` at [left] belongs to; None for an anonymous function or a switch arm."""
        k = left - 1
        if self.op(k, ")"):
            o = self.match.get(k)
            if o is not None and self.id(o - 1) and self.t[o - 1].t not in NOT_CALLS:
                return self.t[o - 1].t
            return None
        if self.id(k) and self.id(k - 1, "get"):
            return self.t[k].t
        return None

    def switch_of_arm(self, left):
        """The `switch (x) { ... }` expression whose arm has its `=>` at [left]: (index of `switch`, index of its `}`); else None."""
        o = self.enclosing[left]
        if o is None or self.t[o].t != "{" or not self.op(o - 1, ")"):
            return None
        p = self.match.get(o - 1)
        close = self.match.get(o)
        if p is None or close is None or not self.id(p - 1, "switch"):
            return None
        return p - 1, close

    def branch(self, a, b, left, right):
        """None when tokens a..b are an operand of a bigger expression (`+`, `==`, `.method()`); else the tags: 'ternary' and
        'coalesce' for the operators that make them a branch."""
        t, tags = self.t, []
        if a - 1 > left:
            p = t[a - 1].t if t[a - 1].kind == "op" else ""
            if p == "?" or (p == ":" and self.question_before(a - 1) is not None):
                tags.append("ternary")
            elif p == "??":
                tags.append("coalesce")
            else:
                return None
        if b + 1 < right:
            nx = t[b + 1].t if t[b + 1].kind == "op" else ""
            if nx == ":":
                if "ternary" not in tags:
                    tags.append("ternary")
            elif nx == "??":
                if "coalesce" not in tags:
                    tags.append("coalesce")
            else:
                return None
        return tags

    def dests(self, a, b, tags=(), depth=0):
        """Where the value of tokens a..b goes: a list of Dest(kind, name, callee, pos, tags). kinds: 'tr' (translated right
        there), 'name' (stored or returned under [name]), 'arg' (positional argument [pos] of [callee]), 'none' ([name] says why the
        value is followed no further). The code inside a `${}` follows the string that holds it."""
        t = self.t
        if depth > MAX_DEPTH:
            return [Dest("none", "too deep", None, 0, tags)]
        while a > 0 and self.id(a - 1, "const", "new", "await"):
            a -= 1
        left, right = self.slot(a, b)
        branch = self.branch(a, b, left, right)
        if branch is None:
            compared = self.op(a - 1, "==", "!=") or self.op(b + 1, "==", "!=")
            return [Dest("none", "compared" if compared else "operand", None, 0, tags)]
        tags = tuple(tags) + tuple(x for x in branch if x not in tags)
        if left < 0 or self.op(left, ";"):
            if self.parent is None:
                return [Dest("none", "statement", None, 0, tags)]
            outer, i = self.parent
            first, last = i, i
            while first > 0 and outer.t[first - 1].kind == "str":
                first -= 1
            while last + 1 < len(outer.t) and outer.t[last + 1].kind == "str":
                last += 1
            return outer.dests(first, last, tags + ("interpolated",), depth + 1)
        lt = t[left]
        if lt.kind == "id":
            if lt.t in RETURNS:
                return [Dest("name", self.enclosing_function(left), None, 0, tags + ("return",))]
            return [Dest("none", lt.t, None, 0, tags)]
        if lt.kind == "op" and lt.t in ASSIGN:
            return [Dest("name", t[left - 1].t if self.id(left - 1) else None, None, 0, tags + ("assigned",))]
        if lt.kind == "op" and lt.t == "=>":
            name = self.arrow_name(left)
            if name is None:
                sw = self.switch_of_arm(left)
                if sw is not None:
                    return self.dests(sw[0], sw[1], tags, depth + 1)
            return [Dest("name", name, None, 0, tags + ("assigned",))]
        o, label, pos = self.container(left)
        if o is None:
            return [Dest("none", "no container", None, 0, tags)]
        close = self.match.get(o)
        if close is None:
            return [Dest("none", "unbalanced", None, 0, tags)]
        ot = t[o].t
        if ot == "(":
            if self.is_call_paren(o):
                callee = t[o - 1].t
                if callee == "tr" and not self.op(o - 2, ".", "?."):
                    return [Dest("tr", None, None, 0, tags)]
                if label is not None:
                    return [Dest("name", label, callee, 0, tags + ("argument",))]
                return [Dest("arg", None, callee, pos, tags + ("argument",))]
            if self.op(close + 1, ".", "?.") and self.id(close + 2, "tr") and self.op(close + 3, "("):
                return [Dest("tr", None, None, 0, tags)]
            if label is not None or self.has_top_comma(o, close):
                field = label if label is not None else "$%d" % (pos + 1)
                return [Dest("name", field, None, 0, tags + ("element",))] + self.dests(o, close, tags + ("element",), depth + 1)
            return self.dests(o, close, tags, depth + 1)
        if ot == "[":
            if o > 0 and (self.t[o - 1].kind == "id" and self.t[o - 1].t not in NOT_CALLS or self.op(o - 1, ")", "]")):
                return [Dest("none", "index", None, 0, tags)]
            return self.dests(o, close, tags + ("element",), depth + 1)
        if ot == "{" and self.is_literal_brace(o):
            here = [Dest("name", label, None, 0, tags + ("element",))] if label is not None else []
            return here + self.dests(o, close, tags + ("element",), depth + 1)
        return [Dest("none", "block" if ot == "{" else "other", None, 0, tags)]

    def chain_start(self, i):
        """The first token of the selector chain (`a.b?.c`) that ends at token [i]."""
        while self.op(i - 1, ".", "?.") and self.id(i - 2):
            i -= 2
        return i

    def chain_name(self, a, b):
        """The last name of tokens a..b when they are only a selector chain (`a.b?.c!`); else None."""
        t = self.t
        if b < a:
            return None
        e = b
        while self.op(e, "!") and e > a:
            e -= 1
        if not self.id(e):
            return None
        k = a
        while k < e:
            if not (self.id(k) and self.op(k + 1, ".", "?.")):
                return None
            k += 2
        return t[e].t if k == e else None

    def operands(self, a, b):
        """The branches of the ternary / `??` expression written in tokens a..b, as (start, end) token ranges: `c ? x : y ?? z`
        gives x, y and z, not the condition c. A group in parentheses is entered."""
        t, pieces, seps, start, i = self.t, [], [], a, a
        while i <= b:
            tk = t[i]
            if tk.kind == "op" and tk.t in OPENERS:
                i = self.match.get(i, i)
            elif tk.kind == "op" and tk.t in ("?", ":", "??"):
                pieces.append((start, i - 1))
                seps.append(tk.t)
                start = i + 1
            i += 1
        pieces.append((start, b))
        condition = set()
        for k, sep in enumerate(seps):
            if sep == "?":
                j = k
                condition.add(j)
                while j > 0 and seps[j - 1] == "??":
                    j -= 1
                    condition.add(j)
        res = []
        for k, (x, y) in enumerate(pieces):
            if k in condition or x > y:
                continue
            if self.op(x, "(") and self.match.get(x) == y:
                res.extend(self.operands(x + 1, y - 1))
            else:
                res.append((x, y))
        return res

    def arguments(self, o):
        """The argument expressions (start, end) of the call whose `(` is at [o], in order, named ones marked by their label."""
        close = self.match.get(o)
        if close is None:
            return []
        out, start, i = [], o + 1, o + 1
        while i <= close:
            if i == close or self.op(i, ","):
                if start < i:
                    label = None
                    s = start
                    if self.id(start) and self.op(start + 1, ":"):
                        label, s = self.t[start].t, start + 2
                    out.append((label, s, i - 1))
                start = i + 1
            elif self.op(i, *OPENERS):
                i = self.match.get(i, i)
            i += 1
        return out


Sig = collections.namedtuple("Sig", "pos named")


class Facts:
    """What the whole of lib says about translating: which names are translated, and how classes and functions are declared."""

    def __init__(self, key_classes):
        self.key_classes = key_classes
        self.names = set()      # `x.titleKey.tr()` -> titleKey; `tabs[i].tr()` -> tabs; `label(x).tr()` -> label; `p.$2.tr()` -> $2
        self.sites = {}         # a name that `.tr()` is called on -> [calls, (path, offset) of the first]
        self.local = collections.defaultdict(set)    # path -> the names `.tr()` is called on in that file
        self.sigs = collections.defaultdict(list)    # class, enum or function name -> [Sig] (one per declaration)
        self.classes = set()
        self.consts = collections.defaultdict(set)   # enum constant -> the enums that declare it
        self.patterns = collections.defaultdict(lambda: collections.defaultdict(set))   # path -> position -> names a record is taken apart into
        self.where = None       # the file being read

    # -- what `.tr()` is called on ------------------------------------------------------------------------------------------

    def add_translations(self, R):
        t = R.t
        for k in range(1, len(t) - 1):
            if t[k].kind != "id" or t[k].t != "tr" or not R.op(k + 1, "("):
                continue
            if R.op(k - 1, ".", "?."):
                self.add_receiver(R, k - 2)
            elif not (k > 0 and t[k - 1].kind == "id" and t[k - 1].t not in NOT_CALLS):
                args = R.arguments(k + 1)
                if args:
                    self.add_value(R, args[0][1], args[0][2])

    def note_site(self, name, offset):
        site = self.sites.setdefault(name, [0, (self.where, offset)])
        site[0] += 1
        if name not in NOT_TEXT_NAMES:
            self.names.add(name)
            self.local[self.where].add(name)

    def add_receiver(self, R, e):
        t = R.t
        while R.op(e, "!"):
            e -= 1
        if e < 0:
            return
        tk = t[e]
        if tk.kind == "op" and tk.t == ")":
            o = R.match.get(e)
            if o is None:
                return
            if R.is_call_paren(o):
                self.note_site(t[o - 1].t, tk.s)
            else:
                self.add_value(R, o + 1, e - 1)
        elif tk.kind == "op" and tk.t == "]":
            o = R.match.get(e)
            if o is not None and R.id(o - 1):
                self.note_site(t[o - 1].t, tk.s)
            if o is not None and o + 2 == e and t[o + 1].kind == "str":
                key = literal_value(t[o + 1].info)
                if key:
                    self.note_site(key, tk.s)
        elif tk.kind == "id":
            if not (R.op(e - 1, ".") and R.id(e - 2) and t[e - 2].t in self.key_classes):
                self.note_site(tk.t, tk.s)

    def add_value(self, R, a, b):
        """The names and calls that make up the value written in tokens a..b are translated."""
        t = R.t
        for x, y in R.operands(a, b):
            name = R.chain_name(x, y)
            if name is not None:
                if not (y - x >= 2 and t[x].t in self.key_classes):
                    self.note_site(name, t[y].s)
            elif R.id(x) and R.op(x + 1, "(") and R.match.get(x + 1) == y:
                self.note_site(t[x].t, t[y].s)

    # -- how classes and functions are declared --------------------------------------------------------------------------------

    def add_declarations(self, R):
        t = R.t
        for i, tk in enumerate(t):
            if tk.kind != "id":
                continue
            if tk.t in ("class", "enum") and R.id(i + 1):
                self.classes.add(t[i + 1].t)
                if tk.t == "enum":
                    self.add_enum(R, i)
            elif R.op(i + 1, "(") and tk.t not in NOT_CALLS and self.is_declaration(R, i):
                self.sigs[tk.t].append(self.signature(R, i + 1))

    def add_patterns(self, R):
        """`for (final (title, uri) in rows)` and `final (a, b) = pair`: the names a record is taken apart into, by position."""
        t = R.t
        for i, tk in enumerate(t):
            if tk.kind != "id" or tk.t not in ("final", "var") or not R.op(i + 1, "("):
                continue
            close = R.match.get(i + 1)
            if close is None or not (R.id(close + 1, "in") or R.op(close + 1, "=")):
                continue
            for pos, (_, x, y) in enumerate(R.arguments(i + 1)):
                names = [u.t for u in t[x:y + 1] if u.kind == "id" and u.t not in PARAM_NOISE]
                if names:
                    self.patterns[self.where][pos].add(names[-1])

    def is_declaration(self, R, i):
        """`Type name(...) {`, `name(...) =>`, `const Name(this.a);`: the name at [i] is declared here, not called."""
        close = R.match.get(i + 1)
        if close is None:
            return False
        body = R.op(close + 1, "{", "=>", ":") or R.id(close + 1, "async")
        p = R.t[i - 1] if i > 0 else None
        if p is None:
            return body
        if p.kind == "id" and p.t in ("const", "factory", "external"):
            return body or R.op(close + 1, ";")
        if p.kind == "id" and p.t not in NOT_CALLS or p.kind == "op" and p.t in (">", "?", "]", "*"):
            return body or R.op(close + 1, ";")
        return p.kind == "op" and p.t in ("{", "}", ";", ")") and body

    def add_enum(self, R, i):
        t = R.t
        name, k = t[i + 1].t, i + 2
        while k < len(t) and not R.op(k, "{"):
            k += 1
        close = R.match.get(k)
        if close is None:
            return
        k += 1
        while k < close:
            if R.op(k, ";"):
                break
            if R.op(k, *OPENERS):
                k = R.match.get(k, k) + 1
                continue
            if R.id(k) and R.op(k + 1, "(") and not R.op(k - 1, "."):
                self.consts[t[k].t].add(name)
            k += 1

    def signature(self, R, o):
        """The parameters of the list that opens at [o]: `(this.a, String b, [c], {required this.d})` -> Sig([a, b, c], {d})."""
        t, close = R.t, R.match.get(o)
        pos, named, start, j, in_named = [], set(), o + 1, o + 1, False
        while j <= close:
            if R.op(j, "{") and not in_named:
                in_named, start = True, j + 1
            elif j == close or R.op(j, ",") or (in_named and R.op(j, "}")):
                seg = []
                for x in t[start:j]:
                    if x.kind == "op" and x.t == "=":
                        break
                    if x.kind == "id" and x.t not in PARAM_NOISE:
                        seg.append(x.t)
                if seg:
                    (named.add(seg[-1]) if in_named else pos.append(seg[-1]))
                start = j + 1
            elif R.op(j, "["):
                start = j + 1
            elif R.op(j, "(", "{"):
                j = R.match.get(j, j)
            j += 1
        return Sig(pos, named)

    def parameters_of(self, callee, position):
        """The names the argument at [position] of a call to [callee] is written to, over every declaration of that name."""
        out = set()
        for name in [callee] + sorted(self.consts.get(callee, ())):
            for sig in self.sigs.get(name, ()):
                if position < len(sig.pos):
                    out.add(sig.pos[position])
        return out

    def route(self, d, path, literal=False):
        """How the value that goes to [d] (in the file [path]) reaches a translator: 'sure' (a `.tr()`, or a name or parameter that
        is translated), 'shown' (it is only handed to a text argument) or None. A literal has only the sure ways that cannot be a
        coincidence of names: a `.tr()` there, a name that is translated in the same file, a field of a value class."""
        if d.kind == "tr":
            return "sure"
        if d.kind == "name":
            if literal:
                if d.callee is not None:
                    ok = d.callee in self.classes and d.name in self.names and any(d.name in s.named for s in self.sigs.get(d.callee, ()))
                else:
                    ok = d.name in self.local[path]
                return "sure" if ok else None
            if d.name in self.names:
                return "sure"
            if d.name and d.name[0] == "$" and d.name[1:].isdigit() and self.patterns[path][int(d.name[1:]) - 1] & self.names:
                return "sure"
            return "shown" if d.name in SHOWN_NAMES else None
        if d.kind == "arg" and not literal:
            if self.parameters_of(d.callee, d.pos) & self.names:
                return "sure"
            return "shown" if d.pos == 0 else None
        return None

    def fed(self, d, path):
        """The translated names a value that goes to [d] is written to."""
        out = set()
        if d.kind == "name":
            if d.name in self.names:
                out.add(d.name)
            if d.name and d.name[0] == "$" and d.name[1:].isdigit():
                out |= self.patterns[path][int(d.name[1:]) - 1] & self.names
        elif d.kind == "arg":
            out |= self.parameters_of(d.callee, d.pos) & self.names
        return out


class KeyReads:
    """The keys read by every file of lib: `KeyReads(members, sources, texty)`, then `of(path)` gives the FileReads of one file.

    members   (class, member) -> [keys] of the *Strings classes and StringManager
    sources   path -> source text of every file of lib (the whole of lib is needed: a translated name is learnt from other files)
    texty     texty(key) -> True when a key reads like text a person sees (a member that is only SHOWN, or UNPROVEN, counts then)
    skip      path -> [(start, end)] source spans that declare keys (a Strings class body): literals inside them are not reads
    ignore    path -> [(start, end)] source spans where a member is not a read (the declaration of an alias of another member)"""

    def __init__(self, members, sources, texty=lambda key: True, skip=None, ignore=None):
        self.members, self.sources, self.texty = members, sources, functools.lru_cache(maxsize=None)(texty)
        self.skip, self.ignore = skip or {}, ignore or {}
        self.key_classes = {c for c, _ in members} | {"StringManager"}
        self.facts = Facts(self.key_classes)
        self.regions = {}
        for path, text in sources.items():
            self.facts.where = path
            regs, by_tokens = [], {}
            for toks, parent in regions(text):
                R = Region(toks, (by_tokens[id(parent[0])], parent[1]) if parent else None)
                by_tokens[id(toks)] = R
                regs.append(R)
            self.regions[path] = regs
            for R in regs:
                self.facts.add_translations(R)
            self.facts.add_declarations(regs[0])
            self.facts.add_patterns(regs[0])
        self.cache = {}
        self.nosource = None
        self.resolve_by_use()

    # -- leaves -----------------------------------------------------------------------------------------------------------------

    def leaves(self, path):
        """Every place a key is written in [path]: (region, first token, last token, keys or None for a literal)."""
        skip, ignore = self.skip.get(path, ()), self.ignore.get(path, ())
        for R in self.regions[path]:
            t, n, i = R.t, len(R.t), 0
            while i < n:
                tk = t[i]
                if tk.kind == "id" and tk.t in self.key_classes and R.op(i + 1, ".") and R.id(i + 2):
                    keys = self.members.get((tk.t, t[i + 2].t))
                    if keys and not any(a <= tk.s < b for a, b in ignore):
                        yield R, i, i + 2, keys
                    i += 3
                elif tk.kind == "str":
                    j = i
                    while j + 1 < n and t[j + 1].kind == "str":
                        j += 1
                    if not R.id(i - 1, "import", "export", "part", "library") and not any(a <= tk.s < b for a, b in skip):
                        yield R, i, j, None
                    i = j + 1
                else:
                    i += 1

    def literal_key(self, R, a, b):
        """The key an adjacent run of string literals spells (None when it is built at run time)."""
        parts = [literal_value(R.t[k].info) for k in range(a, b + 1)]
        return None if any(p is None for p in parts) else "".join(parts)

    def form(self, d):
        tags = list(d.tags)
        if not tags:
            return "direct"
        if d.kind == "name" and d.name:
            return "+".join(tags) + ":" + d.name
        if d.kind == "arg":
            return "+".join(tags) + ":" + d.callee
        return "+".join(tags)

    def judge(self, path, R, a, b, literal=False):
        """(route, the Dest that has it, every Dest the value written in tokens a..b goes to): see Facts.route."""
        if R.op(b + 1, ".", "?.") and R.id(b + 2, "tr") and R.op(b + 3, "("):
            d = Dest("tr", None, None, 0, ())
            return "sure", d, [d]
        ds = R.dests(a, b)
        shown = None
        for d in ds:
            route = self.facts.route(d, path, literal)
            if route == "sure":
                return route, d, ds
            if route == "shown" and shown is None:
                shown = d
        return ("shown", shown, ds) if shown else (None, None, ds)

    # -- results ----------------------------------------------------------------------------------------------------------------

    def of(self, path):
        if path not in self.cache:
            self.cache[path] = self.compute(path)
        return self.cache[path]

    def compute(self, path):
        reads, unproven, dynamic = [], [], []
        for R, a, b, keys in self.leaves(path):
            offset = R.t[a].s
            if keys is not None:
                route, d, ds = self.judge(path, R, a, b)
                if route == "sure":
                    reads.extend(Read(k, offset, self.form(d)) for k in keys)
                elif route == "shown":
                    reads.extend(Read(k, offset, self.form(d)) for k in keys if self.texty(k))
                elif not self.not_text(ds):
                    unproven.extend(Unproven(k, offset, self.why(ds[0])) for k in keys if self.texty(k))
                continue
            value = self.literal_key(R, a, b)
            if value is None:
                if R.op(b + 1, ".", "?.") and R.id(b + 2, "tr") and R.op(b + 3, "("):
                    dynamic.append(Dynamic(offset, " ".join(R.t[k].t for k in range(a, b + 1))[:80]))
                continue
            if value.strip() and self.texty(value):
                route, d, _ = self.judge(path, R, a, b, True)
                if route:
                    reads.append(Read(value, offset, self.form(d)))
        return FileReads(reads, unproven, dynamic)

    def not_text(self, ds):
        """The value goes only where no text goes: it is compared with something, or it is a font name."""
        return ds[0].kind == "none" and ds[0].name == "compared" or ds[0].kind == "name" and ds[0].name in NOT_TEXT_ARGS

    def why(self, d):
        if d.kind == "name":
            return "%s (%s) is never translated" % (d.name, "+".join(d.tags))
        if d.kind == "arg":
            return "argument %d of %s() is never translated" % (d.pos + 1, d.callee)
        return d.name or d.kind

    def without_source(self):
        """The names that `.tr()` is called on and that nothing in lib writes a member or a literal to: the text comes from outside
        (the server, a model) or from a path this module does not follow. [(name, calls, (path, offset) of the first)]."""
        if self.nosource is None:
            fed = collections.Counter()
            for path in self.sources:
                for R, a, b, keys in self.leaves(path):
                    if keys is not None:
                        for d in R.dests(a, b):
                            for name in self.facts.fed(d, path):
                                fed[name] += 1
            self.nosource = [(n, c, w) for n, (c, w) in sorted(self.facts.sites.items()) if not fed[n]]
        return self.nosource

    # -- names learnt from where a name is used ---------------------------------------------------------------------------------

    def resolve_by_use(self, rounds=4):
        """A function, getter or variable that a member is returned or assigned to is translated when the code that uses it
        translates it: `eventBadgeLabelKey(x)` is written to a `key` that gets `.tr()`; `subTitle` is handed to a widget's `text`."""
        open_leaves = []
        for path in self.sources:
            for R, a, b, keys in self.leaves(path):
                if keys is not None:
                    open_leaves.append((path, R, a, b))
        for _ in range(rounds):
            wanted, still_open = set(), []
            for path, R, a, b in open_leaves:
                route, d, ds = self.judge(path, R, a, b)
                if route != "sure":
                    still_open.append((path, R, a, b))
                    wanted.update(x.name for x in ds if x.kind == "name" and x.name)
            open_leaves = still_open
            wanted -= self.facts.names | NOT_TEXT_NAMES
            found = set()
            for path, regs in self.regions.items():
                for R in regs:
                    for i, tk in enumerate(R.t):
                        if tk.kind != "id" or tk.t not in wanted or tk.t in found or self.is_definition(R, i):
                            continue
                        a, b = R.chain_start(i), i
                        while R.op(b + 1, "(", "[") and R.match.get(b + 1) is not None:
                            b = R.match[b + 1]
                        if any(self.facts.route(d, path) == "sure" for d in R.dests(a, b)):
                            found.add(tk.t)
            if not found:
                return
            self.facts.names |= found
            self.cache.clear()
            self.nosource = None

    def is_definition(self, R, i):
        """The name at [i] is being declared or labelled (`name: x`, `name = x`, `Type name(...) {`), not used."""
        if R.op(i + 1, ":") and R.question_before(i + 1) is None:
            return True
        return R.op(i + 1, *ASSIGN) or (R.op(i + 1, "(") and self.facts.is_declaration(R, i))
