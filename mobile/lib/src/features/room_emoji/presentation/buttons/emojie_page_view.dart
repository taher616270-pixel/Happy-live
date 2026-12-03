import 'package:general/src/components/user_tiers/user_tiers.dart';
import 'package:general/src/components/person_look/user_look.dart';
import 'package:general/src/features/room_emoji/room_emoji_strings.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_colors.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'dart:math';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/widgets/cache_alpha_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_vap_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_video_widget.dart';
import 'package:general/src/features/room_emoji/presentation/buttons/most_used_emojie_view.dart';
import 'package:general/src/features/room_emoji/presentation/manager/emojie_bloc.dart';
import 'package:general/src/features/room_emoji/presentation/manager/emojie_event.dart';
import 'package:general/src/features/room_emoji/presentation/manager/emojie_state.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/animated_media/widgets/cache_svga_widget.dart';
import 'package:general/src/features/room_emoji/domain/entities/emoji_entity.dart';

class EmojiePageView extends StatefulWidget {
  final String userId;
  final String roomId;
  final int categoryId;

  static int index = 0;

  const EmojiePageView({
    required this.numberOfPages,
    required this.roomId,
    required this.userId,
    required this.categoryId,
    super.key,
  });

  final int numberOfPages;

  @override
  State<EmojiePageView> createState() => _EmojiePageViewState();
}

class _EmojiePageViewState extends State<EmojiePageView> {
  final ValueNotifier<int> _pageIndexNotifier = ValueNotifier<int>(0);

  @override
  void dispose() {
    _pageIndexNotifier.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<EmojieBloc, EmojieState>(
      bloc: di<EmojieBloc>(),
      buildWhen: (prev, curr) => prev.getReqStateById(widget.categoryId) != curr.getReqStateById(widget.categoryId) || prev.getEmojisById(widget.categoryId) != curr.getEmojisById(widget.categoryId) || prev.categories != curr.categories,
      builder: (context, state) {
        final reqState = state.getReqStateById(widget.categoryId);
        final emojis = state.getEmojisById(widget.categoryId);
        // final message = state.getMessageById(widget.categoryId);

        if (reqState == RequestState.error) {
          return Center(
            child: AppErrorView(
              accentColor: PinnedColors.gold,
              onRetry: () {
                final category = state.categories.firstWhere(
                  (c) => c.id == widget.categoryId,
                );
                di<EmojieBloc>().add(
                  FetchEmojisByCategoryEvent(
                    categoryId: category.id,
                    typeId: category.id,
                  ),
                );
              },
            ),
          );
        } else if (reqState == RequestState.loading) {
          return const Center(child: AppLoading(color: PinnedColors.gold));
        } else if (reqState == RequestState.loaded) {
          if (emojis.isEmpty) {
            return Center(
              child: AppEmptyState(
                accentColor: PinnedColors.gold,
                title: RoomEmojiStrings.noEmojis,
                message: RoomEmojiStrings.noEmojisMsg,
                // Emoji sheet background is always black; force light text so
                // the message is never black-on-black.
                titleStyle: context.bodyMedium.colorExt(ColorManager.white),
                messageStyle:
                    context.bodySmall.colorExt(ColorManager.white),
                onAction: () {
                  final category = state.categories.firstWhere(
                    (c) => c.id == widget.categoryId,
                  );
                  di<EmojieBloc>().add(
                    FetchEmojisByCategoryEvent(
                      categoryId: category.id,
                      typeId: category.id,
                    ),
                  );
                },
              ),
            );
          }

          int emojisPerPage = 15;

          List<List<EmojiEntity>> emojiPages = [];
          for (int i = 0; i < emojis.length; i += emojisPerPage) {
            int end = i + emojisPerPage;
            if (end > emojis.length) {
              end = emojis.length;
            }
            emojiPages.add(emojis.sublist(i, end));
          }

          return Column(
            children: [
              SizedBox(
                height: 250.h,
                child: PageView.builder(
                  itemCount: emojiPages.length,
                  onPageChanged: (value) => _pageIndexNotifier.value = value,
                  itemBuilder: (context, pageIndex) {
                    return GridView.builder(
                      physics: const NeverScrollableScrollPhysics(),
                      gridDelegate:
                          const SliverGridDelegateWithFixedCrossAxisCount(
                        crossAxisCount: 5,
                        crossAxisSpacing: 10.0,
                        mainAxisSpacing: 10.0,
                      ),
                      padding: context.paddingAll(0),
                      itemCount: emojiPages[pageIndex].length,
                      itemBuilder: (context, index) {
                        final emoji = emojiPages[pageIndex][index];

                        return InkWell(
                          onTap: () => MostUsedEmojieView.sendEmojie(
                            context,
                            emoji,
                            widget.userId,
                          ),
                          child: Padding(
                            padding: context.paddingAll(10),
                            child: emoji.type == "svga"
                                ? CacheSvgaWidget(
                                    url: EndPoints.getImage(emoji.emoji),
                                    pauseWhenHidden: true,
                                  )
                                : emoji.type == "vap"
                                    ? CachedVapWidget(url: emoji.emoji)
                                    : emoji.type == "alpha"
                                        ? CacheAlphaWidget(url: emoji.emoji)
                                        : emoji.type == "mp4"
                                            ? CacheVideoWidget(
                                                videoUrl: emoji.emoji,
                                              )
                                            : ImageViewWidget(
                                                url: emoji.emoji,
                                                boxFit: BoxFit.contain,
                                              ),
                          ),
                        );
                      },
                    );
                  },
                ),
              ),
              if (emojiPages.length > 1)
                ValueListenableBuilder<int>(
                  valueListenable: _pageIndexNotifier,
                  builder: (context, currentPage, child) {
                    return Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: List.generate(emojiPages.length, (index) {
                        return Container(
                          margin: context.paddingSymmetric(horizontal: 4.0),
                          width: 8.w,
                          height: 8.h,
                          decoration: BoxDecoration(
                            shape: BoxShape.circle,
                            color: currentPage == index
                                ? ColorManager.white
                                : RoomColors.lightGray2,
                          ),
                        );
                      }),
                    );
                  },
                )
            ],
          );
        } else {
          // Initial/unknown state: show a clean localized empty message
          // instead of a bare blank box on the black sheet.
          final hasCategory =
              state.categories.any((c) => c.id == widget.categoryId);
          return Center(
            child: AppEmptyState(
              accentColor: PinnedColors.gold,
              title: RoomEmojiStrings.noEmojis,
              message: RoomEmojiStrings.noEmojisMsg,
              titleStyle: context.bodyMedium.colorExt(ColorManager.white),
              messageStyle: context.bodySmall.colorExt(ColorManager.white),
              onAction: hasCategory
                  ? () {
                      di<EmojieBloc>().add(
                        FetchEmojisByCategoryEvent(
                          categoryId: widget.categoryId,
                          typeId: widget.categoryId,
                        ),
                      );
                    }
                  : null,
            ),
          );
        }
      },
    );
  }

}
