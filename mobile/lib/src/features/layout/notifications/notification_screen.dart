import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/notifications/system_message_tile.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';


/// The place whose entries draw a kind of message of the notifications page (see [NotificationScreen]).
const String notificationCardPlace = 'notifications.card';

class NotificationScreen extends StatefulWidget {
  const NotificationScreen({super.key, this.openId});

  /// A tapped push names its notification: its details open over the list.
  final int? openId;

  @override
  State<NotificationScreen> createState() => _NotificationScreenState();
}

class _NotificationScreenState extends State<NotificationScreen> {
  final ScrollController _scrollController = ScrollController();
  late final SystemMessagesSource _source = SystemMessagesSources.current;
  int _shownFailure = 0;

  /// A "mark all read" that failed says so once; the list stays as it was.
  void _tellFailure() {
    final failure = _source.snapshot.value.failure;
    if (failure == null || failure.seq <= _shownFailure || !mounted) return;
    _shownFailure = failure.seq;
    AppToast.error(context, failure.message);
  }

  @override
  void initState() {
    _source.snapshot.addListener(_tellFailure);
    _shownFailure = _source.snapshot.value.failure?.seq ?? 0;
    // Always fetched again on entry; a list already drawn stays under the refresh.
    SystemMessagesSources.current.load(
        showLoading: !SystemMessagesSources.current.snapshot.value.state.isLoaded);

    _scrollController.addListener(() {
      if (_scrollController.position.pixels ==
          _scrollController.position.maxScrollExtent) {
        SystemMessagesSources.current.loadMore();
      }
    });

    super.initState();
    final id = widget.openId;
    if (id != null && id != 0) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) openSystemMessage(context, id: id);
      });
    }
  }

  @override
  void dispose() {
    _source.snapshot.removeListener(_tellFailure);
    _scrollController.dispose();
    super.dispose();
  }

  /// The end of the list when the next page failed to load: it says so and asks again, so the end is not taken for the last page.
  Widget _retryRow() => Padding(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
        child: Column(
          key: const ValueKey('notifications_load_more_failed'),
          mainAxisSize: MainAxisSize.min,
          children: [
            TextWidget(
              StringManager.someThingWrong,
              textAlign: TextAlign.center,
              style: context.bodyMedium.colorExt(AppRole.textSecondary),
            ),
            SizedBox(height: AppSpace.sm.h),
            AppButton(
              label: StringManager.tryAgain.tr(),
              variant: AppButtonVariant.ghost,
              onPressed: SystemMessagesSources.current.loadMore,
            ),
          ],
        ),
      );

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: StringManager.notificationInbox.tr(),
      actions: [
        AppIconButton(
          semanticLabel: StringManager.notificationMarkAllRead.tr(),
          icon: Icons.done_all,
          onPressed: SystemMessagesSources.current.markAllRead,
        ),
      ],
      body: Column(
        children: [
          Expanded(
            child: ValueListenableBuilder<SystemMessagesSnapshot>(
                valueListenable: SystemMessagesSources.current.snapshot,
                builder: (BuildContext context, SystemMessagesSnapshot state, _) {
                  return AppAsyncView(
                    reqState: state.state,
                    title: StringManager.noAlerts.tr(),
                    subTitle: StringManager.emptyNotifications.tr(),
                    onTap: () => SystemMessagesSources.current.load(showLoading: false),
                    child: RefreshIndicator(
                      onRefresh: () async =>
                          SystemMessagesSources.current.load(showLoading: false),
                      child: ListView.builder(
                      controller: _scrollController,
                      padding: const EdgeInsets.only(
                        top: 5,
                        bottom: 3,
                      ),
                      itemBuilder: (context, index) {
                        if (index == state.lines.length) return _retryRow();
                        final line = state.lines[index];
                        // A feature draws its own kinds of message: its `builder` answers a widget, or null to leave the line to the next.
                        for (final entry in Places.entries(notificationCardPlace)) {
                          final custom = entry
                              .get<Widget? Function(BuildContext, SystemMessageLine)>('builder')
                              ?.call(context, line);
                          if (custom != null) return custom;
                        }
                        if (line.isShown) {
                          return systemMessageTile(
                            line,
                            onTap: () => openSystemMessage(context, line: line),
                          );
                        }
                        return const SizedBox();
                      },
                      physics: const AlwaysScrollableScrollPhysics(),
                      itemCount: state.lines.length + (state.loadMoreFailed ? 1 : 0),
                    ),
                    ),
                  );
                }),
          ),
        ],
      ),
    );
  }
}
