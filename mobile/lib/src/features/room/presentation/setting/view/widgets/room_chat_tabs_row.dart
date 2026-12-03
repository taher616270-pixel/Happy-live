import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_end_points.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/engine/room_chat_tabs.dart';
import 'package:general/src/features/room/presentation/room_controller.dart';
import 'package:general/src/features/room/presentation/setting/view/widgets/room_info_widgets.dart';

/// Writes the owner's choice; true when the server kept it (owner-only route).
typedef ChatTabsSaver = Future<bool> Function(int roomId, bool enabled);

Future<bool> saveChatTabs(int roomId, bool enabled) async {
  try {
    final response = await DioFactory().post(
      RoomEndPoints.chatTabs('$roomId'),
      data: {'status': enabled},
    );
    final body = response.data;
    return body is Map && body['success'] != false;
  } catch (_) {
    return false;
  }
}

/// Owner-only switch of the room information screen: show the All / Chat /
/// Games / Gift filter row above the room chat (app#186). Off by default. On
/// success the people already inside hear it as the `chatTabsEnabled` message,
/// the same way they hear the comments lock.
class RoomChatTabsRow extends StatefulWidget {
  const RoomChatTabsRow({
    required this.roomId,
    this.saver = saveChatTabs,
    this.broadcast = broadcastChatTabs,
    super.key,
  });

  final int roomId;
  final ChatTabsSaver saver;
  final void Function(bool enabled) broadcast;

  @override
  State<RoomChatTabsRow> createState() => _RoomChatTabsRowState();
}

void broadcastChatTabs(bool enabled) => sendRoomData(data: {
      'messageContent': {'message': 'chatTabsEnabled', 'value': enabled},
    });

class _RoomChatTabsRowState extends State<RoomChatTabsRow> {
  bool _saving = false;

  Future<void> _set(bool value) async {
    if (_saving) return;
    setState(() => _saving = true);
    final ok = await widget.saver(widget.roomId, value);
    if (!mounted) return;
    setState(() => _saving = false);
    if (ok) {
      RoomChatTabs.enabled.value = value;
      widget.broadcast(value);
    } else {
      AppToast.error(context, StringManager.someThingWrong.tr());
    }
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<bool>(
      valueListenable: RoomChatTabs.enabled,
      builder: (context, on, _) => RoomInfoRow(
        icon: Icons.tab_rounded,
        title: RoomStrings.showChatTabs.tr(),
        value: RoomStrings.showChatTabsHint.tr(),
        onTap: _saving ? null : () => _set(!on),
        trailing: AppSwitch(
          key: const Key('room_chat_tabs_switch'),
          value: on,
          onChanged: _saving ? null : _set,
        ),
      ),
    );
  }
}
