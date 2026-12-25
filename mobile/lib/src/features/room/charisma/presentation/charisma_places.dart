import 'package:general/src/features/room/charisma/charizma_strings.dart';
import 'package:general/src/core/base/internal_slot.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/charisma/data/model/charisma_model.dart';
import 'package:general/src/features/room/charisma/presentation/bloc/charisma_bloc.dart';
import 'package:general/src/features/room/charisma/presentation/charisma_badge_widget.dart';
import 'package:general/src/features/room/charisma/presentation/charisma_visibility.dart';
import 'package:general/src/features/room/presentation/component/buttons/basic_tool/basic_tool_dialog.dart';
import 'package:general/src/features/room/presentation/manager/room_mode/room_mode_cubit.dart';
import 'package:general/src/features/room/room.dart';

const String startCharisma = "startCharisma";
const String updateCharisma = "updateCharisma";
const String closeCharisma = "closeCharisma";

/// The charisma tier on a seat's avatar.
final InternalSlot<Widget Function(BuildContext, RoomSeatContext)> charismaSeatBadge =
    InternalSlot<Widget Function(BuildContext, RoomSeatContext)>(
  id: 'charisma',
  order: 10,
  feature: 'charizma',
  builder: (context, seat) => CharismaBadge(userId: seat.userId, imageSize: seat.avatarSize, stacked: seat.stacked, party: seat.party, compact: seat.compact, levelWidth: seat.levelWidth),
);

/// The charisma round is one of the things that cannot run next to the PK or the cinema.
final InternalSlot<RoomActivity> charismaActivity = InternalSlot<RoomActivity>(
  id: 'charisma',
  order: 20,
  feature: 'charizma',
  builder: RoomActivity(
    running: () => CharismaVisibility.visible.value,
    closeFirstMessage: () => CharizmaStrings.closeCharisma.tr(),
  ),
);

/// Opens the room's charisma when it is closed, closes it when it is open (one switch, the room's setting): the tools sheet's tile and the room information row both run this.
void toggleRoomCharisma(BuildContext context, String roomId) {
  if (!CharismaVisibility.visible.value) {
    // opening it needs the room free of the other activities (a PK, the cinema): say which one is running
    final other = runningRoomActivity(exceptId: 'charisma');
    if (other != null) {
      AppToast.error(context, other.closeFirstMessage());
      return;
    }
  }
  di<CharismaBloc>().add(StartCharismaEvent(roomId: roomId));
}

/// The title and the icon of the switch for the state the room's charisma is in: it says what the tap will do.
({String title, IconData icon}) charismaSwitchFace(bool open) => open
    ? (title: CharizmaStrings.turnOffCharisma, icon: Icons.highlight_off)
    : (title: CharizmaStrings.openCharisma, icon: Icons.auto_awesome);

/// The owner's two tiles of the tools sheet: the charisma switch (it reads "Open Charisma" or "Close Charisma" with its state) and the reset (only while the charisma is open).
final RoomTool charismaStartTool = RoomTool(
  id: 'charisma_start',
  order: 40,
  feature: 'charizma',
  placement: RoomToolPlacement.sheet,
  visibleWhen: (context, room) => room.isHost,
  builder: (context, room) {
    if (!room.isHost) return const SizedBox.shrink();
    return ValueListenableBuilder<bool>(
      valueListenable: CharismaVisibility.visible,
      builder: (context, open, _) {
        final face = charismaSwitchFace(open);
        return InkWell(
          onTap: () {
            Navigator.pop(context);
            toggleRoomCharisma(context, room.roomId);
          },
          child: BasicToolItem(title: face.title.tr(), image: '', icon: face.icon),
        );
      },
    );
  },
);

final RoomTool charismaResetTool = RoomTool(
  id: 'charisma_reset',
  order: 41,
  feature: 'charizma',
  placement: RoomToolPlacement.sheet,
  visibleWhen: (context, room) => room.isHost && CharismaVisibility.visible.value,
  builder: (context, room) {
    if (!room.isHost) return const SizedBox.shrink();
    return InkWell(
      onTap: () {
        Navigator.pop(context);
        di<CharismaBloc>().add(
          ResetCharismaEvent(roomId: room.roomId, ownerId: room.ownerId, context: context),
        );
      },
      child: BasicToolItem(title: CharizmaStrings.resetCharisma.tr(), image: '', icon: Icons.refresh),
    );
  },
);

/// The charisma row of the room information screen (the owner's): the same switch as the tools sheet's, reading "Open Charisma" or "Close Charisma" with its state.
final RoomSettingsSection charismaSettingsSection = RoomSettingsSection(
  id: 'charisma',
  order: 20,
  feature: 'charizma',
  builder: (context, subject) {
    if (!subject.isOwner) return const SizedBox.shrink();
    return ValueListenableBuilder<bool>(
      valueListenable: CharismaVisibility.visible,
      builder: (context, open, _) {
        final face = charismaSwitchFace(open);
        return subject.row(icon: face.icon, title: face.title.tr(), onTap: () => toggleRoomCharisma(context, '${subject.roomId}'));
      },
    );
  },
);

/// The charisma messages: the round started or closed, and the totals of the seats.
class _CharismaMessages implements RoomWireRouteHandler {
  /// (G) The charisma bloc is `resetLazySingleton`'d around a room switch. Resolve it and skip the dispatch if it was torn down so a
  /// frame from the old room can't land on (or throw against) the freshly-rebuilt bloc.
  CharismaBloc? get _liveBloc {
    final bloc = di<CharismaBloc>();
    return bloc.isClosed ? null : bloc;
  }

  @override
  void handle(CategorizedMessage msg, BuildContext? context) {
    final result = msg.payload;
    switch (msg.messageType) {
      case startCharisma:
        // Totals are server-authoritative and arrive via gift frames / enter-room; the backend resets its per-room store on the
        // toggle, so start from a clean slate.
        _liveBloc?.add(const InitCharismaEvent());
        CharismaVisibility.visible.value = true;
        di<RoomOverlayCubit>().setCharismaVisible(true);
        break;
      case closeCharisma:
        _liveBloc?.add(const InitCharismaEvent());
        CharismaVisibility.visible.value = false;
        di<RoomOverlayCubit>().setCharismaVisible(false);
        break;
      case updateCharisma:
        final bloc = _liveBloc;
        if (bloc == null) break;
        bloc.add(
          UpdateCharismaEvent(
            data: List<CharismaModel>.from(
              (result[messageContent]['data'] as List).map((element) => CharismaModel.fromJson(element)),
            ),
          ),
        );
        break;
    }
  }

  @override
  void updateTickerProvider(TickerProvider tickerProvider) {}
}

final RoomWireRoute charismaWireRoute = RoomWireRoute(
  id: 'charisma',
  feature: 'charizma',
  types: const {startCharisma, closeCharisma, updateCharisma},
  // the round of the charisma is opened, closed and updated by the backend alone
  sources: const {startCharisma: FrameSource.server, closeCharisma: FrameSource.server, updateCharisma: FrameSource.server},
  create: (_) => _CharismaMessages(),
);

final RoomSessionListener charismaSession = RoomSessionListener(
  id: 'charisma',
  feature: 'charizma',
  onEnter: (room) => di<CharismaBloc>().add(const FetchCharismaLevelsEvent()),
  onExit: () => CharismaVisibility.visible.value = false,
  cleanup: () => GetIt.I.resetLazySingleton<CharismaBloc>(),
);

/// Applies the server-authoritative cumulative room charisma carried in a
/// backend gift frame's `receiver_charisma_totals` ({receiverId: total}). The
/// backend is the source of truth (it owns the per-room store and already
/// decided who was credited), so every receiver in the map is rendered as-is -
/// no accumulation, seat gate, or dedup. The carried value is the floored coin
/// total used directly for both the badge label and the tier-image lookup.
void renderCharismaTotals(Map<String, dynamic> content) {
  final map = content['receiver_charisma_totals'];
  if (map is! Map) return;

  final updates = <CharismaModel>[];
  map.forEach((rid, value) {
    final userId = int.tryParse('$rid') ?? 0;
    if (userId <= 0) return;
    final total = AppNum.toInt64(value);
    if (total < 0) return;
    updates.add(
      CharismaModel(
        userId: userId,
        total: AppNum.adaptive(total),
        position: 0,
        totalValue: total,
      ),
    );
  });
  if (updates.isEmpty) return;

  // (G) Skip if the charisma bloc was torn down around a room switch - adding
  // to a closed bloc throws, and the frame belongs to the previous room.
  final bloc = di<CharismaBloc>();
  if (bloc.isClosed) return;
  bloc.add(UpdateCharismaEvent(data: updates));
}

void registerCharismaPlaces() {
  roomSeatBadgeSlot.register(charismaSeatBadge);
  roomSettingsSections.register(charismaSettingsSection);
  roomActivitySlot.register(charismaActivity);
  roomTools
    ..register(charismaStartTool)
    ..register(charismaResetTool);
  roomWireRoutes.register(charismaWireRoute);
  roomSessionListeners.register(charismaSession);
}
