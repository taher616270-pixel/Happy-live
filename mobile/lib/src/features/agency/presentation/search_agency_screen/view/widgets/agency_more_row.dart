part of 'package:general/src/features/agency/presentation/search_agency_screen/view/search_for_agency_screen.dart';

/// The row under an agency list while its next page is on its way, or, when that page failed, the retry that asks it again: the
/// list above stays on the screen either way (Loay 11-21).
class AgencyMoreRow extends StatelessWidget {
  const AgencyMoreRow({super.key, required this.failed});

  final bool failed;

  static const ValueKey<String> retryKey = ValueKey('agency_more_retry');

  @override
  Widget build(BuildContext context) {
    if (!failed) return const AppLoading.inline();
    return AppListRow(
      key: retryKey,
      title: StringManager.couldNotLoad.tr(),
      icon: Icons.refresh,
      chevron: false,
      onTap: di<AgencySearchBloc>().retryMore,
    );
  }
}
