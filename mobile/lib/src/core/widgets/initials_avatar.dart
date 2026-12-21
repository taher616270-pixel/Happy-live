import 'package:flutter/material.dart';
import 'package:general/src/core/ui/color_manager.dart';

/// Renders the first letter of a person/group name
/// on a deterministic background color. Used instead of the app logo whenever
/// a user/group has no picture, so the placeholder reads as theirs.
///
/// The background color is picked from a fixed palette by hashing the name, so
/// the same name always renders the same color across the app.
class InitialsAvatar extends StatelessWidget {
  const InitialsAvatar({
    super.key,
    required this.name,
    required this.size,
    this.borderRadius,
    this.fontSize,
  });

  final String name;
  final double size;

  /// What the letters are drawn from: a card that fills its box passes an unbounded size, and a gap or a font cannot be infinite.
  double get _measure => size.isFinite ? size : 40;
  final BorderRadius? borderRadius;
  final double? fontSize;

  static List<Color> get _palette => ColorManager.role.avatarInitials;

  static final RegExp _letter = RegExp(r'\p{L}', unicode: true);

  /// The first letter of the first word that has a letter (the owner's rule: one letter, so Arabic never
  /// joins into a word). Symbols, digits and emoji are
  /// not letters ("user #2397455" is "U", not "U#"); a name with no letter at all gives ''.
  @visibleForTesting
  static String initialsOf(String name) {
    final letters = <String>[
      for (final word in name.trim().split(RegExp(r'\s+')))
        if (_letter.firstMatch(_withoutArticle(word)) case final m?) m.group(0)!,
    ];
    return letters.take(1).join().toUpperCase();
  }

  /// The Arabic article "ال" is not the start of the name: "الجامعة" starts with "ج". A bare "ال" is kept.
  static String _withoutArticle(String word) =>
      word.replaceFirst(RegExp(r'^[اأإآ]ل(?=\p{L})', unicode: true), '');

  Color _backgroundFor(String key) {
    if (key.isEmpty) return _palette.first;
    var hash = 0;
    for (final code in key.codeUnits) {
      hash = (hash * 31 + code) & 0x7fffffff;
    }
    return _palette[hash % _palette.length];
  }

  /// The letter's ink: the accent's own ink (onAccent) when it reads on the disc at 4.5:1, otherwise black or white, whichever reads better.
  /// White on the dark look's green (#06A779) is 3.08:1, so the dark ink is what shows there.
  static Color _inkOn(Color disc) {
    final Color onAccent = ColorManager.role.onPrimary;
    return ColorManager.contrastRatio(onAccent, disc) >= 4.5 ? onAccent : ColorManager.inkOn(disc);
  }

  Widget _personGlyph() => Container(
        width: size,
        height: size,
        decoration: BoxDecoration(
          color: ColorManager.surfaceSunken,
          borderRadius: borderRadius ?? BorderRadius.circular(size / 2),
        ),
        alignment: Alignment.center,
        child: Icon(Icons.person,
            size: size * 0.55, color: ColorManager.secondaryText),
      );

  @override
  Widget build(BuildContext context) {
    if (name.trim().isEmpty) return _personGlyph();
    final initials = initialsOf(name);
    if (initials.isEmpty) return _personGlyph();
    final bg = _backgroundFor(name);
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: bg,
        borderRadius: borderRadius ?? BorderRadius.circular(size / 2),
      ),
      alignment: Alignment.center,
      // One Text per letter: two Arabic letters in one Text join into a word-like shape ("شج"); apart they read as initials.
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          for (final (i, code) in initials.runes.indexed) ...[
            if (i > 0) SizedBox(width: _measure * 0.08),
            Text(
              String.fromCharCode(code),
              style: TextStyle(
                color: _inkOn(bg),
                fontWeight: FontWeight.w700,
                fontSize: fontSize ?? (_measure * 0.4),
                height: 1,
              ),
            ),
          ],
        ],
      ),
    );
  }
}
