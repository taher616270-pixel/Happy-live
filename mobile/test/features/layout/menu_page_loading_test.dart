// The menu page before its first answer: a loader, not an empty page; and the retry of a failed load shows the
// loader again while it asks.

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get_it/get_it.dart';
import 'package:general/src/core/index.dart' show RequestState;
import 'package:general/src/core/ui/app_loading.dart';
import 'package:general/src/core/user_data/fetch_my_data_use_case.dart';
import 'package:general/src/core/user_data/fetch_user_data_use_case.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/layout/presentation/menu/menu_page.dart';

class _A implements FetchMyDataUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _B implements FetchUserDataUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _Bloc extends FetchUserDataBloc {
  _Bloc(RequestState reqState) : super(_A(), _B()) {
    // ignore: invalid_use_of_visible_for_testing_member
    emit(state.copyWith(reqState: reqState));
  }

  final asked = <BaseGetMyDataEvent>[];

  @override
  void add(BaseGetMyDataEvent event) => asked.add(event);
}

void main() {
  tearDown(() => GetIt.instance.reset());

  Future<_Bloc> pump(WidgetTester tester, RequestState state) async {
    final bloc = _Bloc(state);
    GetIt.instance.registerSingleton<FetchUserDataBloc>(bloc);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => const MaterialApp(home: MenuPage()),
    ));
    await tester.pump();
    return bloc;
  }

  testWidgets('no answer yet and nothing to say it is loading: still a loader', (tester) async {
    await pump(tester, RequestState.idle);
    expect(find.byType(AppLoading), findsOneWidget);
    expect(tester.widget<AppLoading>(find.byType(AppLoading)).panel, isTrue, reason: 'centered, not a spinner in a corner');
    expect(find.text('Settings'), findsNothing);
  });

  testWidgets('a failed load shows the error, and its retry asks again with the loader on', (tester) async {
    final bloc = await pump(tester, RequestState.error);
    expect(find.byType(AppLoading), findsNothing);
    await tester.tap(find.text('Try again'));
    await tester.pump();
    expect(bloc.asked.single, isA<FetchMyDataEvent>().having((e) => e.isLoading, 'isLoading', true));
  });
}
