import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/user_search/data/model/search_model.dart';
import 'package:general/src/features/user_search/domain/search_parameter.dart';
import 'package:general/src/features/user_search/domain/use_case/search_use_case.dart';
import 'package:general/src/features/user_search/presentation/search_screen/bloc/search_manager/search_bloc.dart';
import 'package:general/src/features/user_search/presentation/search_screen/view/search_screen.dart';

import '../../core/ui/conversation_kit_helpers.dart';

class _FailingSearch implements SearchUseCase {
  int calls = 0;
  @override
  ResultFuture<BaseResponse<SearchModel>> call(SearchParameter params) async {
    calls++;
    return const Left(NetworkExceptions());
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

/// A failed search is pulled down to ask again, and its Try again does the same.
void main() {
  late _FailingSearch search;

  setUp(() async {
    await di.reset();
    search = _FailingSearch();
    di.registerSingleton<SearchBloc>(SearchBloc(searchUseCase: search));
  });
  tearDown(() => di.reset());

  Future<void> openFailedSearch(WidgetTester tester) async {
    await tester.pumpWidget(kitHost(const SearchScreen(), scaffold: false));
    await tester.enterText(find.byType(TextField), 'abc');
    await tester.pump(const Duration(milliseconds: 400));
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
    await tester.pump();
    expect(search.calls, 1);
    expect(find.byType(AppErrorView), findsOneWidget);
  }

  testWidgets('pulling the failed search down asks again', (tester) async {
    await openFailedSearch(tester);
    await tester.fling(find.byType(AppErrorView), const Offset(0, 300), 1000);
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
    await tester.pumpAndSettle(const Duration(seconds: 1));
    expect(search.calls, 2);
  });

  testWidgets('Try again asks again', (tester) async {
    await openFailedSearch(tester);
    await tester.tap(find.byType(AppButton));
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
    await tester.pumpAndSettle(const Duration(seconds: 1));
    expect(search.calls, 2);
  });
}
