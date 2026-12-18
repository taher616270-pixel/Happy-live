// Unit tests for the C2 crash hardening: central text sanitization
// (lib/src/core/utils/text_sanitizer.dart, package `general`).
//
// The crash `Invalid argument(s): string is not well-formed UTF-16`
// (`_NativeParagraphBuilder.addText`) is caused ONLY by LONE (unpaired) UTF-16
// surrogate code units. `String.sanitizedForDisplay` therefore strips only
// those (plus render-breaking C0 controls / DEL and a single leading BOM) and
// MUST preserve everything that real content needs: ZWJ emoji sequences, the
// Arabic ZWNJ, zero-width space, variation selectors, and bidi marks/isolates.
// These tests pin that contract.
//
// Non-printable / bidi code points are built with `String.fromCharCodes` (never
// embedded as invisible literals) so the cases stay reviewable and exact.

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/utils/text_sanitizer.dart';

void main() {
  group('String.sanitizedForDisplay', () {
    // ---- Clean content: untouched, same instance (zero-alloc fast path). ----

    // ---- PRESERVED: things the old sanitizer wrongly stripped. ----

    // ---- STRIPPED: lone surrogates (the actual crash cause). ----

    // ---- STRIPPED: render-breaking C0 controls / DEL and a leading BOM. ----

    // ---- Mixed real content: hidden crash payload removed, content kept. ----

    test('mixed Arabic + emoji + bidi + lone surrogate: only lone is dropped',
        () {
      // 'أحمد' + RLM + ' 😀 Ali' + lone high surrogate at the end.
      final s = 'أحمد${String.fromCharCode(0x200F)} 😀 Ali'
          '${String.fromCharCode(0xD83D)}';
      final expected = 'أحمد${String.fromCharCode(0x200F)} 😀 Ali';
      expect(s.sanitizedForDisplay, expected);
    });
  });
}
