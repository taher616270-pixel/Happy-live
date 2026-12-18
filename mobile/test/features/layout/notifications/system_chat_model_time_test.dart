// The inbox is fetched with the `tz` header: created_at is the device clock with no zone mark. The row's "ago" must not
// shift it again (a phone at UTC+2 showed "7 hours ago" for 9). Holds on any device zone.
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:general/src/features/layout/notifications/system_chat_model.dart';

void main() {
  setUpAll(() => initializeDateFormatting('en'));

  test('createdAt of a zoneless created_at is that wall clock; the label shows the same hour', () {
    final m = SystemAndOfficialMessagesModel.fromJson(const {'id': 1, 'created_at': '2026-11-02 05:06:00'});
    expect(m.createdAt, DateTime(2026, 11, 2, 5, 6));
    expect(m.created, contains('05:06'));
  });
}
