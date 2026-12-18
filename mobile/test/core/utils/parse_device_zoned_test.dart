// The notifications are fetched with the `tz` header, so "created_at" arrives already in the device zone and with no
// zone mark; reading it as UTC made "9 hours ago" say "7" on a phone at UTC+2. These hold on any device zone.
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/utils/methods.dart';

void main() {
  test('a zoneless server time is the device wall clock, not shifted again', () {
    final at = Methods.parseDeviceZoned('2026-11-02 05:06:00')!;
    expect(at, DateTime(2026, 11, 2, 5, 6));
    expect(DateTime(2026, 11, 2, 14, 33).difference(at).inHours, 9);
  });

  test('a time with a zone mark is moved to local', () {
    final at = Methods.parseDeviceZoned('2026-11-02T03:06:00.000000Z')!;
    expect(at.isAtSameMomentAs(DateTime.utc(2026, 11, 2, 3, 6)), isTrue);
    expect(at.isUtc, isFalse);
  });

  test('empty or date-less text is null', () {
    expect(Methods.parseDeviceZoned(''), isNull);
    expect(Methods.parseDeviceZoned('02:30:45 PM'), isNull);
  });
}
