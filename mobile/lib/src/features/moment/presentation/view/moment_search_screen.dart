import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/domain/entities/moment_requests.dart';
import 'package:general/src/features/moment/moment.dart';
import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/features/moment/presentation/moment_gift_sent.dart';
import 'package:general/src/features/moment/presentation/moment_results_label.dart';
import 'package:general/src/features/moment/presentation/view/widgets/moment_empty_panel.dart';
import 'package:general/src/features/moment/presentation/view/widgets/moment_feed_card.dart';

/// The search of the moments: a field with a back arrow, the number of results, then the cards with the searched words marked.
/// It asks after the typing pauses; the next pages come as the list is scrolled.
class MomentSearchScreen extends StatefulWidget {
  const MomentSearchScreen({super.key, required this.bloc});

  final MomentBloc bloc;

  /// How long the typing must pause before the search is asked.
  static const Duration pause = Duration(milliseconds: 400);

  @override
  State<MomentSearchScreen> createState() => _MomentSearchScreenState();
}

class _MomentSearchScreenState extends State<MomentSearchScreen> {
  final _text = TextEditingController();
  Timer? _timer;

  MomentBloc get _bloc => widget.bloc;

  @override
  void initState() {
    super.initState();
    _bloc.add(const ClearSearchMomentsEvent());
    _bloc.add(const AddListenerSearchMomentEvent());
  }

  @override
  void dispose() {
    _timer?.cancel();
    _text.dispose();
    _bloc.add(const RemoveListenerSearchMomentEvent());
    _bloc.add(const ClearSearchMomentsEvent());
    super.dispose();
  }

  void _clear() {
    _timer?.cancel();
    _text.clear();
    _bloc.add(const ClearSearchMomentsEvent());
  }

  void _ask(String value) {
    _timer?.cancel();
    final q = value.trim();
    if (q.isEmpty) {
      _bloc.add(const ClearSearchMomentsEvent());
      return;
    }
    _timer = Timer(MomentSearchScreen.pause, () => _bloc.add(FetchSearchMomentData(query: q, isRefresh: true)));
  }

  Widget _body(MomentStates state) {
    if (state.searchQuery.isEmpty) {
      return Center(child: AppQuietDisc(AppSvg.search));
    }
    if (state.searchMoments.isEmpty && state.reqSearchState == RequestState.loading) {
      return Padding(padding: EdgeInsets.all(AppSpace.md.w), child: AppSkeleton.post());
    }
    if (state.reqSearchState == RequestState.error && state.searchMoments.isEmpty) {
      return MomentEmptyPanel(
        art: const AppQuietDisc(AppSvg.close),
        title: MomentStrings.loadFailed,
        actionLabel: MomentStrings.retry,
        onAction: () => _bloc.add(FetchSearchMomentData(query: state.searchQuery, isRefresh: true)),
      );
    }
    if (state.searchMoments.isEmpty) {
      return MomentEmptyPanel(
        top: MomentEmptyPanel.underSearchBar,
        art: const AppQuietDisc(AppSvg.search),
        title: MomentStrings.noResultsTitle,
        message: MomentStrings.noResultsMessage.tr(namedArgs: {'query': momentQuoted(state.searchQuery)}),
        actionLabel: MomentStrings.clearSearch,
        onAction: _clear,
      );
    }
    return ListView.builder(
      controller: state.scrollControllerSearchMoment,
      padding: EdgeInsets.only(left: AppSpace.md.w, right: AppSpace.md.w, bottom: AppSpace.xl.h),
      itemCount: state.searchMoments.length + 2,
      itemBuilder: (context, i) {
        if (i == 0) {
          return Padding(
            padding: EdgeInsets.only(bottom: AppSpace.xxl.h),
            child: Text(
              momentResultsLabel(state.searchTotal, state.searchQuery, locale: context.locale.languageCode),
              key: const ValueKey('moment_search_count'),
              style: AppText.body(context, color: AppRole.textSecondary),
            ),
          );
        }
        if (i == state.searchMoments.length + 1) return state.isPaginatingSearchMoment ? const AppLoading.inline() : const SizedBox.shrink();
        final index = i - 1;
        return Padding(
          padding: EdgeInsets.only(bottom: AppSpace.md.h),
          child: MomentFeedCard(
            key: ValueKey('moment_search_${state.searchMoments[index].momentId}'),
            moment: state.searchMoments[index],
            index: index,
            type: MomentType.search,
            bloc: _bloc,
            highlight: state.searchQuery,
          ),
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      showAppBar: false,
      backgroundColor: ColorManager.scaffoldBg,
      body: SafeArea(
        child: Column(
          children: [
            Padding(
              padding: EdgeInsets.fromLTRB(AppSpace.xs.w, AppSpace.sm.h, AppSpace.md.w, AppSpace.sm.h),
              child: Row(
                children: [
                  GestureDetector(
                    key: const ValueKey('moment_search_back'),
                    behavior: HitTestBehavior.opaque,
                    onTap: () => Navigator.pop(context),
                    child: SizedBox(
                      width: AppSize.rowMin.w,
                      height: AppSize.rowMin.h,
                      child: Semantics(label: MomentStrings.back.tr(), button: true, child: AppSvgIcon(AppSvg.back, color: AppRole.textPrimary)),
                    ),
                  ),
                  Expanded(
                    child: AppSearchField(
                      controller: _text,
                      hint: MomentStrings.searchMoments,
                      autofocus: true,
                      onChanged: _ask,
                      onSubmitted: (v) {
                        _timer?.cancel();
                        if (v.trim().isNotEmpty) _bloc.add(FetchSearchMomentData(query: v, isRefresh: true));
                      },
                    ),
                  ),
                ],
              ),
            ),
            Expanded(
              child: BlocBuilder<MomentBloc, MomentStates>(
                bloc: _bloc,
                buildWhen: (p, c) =>
                    p.searchMoments != c.searchMoments ||
                    p.reqSearchState != c.reqSearchState ||
                    p.searchQuery != c.searchQuery ||
                    p.searchTotal != c.searchTotal ||
                    p.isPaginatingSearchMoment != c.isPaginatingSearchMoment,
                builder: (context, state) => hostMomentGifts(child: _body(state)),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
