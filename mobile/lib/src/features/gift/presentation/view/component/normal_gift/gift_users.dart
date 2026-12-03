import 'package:general/src/components/utd_stream/user_avatars.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/gift_sheet_colors.dart';
import 'package:general/src/features/gift/domain/gift_transport.dart';

/// The gift sheet's recipient picker.
///
/// Place-independent: WHO can receive, in what order, and whether they sit on a
/// numbered mic seat all come from the [GiftTransport]. The place hands it
/// the occupied seats, a place without an audio seat map hands it the host plus the on-stage
/// guests; the picker itself only knows how to draw a row of avatars.
class GiftUser extends StatefulWidget {
  /// Where this sheet sends to — the only source of the recipient rows.
  final GiftTransport transport;
  final double containerHeight;
  final bool useModernLayout;
  final Color selectedBorderColor;
  final Color labelTextColor;
  final Color seatNumberBackgroundColor;
  final Color seatNumberTextColor;
  final Color allButtonBackgroundColor;
  final Color allButtonTextColor;
  final double allButtonBorderRadius;

  /// The `mico` look of the sheet: round pictures with a pink ring on the chosen ones, a seat pill under each, "All" as a ring at the end.
  final bool micoLayout;

  const GiftUser({
    required this.transport,
    required this.containerHeight,
    required this.useModernLayout,
    required this.selectedBorderColor,
    required this.labelTextColor,
    required this.seatNumberBackgroundColor,
    required this.seatNumberTextColor,
    required this.allButtonBackgroundColor,
    required this.allButtonTextColor,
    required this.allButtonBorderRadius,
    this.micoLayout = false,
    super.key,
  });

  static ValueNotifier<Map<int, SelectedObject>> userSelected =
      ValueNotifier<Map<int, SelectedObject>>({});

  static void clearAll() {
    userSelected.value = {};
  }

  @override
  GiftUserState createState() => GiftUserState();
}

class GiftUserState extends State<GiftUser> {
  /// Profiles fetched for recipients whose avatar the place did not carry.
  final Map<int, String> _profiles = {};
  final Set<int> _pendingFetch = {};

  @override
  void initState() {
    super.initState();
    GiftUser.userSelected.value.clear();
  }

  /// Fills in any recipient profile the place did not carry, cache-first, so a
  /// recipient the place has never rendered still shows a real avatar.
  void _ensureProfiles(List<GiftRecipient> recipients) {
    final missing = <int>[];
    for (final r in recipients) {
      final id = int.tryParse(r.id);
      if (id == null ||
          _profiles.containsKey(id) ||
          _pendingFetch.contains(id)) {
        continue;
      }
      final cached = UserAvatarSources.current.cachedImage(id);
      if (cached != null) {
        _profiles[id] = cached;
      } else {
        missing.add(id);
      }
    }
    if (missing.isEmpty) return;
    _pendingFetch.addAll(missing);
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      final fetched = await UserAvatarSources.current.imagesByIds(missing);
      if (!mounted) return;
      setState(() {
        _profiles
            .addEntries(fetched.entries.map((e) => MapEntry(e.key, e.value)));
        _pendingFetch.removeAll(missing);
      });
    });
  }

  /// One avatar source with a name-initial fallback (never the app logo).
  /// isNotEmpty (not != null) so an empty url does not render the logo.
  String _avatarOf(GiftRecipient user, int userId) {
    final fromAttr = user.avatar;
    if (fromAttr != null && fromAttr.isNotEmpty) return fromAttr;
    return _profiles[userId] ?? '';
  }

  void _toggle(
      Map<int, SelectedObject> selectedMap, int userId, GiftRecipient user) {
    final updated = {...selectedMap};
    if (updated.containsKey(userId)) {
      updated.remove(userId);
    } else {
      updated[userId] = SelectedObject(
        userId: user.id,
        name: user.name,
        selected: true,
      );
    }
    GiftUser.userSelected.value = updated;
  }

  void _toggleAll(List<GiftRecipient> recipients) {
    if (GiftUser.userSelected.value.isEmpty) {
      final all = <int, SelectedObject>{};
      for (final user in recipients) {
        final userId = int.tryParse(user.id) ?? 0;
        all[userId] = SelectedObject(
          userId: user.id,
          name: user.name,
          selected: true,
        );
      }
      GiftUser.userSelected.value = all;
    } else {
      GiftUser.userSelected.value = {};
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: context.paddingAll(AppSpace.xs),
      child: SizedBox(
        height: widget.containerHeight,
        child: ListenableBuilder(
          listenable: widget.transport.recipientsListenable,
          builder: (context, _) {
            final recipients = widget.transport.currentRecipients();
            _ensureProfiles(recipients);
            return ValueListenableBuilder<Map<int, SelectedObject>>(
              valueListenable: GiftUser.userSelected,
              builder: (context, selectedMap, __) =>
                  _buildUserSelection(context, recipients, selectedMap),
            );
          },
        ),
      ),
    );
  }

  Widget _buildUserSelection(
    BuildContext context,
    List<GiftRecipient> sortedUsers,
    Map<int, SelectedObject> selectedMap,
  ) {
    if (widget.micoLayout) return _buildMico(context, sortedUsers, selectedMap);
    if (widget.useModernLayout) {
      return Row(
        children: [
          TextWidget(StringManager.send,
              style: context.bodySmall.colorExt(widget.labelTextColor)),
          AppSpace.xs.wBox,
          Flexible(
            child: SizedBox(
              height: 33.h,
              child: ListView.builder(
                scrollDirection: Axis.horizontal,
                padding: EdgeInsets.zero,
                itemCount: sortedUsers.length,
                itemBuilder: (context, index) {
                  final user = sortedUsers[index];
                  final userId = int.tryParse(user.id) ?? index;
                  final img = _avatarOf(user, userId);
                  final seatNumber = widget.transport.seatOf(user.id);

                  return Padding(
                    padding: const EdgeInsets.only(right: AppSpace.xs),
                    child: InkWell(
                      onTap: () => _toggle(selectedMap, userId, user),
                      child: Stack(
                        alignment: Alignment.center,
                        children: [
                          UserImage(
                            image: img,
                            displayName: user.name,
                            imageSize: 32.w,
                            border: Border.all(
                              color: selectedMap.containsKey(userId)
                                  ? widget.selectedBorderColor
                                  : ColorManager.transparent,
                              width: 2.w,
                            ),
                          ),
                          if (seatNumber != null)
                            Positioned(
                              bottom: 0,
                              right: 0,
                              child: Container(
                                width: 10.w,
                                height: 10.w,
                                decoration: BoxDecoration(
                                  color: AppRole.onDark,
                                  shape: BoxShape.circle,
                                ),
                                alignment: Alignment.center,
                                child: Text(
                                  '$seatNumber',
                                  style: context.bodySmall
                                      .size(8)
                                      .w600
                                      .colorExt(AppRole.textPrimary),
                                ),
                              ),
                            ),
                        ],
                      ),
                    ),
                  );
                },
              ),
            ),
          ),

          // "All" button
          InkWell(
            onTap: () => _toggleAll(sortedUsers),
            child: Container(
              padding: context.paddingAll(AppSpace.xs),
              decoration: BoxDecoration(
                color: widget.allButtonBackgroundColor,
                borderRadius: BorderRadius.circular(AppRadius.full),
              ),
              child: Icon(
                Icons.keyboard_arrow_down_outlined,
                color: AppRole.onDark,
              ),
            ),
          ),
        ],
      );
    }

    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        SizedBox(
          width: 325.w,
          child: ListView.builder(
            shrinkWrap: true,
            scrollDirection: Axis.horizontal,
            padding: EdgeInsets.zero,
            itemCount: sortedUsers.length,
            itemBuilder: (context, index) {
              final user = sortedUsers[index];
              final userId = int.tryParse(user.id) ?? index;
              final img = _avatarOf(user, userId);
              final seatNumber = widget.transport.seatOf(user.id);

              return InkWell(
                onTap: () => _toggle(selectedMap, userId, user),
                child: Stack(
                  children: [
                    UserImage(
                      image: img,
                      displayName: user.name,
                      imageSize: 40.w,
                      border: Border.all(
                        color: selectedMap.containsKey(userId)
                            ? widget.selectedBorderColor
                            : ColorManager.transparent,
                        width: 2.w,
                      ),
                    ),
                    if (seatNumber != null)
                      Positioned(
                        bottom: 2.h,
                        right: 0.w,
                        child: Container(
                          width: 10.w,
                          height: 12.h,
                          decoration: BoxDecoration(
                            color: widget.seatNumberBackgroundColor,
                            shape: BoxShape.circle,
                          ),
                          child: Center(
                            child: Text(
                              '$seatNumber',
                              style: context.bodyMedium
                                  .size(9)
                                  .w600
                                  .colorExt(widget.seatNumberTextColor),
                            ),
                          ),
                        ),
                      )
                  ],
                ),
              );
            },
          ),
        ),
        InkWell(
          onTap: () => _toggleAll(sortedUsers),
          child: Container(
            padding: context.paddingSymmetric(
              horizontal: 15,
              vertical: AppSpace.sm,
            ),
            decoration: BoxDecoration(
              color: widget.allButtonBackgroundColor,
              borderRadius: BorderRadius.circular(widget.allButtonBorderRadius),
            ),
            child: Text(
              StringManager.all.tr(),
              style: context.bodyMedium.colorExt(widget.allButtonTextColor),
            ),
          ),
        ),
      ],
    );
  }
}

const double _micoAvatar = 36;
const double _micoPill = 16;
const double _micoRingGap = 2;

extension on GiftUserState {
  Widget _buildMico(BuildContext context, List<GiftRecipient> users, Map<int, SelectedObject> selectedMap) {
    return Row(
      children: [
        Expanded(
          child: ListView.builder(
            scrollDirection: Axis.horizontal,
            padding: EdgeInsets.zero,
            itemCount: users.length,
            itemBuilder: (context, index) {
              final user = users[index];
              final userId = int.tryParse(user.id) ?? index;
              final chosen = selectedMap.containsKey(userId);
              final seat = widget.transport.seatOf(user.id);
              return InkWell(
                key: ValueKey('gift_mico_recipient_${user.id}'),
                onTap: () => _toggle(selectedMap, userId, user),
                child: Padding(
                  padding: context.paddingSymmetric(horizontal: AppSpace.xs),
                  child: Stack(
                    alignment: Alignment.topCenter,
                    clipBehavior: Clip.none,
                    children: [
                      Container(
                        padding: context.paddingAll(_micoRingGap),
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          border: Border.all(color: chosen ? GiftSheetPaletteScope.of(context).pink : ColorManager.transparent, width: 2.w),
                        ),
                        child: UserImage(image: _avatarOf(user, userId), displayName: user.name, imageSize: _micoAvatar.w),
                      ),
                      if (chosen || seat != null)
                        PositionedDirectional(
                          bottom: -2,
                          child: Container(
                            constraints: BoxConstraints(minWidth: _micoPill.w, minHeight: _micoPill.w),
                            decoration: BoxDecoration(
                              color: chosen ? GiftSheetPaletteScope.of(context).pink : GiftSheetPaletteScope.of(context).ink,
                              borderRadius: AppRadius.full.radius,
                            ),
                            alignment: Alignment.center,
                            child: chosen
                                ? Icon(Icons.person_rounded, size: 12.w, color: GiftSheetPaletteScope.of(context).ink)
                                : Text('$seat', style: context.bodySmall.size(11).w600.colorExt(GiftSheetPaletteScope.of(context).surface)),
                          ),
                        ),
                    ],
                  ),
                ),
              );
            },
          ),
        ),
        InkWell(
          key: const ValueKey('gift_mico_all'),
          onTap: () => _toggleAll(users),
          child: Container(
            width: _micoAvatar.w,
            height: _micoAvatar.w,
            alignment: Alignment.center,
            decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: GiftSheetPaletteScope.of(context).capsule, width: 1.5)),
            child: Text(StringManager.all.tr(), style: context.bodySmall.size(13).colorExt(GiftSheetPaletteScope.of(context).ink)),
          ),
        ),
      ],
    );
  }
}

class SelectedObject extends Equatable {
  final String userId;
  final String name;
  final bool selected;

  const SelectedObject({
    required this.userId,
    required this.name,
    required this.selected,
  });

  @override
  List<Object?> get props => [userId, name, selected];

  SelectedObject copyWith({
    String? userId,
    String? name,
    bool? selected,
  }) {
    return SelectedObject(
      userId: userId ?? this.userId,
      name: name ?? this.name,
      selected: selected ?? this.selected,
    );
  }
}
