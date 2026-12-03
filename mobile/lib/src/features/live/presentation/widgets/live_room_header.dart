import 'package:flutter/foundation.dart' show visibleForTesting;
import 'package:general/src/features/live/live_assets.dart';
import 'package:general/src/features/live/engine/live_engine_session.dart';
import 'package:text_scroll/text_scroll.dart';
import 'package:general/src/features/live/engine/live_scene.dart';
import 'package:general/src/core/index.dart';
import 'package:intl/intl.dart' as intl;
import 'package:general/src/features/live/presentation/taps/live_taps_controller.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;

import 'package:general/src/features/live/engine/live_exit_ui.dart';
import 'package:general/src/features/live/engine/live_panels.dart';
import 'package:general/src/features/live/presentation/widgets/live_end_confirm_dialog.dart';
import 'package:general/src/features/live/presentation/widgets/live_follow_host_button.dart';
import 'package:general/src/features/live/presentation/widgets/live_stream_details_sheet.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/features/live/engine/live_user_profile.dart';
import 'package:general/src/features/live/presentation/widgets/live_intro_overlay.dart';

/// The live room's header (its own widget — does not reuse the audio
/// `RoomHeader`). Visually mirrors the audio header: an owner card + exit
/// on the top row, and the rank chip + live visitor count on the second row.
///
/// Reads the live controller from [live.UTDRoomScope] (it is rendered inside the
/// kit's scope) and the room metadata from [LiveEngineSession.instance.room]. It opens
/// the shared feature *screens* (room settings, rank page, visitors list)
/// — only the chrome is duplicated, not those features.
class LiveRoomHeader extends StatelessWidget {
  const LiveRoomHeader({super.key});

  @override
  Widget build(BuildContext context) {
    final room = LiveEngineSession.instance.room;
    return Padding(
      // Small top padding: the live kit already wraps the header in a SafeArea.
      padding: context.paddingOnly(start: AppSpace.sm, end: AppSpace.sm, bottom: AppSpace.sm, top: AppSpace.sm),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              InkWell(
                // The card IS the broadcast: open the stream's own details
                // sheet (cover/name/intro/likes/admins) — same for host and
                // viewers. The host's profile is reachable from inside it.
                onTap: () => LiveStreamDetailsSheet.show(context),
                child: const _LiveOwnerCard(),
              ),
              AppSpace.sm.wBox,
              // Viewers strip + count moved INTO the top row next to the
              // exit icon (owner 2026-06-12 — saves a whole header row).
              const Expanded(child: _LiveVisitors()),
              AppSpace.sm.wBox,
              // Share moved out of the header (owner 2026-06-12): viewers get
              // it on the bottom controls bar, the host inside the (...) sheet.
              InkWell(
                // The host ends the stream (explicit confirmation);
                // viewers get the "more live streams" exit side panel.
                onTap: () =>
                    MyDataModel.getInstance().id == room.ownerId
                        ? showEndLiveConfirmDialog(context)
                        : LiveExitUi.show(context),
                child: Image.asset(
                  LiveAssets.exitRoomIcon,
                  width: 26.w,
                  height: 26.w,
                  color: AppRole.onDark,
                ),
              ),
            ],
          ),
          AppSpace.sm.hBox,
          // Slim second row: just the rank chip. The broadcast's intro floats over it ([LiveIntroOverlay], in the foreground
          // layer): it takes no height here, so the chip never moves.
          Row(
            key: liveRankChipKey,
            children: [
              _LiveRankChip(room: room),
            ],
          ),
        ],
      ),
    );
  }
}

/// Host card (host avatar + scrolling host name + copyable id). The host's
/// live avatar/name come from the connected participants (what viewers see in
/// the room), falling back to the room record before the host connects.
class _LiveOwnerCard extends StatelessWidget {
  const _LiveOwnerCard();

  @override
  Widget build(BuildContext context) {
    final room = LiveEngineSession.instance.room;
    final controller = live.UTDRoomScope.of(context).controller;
    return StreamBuilder<List<live.UTDParticipant>>(
      stream: controller.participantsStream,
      initialData: controller.participants,
      builder: (context, snapshot) {
        live.UTDParticipant? host;
        for (final p in LiveRoomData.participantsOf(controller)) {
          if (p.id == room.ownerId?.toString()) {
            host = p;
            break;
          }
        }
        final hostAvatar = host?.attributes['avatar'] ?? '';
        // The card carries the BROADCAST's name (owner 2026-06-12) — the
        // host's own name lives in the details sheet / profile.
        final broadcastName =
            ((room.title ?? '').trim().isNotEmpty)
                ? room.title!
                : (host?.name ?? '');
        // Lucky-gift fly target: the host's header avatar — exact per-userId
        // hit when the host is the recipient, and the live-room fallback when
        // nothing else resolves (read through LiveSeatMap, see LuckyGiftController.resolveSeat).
        final ownerId = room.ownerId?.toString();
        final hostKey = ownerId == null
            ? null
            : LiveEngineSession.instance.seatAvatarKeys
                .putIfAbsent(ownerId, () => GlobalKey());
        LiveRoomData.instance.hostAvatarKey = hostKey;
        return Container(
      height: 50.h,
      clipBehavior: Clip.hardEdge,
      decoration: BoxDecoration(
        color: AppRole.shadow(0.25),
        borderRadius: BorderRadius.circular(AppRadius.md.r),
      ),
      // Compact, content-hugging card (owner 2026-06-12): avatar + name slot
      // + follow pill with ZERO dead space. The old fixed 150.w block + a
      // physical `right: 15.w` padding left a big gap between short names and
      // the pill. The name slot is now a CAP (max 90.w): long names marquee
      // inside it (the card never stretches past its known max width), short
      // names shrink the slot so the pill hugs the name.
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Padding(
            padding: const EdgeInsets.all(AppSpace.xs),
            child: Container(
              key: hostKey,
              decoration: BoxDecoration(
                border: Border.all(color: AppRole.onDark, width: 0.4),
                // SQUARE broadcast cover (rounded corners), not a circle.
                borderRadius: BorderRadius.circular(AppRadius.sm),
              ),
              child: ImageViewWidget(
                // The BROADCAST's own image (the live now has its own
                // cover, set from the pre-live composer); the host's
                // avatar is only the fallback for broadcasts that
                // never set one.
                url: EndPoints.getImage(
                  (room.cover ?? '').isNotEmpty
                      ? room.cover!
                      : hostAvatar,
                ),
                height: 40.h,
                width: 40.w,
                radius: 8.r,
                displayName: broadcastName,
              ),
            ),
          ),
          Padding(
            padding:
                EdgeInsetsDirectional.only(start: AppSpace.xs.w, end: AppSpace.sm.w),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisAlignment: MainAxisAlignment.center,
              mainAxisSize: MainAxisSize.min,
              children: [
                ConstrainedBox(
                  constraints: BoxConstraints(maxWidth: 90.w),
                  child: TextScroll(
                    broadcastName,
                    velocity:
                        const Velocity(pixelsPerSecond: Offset(AppMarquee.speed, 0)),
                    delayBefore: AppMarquee.hold,
                    pauseBetween: AppMarquee.hold,
                    style: AppText.caption(context, color: AppRole.onDark),
                    // Arabic names must marquee in their own direction —
                    // the old hard-coded LTR scrolled them backwards.
                    textDirection:
                        intl.Bidi.detectRtlDirectionality(broadcastName)
                            ? TextDirection.rtl
                            : TextDirection.ltr,
                  ),
                ),
                // Tap-hearts total replaces the owner ID (owner spec
                // 2026-06-11): the live counter everyone watches rise.
                ValueListenableBuilder<int>(
                  valueListenable:
                      LiveTapsController.instance.displayTotal,
                  builder: (context, total, _) => Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text('❤️', style: AppText.micro(context)),
                      AppSpace.xs.wBox,
                      Text(
                        liveHeartsHeaderText(total),
                        style: AppText.caption(context, color: AppRole.onDark).copyWith(height: 1.0),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          // "متابعة" pill at the card's end edge: zero-width for followers /
          // the host, animates away on follow. Its own dense end-padding is
          // the card's end inset.
          const LiveFollowHostButton(dense: true),
        ],
      ),
        );
      },
    );
  }
}

/// The trophy figure under the broadcast name, rendered identically on every
/// device.
///
/// The chip used to hand the server's raw string straight to the Text and fall
/// back to the literal `'0.0'` when nothing was known — so the same broadcast
/// in the same second read `0` on the host's phone and `0.0` on a viewer's,
/// and the two looked like two different numbers. Everything now goes through
/// ONE numeric formatter, the same one the hearts total uses: unknown is `0`,
/// not a differently-spelled zero.
/// [roomGiftPrice] is `dynamic` on the enter-room model (the payload has sent
/// both a string and a number), so both inputs are taken as [Object].
String liveTrophyText(Object? price, Object? roomGiftPrice) {
  num? parse(Object? value) {
    if (value is num) return value;
    final v = (value?.toString() ?? '').trim();
    if (v.isEmpty || v.toLowerCase() == 'null') return null;
    return num.tryParse(v);
  }

  final value = parse(price) ?? parse(roomGiftPrice) ?? 0;
  return AppNum.adaptive(value, tight: true, floor: true);
}

LiveSceneContext _scene(StreamModel room) => LiveSceneContext(
      streamId: '${room.streamId}',
      ownerId: '${room.ownerId}',
      isHost: false,
      isLive: true,
    );

/// Rank / gift-price chip. Tapping opens the shared [RankRoomPage].
class _LiveRankChip extends StatelessWidget {
  final StreamModel room;
  const _LiveRankChip({required this.room});

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () {
        showAppBottomSheet(context, bare: true, height: MediaQuery.sizeOf(context).height / 1.25,
          child: LivePanels.rank(
            context,
            LiveSceneContext(
              streamId: '${room.streamId}',
              ownerId: '${room.ownerId}',
              isHost: false,
              isLive: true,
              extras: {livePanelStreamExtra: room},
            ),
          ),
        );
      },
      child: AppChip.child(
              tone: AppChipTone.onCover,
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Image.asset(
                    LiveAssets.reward,
                    height: 15.h,
                    width: 15.w,
                    fit: BoxFit.contain,
                  ),
                  AppSpace.xs.wBox,
                  DefaultTextStyle(
                    style: AppText.caption(context, color: AppRole.onDark),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        for (final item in liveHeaderItems.visible())
                          item.builder(context, _scene(room)),
                      ],
                    ),
                  ),
                ],
              ),
            ),
    );
  }
}

/// Live visitors strip: a single horizontally-scrollable row of viewer avatars
/// that grows from the count chip toward the rank chip and stops there (the
/// oldest scroll out of view), plus a people-icon + live count chip.
///
/// Taps: an avatar opens that viewer's in-room profile; the count chip opens
/// the shared visitors list.
class _LiveVisitors extends StatelessWidget {
  const _LiveVisitors();

  @override
  Widget build(BuildContext context) {
    final controller = live.UTDRoomScope.of(context).controller;
    final room = LiveEngineSession.instance.room;
    return StreamBuilder<List<live.UTDParticipant>>(
      stream: controller.participantsStream,
      initialData: controller.participants,
      builder: (context, snapshot) {
        // NOT `snapshot.data`: the kit's own participant list is per-device and
        // incomplete on anyone who joined an already-populated room, so the
        // same broadcast showed 3 viewers to the host and 1 to a viewer in the
        // same second. [LiveRoomData.participantsOf] is the one list. The
        // stream stays the rebuild trigger.
        final visitors = LiveRoomData.participantsOf(controller);
        final count = visitors.length;
        // Newest joiner sits next to the count chip; older ones extend toward
        // the rank chip and scroll out when the strip fills up.
        final ordered = visitors.reversed.toList();

        // Lucky-gift fly targets: every current viewer gets a per-userId
        // render-box key (exact hit while their avatar is laid out). The host
        // keeps the owner-card key — a GlobalKey may only be attached to one
        // widget, so the host's strip avatar stays on a ValueKey. Keys of
        // viewers who left are dropped so the map doesn't grow with churn.
        final hostId = room.ownerId?.toString();
        final currentIds = <String>{for (final p in visitors) p.id};
        LiveEngineSession.instance.seatAvatarKeys.removeWhere(
            (uid, _) => uid != hostId && !currentIds.contains(uid));
        // Bar-area fallback target for recipients without a visible avatar.
        final barKey = LiveRoomData.instance.visitorsBarKey ??= GlobalKey();

        return Row(
          children: [
            Expanded(
              child: SizedBox(
                key: barKey,
                height: 30.h,
                child: ListView.builder(
                  // reverse anchors item 0 (the newest viewer) at the chip
                  // edge; the list grows toward the rank chip.
                  reverse: true,
                  scrollDirection: Axis.horizontal,
                  itemCount: ordered.length,
                  itemBuilder: (context, i) {
                    final visitor = ordered[i];
                    return Padding(
                      padding: context.paddingSymmetric(horizontal: AppSpace.xs),
                      child: InkWell(
                        onTap: () => showAppBottomSheet(context, bare: true, child: LiveUserProfilePort.current.profile(
                            userId: visitor.id,
                            roomData: room,
                          ),
                        ),
                        child: UserImage(
                          key: visitor.id == hostId
                              ? ValueKey('live_visitor_${visitor.id}')
                              : LiveEngineSession.instance.seatAvatarKeys
                                  .putIfAbsent(visitor.id, () => GlobalKey()),
                          image: visitor.attributes['avatar'] ?? '',
                          displayName: visitor.attributes['name'] ?? '',
                          imageSize: 30.0.h,
                        ),
                      ),
                    );
                  },
                ),
              ),
            ),
            AppSpace.xs.wBox,
            InkWell(
              onTap: () {
                showAppBottomSheet(context, bare: true, child: LivePanels.visitors(
                    context,
                    LiveSceneContext(
                      streamId: '${room.streamId}',
                      ownerId: '${room.ownerId}',
                      isHost: false,
                      isLive: true,
                      extras: {
                        livePanelStreamExtra: room,
                        livePanelVisitorIdsExtra: [
                          for (final p in visitors) p.id
                        ],
                      },
                    ),
                  ),
                );
              },
              child: Container(
                padding:
                    context.paddingSymmetric(vertical: AppSpace.xs, horizontal: AppSpace.sm),
                decoration: BoxDecoration(
                  color: AppRole.shadow(0.25),
                  borderRadius: BorderRadius.circular(AppRadius.sheet.r),
                ),
                child: Row(
                  children: [
                    Icon(Icons.people_alt_rounded,
                        size: 16.sp, color: AppRole.onDark),
                    AppSpace.xs.wBox,
                    Text(
                      count.toString(),
                      style: context.bodyMedium.colorExt(AppRole.onDark),
                    ),
                  ],
                ),
              ),
            ),
          ],
        );
      },
    );
  }
}

/// The hearts total in the header strip: full below 10,000, short from it.
@visibleForTesting
String liveHeartsHeaderText(Object? total) => AppNum.adaptive(total, tight: true);
