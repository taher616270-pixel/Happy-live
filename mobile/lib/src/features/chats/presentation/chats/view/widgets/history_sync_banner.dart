import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/data/engine/chat_history_sync.dart';

class HistorySyncBanner extends StatelessWidget {
  const HistorySyncBanner({super.key, required this.sync});

  final ChatHistorySync sync;

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<HistorySyncStatus>(
      valueListenable: sync.status,
      builder: (context, status, _) {
        if (!status.visible) return const SizedBox.shrink();
        final waiting = status.phase == HistorySyncPhase.waiting;
        return AppCard(
          margin: context.paddingSymmetric(horizontal: AppSpace.md, vertical: AppSpace.xs),
          padding: context.paddingSymmetric(horizontal: AppSpace.md, vertical: AppSpace.sm),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Icon(
                    waiting ? Icons.wifi_off_rounded : Icons.cloud_download_outlined,
                    size: AppSize.iconSm,
                    color: AppRole.textSecondary,
                  ),
                  AppSpace.sm.wBox,
                  Expanded(
                    child: Text(
                      (waiting
                              ? ChatStrings.waitingForConnection
                              : ChatStrings.downloadingChats)
                          .tr(),
                      style: context.bodyMedium.w600.colorExt(AppRole.textPrimary),
                    ),
                  ),
                  if (!waiting && status.totalRooms > 0)
                    Text(
                      '${status.doneRooms}/${status.totalRooms}',
                      style: context.bodySmall.colorExt(AppRole.textSecondary),
                    ),
                ],
              ),
              AppSpace.sm.hBox,
              AppProgress.linear(value: status.fraction ?? 0),
            ],
          ),
        );
      },
    );
  }
}
