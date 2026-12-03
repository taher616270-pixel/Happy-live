import 'package:easy_localization/easy_localization.dart' hide TextDirection;
import 'package:flutter/material.dart';
import 'package:flutter/services.dart' show Clipboard, ClipboardData;
import 'package:general/src/core/base/ban_notice.dart';
import 'package:general/src/core/constants/string_manager.dart';
import 'package:general/src/core/constants/extensions.dart';
import 'package:general/src/core/ui/color_manager.dart';
import 'package:general/src/core/ui/ui.dart';
import 'package:general/src/core/utils/methods.dart';
import 'package:url_launcher/url_launcher.dart' show LaunchMode;

/// One button per usable way to reach customer service (call, WhatsApp, e-mail), in that order; nothing for an empty or unusable value.
/// The call is the primary action, the others are outlined; each has an icon before the label and the value itself under it.
/// Shared by the ban screen and the login screen's help dialog.
class SupportContactButtons extends StatelessWidget {
  const SupportContactButtons({super.key, required this.support, this.onOpen});

  final BanSupport support;

  /// Test seam; defaults to [openSupportLink].
  final void Function(Uri uri)? onOpen;

  /// Opens the link outside the app. With no mail app to take a `mailto:` link the address is copied instead and the user is told.
  static Future<void> openSupportLink(BuildContext context, Uri uri) async {
    final opened = await Methods.safeLaunchUrl(uri.toString(), mode: LaunchMode.externalApplication);
    if (opened || uri.scheme != 'mailto') return;
    await Clipboard.setData(ClipboardData(text: uri.path));
    if (context.mounted) AppToast.success(context, StringManager.theTextHasBeenCopied.tr());
  }

  @override
  Widget build(BuildContext context) {
    final entries = <(String, Uri?, String?, IconData, AppButtonVariant)>[
      (StringManager.banContactPhone, support.phoneUri, support.phone, Icons.call, AppButtonVariant.primary),
      (StringManager.banContactWhatsapp, support.whatsappUri, support.whatsapp, Icons.forum_outlined, AppButtonVariant.secondary),
      (StringManager.banContactEmail, support.emailUri, support.email, Icons.mail_outline, AppButtonVariant.secondary),
    ];
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        for (final (title, uri, value, icon, variant) in entries)
          if (uri != null) ...[
            AppSpace.md.hBox,
            AppButton(
              label: title.tr(),
              variant: variant,
              leading: Icon(icon),
              onPressed: () => (onOpen ?? (u) => openSupportLink(context, u))(uri),
            ),
            if (value != null) ...[
              AppSpace.xs.hBox,
              // A number or an address reads left to right in every language: in an RTL screen the "+" and the groups would flip.
              Directionality(
                textDirection: TextDirection.ltr,
                child: Text(value, textAlign: TextAlign.center, style: context.bodySmall.copyWith(color: ColorManager.secondaryText)),
              ),
            ],
          ],
      ],
    );
  }
}
