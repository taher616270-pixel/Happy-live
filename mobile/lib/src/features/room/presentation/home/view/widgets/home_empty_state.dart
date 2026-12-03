import 'package:general/src/core/index.dart';

/// The home when no feature put a tab on it: the search entry (it needs no feature) and a
/// quiet empty state, not a blank page.
class HomeEmptyState extends StatelessWidget {
  const HomeEmptyState({super.key, this.showSearch = true});

  /// false when the skin's own header already carries the search button.
  final bool showSearch;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (showSearch) ...[
          AppSpace.xxl.hBox,
          Align(
            alignment: AlignmentDirectional.centerEnd,
            child: AppIconButton(
              key: const ValueKey('home_empty_search'),
              onPressed: () => Navigator.pushNamed(context, Routes.searchScreen),
              icon: Icons.search,
              size: 24.5.h,
              color: ColorManager.headerColor,
              semanticLabel: StringManager.search.tr(),
            ),
          ),
        ],
        const Expanded(
          child: AppEmptyState(
            circled: true,
            icon: Icons.search_rounded,
            title: StringManager.homeEmptyTitle,
            message: StringManager.homeEmptySubtitle,
          ),
        ),
      ],
    );
  }
}
