import 'package:general/src/features/agency/agency_standing.dart';
import 'package:general/src/features/agency/agency_assets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/manager_show_agency/show_agency_bloc.dart';
import 'package:general/src/features/agency/presentation/search_agency_screen/view/show_hosts_agency.dart';
import 'package:general/src/features/agency/domain/entity/agency_ranking_entity.dart';

class TopThreeAgencyWidget extends StatelessWidget {
  final List<AgencyRankingEntity> agencyEntity;
  final String imageRank;
  final bool? isRoom;
  final bool? isCharm;
  final bool? isWealth;
  final bool isPhoto;

  const TopThreeAgencyWidget({
    super.key,
    this.agencyEntity = const [],
    required this.imageRank,
    this.isRoom,
    this.isCharm,
    this.isWealth,
    this.isPhoto = false,
  });

  @override
  Widget build(BuildContext context) {
    if (agencyEntity.isEmpty) {
      return const AppEmptyState();
    }
    return SizedBox(
      height: 350.h,
      child: Stack(
        clipBehavior: Clip.none,
        alignment: AlignmentDirectional.center,
        children: [
          Positioned(
            top: 20.h,
            child: LeaderboardCardWidget(
              agencyEntity: agencyEntity.isNotEmpty ? agencyEntity[0] : null,
              frameImage: AgencyAssets.top1Frame,
              isUpper: true,
              assetImage: AgencyAssets.top1Bg,
              isPhoto: isPhoto,
            ),
          ),
          Positioned(
            bottom: -30.h,
            child: SizedBox(
              width: ScreenUtil().screenWidth - 50,
              child: Stack(
                alignment: AlignmentDirectional.center,
                children: [
                  Align(
                    alignment: AlignmentDirectional.topStart,
                    child: LeaderboardCardWidget(
                      // كان `length > 2` فكانت الوكالة رقم 2 تختفي لما يكون
                      // فيه وكالتين بالظبط. الحارس الصح موجود في الملف الشقيق
                      // top_three_widget.dart وما اتنقلش لملف الوكالات.
                      agencyEntity:
                          agencyEntity.length > 1 ? agencyEntity[1] : null,
                      frameImage: AgencyAssets.top2Frame,
                      assetImage: AgencyAssets.top2Bg,
                      isPhoto: isPhoto,
                    ),
                  ),
                  Align(
                    alignment: AlignmentDirectional.topEnd,
                    child: LeaderboardCardWidget(
                      agencyEntity:
                          agencyEntity.length > 2 ? agencyEntity[2] : null,
                      frameImage: AgencyAssets.top3Frame,
                      assetImage: AgencyAssets.top3Bg,
                      isPhoto: isPhoto,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class LeaderboardCardWidget extends StatelessWidget {
  final AgencyRankingEntity? agencyEntity;
  final String frameImage;
  final String assetImage;
  final bool isUpper;
  final bool isPhoto;

  const LeaderboardCardWidget({
    this.agencyEntity,
    required this.frameImage,
    required this.assetImage,
    this.isUpper = false,
    required this.isPhoto,
    super.key,
  });

  @override
  Widget build(BuildContext context) {
    return Stack(
      alignment: AlignmentDirectional.center,
      children: [
        SizedBox(
          height: 280.h,
          width: 100.w,
        ),
        Image.asset(
          assetImage,
          height: 200.h,
          width: 100.w,
          fit: BoxFit.fill,
        ),
        Positioned(
          top: 0,
          child: GestureDetector(
            onTap: () {
              di<ShowAgencyBloc>().add(
                ShowAgencyEvent(
                  agencyId: agencyEntity?.id ?? 0,
                  isFirstLoading: true,
                ),
              );
              Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (context) {
                    return const ShowHostsAgency(
                      agencyData: null,
                      isProfile: true,
                    );
                  },
                ),
              );
            },
            child: Stack(
              alignment: AlignmentDirectional.center,
              children: [
                UserImage(
                  shape: AvatarShape.entity,
                  image: '${agencyEntity?.img}',
                  displayName: agencyEntity?.name ?? '',
                  imageSize: 75.h,
                  overlaySize: 110.w,
                  isAsset: true,
                  boxFit: BoxFit.cover,
                ),
                Image.asset(
                  frameImage,
                  height: 100.h,
                  width: 100.w,
                  fit: BoxFit.fill,
                ),
              ],
            ),
          ),
        ),
        if (agencyEntity?.name != null)
          Container(
            width: 100.w,
            margin: context.paddingSymmetric(horizontal: 3),
            clipBehavior: Clip.none,
            child: Column(
              mainAxisAlignment: MainAxisAlignment.start,
              crossAxisAlignment: CrossAxisAlignment.center,
              children: [
                SizedBox(
                  width: 270.w,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.center,
                    children: [
                      TextWidget(
                        agencyEntity?.name ?? '',
                        style: context.bodyMedium.size(15).w500.colorExt(
                              AppRole.onDark,
                            ),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                      5.hBox,
                      AgencyStandingLabel(
                        standing:
                            agencyEntity?.standing ?? const AgencyStanding(),
                        centered: true,
                        color: ColorManager.textPrimary,
                        textStyle: context.bodyMedium.w500,
                        unitIcon: ImageWidget(
                          height: 20.h,
                          width: 20.w,
                          image: AgencyAssets.rankWealthIcon,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }

}
