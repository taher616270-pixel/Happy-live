import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:share_plus/share_plus.dart';

class InviteShare {
  const InviteShare._();

  static const String _fallbackStoreUrl = String.fromEnvironment(
    'APP_STORE_URL',
    defaultValue: EndPoints.domainURL,
  );

  static String buildInviteLink({String? inviterUserId}) {
    if (inviterUserId == null || inviterUserId.trim().isEmpty) {
      return ConstantsManager.appURL.trim().isNotEmpty
          ? ConstantsManager.appURL.trim()
          : _fallbackStoreUrl;
    }

    return '${EndPoints.domainURL}/deeplink?data=profile_${inviterUserId.trim()}';
  }

  static String _buildMessage({String? inviterUserId, String? contactName}) {
    final String link = buildInviteLink(inviterUserId: inviterUserId);
    final String appName = ConstantsManager.appDisplayName;
    final String greeting = (contactName != null && contactName.trim().isNotEmpty)
        ? ChatStrings.inviteGreeting.tr(namedArgs: {'name': contactName.trim()})
        : '';
    return greeting +
        ChatStrings.inviteShareBody
            .tr(namedArgs: {'app': appName, 'link': link});
  }

  static Future<void> shareInvite(
    BuildContext context, {
    String? inviterUserId,
    String? contactName,
  }) async {
    try {
      final String message = _buildMessage(
        inviterUserId: inviterUserId,
        contactName: contactName,
      );
      await SharePlus.instance.share(
        ShareParams(
          text: message,
          subject: ConstantsManager.appDisplayName,
        ),
      );
    } catch (_) {
      AppToast.error(context, ChatStrings.unableToShare.tr());
    }
  }
}
