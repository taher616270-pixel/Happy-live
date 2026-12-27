import 'package:general/src/features/agency/agency_owner_display.dart';
import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/features/agency/presentation/search_agency_screen/view/show_hosts_agency.dart';

import 'package:general/src/core/index.dart';
import '../../../agency.dart';

class AgencySearch extends StatefulWidget {
  const AgencySearch({super.key});

  @override
  State<AgencySearch> createState() => _AgencySearchState();
}

class _AgencySearchState extends State<AgencySearch> {
  late final TextEditingController _searchController;
  late final ScrollController _scrollCtrl;

  @override
  void initState() {
    super.initState();
    _searchController = TextEditingController();
    _scrollCtrl = ScrollController()..addListener(() => di<AgencySearchBloc>().loadMoreAt(_scrollCtrl));
    di<AgencySearchBloc>().add(ResetAgencyEvent());
  }

  @override
  void dispose() {
    _scrollCtrl.dispose();
    super.dispose();
    _searchController.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return BackgroundImgWidget(
      resize: false,
      child: AppScaffold(
        backgroundColor: ColorManager.transparent,
        // the bar is part of the header band behind the page (transparent): its back chevron takes the band's ink
        appBar: AppBarWidget(
          height: 60.h,
          backgroundColor: ColorManager.transparent,
          iconColor: PageHeaderPaint.onBand,
          title: Container(
            height: 35.h,
            margin: context.paddingSymmetric(horizontal: 10),
            decoration: BoxDecoration(
              borderRadius: 30.radius,
              // color: ColorManager.white,
            ),
            child: AppTextField.styled(
              onChanged: (str) {
                di<AgencySearchBloc>().add(
                  FetchRegularAgencyEvent(
                      id: normalizePublicIdQuery(str ?? '')),
                );
              },
              controller: _searchController,
              AgencyStrings.searchAgencyID.tr(),
              keyboardType: TextInputType.text,
              inputFormatters: const [PublicIdInputFormatter()],
              fillColor: ColorManager.surfaceCardColor,
              textColor: ColorManager.textPrimary,
              border: OutlineInputBorder(
                borderSide: BorderSide(
                  color: ColorManager.cardBorderColor,
                  width: 1,
                ),
                borderRadius: 30.radius,
              ),
              focusedBorder: OutlineInputBorder(
                borderSide: BorderSide(
                  color: ColorManager.cardBorderColor,
                  width: 1,
                ),
                borderRadius: 30.radius,
              ),
              enabledBorder: OutlineInputBorder(
                borderSide: BorderSide(
                  color: ColorManager.cardBorderColor,
                  width: 1,
                ),
                borderRadius: 30.radius,
              ),
              errorBorder: OutlineInputBorder(
                borderSide: BorderSide(
                  color: AppRole.danger,
                  width: 1,
                ),
                borderRadius: 30.radius,
              ),
              suffixIcon: InkWell(
                onTap: () {},
                child: Icon(
                  Icons.close,
                  color: AppRole.textSecondary.withValues(alpha: (0.4)),
                  size: 15.r,
                ),
              ),
              prefixIcon: InkWell(
                onTap: () {
                  di<AgencySearchBloc>()
                      .add(FetchRegularAgencyEvent(id: _searchController.text));
                },
                child: Icon(
                  Icons.search,
                  color: AppRole.textSecondary.withValues(alpha: (0.4)),
                  size: 20.r,
                ),
              ),
              hintStyle: context.bodyMedium.colorExt(
                  ColorManager.secondaryText.withValues(alpha: (0.8))),
              // cursorColor: ColorManager.black,
              contentPadding: context.paddingOnly(
                top: 0,
                end: 0,
                bottom: 0,
                start: 0,
              ),
            ),
          ),
        ),
        body: BlocBuilder<AgencySearchBloc, AgencySearchState>(
          bloc: di<AgencySearchBloc>(),
          buildWhen: (prev, curr) =>
              prev.agencyState != curr.agencyState ||
              prev.agencyModel != curr.agencyModel ||
              prev.isPaginatingAgency != curr.isPaginatingAgency ||
              prev.agencyMoreFailed != curr.agencyMoreFailed,
          builder: (context, state) {
            final count = state.agencyModel?.agencies?.length ?? 0;
            return AppAsyncView(
              reqState: state.agencyState,
              // nothing has this ID (Loay 11-21: was "No Agency Data Now.")
              title: AgencyStrings.noAgencyWithId.tr(),
              subTitle: AgencyStrings.checkIdAndRetry.tr(),
              child: ListView.builder(
                controller: _scrollCtrl,
                // +1 for the row under the results: the next page's spinner, or its retry when it failed (the results stay)
                itemCount: count + (state.isPaginatingAgency || state.agencyMoreFailed ? 1 : 0),
                padding: context.paddingSymmetric(horizontal: 5),
                shrinkWrap: true,
                itemBuilder: (context, index) {
                  if (index >= count) return AgencyMoreRow(failed: state.agencyMoreFailed);
                  return SearchItemWidget(
                    onTap: () {
                      Navigator.push(
                        context,
                        MaterialPageRoute(
                          builder: (context) {
                            return ShowHostsAgency(
                              isProfile: false,
                              agencyData: state.agencyModel?.agencies![index],
                            );
                          },
                        ),
                      );
                    },
                    isMaster: false,
                    ownerImage:
                        state.agencyModel?.agencies![index].owner?.image ?? "",
                    ownerId: state.agencyModel?.agencies![index].owner?.id
                            .toString() ??
                        "",
                    ownerName:
                        agencyOwnerDisplayName(
                        state.agencyModel?.agencies![index].owner?.id,
                        state.agencyModel?.agencies![index].owner?.name),
                    isSelected: false,
                    id: '${state.agencyModel?.agencies![index].id}',
                    name: '${state.agencyModel?.agencies![index].name}',
                    image: '${state.agencyModel?.agencies![index].image}',
                    usersNumber:
                        '${state.agencyModel?.agencies![index].totalMembers}',
                    bio: '${state.agencyModel?.agencies![index].bio}',
                  );
                },
              ),
            );
          },
        ),
      ),
    );
  }
}
