import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// The caller of the sheet (a chat row under live messages) can leave the tree while the sheet is open. The row used to
/// `Navigator.pop(callerContext)` - a lookup from a context that is gone throws `Null check operator used on a null value`
/// and the picked action never ran.
void main() {
  testWidgets('picking an option runs its action and closes the sheet although the caller left the tree', (t) async {
    var picked = 0;
    late StateSetter setCaller;
    var callerShown = true;

    await t.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        home: Scaffold(
          body: StatefulBuilder(builder: (c, set) {
            setCaller = set;
            return callerShown
                ? Builder(
                    builder: (caller) => TextButton(
                      onPressed: () => showAppOptionsSheet(
                        caller,
                        options: [AppSheetOption(icon: Icons.photo_camera, label: 'cam', onTap: () => picked++)],
                      ),
                      child: const Text('open'),
                    ),
                  )
                : const SizedBox();
          }),
        ),
      ),
    ));
    await t.tap(find.text('open'));
    await t.pumpAndSettle();
    expect(find.text('cam'), findsOneWidget);

    setCaller(() => callerShown = false);
    await t.pump();
    expect(find.text('open'), findsNothing);
    expect(find.text('cam'), findsOneWidget, reason: 'the sheet stays open without its caller');

    await t.tap(find.text('cam'));
    await t.pumpAndSettle();

    expect(t.takeException(), isNull);
    expect(picked, 1);
    expect(find.text('cam'), findsNothing, reason: 'the sheet closed');
  });
}
