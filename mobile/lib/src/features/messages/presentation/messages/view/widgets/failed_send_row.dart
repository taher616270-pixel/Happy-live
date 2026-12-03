part of 'package:general/src/features/messages/presentation/messages/view/messages_page.dart';

class _FailedSendRow extends StatelessWidget {
  const _FailedSendRow({required this.entity});
  final MessagesEntity entity;

  static void open(BuildContext context, MessagesEntity entity) {
    final key = entity.clientKey;
    if (key == null) return;
    showAppOptionsSheet(
      context,
      title: ChatStrings.messageNotSent.tr(),
      options: [
        AppSheetOption(
          icon: Icons.refresh,
          label: ChatStrings.chatTryAgain.tr(),
          onTap: () => di<FetchMessagesBloc>().add(
            RetrySendMessageEvent(failedMessage: entity),
          ),
        ),
        AppSheetOption(
          icon: Icons.delete_outline,
          label: ChatStrings.deleteLabel.tr(),
          danger: true,
          onTap: () =>
              di<FetchMessagesBloc>().add(DiscardFailedMessageEvent(clientKey: key)),
        ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: context.paddingSymmetric(horizontal: 14, vertical: 2),
      child: Align(
        alignment: AlignmentDirectional.centerEnd,
        child: GestureDetector(
          key: const ValueKey('failed_send_row'),
          behavior: HitTestBehavior.opaque,
          onTap: () => open(context, entity),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(Icons.error_outline, size: AppSize.iconSm, color: AppRole.danger),
              AppSpace.xs.wBox,
              Text(
                ChatStrings.messageNotSent.tr(),
                style: context.bodySmall.w600.colorExt(AppRole.dangerText),
              ),
              AppSpace.sm.wBox,
              Text(
                ChatStrings.chatTryAgain.tr(),
                style: context.bodySmall.w600.colorExt(AppRole.accentText),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
