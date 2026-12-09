import 'package:general/src/features/agency/agency_standing.dart';
import 'package:general/src/features/agency/agency_assets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/widgets/show_svga.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/manager_show_agency/show_agency_bloc.dart';
import 'package:general/src/features/agency/presentation/search_agency_screen/view/show_hosts_agency.dart';
import 'package:general/src/features/agency/domain/entity/agency_ranking_entity.dart';

class OldTopThreeAgencyWidget extends StatelessWidget {
  final List<AgencyRankingEntity> agencyEntity;
  final String imageRank;
  final bool? isRoom;
  final bool? isCharm;
  final bool? isWealth;
  final bool isPhoto;

  const OldTopThreeAgencyWidget({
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
    return SizedBox(
      height: 420.h,
      child: Stack(
        clipBehavior: Clip.none,
        alignment: AlignmentDirectional.center,
        children: [
          Positioned(
            top: -15.h,
            child: LeaderboardCardWidget(
              agencyEntity: agencyEntity.isNotEmpty ? agencyEntity[0] : null,
              frameImage: AgencyAssets.wealthRank1Frame,
              isUpper: true,
              assetImage: AgencyAssets.rankWealthFrame1,
              isPhoto: isPhoto,
            ),
          ),
          Positioned(
            bottom: 0.h,
            child: SizedBox(
              width: ScreenUtil().screenWidth,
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
                      frameImage: AgencyAssets.wealthRank2Frame,
                      assetImage: AgencyAssets.rankWealthFrame2,
                      isPhoto: isPhoto,
                    ),
                  ),
                  Align(
                    alignment: AlignmentDirectional.topEnd,
                    child: LeaderboardCardWidget(
                      agencyEntity:
                          agencyEntity.length > 2 ? agencyEntity[2] : null,
                      frameImage: AgencyAssets.wealthRank3Frame,
                      assetImage: AgencyAssets.rankWealthFrame3,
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
        GestureDetector(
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
                imageSize: isUpper ? 75.h : 65.h,
                overlaySize: 110.w,
                isAsset: true,
                boxFit: BoxFit.cover,
              ),
              ShowSVGA(
                svgaAssetPath: frameImage,
                height: isUpper ? 220.h : 180,
                width: isUpper ? 380.w : 200.w,
                fit: BoxFit.fill,
                isPhoto: isPhoto,
                pngImg: assetImage,
              ),
            ],
          ),
        ),
        if (agencyEntity?.name != null)
          Container(
            width: 150.w,
            margin: context.paddingSymmetric(horizontal: 3),
            clipBehavior: Clip.none,
            child: Column(
              mainAxisAlignment: MainAxisAlignment.start,
              crossAxisAlignment: CrossAxisAlignment.center,
              children: [
                isUpper ? 185.hBox : 180.hBox,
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
