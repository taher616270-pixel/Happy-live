import 'package:flutter/foundation.dart' show visibleForTesting;
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:general/src/features/live/presentation/taps/live_taps_controller.dart';
import 'package:general/src/features/live/presentation/widgets/live_follow_host_button.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;
import 'package:general/src/features/live/engine/admins/admin_live_bloc.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/features/live/engine/live_user_profile.dart';

/// The BROADCAST's own details sheet (تفاصيل البث) — opened by tapping the
/// broadcast image/name in the live header. This is the live show's identity
/// card (cover, name, intro, likes, viewers, host, admins), NOT the host's
/// profile, and it is the SAME sheet for the host and for viewers.
class LiveStreamDetailsSheet {
  static Future<void> show(BuildContext context) {
    final room = LiveRoomData.instance.roomOrNull;
    if (room == null) return Future.value();
    // Refresh the broadcast's admin list for the "مشرفين البث المباشر" block.
    di<AdminLiveBloc>().add(GetAdminsEvent(
      ownerId: room.ownerId.toString(),
      roomId: room.streamId.toString(),
    ));
    final controller = live.UTDRoomScope.maybeOf(context)?.controller ??
        LiveRoomData.instance.liveController;
    return showAppBottomSheet<void>(
      context,
      bare: true,
      child: _LiveStreamDetailsBody(room: room, controller: controller),
    );
  }
}

class _LiveStreamDetailsBody extends StatelessWidget {
  final StreamModel room;
  final live.UTDRoomController? controller;

  const _LiveStreamDetailsBody({required this.room, required this.controller});

  live.UTDParticipant? _host(List<live.UTDParticipant> participants) {
    final ownerId = room.ownerId?.toString();
    for (final p in participants) {
      if (p.id == ownerId) return p;
    }
    return null;
  }

  @override
  Widget build(BuildContext context) {
    // Translucent black, like the room's basic-tools sheet -- NOT the app body
    // theme. The gold body-theme fallback this used read as a bright slab over
    // the broadcast (owner, 2026-09-20); matching the tools sheet keeps the
    // pinned-palette rule intact instead of opting the surface into the theme.
    return Container(
      height: MediaQuery.sizeOf(context).height * 0.75,
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        color: AppRole.shadow(0.85),
        borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.sheet.r)),
      ),
      child: Stack(
        children: [
          StreamBuilder<List<live.UTDParticipant>>(
        stream: controller?.participantsStream,
        initialData: controller?.participants ?? const <live.UTDParticipant>[],
        builder: (context, snapshot) {
          final participants =
              snapshot.data ?? const <live.UTDParticipant>[];
          final host = _host(participants);
          final hostAvatar = host?.attributes['avatar'] ?? '';
          final hostName = host?.name ?? room.title ?? '';
          final cover = (room.cover ?? '').isNotEmpty
              ? EndPoints.getImage(room.cover!)
              : hostAvatar;
          final intro = (room.intro ?? '').trim();
          return SingleChildScrollView(
            padding: EdgeInsets.fromLTRB(AppSpace.xl.w, AppSpace.md.h, AppSpace.xl.w, AppSpace.xxxl.h),
            child: Column(
              children: [
                Container(
                  width: 40,
                  height: 4,
                  decoration: BoxDecoration(
                    color: AppRole.onDark.withValues(alpha: 0.4),
                    borderRadius: BorderRadius.circular(AppRadius.full),
                  ),
                ),
                AppSpace.lg.hBox,
                // The broadcast's own cover, name and intro.
                ClipRRect(
                  borderRadius: BorderRadius.circular(AppRadius.lg.r),
                  child: ImageViewWidget(
                    url: cover,
                    width: 96.r,
                    height: 96.r,
                    boxFit: BoxFit.cover,
                    displayName: room.title ?? hostName,
                  ),
                ),
                AppSpace.md.hBox,
                Text(
                  room.title ?? '',
                  textAlign: TextAlign.center,
                  style:
                      context.bodyLarge.w700.colorExt(AppRole.onDark),
                ),
                if (intro.isNotEmpty) ...[
                  AppSpace.sm.hBox,
                  Text(
                    intro,
                    textAlign: TextAlign.center,
                    maxLines: 4,
                    overflow: TextOverflow.ellipsis,
                    style:
                        context.bodySmall.colorExt(AppRole.onDark.withValues(alpha: 0.65)),
                  ),
                ],
                AppSpace.xl.hBox,
                // Live stats: likes (الإعجابات) + current viewers.
                Row(
                  children: [
                    Expanded(
                      child: ValueListenableBuilder<int>(
                        valueListenable:
                            LiveTapsController.instance.displayTotal,
                        builder: (context, total, _) => _StatCard(
                          emoji: '❤️',
                          value:
                              liveStatCountText(total),
                          label: LiveStrings.likes.tr(),
                        ),
                      ),
                    ),
                    AppSpace.md.wBox,
                    Expanded(
                      // CUMULATIVE unique viewers of THIS broadcast (counted
                      // server-side per session, reset on end-live) — the
                      // CURRENT participants count lives in the header strip.
                      child: _StatCard(
                        emoji: '👀',
                        value: liveStatCountText(room.viewersTotal ?? 0),
                        label: LiveStrings.viewersLabel.tr(),
                      ),
                    ),
                  ],
                ),
                AppSpace.xl.hBox,
                // Host block — tapping it opens the host's in-room profile
                // (the header itself no longer does; it opens THIS sheet).
                _SectionTitle(LiveStrings.streamOwner.tr()),
                AppSpace.sm.hBox,
                InkWell(
                  onTap: () {
                    final ownerId = room.ownerId;
                    if (ownerId == null) return;
                    showAppBottomSheet(context, bare: true, child: LiveUserProfilePort.current.profile(
                        userId: ownerId.toString(),
                        roomData: room,
                      ),
                    );
                  },
                  borderRadius: BorderRadius.circular(AppRadius.md.r),
                  child: Container(
                    padding: EdgeInsets.all(AppSpace.md.r),
                    decoration: BoxDecoration(
                      color: AppRole.onDark.withValues(alpha: 0.08),
                      borderRadius: BorderRadius.circular(AppRadius.md.r),
                    ),
                    child: Row(
                      children: [
                        UserImage(
                          image: hostAvatar,
                          imageSize: 44.h,
                          displayName: hostName,
                        ),
                        AppSpace.md.wBox,
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                hostName,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: context.bodyMedium.w600
                                    .colorExt(AppRole.onDark),
                              ),
                            ],
                          ),
                        ),
                        // Same follow pill as the header — visible only while
                        // the local user doesn't follow the host.
                        const LiveFollowHostButton(),
                        Icon(Icons.chevron_right,
                            color: AppRole.onDark.withValues(alpha: 0.65), size: 22.sp),
                      ],
                    ),
                  ),
                ),
                AppSpace.xl.hBox,
                // Broadcast admins (read-only here; managed from the host's
                // "المشرفين" page in the more-sheet).
                _SectionTitle(LiveStrings.liveManager.tr()),
                AppSpace.sm.hBox,
                BlocBuilder<AdminLiveBloc, AdminLiveStates>(
                  bloc: di<AdminLiveBloc>(),
                  buildWhen: (prev, curr) =>
                      prev.adminsReqState != curr.adminsReqState ||
                      prev.admins != curr.admins,
                  builder: (context, state) {
                    if (state.adminsReqState == RequestState.loading) {
                      return Padding(
                        padding: EdgeInsets.symmetric(vertical: AppSpace.md.h),
                        child: AppLoading(color: AppRole.accent, size: 22),
                      );
                    }
                    if (state.admins.isEmpty) {
                      return Padding(
                        padding: EdgeInsets.symmetric(vertical: AppSpace.sm.h),
                        child: Text(
                          LiveStrings.noAdminsLive.tr(),
                          style: context.bodySmall
                              .colorExt(AppRole.onDark.withValues(alpha: 0.65)),
                        ),
                      );
                    }
                    return SizedBox(
                      height: 86.h,
                      child: ListView.separated(
                        scrollDirection: Axis.horizontal,
                        itemCount: state.admins.length,
                        separatorBuilder: (_, __) => AppSpace.lg.wBox,
                        itemBuilder: (context, index) {
                          final admin = state.admins[index];
                          return InkWell(
                            onTap: () => showAppBottomSheet(context, bare: true, child: LiveUserProfilePort.current.profile(
                                userId: admin.id.toString(),
                                roomData: room,
                              ),
                            ),
                            child: Column(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                UserImage(
                                  image: admin.profile?.image ?? '',
                                  imageSize: 48.h,
                                  displayName: admin.name ?? '',
                                ),
                                AppSpace.sm.hBox,
                                SizedBox(
                                  width: 64.w,
                                  child: Text(
                                    admin.name ?? '',
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    textAlign: TextAlign.center,
                                    style: AppText.caption(context, color: AppRole.onDark.withValues(alpha: 0.65)),
                                  ),
                                ),
                              ],
                            ),
                          );
                        },
                      ),
                    );
                  },
                ),
              ],
            ),
          );
        },
          ),
        ],
      ),
    );
  }
}

class _SectionTitle extends StatelessWidget {
  final String title;
  const _SectionTitle(this.title);

  @override
  Widget build(BuildContext context) {
    return Align(
      alignment: AlignmentDirectional.centerStart,
      child: Text(
        title,
        style: context.bodyMedium.w600.colorExt(AppRole.onDark),
      ),
    );
  }
}

class _StatCard extends StatelessWidget {
  final String emoji;
  final String value;
  final String label;

  const _StatCard({
    required this.emoji,
    required this.value,
    required this.label,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(vertical: AppSpace.md.h),
      decoration: BoxDecoration(
        color: AppRole.onDark.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(AppRadius.md.r),
      ),
      child: Column(
        children: [
          Text('$emoji $value',
              style: context.bodyLarge.w700.colorExt(AppRole.onDark)),
          AppSpace.xs.hBox,
          Text(label,
              style: context.bodySmall.colorExt(AppRole.onDark.withValues(alpha: 0.65))),
        ],
      ),
    );
  }
}

/// A likes / viewers count in the details sheet: full below 100,000, short from it.
@visibleForTesting
String liveStatCountText(Object? value) => AppNum.adaptive(value);
