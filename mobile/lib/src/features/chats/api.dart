library chats_api;

import 'package:flutter/foundation.dart' show ValueListenable;
import 'package:flutter/widgets.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:get_it/get_it.dart';

export 'package:general/src/features/chats/presentation/chats/view/widgets/chat_kind_rows.dart' show ChatKindRows;
export 'package:general/src/features/chats/presentation/chats/view/widgets/chat_row_selection.dart' show ChatRowSelection, ChatSelectionScope;
import 'package:general/src/features/chats/data/engine/chat_repository.dart';
import 'package:general/src/core/base/internal_slot.dart';
import 'package:general/src/core/ui/app_avatar_ring.dart' show AppRing;
import 'package:general/src/features/chats/data/local/daos/rooms_dao.dart';

/// How an addon draws and opens one kind of conversation row in the chats list.
/// The chats list asks [chatRowRendererSlot] for the row's kind (the entry id,
/// `group` for group rooms) and draws nothing when no addon answers, so a build
/// without that addon shows no such row.
class ChatRowRenderer {
  const ChatRowRenderer({required this.build, required this.open});

  /// The list row. [timeLabel] and [subtitle] are the same last-activity time
  /// and message preview the chat draws for its own rows. [isPinned] shows the pin, [selected] the selection colour and tick;
  /// [onTap] and [onLongPress] replace the row's own open when the list is selecting.
  final Widget Function(
    BuildContext context,
    RoomWithLast row, {
    required String timeLabel,
    required String subtitle,
    required bool isPinned,
    required bool selected,
    VoidCallback? onTap,
    VoidCallback? onLongPress,
  }) build;

  /// Opens the conversation (a search hit, or a tap).
  final void Function(BuildContext context, RoomWithLast row) open;
}

/// Row kinds drawn by addons (the entry id): `group`.
final chatRowRendererSlot = InternalSlotPlace<ChatRowRenderer>(
  'chat.row',
  parent: 'chat',
);

/// One item of the "new conversation" sheet (the chats FAB). The chat adds its
/// own "new chat" item; addons add theirs (new group, discover public groups).
class ChatNewAction {
  const ChatNewAction({
    required this.icon,
    required this.label,
    required this.onTap,
  });

  final IconData icon;

  /// Already translated, read every time the sheet opens.
  final String Function() label;

  /// Called after the sheet is closed.
  final void Function(BuildContext context) onTap;
}

final chatNewActionSlot = InternalSlotPlace<ChatNewAction>(
  'chat.new_action',
  parent: 'chat',
);

/// One tab of the chats list after the two the chat owns (All, Unread). An add-on registers its own: groups, channels,
/// status. The chat draws the tabs in order; a build without the add-on has no such tab. Either [roomKind] (the chat
/// draws the rows of that kind, `group` or `channel`, through [chatRowRendererSlot]) or [page] (the add-on draws the whole tab).
class ChatListTab {
  const ChatListTab({required this.title, this.roomKind, this.page, this.empty, this.fab, this.shown, this.hostsSections = false});

  /// Already translated, read every time the tabs are drawn.
  final String Function() title;
  final String? roomKind;
  final Widget Function(BuildContext context)? page;

  /// What a [roomKind] tab says when it has no rows.
  final String Function()? empty;

  /// The floating button this tab puts in place of the new-chat one.
  final Widget Function(BuildContext context)? fab;

  /// Says whether the tab is there: a tab that follows a switch of the server (the status) goes away and comes back with it. Null: always there.
  final ValueListenable<bool>? shown;

  /// True for a page that draws the [chatStatusSectionSlot] entries under its own content. While such a tab is there, a tab whose id
  /// an entry of that place shares is not drawn: its content is already on the page.
  final bool hostsSections;
}

/// A part of another tab's page that an add-on offers under that tab's own content, instead of a tab of its own. The entry id is the id of the
/// [chatListTabSlot] entry it stands for: when a tab with [ChatListTab.hostsSections] is shown, the tab of that id goes away and this is drawn
/// in the page; otherwise the tab stays as it is.
class ChatStatusSection {
  const ChatStatusSection({required this.title, required this.build, this.refresh, this.action});

  /// What sits at the far end of the section's title line (a button that opens the add-on's own page); null: nothing.
  final Widget Function(BuildContext context)? action;

  /// Already translated, read every time the page is drawn.
  final String Function() title;

  /// The part itself: it sits inside the page's scroll, so it does not scroll or fill the height by itself.
  final Widget Function(BuildContext context) build;

  /// Read again when the page is pulled down.
  final Future<void> Function()? refresh;
}

final chatStatusSectionSlot = InternalSlotPlace<ChatStatusSection>(
  'chat.status_section',
  parent: 'chat',
);

final chatListTabSlot = InternalSlotPlace<ChatListTab>(
  'chat.list_tab',
  parent: 'chat',
);

/// The status ring an add-on puts around a person's picture in a chat row. [wrap] gets the picture ([avatar]) and gives it back
/// with its ring; a tap on it plays the status when there is a new one and runs [otherwise] (the contact card) when not.
class ChatAvatarStatus {
  const ChatAvatarStatus({required this.wrap});

  final Widget Function(
    BuildContext context, {
    required int userId,
    required Widget avatar,
    required VoidCallback otherwise,
  }) wrap;

  /// What the ring takes around a picture, so the row keeps its size.
  static double ringSpace() => (2 * (AppRing.slimStroke + AppRing.slimGap)).w;
}

final chatAvatarStatusSlot = InternalSlotPlace<ChatAvatarStatus>(
  'chat.avatar_status',
  parent: 'chat',
);

/// An add-on made a room on the server (a new group or channel): the chats list reads its local copy of the rooms, so the room
/// is asked for at once and its row shows without a tab change or a pull.
Future<void> refreshChatRooms() async {
  if (GetIt.I.isRegistered<ChatRepository>()) await GetIt.I<ChatRepository>().refreshRooms();
}

/// What an add-on does with a web link of its own inside a message (a group or channel invitation). A tap on a link it
/// [owns] runs [open] instead of the browser; a message that is nothing but the invitation is drawn as the [card] (null
/// when the text is not that), and [preview] is what the chats list says of it (the link itself is never shown there).
class ChatLinkHandler {
  const ChatLinkHandler({
    required this.owns,
    required this.open,
    required this.card,
    required this.preview,
  });

  final bool Function(String url) owns;
  final Future<void> Function(BuildContext context, String url) open;
  final Widget? Function(BuildContext context, String text, {required bool mine}) card;
  final String? Function(String text) preview;
}

final chatLinkSlot = InternalSlotPlace<ChatLinkHandler>(
  'chat.link',
  parent: 'chat',
);

/// The chat's questions to [chatLinkSlot]: no add-on answers, so a build without them shows the link as a plain web link.
abstract final class ChatLinks {
  static ChatLinkHandler? handlerFor(String url) {
    for (final entry in chatLinkSlot.visible()) {
      if (entry.builder.owns(url)) return entry.builder;
    }
    return null;
  }

  static Widget? cardFor(BuildContext context, String text, {required bool mine}) {
    for (final entry in chatLinkSlot.visible()) {
      final card = entry.builder.card(context, text, mine: mine);
      if (card != null) return card;
    }
    return null;
  }

  static String? previewOf(String? text) {
    if (text == null || text.isEmpty) return null;
    for (final entry in chatLinkSlot.visible()) {
      final line = entry.builder.preview(text);
      if (line != null) return line;
    }
    return null;
  }
}
