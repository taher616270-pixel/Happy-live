import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/presentation/email/view/email_auth_widgets.dart';
import 'package:general/src/features/setting/presentation/languages/bloc/language_bloc.dart';
import 'package:general/src/features/setting/presentation/languages/view/language_screen.dart';
import 'package:general/src/features/user_search/domain/use_case/search_use_case.dart';
import 'package:general/src/features/user_search/presentation/search_screen/bloc/search_manager/search_bloc.dart';
import 'package:general/src/features/user_search/presentation/search_screen/view/search_screen.dart';

import 'conversation_kit_helpers.dart';

/// An inner page's header walks with the theme; no page paints a colour of its own (a transparent bar over nothing, the palette
/// background) on top of it. Each of these screens used to hand its bar a colour, which turned the shared AppTopBar off.
void main() {
  setUp(() async {
    await di.reset();
    di.registerLazySingleton<LanguageBloc>(() => LanguageBloc());
    di.registerSingleton<SearchBloc>(SearchBloc(searchUseCase: _NoSearch()));
  });
  tearDown(() => di.reset());

  final screens = <String, Widget Function()>{
    'email auth frame': () => const EmailAuthScaffold(title: 'T', children: []),
    'language': () => const LanguageScreen(isAfterSplash: false),
    'user search': () => const SearchScreen(),
  };

  for (final entry in screens.entries) {
    forEveryLook('${entry.key}: the header is the shared AppTopBar, not a bar of its own colour', (tester, look) async {
      await tester.pumpWidget(kitHost(entry.value(), scaffold: false));
      await tester.pump();
      expect(find.byType(AppTopBar), findsOneWidget);
      final bar = tester.widget<AppBar>(find.descendant(of: find.byType(AppTopBar), matching: find.byType(AppBar)));
      final fill = bar.backgroundColor;
      expect(fill == ColorManager.transparent || fill == AppRole.bar, isTrue, reason: 'the bar fill is the header\'s, got $fill');
    });
  }
}

class _NoSearch implements SearchUseCase {
  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}
