import 'package:general/src/core/index.dart';

/// Fixed in dp (not scaled by the screen): the card is the same size on every phone, like the bubble it sits in.
const double _cardWidth = 240;

/// The card of a link inside a message: the picture on top (when there is one), the title, a line of the description and the
/// domain. It shows what it is given and opens nothing itself: [onTap] is the caller's. [mine] is for a card inside a message
/// filled with the accent. Every colour is a role, so it reads in light, dark and a buyer brand.
class AppLinkCard extends StatelessWidget {
  const AppLinkCard({
    super.key,
    required this.title,
    required this.domain,
    this.description,
    this.image,
    this.mine = false,
    this.onTap,
    this.semanticLabel,
  });

  final String title;
  final String domain;
  final String? description;

  /// The picture, built by the caller; it fills the top of the card at 1.91:1 and is cropped, never stretched.
  final Widget? image;
  final bool mine;
  final VoidCallback? onTap;

  /// What a screen reader says for the card (the caller's translated "open the link").
  final String? semanticLabel;

  /// The card's layer over my accent bubble. It moves the fill AWAY from the ink (a light ink gets a darker layer, a dark ink a
  /// lighter one), so the text on it never reads worse than on the bubble itself.
  static Color get _layerOverAccent =>
      AppRole.onAccent.computeLuminance() > 0.5 ? AppRole.shadow(0.2) : _lighter(AppRole.surface, AppRole.textPrimary).withValues(alpha: 0.2);

  static Color _lighter(Color a, Color b) => a.computeLuminance() >= b.computeLuminance() ? a : b;

  @override
  Widget build(BuildContext context) {
    final Color tint = mine ? _layerOverAccent : AppRole.accent.withValues(alpha: 0.14);
    final Color ink = mine ? AppRole.onAccent : AppRole.textPrimary;
    final Color quiet = mine ? AppRole.onAccent : AppRole.textSecondary;
    final String? line = description == null || description!.trim().isEmpty ? null : description!.trim();
    return Semantics(
      button: onTap != null,
      link: true,
      label: semanticLabel,
      child: ClipRRect(
        borderRadius: BorderRadius.circular(AppRadius.sm),
        child: Material(
          color: tint,
          child: InkWell(
            key: const ValueKey('link_card'),
            onTap: onTap,
            child: SizedBox(
              width: _cardWidth,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (image != null) AspectRatio(key: const ValueKey('link_card_image'), aspectRatio: 1.91, child: image!),
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: AppSpace.sm, vertical: AppSpace.sm),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(
                          title,
                          key: const ValueKey('link_card_title'),
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: AppText.body(context, color: ink).w600,
                        ),
                        if (line != null)
                          Padding(
                            padding: const EdgeInsets.only(top: AppSpace.xs),
                            child: Text(
                              line,
                              key: const ValueKey('link_card_description'),
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              style: AppText.caption(context, color: quiet),
                            ),
                          ),
                        if (domain.isNotEmpty)
                          Padding(
                            padding: const EdgeInsets.only(top: AppSpace.xs),
                            child: Text(
                              domain,
                              key: const ValueKey('link_card_domain'),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: AppText.caption(context, color: quiet),
                            ),
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// The preview that sits above the write box while a link is typed: a small picture, the title and the domain, and a close
/// button that cancels the card (the link is still sent, as plain text). The caller says what the close button is called.
class AppLinkPreviewBar extends StatelessWidget {
  const AppLinkPreviewBar({
    super.key,
    required this.title,
    required this.domain,
    required this.closeLabel,
    required this.onClose,
    this.image,
  });

  final String title;
  final String domain;

  /// The thumbnail, built by the caller; null draws a link icon.
  final Widget? image;

  /// Screen-reader name and tooltip of the close button (translated).
  final String closeLabel;
  final VoidCallback onClose;

  @override
  Widget build(BuildContext context) {
    const double thumb = AppSize.avatarMd;
    return Container(
      key: const ValueKey('link_preview_bar'),
      decoration: BoxDecoration(
        color: AppRole.surfaceSunken,
        borderRadius: BorderRadius.circular(AppRadius.md),
      ),
      child: Row(
        children: [
          ClipRRect(
            borderRadius: const BorderRadiusDirectional.horizontal(start: Radius.circular(AppRadius.md)),
            child: SizedBox(
              width: thumb,
              height: thumb,
              child: image ??
                  ColoredBox(
                    color: AppRole.accentSoft,
                    child: const Center(child: AppIcon(Icons.link_rounded, tone: AppIconTone.accent)),
                  ),
            ),
          ),
          Expanded(
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.xs),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    title,
                    key: const ValueKey('link_preview_bar_title'),
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: AppText.body(context, color: AppRole.textPrimary).w600,
                  ),
                  if (domain.isNotEmpty)
                    Text(
                      domain,
                      key: const ValueKey('link_preview_bar_domain'),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppText.caption(context, color: AppRole.textSecondary),
                    ),
                ],
              ),
            ),
          ),
          IconButton(
            key: const ValueKey('link_preview_close'),
            tooltip: closeLabel,
            onPressed: onClose,
            icon: const AppIcon(Icons.close_rounded, size: AppSize.iconSm, tone: AppIconTone.secondary),
          ),
        ],
      ),
    );
  }
}
