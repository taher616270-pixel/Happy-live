import 'package:general/src/components/user_tiers/user_tiers.dart';
import 'package:general/src/components/value_format/value_format.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/components/person_look/user_look.dart';
import 'package:general/src/features/room_emoji/room_emoji_strings.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_colors.dart';
import 'package:general/src/features/room/room_assets.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/room_emoji/presentation/buttons/emojie_page_view.dart';
import 'package:general/src/features/room_emoji/presentation/buttons/most_used_emojie_view.dart';
import 'package:general/src/features/room_emoji/presentation/manager/emojie_bloc.dart';
import 'package:general/src/features/room_emoji/presentation/manager/emojie_event.dart';
import 'package:general/src/features/room_emoji/presentation/manager/emojie_state.dart';
import 'package:general/src/features/room/room.dart';

class EmojieWidget extends StatefulWidget {
  final String userId;
  final String roomId;

  const EmojieWidget({
    required this.roomId,
    required this.userId,
    super.key,
  });

  @override
  State<EmojieWidget> createState() => _EmojieWidgetState();
}

class _EmojieWidgetState extends State<EmojieWidget>
    with TickerProviderStateMixin {
  late TabController? emojiController;

  @override
  void initState() {
    super.initState();

    // Fetch emoji categories first
    if (!di<EmojieBloc>().state.reqStateEmojisCategory.isLoaded) {
      di<EmojieBloc>().add(const FetchEmojisCategoryEvent());
    }

    _initializeTabController();
  }

  void _initializeTabController() {
    final state = di<EmojieBloc>().state;

    if (state.categories.isEmpty) {
      emojiController = null;
      return;
    }

    // +1 for the leading personal "Most Used" tab.
    final tabLength = state.categories.length + 1;
    emojiController = TabController(length: tabLength, vsync: this);

    // Sheet opens on the Most Used tab, so no category tab is selected yet.
    EmojiePageView.index = -1;

    emojiController?.addListener(() {
      // Category-relative index: the variant-A games row is injected into the
      // FIRST CATEGORY grid (EmojiePageView.index == 0), which now sits at
      // controller index 1 behind the Most Used tab.
      final categoryIndex = (emojiController?.index ?? 0) - 1;
      EmojiePageView.index = categoryIndex;
      final state = di<EmojieBloc>().state;

      if (categoryIndex >= 0 && categoryIndex < state.categories.length) {
        final category = state.categories[categoryIndex];

        // Fetch emojis if not loaded
        if (state.getReqStateById(category.id) != RequestState.loaded) {
          di<EmojieBloc>().add(
            FetchEmojisByCategoryEvent(
              categoryId: category.id,
              typeId: category.id,
            ),
          );
        }
      }
    });

    // Load first tab data
    if (state.categories.isNotEmpty) {
      final firstCategory = state.categories.first;
      if (state.getReqStateById(firstCategory.id) != RequestState.loaded) {
        di<EmojieBloc>().add(
          FetchEmojisByCategoryEvent(
            categoryId: firstCategory.id,
            typeId: firstCategory.id,
          ),
        );
      }
    }
  }

  @override
  void dispose() {
    emojiController?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return BlocConsumer<EmojieBloc, EmojieState>(
      bloc: di<EmojieBloc>(),
      listener: (context, state) {
        // Re-initialize tab controller when categories are loaded
        if (state.reqStateEmojisCategory == RequestState.loaded &&
            (emojiController == null || emojiController!.length == 0)) {
          setState(() {
            _initializeTabController();
          });
        }
      },
      builder: (context, state) {
        if (state.reqStateEmojisCategory == RequestState.loading) {
          return Container(
            height: 342.h,
            decoration: BoxDecoration(
              color: ColorManager.black,
              borderRadius: BorderRadius.only(
                topRight: Radius.circular(AppRadius.md.r),
                topLeft: Radius.circular(AppRadius.md.r),
              ),
            ),
          );
        }

        if (state.reqStateEmojisCategory == RequestState.error) {
          return Container(
            height: 345.h,
            decoration: BoxDecoration(
              color: ColorManager.black,
              borderRadius: BorderRadius.only(
                topRight: Radius.circular(AppRadius.md.r),
                topLeft: Radius.circular(AppRadius.md.r),
              ),
            ),
            child: Center(
              child: AppErrorView(
                accentColor: PinnedColors.gold,
                onRetry: () =>
                    di<EmojieBloc>().add(const FetchEmojisCategoryEvent()),
              ),
            ),
          );
        }

        final isOnSeat = (RoomData.instance.utdController?.seatController
                    .isUserOnSeat(widget.userId) ??
                false) ||
            Places.flag('room.stage', 'inVideoRoom');

        final showEmojiTabs = state.categories.isNotEmpty &&
            emojiController != null &&
            isOnSeat;

        // When neither the emoji tabs nor the games row will render, the
        // sheet would otherwise be a bare black box. Show a clean localized
        // empty/unavailable state (light text on the black sheet) instead.
        if (!showEmojiTabs) {
          return Container(
            height: 345.h,
            decoration: BoxDecoration(
              color: ColorManager.black,
              borderRadius: BorderRadius.only(
                topRight: Radius.circular(AppRadius.md.r),
                topLeft: Radius.circular(AppRadius.md.r),
              ),
            ),
            child: Center(
              child: AppEmptyState(
                accentColor: PinnedColors.gold,
                title: RoomEmojiStrings.noEmojis,
                message: RoomEmojiStrings.noEmojisMsg,
                titleStyle: context.bodyMedium.colorExt(ColorManager.white),
                messageStyle:
                    context.bodySmall.colorExt(ColorManager.white),
                onAction: () => di<EmojieBloc>()
                    .add(const FetchEmojisCategoryEvent()),
              ),
            ),
          );
        }

        return Container(
          height: 345.h,
          decoration: BoxDecoration(
            color: ColorManager.black,
            borderRadius: BorderRadius.only(
              topRight: Radius.circular(AppRadius.md.r),
              topLeft: Radius.circular(AppRadius.md.r),
            ),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              // Tabs
              if (state.categories.isNotEmpty &&
                  emojiController != null &&
                  isOnSeat)
                Padding(
                  padding: context.paddingOnly(start: 20, top: 20, bottom: 10),
                  child: AppTabBar(controller: emojiController, isScrollable: true, activeStyle: context.bodyMedium.w600
                        .colorExt(PinnedColors.buttonText)
                        .size(14), inactiveStyle: context.bodyMedium
                        .colorExt(RoomColors.lightGray2)
                        .size(14), indicator: BoxDecoration(
                      color: PinnedColors.gold,
                      borderRadius: BorderRadius.horizontal(
                        right: Radius.circular(AppRadius.sm.r),
                        left: Radius.circular(AppRadius.sm.r),
                      ),
                    ), tabs: [
                      Tab(text: RoomEmojiStrings.mostUsed.tr()),
                      ...state.categories.map((category) {
                        return Tab(
                            text:
                                capitalizeFirstLetter(category.title));
                      }),
                    ]),
                ),

              // Tab Views
              if (state.categories.isNotEmpty &&
                  emojiController != null &&
                  isOnSeat)
                Expanded(
                  child: AppTabPages(controller: emojiController, children: [
                      MostUsedEmojieView(userId: widget.userId),
                      ...state.categories.map((category) {
                        return EmojiePageView(
                          numberOfPages: 1,
                          userId: widget.userId,
                          roomId: widget.roomId,
                          categoryId: category.id,
                        );
                      }),
                    ]),
                ),
            ],
          ),
        );
      },
    );
  }
}
