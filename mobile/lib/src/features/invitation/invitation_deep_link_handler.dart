import 'dart:convert';

import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/deep_link_handler.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/invitation_module.dart';
import 'package:general/src/features/invitation/presentation/bloc/invite_bloc.dart';

/// `invitation_code_<base64url(json(code))>` — redeems an invitation code.
/// Claims nothing while the `invite_code` app switch is closed.
///
/// The [DeepLink.isRepeatOfLastProcessedUri] guard below is what keeps a single
/// tap from being redeemed twice when the OS re-delivers the same URI.
class InvitationDeepLinkHandler implements DeepLinkHandler {
  const InvitationDeepLinkHandler();

  static const String _prefix = 'invitation_code_';

  @override
  bool canHandle(DeepLink link) =>
      AppFeatures.isEnabled(inviteCodeFeature) && link.hasPrefix(_prefix);

  /// The inviter code carried by [link] — the tail is base64url over the JSON
  /// string that `DynamicLinkHandler.encodePayload` encoded.
  @visibleForTesting
  static String codeOf(DeepLink link) =>
      jsonDecode(utf8.decode(base64Url.decode(link.stripPrefix(_prefix))))
          as String;

  @override
  Future<void> handle(BuildContext context, DeepLink link) async {
    if (link.isRepeatOfLastProcessedUri) return;
    di<SendInviteBloc>().add(AddInviteEvent(code: codeOf(link)));
  }
}
