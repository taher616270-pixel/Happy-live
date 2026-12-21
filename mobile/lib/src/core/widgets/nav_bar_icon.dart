import 'package:general/src/core/index.dart';

/// Renders a single bottom-nav tab icon.
///
/// The icon is driven by the admin panel: each tab ships an ACTIVE (selected)
/// and INACTIVE (unselected) image URL. The matching URL is fetched and cached
/// on the device via [CacheImageWidget]. When the panel shipped no URL for the
/// requested state, the bundled generic fallback is rendered instead
/// ([fallbackAsset], tinted with the active/inactive nav color, or the
/// ready-made [fallbackWidget]) so the bar is never blank.
class NavBarIcon extends StatelessWidget {
  const NavBarIcon({
    super.key,
    required this.tabIndex,
    required this.isSelected,
    this.iconKey,
    required this.size,
    this.fallbackAsset,
    this.fixedImageAsset,
    this.fallbackIcon,
    this.fallbackWidget,
    this.activeColor,
    this.inactiveColor,
    this.singleState = false,
  }) : assert(
          fallbackAsset != null ||
              fixedImageAsset != null ||
              fallbackWidget != null || fallbackIcon != null,
          'NavBarIcon needs a fallback for the state the panel left empty',
        );

  /// Index into the panel's ordered nav-icon list
  /// (the base tabs sit at the ends; the slots between belong to the tabs
  /// features register).
  final int tabIndex;
  final bool isSelected;

  /// The key of this tab's icons in the panel's icon list, without the state (`base.nav.slot_1`): the picture the panel uploaded for
  /// `<iconKey>.active` / `<iconKey>.inactive` wins over the positional list ([tabIndex]) an older server still sends, which wins over the bundled one.
  final String? iconKey;

  /// Bundled generic asset used only when the panel URL for this state is
  /// empty. Ignored when [fallbackWidget] is given.
  final String? fallbackAsset;

  /// A full-colour bundled image (a 3D icon) used when the panel URL for this
  /// state is empty. It is NEVER tinted: the bar's colours do not apply to it.
  /// Selected reads as full strength and a touch larger, unselected as dimmed
  /// and a touch smaller, the same for every tab. Wins over [fallbackAsset]
  /// and [fallbackIcon]; [fallbackWidget] still wins over it.
  final String? fixedImageAsset;

  /// Opacity and scale of a [fixedImageAsset] by state.
  static const double fixedUnselectedOpacity = 0.65;
  static const double fixedSelectedScale = 1.05;
  static const double fixedUnselectedScale = 0.95;

  /// A Material glyph for a plain-symbol fallback; tinted like [fallbackAsset].
  final IconData? fallbackIcon;

  /// Ready-made fallback for slots whose bundled look is NOT a plain asset —
  /// a glyph inside a decorated button, so the only way to leave such a slot
  /// pixel-identical is to hand back the very widget that was drawn before.
  final Widget? fallbackWidget;

  final double size;
  final Color? activeColor;
  final Color? inactiveColor;

  /// True for a slot that has no selected/unselected distinction — a button
  /// that only ever renders in one state, so which of the two
  /// URLs the panel filled in carries no meaning and either one is used.
  ///
  /// Off for the ordinary tabs: there, an empty state URL means "keep the
  /// bundled icon for this state", and borrowing the other state's URL would
  /// change what an installed app already shows.
  final bool singleState;

  String _url(NavIconUrls icon) {
    final requested = isSelected ? icon.active : icon.inactive;
    if (requested.isNotEmpty || !singleState) return requested;
    return isSelected ? icon.inactive : icon.active;
  }

  @override
  Widget build(BuildContext context) {
    final style = NavBarIconStyle.maybeOf(context);
    final size = style?.size ?? this.size;
    final key = iconKey;
    final legacy = ColorManager.navIconAt(tabIndex);
    // What the panel uploaded for this tab wins, then the link an older server still sends by position, and the bundled icon is under both.
    return AppFeatureIcon(
      iconKey: key == null ? null : '$key.${isSelected ? 'active' : 'inactive'}',
      legacyUrl: legacy == null ? null : _url(legacy),
      size: size,
      fallback: (context) => _bundled(context, size),
    );
  }

  Widget _bundled(BuildContext context, double size) {
    final style = NavBarIconStyle.maybeOf(context);
    final activeColor = style?.activeColor ?? this.activeColor;
    final inactiveColor = style?.inactiveColor ?? this.inactiveColor;

    if (fallbackWidget != null) return fallbackWidget!;

    if (fixedImageAsset != null) {
      return Opacity(
        opacity: isSelected ? 1 : fixedUnselectedOpacity,
        child: Transform.scale(
          scale: isSelected ? fixedSelectedScale : fixedUnselectedScale,
          child: Image.asset(
            fixedImageAsset!,
            width: size,
            height: size,
            fit: BoxFit.contain,
            errorBuilder: (_, __, ___) => SizedBox(width: size, height: size),
          ),
        ),
      );
    }

    final tint = isSelected
        ? (activeColor ?? ColorManager.bottomNavActiveColor)
        : (inactiveColor ?? ColorManager.bottomNavInactiveColor);
    if (fallbackIcon != null) return Icon(fallbackIcon, size: size, color: tint);
    return ImageWidget(
      image: fallbackAsset!,
      height: size,
      width: size,
      color: tint,
    );
  }
}

/// How the bar around a [NavBarIcon] wants it drawn. A tab's icon is built by
/// the feature that owns the tab, but its size and tint belong to the bar
/// (each theme's bar has its own), so the bar provides this and every
/// [NavBarIcon] under it takes these values over its own.
class NavBarIconStyle extends InheritedWidget {
  const NavBarIconStyle({
    super.key,
    required super.child,
    this.size,
    this.activeColor,
    this.inactiveColor,
  });

  final double? size;
  final Color? activeColor;
  final Color? inactiveColor;

  static NavBarIconStyle? maybeOf(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<NavBarIconStyle>();

  @override
  bool updateShouldNotify(NavBarIconStyle old) =>
      old.size != size ||
      old.activeColor != activeColor ||
      old.inactiveColor != inactiveColor;
}
