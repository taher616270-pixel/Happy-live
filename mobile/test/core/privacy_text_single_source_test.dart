import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/auth_module.dart';
import 'package:general/src/features/auth/presentation/guest_help/legal_documents.dart';

/// The privacy text had three sources (the settings payload, `/legal/privacy`, and a never-used bloc),
/// so two entries could show two different texts. Every entry now opens the one screen that reads
/// `/legal/privacy`.
void main() {
  for (final name in [Routes.privacy, Routes.legalPrivacy]) {
    testWidgets('route $name opens the one privacy screen', (tester) async {
      await tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(390, 844),
        builder: (_, __) => MaterialApp(
          onGenerateRoute: (_) => AuthModule().generateRoute(RouteSettings(name: name)),
        ),
      ));
      await tester.pump();
      final page = tester.widget<LegalPage>(find.byType(LegalPage));
      expect(page.kind, LegalKind.privacy);
    });
  }
}
