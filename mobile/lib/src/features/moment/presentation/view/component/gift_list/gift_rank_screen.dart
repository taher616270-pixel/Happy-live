import 'package:general/src/features/moment/moment_assets.dart';
import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/domain/entities/moment_params.dart';

class GiftRankScreen extends StatelessWidget {
  final GiftRankArguments args;

  const GiftRankScreen({super.key, required this.args});

  @override
  Widget build(BuildContext context) {
    final momentGiftList = args.momentGiftList;
    final topIndexes = args.topIndexes;
    return AppScaffold(
      appBar: AppBarWidget(
        title: MomentStrings.giftRank.tr(),
      ),
      backgroundColor: ColorManager.scaffoldBg,
      body: Column(
        children: [
          momentGiftList.isNotEmpty
              ? Expanded(
                  child: ListView.builder(
                    itemCount: momentGiftList.length, // Use the passed list
                    itemBuilder: (context, index) {
                      final gift = momentGiftList[index];
                      final isTopUser = index == topIndexes;

                      return Padding(
                        padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.sm.h),
                        child: Row(
                          crossAxisAlignment: CrossAxisAlignment.center,
                          children: [
                            // Rank number (you might need to implement ranking logic based on totalNumGift)
                            TextWidget(
                              '${index + 1}',
                              style: AppText.heading(context),
                            ),
                            SizedBox(width: AppSpace.md.w),
                            // Avatar or placeholder
                            Stack(
                              children: [
                                ImageViewWidget(
                                  url: gift.image,
                                  boxFit: BoxFit.cover,
                                  width: 45.w,
                                  height: 45.h,
                                  shape: BoxShape.circle,
                                ),
                                if (isTopUser)
                                  Positioned(
                                    top: 0,
                                    left: 0,
                                    child: const AppIcon(
                                      Icons.star,
                                      size: 14,
                                      tone: AppIconTone.accent,
                                    ),
                                  ),
                              ],
                            ),
                            SizedBox(width: AppSpace.md.w),
                            // Name and subtitle
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  TextWidget(
                                    gift.name, // Use name from MomentGiftModel
                                    style: AppText.body(context).w700,
                                  ),
                                  TextWidget(
                                    MomentStrings.giftSent.tr(namedArgs: {'count': '${gift.totalNumGift}'}),
                                    isTranslate: false,
                                    // Use totalNumGift
                                    style: AppText.preview(context),
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ),
                      );
                    },
                  ),
                )
              : Padding(
                  padding:
                      EdgeInsets.symmetric(
                          horizontal: AppSpace.lg.w, vertical: AppSpace.sm.h),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.center,
                    children: [
                      // Rank number (you might need to implement ranking logic based on totalNumGift)
                      TextWidget(
                        '${1}',
                        style: AppText.title(context).w400,
                      ),
                      SizedBox(width: AppSpace.md.w),
                      // Avatar or placeholder
                      CircleAvatar(
                        radius: 24,
                        backgroundColor: AppRole.textSecondary.withAlpha(70),
                        child: Image.asset(
                          MomentAssets.gifterPlaceholder,
                          width: 30,
                          height: 30,
                        ),
                      ),
                      SizedBox(width: AppSpace.md.w),
                      // Name and subtitle
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            TextWidget(
                              MomentStrings.giftListLabel,
                              style: AppText.body(context),
                            ),
                            TextWidget(
                              MomentStrings.giveGift, // Use totalNumGift
                              style: AppText.preview(context),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
        ],
      ),
    );
  }
}
