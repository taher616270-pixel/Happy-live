import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';

/// The link of a notification opens only as a web page: a mail, a phone or any other scheme in a message the server sent is not a link here.
bool isWebLink(String url) {
  final uri = Uri.tryParse(url.trim());
  return uri != null && (uri.scheme == 'http' || uri.scheme == 'https') && uri.host.isNotEmpty;
}

/// One notification in full: title, whole text, image, the link as a button and the date. Opening it tells the server it was read.
/// Give [line] when the list already has it, or [id] to fetch it (a tapped push names only the id).
class NotificationDetailScreen extends StatefulWidget {
  const NotificationDetailScreen({super.key, this.line, this.id});

  final SystemMessageLine? line;
  final int? id;

  @override
  State<NotificationDetailScreen> createState() =>
      _NotificationDetailScreenState();
}

class _NotificationDetailScreenState extends State<NotificationDetailScreen> {
  late final Future<SystemMessageLine?> _line = _resolve();

  Future<SystemMessageLine?> _resolve() async {
    final source = SystemMessagesSources.current;
    final line = widget.line ?? await _fetch(source);
    if (line != null && line.id != 0) {
      unawaited(source.markOpened(line.id).catchError((_) {}));
    }
    return line;
  }

  bool _failed = false;

  Future<SystemMessageLine?> _fetch(SystemMessagesSource source) async {
    try {
      return await source.lineOf(widget.id ?? 0);
    } catch (_) {
      _failed = true;
      return null;
    }
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: StringManager.notificationDetails.tr(),
      body: FutureBuilder<SystemMessageLine?>(
        future: _line,
        builder: (context, snap) {
          if (snap.connectionState != ConnectionState.done) {
            return const Center(child: AppLoading());
          }
          final line = snap.data;
          if (line == null) {
            return AppEmptyState(
              title: _failed
                  ? StringManager.connectionProblemHint
                  : StringManager.notificationGone,
            );
          }
          return _Body(line: line);
        },
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({required this.line});

  final SystemMessageLine line;

  @override
  Widget build(BuildContext context) {
    final text = line.content.trim().isNotEmpty ? line.content : line.title;
    final showTitle = line.title.trim().isNotEmpty && line.title != text;
    return SingleChildScrollView(
      padding: EdgeInsets.all(AppSpace.lg.w),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (line.img.trim().isNotEmpty) ...[
            ClipRRect(
              borderRadius: BorderRadius.circular(AppRadius.lg.r),
              child: CacheImageWidget(
                url: line.img,
                width: double.infinity,
                boxFit: BoxFit.cover,
              ),
            ),
            SizedBox(height: AppSpace.lg.h),
          ],
          if (showTitle) ...[
            Text(
              line.title,
              style: context.bodyMedium
                  .size(20)
                  .colorExt(AppRole.textPrimary)
                  .bold,
            ),
            SizedBox(height: AppSpace.sm.h),
          ],
          Text(
            line.created,
            style: context.bodyMedium.colorExt(AppRole.textSecondary),
          ),
          SizedBox(height: AppSpace.lg.h),
          Text(
            text,
            style: context.bodyMedium.size(16).colorExt(AppRole.textPrimary),
          ),
          if (isWebLink(line.url)) ...[
            SizedBox(height: AppSpace.xl.h),
            AppButton(
              label: StringManager.notificationOpenLink,
              onPressed: () => Methods.openUrl(line.url),
            ),
          ],
        ],
      ),
    );
  }
}
