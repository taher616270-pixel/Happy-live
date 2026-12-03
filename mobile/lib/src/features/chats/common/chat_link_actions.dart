import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:url_launcher/url_launcher.dart' show LaunchMode;
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/api.dart';
import 'package:general/src/features/chats/common/text_links.dart';
import 'package:general/src/features/user_search/domain/search_parameter.dart';
import 'package:general/src/features/user_search/domain/use_case/search_use_case.dart';

/// What a tap on a web link, a phone number or a UID of a chat message does. Nothing else in a message can be tapped.
abstract final class ChatLinkActions {
  static Future<void> open(BuildContext context, ChatLinkSpan link) {
    final owner = ChatLinks.handlerFor(link.text);
    if (owner != null) return owner.open(context, link.text);
    if (link.kind == ChatLinkKind.phone) return _phoneOptions(context, link.text);
    if (link.kind == ChatLinkKind.id) return _openUser(context, link.text);
    return Methods.safeLaunchUrl(
      ChatTextLinks.urlToOpen(link.text),
      mode: LaunchMode.externalApplication,
    );
  }

  static Future<void> _phoneOptions(BuildContext context, String phone) {
    return showAppOptionsSheet(
      context,
      title: phone,
      options: [
        AppSheetOption(
          icon: Icons.call_outlined,
          label: ChatStrings.callAction.tr(),
          onTap: () => Methods.safeLaunchUrl('tel:${ChatTextLinks.dialable(phone)}'),
        ),
        AppSheetOption(
          icon: Icons.chat_outlined,
          label: ChatStrings.whatsAppAction.tr(),
          onTap: () => Methods.safeLaunchUrl(
            'https://wa.me/${ChatTextLinks.internationalDigits(phone)}',
            mode: LaunchMode.externalApplication,
          ),
        ),
        AppSheetOption(
          icon: Icons.copy,
          label: ChatStrings.copyAction.tr(),
          onTap: () {
            Clipboard.setData(ClipboardData(text: phone));
            AppToast.success(context, StringManager.theTextHasBeenCopied.tr());
          },
        ),
      ],
    );
  }

  /// The one request a UID costs, made when it is tapped: found opens the profile, not found shows a light message.
  static Future<void> _openUser(BuildContext context, String uid) async {
    String? userId;
    final result = await di<SearchUseCase>()(SearchParameter(keyWord: uid));
    result.fold((_) {}, (r) {
      for (final u in r.data?.users ?? const <UserEntity>[]) {
        if (u.uidText == uid || u.shownId == uid) {
          userId = '${u.id}';
          break;
        }
      }
    });
    if (!context.mounted) return;
    final id = userId;
    if (id == null) {
      AppToast.error(context, ChatStrings.noUserWithId.tr());
      return;
    }
    Methods().userProfileNavigator(context: context, userId: id);
  }
}
