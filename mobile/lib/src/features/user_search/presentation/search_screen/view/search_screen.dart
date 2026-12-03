import 'package:general/src/core/base/places.dart';
import 'dart:async';

import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/user_search/presentation/search_screen/view/widgets/custom_search_bar.dart';
import 'package:general/src/features/user_search/presentation/search_screen/bloc/search_manager/search_bloc.dart';
import 'package:general/src/features/user_search/presentation/search_screen/bloc/search_manager/search_states.dart';
import 'package:general/src/features/user_search/presentation/search_screen/components/search_user_row.dart';

import '../bloc/search_manager/search_events.dart';

/// One box, and the results right under it: the server matches the id or the name exactly and answers the first ten, so
/// there are no tabs and no pages.
class SearchScreen extends StatefulWidget {
  const SearchScreen({super.key});

  @override
  State<SearchScreen> createState() => _SearchScreenState();
}

class _SearchScreenState extends State<SearchScreen> {
  final TextEditingController controller = TextEditingController();
  final _bloc = di<SearchBloc>();
  Timer? _typing;

  @override
  void dispose() {
    _typing?.cancel();
    controller.dispose();
    super.dispose();
    _bloc.add(const SearchEvent(keyWord: ''));
  }

  void _onChanged(String? text) {
    _typing?.cancel();
    final word = (text ?? '').trim();
    if (word.isEmpty) {
      _bloc.add(const SearchEvent(keyWord: ''));
      return;
    }
    _typing = Timer(
      const Duration(milliseconds: 350),
      () => _bloc.add(SearchEvent(keyWord: word)),
    );
  }

  /// Asks again for the word in the box; a pull down and the error's retry both come here. The returned future ends when the answer is in.
  Future<void> _refresh() async {
    final word = controller.text.trim();
    if (word.isEmpty) return;
    _bloc.add(SearchEvent(keyWord: word));
    await _bloc.stream
        .firstWhere((s) => s.reqState != RequestState.loading)
        .timeout(const Duration(seconds: 8), onTimeout: () => _bloc.state);
  }

  @override
  Widget build(BuildContext context) {
    // The page sits on the plain page colour (no band under it), so the bar is the theme's header like every inner page.
    return AppScaffold(
      resizeToAvoidBottomInset: false,
      appBar: AppBarWidget(
        height: 60.h,
        title: CustomSearchBar(
          hint: StringManager.searchByNameOrId.tr(),
          controller: controller,
          onChanged: _onChanged,
        ),
      ),
      body: BlocBuilder<SearchBloc, SearchStates>(
        bloc: di<SearchBloc>(),
        buildWhen:
            (prev, curr) =>
                prev.reqState != curr.reqState || prev.data != curr.data,
        builder: (context, state) {
          final users = state.data?.users ?? const <UserEntity>[];
          final extras = state.data?.extras ?? const <String, Object?>{};
          if (state.reqState == RequestState.idle) {
            return AppEmptyState(
              title: StringManager.searchByNameOrId,
              icon: Icons.search_rounded,
            );
          }
          return AppAsyncView(
            reqState: state.reqState,
            title: StringManager.noMatchingData,
            subTitle: '',
            onTap: _refresh,
            onRefresh: _refresh,
            child: RefreshIndicatorWidget(
              onRefresh: _refresh,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: context.paddingAll(10),
                children: [
                  for (final user in users)
                    SearchUserRow(
                      user: user,
                      endIcon: ForwardChevron(
                        color: ColorManager.iconColor.withValues(alpha: (0.5)),
                        size: 15,
                      ),
                    ),
                  // What else the server answered next to the users is drawn by the features that registered for it.
                  for (final section in Places.entries('search.results'))
                    section.get<PlaceWidgetBuilder>('builder')?.call(context, {
                          'extras': extras,
                        }) ??
                        const SizedBox.shrink(),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}
