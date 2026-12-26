import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_colors.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/invite_to_mic/invite_to_mic_screen.dart';
import 'package:general/src/features/room/presentation/engine_state/room_mic_denied_notice.dart';
import 'package:general/src/features/room/presentation/engine_state/room_seat_grid_setup.dart';
import 'package:general/src/features/room/presentation/seat_take_flow.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/engine/room_admin_permissions.dart';
import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'package:general/src/core/utils/permission_request.dart';


/// Shows seat options bottom sheet based on seat state and user role.
///
/// All seat availability logic is driven by [UTDSeatController] in the
/// `utd_audio_room_kit` package — the single source of truth synced via
/// `_seat_update` data messages and room metadata `_seats`.
void showSeatOptionsSheet(
  BuildContext context,
  int index,
  UTDParticipant? user,
) {
  final controller = RoomData.instance.utdController;
  final seatController = controller?.seatController;
  final isHost = MyDataModel.getInstance().id == RoomData.instance.room.ownerId;
  bool isAdmin = RoomData.instance.adminsInRoom.containsValue(
    MyDataModel.getInstance().id.toString(),
  );
  // Gate seat lock/unlock on the ACTUAL engine role too: the live `_role_change`
  // updates adminsInRoom immediately, but the engine still enforces the
  // token-baked permissions from join time, so a freshly-promoted admin's
  // lock/unlock would 403. Only require the engine role when it is known.
  if (isAdmin && !isHost && !AgoraConfig.isConfigured) {
    final myRole = controller?.localRole;
    if (myRole != null && myRole != 'admin' && myRole != 'host') {
      isAdmin = false;
    }
  }
  final myUserId = MyDataModel.getInstance().id.toString();
  final isSeatEmpty = user == null || user.id.isEmpty;

  // Read seat state from the active layer (source of truth from backend)
  final isLocked = AgoraConfig.isConfigured
      ? AgoraRoomController.instance.isSeatLocked(index)
      : seatController?.isSeatLocked(index) ?? false;

  // Check if current user is on any seat
  final mySeatIndex = AgoraConfig.isConfigured
      ? AgoraRoomController.instance.seatIndexOf(myUserId)
      : seatController?.getSeatIndexByUserId(myUserId) ?? -1;
  final isOnSeat = mySeatIndex >= 0;

  // Check if clicked seat is the user's own seat
  final isMyOwnSeat = !isSeatEmpty && user.id == myUserId;

  // Someone else's seat: the sheet would only offer "view details", so skip
  // the intermediate sheet and open the room profile directly. Moderation
  // actions (mute/kick/roles) already live inside UserRoomProfile.
  if (!isSeatEmpty && !isMyOwnSeat) {
    final navCtx = navKey.currentContext;
    if (navCtx == null) return;
    showAppBottomSheet(navCtx, bare: true, child: UserRoomProfile(
        userId: user.id,
        roomData: RoomData.instance.room,
      ),
    );
    return;
  }

  showAppBottomSheet(context, bare: true, child: Builder(builder: (ctx) {
      return Container(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.sm.h),
        decoration: RoomColors.roomSheetDecoration(radius: 20.r),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            // Handle bar
            Container(
              width: 40.w,
              height: 4.h,
              decoration: BoxDecoration(
                color: PinnedColors.sheetTextSecondary,
                borderRadius: BorderRadius.circular(AppRadius.sm.r),
              ),
            ),
            AppSpace.md.hBox,
            // whoever sits here: the face, the name and the ID (the shown one)
            if (isMyOwnSeat) const SeatSheetHeader(),
            AppSpace.md.hBox,

            // ── Case 1: Empty seat + host/admin ──
            if (isSeatEmpty && (isHost || isAdmin)) ...[
              // Lock / Unlock — the owner and any admin (the kit's act, protected by the engine by role).
              _buildSheetOption(
                title: isLocked
                    ? RoomStrings.unLockSeat.tr()
                    : RoomStrings.lockSeat.tr(),
                onTap: () async {
                  Navigator.pop(ctx);
                  if (AgoraConfig.isConfigured) {
                    final ok = isLocked
                        ? await AgoraRoomController.instance.unlockSeat(index)
                        : await AgoraRoomController.instance.lockSeat(index);
                    if (!ok && context.mounted) {
                      AppToast.error(
                          context, StringManager.someThingWentWrong.tr());
                    }
                    return;
                  }
                  final controller = RoomData.instance.utdController;
                  if (controller == null) return;
                  // These return false (never throw) when the backend rejects
                  // the lock/unlock — surface that instead of failing silently.
                  final ok = isLocked
                      ? await controller.seatController
                          .unlockSeat(index, identity: myUserId)
                      : await controller.seatController
                          .lockSeat(index, identity: myUserId);
                  if (!ok && context.mounted) {
                    AppToast.error(context, StringManager.someThingWentWrong.tr());
                  }
                },
              ),

              // Invite user (allowed even if seat is locked — host privilege)
              if (isHost ||
                  RoomAdminPermissions.iCan(RoomAdminPermissions.inviteToMic))
              _buildSheetOption(
                title: RoomStrings.invitationToMic.tr(),
                onTap: () {
                  Navigator.pop(ctx);
                  showAppBottomSheet(context, bare: true, child: SelectUserToMicDialog(
                      roomOwnerId: RoomData.instance.room.ownerId ?? 0,
                      seatIndex: index.toString(),
                    ),
                  );
                },
              ),

              // Take / Switch seat
              _buildSheetOption(
                title: isOnSeat
                    ? RoomStrings.switchSeat.tr()
                    : RoomStrings.takeOnSeat.tr(),
                onTap: () async {
                  Navigator.pop(ctx);
                  await _takeSeat(index, myUserId, context);
                },
              ),
            ]

            // ── Case 2: Empty seat + regular user (any unlocked seat) ──
            // Show "take seat" for any empty, unlocked seat regardless of the
            // locally-synced seat list (it may be empty before backend seat
            // state loads). _takeSeat hits the backend, which enforces the real
            // rules and surfaces the specific reason (e.g. request-mode 403).
            else if (isSeatEmpty && !isHost && !isLocked) ...[
              if (isOnSeat)
                _buildSheetOption(
                  title: RoomStrings.switchSeat.tr(),
                  onTap: () async {
                    Navigator.pop(ctx);
                    await _takeSeat(index, myUserId, context);
                  },
                )
              else
                _buildSheetOption(
                  title: RoomStrings.takeOnSeat.tr(),
                  onTap: () async {
                    Navigator.pop(ctx);
                    await _takeSeat(index, myUserId, context);
                  },
                ),
            ]

            // ── Case 3: Own seat (host or guest) ──
            else if (isMyOwnSeat) ...[
              _buildSheetOption(
                title: RoomStrings.leaveSeat.tr(),
                onTap: () async {
                  Navigator.pop(ctx);
                  if (AgoraConfig.isConfigured) {
                    final ok =
                        await AgoraRoomController.instance.leaveSeat();
                    if (!ok && context.mounted) {
                      AppToast.error(
                          context, StringManager.someThingWentWrong.tr());
                    }
                    return;
                  }
                  final controller = RoomData.instance.utdController;
                  if (controller == null) return;
                  // leaveSeat returns false on rejection (the published kit no
                  // longer throws). Surface a generic failure toast.
                  final ok =
                      await controller.seatController.leaveSeat(myUserId);
                  if (!ok && context.mounted) {
                    AppToast.error(context, StringManager.someThingWentWrong.tr());
                  }
                },
              ),
              _buildSheetOption(
                title: RoomStrings.showDetails.tr(),
                onTap: () {
                  Navigator.pop(ctx);
                  final navCtx = navKey.currentContext;
                  if (navCtx == null) return;
                  showAppBottomSheet(navCtx, bare: true, child: UserRoomProfile(
                      userId: user.id,
                      roomData: RoomData.instance.room,
                    ),
                  );
                },
              ),
            ],
            // (Occupied-by-someone-else opens UserRoomProfile directly above —
            // no sheet.)

            // Cancel
            _buildSheetOption(
              title: StringManager.cancel.tr(),
              onTap: () => Navigator.pop(ctx),
              showDivider: false,
            ),
            AppSpace.md.hBox,
          ],
        ),
      );
    }));
}

Future<void> _takeSeat(int index, String userId, BuildContext context) async {
  if (AgoraConfig.isConfigured) {
    // Microphone permission inside the tap (iOS Safari gesture rule), then
    // the same order as the kit: seat on the server, publisher token, mic.
    final status = await PermissionRequest.ask(Permission.microphone);
    if (!status.isGranted) {
      if (context.mounted) {
        AppToast.error(context, StringManager.someThingWentWrong.tr());
      }
      return;
    }
    final ok = await AgoraRoomController.instance.takeSeat(index);
    if (!ok && context.mounted) {
      AppToast.error(context, RoomStrings.couldNotTakeSeat.tr());
    }
    return;
  }
  final controller = RoomData.instance.utdController;
  if (controller == null) return;

  final outcome = await runSeatTake(
    _ControllerSeatPort(controller, context),
    index: index,
    userId: userId,
  );

  switch (outcome) {
    case SeatTakeOutcome.seated:
      break;
    case SeatTakeOutcome.ignored:
    case SeatTakeOutcome.abandoned:
    // The kit already told the user the seat needs the microphone (onError): nothing more here.
    case SeatTakeOutcome.micDenied:
      return;
    case SeatTakeOutcome.requestSent:
      if (context.mounted) {
        AppToast.success(context, RoomStrings.micRequestSent.tr());
      }
      return;
    case SeatTakeOutcome.notConnected:
      if (context.mounted) {
        AppToast.error(context, StringManager.unableToConnect.tr());
      }
      return;
    case SeatTakeOutcome.requestFailed:
    case SeatTakeOutcome.refused:
      // takeSeat/moveSeat return false when the engine rejects the request (the
      // published kit no longer throws). In a request-mode room a direct take
      // is not allowed, so a refused take went through the speaker-request flow
      // above. Do NOT enable the mic for a seat we never got.
      if (context.mounted) {
        AppToast.error(context, RoomStrings.couldNotTakeSeat.tr());
      }
      return;
  }

  // The seat is now occupied via the backend. Publishing audio additionally
  // requires the realtime stream — when it failed to connect, the user is still
  // PRESENT on the seat but cannot publish. Skip the mic publish so we don't
  // try to push a track through a dead engine; the controls bar already hides
  // the mic toggle in that state.
  if (!controller.isConnected) return;

  Future.delayed(const Duration(milliseconds: 500), () async {
    // Enabling the mic publishes a track through the realtime engine, which can
    // throw (TrackPublishException / NegotiationError / TimeoutException) when
    // the media server is unreachable. This runs detached in a delayed callback,
    // so an unhandled throw would escape to the zone guard and be logged as a
    // crash — guard it and record non-fatal instead.
    try {
      await controller.mediaController
          .setMicrophoneEnabled(RoomData.instance.cachedMicState);
    } catch (e, s) {
      Methods.recordNonFatal(e, s,
          reason: 'seat_options_sheet.setMicrophoneEnabled');
    }
  });
}

Widget _buildSheetOption({
  required String title,
  required VoidCallback onTap,
  bool showDivider = true,
}) {
  return Column(
    mainAxisSize: MainAxisSize.min,
    children: [
      InkWell(
        onTap: onTap,
        child: Container(
          width: double.infinity,
          padding: EdgeInsets.symmetric(vertical: AppSpace.sm.h),
          child: Center(
            child: Builder(
              builder: (context) => Text(
                title,
                style: TextStyle(
                  fontSize: AppText.title(context).fontSize!,
                  fontWeight: FontWeight.w500,
                  color: RoomColors.roomSheetText,
                ),
              ),
            ),
          ),
        ),
      ),
      if (showDivider)
        AppDivider(thickness: 0.5, color: RoomColors.roomSheetDivider),
    ],
  );
}

/// The live room session as the seat tap sees it.
class _ControllerSeatPort implements SeatTakePort {
  _ControllerSeatPort(this._c, this._context);

  final UTDRoomController _c;
  final BuildContext _context;

  @override
  Object get session => _c;
  @override
  bool get isConnected => _c.isConnected;
  @override
  ValueListenable<UTDConnectionState> get connectionState => _c.connectionState;
  @override
  Future<bool> rejoin() => _c.rejoin();
  @override
  int seatIndexOf(String userId) =>
      _c.seatController.getSeatIndexByUserId(userId);
  @override
  Future<bool> moveSeat(String userId, int index) =>
      _c.seatController.moveSeat(userId, index);
  @override
  Future<bool> takeSeat(int index, String userId) {
    // A room the engine reopened has no seat grid: a host or admin sets it up and takes again (RoomSeatGridSetup).
    Future<bool> attempt() => _c.seatController.takeSeat(index, userId);
    return RoomSeatGridSetup.takeThroughCurrent(attempt);
  }
  @override
  bool get isRequestMode => _c.seatController.seatMode.value == 'request';
  @override
  Future<bool> requestToSpeak() async => (await _c.requestToSpeak()) != null;
  @override
  bool get micDenied => _c.seatController.lastSeatError.value?.code == RoomMicDeniedNotice.code;
  @override
  bool get isAbandoned =>
      !_context.mounted || !identical(RoomData.instance.utdController, _c);
  @override
  void showConnecting() => AppToast.success(_context, RoomStrings.connectingToRoom.tr());
}

/// The head of the seat menu of an occupied seat: the occupant's picture, name and ID. The seat menu opens for the sitter's own seat (somebody
/// else's seat opens the room profile, which has its own identity block).
class SeatSheetHeader extends StatelessWidget {
  const SeatSheetHeader({super.key, this.name, this.image, this.publicId});

  /// Null: the signed-in user's own.
  final String? name;
  final String? image;
  final String? publicId;

  @override
  Widget build(BuildContext context) {
    final me = MyDataModel.getInstance();
    final shownName = name ?? me.name ?? '';
    final shownId = publicId ?? me.uidText;
    return Row(
      key: const ValueKey('seat_sheet_header'),
      children: [
        UserImage(shape: AvatarShape.person, image: image ?? me.profile?.image ?? '', imageSize: AppSize.avatarSm.w, displayName: shownName),
        AppSpace.md.wBox,
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              TextWidget(shownName, isTranslate: false, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.w700),
              TextWidget('ID: $shownId', isTranslate: false, maxLines: 1, style: context.bodySmall),
            ],
          ),
        ),
      ],
    );
  }
}
