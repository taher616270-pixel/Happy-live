import 'package:general/src/core/index.dart';

import 'package:general/src/features/chats/chat_strings.dart';

class ContactsLoadingWidget extends StatelessWidget {
  const ContactsLoadingWidget({super.key, this.message});

  final String? message;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: context.paddingSymmetric(horizontal: AppSpace.section),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const AppLoading(size: 40),
            AppSpace.xl.hBox,
            TextWidget(
              message ?? ChatStrings.loadingContacts,
              isTranslate: false,
              textAlign: TextAlign.center,
              style: context.bodyLarge.colorExt(ColorManager.textPrimary).w500,
            ),
          ],
        ),
      ),
    );
  }
}

class ContactsProgressBar extends StatelessWidget {
  const ContactsProgressBar({super.key, required this.progress});

  final double progress;

  @override
  Widget build(BuildContext context) {
    final percent = (progress.clamp(0.0, 1.0) * 100).round();
    return Padding(
      padding: context.paddingSymmetric(horizontal: AppSpace.xxl, vertical: AppSpace.lg),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          TextWidget(
            ChatStrings.loadingContacts,
            isTranslate: false,
            textAlign: TextAlign.center,
            style: context.bodyMedium.colorExt(AppRole.textPrimary).w500,
          ),
          AppSpace.md.hBox,
          AppProgress.linear(value: progress),
          AppSpace.sm.hBox,
          TextWidget(
            '$percent%',
            isTranslate: false,
            style: context.bodySmall.colorExt(AppRole.textSecondary).w600,
          ),
        ],
      ),
    );
  }
}
