import 'dart:ui' show Brightness;

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/theme_images.dart';

/// The pictures of the active theme: kept by slot and look, replaced whole by every answer (so a theme changed leaves none behind), and anything that is not `{slot: {look: link}}` is no picture.
void main() {
  tearDown(ThemeImages.reset);

  test('a picture is found by its slot and the look asked; another look, another slot or nothing answers null', () {
    ThemeImages.apply({'header_image': {'light': 'https://x/l.png', 'dark': 'https://x/d.png'}});
    expect(ThemeImages.urlFor('header_image', Brightness.light), 'https://x/l.png');
    expect(ThemeImages.urlFor('header_image', Brightness.dark), 'https://x/d.png');
    expect(ThemeImages.urlFor('other', Brightness.light), isNull);
    ThemeImages.apply({'header_image': {'light': 'https://x/l.png'}});
    expect(ThemeImages.urlFor('header_image', Brightness.dark), isNull, reason: 'no dark picture: the page keeps its colours');
  });

  test('every answer replaces the whole set: a theme with none (or an answer without the key) clears them', () {
    ThemeImages.apply({'header_image': {'light': 'https://x/l.png'}});
    ThemeImages.apply(const <String, Object?>{});
    expect(ThemeImages.urlFor('header_image', Brightness.light), isNull);
    ThemeImages.apply({'header_image': {'light': 'https://x/l.png'}});
    ThemeImages.apply(null);
    expect(ThemeImages.urlFor('header_image', Brightness.light), isNull);
  });

  test('what is not a slot of looks and links is no picture, an empty link neither', () {
    ThemeImages.apply({'header_image': 'https://x/l.png', 3: {'light': 'x'}, 'a': {'light': 5, 'dark': ''}, 'b': {7: 'x'}});
    expect(ThemeImages.changes.value, isEmpty);
  });

  test('the same set again does not tell the listeners; a new link does', () {
    var told = 0;
    ThemeImages.changes.addListener(() => told++);
    ThemeImages.apply({'header_image': {'light': 'https://x/l.png'}});
    ThemeImages.apply({'header_image': {'light': 'https://x/l.png'}});
    expect(told, 1);
    ThemeImages.apply({'header_image': {'light': 'https://x/other.png'}});
    expect(told, 2, reason: 'a picture swapped for another one draws again');
  });
}
