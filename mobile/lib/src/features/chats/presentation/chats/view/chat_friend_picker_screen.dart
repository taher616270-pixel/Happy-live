import 'dart:async';

import 'package:general/src/features/chats/chat_name_look.dart';
import 'package:general/src/features/chats/common/messages_parameter.dart';
import 'package:general/src/features/chats/chats_routes.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/features/chats/chats.dart';
import 'package:general/src/features/chats/data/contact_discovery_service.dart';
import 'package:general/src/features/chats/data/contacts_cache.dart';
import 'package:general/src/features/chats/data/invite_share.dart';
import 'package:general/src/features/user_search/domain/search_parameter.dart';
import 'package:general/src/features/user_search/domain/use_case/search_use_case.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'widgets/chats_search_bar.dart';
import 'widgets/contacts_loading_widget.dart';

class ChatFriendPickerScreen extends StatefulWidget {
  const ChatFriendPickerScreen({super.key});

  @override
  State<ChatFriendPickerScreen> createState() => _ChatFriendPickerScreenState();
}

class _ChatFriendPickerScreenState extends State<ChatFriendPickerScreen> {
  late final TextEditingController _searchCtrl;
  String _query = '';

  Timer? _othersDebounce;
  int _othersToken = 0;
  bool _othersLoading = false;
  bool _othersFailed = false;
  List<UserEntity> _others = const [];

  late final ContactsCache _cache;
  bool _contactsRequested = false;
  bool _contactsLoading = false;
  bool _contactsPermissionDenied = false;
  bool _contactsError = false;
  ContactsFailure _contactsFailure = ContactsFailure.unknown;
  double _contactsProgress = 0;
  ContactDiscoveryResult? _contactsResult;

  @override
  void initState() {
    super.initState();
    _searchCtrl = TextEditingController();
    _cache = ContactsCache(di<ContactDiscoveryService>());
    if (!const PeopleSource('social.friends').loaded) {
      const PeopleSource('social.friends').load(showLoading: true);
    }
  }

  @override
  void dispose() {
    _othersDebounce?.cancel();
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _reloadFriends() async {
    const PeopleSource('social.friends').load(showLoading: true);
    if (_contactsRequested) {
      await _discoverContacts(forceRefresh: true);
    }
  }

  Future<void> _discoverContacts({bool forceRefresh = false}) async {
    setState(() {
      _contactsRequested = true;
      _contactsPermissionDenied = false;
      _contactsError = false;
    });

    if (!forceRefresh) {
      final cached = _cache.readCached();
      if (cached != null) {
        setState(() {
          _contactsResult = cached;
          _contactsLoading = false;
        });
        if (!_cache.isStale()) return;
        try {
          final fresh = await _cache.refresh();
          if (!mounted) return;
          setState(() => _contactsResult = fresh);
        } catch (_) {}
        return;
      }
    }

    setState(() {
      _contactsLoading = true;
      _contactsProgress = 0;
    });
    try {
      final result = await _cache.refresh(onProgress: (p) {
        if (mounted) setState(() => _contactsProgress = p);
      });
      if (!mounted) return;
      setState(() {
        _contactsResult = result;
        _contactsLoading = false;
      });
    } on ContactsPermissionDenied {
      if (!mounted) return;
      setState(() {
        _contactsPermissionDenied = true;
        _contactsLoading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _contactsError = true;
        _contactsFailure = e is ContactsDiscoveryException ? e.failure : ContactsFailure.unknown;
        _contactsLoading = false;
      });
    }
  }

  void _openFriendChat(UserEntity u) {
    Navigator.pushReplacementNamed(
      context,
      ChatsRoutes.messages,
      arguments: MessagesParameter(
        hasColorName: chatHasColoredName(u.extras),
        name: chatPersonName(u),
        image: u.profile?.image ?? '',
        userId: '${u.id}',
      ),
    );
  }

  void _openFriendProfile(UserEntity u) {
    Methods().userProfileNavigator(context: context, userId: '${u.id}');
  }

  void _openContactChat(DiscoveredContact c) {
    Navigator.pushReplacementNamed(
      context,
      ChatsRoutes.messages,
      arguments: MessagesParameter(
        hasColorName: false,
        name: c.name,
        image: c.avatar,
        userId: '${c.userId}',
      ),
    );
  }

  Future<void> _invite(UnregisteredContact c) {
    return InviteShare.shareInvite(
      context,
      inviterUserId: '${MyDataModel.getInstance().id ?? ''}',
      contactName: c.name,
    );
  }

  void _searchOthers(String value) {
    _othersDebounce?.cancel();
    final query = value.trim();
    final token = ++_othersToken;
    if (query.length < 2) {
      setState(() {
        _others = const [];
        _othersLoading = false;
        _othersFailed = false;
      });
      return;
    }
    setState(() {
      _othersLoading = true;
      _othersFailed = false;
    });
    _othersDebounce = Timer(const Duration(milliseconds: 350), () async {
      final result = await di<SearchUseCase>()(SearchParameter(keyWord: query));
      if (!mounted || token != _othersToken) return;
      setState(() {
        _othersFailed = result.isLeft();
        _others = result.fold((_) => const <UserEntity>[], (r) => r.data?.users ?? const <UserEntity>[]);
        _othersLoading = false;
      });
    });
  }

  bool _matches(String haystack) {
    if (_query.isEmpty) return true;
    return haystack.toLowerCase().contains(_query.toLowerCase());
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      backgroundColor: ColorManager.scaffoldBg,
      title: ChatStrings.newChat.tr(),
      body: Column(
        children: [
          Padding(
            padding: context.paddingSymmetric(horizontal: AppSpace.md, vertical: AppSpace.sm),
            child: ChatsSearchBar(
              controller: _searchCtrl,
              onChanged: (v) {
                setState(() => _query = v);
                _searchOthers(v);
              },
            ),
          ),
          Expanded(
            child: ValueListenableBuilder<PeopleFeed>(
              valueListenable: const PeopleSource('social.friends').feed,
              builder: (context, feed, _) => _body(context, feed),
            ),
          ),
        ],
      ),
    );
  }

  Widget _body(BuildContext context, PeopleFeed state) {
    if (state.people.isEmpty && state.request.isLoading) {
      return const ContactsLoadingWidget();
    }

    if (state.people.isEmpty && state.request.isError) {
      return _emptyState(
        icon: Icons.error_outline,
        title: ChatStrings.friendsFetchError,
        actionLabel: ChatStrings.tryAgain,
        onAction: _reloadFriends,
      );
    }

    final friends =
        state.people.where((u) => _matches(chatPersonName(u))).toList();

    final myId = MyDataModel.getInstance().id;
    final friendIds = state.people.map((u) => u.id).toSet();
    final others = _query.trim().length < 2
        ? const <UserEntity>[]
        : _others.where((u) => u.id != myId && !friendIds.contains(u.id)).toList();

    final registered = (_contactsResult?.registered ?? const [])
        .where((c) => _matches(c.name))
        .toList();
    final unregistered = (_contactsResult?.unregistered ?? const [])
        .where((c) => _matches(c.name) || _matches(c.phone))
        .toList();

    final rows = <_PickerRow>[];

    if (friends.isNotEmpty) {
      rows.add(_SectionHeaderRow(ChatStrings.friendsOnApp));
      rows.addAll(friends.map(_FriendRow.new));
    } else if (_query.isEmpty) {
      rows.add(const _EmptyFriendsRow());
    }

    if (others.isNotEmpty) {
      rows.add(_SectionHeaderRow(ChatStrings.peopleOnApp));
      rows.addAll(others.map(_FriendRow.new));
    } else if (_othersLoading) {
      rows.add(const _OthersLoadingRow());
    } else if (_othersFailed && _query.trim().length >= 2) {
      rows.add(const _OthersErrorRow());
    }

    rows.add(const _ContactsToggleRow());
    if (_contactsLoading) {
      rows.add(const _ContactsLoadingRow());
    }
    if (_contactsRequested && !_contactsLoading && (_contactsPermissionDenied || _contactsError)) {
      rows.add(const _ContactsErrorRow());
    }
    if (_contactsRequested) {
      if (registered.isNotEmpty) {
        rows.add(_SectionHeaderRow(ChatStrings.contactsOnApp));
        rows.addAll(registered.map(_RegisteredRow.new));
      }
      if (unregistered.isNotEmpty) {
        rows.add(_SectionHeaderRow(ChatStrings.inviteFriendsToApp));
        rows.addAll(unregistered.map(_InviteRow.new));
      }
    }

    if (friends.isEmpty && others.isEmpty && registered.isEmpty && unregistered.isEmpty &&
        _query.isNotEmpty && !_contactsLoading && !_othersLoading && !_othersFailed) {
      return _emptyState(
        icon: Icons.search_off,
        title: ChatStrings.noContactsMatch,
      );
    }

    return RefreshIndicator(
      color: AppRole.accentText,
      onRefresh: _reloadFriends,
      child: ListView.separated(
        padding: context.paddingSymmetric(vertical: AppSpace.sm),
        itemCount: rows.length,
        separatorBuilder: (_, i) {
          final row = rows[i];
          if (row is _SectionHeaderRow ||
              row is _ContactsToggleRow ||
              row is _ContactsErrorRow ||
              row is _OthersLoadingRow ||
              row is _OthersErrorRow ||
              row is _EmptyFriendsRow) {
            return const SizedBox.shrink();
          }
          return AppDivider(
            color: AppRole.border,
            indent: 75,
          );
        },
        itemBuilder: (_, i) => _row(rows[i]),
      ),
    );
  }

  Widget _row(_PickerRow row) {
    if (row is _SectionHeaderRow) return _sectionHeader(row.title);
    if (row is _EmptyFriendsRow) return _emptyFriendsInline();
    if (row is _ContactsToggleRow) return _contactsToggle();
    if (row is _ContactsLoadingRow) return ContactsProgressBar(progress: _contactsProgress);
    if (row is _ContactsErrorRow) return _contactsErrorInline();
    if (row is _OthersLoadingRow) return Padding(padding: context.paddingSymmetric(vertical: AppSpace.lg), child: const Center(child: AppLoading(size: 24)));
    if (row is _OthersErrorRow) return _othersErrorInline();
    if (row is _FriendRow) return _friendTile(row.user);
    if (row is _RegisteredRow) return _registeredTile(row.contact);
    if (row is _InviteRow) return _inviteTile(row.contact);
    return const SizedBox.shrink();
  }

  Widget _sectionHeader(String title) {
    return Padding(
      padding: context.paddingOnly(start: AppSpace.lg, top: AppSpace.md, bottom: AppSpace.xs),
      child: TextWidget(
        title,
        isTranslate: false,
        style: context.bodyMedium.w600.colorExt(ColorManager.textPrimary),
      ),
    );
  }

  Widget _emptyFriendsInline() {
    return Padding(
      padding: context.paddingSymmetric(horizontal: AppSpace.xxxl, vertical: AppSpace.xxl),
      child: Column(
        children: [
          Icon(Icons.people_outline,
              size: 48.h, color: AppRole.textSecondary),
          AppSpace.md.hBox,
          TextWidget(
            ChatStrings.noFriendsYet,
            isTranslate: false,
            textAlign: TextAlign.center,
            style: context.bodyLarge.colorExt(ColorManager.secondaryText),
          ),
        ],
      ),
    );
  }

  Widget _friendTile(UserEntity u) {
    final name = chatPersonName(u);
    return InkWell(
      onTap: () => _openFriendProfile(u),
      child: Padding(
        padding: context.paddingSymmetric(horizontal: AppSpace.lg, vertical: AppSpace.sm),
        child: Row(
          children: [
            UserImage(
              borderRadius: AppRadius.full.radius,
              imageSize: 46.h,
              image: (u.profile?.image ?? '').isEmpty
                  ? ''
                  : EndPoints.getImage(u.profile?.image ?? ''),
              displayName: name,
            ),
            AppSpace.md.wBox,
            Expanded(
              child: TextWidget(
                name,
                isTranslate: false,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style:
                    context.bodyLarge.colorExt(ColorManager.textPrimary).w500,
              ),
            ),
            AppIconButton(
              semanticLabel: ChatStrings.messageAction.tr(),
              onPressed: () => _openFriendChat(u),
              icon: Icons.chat_bubble_outline,
              color: AppRole.accentText,
            ),
          ],
        ),
      ),
    );
  }

  Widget _contactsToggle() {
    return InkWell(
      onTap: _contactsRequested ? null : _discoverContacts,
      child: Padding(
        padding: context.paddingSymmetric(horizontal: AppSpace.lg, vertical: AppSpace.md),
        child: Row(
          children: [
            Container(
              padding: context.paddingAll(AppSpace.sm),
              decoration: BoxDecoration(
                color: AppRole.accent.withValues(alpha: 0.12),
                shape: BoxShape.circle,
              ),
              child: Icon(Icons.contacts_outlined,
                  color: AppRole.accentText, size: 20.h),
            ),
            AppSpace.md.wBox,
            Expanded(
              child: TextWidget(
                ChatStrings.inviteFromContacts,
                isTranslate: false,
                style:
                    context.bodyLarge.colorExt(ColorManager.textPrimary).w500,
              ),
            ),
            if (!_contactsRequested)
              Icon(Icons.chevron_right,
                  color: AppRole.textSecondary, size: 22.h),
          ],
        ),
      ),
    );
  }

  Widget _othersErrorInline() {
    return Padding(
      padding: context.paddingSymmetric(horizontal: AppSpace.xxl, vertical: AppSpace.lg),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          TextWidget(
            ChatStrings.searchFailed,
            isTranslate: false,
            textAlign: TextAlign.center,
            style: context.bodyMedium.colorExt(AppRole.textSecondary),
          ),
          AppSpace.md.hBox,
          AppButton(label: ChatStrings.tryAgain, variant: AppButtonVariant.secondary, onPressed: () => _searchOthers(_query)),
        ],
      ),
    );
  }

  Widget _contactsErrorInline() {
    final reason = _contactsPermissionDenied
        ? ChatStrings.contactsPermissionDenied
        : switch (_contactsFailure) {
            ContactsFailure.timeout => ChatStrings.contactsTimeout,
            ContactsFailure.offline => ChatStrings.contactsOffline,
            ContactsFailure.server => ChatStrings.contactsServerError,
            ContactsFailure.unknown => ChatStrings.contactsFetchError,
          };
    return Padding(
      padding: context.paddingSymmetric(horizontal: AppSpace.xxl, vertical: AppSpace.lg),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          TextWidget(
            reason,
            isTranslate: false,
            textAlign: TextAlign.center,
            style: context.bodyMedium.colorExt(AppRole.textSecondary),
          ),
          AppSpace.md.hBox,
          AppButton(label: ChatStrings.chatTryAgain.tr(), variant: AppButtonVariant.secondary, onPressed: _discoverContacts),
        ],
      ),
    );
  }

  Widget _registeredTile(DiscoveredContact c) {
    return InkWell(
      onTap: () => _openContactChat(c),
      child: Padding(
        padding: context.paddingSymmetric(horizontal: AppSpace.lg, vertical: AppSpace.sm),
        child: Row(
          children: [
            UserImage(
              borderRadius: AppRadius.full.radius,
              imageSize: 46.h,
              image: c.avatar.isEmpty ? '' : EndPoints.getImage(c.avatar),
              displayName: c.name,
            ),
            AppSpace.md.wBox,
            Expanded(
              child: TextWidget(
                c.name,
                isTranslate: false,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style:
                    context.bodyLarge.colorExt(ColorManager.textPrimary).w500,
              ),
            ),
            AppIconButton(
              semanticLabel: ChatStrings.messageAction.tr(),
              onPressed: () => _openContactChat(c),
              icon: Icons.chat_bubble_outline,
              color: AppRole.accentText,
            ),
          ],
        ),
      ),
    );
  }

  Widget _inviteTile(UnregisteredContact c) {
    return Padding(
      padding: context.paddingSymmetric(horizontal: AppSpace.lg, vertical: AppSpace.sm),
      child: Row(
        children: [
          SizedBox(
            width: 46.h,
            height: 46.h,
            child: InitialsAvatar(name: c.name, size: 46.h),
          ),
          AppSpace.md.wBox,
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                TextWidget(
                  c.name,
                  isTranslate: false,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: context.bodyLarge
                      .colorExt(ColorManager.textPrimary)
                      .w500,
                ),
                if (c.phone.isNotEmpty)
                  TextWidget(
                    c.phone,
                    isTranslate: false,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: context.bodySmall
                        .colorExt(ColorManager.secondaryText),
                  ),
              ],
            ),
          ),
          AppSpace.sm.wBox,
          InkWell(
            onTap: () => _invite(c),
            borderRadius: AppRadius.lg.radius,
            child: Container(
              padding: context.paddingSymmetric(horizontal: AppSpace.lg, vertical: AppSpace.sm),
              decoration: BoxDecoration(
                color: AppRole.accent,
                borderRadius: AppRadius.lg.radius,
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(Icons.person_add_alt_1,
                      size: 16.h, color: AppRole.onAccent),
                  AppSpace.xs.wBox,
                  TextWidget(
                    ChatStrings.invite,
                    isTranslate: false,
                    style: context.bodyMedium
                        .colorExt(AppRole.onAccent)
                        .w600,
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _emptyState({
    required IconData icon,
    required String title,
    String? actionLabel,
    VoidCallback? onAction,
  }) {
    return Center(
      child: Padding(
        padding: context.paddingSymmetric(horizontal: AppSpace.xxxl),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 56.h, color: AppRole.textSecondary),
            AppSpace.md.hBox,
            TextWidget(
              title,
              isTranslate: false,
              textAlign: TextAlign.center,
              style: context.bodyLarge.colorExt(ColorManager.secondaryText),
            ),
            if (actionLabel != null && onAction != null) ...[
              AppSpace.md.hBox,
              AppButton(
                label: actionLabel.tr(),
                onPressed: onAction,
                expand: false,
              ),
            ],
          ],
        ),
      ),
    );
  }
}

sealed class _PickerRow {
  const _PickerRow();
}

class _SectionHeaderRow extends _PickerRow {
  const _SectionHeaderRow(this.title);
  final String title;
}

class _EmptyFriendsRow extends _PickerRow {
  const _EmptyFriendsRow();
}

class _ContactsToggleRow extends _PickerRow {
  const _ContactsToggleRow();
}

class _ContactsLoadingRow extends _PickerRow {
  const _ContactsLoadingRow();
}

class _OthersLoadingRow extends _PickerRow {
  const _OthersLoadingRow();
}

class _OthersErrorRow extends _PickerRow {
  const _OthersErrorRow();
}

class _ContactsErrorRow extends _PickerRow {
  const _ContactsErrorRow();
}

class _FriendRow extends _PickerRow {
  const _FriendRow(this.user);
  final UserEntity user;
}

class _RegisteredRow extends _PickerRow {
  const _RegisteredRow(this.contact);
  final DiscoveredContact contact;
}

class _InviteRow extends _PickerRow {
  const _InviteRow(this.contact);
  final UnregisteredContact contact;
}
