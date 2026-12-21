// The name on an entrance effect is cut at 16 letters. Cut by UTF-16 units it
// split an emoji or a styled letter in two halves, and the text engine threw on
// the lone half when it drew the banner.
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/animated_media/entrance_banner_view.dart';

int _loneHalves(String s) {
  var lone = 0;
  final units = s.codeUnits;
  for (var i = 0; i < units.length; i++) {
    final u = units[i];
    if (u >= 0xD800 && u <= 0xDBFF) {
      if (i + 1 < units.length && units[i + 1] >= 0xDC00 && units[i + 1] <= 0xDFFF) {
        i++;
      } else {
        lone++;
      }
    } else if (u >= 0xDC00 && u <= 0xDFFF) {
      lone++;
    }
  }
  return lone;
}

void main() {
  test('a short name and a long plain first word keep the old cut', () {
    expect(entranceDisplayName(null), '');
    expect(entranceDisplayName('QA2 Receiver'), 'QA2 Receiver');
    expect(entranceDisplayName('abcdefghijklmnopqrst uv'), 'abcdefghijklmnop...');
  });

  test('15 letters, an emoji and a letter: the emoji is kept whole', () {
    final cut = entranceDisplayName('123456789012345\u{1F600}x');
    expect(cut, '123456789012345\u{1F600}...');
    expect(_loneHalves(cut), 0);
  });

  test('16 emoji are 16 letters: the name is not cut', () {
    final sixteen = List.filled(16, '\u{1F600}').join();
    expect(entranceDisplayName(sixteen), sixteen);
    final seventeen = List.filled(17, '\u{1F600}').join();
    expect(entranceDisplayName(seventeen), '$sixteen...');
  });

  test('styled letters count as one each', () {
    // Mathematical bold letters, the usual "decorated" name: two UTF-16 units each.
    final bold = List.generate(17, (i) => String.fromCharCode(0x1D400 + i)).join();
    final cut = entranceDisplayName(bold);
    expect(cut, '${List.generate(16, (i) => String.fromCharCode(0x1D400 + i)).join()}...');
    expect(_loneHalves(cut), 0);
    // A base letter with a combining mark is one letter.
    expect(entranceDisplayName('á' * 17), '${'á' * 16}...');
  });
}
