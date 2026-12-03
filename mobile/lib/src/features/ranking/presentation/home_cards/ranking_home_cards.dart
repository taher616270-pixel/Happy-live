import 'package:general/src/features/ranking/ranking_colors.dart';
import 'package:general/src/features/ranking/ranking_routes.dart';
import 'package:general/src/features/ranking/ranking_strings.dart';
import 'package:general/src/features/ranking/ranking_assets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/presentation/bloc/top_users/fetch_top_ranking_bloc.dart';

class RankingHomeCards extends StatelessWidget {
  const RankingHomeCards({super.key});

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<FetchTopUserImageBloc, FetchTopRankingState>(
      bloc: di<FetchTopUserImageBloc>(),
      buildWhen:
          (previous, current) =>
              previous.rankingEntity != current.rankingEntity ||
              previous.requestState != current.requestState,
      builder: (context, state) {
        return Row(
          children: [
            10.wBox,
            // Wealth Rankings Card
            Expanded(
              child: GestureDetector(
                onTap: () {
                  Navigator.pushNamed(
                    context,
                    RankingRoutes.screen,
                    arguments: 1,
                  );
                },
                child: _RankingCardWidget(
                  title: RankingStrings.wealthRankings,
                  backgroundImage: RankingAssets.icWrBg,
                  crownImages: [
                    RankingAssets.icWrCrown1,
                    RankingAssets.icWrCrown2,
                    RankingAssets.icWrCrown3,
                  ],
                  data: state.rankingEntity?.sender ?? [],
                ),
              ),
            ),
            5.wBox,
            // Charm Rankings Card
            Expanded(
              child: GestureDetector(
                onTap: () {
                  Navigator.pushNamed(
                    context,
                    RankingRoutes.screen,
                    arguments: 2,
                  );
                },
                child: _RankingCardWidget(
                  title: RankingStrings.charmRankings,
                  backgroundImage: RankingAssets.icCrBg,
                  crownImages: [
                    RankingAssets.icCrCrown1,
                    RankingAssets.icCrCrown2,
                    RankingAssets.icCrCrown3,
                  ],
                  data: state.rankingEntity?.receiver ?? [],
                ),
              ),
            ),
          ],
        );
      },
    );
  }
}

class _RankingCardWidget extends StatelessWidget {
  final String title;
  final String backgroundImage;
  final List<String> crownImages;
  final List<String?> data;

  const _RankingCardWidget({
    required this.title,
    required this.backgroundImage,
    required this.crownImages,
    required this.data,
  });

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: AppLanguage.isRtl ? TextDirection.rtl : TextDirection.ltr,
      child: Container(
        height: 65.h,
        width: ScreenUtil().screenWidth,
        // Nothing under the picture: its corners are cut (transparent) and a colour under it showed through as dark squares on the page.
        decoration: BoxDecoration(
          image: DecorationImage(
            fit: BoxFit.fill,
            image: AssetImage(backgroundImage),
            matchTextDirection: true,
          ),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            // The picture is blue or purple in both looks and the caption is white: on its own it was 3.4:1 around the letters, so it is
            // written on a plate of the kit's scrim colour, small enough to stay clear of the picture's cut corners.
            Padding(
              padding: context.paddingOnly(start: 6.5, top: 5, end: 6.5),
              child: DecoratedBox(
                decoration: BoxDecoration(
                  color: RankingColors.homeCardCaptionPlate,
                  borderRadius: BorderRadius.circular(AppRadius.full),
                ),
                child: TextWidget(
                  title,
                  textAlign: TextAlign.start,
                  padding: context.paddingSymmetric(horizontal: 6, vertical: 2.5),
                  style: context.bodyMedium.copyWith(color: AppRole.onDark, fontSize: 10.sp),
                ),
              ),
            ),
            const Spacer(),
            Padding(
              padding: context.paddingOnly(start: 7.5),
              child: SizedBox(
                height: 40.h,
                child: Stack(
                  clipBehavior: Clip.none,
                  children: [
                    if (data.length > 1 && data[1]?.isNotEmpty == true)
                      PositionedDirectional(
                        start: 0,
                        bottom: 0,
                        child: Stack(
                          alignment: Alignment.center,
                          children: [
                            ImageViewWidget(
                              url: data[1] ?? "",
                              height: 25.h,
                              width: 25.h,
                              shape: BoxShape.circle,
                            ),
                            ImageWidget(
                              image: crownImages[1],
                              height: 32.5.h,
                              width: 32.5.h,
                              boxFit: BoxFit.contain,
                            ),
                          ],
                        ),
                      ),
                    if (data.length > 2 && data[2]?.isNotEmpty == true)
                      PositionedDirectional(
                        start: 55.w,
                        bottom: 0,
                        child: Stack(
                          alignment: Alignment.center,
                          children: [
                            ImageViewWidget(
                              url: data[2] ?? "",
                              height: 25.h,
                              width: 25.h,
                              shape: BoxShape.circle,
                            ),
                            ImageWidget(
                              image: crownImages[2],
                              height: 32.5.h,
                              width: 32.5.h,
                              boxFit: BoxFit.contain,
                            ),
                          ],
                        ),
                      ),
                    if (data.isNotEmpty && data[0]?.isNotEmpty == true)
                      PositionedDirectional(
                        start: 25.w,
                        bottom: 0,
                        child: Stack(
                          alignment: Alignment.center,
                          children: [
                            ImageViewWidget(
                              url: data[0] ?? "",
                              height: 30.h,
                              width: 30.h,
                              shape: BoxShape.circle,
                            ),
                            ImageWidget(
                              image: crownImages[0],
                              height: 37.5.h,
                              width: 37.5.h,
                              boxFit: BoxFit.scaleDown,
                            ),
                          ],
                        ),
                      ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
