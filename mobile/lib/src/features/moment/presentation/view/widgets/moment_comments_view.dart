import 'package:general/src/features/moment/presentation/moment_posted_time.dart';
import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/features/moment/moment.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/presentation/view/widgets/moment_empty_panel.dart';

class MomentCommentsView extends StatelessWidget {
  const MomentCommentsView({
    super.key,
    required this.momentId,
  });

  final int momentId;

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<MomentCommentBloc, MomentCommentStates>(
      bloc: di<MomentCommentBloc>(),
      buildWhen: (prev, curr) =>
          prev.reqState != curr.reqState ||
          prev.momentsComment != curr.momentsComment,
      builder: (context, state) {
        if (!state.reqState.isLoaded || state.momentsComment.isEmpty) {
          final empty = MomentEmptyPanel(
            art: const AppQuietDisc(AppSvg.comment),
            title: MomentStrings.noCommentsYet,
            message: MomentStrings.noCommentsInvite.tr(),
          );
          return SliverToBoxAdapter(
            child: AppAsyncView(
              reqState: state.reqState,
              title: MomentStrings.noCommentsYet.tr(),
              subTitle: MomentStrings.noCommentsInvite.tr(),
              onTap: () {
                di<MomentCommentBloc>().add(FetchMomentComment(
                    momentId: momentId.toString(), page: "1"));
              },
              childEmpty: Padding(padding: EdgeInsets.symmetric(vertical: AppSpace.xxxl.h), child: empty),
              child: Padding(padding: EdgeInsets.symmetric(vertical: AppSpace.xxxl.h), child: empty),
            ),
          );
        }

        return SliverList.separated(
          separatorBuilder: (context, index) {
            return Padding(
              padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.lg.w),
              child: AppDivider(
                color: AppRole.textSecondary.withValues(alpha: (0.2)),
                thickness: 0.5,
              ),
            );
          },
          itemCount: state.momentsComment.length,
          itemBuilder: (context, index) {
            // Trigger pagination when reaching end
            if (index == state.momentsComment.length - 1) {
              WidgetsBinding.instance.addPostFrameCallback((_) {
                _checkPagination(state);
              });
            }
            return Container(
              padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.md.h),
              margin: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.xs.w, vertical: AppSpace.xs.h),
              decoration: BoxDecoration(
                color: ColorManager.transparent,
                borderRadius: BorderRadius.circular(AppRadius.sm.r),
              ),
              child: GestureDetector(
                onTap: () {
                  Methods().userProfileNavigator(
                    context: context,
                    userId: '${state.momentsComment[index].userId}',
                  );
                },
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    UserImage(
                      image: state.momentsComment[index].userProfilePic,
                      displayName: state.momentsComment[index].userName,
                      imageSize: 50.w,
                      boxFit: BoxFit.fill,
                    ),
                    AppSpace.md.wBox,
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            state.momentsComment[index].userName,
                            style: AppText.body(context)
                                .colorExt(AppRole.textSecondary
                                    .withValues(alpha: (0.98))),
                          ),
                          AppSpace.xs.hBox,
                          TextWidget(
                            formatMomentPostedDateTime(
                                state.momentsComment[index].commentTime,
                                locale: context.locale.languageCode),
                            style: AppText.caption(context).w500
                                .colorExt(AppRole.textSecondary
                                    .withValues(alpha: (0.68))),
                          ),
                          AppSpace.xs.hBox,
                          TextWidget(
                            state.momentsComment[index].comment,
                            style: AppText.body(context)
                                .colorExt(ColorManager.textPrimary),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            );
          },
        );
      },
    );
  }

  void _checkPagination(MomentCommentStates state) {
    if (state.lastPage > state.currentPage) {
      final int nextPage = state.currentPage + 1;
      di<MomentCommentBloc>().add(FetchMomentComment(
        isLoading: false,
        momentId: state.currentMomentId,
        page: '$nextPage',
      ));
    }
  }
}
