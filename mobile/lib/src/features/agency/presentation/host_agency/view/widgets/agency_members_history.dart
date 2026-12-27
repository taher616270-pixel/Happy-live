import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/core/index.dart';
import '../../../../agency.dart';

class AgencyMembersHistoryScreen extends StatefulWidget {
  const AgencyMembersHistoryScreen({super.key});

  @override
  State<AgencyMembersHistoryScreen> createState() =>
      _AgencyMembersHistoryScreenState();
}

class _AgencyMembersHistoryScreenState
    extends State<AgencyMembersHistoryScreen> {
  @override
  void initState() {
    super.initState();
    if (!di<AgencyRequestsBloc>().state.recordsState.isLoaded) {
      di<AgencyRequestsBloc>()
          .add(const AgencyRequestsEvent(type: 'record', isFirstLoading: true));
    }
    super.initState();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: AgencyStrings.record2.tr().toUpperCase(),
      body: BlocBuilder<AgencyRequestsBloc, AgencyRequestsState>(
        bloc: di<AgencyRequestsBloc>(),
        buildWhen: (prev, curr) =>
            prev.recordsState != curr.recordsState ||
            prev.recordsList != curr.recordsList,
        builder: (context, state) {
          return AppAsyncView(
            reqState: state.recordsState,
            title: AgencyStrings.noRecordsNowTitle.tr(),
            subTitle: AgencyStrings.noRecordsNowSubTitle.tr(),
            onTap: () => di<AgencyRequestsBloc>().add(
              const AgencyRequestsEvent(type: 'record', isFirstLoading: true),
            ),
            child: RefreshIndicator(
              onRefresh: () async {
                di<AgencyRequestsBloc>().add(
                  const AgencyRequestsEvent(type: 'record'),
                );
              },
              child: ListView.separated(
                controller:
                    di<AgencyRequestsBloc>().state.recordScrollController,
                padding: context.paddingZero(),
                physics: const AlwaysScrollableScrollPhysics(),
                itemBuilder: (BuildContext context, int index) =>
                    UserRowRecord(userDataModel: state.recordsList![index]),
                separatorBuilder: (BuildContext context, int index) {
                  return 10.hBox;
                },
                itemCount: state.recordsList?.length ?? 0,
              ),
            ),
          );
        },
      ),
    );
  }
}
