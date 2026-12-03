import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/social/friend_requests/friend_requests_service.dart';
import 'package:general/src/features/profile/social/social_strings.dart';

/// The friend requests page: the ones that came to me (accept or decline) and the ones I sent (cancel). Opening it marks what came as seen.
class FriendRequestsScreen extends StatefulWidget {
  const FriendRequestsScreen({super.key});

  @override
  State<FriendRequestsScreen> createState() => _FriendRequestsScreenState();
}

class _FriendRequestsScreenState extends State<FriendRequestsScreen> with SingleTickerProviderStateMixin {
  late final TabController _tabs = TabController(length: 2, vsync: this);
  final FriendRequestsService _service = di<FriendRequestsService>();

  @override
  void initState() {
    super.initState();
    _service.markSeen();
  }

  @override
  void dispose() {
    _tabs.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: SocialStrings.friendRequests.tr(),
      body: Column(
        children: [
          AppTabBar(
            controller: _tabs,
            labels: [SocialStrings.receivedRequests.tr(), SocialStrings.sentRequests.tr()],
          ),
          Expanded(
            child: ListenableBuilder(
              listenable: _tabs,
              builder: (context, _) => _tabs.index == 0
                  ? _RequestsList(key: const ValueKey('received'), service: _service, sent: false)
                  : _RequestsList(key: const ValueKey('sent'), service: _service, sent: true),
            ),
          ),
        ],
      ),
    );
  }
}

class _RequestsList extends StatefulWidget {
  const _RequestsList({super.key, required this.service, required this.sent});

  final FriendRequestsService service;
  final bool sent;

  @override
  State<_RequestsList> createState() => _RequestsListState();
}

class _RequestsListState extends State<_RequestsList> {
  final ScrollController _scroll = ScrollController();
  final List<FriendRequestItem> _items = [];
  RequestState _state = RequestState.loading;
  String? _error;
  int _page = 0;
  int _lastPage = 1;
  bool _paging = false;
  final Set<int> _answering = {};

  @override
  void initState() {
    super.initState();
    _scroll.addListener(_onScroll);
    _load();
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  void _onScroll() {
    if (_scroll.hasClients && _scroll.position.extentAfter < 200) _loadMore();
  }

  Future<void> _load() async {
    setState(() => _state = RequestState.loading);
    _items.clear();
    _page = 0;
    _lastPage = 1;
    await _loadMore();
  }

  Future<void> _loadMore() async {
    if (_paging || _page >= _lastPage) return;
    _paging = true;
    final result = await widget.service.list(sent: widget.sent, page: _page + 1);
    _paging = false;
    if (!mounted) return;
    setState(() {
      if (result.error != null && _items.isEmpty) {
        _error = result.error;
        _state = RequestState.error;
        return;
      }
      _page += 1;
      _lastPage = result.lastPage;
      _items.addAll(result.items);
      _state = RequestState.loaded;
    });
  }

  Future<void> _answer(FriendRequestItem item, String action) async {
    if (!_answering.add(item.id)) return;
    setState(() {});
    final outcome = await widget.service.answer(item.id, action, '${item.user.id}');
    _answering.remove(item.id);
    if (!mounted) return;
    setState(() {});
    if (outcome.ok) {
      setState(() => _items.remove(item));
      if (action == 'accept') AppToast.success(context, SocialStrings.requestAccepted.tr());
    } else {
      AppToast.error(context, outcome.error ?? '');
      _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    return AppAsyncView(
      reqState: _state,
      isBlock: _error,
      title: (widget.sent ? SocialStrings.noSentRequests : SocialStrings.noReceivedRequests).tr(),
      subTitle: (widget.sent ? SocialStrings.noSentRequestsHint : SocialStrings.noReceivedRequestsHint).tr(),
      onTap: _load,
      child: _items.isEmpty
          ? AppEmptyState(
              title: (widget.sent ? SocialStrings.noSentRequests : SocialStrings.noReceivedRequests).tr(),
              message: (widget.sent ? SocialStrings.noSentRequestsHint : SocialStrings.noReceivedRequestsHint).tr(),
            )
          : RefreshIndicatorWidget(
              onRefresh: _load,
              child: ListView.builder(
                controller: _scroll,
                itemCount: _items.length,
                itemBuilder: (context, index) {
                  final item = _items[index];
                  return Column(
                    children: [
                      AppUserRow(
                        name: item.user.name ?? '',
                        image: EndPoints.getImage(item.user.profile?.image ?? ''),
                        onTap: () => Methods().userProfileNavigator(context: context, userId: '${item.user.id}'),
                      ),
                      Padding(
                        padding: EdgeInsetsDirectional.only(start: AppSpace.lg.w, end: AppSpace.lg.w, bottom: AppSpace.md.h),
                        child: Row(
                          children: widget.sent
                              ? [
                                  Expanded(
                                    child: AppButton(
                                      label: SocialStrings.cancelRequest.tr(),
                                      variant: AppButtonVariant.secondary,
                                      size: AppButtonSize.sm,
                                      onPressed: _answering.contains(item.id) ? null : () => _answer(item, 'cancel'),
                                    ),
                                  ),
                                ]
                              : [
                                  Expanded(
                                    child: AppButton(
                                      label: SocialStrings.declineRequest.tr(),
                                      variant: AppButtonVariant.secondary,
                                      size: AppButtonSize.sm,
                                      onPressed: _answering.contains(item.id) ? null : () => _answer(item, 'decline'),
                                    ),
                                  ),
                                  SizedBox(width: AppSpace.sm.w),
                                  Expanded(
                                    child: AppButton(
                                      label: SocialStrings.acceptRequest.tr(),
                                      size: AppButtonSize.sm,
                                      onPressed: _answering.contains(item.id) ? null : () => _answer(item, 'accept'),
                                    ),
                                  ),
                                ],
                        ),
                      ),
                    ],
                  );
                },
              ),
            ),
    );
  }
}
