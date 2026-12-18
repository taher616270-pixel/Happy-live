import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

Widget _host({
  VoidCallback? onTap,
  VoidCallback? onImageTap,
}) =>
    ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        home: Scaffold(
          body: AppUserRow(
            name: 'Mona',
            id: const PublicIdView(value: '1234567', animate: false),
            onTap: onTap,
            onImageTap: onImageTap,
          ),
        ),
      ),
    );

void main() {
  testWidgets('a tap on the picture runs only the picture action', (t) async {
    var row = 0, image = 0;
    await t.pumpWidget(_host(onTap: () => row++, onImageTap: () => image++));
    await t.tap(find.byKey(const ValueKey('app_user_row_image')));
    expect(image, 1);
    expect(row, 0);
  });

  testWidgets('a tap on the name runs only the row action', (t) async {
    var row = 0, image = 0;
    await t.pumpWidget(_host(onTap: () => row++, onImageTap: () => image++));
    await t.tap(find.text('Mona'));
    expect(row, 1);
    expect(image, 0);
  });

  testWidgets('a tap on the copy icon copies the number and not the row', (t) async {
    var row = 0;
    String? copied;
    t.binding.defaultBinaryMessenger.setMockMethodCallHandler(
      SystemChannels.platform,
      (call) async {
        if (call.method == 'Clipboard.setData') {
          copied = (call.arguments as Map)['text'] as String?;
        }
        return null;
      },
    );
    addTearDown(() => t.binding.defaultBinaryMessenger
        .setMockMethodCallHandler(SystemChannels.platform, null));
    await t.pumpWidget(_host(onTap: () => row++));
    await t.tap(find.byIcon(Icons.copy));
    await t.pump();
    expect(copied, '1234567');
    expect(row, 0);
    await t.pump(const Duration(seconds: 5));
  });
}
