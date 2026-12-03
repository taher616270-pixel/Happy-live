import 'package:general/src/features/moment/moment_routes.dart';
import 'package:general/src/features/moment/moment_assets.dart';
import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/domain/entities/moment_params.dart';
import 'package:general/src/features/moment/presentation/bloc/moment_gift_bloc/moment_gift_bloc.dart';
import 'package:general/src/features/moment/presentation/bloc/moment_gift_bloc/moment_gift_state.dart';

class GiftListView extends StatelessWidget {
  const GiftListView({super.key});

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<MomentGiftBloc, MomentGiftState>(
      bloc: di<MomentGiftBloc>(),
      buildWhen: (prev, curr) => prev.momentGiftList != curr.momentGiftList,
      builder: (context, state) {
        final momentGiftList = state.momentGiftList;
        int topIndex = -1;
        if (momentGiftList.isNotEmpty) {
          int maxGifts = momentGiftList
              .map((e) => e.totalNumGift)
              .reduce((a, b) => a > b ? a : b);
          topIndex =
              momentGiftList.indexWhere((e) => e.totalNumGift == maxGifts);
        }
        return InkWell(
          onTap: () {
            Navigator.pushNamed(
              context,
              MomentRoutes.giftRank,
              arguments: GiftRankArguments(
                momentGiftList: momentGiftList,
                topIndexes: topIndex,
              ),
            );
          },
          child: Column(
            children: [
              Padding(
                padding:
                    EdgeInsets.symmetric(
                        horizontal: AppSpace.lg.w, vertical: AppSpace.xl.h),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Flexible(
                      child: TextWidget(
                        MomentStrings.giftListLabel,
                        style: AppText.title(context).w700,
                      ),
                    ),
                    SizedBox(width: AppSpace.md.w),
                    Flexible(
                      child: TextWidget(
                        MomentStrings.peopleSendGifts.tr(namedArgs: {
                          'count': AppNum.adaptive(state.momentGiftList.length),
                        }),
                        isTranslate: false,
                        style: AppText.preview(context),
                      ),
                    ),
                  ],
                ),
              ),
              SizedBox(
                  height: 80.h,
                  width: double.infinity,
                  child: state.momentGiftList.isNotEmpty
                      ? ListView.builder(
                          shrinkWrap: true,
                          padding: context.paddingZero(),
                          scrollDirection: Axis.horizontal,
                          physics: const AlwaysScrollableScrollPhysics(),
                          itemCount: state.momentGiftList.length,
                          itemBuilder: (context, index) {
                            final isTopUser = index == topIndex;

                            return Padding(
                              padding: EdgeInsetsDirectional.only(start: AppSpace.md.w),
                              child: Column(
                                children: [
                                  Stack(
                                    children: [
                                      ImageViewWidget(
                                        url: EndPoints.getImage(
                                            state.momentGiftList[index].image),
                                        height: 50.h,
                                        width: 50.h,
                                        shape: BoxShape.circle,
                                      ),
                                      if (isTopUser)
                                        Positioned(
                                          top: -2,
                                          left: -2,
                                          child: const AppIcon(Icons.star,
                                              size: 16,
                                              tone: AppIconTone.accent),
                                        ),
                                    ],
                                  ),
                                  Row(
                                    children: [
                                      const AppIcon(Icons.favorite,
                                          size: 14,
                                          tone: AppIconTone.secondary),
                                      SizedBox(width: AppSpace.xs.w),
                                      ConstrainedBox(
                                        constraints: BoxConstraints(
                                            maxWidth: 50.w, minWidth: 10.w),
                                        child: TextWidget(
                                          state.momentGiftList[index]
                                              .totalNumGift
                                              .toString(),
                                          style: context.bodyMedium.copyWith(
                                              color: ColorManager.secondaryText),
                                          overflow: TextOverflow.ellipsis,
                                        ),
                                      ),
                                    ],
                                  ),
                                ],
                              ),
                            );
                          },
                        )
                      : Padding(
                          padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.md.w),
                          child: Align(
                            alignment: Alignment.centerLeft,
                            child: FittedBox(
                              fit: BoxFit.scaleDown,
                              child: Column(
                                mainAxisSize: MainAxisSize.min,
                                crossAxisAlignment: CrossAxisAlignment.center,
                                mainAxisAlignment: MainAxisAlignment.center,
                                children: [
                                  CircleAvatar(
                                    radius: 24,
                                    backgroundColor:
                                        AppRole.textSecondary.withAlpha(70),
                                    child: Image.asset(
                                      MomentAssets.gifterPlaceholder,
                                      width: 30,
                                      height: 30,
                                    ),
                                  ),
                                  
                                ],
                              ),
                            ),
                          ),
                        )),
            ],
          ),
        );
      },
    );
  }
}
