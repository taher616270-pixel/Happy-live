import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/me_looks/me_assets.dart';
import 'package:general/src/features/profile/me_looks/me_strings.dart';
import 'package:general/src/features/profile/me_looks/nuo/nuo_first_charge.dart';
import 'package:general/src/features/profile/me_looks/nuo/nuo_spec.dart';
import 'package:general/src/features/profile/me_looks/palette/palette_me_spec.dart';
import 'package:general/src/features/profile/profile_me_looks.dart';
import 'package:general/src/features/profile/profile_reads.dart';
import 'package:general/src/features/auth/auth.dart';

/// The wallet as a wide card: the wallet's name and the coins balance, read live from the wallet's place; a tap opens the wallet. Drawn while the wallet registers its row.
/// The "first charge" badge is drawn only when the wallet says the user has not charged yet (that port is not there yet: no badge).
class NuoMeWallet extends StatelessWidget {
  const NuoMeWallet({super.key});

  @override
  Widget build(BuildContext context) {
    if (nuoEntry('wallet') == null) return const SizedBox.shrink();
    final c = paletteMeColors();
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: NuoSizes.side.w),
      child: InkWell(
        onTap: () => Places.call('wallet.open', {'context': context}),
        borderRadius: BorderRadius.circular(NuoSizes.radius.r),
        child: Stack(
          clipBehavior: Clip.none,
          children: [
            _CardArt(
              key: const ValueKey('nuo_me_wallet'),
              asset: MeAssets.nuoWalletCard,
              aspect: 1035 / 218,
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Text(MeStrings.myWallet.tr(), maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.onAccent, fontSize: NuoSizes.name.sp, fontWeight: FontWeight.w800)),
                  ValueListenableBuilder<Map<String, Object?>?>(
                    valueListenable: PlaceValue.listenable<Map<String, Object?>>('wallet.balance', 'snapshot'),
                    builder:
                        (context, snapshot, _) => Text(
                          AppNum.toInt64(snapshot?['coins']).toString(),
                          key: const ValueKey('nuo_me_coins'),
                          style: TextStyle(color: c.onAccent, fontSize: NuoSizes.statNumber.sp, fontWeight: FontWeight.w800),
                        ),
                  ),
                ],
              ),
            ),
            PositionedDirectional(end: NuoSizes.side.w, top: -NuoSizes.bubble.h * 0.5, child: const NuoFirstChargeBubble()),
          ],
        ),
      ),
    );
  }
}

/// VIP and the wealth level side by side, the text at the start and the art (the lion, the shield) over the sun at the end. A user with a VIP sees their own badge; without one
/// the card says "Not obtained" and the lion is dimmed, and a tap goes to buy it (the VIP page). The wealth card shows the level plate of the user, or "LV.0" with the shield.
/// Each card is drawn while its feature registers its row.
class NuoMePair extends StatelessWidget {
  const NuoMePair({super.key, required this.data});

  final MyDataEntity data;

  @override
  Widget build(BuildContext context) {
    final c = paletteMeColors();
    final own = data.extras;
    final vip = nuoEntry('vip');
    final levels = nuoEntry('levels');
    final look = ProfileNameLook.of(own);
    final hasVip = look.exists && look.grade != 0 && look.emblem.isNotEmpty;
    final plate = ProfileTiers.of(own).senderPlate;
    Widget text(String t, {double size = NuoSizes.rowText}) =>
        FittedBox(
          fit: BoxFit.scaleDown,
          alignment: AlignmentDirectional.centerStart,
          child: Text(t, maxLines: 1, style: TextStyle(color: c.onHeader, fontSize: size.sp, fontWeight: FontWeight.w800)),
        );
    Widget card(ProfileMenuEntry e, Key key, String asset, Widget title, Widget sub, Widget art) => Expanded(
      child: InkWell(
        onTap: () => e.onTap(context),
        borderRadius: BorderRadius.circular(NuoSizes.radius.r),
        child: _CardArt(
          key: key,
          asset: asset,
          aspect: 506 / 203,
          atStart: true,
          art: art,
          child: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.start, children: [title, SizedBox(height: AppSpace.xs.h), sub]),
        ),
      ),
    );
    final cards = [
      if (vip != null && vip.visible?.call(context) != false)
        card(
          vip,
          const ValueKey('nuo_me_vip'),
          MeAssets.nuoVipCard,
          text(vip.titleKey.tr(), size: NuoSizes.name),
          hasVip
              ? const SizedBox.shrink()
              : FittedBox(
                  fit: BoxFit.scaleDown,
                  alignment: AlignmentDirectional.centerStart,
                  child: Text(MeStrings.notObtained.tr(), key: const ValueKey('nuo_me_vip_off'), maxLines: 1, style: TextStyle(color: c.onHeader, fontSize: NuoSizes.rowText.sp)),
                ),
          _CardArtSlot(
            key: const ValueKey('nuo_me_vip_art'),
            asset: MeAssets.nuoVipLion,
            dimmed: !hasVip,
            own: hasVip ? PlaceView('vip.badge', args: {'image': look.emblem, 'height': NuoSizes.pairHeight.h * 0.6}) : null,
          ),
        ),
      if (levels != null && levels.visible?.call(context) != false)
        card(
          levels,
          const ValueKey('nuo_me_levels'),
          MeAssets.nuoWealthCard,
          text(MeStrings.wealthLevel.tr(), size: NuoSizes.rowText),
          plate.isEmpty
              ? FittedBox(
                  fit: BoxFit.scaleDown,
                  alignment: AlignmentDirectional.centerStart,
                  child: Text(MeStrings.levelShort.tr(namedArgs: {'level': '0'}), key: const ValueKey('nuo_me_level_zero'), maxLines: 1, style: TextStyle(color: c.onHeader, fontSize: NuoSizes.name.sp, fontWeight: FontWeight.w800)),
                )
              : const SizedBox.shrink(),
          _CardArtSlot(
            key: const ValueKey('nuo_me_wealth_art'),
            asset: MeAssets.nuoWealthShield,
            own: plate.isEmpty ? null : PlaceView('levels.badge', args: {'image': plate, 'height': NuoSizes.pairHeight.h * 0.6, 'width': NuoSizes.art.w}),
          ),
        ),
    ];
    if (cards.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: EdgeInsetsDirectional.only(start: NuoSizes.side.w, top: NuoSizes.gap.h, end: NuoSizes.side.w),
      child: Row(
        children: [
          for (var i = 0; i < cards.length; i++) ...[if (i > 0) SizedBox(width: NuoSizes.gap.w), cards[i]],
        ],
      ),
    );
  }
}

/// The rows in white cards, in the order of Naddy Star: one card with the honour medals, the customisation centre (our bag), the store and every other registered row; then a card
/// with the tasks; Settings last in a card of its own. The daily check-in is the icon of the header, the wallet, VIP and the levels are the cards above. A row nobody registered is
/// not drawn.
class NuoMeRows extends StatelessWidget {
  const NuoMeRows({super.key});

  static const List<String> _first = ['medals', 'bag', 'mall'];
  static const List<String> _second = ['daily_tasks'];
  static const Set<String> _elsewhere = {'wallet', 'vip', 'levels', 'daily_prize'};

  /// Naddy Star's own pictures for the rows it has; the panel's upload of the row's icon wins over them, and a row with none draws its own icon.
  Widget _icon(ProfileMenuEntry e) {
    final picture = MeAssets.naddyRows[e.id];
    if (picture == null) return Builder(builder: e.panelIconIn(ProfileMeSkins.nuo));
    return AppFeatureIcon(iconKey: e.iconKey, fallbackAsset: picture, size: NuoSizes.icon.sp);
  }

  @override
  Widget build(BuildContext context) {
    final c = paletteMeColors();
    final all = [
      for (final e in profileMenuEntries.visible())
        if (e.placement == ProfileMenuPlacement.menu && !_elsewhere.contains(e.id) && e.spotIn(ProfileMeSkins.nuo) != ProfileMenuSpot.hidden && e.visible?.call(context) != false) e,
    ];
    List<ProfileMenuEntry> pick(List<String> ids) => [for (final id in ids) ...all.where((e) => e.id == id)];
    final main = [
      ...pick(_first),
      for (final e in all)
        if (!_first.contains(e.id) && !_second.contains(e.id)) e,
    ];
    final tasks = pick(_second);
    Widget row({required Widget icon, required String label, required VoidCallback onTap, required Key key}) => InkWell(
      key: key,
      onTap: onTap,
      child: SizedBox(
        height: NuoSizes.rowHeight.h,
        child: Padding(
          padding: EdgeInsets.symmetric(horizontal: NuoSizes.side.w),
          child: Row(
            children: [
              SizedBox.square(dimension: NuoSizes.icon.sp, child: icon),
              SizedBox(width: NuoSizes.gap.w),
              Expanded(child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.ink, fontSize: NuoSizes.rowText.sp))),
              Icon(Icons.chevron_right, color: c.inkMuted, size: 24.sp),
            ],
          ),
        ),
      ),
    );
    Widget group(List<Widget> rows) =>
        rows.isEmpty
            ? const SizedBox.shrink()
            : Padding(
              padding: EdgeInsetsDirectional.only(start: NuoSizes.side.w, top: NuoSizes.gap.h, end: NuoSizes.side.w),
              child: DecoratedBox(decoration: BoxDecoration(color: c.card, borderRadius: BorderRadius.circular(NuoSizes.radius.r)), child: Column(children: rows)),
            );
    Widget entryRow(ProfileMenuEntry e) => row(key: ValueKey('nuo_me_row_${e.id}'), icon: _icon(e), label: e.titleIn(ProfileMeSkins.nuo).tr(), onTap: () => e.onTap(context));
    return Column(
      children: [
        group([for (final e in main) entryRow(e)]),
        group([for (final e in tasks) entryRow(e)]),
        group([
          row(
            key: const ValueKey('nuo_me_row_settings'),
            icon: Icon(Icons.settings_outlined, color: c.link, size: NuoSizes.icon.sp * 0.7),
            label: StringManager.settings.tr(),
            onTap: () => context.pushNamedRoute(Routes.settingsScreen),
          ),
        ]),
      ],
    );
  }
}

/// A card of Naddy Star's, a picture with no text in it (the text is ours, in every language). The pictures are drawn left to right with the sun (and the art over it) at the
/// right: in a right-to-left language the picture is flipped, so the sun is always at the end. The [child] sits at the end of the wallet card (the chest is at the start) and at the
/// start of the others ([atStart]); [art] is drawn over the sun, at the end.
class _CardArt extends StatelessWidget {
  const _CardArt({super.key, required this.asset, required this.aspect, required this.child, this.atStart = false, this.art});

  final String asset;
  final double aspect;
  final Widget child;
  final bool atStart;
  final Widget? art;

  @override
  Widget build(BuildContext context) {
    final rtl = Directionality.of(context) == TextDirection.rtl;
    final near = NuoSizes.side.w;
    final far = near * 1.4;
    final pad = EdgeInsetsDirectional.only(start: atStart ? far : near, end: atStart ? near + NuoSizes.art.w + AppSpace.sm.w : far);
    return AspectRatio(
      aspectRatio: aspect,
      child: Stack(
        fit: StackFit.expand,
        children: [
          Transform.flip(flipX: rtl, child: Image.asset(asset, key: const ValueKey('nuo_me_card_art'), fit: BoxFit.fill)),
          if (art != null) PositionedDirectional(end: AppSpace.sm.w, top: 0, bottom: 0, child: _BelowRaisedEdge(child: art!)),
          if (atStart)
            PositionedDirectional(start: 0, top: 0, bottom: 0, end: 0, child: _BelowRaisedEdge(child: Padding(padding: pad, child: Align(alignment: AlignmentDirectional.centerStart, child: child))))
          else
            PositionedDirectional(end: 0, top: 0, bottom: 0, start: 0, child: Padding(padding: pad, child: child)),
        ],
      ),
    );
  }
}

/// The top of these cards is the raised end of the picture (a strip of border above the body); what is drawn on a card is centred on the body below it, not on the whole
/// height, or the level plate and the word look as if they stand outside the card's background.
class _BelowRaisedEdge extends StatelessWidget {
  const _BelowRaisedEdge({required this.child});

  /// The share of the card's height the raised edge takes (measured on the card art, 506 x 203).
  static const double share = 0.16;

  final Widget child;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
        builder: (context, box) => Padding(padding: EdgeInsets.only(top: box.maxHeight * share), child: child),
      );
}

/// The art over the sun at the end of a card: the user's own VIP badge or level plate ([own], read through the port of the feature) or, when there is none, the grey picture of
/// level zero ([asset]); [dimmed] is the lion of a user with no VIP.
class _CardArtSlot extends StatelessWidget {
  const _CardArtSlot({super.key, required this.asset, this.dimmed = false, this.own});

  final String asset;
  final bool dimmed;
  final Widget? own;

  @override
  Widget build(BuildContext context) {
    final box = SizedBox(width: NuoSizes.art.w, child: own ?? Image.asset(asset, fit: BoxFit.contain));
    return dimmed ? Opacity(opacity: 0.45, child: box) : box;
  }
}
