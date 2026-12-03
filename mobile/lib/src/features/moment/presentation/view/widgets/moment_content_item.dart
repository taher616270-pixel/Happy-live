import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/features/moment/moment_assets.dart';
import 'package:general/src/features/moment/domain/entities/moment_requests.dart';
import 'package:general/src/features/moment/presentation/moment_posted_time.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/moment.dart';
import 'package:general/src/features/moment/presentation/view/widgets/moment_images_pager.dart';
import 'package:readmore/readmore.dart';
import '../component/moment_content/moment_content_screen.dart';
import '../component/moment_details/moment_details_screen.dart';

class MomentContentItem extends StatelessWidget {
  final MomentEntity moment;
  final int currentMomentIndex;
  final MomentType type;
  final MomentBloc momentBloc;

  const MomentContentItem(
      {super.key,
      required this.momentBloc,
      required this.moment,
      required this.currentMomentIndex,
      required this.type});

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: ColorManager.scaffoldBg,
        borderRadius: BorderRadius.circular(AppRadius.sm.r),
      ),
      padding: EdgeInsetsDirectional.only(bottom: AppSpace.md.h),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              GestureDetector(
                onTap: () {
                  Methods().userProfileNavigator(
                    context: context,
                    userId: '${moment.userId}',
                  );
                },
                child: SizedBox(
                  width: 75.w,
                  height: 75.w,
                  child: UserImage(
                    image: moment.userImage,
                    displayName: moment.userName,
                    overlay: moment.frame,
                    overlaySize: 75.w,
                    imageSize: 45.w,
                    boxFit: BoxFit.fill,
                  ),
                ),
              ),
              Flexible(
                child: GestureDetector(
                onTap: () {
                  Methods().userProfileNavigator(
                    context: context,
                    userId: '${moment.userId}',
                  );
                },
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisAlignment: MainAxisAlignment.start,
                  children: [
                    TextWidget(
                      moment.userName,
                      style: AppText.body(context)
                          .colorExt(ColorManager.textPrimary),
                    ),
                    AppSpace.xs.hBox,
                    TextWidget(
                      formatMomentPostedDateTime(moment.creeatedTime, locale: context.locale.languageCode),
                      style: AppText.caption(context)
                          .colorExt(AppRole.textSecondary),
                      overflow: TextOverflow.ellipsis,
                    ),
                  ],
                ),
              ),
              ),
              const Spacer(),
              if (!moment.isFollow &&
                  MyDataModel.getInstance().id.toString() !=
                      moment.userId.toString())
                InkWell(
                  onTap: () {
                    momentBloc.add(
                      MomentFollowEvent(
                        momentId: moment.momentId,
                        currentMoment: moment,
                        userID: moment.userId,
                      ),
                    );
                  },
                  child: Container(
                    padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.xs.h),
                    margin: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.md.w),
                    decoration: BoxDecoration(
                      color: ColorManager.primary,
                      shape: BoxShape.rectangle,
                      borderRadius: BorderRadius.circular(AppRadius.full.r),
                    ),
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        TextWidget(
                          MomentStrings.follow.tr(),
                          style: AppText.body(context)
                              .colorExt(AppRole.onAccent),
                        ),
                      ],
                    ),
                  ),
                )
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
                                  type: type,
                                  imageIndex: 0,
                                  momentBloc: momentBloc,
                                ),
                              ),
                            );
                          },
                          child: ImageViewWidget(
                            url: moment.images[0].isLocal
                                ? moment.images[0].image
                                : EndPoints.getImage(
                                    moment.images[0].image,
                                  ),
                            isLocal: moment.images[0].isLocal,
                            maxHeight: 400.h,
                            radius: 4.r,
                            boxFit: BoxFit.cover,
                          ),
                        )
                      : MomentImagesPager(
                          images: moment.images,
                          urlOf: (image) => image.isLocal ? image.image : EndPoints.getImage(image.image),
                          height: 400.h,
                          radius: AppRadius.sm.r,
                          onOpen: (index) => Navigator.push(
                            context,
                            MomentViewerRoute(
 builder: (context) => MomentDetailstScreen(
                                currentMoment: moment,
                                currentMomentIndex: currentMomentIndex,
                                momentId: moment.momentId,
                                type: type,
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
                          LikeMomentData(
                            momentId: moment.momentId.toString(),
                          ),
                        );
                        if (moment.isLike) {
                          momentBloc.add(
                            UpdateIsLikeEvent(
                              momentId: moment.momentId,
                              type: type,
                              isLike: false,
                              likeNum: moment.likeNum - 1,
                            ),
                          );
                        } else {
                          momentBloc.add(
                            UpdateIsLikeEvent(
                              type: type,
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
                            color: moment.isLike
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
                            builder: (context) => MomentContentScreen(
                              currentMoment: moment,
                              momentBloc: momentBloc,
                              currentMomentIndex: currentMomentIndex,
                              momentId: moment.momentId,
                              type: type,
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
              if (MyDataModel.getInstance().id.toString() !=
                      moment.userId.toString() &&
                  Places.entry('chats.open', 'chats') != null)
                Container(
                  padding:
                      EdgeInsetsDirectional.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.xs.h),
                  margin: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.md.w),
                  decoration: BoxDecoration(
                    color: ColorManager.primary,
                    shape: BoxShape.rectangle,
                    borderRadius: BorderRadius.circular(AppRadius.full.r),
                  ),
                  child: InkWell(
                    onTap: () {
                      Places.entry('chats.open', 'chats')
?.get<Future<void> Function(BuildContext, Map<String, Object?>)>('openConversation')
?.call(context, <String, Object?>{
                          'hasColorName': false,
                          'name': moment.userName,
                          'image': moment.userImage,
                          'userId': moment.userId.toString()});
                    },
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        ImageWidget(
                          height: 18,
                          width: 20,
                          boxFit: BoxFit.fill,
                          image: MomentAssets.profileMsgIcon,
                          color: AppRole.onAccent,
                        ),
                        AppSpace.xs.wBox,
                        TextWidget(
                          MomentStrings.sayHi.tr(),
                          style: AppText.body(context)
                              .colorExt(AppRole.onAccent),
                        ),
                      ],
                    ),
                  ),
                )
            ],
          ),
        ],
      ),
    );
  }
}
