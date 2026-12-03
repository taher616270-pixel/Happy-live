import 'package:general/src/features/gift/gift_types.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/entro_signal.dart';
import 'package:general/src/features/animated_media/clip_outcome_signal.dart';
import 'package:general/src/features/gift/presentation/alpha_gift_manager/alpha_gift_manager_bloc.dart';
import 'package:general/src/features/gift/presentation/alpha_gift_manager/alpha_gift_manager_event.dart';
import 'package:general/src/features/gift/presentation/bloc/gift_bloc/gift_bloc.dart';
import 'package:general/src/features/gift/presentation/controller/gift_controller.dart';

/// Drives the gift queue from the playback outcomes core's cache players
/// report through [ClipOutcomeSignal].
///
/// Every branch here used to be a private method on one of those four players,
/// which is what made `core/widgets/cache` import [GiftBloc],
/// [AlphaGiftManagerBloc] and [GiftController]. The four are kept apart rather
/// than folded into one advance step because they were never the same step:
/// each player waits a different amount of time, nudges a different bloc on an
/// empty queue, and falls back to a different [ShowGiftType] for an entry it
/// does not recognise. Merging them would be a behaviour change wearing a
/// refactor's clothes.
class GiftPlaybackAdvancer implements ClipOutcomeHandler {
  const GiftPlaybackAdvancer();

  // --- late ends of a released gift ----------------------------------------

  /// How long after a stall release the end of that same clip is still its own late answer: releasing a vap head tears its widget down,
  /// and the native player answers the stop a moment later as if the clip had ended. That answer must not drop the gift now playing.
  static const Duration lateEndWindow = Duration(milliseconds: 2000);

  /// The clock of the window, a test moves it.
  @visibleForTesting
  static DateTime Function() clock = DateTime.now;

  static final Map<String, DateTime> _releasedVapClips = {};

  @visibleForTesting
  static void forgetReleasedClips() => _releasedVapClips.clear();

  /// True (and the note is used up) when [clip] is the end of a gift this queue released a moment ago.
  static bool _isLateEndOfReleased(String? clip) {
    if (clip == null) return false;
    final at = _releasedVapClips.remove(clip);
    return at != null && clock().difference(at) < lateEndWindow;
  }

  // --- stall ---------------------------------------------------------------

  /// The head has survived `GiftQueueManager.stallPasses` cleanup passes and
  /// no player ever reported on it.
  ///
  /// Every outcome below is reported by the player that ran the clip, so a
  /// clip whose player never runs, wedges, or is unmounted mid-wait reports
  /// nothing at all and the queue stops. Until the players learned to stay
  /// quiet about clips that are not gifts, an unrelated emoji finishing
  /// happened to release it; that was luck, not a design. This is the
  /// designed release: run the very advance the missing outcome would have
  /// run, chosen by the stalled head's own type so the wait, the bloc and the
  /// fallback type all stay exactly what that type has always used.
  void onHeadStalled(Map<String, dynamic> stalledHead) {
    switch (stalledHead['giftType']) {
      case 'alpha':
        // Not stale: the widget that would have answered is already gone,
        // which is the whole reason we are here.
        onAlphaCompleted(isStale: () => false);
        break;
      case 'vap':
        _releasedVapClips[EndPoints.getImage('${stalledHead['pathGift']}')] = clock();
        onVapCompleted();
        break;
      case 'mp4':
        onVideoEnded();
        break;
      default:
        onSvgaFinished();
    }
  }

  // --- alpha ---------------------------------------------------------------

  @override
  void onAlphaLoadFailed({required bool Function() isStale}) {
    if (GiftController().normalGiftsToShow.isEmpty) return;

    Future.delayed(const Duration(seconds: 3), () {
      if (isStale()) return;

      if (GiftController().normalGiftsToShow.isNotEmpty) {
        GiftController().normalGiftsToShow.removeAt(0);
        final next = GiftController().normalGiftsToShow.isNotEmpty
            ? GiftController().normalGiftsToShow[0]
            : null;

        if (next != null && next['wappel']['wappelImage'] != '') {
          EntroSignal.showEntro.value = next['wappel'];
        }
      }
    });

    Future.delayed(const Duration(seconds: 4), () {
      if (isStale()) return;

      if (GiftController().normalGiftsToShow.isEmpty) {
        di<GiftBloc>().add(const ShowGiftsEvent(
          pathGift: '',
          isShowGift: false,
          giftType: ShowGiftType.mp4,
        ));
        return;
      }

      final next = GiftController().normalGiftsToShow[0];
      final giftType = next['giftType'];
      final path = next['pathGift'];

      if (giftType == 'alpha') {
        di<AlphaGiftManagerBloc>().add(ShowAlphaGift(
          imgFile: path,
          isFamousGift: next['isShowGift'],
        ));
      } else {
        final type = {
          'vap': ShowGiftType.vap,
          'mp4': ShowGiftType.mp4,
          'svga': ShowGiftType.svga,
        }[giftType];

        di<GiftBloc>().add(ShowGiftsEvent(
          isShowGift: true,
          pathGift: path,
          isFamousGift: next['isFamousGift'],
          giftType: type ?? ShowGiftType.alpha,
        ));
      }

      if (next['wappel']['wappelImage'] != '') {
        EntroSignal.showEntro.value = next['wappel'];
      }
    });
  }

  @override
  void onAlphaCompleted({required bool Function() isStale}) {
    di<AlphaGiftManagerBloc>().add(const EndAlphaGift());

    if (GiftController().normalGiftsToShow.isNotEmpty) {
      GiftController().normalGiftsToShow.removeAt(0);
      Future.delayed(const Duration(milliseconds: 10), () {
        _showNextAfterAlpha(isStale);
      });
    }
  }

  void _showNextAfterAlpha(bool Function() isStale) {
    if (GiftController().normalGiftsToShow.isEmpty) {
      di<AlphaGiftManagerBloc>().add(const ShowAlphaGift(imgFile: ""));
      return;
    }

    final next = GiftController().normalGiftsToShow[0];
    final giftType = next['giftType'];
    final path = next['pathGift'];
    final wappel = next['wappel'];

    Future.delayed(const Duration(milliseconds: 100), () {
      if (isStale()) return;

      switch (giftType) {
        case 'alpha':
          di<AlphaGiftManagerBloc>().add(ShowAlphaGift(
            imgFile: path,
            isFamousGift: next['isShowGift'],
          ));
          break;
        case 'vap':
          di<GiftBloc>().add(ShowGiftsEvent(
            isShowGift: true,
            pathGift: path,
            isFamousGift: next['isFamousGift'],
            giftType: ShowGiftType.vap,
          ));
          break;
        case 'mp4':
          di<GiftBloc>().add(ShowGiftsEvent(
            isShowGift: true,
            pathGift: path,
            isFamousGift: next['isFamousGift'],
            giftType: ShowGiftType.mp4,
          ));
          break;
        default:
          di<GiftBloc>().add(ShowGiftsEvent(
            isShowGift: true,
            pathGift: path,
            isFamousGift: next['isFamousGift'],
            giftType: ShowGiftType.svga,
          ));
      }

      if (wappel != null && wappel['wappelImage'] != '') {
        EntroSignal.showEntro.value = wappel;
      }
    });
  }

  // --- svga ----------------------------------------------------------------

  @override
  void onSvgaFinished() {
    di<GiftBloc>().add(
      const ShowGiftsEvent(
        pathGift: "",
        isShowGift: false,
        giftType: ShowGiftType.svga,
      ),
    );

    if (GiftController().normalGiftsToShow.isNotEmpty) {
      GiftController().normalGiftsToShow.removeAt(0);

      if (GiftController().normalGiftsToShow.isEmpty) {
        di<GiftBloc>().add(const ShowGiftsEvent(
          pathGift: "",
          isShowGift: false,
          giftType: ShowGiftType.svga,
        ));
      } else {
        final gift = GiftController().normalGiftsToShow[0];
        _showNextAfterSvga(gift);
      }
    }
  }

  void _showNextAfterSvga(Map<String, dynamic> gift) {
    final type = gift['giftType'];
    final path = gift['pathGift'];
    final isFamous = gift['isFamousGift'];
    final wappelImage = gift['wappel']['wappelImage'] ?? '';

    Future.delayed(
      Duration(milliseconds: type == 'svga' ? 650 : 100),
      () {
        if (type == 'alpha') {
          di<AlphaGiftManagerBloc>().add(
            ShowAlphaGift(imgFile: path, isFamousGift: isFamous),
          );
        } else {
          di<GiftBloc>().add(
            ShowGiftsEvent(
              isShowGift: true,
              pathGift: path,
              isFamousGift: isFamous,
              giftType: _svgaNextGiftType(type),
            ),
          );
        }

        if (wappelImage.isNotEmpty) {
          EntroSignal.showEntro.value = gift['wappel'];
        }
      },
    );
  }

  ShowGiftType _svgaNextGiftType(String type) {
    switch (type) {
      case 'alpha':
        return ShowGiftType.alpha;
      case 'vap':
        return ShowGiftType.vap;
      case 'mp4':
        return ShowGiftType.mp4;
      default:
        return ShowGiftType.svga;
    }
  }

  // --- vap -----------------------------------------------------------------

  @override
  void onVapLoadFailed() {
    if (GiftController().normalGiftsToShow.isEmpty) return;

    Future.delayed(const Duration(seconds: 3), () {
      if (GiftController().normalGiftsToShow.isEmpty) return;
      GiftController().normalGiftsToShow.removeAt(0);
      final next = GiftController().normalGiftsToShow.isNotEmpty
          ? GiftController().normalGiftsToShow[0]
          : null;

      if (next != null && next['wappel']['wappelImage'] != '') {
        EntroSignal.showEntro.value = next['wappel'];
      }
    });

    Future.delayed(
      const Duration(seconds: 4),
      () {
        if (GiftController().normalGiftsToShow.isEmpty) {
          di<GiftBloc>().add(
            const ShowGiftsEvent(
              pathGift: '',
              isShowGift: false,
              giftType: ShowGiftType.mp4,
            ),
          );
          return;
        }

        final next = GiftController().normalGiftsToShow[0];
        final giftType = next['giftType'];
        final path = next['pathGift'];

        final type = {
          'vap': ShowGiftType.vap,
          'mp4': ShowGiftType.mp4,
          'svga': ShowGiftType.svga
        }[giftType];

        if (giftType == 'alpha') {
          di<AlphaGiftManagerBloc>().add(
            ShowAlphaGift(
              imgFile: path,
              isFamousGift: next['isFamousGift'],
            ),
          );
        } else {
          di<GiftBloc>().add(
            ShowGiftsEvent(
              isShowGift: true,
              pathGift: path,
              giftType: type ?? ShowGiftType.vap,
              isFamousGift: next['isFamousGift'],
            ),
          );
        }

        if (next['wappel']['wappelImage'] != '') {
          EntroSignal.showEntro.value = next['wappel'];
        }
      },
    );
  }

  @override
  void onVapCompleted({String? clip}) {
    if (_isLateEndOfReleased(clip)) return;
    di<GiftBloc>().add(
      const ShowGiftsEvent(
        pathGift: "",
        isShowGift: false,
        giftType: ShowGiftType.vap,
      ),
    );

    if (GiftController().normalGiftsToShow.isNotEmpty) {
      GiftController().normalGiftsToShow.removeAt(0);
      Future.delayed(
        const Duration(milliseconds: 10),
        () {
          if (GiftController().normalGiftsToShow.isEmpty) {
            di<GiftBloc>().add(
              const ShowGiftsEvent(
                pathGift: "",
                isShowGift: false,
                giftType: ShowGiftType.vap,
              ),
            );
          } else {
            _showNextAfterVap();
          }
        },
      );
    }
  }

  void _showNextAfterVap() {
    if (GiftController().normalGiftsToShow.isEmpty) return;

    final next = GiftController().normalGiftsToShow[0];
    final giftType = next['giftType'];
    final path = next['pathGift'];

    Future.delayed(
      const Duration(milliseconds: 100),
      () {
        if (giftType == 'alpha') {
          di<AlphaGiftManagerBloc>().add(
            ShowAlphaGift(
              imgFile: path,
              isFamousGift: next['isFamousGift'],
            ),
          );
        } else {
          final type = {
            'vap': ShowGiftType.vap,
            'mp4': ShowGiftType.mp4,
            'svga': ShowGiftType.svga
          }[giftType];

          di<GiftBloc>().add(
            ShowGiftsEvent(
              isShowGift: true,
              pathGift: path,
              giftType: type ?? ShowGiftType.vap,
              isFamousGift: next['isFamousGift'],
            ),
          );
        }

        if (next['wappel']['wappelImage'] != '') {
          EntroSignal.showEntro.value = next['wappel'];
        }
      },
    );
  }

  // --- video ---------------------------------------------------------------

  @override
  void onVideoFileMissing() {
    if (GiftController().normalGiftsToShow.isNotEmpty) {
      Future.delayed(
        const Duration(seconds: 3),
        () {
          if (GiftController().normalGiftsToShow.isNotEmpty) {
            GiftController().normalGiftsToShow.removeAt(0);
          }
          if (GiftController().normalGiftsToShow.isNotEmpty &&
              GiftController().normalGiftsToShow[0]['wappel']['wappelImage'] !=
                  '') {
            EntroSignal.showEntro.value =
                GiftController().normalGiftsToShow[0]['wappel'];
          }
        },
      );

      Future.delayed(
        const Duration(seconds: 4),
        () {
          if (GiftController().normalGiftsToShow.isEmpty) {
            di<GiftBloc>().add(
              const ShowGiftsEvent(
                pathGift: '',
                isShowGift: false,
                giftType: ShowGiftType.mp4,
              ),
            );
            return;
          }
          _showNextAfterVideo(GiftController().normalGiftsToShow[0]);
        },
      );
    }
  }

  @override
  void onVideoLoadFailed() {
    if (GiftController().normalGiftsToShow.isNotEmpty) {
      GiftController().normalGiftsToShow.removeAt(0);
      if (GiftController().normalGiftsToShow.isEmpty) {
        di<GiftBloc>().add(
          const ShowGiftsEvent(
            pathGift: '',
            isShowGift: false,
            giftType: ShowGiftType.mp4,
          ),
        );
      } else {
        _showNextAfterVideo(GiftController().normalGiftsToShow[0]);
      }
    }
  }

  @override
  void onVideoEnded() {
    di<GiftBloc>().add(const SetVideoVisibilityEvent(isVisible: false));
    di<GiftBloc>().add(
      const ShowGiftsEvent(
        pathGift: '',
        isShowGift: false,
        giftType: ShowGiftType.mp4,
      ),
    );

    if (GiftController().normalGiftsToShow.isNotEmpty) {
      GiftController().normalGiftsToShow.removeAt(0);
      if (GiftController().normalGiftsToShow.isEmpty) {
        di<GiftBloc>().add(
          const ShowGiftsEvent(
            pathGift: '',
            isShowGift: false,
            giftType: ShowGiftType.mp4,
          ),
        );
      } else {
        _showNextAfterVideo(GiftController().normalGiftsToShow[0]);
      }
    }
    di<GiftBloc>().add(
      const ShowGiftsEvent(
        pathGift: "",
        isShowGift: false,
        giftType: ShowGiftType.mp4,
      ),
    );
  }

  /// Plays the next queued gift from values captured synchronously at the
  /// call site. The queue can be mutated by the cleanup timer or another
  /// cache widget while the delay is pending, so the delayed callback must
  /// never re-read `normalGiftsToShow[0]` (RangeError on empty queue).
  void _showNextAfterVideo(Map<String, dynamic> next) {
    final type = next['giftType'];
    final path = next['pathGift'];
    final isFamous = next['isFamousGift'];
    final wappel = next['wappel'];
    final delayMs =
        (type == 'alpha' || type == 'vap' || type == 'mp4') ? 100 : 650;

    Future.delayed(
      Duration(milliseconds: delayMs),
      () {
        if (type == 'alpha') {
          di<AlphaGiftManagerBloc>().add(
            ShowAlphaGift(imgFile: path, isFamousGift: isFamous),
          );
        } else {
          di<GiftBloc>().add(
            ShowGiftsEvent(
              isShowGift: true,
              pathGift: path,
              isFamousGift: isFamous,
              giftType: {
                    'vap': ShowGiftType.vap,
                    'mp4': ShowGiftType.mp4,
                  }[type] ??
                  ShowGiftType.svga,
            ),
          );
        }
        if (wappel['wappelImage'] != '') {
          EntroSignal.showEntro.value = wappel;
        }
      },
    );
  }
}
