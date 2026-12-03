import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/ui/app_tokens.dart';
import 'package:general/src/core/ui/app_bottom_sheet.dart';
import 'package:general/src/features/chats/common/messages_parameter.dart';
import 'package:general/src/features/chats/chats_routes.dart';
import 'package:general/src/core/base/places.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/features/chats/presentation/chats/view/chats_page.dart';
import 'package:general/src/features/chats/presentation/chats_nav_tab.dart';

const String chatsOpenPlace = 'chats.open';

class ChatsOpener {
  ChatsOpener({
    Future<void> Function(BuildContext context, MessagesParameter params)?
        pushConversation,
  }) : _push = pushConversation ?? _pushConversation;

  final Future<void> Function(BuildContext, MessagesParameter) _push;

  static Future<void> _pushConversation(
          BuildContext context, MessagesParameter params) =>
      Navigator.pushNamed(context, ChatsRoutes.messages, arguments: params);

  Future<void> openConversation(
      BuildContext context, MessagesParameter params) {
    return _push(context, params);
  }

  Future<void> openConversationFromValues(
      BuildContext context, Map<String, Object?> values) {
    final extras = values['extras'];
    return openConversation(
      context,
      MessagesParameter(
        userId: '${values['userId'] ?? ''}',
        name: '${values['name'] ?? ''}',
        image: '${values['image'] ?? ''}',
        hasColorName: values['hasColorName'] == true,
        extras: extras is Map
            ? Map<String, Object?>.from(extras)
            : const <String, Object?>{},
      ),
    );
  }

  Future<void> openInbox(BuildContext context, {bool fromRoom = false}) async {
    if (!fromRoom) {
      await Navigator.pushNamed(context, ChatsRoutes.chatsPage);
      return;
    }
    showAppBottomSheet(context, bare: true, child: SizedBox(
        height: MediaQuery.of(context).size.height * .8,
        child: ClipRRect(
          borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.sheet.r)),
          child: Stack(
            children: [
              Positioned.fill(child: ColoredBox(color: AppRole.surface)),
              const ChatsPage(),
            ],
          ),
        ),
      ),
    );
  }

  final ValueListenable<int> unreadCount = ChatUnreadBadge();

  PlaceEntry get entry => PlaceEntry(id: 'chats', data: {
        'openConversation': openConversationFromValues,
        'openInbox': (BuildContext context, bool fromRoom) =>
            openInbox(context, fromRoom: fromRoom),
        'unreadCount': unreadCount,
      });
}
