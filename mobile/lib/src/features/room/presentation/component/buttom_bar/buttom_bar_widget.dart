import 'package:general/src/features/room/room_controls_looks.dart';
import 'package:general/src/features/room/room_stage_looks.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/component/buttons/basic_tool/chat_button.dart';
import 'package:general/src/features/room/presentation/component/messages/messages_button/input_board_button.dart';
import 'package:general/src/features/room/presentation/component/buttom_bar/room_bar_fit.dart';
import 'package:general/src/features/room/presentation/component/buttom_bar/room_bottom_bar_tool.dart';
import 'package:general/src/features/room/presentation/gifts/transport/room_gift_transport.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';

class ButtomBarWidget extends StatelessWidget {
  const ButtomBarWidget({super.key});

  // Cached getters to avoid repeated calls
  MyDataModel get _myData => MyDataModel.getInstance();
  EnterRoomModel get _room => RoomData.instance.room;
  bool get _isOwner => _myData.id == _room.ownerId;

  bool get _isOnSeat => AgoraConfig.isConfigured
      ? AgoraRoomController.instance.isUserOnSeat(_myData.id.toString())
      : RoomData.instance.utdController?.seatController
              .isUserOnSeat(_myData.id.toString()) ??
          false;

  @override
  Widget build(BuildContext context) {
    final follow = [
      for (final e in roomBarButtonSlot.visible()) e.builder.rebuildOn?.call(),
    ].whereType<Listenable>().toList();
    if (follow.isEmpty) return _bar(context);
    return ListenableBuilder(listenable: Listenable.merge(follow), builder: (context, _) => _bar(context));
  }

  Widget _bar(BuildContext context) {
    return ListenableBuilder(
      listenable: Listenable.merge([
        RoomData.instance.utdController?.seatController.seats,
        AgoraRoomController.instance.seats,
      ].whereType<Listenable>()),
      builder: (context, _) {
        return RoomControlsLooked(
          builder: (context, pictureIcons) => ListenableBuilder(
            listenable: Look.changes,
            builder: (context, _) {
              final row = pictureIcons
                  ? Row(mainAxisAlignment: MainAxisAlignment.spaceAround, children: _buildPictureButtons(context))
                  : _buildDefaultThemeBar(context);
              // a bottom bar look gives the height of the bar; without one the row is as it always was
              final style = roomBottomBarStyle;
              if (style == null) return row;
              final bar = SizedBox(key: const ValueKey('room_bottom_bar'), height: style.barHeight.h, child: row);
              final glass = style.barGlass;
              if (glass == null) return bar;
              return Padding(padding: EdgeInsets.all(style.barMargin.w), child: RoomGlassSurface(key: const ValueKey('room_bottom_glass'), glass: glass, radius: style.barHeight / 2, child: bar));
            },
          ),
        );
      },
    );
  }

  // ─────────────────────────────────────────────────────────────────────────
  // New Theme Layout
  // ─────────────────────────────────────────────────────────────────────────

  List<Widget> _buildPictureButtons(BuildContext context) {
    return [
      Row(
        children: [
          const AudioRoomInRoomMessageInputBoardButton(),
          AppSpace.md.wBox,
          const SpeakerButton(),
          if (_isOnSeat) ...[AppSpace.md.wBox, const MicrophoneButton()],
        ],
      ),
      _giftButton(context),
      // What is left of the width: the chat, what addons put here (the PK, the emoji, the dice, the games) in their order, and the tools.
      // An addon that does not fit is a tile of the tools sheet; the chat and the tools always stay.
      Flexible(
        child: _fit(context, gap: AppSpace.md.w, children: [
          const ChatButton(),
          ..._addonButtons(context, newLook: true, anchor: RoomBarAnchor.actions),
          _basicToolButton(isOnMic: true),
        ]),
      ),
    ];
  }

  // ─────────────────────────────────────────────────────────────────────────
  // Default Theme Layout
  // ─────────────────────────────────────────────────────────────────────────

  Widget _buildDefaultThemeBar(BuildContext context) {
    if (roomBottomBarStyle?.compact == true) {
      return Row(mainAxisAlignment: MainAxisAlignment.spaceAround, children: _buildDefaultThemeButtons(context));
    }
    // The buttons share the width as they always did; an addon that does not fit is a tile of the tools sheet.
    return _fit(context, spread: true, children: _buildDefaultThemeButtons(context));
  }

  List<Widget> _buildDefaultThemeButtons(BuildContext context) {
    final isOnMic = _isOwner || _isOnSeat;
    // The compact bar (the mico room): the message field takes what is left, then the chat button, the microphone, the tools and the gift. The other buttons
    // addons put in the bar are tiles of the tools sheet, so the field is never cut in half by a row of icons.
    if (roomBottomBarStyle?.compact == true) {
      return [
        const Expanded(child: Align(alignment: AlignmentDirectional.centerStart, child: AudioRoomInRoomMessageInputBoardButton())),
        const ChatButton(),
        // the buttons that stay in the compact bar (the emoji), before the microphone as in the default bar
        ..._addonButtons(context, newLook: false, anchor: RoomBarAnchor.beforeMic, onlyThatStay: true),
        if (isOnMic) const MicrophoneButton(),
        _basicToolButton(isOnMic: isOnMic),
        _giftButton(context),
      ];
    }
    return [
      const AudioRoomInRoomMessageInputBoardButton(),
      const ChatButton(),
      if (isOnMic) ...[
        ..._addonButtons(context, newLook: false, anchor: RoomBarAnchor.beforeMic),
        const MicrophoneButton(),
      ],
      ..._addonButtons(context, newLook: false, anchor: RoomBarAnchor.afterMic),
      _basicToolButton(isOnMic: isOnMic),
      _giftButton(context),
    ];
  }

  // ─────────────────────────────────────────────────────────────────────────
  // Shared Widgets
  // ─────────────────────────────────────────────────────────────────────────

  /// A row of [children] that always fits the width: the addon buttons that do not fit leave it (see [RoomBarFit]) and the tools sheet
  /// shows them.
  Widget _fit(BuildContext context, {double gap = 0, bool spread = false, required List<Widget> children}) => RoomBarFit(
        key: const ValueKey('room_bar_fit'),
        gap: gap,
        spread: spread,
        onHidden: (ids) => roomBarOverflow.hidden = ids,
        children: children,
      );

  /// The buttons addons put at [anchor] of this layout, in order; none while no addon registered one. Each may leave a full bar: the
  /// last first, the ones that keep their place (the games) after all the others.
  List<Widget> _addonButtons(BuildContext context, {required bool newLook, required RoomBarAnchor anchor, bool onlyThatStay = false}) {
    final viewer = RoomBarContext(isOwner: _isOwner, isOnSeat: _isOnSeat);
    final all = roomBarButtonSlot.visible().toList();
    final out = <Widget>[];
    for (var i = 0; i < all.length; i++) {
      final e = all[i];
      if ((newLook ? e.builder.newLook : e.builder.defaultLook) != anchor) continue;
      if (onlyThatStay && !e.builder.staysInCompactBar) continue;
      final w = e.builder.build(context, viewer);
      if (w == null) continue;
      out.add(onlyThatStay ? w : RoomBarFitItem(id: e.id, leaveRank: (e.builder.keepsBarPlace ? 0 : all.length) + i, child: w));
    }
    return out;
  }

  Widget _basicToolButton({required bool isOnMic}) => BasicToolButton(
        myDataModel: _myData,
        roomId: _room.id.toString(),
        ownerId: _room.ownerId.toString(),
        isOnMic: isOnMic,
        roomData: _room,
      );

  /// The gift button is the gift feature's: it fills the bottom-bar place, and a
  /// build without gifts leaves the place empty.
  Widget _giftButton(BuildContext context) => RoomGiftPlate(style: roomBottomBarStyle, child: _giftTool(context));

  Widget _giftTool(BuildContext context) => roomBottomBarTool(
        context,
        roomId: _room.id.toString(),
        ownerId: _room.ownerId.toString(),
        isHost: _isOwner,
        transport: RoomGiftTransport(
          placeId: _room.id.toString(),
          ownerId: _room.ownerId.toString(),
        ).values,
      );
}
