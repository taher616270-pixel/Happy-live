import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/social/presentation/social_service.dart';
import 'package:general/src/features/profile/social/social_strings.dart';

/// The people I blocked (the app has one block and the profile owns it): each row has an "Unblock" button. A failed load says so
/// (with a retry) and is never drawn as "nobody is blocked".
class BlockedListScreen extends StatefulWidget {
  const BlockedListScreen({super.key});

  @override
  State<BlockedListScreen> createState() => _BlockedListScreenState();
}

class _BlockedListScreenState extends State<BlockedListScreen> {
  final SocialService _social = di<SocialService>();
  List<UserEntity> _users = const [];
  RequestState _state = RequestState.loading;
  String? _error;
  final Set<int> _lifting = {};

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load({bool showLoading = true}) async {
    final holdsList = _state == RequestState.loaded && _users.isNotEmpty;
    if (showLoading && !holdsList) setState(() => _state = RequestState.loading);
    final result = await _social.blocked();
    if (!mounted) return;
    if (result.error != null && holdsList) {
      // a pull-down that fails keeps the people on screen and says so
      AppToast.error(context, result.error!);
      return;
    }
    setState(() {
      if (result.error != null) {
        _error = result.error;
        _state = RequestState.error;
      } else {
        _error = null;
        _users = result.users;
        _state = RequestState.loaded;
      }
    });
  }

  Future<void> _unblock(UserEntity user) async {
    final id = user.id;
    if (id == null || !_lifting.add(id)) return;
    setState(() {});
    final result = await _social.unblock('$id');
    _lifting.remove(id);
    if (!mounted) return;
    if (result.error != null) {
      setState(() {});
      AppToast.error(context, result.error!);
      return;
    }
    setState(() => _users = [for (final u in _users) if (u.id != id) u]);
    _social.personUnblocked();
    if (result.message.isNotEmpty) AppToast.success(context, result.message);
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: SocialStrings.blockedList.tr(),
      body: AppAsyncView(
        reqState: _state,
        isBlock: _error,
        title: SocialStrings.noBlocked.tr(),
        subTitle: SocialStrings.noBlockedHint.tr(),
        onTap: _load,
        child: _users.isEmpty
            ? AppEmptyState(title: SocialStrings.noBlocked.tr(), message: SocialStrings.noBlockedHint.tr())
            : RefreshIndicatorWidget(
                onRefresh: () => _load(showLoading: false),
                child: ListView.builder(
                  physics: const AlwaysScrollableScrollPhysics(),
                  itemCount: _users.length,
                  itemBuilder: (context, index) {
                    final user = _users[index];
                    return AppUserRow(
                      name: user.name ?? '',
                      image: EndPoints.getImage(user.profile?.image ?? ''),
                      trailing: AppButton(
                        label: SocialStrings.unblock.tr(),
                        variant: AppButtonVariant.secondary,
                        size: AppButtonSize.sm,
                        expand: false,
                        onPressed: _lifting.contains(user.id) ? null : () => _unblock(user),
                      ),
                    );
                  },
                ),
              ),
      ),
    );
  }
}
