// Pulling the menu page down refreshes it: a real drag over the whole page, the indicator shows, refreshMenu asks for the
// user's data again and the indicator goes away when the answer comes.

import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get_it/get_it.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/index.dart' show RequestState;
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
  _Bloc() : super(_A(), _B()) {
    // ignore: invalid_use_of_visible_for_testing_member
    emit(state.copyWith(reqState: RequestState.loaded, userEntity: const MyDataEntity(name: 'Sara')));
  }

  final asked = <BaseGetMyDataEvent>[];
  final answers = <Completer<void>>[];

  @override
  void add(BaseGetMyDataEvent event) {
    asked.add(event);
    if (event is FetchMyDataEvent && event.done != null) answers.add(event.done!);
  }
}

void main() {
  tearDown(() => GetIt.instance.reset());

  testWidgets('a drag down over the whole menu page shows the indicator and asks for the user again', (tester) async {
    final bloc = _Bloc();
    GetIt.instance.registerSingleton<FetchUserDataBloc>(bloc);
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => const MaterialApp(home: MenuPage()),
    ));
    await tester.pump();
    expect(find.byType(RefreshIndicator), findsOneWidget);

    await tester.fling(find.byType(MenuPage), const Offset(0, 400), 1000);
    await tester.pump();
    await tester.pump(const Duration(seconds: 1));
    expect(bloc.asked.whereType<FetchMyDataEvent>(), hasLength(1), reason: 'refreshMenu asked for the user data');
    expect(find.byType(RefreshProgressIndicator), findsOneWidget, reason: 'the indicator is on screen while it asks');

    bloc.answers.single.complete();
    await tester.pump(const Duration(seconds: 1));
    await tester.pump(const Duration(seconds: 1));
    expect(find.byType(RefreshProgressIndicator), findsNothing);
  });
}
