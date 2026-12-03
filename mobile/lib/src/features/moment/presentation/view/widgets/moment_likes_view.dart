import 'package:general/src/features/moment/moment_times.dart';
import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/presentation/bloc/moment_likes_bloc/moment_likes_bloc_state.dart';
import 'package:general/src/features/moment/presentation/view/widgets/moment_empty_panel.dart';

import '../../bloc/moment_likes_bloc/get_moment_likes_event.dart';
import '../../bloc/moment_likes_bloc/moment_likes_bloc_bloc.dart';

class MomentLikesView extends StatelessWidget {
  const MomentLikesView({
    super.key,
    required this.momentId,
  });

  final int momentId;

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<GetMomentLikesBloc, GetMomentLikesState>(
      bloc: di<GetMomentLikesBloc>(),
      buildWhen: (prev, curr) =>
          prev.reqState != curr.reqState ||
          prev.momentLikes != curr.momentLikes,
      builder: (context, state) {
        if (!state.reqState.isLoaded || state.momentLikes.isEmpty) {
          final empty = MomentEmptyPanel(
            art: const AppQuietDisc(AppSvg.heart),
            title: MomentStrings.noLikesYet,
            message: MomentStrings.noLikesInvite.tr(),
          );
          return SliverToBoxAdapter(
            child: AppAsyncView(
              reqState: state.reqState,
              title: MomentStrings.noLikesYet.tr(),
              subTitle: MomentStrings.noLikesInvite.tr(),
              onTap: () {
                di<GetMomentLikesBloc>().add(GetMomentLikesEvent(
                    momentId: momentId.toString(), page: "1"));
              },
              childEmpty: Padding(padding: EdgeInsets.symmetric(vertical: AppSpace.xxxl.h), child: empty),
              child: Padding(padding: EdgeInsets.symmetric(vertical: AppSpace.xxxl.h), child: empty),
            ),
          );
        }

        return SliverList.builder(
          itemCount: state.momentLikes.length,
          itemBuilder: (context, index) {
            if (index == state.momentLikes.length - 1) {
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
                    userId: '${state.momentLikes[index].userId}',
                  );
                },
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.center,
                  children: [
                    UserImage(
                      image: state.momentLikes[index].userImage,
                      displayName: state.momentLikes[index].userName,
                      imageSize: 45.w,
                      boxFit: BoxFit.fill,
                    ),
                    AppSpace.md.wBox,
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            state.momentLikes[index].userName,
                            style: AppText.body(context)
                                .colorExt(AppRole.textSecondary),
                          ),
                          AppSpace.xs.hBox,
                          TextWidget(
                            "${MomentStrings.liked.tr()} ${timeAgo(DateTime.parse(state.momentLikes[index].createdAt).toLocal())}",
                            style: AppText.body(context)
                                .colorExt(ColorManager.textPrimary),
                          )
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

  void _checkPagination(GetMomentLikesState state) {
    if (state.lastPage > state.currentPage) {
      final int nextPage = state.currentPage + 1;
      di<GetMomentLikesBloc>().add(GetMomentLikesEvent(
        page: '$nextPage',
        momentId: state.currentMomentId,
        isLoading: false,
      ));
    }
  }
}
