import 'package:general/src/features/moment/domain/moment_ownership.dart';
import 'package:general/src/features/moment/moment_times.dart';
import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/features/moment/moment_assets.dart';
import 'package:general/src/features/moment/domain/entities/moment_requests.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/dynamic_link_handler.dart';
import 'package:general/src/features/moment/moment.dart';
import 'package:general/src/features/moment/presentation/view/component/moment_details/moment_details_screen.dart';
import 'package:general/src/features/moment/presentation/view/component/report_moment/report_moment_dialog.dart';
import 'package:general/src/features/moment/presentation/view/widgets/moment_images_pager.dart';
import 'package:readmore/readmore.dart';
import 'package:general/src/features/moment/presentation/moment_share.dart';

import '../component/moment_content/moment_content_screen.dart';

class MomentItem extends StatelessWidget {
  final MomentEntity moment;
  final int currentMomentIndex;
  final MomentType momentType;
  final MomentBloc momentBloc;

  const MomentItem({
    super.key,
    required this.moment,
    required this.currentMomentIndex,
    required this.momentType,
    required this.momentBloc,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: ColorManager.transparent,
        borderRadius: BorderRadius.circular(AppRadius.sm.r),
      ),
      padding: EdgeInsetsDirectional.symmetric(vertical: AppSpace.md.h),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Padding(
                padding: EdgeInsetsDirectional.only(start: AppSpace.lg.w),
                child: TextWidget(
                  MomentStrings.postedByDate.tr(
                    namedArgs: {
                      'date': formatWithAppLanguage(
                        "MM-dd-yyyy hh:mm",
                        DateTime.parse(moment.creeatedTime).toLocal(),
                      ),
                    },
                  ),
                  isTranslate: false,
                  style: AppText.caption(context)
                      .colorExt(AppRole.textSecondary),
                ),
              ),
              PopupMenuButton<int>(
                icon: Icon(
                  Icons.more_horiz,
                  size: 22.sp,
                  color: AppRole.textSecondary.withValues(alpha: (0.5)),
                ),
                onSelected: (value) {
                  if (value == 1) {
                    Navigator.push(
                      context,
                      MaterialPageRoute(
                        builder:
                            (context) => MomentReportDialog(
                              momentId: moment.momentId.toString(),
                            ),
                      ),
                    );
                  } else if ((value == 2)) {
                    momentBloc.add(
                      DeleteMomentData(
                        type: momentType,
                        momentId: moment.momentId.toString(),
                        context: context,
                      ),
                    );
                  }
                },
                itemBuilder:
                    (context) => [
                      if (!isMyMoment(moment, MyDataModel.getInstance().id))
                        PopupMenuItem(
                          value: 1,
                          child: Center(
                            child: Row(
                              mainAxisAlignment: MainAxisAlignment.center,
                              crossAxisAlignment: CrossAxisAlignment.center,
                              children: [
                                Image.asset(
                                  MomentAssets.dangerIcon,
                                  height: 20.w,
                                  width: 20.w,
                                  color: AppRole.onDark,
                                ),
                                AppSpace.xs.wBox,
                                TextWidget(
                                  MomentStrings.flag.tr(),
                                  textAlign: TextAlign.center,
                                  style: context.bodyMedium.colorExt(
                                    AppRole.onDark,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ),
                      if (isMyMoment(moment, MyDataModel.getInstance().id))
                        PopupMenuItem(
                          value: 2,
                          child: Center(
                            child: Row(
                              mainAxisAlignment: MainAxisAlignment.center,
                              crossAxisAlignment: CrossAxisAlignment.center,
                              children: [
                                Image.asset(
                                  MomentAssets.trashIcon,
                                  height: 20.w,
                                  width: 20.w,
                                  color: AppRole.onDark,
                                ),
                                AppSpace.xs.wBox,
                                TextWidget(
                                  StringManager.delete.tr(),
                                  textAlign: TextAlign.center,
                                  style: context.bodyMedium.colorExt(
                                    AppRole.onDark,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ),
                    ],
                offset: const Offset(50, 30),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(AppRadius.sm.r)),
                color: AppRole.shadow(0.69),
                elevation: 2,
              ),
            ],
          ),
          Padding(
            padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.lg.w),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                SizedBox(
                  width: 280.w,
                  child: ReadMoreText(
                    moment.moment,
                    trimMode: TrimMode.Line,
                    trimLines: 2,
                    style: AppText.body(context).w400,
                    trimCollapsedText: MomentStrings.showMore.tr(),
                    trimExpandedText: StringManager.showLess.tr(),
                  ),
                ),
                AppSpace.lg.hBox,
                if (moment.images.isNotEmpty) ...[
                  AppSpace.xs.hBox,
                  moment.images.length == 1
                      ? GestureDetector(
                        onTap: () {
                          Navigator.push(
                            context,
                            MomentViewerRoute(
 builder: (context) => MomentDetailstScreen(
                                    currentMoment: moment,
                                    currentMomentIndex: currentMomentIndex,
                                    momentId: moment.momentId,
                                    type: momentType,
                                    momentBloc: momentBloc,
                                    imageIndex: 0,
                                  ),
                            ),
                          );
                        },
                        child: ImageViewWidget(
                          key: ValueKey(moment.images[0].image),
                          url: moment.images[0].image,
                          isLocal: moment.images[0].isLocal,
                          radius: 5.r,
                          boxFit: BoxFit.cover,
                          height: 300.h,
                        ),
                      )
                      : MomentImagesPager(
                          images: moment.images,
                          height: 300.h,
                          radius: AppRadius.sm.r,
                          onOpen: (index) => Navigator.push(
                            context,
                            MomentViewerRoute(
 builder: (context) => MomentDetailstScreen(
                                currentMoment: moment,
                                currentMomentIndex: currentMomentIndex,
                                momentId: moment.momentId,
                                type: momentType,
                                imageIndex: index,
                                momentBloc: momentBloc,
                              ),
                            ),
                          ),
                        ),
                ],
              ],
            ),
          ),
          AppSpace.lg.hBox,
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              Padding(
                padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.lg.w),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    GestureDetector(
                      onTap: () {
                        momentBloc.add(
                          LikeMomentData(momentId: moment.momentId.toString()),
                        );
                        if (moment.isLike) {
                          momentBloc.add(
                            UpdateIsLikeEvent(
                              momentId: moment.momentId,
                              type: momentType,
                              isLike: false,
                              likeNum: moment.likeNum - 1,
                            ),
                          );
                        } else {
                          momentBloc.add(
                            UpdateIsLikeEvent(
                              type: momentType,
                              momentId: moment.momentId,
                              isLike: true,
                              likeNum: moment.likeNum + 1,
                            ),
                          );
                        }
                      },
                      child: Row(
                        children: [
                          Image.asset(
                            moment.isLike
                                ? MomentAssets.loveHeartIcon2
                                : MomentAssets.loveHeartIcon,
                            height: 25.w,
                            width: 25.w,
                            color:
                                moment.isLike
                                    ? AppRole.accent
                                    : AppRole.textSecondary,
                          ),
                          AppSpace.xs.wBox,
                          TextWidget(
                            AppNum.adaptive(moment.likeNum, tight: true),
                            style: AppText.body(context).w500
                                .colorExt(AppRole.textSecondary),
                          ),
                        ],
                      ),
                    ),
                    AppSpace.section.wBox,
                    GestureDetector(
                      onTap: () {
                        Navigator.push(
                          context,
                          MaterialPageRoute(
                            builder:
                                (context) => MomentContentScreen(
                                  currentMoment: moment,
                                  momentBloc: momentBloc,
                                  currentMomentIndex: currentMomentIndex,
                                  momentId: moment.momentId,
                                  type: momentType,
                                ),
                          ),
                        );
                      },
                      child: Row(
                        children: [
                          Image.asset(
                            MomentAssets.commentIcon2,
                            height: 25.w,
                            width: 25.w,
                            color: AppRole.textSecondary,
                          ),
                          AppSpace.xs.wBox,
                          TextWidget(
                            AppNum.adaptive(moment.commentNum, tight: true),
                            style: AppText.body(context).w500
                                .colorExt(AppRole.textSecondary),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              Row(
                children: [
                  InkWell(
                    onTap: () async {
                      try {
                        final Map<String, dynamic> map_ = {
                          'type': 'moment',
                          'id': moment.momentId.toString(),
                          'data': MomentModel.fromEntity(moment),
                          'path': 'moment',
                        };

                        final String dynamicLink = await DynamicLinkHandler
                            .instance
                            .buildShareLink(
                              DynamicLinkHandler.encodePayload(map_),
                            );

                        await shareMoment(
                          source: momentBloc.feedSource,
                          momentId: moment.momentId,
                          link: Uri.parse(dynamicLink),
                          subject: MomentStrings.amazingMoment.tr(),
                        );
                      } catch (error) {
                        AppToast.error(
                          context,
                          MomentStrings.unableToShareMoment.tr(),
                        );
                      }
                    },
                    child: ImageWidget(
                      image: MomentAssets.shareMoment,
                      height: 20.h,
                      width: 20.h,
                      color: AppRole.textSecondary,
                    ),
                  ),
                ],
              ),
            ],
          ),
        ],
      ),
    );
  }
}
