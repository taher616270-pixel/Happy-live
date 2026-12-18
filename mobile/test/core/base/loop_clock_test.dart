import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/loop_clock.dart';

void main() {
  test('phase covers 0..1 over a cycle, wraps, and two reads at the same instant agree', () {
    const cycle = Duration(milliseconds: 100);
    double at(int ms) => LoopClock.phaseAt(Duration(milliseconds: ms), cycle);
    expect(at(0), 0);
    expect(at(25), 0.25);
    expect(at(99), 0.99);
    expect(at(100), 0, reason: 'the end of a cycle is the start of the next one');
    expect(at(325), at(25));
    for (var ms = 0; ms < 350; ms++) {
      expect(at(ms), allOf(greaterThanOrEqualTo(0), lessThan(1)));
    }
  });
  test('the running clock answers a phase of the cycle', () {
    LoopClock.freeze(null);
    for (var i = 0; i < 100; i++) {
      expect(LoopClock.phase(const Duration(milliseconds: 7)), allOf(greaterThanOrEqualTo(0), lessThan(1)));
    }
  });
  test('freeze holds a phase and null releases it', () {
    LoopClock.freeze(0.25);
    expect(LoopClock.isFrozen, isTrue);
    expect(LoopClock.phase(const Duration(seconds: 5)), 0.25);
    LoopClock.freeze(null);
    expect(LoopClock.isFrozen, isFalse);
  });
}
