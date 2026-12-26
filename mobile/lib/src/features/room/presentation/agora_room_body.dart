import 'package:flutter/material.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/permission_request.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'package:general/src/features/room/presentation/component/buttom_bar/buttom_bar_widget.dart';
import 'package:general/src/features/room/presentation/component/messages/tabbed_messages_view.dart';
import 'package:general/src/features/room/presentation/component/seat_config/empty_seat_widget.dart';
import 'package:general/src/features/room/presentation/component/seat_config/locked_seat_widget.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_avatar_widget.dart';
import 'package:general/src/features/room/presentation/component/widgets/seat_options_sheet.dart';
import 'package:general/src/features/room/room.dart';
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart';

/// The room body on the Agora voice layer: the room's own widgets in the
/// kit's own arrangement — background, header, the mode's seat layout with
/// the room's empty/locked/avatar seats, messages, bottom bar, foreground.
/// Only the engine under the seats changes; the design is the room's.
class AgoraRoomBody extends StatefulWidget {
  final String roomId;
  final String ownerId;
  final UTDRoomMode? mode;
  final Widget header;
  final VoidCallback? giftButtonCallBack;
  final String? specialIdImage;
  final dynamic imageColorEntity;

  const AgoraRoomBody({
    super.key,
    required this.roomId,
    required this.ownerId,
    required this.mode,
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
    WidgetsBinding.instance.addPostFrameCallback((_) {
      _agora.join(
        roomId: widget.roomId,
        ownerId: widget.ownerId,
        myUid: MyDataModel.getInstance().id ?? 0,
      );
    });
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
              if (widget.mode != null) _seats(context, widget.mode!),
              const Expanded(child: TabbedMessagesView()),
              const ButtomBarWidget(),
            ],
          ),
        ),
        ForegroundWidget(
          imageColorEntity: widget.imageColorEntity,
          specialIdImage: widget.specialIdImage,
          isAudioRoom: true,
          giftButtonCallBack: widget.giftButtonCallBack,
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

  Future<void> _onSeatTap(
    BuildContext context,
    int index,
    AgoraSeat? seat,
    String myId,
  ) async {
    final occupant = seat?.userId;
    if (occupant != null && occupant != myId) {
      // Someone else's seat: the room profile, as the kit's tap opens it.
      showSeatOptionsSheet(
        context,
        index,
        UTDParticipant(id: occupant, name: seat?.userName ?? ''),
      );
      return;
    }
    if (occupant == myId) {
      await _agora.leaveSeat();
      return;
    }
    if (seat?.locked == true) return;
    if (index == 0 && widget.ownerId != myId) return;
    // Ask for the microphone inside the tap itself: on iOS Safari the
    // getUserMedia prompt only opens from a user gesture, and takeSeat
    // awaits two REST calls before publishing, by which time the gesture
    // is gone and the publish fails with the mic muted.
    final status = await PermissionRequest.ask(Permission.microphone);
    if (!status.isGranted) {
      if (context.mounted) {
        AppToast.error(context, StringManager.someThingWentWrong.tr());
      }
      return;
    }
    final ok = await _agora.takeSeat(index);
    if (!ok && context.mounted) {
      AppToast.error(context, StringManager.someThingWentWrong.tr());
    }
  }
}
