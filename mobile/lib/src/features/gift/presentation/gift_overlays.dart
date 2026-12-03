import 'package:general/src/features/gift/gift_types.dart';
import 'package:general/src/features/gift/domain/gift_minimize_pref.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/widgets/cache_alpha_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_vap_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_video_widget.dart';
import 'package:general/src/features/gift/presentation/bloc/gift_bloc/gift_bloc.dart';
import 'package:general/src/features/gift/presentation/view/widgets/show_normal_gift.dart';
import 'package:general/src/features/gift/presentation/alpha_gift_manager/alpha_gift_manager_bloc.dart';
import 'package:general/src/features/gift/presentation/alpha_gift_manager/alpha_gift_manager_state.dart';
import 'package:general/src/features/animated_media/widgets/cache_svga_widget.dart';

/// Gift overlays shared by the place `ForegroundWidget` and the live
/// place's `LiveForegroundWidget`.
///
/// Both foregrounds render an identical gift stack because the gift engine is
/// controller-agnostic: it is driven entirely by [GiftBloc],
/// and [AlphaGiftManagerBloc], none of which know whether
/// the place is audio or live. These widgets were previously duplicated verbatim
/// in the two foreground files.

/// The full-screen gift animation stack: image, mp4, alpha, svga and vap gifts,
/// each rendered from its own bloc so an unrelated gift state change cannot
/// rebuild the others.
///
/// These are the only clips in the app that own the gift queue, which is why
/// they are the only ones that mark themselves as a gift to the player. The
/// four cache players used to report every instance's ending — the alpha and
/// vap ones had no flag to check at all — so a place emoji, a rank medal or a
/// seat frame finishing, or merely failing to download, advanced the queue and
/// dropped the gift the user had paid for. The flag now says who is entitled
/// to do that, and GiftQueueManager's stall watchdog covers the case where
/// nobody does.
class GiftDisplayStack extends StatelessWidget {
  const GiftDisplayStack({super.key});

  @override
  Widget build(BuildContext context) {
    return Stack(
      children: [
        Align(
          alignment: Alignment.bottomCenter,
          child: BlocBuilder<GiftBloc, GiftState>(
            bloc: di<GiftBloc>(),
            buildWhen: (prev, curr) =>
                prev.isShowGift != curr.isShowGift ||
                prev.giftType != curr.giftType,
            builder: (context, state) {
              if (state.isShowGift && state.giftType == ShowGiftType.image) {
                return RepaintBoundary(
                  child: ShowNormalGift(state: state),
                );
              }
              return const SizedBox();
            },
          ),
        ),
        Align(
          alignment: Alignment.bottomCenter,
          child: BlocBuilder<GiftBloc, GiftState>(
            bloc: di<GiftBloc>(),
            buildWhen: (prev, curr) =>
                prev.isShowGift != curr.isShowGift ||
                prev.giftType != curr.giftType ||
                prev.isFamousGift != curr.isFamousGift ||
                prev.gift != curr.gift,
            builder: (context, state) {
              if (state.isShowGift && state.giftType == ShowGiftType.mp4) {
                return RepaintBoundary(
                  child: state.isFamousGift == true
                      ? _FamousGiftMinimizeToggle(
                          child: (isMinimize) => IgnorePointer(
                            child: CacheVideoWidget(
                              height: isMinimize
                                  ? (ScreenUtil().screenWidth / 1.15).h
                                  : ScreenUtil().screenHeight,
                              width: isMinimize
                                  ? (ScreenUtil().screenWidth / 1.15).w
                                  : ScreenUtil().screenWidth,
                              videoUrl: EndPoints.getImage(state.gift),
                              playOnce: true,
                              ownsGiftQueue: true,
                            ),
                          ),
                        )
                      : Stack(
                          children: [
                            SizedBox(
                                height:
                                    MediaQuery.of(context).size.height * 0.105),
                            Align(
                              alignment: Alignment.bottomCenter,
                              child: SizedBox(
                                height:
                                    MediaQuery.of(context).size.height * 0.730,
                                width: MediaQuery.of(context).size.width,
                                child: CacheVideoWidget(
                                  videoUrl: EndPoints.getImage(state.gift),
                                  playOnce: true,
                                  ownsGiftQueue: true,
                                ),
                              ),
                            ),
                          ],
                        ),
                );
              }
              return const SizedBox();
            },
          ),
        ),
        Align(
          alignment: Alignment.bottomCenter,
          child: BlocBuilder<AlphaGiftManagerBloc, AlphaGiftManagerState>(
            bloc: di<AlphaGiftManagerBloc>(),
            buildWhen: (prev, curr) =>
                prev.runtimeType != curr.runtimeType ||
                (prev is AlphaGiftManagerShowGift &&
                    curr is AlphaGiftManagerShowGift &&
                    (prev.isFamousGift != curr.isFamousGift ||
                        prev.giftPath != curr.giftPath)),
            builder: (context, state) {
              if (state is AlphaGiftManagerShowGift) {
                return RepaintBoundary(
                  child: state.isFamousGift == true
                      ? _FamousGiftMinimizeToggle(
                          child: (isMinimize) => CacheAlphaWidget(
                            height: isMinimize
                                ? (ScreenUtil().screenWidth / 1.15).h
                                : ScreenUtil().screenHeight,
                            width: isMinimize
                                ? (ScreenUtil().screenWidth / 1.15).w
                                : ScreenUtil().screenWidth,
                            url: EndPoints.getImage(state.giftPath),
                            ownsGiftQueue: true,
                          ),
                        )
                      : Stack(
                          children: [
                            SizedBox(
                                height:
                                    MediaQuery.of(context).size.height * 0.105),
                            Align(
                              alignment: Alignment.bottomCenter,
                              child: CacheAlphaWidget(
                                url: EndPoints.getImage(state.giftPath),
                                ownsGiftQueue: true,
                              ),
                            ),
                          ],
                        ),
                );
              }
              return const SizedBox();
            },
          ),
        ),
        Align(
          alignment: Alignment.bottomCenter,
          child: BlocBuilder<GiftBloc, GiftState>(
            bloc: di<GiftBloc>(),
            buildWhen: (prev, curr) =>
                prev.isShowGift != curr.isShowGift ||
                prev.giftType != curr.giftType ||
                prev.isFamousGift != curr.isFamousGift ||
                prev.gift != curr.gift,
            builder: (context, state) {
              if (state.isShowGift == true &&
                  state.giftType == ShowGiftType.svga) {
                return RepaintBoundary(
                  child: state.isFamousGift == true
                      ? _FamousGiftMinimizeToggle(
                          child: (isMinimize) => CacheSvgaWidget(
                            url: EndPoints.getImage(state.gift),
                            height: isMinimize
                                ? (ScreenUtil().screenWidth / 1.15).h
                                : ScreenUtil().screenHeight,
                            width: isMinimize
                                ? (ScreenUtil().screenWidth / 1.15).w
                                : ScreenUtil().screenWidth,
                            playOnce: true,
                            ownsGiftQueue: true,
                          ),
                        )
                      : CacheSvgaWidget(
                          url: EndPoints.getImage(state.gift),
                          playOnce: true,
                          ownsGiftQueue: true,
                        ),
                );
              }
              return const SizedBox();
            },
          ),
        ),
        BlocBuilder<GiftBloc, GiftState>(
          bloc: di<GiftBloc>(),
          buildWhen: (prev, curr) =>
              prev.isShowGift != curr.isShowGift ||
              prev.gift != curr.gift ||
              prev.giftType != curr.giftType ||
              prev.isFamousGift != curr.isFamousGift ||
              prev.isShowIntroFullScreen != curr.isShowIntroFullScreen,
          builder: (context, state) {
            if (state.isShowGift == true &&
                state.gift != "" &&
                state.giftType == ShowGiftType.vap) {
              return RepaintBoundary(
                child: state.isFamousGift == true
                    ? _FamousGiftMinimizeToggle(
                        child: (isMinimize) => IgnorePointer(
                          child: CachedVapWidget(
                            url: EndPoints.getImage(state.gift),
                            height: isMinimize
                                ? (ScreenUtil().screenWidth / 1.15).h
                                : ScreenUtil().screenHeight,
                            width: isMinimize
                                ? (ScreenUtil().screenWidth / 1.15).w
                                : ScreenUtil().screenWidth,
                            ownsGiftQueue: true,
                          ),
                        ),
                      )
                    : IgnorePointer(
                        child: Stack(
                          children: [
                            SizedBox(
                                height:
                                    MediaQuery.of(context).size.height * 0.105),
                            SizedBox(
                              height: state.isShowIntroFullScreen
                                  ? MediaQuery.of(context).size.height
                                  : MediaQuery.of(context).size.height * 0.730,
                              width: MediaQuery.of(context).size.width,
                              child: CachedVapWidget(
                                url: EndPoints.getImage(state.gift),
                                height: ScreenUtil().screenHeight,
                                width: ScreenUtil().screenWidth,
                                ownsGiftQueue: true,
                              ),
                            ),
                          ],
                        ),
                      ),
              );
            }
            return const SizedBox();
          },
        ),
      ],
    );
  }
}

/// Wraps a full-screen "famous gift" animation with the minimize / expand
/// toggle.
///
/// The preference is persisted in Hive and is owned by [GiftMinimizePref], one source for every place.
class _FamousGiftMinimizeToggle extends StatelessWidget {
  final Widget Function(bool isMinimize) child;
  const _FamousGiftMinimizeToggle({required this.child});

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<bool>(
      valueListenable: GiftMinimizePref.minimized,
      builder: (context, isMinimize, _) {
        return Stack(
          children: [
            child(isMinimize),
            Positioned(
              top: 50.h,
              right: 20.h,
              child: InkWell(
                onTap: () async {
                  await GiftMinimizePref.toggle();
                },
                child: Icon(
                  isMinimize
                      ? Icons.fullscreen
                      : Icons.fullscreen_exit,
                  color: AppRole.onDark,
                  size: 30.h,
                ),
              ),
            ),
          ],
        );
      },
    );
  }
}
