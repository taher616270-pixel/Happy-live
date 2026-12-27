import 'package:general/src/features/agency/agency_user_fields.dart';
import 'package:general/src/features/agency/agency_owner_display.dart';
import 'package:general/src/features/agency/agency_strings.dart';

import 'package:general/src/core/index.dart';
import '../../../agency.dart';
import 'visitor/agency_join_bar.dart';
import 'visitor/agency_visitor_view.dart';
import 'widgets/join_agency_dialog.dart';
import 'package:general/src/features/agency/agency_routes.dart';

part 'component/agency_member.dart';

class ShowHostsAgency extends StatefulWidget {
  final AgenciesEntity? agencyData;
  final bool isProfile;

  const ShowHostsAgency({
    super.key,
    this.agencyData,
    required this.isProfile,
  });

  @override
  State<ShowHostsAgency> createState() => _ShowHostsAgencyState();
}

class _ShowHostsAgencyState extends State<ShowHostsAgency> {
  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: AgencyStrings.agency1.tr(),
      body: BlocBuilder<AgencySearchBloc, AgencySearchState>(
        bloc: di<AgencySearchBloc>(),
        buildWhen: (prev, curr) => prev.agencyModel != curr.agencyModel || prev.agencySearchModel != curr.agencySearchModel,
        builder: (context, agencySearchState) {
          Methods.printLog('di<AgencySearchBloc>() rebuilded');
          final AgenciesEntity? resolvedAgency = (() {
            final List<AgenciesEntity> agencies = [
              ...?agencySearchState.agencyModel?.agencies,
              ...?agencySearchState.agencySearchModel?.agencies,
            ];
            final fallback = widget.agencyData;

            if (fallback == null || agencies.isEmpty) {
              return fallback;
            }

            for (final agency in agencies) {
              if (agency.id == fallback.id) {
                return agency;
              }
            }

            return fallback;
          })();
          return BlocBuilder<ShowAgencyBloc, ShowAgencyState>(
            bloc: di<ShowAgencyBloc>(),
            buildWhen: (prev, curr) => prev.requestState != curr.requestState || prev.data != curr.data,
            builder: (context, state) {
              if (widget.isProfile && widget.agencyData == null) {
                final params = ProfileParams.fromShow(state.data);
                return Stack(
                  children: [
                    AppAsyncView(
                      reqState: state.requestState,
                      title: StringManager.someThingWentWrong,
                      subTitle: StringManager.someThingWentWrong,
                      child: _buildAgencyUI(params),
                    ),
                    if (state.data != null && !_isAgencyStaff) _buildJoinBar(params),
                  ],
                );
              }

              final params = ProfileParams.fromAgency(resolvedAgency);
              return Stack(
                children: [
                  _buildAgencyUI(params),
                  if (!_isAgencyStaff) _buildJoinBar(params),
                ],
              );
            },
          );
        },
      ),
    );
  }

  bool get _isAgencyStaff => AgencyRoles.has(1) || AgencyRoles.has(2) || AgencyRoles.has(6);

  Widget _buildAgencyUI(ProfileParams param) {
    return AgencyVisitorView(
      data: AgencyVisitorData(
        name: param.name,
        image: param.img,
        id: param.id,
        agencyType: param.agencyType,
        membersCount: param.membersCount,
        country: param.country,
        bio: param.bio,
        ownerId: param.ownerId,
        ownerName: param.ownerName,
        ownerImage: param.ownerImage,
        ownerUid: param.owneruid,
        admins: param.admins ?? const [],
        stars: param.stars ?? const [],
      ),
      onOwnerTap: () => Methods().userProfileNavigator(context: context, userId: param.ownerId.toString()),
      onAdminsTap: () => Navigator.pushNamed(context, AgencyRoutes.adminsScreen, arguments: param.id),
      onStarsTap: () => Navigator.pushNamed(context, AgencyRoutes.starsScreen, arguments: param.id),
    );
  }

  Widget _buildJoinBar(ProfileParams param) {
    return PositionedDirectional(
      bottom: 0,
      start: 0,
      end: 0,
      child: BlocBuilder<JoinToAgenciesBloc, JoinToAgencyState>(
        bloc: di<JoinToAgenciesBloc>(),
        buildWhen: (prev, curr) => prev.state != curr.state,
        builder: (context, state) => AgencyJoinBar(
          requested: param.isJoinRequested == true,
          isLoading: state.state.isLoading,
          onJoin: () {
            if (!state.state.isLoading) {
              showJoinAgencyDialog(context, agencyId: param.id);
            }
          },
        ),
      ),
    );
  }
}

class ProfileParams {
  final String img;
  final String name;
  final String id;
  final String ownerImage;
  final String ownerName;
  final String owneruid;
  final int ownerId;
  final String agencyType;
  final bool isJoinRequested;
  final int membersCount;
  final String bio;
  final TheCountryEntity? country;
  final List<MemberEntity> members;
  final List<StarEntity>? stars;
  final List<StarEntity>? admins;

  const ProfileParams({
    required this.img,
    required this.name,
    required this.id,
    required this.ownerImage,
    required this.ownerName,
    required this.owneruid,
    required this.ownerId,
    required this.members,
    required this.agencyType,
    required this.stars,
    required this.admins,
    required this.isJoinRequested,
    this.membersCount = 0,
    this.bio = '',
    this.country,
  });

  /// The page opened from a profile: the answer of `agencies/show`.
  factory ProfileParams.fromShow(ShowAgencyModel? d) {
    final bio = (d?.bio ?? '').trim();
    return ProfileParams(
      img: d?.image ?? '',
      agencyType: d?.agencyType ?? 'shipping',
      name: d?.name ?? '',
      id: d?.id?.toString() ?? '',
      ownerImage: d?.owner?.profile?.image ?? '',
      ownerName: agencyOwnerDisplayName(d?.owner?.id, d?.owner?.name),
      owneruid: d?.owner?.uidText ?? '',
      ownerId: d?.owner?.id ?? 0,
      members: d?.members ?? [],
      admins: d?.admins ?? [],
      stars: d?.stars ?? [],
      isJoinRequested: d?.isJoinRequest ?? false,
      membersCount: d?.numOfHosts ?? 0,
      bio: bio.isNotEmpty ? bio : (d?.notice ?? ''),
      country: d?.country,
    );
  }

  /// The page opened from the list: a row of `agencies/filter`.
  factory ProfileParams.fromAgency(AgenciesEntity? a) {
    return ProfileParams(
      img: a?.image ?? '',
      agencyType: a?.agencyType ?? 'shipping',
      name: a?.name ?? '',
      id: a?.id?.toString() ?? '',
      ownerImage: a?.owner?.image ?? '',
      ownerName: agencyOwnerDisplayName(a?.owner?.id, a?.owner?.name),
      owneruid: a?.owner?.uid?.toString() ?? '',
      ownerId: a?.owner?.id ?? 0,
      members: a?.members ?? [],
      admins: a?.admins ?? [],
      stars: a?.stars ?? [],
      isJoinRequested: a?.isJoinRequest ?? false,
      membersCount: a?.totalMembers ?? 0,
      bio: a?.bio ?? '',
      country: a?.country,
    );
  }
}
