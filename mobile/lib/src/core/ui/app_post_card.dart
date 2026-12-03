import 'package:general/src/core/index.dart';

/// A published post, near full width, like a channel post: who published it on top (picture, name, a line under it), a large
/// [media] (a picture, a video tile, a file card: the caller builds it, it fills the card edge to edge), the words folded with a
/// "more" toggle, the time, the reactions and an optional view count. Nothing here loads or sends; every label comes from the
/// caller (translated). Every colour is a role, so it reads in light, dark and a buyer brand.
class AppPostCard extends StatelessWidget {
  const AppPostCard({
    super.key,
    required this.publisherName,
    this.publisherAvatar,
    this.publisherLine,
    this.onPublisherTap,
    this.trailing,
    this.media,
    this.body = const [],
    required this.moreLabel,
    required this.lessLabel,
    this.maxLines = 6,
    this.time,
    this.statusIcon,
    this.viewsLabel,
    this.reactions = const [],
    this.onReactionTap,
    this.onTap,
    this.onLongPress,
    this.bodyDirection,
  });

  final String publisherName;

  /// The publisher's picture at its own size (kit avatar is 40 wide).
  final Widget? publisherAvatar;

  /// Under the name (a handle, a role, "channel"). Null draws the name alone.
  final String? publisherLine;
  final VoidCallback? onPublisherTap;

  /// At the end of the header (a menu button, a pin).
  final Widget? trailing;

  /// The large media, drawn edge to edge below the header. The caller gives it its own aspect ratio.
  final Widget? media;
  final List<AppTextPart> body;
  final String moreLabel;
  final String lessLabel;
  final int maxLines;
  final String? time;

  /// A small icon after the time (a clock while the post is being sent); null draws none.
  final IconData? statusIcon;

  /// Already formatted ("1.2K"); null draws no counter.
  final String? viewsLabel;
  final List<AppReaction> reactions;
  final ValueChanged<String>? onReactionTap;
  final VoidCallback? onTap;
  final VoidCallback? onLongPress;

  /// The side of the words (a post in another script than the screen). Null follows the screen.
  final TextDirection? bodyDirection;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(AppRadius.lg.r);
    final bool hasFooter = time != null || viewsLabel != null || statusIcon != null;
    final Color soft = AppRole.textSecondary;
    return Align(
      alignment: AlignmentDirectional.center,
      child: Container(
        key: const ValueKey('post_card'),
        width: double.infinity,
        constraints: BoxConstraints(maxWidth: 520.w),
        decoration: BoxDecoration(
          color: AppRole.surface,
          borderRadius: radius,
          border: Border.all(color: AppRole.border),
        ),
        child: Material(
          type: MaterialType.transparency,
          borderRadius: radius,
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onTap,
            onLongPress: onLongPress,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              mainAxisSize: MainAxisSize.min,
              children: [
                Padding(
                  padding: EdgeInsetsDirectional.only(
                    start: AppSpace.md.w,
                    end: AppSpace.sm.w,
                    top: AppSpace.sm.h,
                    bottom: AppSpace.sm.h,
                  ),
                  child: Row(
                    children: [
                      Expanded(
                        child: GestureDetector(
                          key: const ValueKey('post_publisher'),
                          behavior: HitTestBehavior.opaque,
                          onTap: onPublisherTap,
                          child: Row(
                            children: [
                              if (publisherAvatar != null) ...[publisherAvatar!, AppSpace.sm.wBox],
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    Text(
                                      publisherName,
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: AppText.body(context, color: AppRole.textPrimary),
                                    ),
                                    if (publisherLine != null)
                                      Text(
                                        publisherLine!,
                                        maxLines: 1,
                                        overflow: TextOverflow.ellipsis,
                                        style: AppText.caption(context, color: soft),
                                      ),
                                  ],
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                      if (trailing != null) trailing!,
                    ],
                  ),
                ),
                if (media != null) KeyedSubtree(key: const ValueKey('post_media'), child: media!),
                if (body.isNotEmpty)
                  Padding(
                    padding: EdgeInsetsDirectional.only(
                      start: AppSpace.md.w,
                      end: AppSpace.md.w,
                      top: AppSpace.sm.h,
                    ),
                    child: AppExpandableText(
                      parts: body,
                      moreLabel: moreLabel,
                      lessLabel: lessLabel,
                      maxLines: maxLines,
                      textDirection: bodyDirection,
                      style: context.bodyMedium.colorExt(AppRole.textPrimary),
                    ),
                  ),
                if (reactions.isNotEmpty)
                  Padding(
                    padding: EdgeInsetsDirectional.only(
                      start: AppSpace.md.w,
                      end: AppSpace.md.w,
                      top: AppSpace.xs.h,
                    ),
                    child: AppReactionChips(reactions: reactions, onTap: onReactionTap),
                  ),
                if (hasFooter)
                  Padding(
                    padding: EdgeInsetsDirectional.only(
                      start: AppSpace.md.w,
                      end: AppSpace.md.w,
                      top: AppSpace.xs.h,
                      bottom: AppSpace.sm.h,
                    ),
                    child: Row(
                      children: [
                        if (viewsLabel != null) ...[
                          Icon(Icons.visibility_outlined, size: AppSize.iconSm.h * 0.8, color: soft),
                          AppSpace.xs.wBox,
                          Text(viewsLabel!, key: const ValueKey('post_views'), style: AppText.caption(context, color: soft)),
                        ],
                        const Spacer(),
                        if (time != null) Text(time!, key: const ValueKey('post_time'), style: AppText.caption(context, color: soft)),
                        if (statusIcon != null) ...[
                          AppSpace.xs.wBox,
                          Icon(statusIcon, key: const ValueKey('post_status'), size: AppSize.iconSm.h * 0.8, color: soft),
                        ],
                      ],
                    ),
                  )
                else
                  AppSpace.sm.hBox,
              ],
            ),
          ),
        ),
      ),
    );
  }
}
