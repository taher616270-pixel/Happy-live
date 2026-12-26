import 'package:flutter/material.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/room_controller.dart' show RoomData, showSpeakerInvitationDialog;
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'package:general/src/features/room/presentation/component/buttom_bar/buttom_bar_widget.dart';
import 'package:general/src/features/room/presentation/component/messages/tabbed_messages_view.dart';
import 'package:general/src/features/room/presentation/component/seat_config/empty_seat_widget.dart';
import 'package:general/src/features/room/presentation/component/seat_config/locked_seat_widget.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_avatar_widget.dart';
import 'package:general/src/features/room/presentation/component/widgets/seat_options_sheet.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/room_stage_looks.dart';
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart';

/// The room body on the Agora voice layer: the room's own widgets in the
/// kit's own arrangement — background, header, the mode's seat layout with
/// the room's empty/locked/avatar seats, messages, bottom bar, foreground.
/// Only the engine under the seats changes; the design is the room's.
class AgoraRoomBody extends StatefulWidget {
  final String roomId;
  final String ownerId;
  final UTDRoomMode? mode;
  final List<UTDRoomMode> modes;
  final Widget header;
  final VoidCallback? giftButtonCallBack;
  final String? specialIdImage;
  final dynamic imageColorEntity;

  const AgoraRoomBody({
    super.key,
    required this.roomId,
    required this.ownerId,
    required this.mode,
    this.modes = const [],
    required this.header,
    this.giftButtonCallBack,
    this.specialIdImage,
    this.imageColorEntity,
  });

  @override
  State<AgoraRoomBody> createState() => _AgoraRoomBodyState();
}

class _AgoraRoomBodyState extends State<AgoraRoomBody> {
  final AgoraRoomController _agora = AgoraRoomController.instance;

  @override
  void initState() {
    super.initState();
    _agora.lastModeration.addListener(_onModeration);
    _agora.modeId.addListener(_onMode);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      _agora.join(
        roomId: widget.roomId,
        ownerId: widget.ownerId,
        myUid: MyDataModel.getInstance().id ?? 0,
      );
    });
  }

  void _onMode() {
    if (mounted) setState(() {});
  }

  /// The kit's callbacks, answered the same way on this layer: an invitation
  /// to me opens the same dialog (accepting takes the seat myself), a kick
  /// names its minutes, a ban says so — out of the room first, told after.
  Future<void> _onModeration() async {
    final act = _agora.lastModeration.value;
    if (act == null || !mounted) return;
    final myId = MyDataModel.getInstance().id.toString();
    if (act['user_id']?.toString() != myId) return;
    switch (act['action']) {
      case 'invite':
        final accepted = await showSpeakerInvitationDialog({
          'inviter_identity': act['actor_id']?.toString(),
          'seat_index': act['position'],
        });
        if (accepted && mounted) {
          final position = (act['position'] as num?)?.toInt();
          if (position != null) {
            await _agora.takeSeat(position);
          }
        }
      case 'kick':
      case 'ban':
        final minutes = (act['duration_minutes'] as num?)?.toInt();
        final text = act['action'] == 'kick' && minutes != null
            ? RoomStrings.kickedForMinutes.tr(namedArgs: {'minutes': '$minutes'})
            : RoomStrings.bannedFromRoom.tr();
        await _agora.leave();
        final ctx = navKey.currentContext;
        if (ctx != null && ctx.mounted) {
          await di<RoomStateManager>().exitRoomBounded(
            ctx,
            callback: () {
              final popCtx = navKey.currentContext;
              if (popCtx != null) {
                Navigator.popUntil(
                    popCtx, (route) => route.settings.name == Routes.layout);
              }
            },
          );
        }
        final tellCtx = navKey.currentContext;
        if (tellCtx != null && tellCtx.mounted) {
          AppToast.error(tellCtx, text);
        }
    }
  }

  @override
  void dispose() {
    _agora.lastModeration.removeListener(_onModeration);
    _agora.modeId.removeListener(_onMode);
    super.dispose();
  }

  UTDRoomMode? get _mode {
    final id = _agora.modeId.value;
    if (id != null) {
      for (final m in widget.modes) {
        if (m.id == id) return m;
      }
    }
    return widget.mode;
  }

  @override
  Widget build(BuildContext context) {
    return Stack(
      fit: StackFit.expand,
      children: [
        const BackgroundWidget(isAudioRoom: true),
        Material(
          type: MaterialType.transparency,
          child: Column(
            children: [
              widget.header,
              if (_mode != null) _seats(context, _mode!),
              const Expanded(child: TabbedMessagesView()),
              // Reserve the bar's place; the bar itself is drawn last,
              // above the foreground, as the kit composes its slots —
              // the foreground side column otherwise swallows the taps
              // at the bar's end (mail / tools).
              SizedBox(height: (roomBottomBarStyle?.occupied ?? 52).h),
            ],
          ),
        ),
        ForegroundWidget(
          imageColorEntity: widget.imageColorEntity,
          specialIdImage: widget.specialIdImage,
          isAudioRoom: true,
          giftButtonCallBack: widget.giftButtonCallBack,
        ),
        const Positioned(
          left: 0,
          right: 0,
          bottom: 0,
          child: Material(
            type: MaterialType.transparency,
            child: ButtomBarWidget(),
          ),
        ),
        _connectionBanner(context),
      ],
    );
  }

  Widget _connectionBanner(BuildContext context) {
    return ValueListenableBuilder<AgoraRoomConnection>(
      valueListenable: _agora.connectionState,
      builder: (context, state, _) {
        if (state == AgoraRoomConnection.connected ||
            state == AgoraRoomConnection.idle) {
          return const SizedBox.shrink();
        }
        return Positioned(
          top: MediaQuery.paddingOf(context).top + 8,
          left: 0,
          right: 0,
          child: Center(
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
              decoration: BoxDecoration(
                color: Colors.black.withValues(alpha: 0.55),
                borderRadius: BorderRadius.circular(16),
              ),
              child: Text(
                state == AgoraRoomConnection.failed
                    ? 'لا يمكن الاتصال بالصوت الآن'
                    : 'جارٍ الاتصال بالصوت…',
                style: const TextStyle(color: Colors.white, fontSize: 12),
              ),
            ),
          ),
        );
      },
    );
  }

  Widget _seats(BuildContext context, UTDRoomMode mode) {
    final size = mode.computeSeatSize(MediaQuery.sizeOf(context).width);
    return ValueListenableBuilder<List<AgoraSeat>>(
      valueListenable: _agora.seats,
      builder: (context, serverSeats, _) {
        final byIndex = {for (final s in serverSeats) s.index: s};
        final seatStates = [
          for (var i = 0; i < mode.seatCount; i++)
            SeatState(
              index: i,
              occupantUserId: byIndex[i]?.userId,
              isLocked: byIndex[i]?.locked ?? false,
            ),
        ];
        Widget seat(int i) => SizedBox(
              width: size,
              height: size,
              child: _seat(context, i, size, byIndex[i]),
            );
        if (mode.containerBuilder != null) {
          return mode.containerBuilder!(seatStates, seat);
        }
        return Column(
          children: [
            for (final row in mode.rows)
              Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  for (final i in row)
                    Padding(
                      padding: const EdgeInsets.all(4),
                      child: seat(i),
                    ),
                ],
              ),
          ],
        );
      },
    );
  }

  Widget _seat(BuildContext context, int index, double size, AgoraSeat? seat) {
    final myId = MyDataModel.getInstance().id.toString();
    final Widget child;
    if (seat?.locked == true && seat?.userId == null) {
      child = LockedSeatWidget(index: index, size: size);
    } else if (seat?.userId != null) {
      child = SeatAvatarWidget(
        userId: seat!.userId!,
        size: size,
        attributes: {
          if (seat.userImage != null) 'avatar': seat.userImage!,
          if (seat.userName != null) 'name': seat.userName!,
        },
      );
    } else {
      child = EmptySeat(index: index, size: size);
    }
    return GestureDetector(
      onTap: () => _onSeatTap(context, index, seat, myId),
      child: ValueListenableBuilder<Set<String>>(
        valueListenable: _agora.activeSpeakers,
        builder: (context, speakers, _) {
          final speaking =
              seat?.userId != null && speakers.contains(seat!.userId);
          if (!speaking) return child;
          // The kit's speaking ring, drawn the same way over the seat.
          return Container(
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              border: Border.all(color: Colors.greenAccent, width: 2),
            ),
            child: child,
          );
        },
      ),
    );
  }

  void _onSeatTap(
    BuildContext context,
    int index,
    AgoraSeat? seat,
    String myId,
  ) {
    // The kit's onSeatTap, word for word: the host seat empty is not offered
    // to anyone else; every other tap opens the room's own seat sheet, whose
    // options are gated by role exactly as on the UTD layer.
    if (index == 0 && widget.ownerId != myId && seat?.userId == null) {
      return;
    }
    final user = seat?.userId != null
        ? UTDParticipant(id: seat!.userId!, name: seat.userName ?? '')
        : null;
    final navContext = SafeNavigator.context;
    if (navContext == null) return;
    showSeatOptionsSheet(navContext, index, user);
  }
}
