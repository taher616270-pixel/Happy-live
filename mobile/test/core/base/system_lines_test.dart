import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/system_lines.dart';

class _Message {}

void main() {
  test('a marked message is a system line, the same object comes back, and others are not', () {
    final line = _Message();
    final other = _Message();
    expect(identical(SystemLines.mark(line), line), isTrue);
    expect(SystemLines.isMarked(line), isTrue);
    expect(SystemLines.isMarked(other), isFalse);
    expect(SystemLines.isMarked(null), isFalse);
  });
}
