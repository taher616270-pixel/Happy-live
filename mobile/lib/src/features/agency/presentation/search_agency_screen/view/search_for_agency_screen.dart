import 'package:general/src/features/agency/agency_owner_display.dart';
import 'package:general/src/features/agency/agency_routes.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/presentation/search_agency_screen/view/show_hosts_agency.dart';
import 'package:general/src/features/agency/presentation/search_agency_screen/view/widgets/join_agency_dialog.dart';
import '../../../../../core/widgets/public_id/public_id_view.dart';
import '../../../agency.dart';

part 'component/agencies_body.dart';
part 'widgets/search_item_widget.dart';
part 'widgets/agency_more_row.dart';

/// The search by ID shares the list's bloc and empties it when it opens: coming back, the list is asked again.
Future<void> _openAgencySearch(BuildContext context) async {
  await Navigator.pushNamed(context, AgencyRoutes.agencySearch);
  di<AgencySearchBloc>().add(const FetchRegularAgencyEvent(id: ""));
}

class SearchForAgencyScreen extends StatefulWidget {
  const SearchForAgencyScreen({super.key});

  static const ValueKey<String> createKey = ValueKey('agency_list_create');

  @override
  State<SearchForAgencyScreen> createState() => _SearchForAgencyScreenState();
}

class _SearchForAgencyScreenState extends State<SearchForAgencyScreen>
    with TickerProviderStateMixin {
  late final TextEditingController _searchController;
  late TabController _controller;
  late final ValueNotifier<String> _selectedIdNotifier;
  late final ScrollController _scrollCtrl;

  @override
  void initState() {
    super.initState();
    // Load the full, activity-sorted agency list (most active first) with
    // infinite scroll. Uses the regular (paginated) flow + scroll listener.
    di<AgencySearchBloc>().add(ResetAgencyEvent());
    di<AgencySearchBloc>().add(const FetchRegularAgencyEvent(id: ""));
    _scrollCtrl = ScrollController()..addListener(() => di<AgencySearchBloc>().loadMoreAt(_scrollCtrl));

    _controller = TabController(length: 2, vsync: this);
    _searchController = TextEditingController();
    _selectedIdNotifier = ValueNotifier<String>("");
  }

  @override
  void dispose() {
    _scrollCtrl.dispose();
    super.dispose();
    _controller.dispose();
    _searchController.dispose();
    _selectedIdNotifier.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final normalPage = BackgroundImgWidget(
      child: AppScaffold(
        backgroundColor: ColorManager.transparent,
        // creating asks the same server for its form: while the list failed, the error panel is the one way on
        floatingActionButton: BlocBuilder<AgencySearchBloc, AgencySearchState>(
          bloc: di<AgencySearchBloc>(),
          buildWhen: (prev, curr) => prev.agencyState != curr.agencyState,
          builder: (context, state) => state.agencyState.isError || state.agencyState.isOffline
              ? const SizedBox.shrink()
              : AppFab(
                  key: SearchForAgencyScreen.createKey,
                  icon: Icons.add,
                  label: AgencyStrings.createAgency.tr(),
                  semanticLabel: AgencyStrings.createAgency.tr(),
                  onPressed: () => di<AgencySearchBloc>().add(FetchFormListEvent(context: context, type: "host_agency")),
                ),
        ),
        // the bar is part of the header band behind the page (transparent): its back chevron, title and search icon take the band's ink
        appBar: AppBarWidget(
          backgroundColor: ColorManager.transparent,
          iconColor: PageHeaderPaint.onBand,
          title: AgencyStrings.agencies.tr(),
          titleStyle: context.bodyLarge.bold.colorExt(PageHeaderPaint.onBand),
          actions: [
            IconButton(
              key: const ValueKey('agency_list_search'),
              onPressed: () => _openAgencySearch(context),
              icon: Icon(
                Icons.search,
                size: 20,
                color: PageHeaderPaint.onBand,
              ),
            ),
          ],
        ),
        body: SafeArea(
          child: Column(
            children: [
              10.hBox,
              // what a feature puts above the list (the BD invitations that wait for this user's yes); nothing when nobody does
              for (final entry in Places.entries(joinListTopPlace))
                if (entry.get<Widget Function(BuildContext)>('builder') case final builder?) builder(context),
              Expanded(
                child: _AgenciesBody(
                  selectedIdNotifier: _selectedIdNotifier,
                  scrollController: _scrollCtrl,
                  isMaster: true,
                ),
              ),
              ValueListenableBuilder(
                valueListenable: _selectedIdNotifier,
                builder: (context, _, child) =>
                    _selectedIdNotifier.value.isEmpty
                        ? const SizedBox.shrink()
                        : Padding(
                            padding: context.paddingSymmetric(
                                vertical: 15, horizontal: 90),
                            child: AppButton.styled(
                              height: 40.h,
                              isLoading: di<JoinToAgenciesBloc>()
                                  .state
                                  .state
                                  .isLoading,
                              onPressed: () {
                                showJoinAgencyDialog(
                                  context,
                                  agencyId: _selectedIdNotifier.value,
                                );
                              },
                              title: AgencyStrings.join.tr(),
                            ),
                          ),
              ),
            ],
          ),
        ),
      ),
    );

    return normalPage;
  }
}
