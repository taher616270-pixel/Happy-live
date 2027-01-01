import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/methods.dart';
import 'package:general/src/features/vip/domain/entity/vip_center_entity.dart' as catalog;
import 'package:general/src/features/vip/presentation/view/components/vip_animated_image.dart';
import 'package:general/src/features/vip/vip_colors.dart';
import 'package:general/src/features/vip/vip_strings.dart';

/// The roles of a page that is dark in both looks (the VIP centre, settings and store): the kit's own dark-page roles, so no column of the panel
/// is read by name and the page, its cards and their edges move with the buyer's colours.
class VipDark {
  const VipDark._();

  static Color get page => AppRole.darkPage;
  static Color get card => AppRole.darkCard;
  static Color get border => AppRole.darkBorder;
  static Color get text => AppRole.onDark;
  static Color get textSecondary => AppRole.darkTextSecondary;

  /// The title and message inks of an empty or failed state drawn on the dark page (the kit's own ones read the theme, which is dark in the light look).
  static TextStyle emptyTitle(BuildContext context) => context.bodyLarge.size(21).w600.colorExt(text);
  static TextStyle emptyMessage(BuildContext context) => context.bodyMedium.size(14).copyWith(color: textSecondary, height: 1.35);
}

/// The empty / failed state drawn on [VipPanel]: [AppEmptyState] with no colours reads the theme's ink, which is dark in the light look and vanishes on the dark page,
/// so the title and message take the dark page's own inks. The disc stays the kit's soft accent one (not [AppEmptyState.accentColor]: that pulls the ink to the theme surface).
class VipEmptyState extends StatelessWidget {
  const VipEmptyState({super.key, required this.title, this.message, this.icon, this.actionLabel, this.onAction, this.primaryAction = false, this.fullWidthAction = false});

  final String title;
  final String? message;
  final IconData? icon;
  final String? actionLabel;
  final VoidCallback? onAction;
  final bool primaryAction;
  final bool fullWidthAction;

  @override
  Widget build(BuildContext context) {
    return AppEmptyState(
      title: title,
      message: message,
      icon: icon,
      circled: true,
      actionLabel: actionLabel,
      onAction: onAction,
      primaryAction: primaryAction,
      fullWidthAction: fullWidthAction,
      titleStyle: VipDark.emptyTitle(context),
      messageStyle: VipDark.emptyMessage(context),
    );
  }
}

/// The dark panel every tier page of the VIP centre is painted on (centre, settings, store): the dark look's own surface and background in both
/// looks, a soft glow behind the emblem and, when the level has one, its background picture under a scrim. Nothing here names a colour.
class VipPanel extends StatelessWidget {
  const VipPanel({super.key, required this.child, this.backgroundUrl});

  final Widget child;

  /// The level's background picture (the panel uploads one per level); null or empty draws the glow alone.
  final String? backgroundUrl;

  @override
  Widget build(BuildContext context) {
    final bool picture = backgroundUrl != null && backgroundUrl!.isNotEmpty;
    return DecoratedBox(
      decoration: BoxDecoration(
        gradient: RadialGradient(center: const Alignment(0, -0.45), radius: 1.1, colors: [VipDark.card, VipDark.page]),
      ),
      child: Stack(
        fit: StackFit.expand,
        children: [
          if (picture) ImageViewWidget(url: backgroundUrl!, boxFit: BoxFit.cover, isStopLoadingAndError: false, fallbackBuilder: (_) => const SizedBox.shrink()),
          if (picture) ColoredBox(color: AppRole.shadow(0.35)),
          child,
        ],
      ),
    );
  }
}

/// The top line of a tier page: the way back, the [title] in the dark look's ink and a free [trailing] (the store's "My center").
class VipPanelHeader extends StatelessWidget {
  const VipPanelHeader({super.key, required this.title, this.trailing, this.onBack});

  final String title;
  final Widget? trailing;
  final VoidCallback? onBack;

  @override
  Widget build(BuildContext context) {
    final Color ink = VipDark.text;
    return Padding(
      padding: EdgeInsets.only(top: MediaQuery.paddingOf(context).top + AppSpace.sm.h, left: AppSpace.sm.w, right: AppSpace.sm.w),
      child: SizedBox(
        width: double.infinity,
        height: 44.h,
        child: Stack(
          alignment: Alignment.center,
          children: [
            Text(title, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyLarge.size(20).w700.colorExt(ink)),
            PositionedDirectional(
              start: 0,
              child: AppIconButton(
                semanticLabel: VipStrings.back.tr(),
                onPressed: onBack ?? () => Navigator.maybePop(context),
                icon: Icons.arrow_back_ios,
                size: 20,
                color: ink,
              ),
            ),
            if (trailing != null) PositionedDirectional(end: 0, child: trailing!),
          ],
        ),
      ),
    );
  }
}

/// The two colours of a level for the kit's tier widgets: its gold as the strong one and its light gold as the pale one; a level that brings
/// none is drawn in the look's roles (null: the kit's own default).
AppLevelColors? vipTierColors(catalog.VipLevelColors colors) {
  final Color? light = Methods.safeHexColor(colors.goldLight);
  final Color? gold = Methods.safeHexColor(colors.gold);
  if (light == null && gold == null) return null;
  final AppLevelColors base = AppLevelColors.roles();
  return AppLevelColors(color: VipLevelLook(colors).gold, light: light ?? gold ?? base.light);
}

/// The picture of a level (its badge) at [size]; a level with no picture draws the kit's mark.
class VipEmblem extends StatelessWidget {
  const VipEmblem({super.key, required this.url, this.size, this.onField = false});

  final String url;
  final double? size;

  /// True where the emblem sits on the sunken field (the bag): the stand-in mark is then inked to read on it, not the white of the dark panels.
  final bool onField;

  @override
  Widget build(BuildContext context) {
    if (url.isEmpty) {
      final Color ink = onField ? ColorManager.readableInk(AppRole.accent, [AppRole.surfaceSunken], minRatio: 3) : VipDark.text;
      return Icon(Icons.workspace_premium_rounded, size: size ?? 64.r, color: ink);
    }
    return VipAnimatedImage(url: url, width: size, height: size, fit: BoxFit.contain);
  }
}

/// The round mark of a settings row: the privilege's own picture (what the admin uploaded) with the kit's mark as its fallback; null when it has none.
Widget? vipRowLeading(String img, Color fallbackColor) =>
    img.isEmpty ? null : AppSettingRow.leadingImage(Image.network(img), Icons.workspace_premium_outlined, fallbackColor);

/// The icon of a privilege: the picture the admin uploaded for it when it has one, the kit's mark when not.
class VipPrivilegeGlyph extends StatelessWidget {
  const VipPrivilegeGlyph({super.key, required this.img, this.size = 22, this.color});

  final String img;
  final double size;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    if (img.isEmpty) return Icon(Icons.workspace_premium_outlined, size: size.r, color: color ?? VipDark.textSecondary);
    return ImageViewWidget(
      url: img,
      width: size.r,
      height: size.r,
      boxFit: BoxFit.contain,
      isStopLoadingAndError: false,
      fallbackBuilder: (_) => Icon(Icons.workspace_premium_outlined, size: size.r, color: color ?? VipDark.textSecondary),
    );
  }
}

/// A privilege of a level in a grid of three: a round frame with its glyph and its name under it; one the level does not have is dimmed.
class VipPrivilegeCell extends StatelessWidget {
  const VipPrivilegeCell({super.key, required this.privilege, this.colors});

  final catalog.PrivilegsEntity privilege;
  final AppLevelColors? colors;

  @override
  Widget build(BuildContext context) {
    final AppLevelColors c = colors ?? AppLevelColors.roles();
    final bool on = privilege.active;
    return Opacity(
      opacity: on ? 1 : 0.45,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 48.r,
            height: 48.r,
            alignment: Alignment.center,
            decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: on ? c.color : VipDark.border, width: 1.5)),
            child: VipPrivilegeGlyph(img: privilege.img1, color: on ? c.color : null),
          ),
          SizedBox(height: AppSpace.xs.h),
          Text(
            privilege.name,
            maxLines: 2,
            textAlign: TextAlign.center,
            overflow: TextOverflow.ellipsis,
            style: context.bodySmall.size(12).w600.colorExt(VipDark.text),
          ),
        ],
      ),
    );
  }
}
