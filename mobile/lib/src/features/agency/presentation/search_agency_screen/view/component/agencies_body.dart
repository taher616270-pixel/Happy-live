part of 'package:general/src/features/agency/presentation/search_agency_screen/view/search_for_agency_screen.dart';

class _AgenciesBody extends StatelessWidget {
  const _AgenciesBody({required this.selectedIdNotifier, required this.scrollController, this.isMaster});

  final ValueNotifier<String> selectedIdNotifier;
  final ScrollController scrollController;
  final bool? isMaster;

  static void _reload() => di<AgencySearchBloc>().add(const FetchRegularAgencyEvent(id: ""));

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<AgencySearchBloc, AgencySearchState>(
      bloc: di<AgencySearchBloc>(),
      buildWhen: (prev, curr) =>
          prev.agencyState != curr.agencyState ||
          prev.agencyModel != curr.agencyModel ||
          prev.isPaginatingAgency != curr.isPaginatingAgency ||
          prev.agencyMoreFailed != curr.agencyMoreFailed,
      builder: (context, state) {
        final agencies = state.agencyModel?.agencies ?? const [];
        return AppAsyncView(
          reqState: state.agencyState,
          title: AgencyStrings.noAgencyDataNowTitle.tr(),
          subTitle: AgencyStrings.noAgencyDataNowSubTitle.tr(),
          isBlock: state.error,
          onTap: _reload,
          // no agency yet: joining one is the search by its ID; creating one is the page's own button
          childEmpty: AppPullable(
            onRefresh: () async => _reload(),
            child: AppEmptyState(
              title: AgencyStrings.noAgenciesYet,
              message: AgencyStrings.noAgenciesYetHint,
              actionLabel: AgencyStrings.findAgency,
              onAction: () => _openAgencySearch(context),
              primaryAction: true,
            ),
          ),
          child: ListView.builder(
            controller: scrollController,
            physics: const AlwaysScrollableScrollPhysics(),
            // +1 for the row under the list: the spinner of the next page, or its retry when it failed (the list stays)
            itemCount: agencies.length + (state.isPaginatingAgency || state.agencyMoreFailed ? 1 : 0),
            // the last row clears the floating Create Agency (a 56 button on a 16 margin): the retry under the list was under it
            padding: context.paddingOnly(start: 5, end: 5, bottom: AppSpace.hero + AppSpace.lg),
            itemBuilder: (context, index) {
              if (index >= agencies.length) {
                return AgencyMoreRow(failed: state.agencyMoreFailed);
              }
              final agency = agencies[index];
              return ValueListenableBuilder(
                valueListenable: selectedIdNotifier,
                builder: (context, value, child) => SearchItemWidget(
                  onTap: () {
                    Navigator.push(
                      context,
                      MaterialPageRoute(
                        builder: (context) {
                          return ShowHostsAgency(
                            isProfile: false,
                            agencyData: agency,
                          );
                        },
                      ),
                    );
                  },
                  isMaster: isMaster,
                  ownerImage: agency.owner?.image ?? "",
                  ownerId: agency.owner?.id.toString() ?? "",
                  ownerName: agencyOwnerDisplayName(
                      agency.owner?.id, agency.owner?.name),
                  isSelected: selectedIdNotifier.value == '${agency.id}',
                  id: '${agency.id}',
                  name: '${agency.name}',
                  image: '${agency.image}',
                  usersNumber: '${agency.totalMembers}',
                  bio: '${agency.bio}',
                ),
              );
            },
          ),
        );
      },
    );
  }
}